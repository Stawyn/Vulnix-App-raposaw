#!/usr/bin/env python3
"""Offline Gemini enrichment for Nuclei/Nmap curated catalog narratives.

Writes PT description/impacto/remediacao into:
  - app/resources/catalog/nmap/curated_profiles.json
  - app/resources/catalog/nuclei/curated_narratives.json

Resume via Backend/var/catalog_enrich_progress.json
Does NOT call Gemini at UI/drawer time.
"""
from __future__ import annotations

import argparse
import json
import re
import sys
import time
from datetime import datetime, timezone
from pathlib import Path
from typing import Any

BACKEND_ROOT = Path(__file__).resolve().parent
sys.path.insert(0, str(BACKEND_ROOT))

from google import genai
from google.genai import types

from app.extras import (
    FORBIDDEN_TERMS,
    iter_api_keys_round_robin,
    mark_key_failure,
    mark_key_success,
)

NMAP_CURATED = BACKEND_ROOT / "app" / "resources" / "catalog" / "nmap" / "curated_profiles.json"
NMAP_SERVICES = BACKEND_ROOT / "app" / "resources" / "catalog" / "nmap" / "nmap-services"
NUCLEI_CURATED = BACKEND_ROOT / "app" / "resources" / "catalog" / "nuclei" / "curated_narratives.json"
PROGRESS_PATH = BACKEND_ROOT / "var" / "catalog_enrich_progress.json"

MODEL = "gemini-3.5-flash-lite"
CHECKPOINT_EVERY = 25
SLEEP_BETWEEN = 0.15

GENERIC_IMPACTO = "Pode ampliar a superfície de ataque"
GENERIC_REMEDIACAO = "Valide o achado no alvo"

TIER_A_PORTS = {
    21, 22, 23, 25, 53, 80, 110, 135, 139, 143, 443, 445, 465, 587,
    993, 995, 1433, 1521, 2049, 3306, 3389, 5432, 5900, 6379, 8080, 8443, 9200, 27017,
}

# Extra well-known / common from Wikipedia-style TCP/UDP lists + nmap frequent services.
EXTRA_PORTS = {
    7, 9, 13, 19, 37, 49, 67, 68, 69, 70, 79, 88, 111, 113, 119, 123, 137, 138,
    161, 162, 179, 194, 389, 427, 500, 514, 515, 520, 548, 554, 631, 636, 873,
    989, 990, 1025, 1080, 1194, 1434, 1512, 1720, 1723, 1883, 1900, 2082, 2083,
    2086, 2087, 2095, 2096, 2181, 2222, 2375, 2376, 2379, 2380, 2483, 2484,
    3000, 3128, 3268, 3269, 3690, 4000, 4369, 4443, 4500, 4848, 5000, 5439,
    5601, 5671, 5672, 5984, 5985, 5986, 6000, 6443, 6667, 7001, 7002, 7474,
    8000, 8008, 8009, 8081, 8088, 8090, 8161, 8500, 8834, 8888, 9000, 9001,
    9090, 9092, 9200, 9418, 9443, 10000, 10250, 11211, 15672, 27015, 28017,
    50000, 50070,
}

COMMON_SERVICES = {
    "ssh", "ftp", "ftps", "sftp", "telnet", "smtp", "smtps", "domain", "dns",
    "http", "https", "http-proxy", "pop3", "pop3s", "imap", "imaps", "ldap",
    "ldaps", "kerberos", "microsoft-ds", "netbios-ssn", "netbios-ns", "snmp",
    "snmptrap", "mysql", "ms-sql-s", "postgresql", "oracle", "mongodb", "redis",
    "memcache", "memcached", "rdp", "ms-wbt-server", "vnc", "nfs", "rpcbind",
    "docker", "kubernetes", "kube-apiserver", "elasticsearch", "kibana",
    "rabbitmq", "amqp", "mqtt", "rtsp", "sip", "ipp", "afp", "smb", "cifs",
    "rsync", "git", "svn", "jenkins", "tomcat", "weblogic", "glassfish",
    "cassandra", "couchdb", "neo4j", "zookeeper", "etcd", "consul", "vault",
    "grafana", "prometheus", "node-exporter", "openvpn", "wireguard", "pptp",
    "ipsec", "isakmp", "bgp", "ntp", "dhcp", "tftp", "finger", "gopher",
    "irc", "x11", "printer", "submission", "mssql", "sqlite",
}

SYSTEM_PROMPT = """Você escreve fichas de segurança em português do Brasil para um produto de análise de exposição.
Responda APENAS com um único objeto JSON válido (sem markdown, sem ```).
Campos obrigatórios:
- display_name (string curta)
- descricao (2-4 frases, clara para usuário não técnico)
- impacto (1-3 frases sobre risco prático)
- remediacao (1-3 frases práticas de correção/mitigação)
- severity (info|low|medium|high|critical)
- risk_tier (low|medium|high|critical)  # só relevante para portas/serviços de rede

Regras:
- Nunca cite nomes de scanners, motores, binários, caminhos de arquivo, portas internas de ferramentas ou URLs de API.
- Não invente CVEs. Seja específico ao serviço/porta/achado informado.
- Tom neutro e profissional, como painel: DESCRIÇÃO / IMPACTO / CORREÇÃO.
"""


def _utc_now() -> str:
    return datetime.now(timezone.utc).isoformat()


def _sanitize(text: str) -> str:
    out = text or ""
    for term in FORBIDDEN_TERMS:
        out = re.sub(re.escape(term), "ferramenta de varredura", out, flags=re.IGNORECASE)
    return out.strip()


def _is_api_key_error(exc: Exception) -> bool:
    message = str(exc).lower()
    markers = (
        "api key", "api_key", "quota", "rate limit", "resource_exhausted",
        "permission denied", "unauthenticated", "403", "429", "exceeded", "billing",
    )
    return any(m in message for m in markers)


def _extract_json(text: str) -> dict[str, Any]:
    raw = (text or "").strip()
    if not raw:
        raise ValueError("empty model response")
    if raw.startswith("```"):
        raw = re.sub(r"^```(?:json)?\s*", "", raw)
        raw = re.sub(r"\s*```$", "", raw)
    try:
        data = json.loads(raw)
    except json.JSONDecodeError:
        match = re.search(r"\{.*\}", raw, flags=re.DOTALL)
        if not match:
            raise
        data = json.loads(match.group(0))
    if not isinstance(data, dict):
        raise ValueError("model response is not an object")
    return data


def gemini_json(prompt: str) -> dict[str, Any]:
    last_error: Exception | None = None
    keys = list(iter_api_keys_round_robin())
    if not keys:
        raise RuntimeError("Nenhuma chave Gemini configurada")
    for index, api_key in enumerate(keys, start=1):
        try:
            client = genai.Client(api_key=api_key)
            response = client.models.generate_content(
                model=MODEL,
                contents=prompt,
                config=types.GenerateContentConfig(
                    system_instruction=SYSTEM_PROMPT,
                    temperature=0.3,
                    max_output_tokens=1024,
                    response_mime_type="application/json",
                ),
            )
            text = (response.text or "").strip()
            data = _extract_json(text)
            mark_key_success(api_key)
            return data
        except Exception as exc:
            last_error = exc
            if _is_api_key_error(exc):
                mark_key_failure(api_key)
                print(f"  [key {index}/{len(keys)} fail] {exc}", flush=True)
                continue
            raise
    raise RuntimeError(f"Gemini indisponivel apos rotacao: {last_error}")


def load_progress() -> dict[str, Any]:
    if not PROGRESS_PATH.exists():
        return {
            "version": 1,
            "nmap_done": [],
            "nmap_service_done": [],
            "nuclei_done": [],
            "updated_at": None,
        }
    return json.loads(PROGRESS_PATH.read_text(encoding="utf-8"))


def save_progress(progress: dict[str, Any]) -> None:
    PROGRESS_PATH.parent.mkdir(parents=True, exist_ok=True)
    progress["updated_at"] = _utc_now()
    PROGRESS_PATH.write_text(json.dumps(progress, ensure_ascii=False, indent=2), encoding="utf-8")


def parse_nmap_services() -> dict[tuple[str, int], str]:
    """(protocol, port) -> service_name for well-known candidates."""
    out: dict[tuple[str, int], str] = {}
    if not NMAP_SERVICES.is_file():
        return out
    for line in NMAP_SERVICES.read_text(encoding="utf-8", errors="ignore").splitlines():
        line = line.strip()
        if not line or line.startswith("#"):
            continue
        match = re.match(r"^(\S+)\s+(\d+)/(tcp|udp)\b", line)
        if not match:
            continue
        service, port_s, proto = match.groups()
        port = int(port_s)
        if port <= 1023 or port in TIER_A_PORTS or port in EXTRA_PORTS:
            key = (proto, port)
            if key not in out:
                out[key] = service
    return out


def _normalize_severity(value: str | None, default: str = "info") -> str:
    sev = str(value or default).strip().lower()
    if sev in {"info", "low", "medium", "high", "critical"}:
        return sev
    return default


def _normalize_tier(value: str | None, severity: str) -> str:
    tier = str(value or "").strip().lower()
    if tier in {"low", "medium", "high", "critical"}:
        return tier
    return {"info": "low", "low": "low", "medium": "medium", "high": "high", "critical": "critical"}.get(
        severity, "low"
    )


def enrich_nmap_port(port: int, protocol: str, service_name: str) -> dict[str, Any]:
    prompt = (
        f"Gere a ficha para porta de rede aberta.\n"
        f"porta={port}\nprotocolo={protocol}\nservico_detectado={service_name}\n"
        f"Contexto: achado de inventário de rede (porta acessível)."
    )
    data = gemini_json(prompt)
    severity = _normalize_severity(data.get("severity"), "medium" if port in TIER_A_PORTS else "info")
    return {
        "profile_key": f"{protocol}.{port}",
        "port": port,
        "protocol": protocol,
        "service_name": service_name[:64],
        "display_name": _sanitize(str(data.get("display_name") or service_name.upper()))[:120],
        "description": _sanitize(str(data.get("descricao") or data.get("description") or "")),
        "impacto": _sanitize(str(data.get("impacto") or "")),
        "remediacao": _sanitize(str(data.get("remediacao") or "")),
        "cwe_id": None,
        "cvss_score": None,
        "cvss_metrics": None,
        "severity": severity,
        "risk_tier": _normalize_tier(data.get("risk_tier"), severity),
        "source": "curated",
    }


def enrich_nmap_service(service_name: str) -> dict[str, Any]:
    prompt = (
        f"Gere a ficha para serviço de rede detectado em porta não padrão.\n"
        f"servico={service_name}\n"
        f"Contexto: o inventário encontrou este serviço em uma porta diferente da usual."
    )
    data = gemini_json(prompt)
    severity = _normalize_severity(data.get("severity"), "medium")
    return {
        "profile_key": f"service.{service_name}",
        "port": None,
        "protocol": "tcp",
        "service_name": service_name[:64],
        "display_name": _sanitize(str(data.get("display_name") or service_name.upper()))[:120],
        "description": _sanitize(str(data.get("descricao") or data.get("description") or "")),
        "impacto": _sanitize(str(data.get("impacto") or "")),
        "remediacao": _sanitize(str(data.get("remediacao") or "")),
        "cwe_id": None,
        "cvss_score": None,
        "cvss_metrics": None,
        "severity": severity,
        "risk_tier": _normalize_tier(data.get("risk_tier"), severity),
        "source": "curated",
    }


def enrich_nuclei_profile(profile: dict[str, Any]) -> dict[str, Any]:
    tid = profile.get("template_id") or ""
    nome = profile.get("nome") or tid
    desc = (profile.get("descricao") or "")[:500]
    sev = profile.get("severidade") or "info"
    prompt = (
        f"Gere ficha de exposição web/código para o painel do produto.\n"
        f"id_interno={tid}\n"
        f"titulo={nome}\n"
        f"severidade_atual={sev}\n"
        f"contexto_tecnico={desc}\n"
        f"Escreva descricao/impacto/remediacao específicas para este achado (não genéricas)."
    )
    data = gemini_json(prompt)
    updated = dict(profile)
    if data.get("display_name"):
        updated["nome"] = _sanitize(str(data["display_name"]))[:500]
    updated["descricao"] = _sanitize(str(data.get("descricao") or data.get("description") or updated.get("descricao") or ""))
    updated["impacto"] = _sanitize(str(data.get("impacto") or ""))
    updated["remediacao"] = _sanitize(str(data.get("remediacao") or ""))
    if data.get("severity"):
        updated["severidade"] = _normalize_severity(data.get("severity"), sev)
    return updated


def is_nuclei_generic(profile: dict[str, Any]) -> bool:
    impacto = profile.get("impacto") or ""
    rem = profile.get("remediacao") or ""
    return GENERIC_IMPACTO in impacto or GENERIC_REMEDIACAO in rem


def save_nmap(payload: dict[str, Any]) -> None:
    NMAP_CURATED.write_text(json.dumps(payload, ensure_ascii=False, indent=2) + "\n", encoding="utf-8")


def save_nuclei(payload: dict[str, Any]) -> None:
    payload["count"] = len(payload.get("profiles") or [])
    payload["generated_at"] = _utc_now()
    NUCLEI_CURATED.write_text(json.dumps(payload, ensure_ascii=False, indent=2) + "\n", encoding="utf-8")


def run_nmap(limit: int | None, force: bool) -> int:
    progress = load_progress()
    done_ports = set(progress.get("nmap_done") or [])
    done_services = set(progress.get("nmap_service_done") or [])

    curated = json.loads(NMAP_CURATED.read_text(encoding="utf-8"))
    profiles = list(curated.get("profiles") or [])
    service_fallbacks = list(curated.get("service_fallbacks") or [])

    existing_port_keys = {f"{p.get('protocol')}.{p.get('port')}" for p in profiles if p.get("port") is not None}
    existing_services = {s.get("service_name") for s in service_fallbacks if s.get("service_name")}

    parsed_services = parse_nmap_services()

    # Determine missing targets
    missing_ports: list[tuple[int, str, str]] = []
    for (proto, port), svc in parsed_services.items():
        pkey = f"{proto}.{port}"
        if force or (pkey not in existing_port_keys and pkey not in done_ports):
            missing_ports.append((port, proto, svc))

    missing_services: list[str] = []
    for svc in COMMON_SERVICES:
        if force or (svc not in existing_services and svc not in done_services):
            missing_services.append(svc)

    print(f"Nmap targets: {len(missing_ports)} ports, {len(missing_services)} services (limit={limit})", flush=True)

    processed = 0

    # Enrich ports
    for port, proto, svc in missing_ports:
        if limit is not None and processed >= limit:
            break
        pkey = f"{proto}.{port}"
        print(f"  [Nmap Port] {pkey} ({svc})...", end="", flush=True)
        try:
            item = enrich_nmap_port(port, proto, svc)
            profiles = [p for p in profiles if f"{p.get('protocol')}.{p.get('port')}" != pkey]
            profiles.append(item)
            done_ports.add(pkey)
            processed += 1
            print(" OK", flush=True)
        except Exception as exc:
            print(f" ERR: {exc}", flush=True)
            break

        if processed % CHECKPOINT_EVERY == 0:
            curated["profiles"] = profiles
            curated["service_fallbacks"] = service_fallbacks
            save_nmap(curated)
            progress["nmap_done"] = list(done_ports)
            save_progress(progress)
            print(f"  [checkpoint saved] {processed} items", flush=True)
        time.sleep(SLEEP_BETWEEN)

    # Enrich services
    for svc in missing_services:
        if limit is not None and processed >= limit:
            break
        print(f"  [Nmap Service] {svc}...", end="", flush=True)
        try:
            item = enrich_nmap_service(svc)
            service_fallbacks = [s for s in service_fallbacks if s.get("service_name") != svc]
            service_fallbacks.append(item)
            done_services.add(svc)
            processed += 1
            print(" OK", flush=True)
        except Exception as exc:
            print(f" ERR: {exc}", flush=True)
            break

        if processed % CHECKPOINT_EVERY == 0:
            curated["profiles"] = profiles
            curated["service_fallbacks"] = service_fallbacks
            save_nmap(curated)
            progress["nmap_done"] = list(done_ports)
            progress["nmap_service_done"] = list(done_services)
            save_progress(progress)
            print(f"  [checkpoint saved] {processed} items", flush=True)
        time.sleep(SLEEP_BETWEEN)

    curated["profiles"] = profiles
    curated["service_fallbacks"] = service_fallbacks
    save_nmap(curated)
    progress["nmap_done"] = list(done_ports)
    progress["nmap_service_done"] = list(done_services)
    save_progress(progress)
    return processed


def run_nuclei(limit: int | None, force: bool) -> int:
    progress = load_progress()
    done_ids = set(progress.get("nuclei_done") or [])

    data = json.loads(NUCLEI_CURATED.read_text(encoding="utf-8"))
    profiles = list(data.get("profiles") or [])

    candidates: list[tuple[int, dict[str, Any]]] = []
    for idx, p in enumerate(profiles):
        tid = p.get("template_id") or ""
        if not tid:
            continue
        if force or (tid not in done_ids and is_nuclei_generic(p)):
            candidates.append((idx, p))

    print(f"Nuclei candidates: {len(candidates)} generic narratives (limit={limit})", flush=True)

    processed = 0
    for idx, p in candidates:
        if limit is not None and processed >= limit:
            break
        tid = p["template_id"]
        print(f"  [Nuclei] {processed+1} {tid}...", end="", flush=True)
        try:
            upd = enrich_nuclei_profile(p)
            profiles[idx] = upd
            done_ids.add(tid)
            processed += 1
            print(" OK", flush=True)
        except Exception as exc:
            print(f" ERR: {exc}", flush=True)
            break

        if processed % CHECKPOINT_EVERY == 0:
            data["profiles"] = profiles
            save_nuclei(data)
            progress["nuclei_done"] = list(done_ids)
            save_progress(progress)
            print(f"  [checkpoint saved] {processed} items", flush=True)
        time.sleep(SLEEP_BETWEEN)

    data["profiles"] = profiles
    save_nuclei(data)
    progress["nuclei_done"] = list(done_ids)
    save_progress(progress)
    return processed


def main() -> None:
    parser = argparse.ArgumentParser(description="Enrich Nmap and Nuclei curated JSON with Gemini.")
    parser.add_argument("--mode", choices=["nmap", "nuclei", "all"], default="all")
    parser.add_argument("--limit", type=int, default=None)
    parser.add_argument("--force", action="store_true")
    args = parser.parse_args()

    start = time.time()
    n_nmap = 0
    n_nuclei = 0

    if args.mode in ("nmap", "all"):
        n_nmap = run_nmap(args.limit, args.force)

    if args.mode in ("nuclei", "all"):
        rem_limit = None if args.limit is None else max(0, args.limit - n_nmap)
        if args.limit is None or rem_limit > 0:
            n_nuclei = run_nuclei(rem_limit, args.force)

    print(f"\nDone in {time.time()-start:.1f}s. Enriched: Nmap={n_nmap}, Nuclei={n_nuclei}")


if __name__ == "__main__":
    main()
