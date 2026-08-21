#!/usr/bin/env python3
"""
Small client for scripts/antigravity_api_proxy.py.

Examples:
  python scripts/antigravity_api_client.py --api-key TOKEN "Oi, tudo bem?"
  python scripts/antigravity_api_client.py --api-key TOKEN

Environment variables:
  ANTIGRAVITY_API_BASE=http://127.0.0.1:8787
  ANTIGRAVITY_API_KEY=TOKEN
  ANTIGRAVITY_MODEL=antigravity-local
"""

from __future__ import annotations

import argparse
import json
import os
import sys
import urllib.error
import urllib.request
from typing import Any


DEFAULT_BASE_URL = "http://127.0.0.1:8787"
DEFAULT_MODEL = "antigravity-local"


def parse_args() -> argparse.Namespace:
    parser = argparse.ArgumentParser(description="Send a message to the local Antigravity API proxy.")
    parser.add_argument("message", nargs="*", help="Message to send. If omitted, you will be prompted.")
    parser.add_argument("--base-url", default=os.getenv("ANTIGRAVITY_API_BASE", DEFAULT_BASE_URL))
    parser.add_argument("--api-key", default=os.getenv("ANTIGRAVITY_API_KEY"))
    parser.add_argument("--model", default=os.getenv("ANTIGRAVITY_MODEL", DEFAULT_MODEL))
    parser.add_argument("--system", default=None, help="Optional system message.")
    parser.add_argument("--raw", action="store_true", help="Print the full JSON response.")
    return parser.parse_args()


def read_message(parts: list[str]) -> str:
    if parts:
        return " ".join(parts).strip()
    print("Mensagem: ", end="", flush=True)
    return sys.stdin.readline().strip()


def build_payload(model: str, message: str, system: str | None) -> dict[str, Any]:
    messages: list[dict[str, str]] = []
    if system:
        messages.append({"role": "system", "content": system})
    messages.append({"role": "user", "content": message})
    return {"model": model, "messages": messages}


def post_chat_completion(base_url: str, api_key: str | None, payload: dict[str, Any]) -> dict[str, Any]:
    url = base_url.rstrip("/") + "/v1/chat/completions"
    body = json.dumps(payload).encode("utf-8")
    headers = {"Content-Type": "application/json"}
    if api_key:
        headers["Authorization"] = f"Bearer {api_key}"

    request = urllib.request.Request(url, data=body, headers=headers, method="POST")
    try:
        with urllib.request.urlopen(request, timeout=600) as response:
            return json.loads(response.read().decode("utf-8"))
    except urllib.error.HTTPError as exc:
        detail = exc.read().decode("utf-8", errors="replace")
        raise RuntimeError(f"HTTP {exc.code}: {detail}") from exc
    except urllib.error.URLError as exc:
        raise RuntimeError(f"Nao consegui conectar em {url}: {exc.reason}") from exc


def extract_text(response: dict[str, Any]) -> str:
    choices = response.get("choices")
    if not isinstance(choices, list) or not choices:
        return json.dumps(response, ensure_ascii=False, indent=2)
    first = choices[0]
    if not isinstance(first, dict):
        return json.dumps(response, ensure_ascii=False, indent=2)
    message = first.get("message")
    if not isinstance(message, dict):
        return json.dumps(response, ensure_ascii=False, indent=2)
    content = message.get("content")
    return content if isinstance(content, str) else json.dumps(content, ensure_ascii=False)


def main() -> int:
    args = parse_args()
    message = read_message(args.message)
    if not message:
        print("Mensagem vazia.", file=sys.stderr)
        return 2

    payload = build_payload(args.model, message, args.system)
    try:
        response = post_chat_completion(args.base_url, args.api_key, payload)
    except RuntimeError as exc:
        print(exc, file=sys.stderr)
        return 1

    if args.raw:
        print(json.dumps(response, ensure_ascii=False, indent=2))
    else:
        print(extract_text(response))
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
