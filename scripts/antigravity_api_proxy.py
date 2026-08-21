#!/usr/bin/env python3
"""
Local OpenAI-compatible proxy for a documented Antigravity CLI/SDK command.

This bridge is intentionally conservative:
- It only calls the command you configure.
- It does not read browser profiles, IDE storage, cookies, OAuth files, or tokens.
- It binds to 127.0.0.1 by default and requires a bearer token unless disabled.
- It does not implement multi-account routing, quota sharing, or client restriction bypasses.

Example:
  python scripts/antigravity_api_proxy.py --command antigravity --arg run --stdin

If the official CLI expects the prompt as an argument instead of stdin:
  python scripts/antigravity_api_proxy.py --command antigravity --arg run --arg "{prompt}"
"""

from __future__ import annotations

import argparse
import json
import os
import secrets
import shutil
import subprocess
import sys
import tempfile
import time
import uuid
from dataclasses import dataclass
from http import HTTPStatus
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
from pathlib import Path
from typing import Any


DEFAULT_HOST = "127.0.0.1"
DEFAULT_PORT = 8787
DEFAULT_MODEL = "antigravity-local"
DEFAULT_TIMEOUT_SECONDS = 300
AGY_DEFAULT_ARGS = ("--print", "{prompt}")


class ProxyError(Exception):
    """HTTP-aware error raised by request handling code."""

    def __init__(self, status: HTTPStatus, message: str) -> None:
        super().__init__(message)
        self.status = status
        self.message = message


@dataclass(frozen=True)
class ProxyConfig:
    host: str
    port: int
    command: str
    args_template: tuple[str, ...]
    use_stdin: bool
    timeout_seconds: int
    model: str
    api_key: str | None
    require_auth: bool


def parse_args() -> ProxyConfig:
    parser = argparse.ArgumentParser(
        description=(
            "Expose a documented Antigravity CLI/SDK command as a small "
            "OpenAI-compatible local API."
        )
    )
    parser.add_argument("--host", default=os.getenv("ANTIGRAVITY_API_HOST", DEFAULT_HOST))
    parser.add_argument(
        "--port",
        type=int,
        default=int(os.getenv("ANTIGRAVITY_API_PORT", str(DEFAULT_PORT))),
    )
    parser.add_argument(
        "--command",
        default=os.getenv("ANTIGRAVITY_CMD"),
        help="Official Antigravity CLI/SDK executable to call.",
    )
    parser.add_argument(
        "--arg",
        action="append",
        default=None,
        help=(
            "Argument passed to the command. Repeat this option for multiple "
            "arguments. Use {prompt}, {model}, or {request_id} placeholders."
        ),
    )
    parser.add_argument(
        "--stdin",
        action=argparse.BooleanOptionalAction,
        default=None,
        help="Send the rendered prompt to the command through stdin.",
    )
    parser.add_argument(
        "--timeout",
        type=int,
        default=int(os.getenv("ANTIGRAVITY_API_TIMEOUT", str(DEFAULT_TIMEOUT_SECONDS))),
    )
    parser.add_argument("--model", default=os.getenv("ANTIGRAVITY_MODEL", DEFAULT_MODEL))
    parser.add_argument(
        "--api-key",
        default=os.getenv("ANTIGRAVITY_API_KEY"),
        help="Bearer token required by clients. Defaults to a generated token.",
    )
    parser.add_argument(
        "--no-auth",
        action="store_true",
        help="Disable bearer token auth. Only use on a trusted local machine.",
    )
    parser.add_argument(
        "--allow-lan",
        action="store_true",
        help="Allow binding to a non-localhost host.",
    )

    parsed = parser.parse_args()
    if parsed.host not in {"127.0.0.1", "localhost", "::1"} and not parsed.allow_lan:
        parser.error("Refusing non-local bind without --allow-lan.")

    command = parsed.command or detect_default_command()
    args_template = tuple(parsed.arg or ())
    use_stdin = parse_stdin_default(parsed.stdin)
    if not args_template and is_agy_command(command):
        args_template = AGY_DEFAULT_ARGS
        if parsed.stdin is None and "ANTIGRAVITY_USE_STDIN" not in os.environ:
            use_stdin = False

    api_key = parsed.api_key
    require_auth = not parsed.no_auth
    if require_auth and not api_key:
        api_key = secrets.token_urlsafe(32)

    return ProxyConfig(
        host=parsed.host,
        port=parsed.port,
        command=command,
        args_template=args_template,
        use_stdin=use_stdin,
        timeout_seconds=parsed.timeout,
        model=parsed.model,
        api_key=api_key,
        require_auth=require_auth,
    )


def detect_default_command() -> str:
    for name in ("agy", "antigravity", "antigravity-cli", "google-antigravity"):
        found = shutil.which(name)
        if found:
            return found

    local_app_data = os.getenv("LOCALAPPDATA")
    if local_app_data:
        agy_path = Path(local_app_data) / "agy" / "bin" / "agy.exe"
        if agy_path.exists():
            return str(agy_path)

    return "antigravity"


def parse_stdin_default(value: bool | None) -> bool:
    if value is not None:
        return value
    env_value = os.getenv("ANTIGRAVITY_USE_STDIN")
    if env_value is not None:
        return env_value not in {"0", "false", "False"}
    return True


def is_agy_command(command: str) -> bool:
    return Path(command).name.lower() in {"agy", "agy.exe"}


def message_to_text(message: dict[str, Any]) -> str:
    content = message.get("content", "")
    if isinstance(content, str):
        return content
    if isinstance(content, list):
        parts: list[str] = []
        for item in content:
            if not isinstance(item, dict):
                continue
            if item.get("type") == "text":
                parts.append(str(item.get("text", "")))
            elif "text" in item:
                parts.append(str(item.get("text", "")))
        return "\n".join(part for part in parts if part)
    return str(content)


def render_prompt(messages: list[dict[str, Any]]) -> str:
    rendered: list[str] = []
    for message in messages:
        role = str(message.get("role", "user")).strip() or "user"
        text = message_to_text(message).strip()
        if text:
            rendered.append(f"{role.upper()}:\n{text}")
    return "\n\n".join(rendered).strip()


def build_command(config: ProxyConfig, prompt: str, model: str, request_id: str) -> list[str]:
    values = {
        "prompt": prompt,
        "model": model,
        "request_id": request_id,
    }
    args = [arg.format(**values) for arg in config.args_template]
    return [config.command, *args]


def run_antigravity(config: ProxyConfig, prompt: str, model: str, request_id: str) -> str:
    command = build_command(config, prompt, model, request_id)
    stdin = prompt if config.use_stdin else None
    startupinfo = None
    creationflags = 0
    if os.name == "nt":
        creationflags = getattr(subprocess, "CREATE_NO_WINDOW", 0)
        startupinfo = subprocess.STARTUPINFO()
        startupinfo.dwFlags |= subprocess.STARTF_USESHOWWINDOW

    try:
        completed, stdout, stderr = run_command_with_temp_capture(
            command=command,
            stdin=stdin,
            timeout_seconds=config.timeout_seconds,
            creationflags=creationflags,
            startupinfo=startupinfo,
        )
    except FileNotFoundError as exc:
        raise ProxyError(
            HTTPStatus.BAD_GATEWAY,
            f"Command not found: {config.command!r}. Configure --command or ANTIGRAVITY_CMD.",
        ) from exc
    except subprocess.TimeoutExpired as exc:
        raise ProxyError(
            HTTPStatus.GATEWAY_TIMEOUT,
            f"Antigravity command timed out after {config.timeout_seconds}s.",
        ) from exc

    if completed.returncode != 0:
        details = stderr.strip() or stdout.strip()
        raise ProxyError(
            HTTPStatus.BAD_GATEWAY,
            f"Antigravity command exited with {completed.returncode}: {details[:2000]}",
        )

    output = stdout.strip()
    if not output and stderr.strip():
        output = stderr.strip()
    if not output:
        raise ProxyError(
            HTTPStatus.BAD_GATEWAY,
            "Antigravity command completed but produced no capturable output. "
            "Try restarting the proxy after this update, or run agy.exe with --print directly to verify CLI output.",
        )
    return output


def run_command_with_temp_capture(
    command: list[str],
    stdin: str | None,
    timeout_seconds: int,
    creationflags: int,
    startupinfo: subprocess.STARTUPINFO | None,
) -> tuple[subprocess.CompletedProcess[str], str, str]:
    env = os.environ.copy()
    env.setdefault("NO_COLOR", "1")
    env.setdefault("TERM", "dumb")

    stdout_path = ""
    stderr_path = ""
    try:
        with tempfile.NamedTemporaryFile("w+b", delete=False) as stdout_file:
            stdout_path = stdout_file.name
        with tempfile.NamedTemporaryFile("w+b", delete=False) as stderr_file:
            stderr_path = stderr_file.name

        with open(stdout_path, "w", encoding="utf-8", errors="replace") as stdout_file, open(
            stderr_path,
            "w",
            encoding="utf-8",
            errors="replace",
        ) as stderr_file:
            completed = subprocess.run(
                command,
                input=stdin,
                text=True,
                stdout=stdout_file,
                stderr=stderr_file,
                timeout=timeout_seconds,
                check=False,
                env=env,
                creationflags=creationflags,
                startupinfo=startupinfo,
            )

        stdout = read_text_file(stdout_path)
        stderr = read_text_file(stderr_path)
        return completed, stdout, stderr
    finally:
        for path in (stdout_path, stderr_path):
            if path:
                try:
                    os.unlink(path)
                except OSError:
                    pass


def read_text_file(path: str) -> str:
    with open(path, "r", encoding="utf-8", errors="replace") as file:
        return file.read()


def estimate_tokens(text: str) -> int:
    return max(1, len(text.split()))


class RequestHandler(BaseHTTPRequestHandler):
    server_version = "AntigravityAPIProxy/1.0"

    @property
    def config(self) -> ProxyConfig:
        return self.server.config  # type: ignore[attr-defined]

    def log_message(self, fmt: str, *args: Any) -> None:
        sys.stderr.write("[%s] %s\n" % (self.log_date_time_string(), fmt % args))

    def do_GET(self) -> None:
        try:
            self.require_auth()
            if self.path == "/health":
                self.write_json({"ok": True, "model": self.config.model})
                return
            if self.path == "/v1/models":
                self.write_json(
                    {
                        "object": "list",
                        "data": [
                            {
                                "id": self.config.model,
                                "object": "model",
                                "created": 0,
                                "owned_by": "local-antigravity",
                            }
                        ],
                    }
                )
                return
            raise ProxyError(HTTPStatus.NOT_FOUND, "Not found.")
        except ProxyError as exc:
            self.write_error(exc.status, exc.message)

    def do_POST(self) -> None:
        try:
            self.require_auth()
            if self.path != "/v1/chat/completions":
                raise ProxyError(HTTPStatus.NOT_FOUND, "Not found.")

            payload = self.read_json()
            if payload.get("stream"):
                raise ProxyError(
                    HTTPStatus.BAD_REQUEST,
                    "Streaming is not supported by this minimal local proxy.",
                )
            messages = payload.get("messages")
            if not isinstance(messages, list):
                raise ProxyError(HTTPStatus.BAD_REQUEST, "Expected messages array.")

            request_id = f"chatcmpl-{uuid.uuid4().hex}"
            model = str(payload.get("model") or self.config.model)
            prompt = render_prompt(messages)
            if not prompt:
                raise ProxyError(HTTPStatus.BAD_REQUEST, "Prompt is empty.")

            started = time.time()
            answer = run_antigravity(self.config, prompt, model, request_id)
            elapsed_ms = int((time.time() - started) * 1000)

            prompt_tokens = estimate_tokens(prompt)
            completion_tokens = estimate_tokens(answer)
            self.write_json(
                {
                    "id": request_id,
                    "object": "chat.completion",
                    "created": int(time.time()),
                    "model": model,
                    "choices": [
                        {
                            "index": 0,
                            "message": {"role": "assistant", "content": answer},
                            "finish_reason": "stop",
                        }
                    ],
                    "usage": {
                        "prompt_tokens": prompt_tokens,
                        "completion_tokens": completion_tokens,
                        "total_tokens": prompt_tokens + completion_tokens,
                    },
                    "proxy": {"elapsed_ms": elapsed_ms},
                }
            )
        except ProxyError as exc:
            self.write_error(exc.status, exc.message)
        except json.JSONDecodeError:
            self.write_error(HTTPStatus.BAD_REQUEST, "Invalid JSON body.")

    def require_auth(self) -> None:
        if not self.config.require_auth:
            return
        expected = f"Bearer {self.config.api_key}"
        if self.headers.get("Authorization") != expected:
            raise ProxyError(HTTPStatus.UNAUTHORIZED, "Missing or invalid bearer token.")

    def read_json(self) -> dict[str, Any]:
        length = int(self.headers.get("Content-Length", "0"))
        body = self.rfile.read(length)
        payload = json.loads(body.decode("utf-8"))
        if not isinstance(payload, dict):
            raise ProxyError(HTTPStatus.BAD_REQUEST, "Expected JSON object.")
        return payload

    def write_json(self, payload: dict[str, Any], status: HTTPStatus = HTTPStatus.OK) -> None:
        body = json.dumps(payload, ensure_ascii=False).encode("utf-8")
        self.send_response(status.value)
        self.send_header("Content-Type", "application/json; charset=utf-8")
        self.send_header("Content-Length", str(len(body)))
        self.end_headers()
        self.wfile.write(body)

    def write_error(self, status: HTTPStatus, message: str) -> None:
        self.write_json(
            {
                "error": {
                    "message": message,
                    "type": "antigravity_proxy_error",
                    "code": status.value,
                }
            },
            status,
        )


class ProxyServer(ThreadingHTTPServer):
    config: ProxyConfig


def main() -> int:
    config = parse_args()
    server = ProxyServer((config.host, config.port), RequestHandler)
    server.config = config

    print(f"Antigravity API proxy: http://{config.host}:{config.port}", file=sys.stderr)
    print(f"Model id: {config.model}", file=sys.stderr)
    print(f"Command: {config.command}", file=sys.stderr)
    if config.require_auth:
        print(f"Bearer token: {config.api_key}", file=sys.stderr)
    else:
        print("Bearer token: disabled", file=sys.stderr)

    try:
        server.serve_forever()
    except KeyboardInterrupt:
        print("\nStopping Antigravity API proxy.", file=sys.stderr)
    finally:
        server.server_close()
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
