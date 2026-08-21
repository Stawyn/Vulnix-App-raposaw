"""All Vulnix scan engines and runtime (incl. SAST CLI)."""
from __future__ import annotations

import sys
from pathlib import Path

# Allow `python app/scanners.py` (Laravel SAST cwd) to resolve `app.*`.
_BACKEND_ROOT = Path(__file__).resolve().parent.parent
if str(_BACKEND_ROOT) not in sys.path:
    sys.path.insert(0, str(_BACKEND_ROOT))



# === merged from services/base_scanner.py ===
"""Infraestrutura comum aos scanners (nmap, nuclei, owasp, owaspr, subfinder).

Concentra o boilerplate que cada service repetia:

- make_scan_job(): cria o job de background (abrir SessionLocal, rodar o
  scanner, fechar a sessao) e garante a limpeza do evento de cancelamento
  ao final de qualquer job â€” idempotente para os scanners que ja limpam
  no proprio finally.

- begin_standalone_scan(): bloco de inicio de um scan rodando sozinho
  (fora do scan combinado): marca em_progresso, registra iniciado_em,
  zera finalizado_em e commita.
"""
from datetime import datetime
from typing import Callable

from sqlalchemy.orm import Session

from app.core.database import SessionLocal
from app.models.scan import Scan


def begin_standalone_scan(db: Session, scan: Scan) -> None:
    """Marca o inicio de um scan standalone e persiste imediatamente."""
    now = datetime.utcnow()
    scan.status = "em_progresso"
    scan.iniciado_em = now
    scan.finalizado_em = None
    scan.updated_at = now
    db.commit()


def make_scan_job(runner: Callable[[Session, int], object]) -> Callable[[int], object]:
    """Cria o job de background de um scanner.

    `runner` recebe (db, scan_id) e executa o scan em modo standalone.
    O job cuida do ciclo de vida da sessao de banco e limpa o evento de
    cancelamento ao final.
    """
    def job(scan_id: int):
        db = SessionLocal()
        try:
            return runner(db, scan_id)
        finally:
            clear_cancel_event(scan_id)
            db.close()

    return job


# === merged from services/progress_store.py ===
# Documentação leiga: documentacao-leiga/backend/servicos/progress_store.md
from datetime import datetime
from threading import Lock
from typing import Any


_progress: dict[int, dict[str, Any]] = {}
_lock = Lock()


def set_scan_progress(
    scan_id: int,
    percent: float,
    message: str,
    phase: str = "running",
    req_rate: float | None = None,
    resp_time: int | None = None,
    mapped_urls: list[str] | None = None,
    req_count: int | None = None,
) -> dict[str, Any]:
    normalized_percent = max(0.0, min(100.0, float(percent)))

    with _lock:
        current = _progress.get(scan_id) or {}
        
        # Merge mapped_urls
        existing_urls = list(current.get("mapped_urls", []))
        if mapped_urls:
            for url in mapped_urls:
                if url not in existing_urls:
                    existing_urls.append(url)
            if len(existing_urls) > 100:
                existing_urls = existing_urls[-100:]

        current_percent = float(current.get("percent", 0.0))
        new_percent = round(normalized_percent, 2)
        if current.get("phase") in ["finished", "failed", "cancelled"] and phase == "running":
            return dict(current)
        if current.get("phase") in ["finished", "failed"] or (phase == "running" and new_percent < current_percent):
            new_percent = current_percent

        existing_req_count = current.get("req_count", 0)
        existing_req_rate = current.get("req_rate", 0.0)
        existing_resp_time = current.get("resp_time", 0)

        payload = {
            "scan_id": scan_id,
            "percent": new_percent,
            "message": message,
            "phase": phase,
            "req_count": int(req_count if req_count is not None else existing_req_count),
            "req_rate": float(req_rate if req_rate is not None else existing_req_rate),
            "resp_time": int(resp_time if resp_time is not None else existing_resp_time),
            "mapped_urls": existing_urls,
            "updated_at": datetime.now().isoformat(),
        }
        _progress[scan_id] = payload
        return dict(payload)


def get_scan_progress(scan_id: int) -> dict[str, Any] | None:
    with _lock:
        payload = _progress.get(scan_id)
        return dict(payload) if payload else None


def reset_scan_progress(scan_id: int) -> None:
    with _lock:
        _progress.pop(scan_id, None)


def finish_scan_progress(scan_id: int, message: str = "Scan finalizado") -> dict[str, Any]:
    return set_scan_progress(scan_id, 100.0, message, "finished")


def fail_scan_progress(scan_id: int, message: str) -> dict[str, Any]:
    current = get_scan_progress(scan_id) or {}
    return set_scan_progress(scan_id, float(current.get("percent", 0.0)), message, "failed")


def cancel_scan_progress(scan_id: int, message: str = "Scan cancelado pelo usuario") -> dict[str, Any]:
    current = get_scan_progress(scan_id) or {}
    return set_scan_progress(scan_id, float(current.get("percent", 0.0)), message, "cancelled")


# === merged from services/process_registry.py ===
"""Registro central de processos ativos e eventos de cancelamento de scans.

Vive em services/ para que tanto as rotas (app.api) quanto os scanners
(app.services.*) possam usa-lo sem dependencia circular. Antes, essas
funcoes moravam em scan_routes.py e os services faziam imports tardios
da propria rota para evitar o ciclo.
"""
import threading

# scan_id -> subprocess.Popen (ou objeto com .terminate())
_active_scan_processes: dict[int, object] = {}

# scan_id -> evento sinalizado quando o usuario pede cancelamento
_cancel_events: dict[int, threading.Event] = {}


def get_cancel_event(scan_id: int) -> threading.Event:
    """Retorna (criando se preciso) o evento de cancelamento de um scan."""
    if scan_id not in _cancel_events:
        _cancel_events[scan_id] = threading.Event()
    return _cancel_events[scan_id]


def is_cancelled(scan_id: int) -> bool:
    event = _cancel_events.get(scan_id)
    return event is not None and event.is_set()


def clear_cancel_event(scan_id: int) -> None:
    _cancel_events.pop(scan_id, None)


def register_active_process(scan_id: int, process) -> None:
    _active_scan_processes[scan_id] = process


def unregister_active_process(scan_id: int) -> None:
    _active_scan_processes.pop(scan_id, None)


def get_active_process(scan_id: int):
    return _active_scan_processes.get(scan_id)


# === merged from services/scan_state.py ===

from datetime import datetime
from typing import Any


def scan_config(scan) -> dict[str, Any]:
    return dict(scan.configuracoes or {}) if isinstance(scan.configuracoes, dict) else {}


def merge_progress_metrics(current: dict[str, Any], incoming: dict[str, Any]) -> dict[str, Any]:
    """Merge scanner progress metrics (used by combined / multi-engine scans)."""
    merged = dict(current or {})

    if "mapped_urls" in incoming:
        seen = set(str(u) for u in (merged.get("mapped_urls") or []) if u)
        compact: list[str] = [str(u) for u in (merged.get("mapped_urls") or []) if u]
        for item in incoming.get("mapped_urls") or []:
            if not item:
                continue
            url = str(item)
            if url in seen:
                continue
            seen.add(url)
            compact.append(url)
        merged["mapped_urls"] = compact[-250:]

    if "req_count" in incoming and incoming["req_count"] is not None:
        merged["req_count"] = max(int(merged.get("req_count") or 0), int(incoming["req_count"]))

    if "req_rate" in incoming and incoming["req_rate"] is not None:
        merged["req_rate"] = max(float(merged.get("req_rate") or 0.0), float(incoming["req_rate"]))

    if "resp_time" in incoming and incoming["resp_time"] is not None:
        incoming_rt = int(incoming["resp_time"])
        if incoming_rt > 0:
            merged["resp_time"] = max(int(merged.get("resp_time") or 0), incoming_rt)

    return merged


def update_scan_config(
    scan,
    *,
    progress_metrics: dict[str, Any] | None = None,
    last_message: str | None = None,
    last_error: str | None = None,
    motor_results: dict[str, Any] | None = None,
    reference_scan: bool | None = None,
) -> dict[str, Any]:
    config = scan_config(scan)

    if progress_metrics:
        current = dict(config.get("progress_metrics") or {})
        config["progress_metrics"] = merge_progress_metrics(current, progress_metrics)
        config["progress_metrics"]["updated_at"] = datetime.utcnow().isoformat()

    if last_message:
        config["last_message"] = str(last_message)[:1200]

    if last_error:
        config["last_error"] = str(last_error)[:2000]

    if motor_results is not None:
        config["motor_results"] = motor_results

    if reference_scan is not None:
        config["reference_scan"] = bool(reference_scan)

    scan.configuracoes = config
    return config


def mark_scan_failed(scan, error: str) -> None:
    message = str(error)
    scan.status = "falhou"
    scan.finalizado_em = datetime.utcnow()
    update_scan_config(
        scan,
        last_error=message,
        last_message=f"Scan falhou: {message}",
    )


# === merged from services/nmap/http_prober.py ===
# Documentação leiga: documentacao-leiga/backend/servicos/nmap_service.md
"""Confirmacao ativa de servicos HTTP encontrados pelo Nmap.

Uma porta aberta com cara de web (80, 443, nome de servico http...) so e
reportada como HTTP confirmado depois de uma requisicao GET real.
Tambem tenta GET curto quando o servico e desconhecido ou diverge do
esperado pela porta (ex.: HTTP em 3306).
"""
import xml.etree.ElementTree as ET

import requests
from urllib3.exceptions import InsecureRequestWarning

requests.packages.urllib3.disable_warnings(category=InsecureRequestWarning)

HTTP_PROBE_TIMEOUT = 5
HTTP_LIKE_PORTS = {"80", "443", "8080", "8443", "8000", "8888", "9443", "3000", "5000"}
# When service is unknown, only opportunistically probe these (avoid full-port storms).
_HTTP_DISCOVERY_PORTS = frozenset({
    "21", "22", "23", "25", "53", "80", "110", "135", "139", "143", "443", "445",
    "465", "587", "993", "995", "1433", "1521", "2049", "3306", "3389", "5432",
    "5900", "6379", "8000", "8080", "8443", "8888", "9200", "9443", "27017",
    "3000", "5000",
})
# Clear non-HTTP families: skip opportunistic probe when label matches expectation.
_NON_HTTP_SERVICE_HINTS = frozenset({
    "ssh", "ftp", "sftp", "smtp", "smtps", "pop3", "pop3s", "imap", "imaps",
    "dns", "domain", "mysql", "mariadb", "postgresql", "postgres", "redis",
    "mongodb", "ms-sql-s", "ms-wbt-server", "rdp", "vnc", "telnet", "smb",
    "microsoft-ds", "netbios-ssn", "ldap", "ldaps", "snmp", "ntp", "kerberos",
    "rpcbind", "nfs", "rsync", "docker", "elasticsearch",
})


def probe_http(
    host: str,
    port_id: str,
    service: ET.Element | None,
    *,
    force: bool = False,
    opportunistic: bool = False,
) -> dict | None:
    if not force and not _looks_like_http(port_id, service):
        return None

    urls = _http_probe_urls(host, port_id, service)
    errors = []
    timeout = 2 if opportunistic else HTTP_PROBE_TIMEOUT

    for url in urls:
        try:
            response = requests.get(
                url,
                timeout=timeout,
                verify=False,
                allow_redirects=False,
                headers={"User-Agent": "Vulnix-Scanner/1.0"},
            )
            server = response.headers.get("Server")
            evidence = f"HTTP confirmado via GET {url}: status {response.status_code}"
            if server:
                evidence = f"{evidence}, Server: {server}"

            return {
                "confirmed": True,
                "attempted": True,
                "url": url,
                "status_code": response.status_code,
                "evidence": evidence,
            }
        except requests.RequestException as exc:
            errors.append(f"{url}: {exc.__class__.__name__}")

    return {
        "confirmed": False,
        "attempted": True,
        "url": urls[0] if urls else None,
        "status_code": None,
        "evidence": "HTTP nao confirmado. Tentativas: " + "; ".join(errors),
    }


def should_probe_http(
    port_id: str,
    service: ET.Element | None,
    *,
    expected_service: str | None = None,
    script_items: list[dict[str, str]] | None = None,
) -> bool:
    """Decide whether to spend a short GET on this open TCP port."""
    if _looks_like_http(port_id, service):
        return True

    if script_items:
        for item in script_items:
            script_id = str(item.get("id") or "").lower()
            if script_id.startswith("http"):
                return True

    # Sensitive / well-known non-web ports: still check for HTTP-on-wrong-port
    # even when version detection labelled them as the IANA service.
    if port_id in _HTTP_DISCOVERY_PORTS and (
        not expected_service
        or not _probe_services_compatible(expected_service, "http")
    ):
        return True

    name = _normalize_probe_service_name(service)
    if name is None:
        return False

    if name in _NON_HTTP_SERVICE_HINTS:
        if expected_service and not _probe_services_compatible(expected_service, name):
            return True
        return False

    if expected_service and not _probe_services_compatible(expected_service, name):
        return True

    return False


def effective_http_service_name(http_probe: dict | None, fallback: str) -> str:
    """When HTTP is confirmed, treat identity as http/https for catalog lookup."""
    if not http_probe or not http_probe.get("confirmed"):
        return fallback
    url = str(http_probe.get("url") or "")
    if url.lower().startswith("https://"):
        return "https"
    return "http"


def _normalize_probe_service_name(service: ET.Element | None) -> str | None:
    if service is None:
        return None
    name = (service.get("name") or "").strip().lower()
    if name in {"", "unknown", "desconhecido", "tcpwrapped"}:
        return None
    if "/" in name:
        _, name = name.split("/", 1)
    return name or None


def _probe_services_compatible(expected: str, detected: str) -> bool:
    left = expected.strip().lower()
    right = detected.strip().lower()
    if "/" in left:
        _, left = left.split("/", 1)
    if "/" in right:
        _, right = right.split("/", 1)
    http_family = {
        "http", "https", "http-proxy", "http-alt", "https-alt", "www", "http2",
    }
    if left in http_family and right in http_family:
        return True
    return left == right


def _looks_like_http(port_id: str, service: ET.Element | None) -> bool:
    if port_id in HTTP_LIKE_PORTS:
        return True
    if service is None:
        return False

    name = (service.get("name") or "").lower()
    tunnel = (service.get("tunnel") or "").lower()
    product = (service.get("product") or "").lower()

    # Se for um proxy genérico (comum no Cloudflare), não marcamos como WEB de cara
    if "proxy" in name or "proxy" in product:
        return False

    return "http" in name or "http" in product or tunnel == "ssl"


def _http_probe_urls(host: str, port_id: str, service: ET.Element | None) -> list[str]:
    host_for_url = _format_host_for_url(host)
    service_name = (service.get("name") or "").lower() if service is not None else ""
    tunnel = (service.get("tunnel") or "").lower() if service is not None else ""

    prefer_https = tunnel == "ssl" or service_name == "https" or port_id in {"443", "8443", "9443"}
    schemes = ["https", "http"] if prefer_https else ["http", "https"]

    return [f"{scheme}://{host_for_url}:{port_id}/" for scheme in schemes]


def _format_host_for_url(host: str) -> str:
    if ":" in host and not host.startswith("["):
        return f"[{host}]"
    return host


# === merged from services/nmap/parser.py ===
# Documentação leiga: documentacao-leiga/backend/servicos/nmap_service.md
"""Conversao do XML do Nmap em registros de Vulnerabilidade no banco."""
import xml.etree.ElementTree as ET

from sqlalchemy.orm import Session

from app.models.scan import Scan
from app.catalog import NetworkServiceCatalog
from app.catalog import (
    ensure_vulnerability_type,
    upsert_vulnerability,
    upsert_vulnerability_alias,
)


def extract_average_host_rtt_ms(xml_output: str) -> int:
    """Média do SRTT (µs) por host no XML do Nmap, em milissegundos."""
    if not xml_output or not xml_output.strip():
        return 0

    try:
        root = ET.fromstring(xml_output)
    except ET.ParseError:
        return 0

    srtts: list[int] = []
    for host in root.findall("host"):
        times = host.find("times")
        if times is None:
            continue
        raw = times.get("srtt")
        if raw is None:
            continue
        try:
            srtts.append(int(raw))
        except (TypeError, ValueError):
            continue

    if not srtts:
        return 0

    avg_microseconds = sum(srtts) / len(srtts)
    return max(0, int(round(avg_microseconds / 1000)))


def persist_open_ports(db: Session, scan: Scan, target_url: str, xml_output: str) -> int:
    root = ET.fromstring(xml_output)
    vulns_found = 0
    catalog = NetworkServiceCatalog(db)

    for host in root.findall("host"):
        address = _host_address(host)
        for port in host.findall("ports/port"):
            state = port.find("state")
            if state is None or state.get("state") != "open":
                continue

            protocol = port.get("protocol", "tcp")
            port_id = port.get("portid", "unknown")
            service = port.find("service")
            service_name = _service_name(service)
            service_details = _service_details(service)
            script_items = _script_items(port)
            script_outputs = _script_outputs(script_items)

            expected_service = catalog.expected_service_name(port_id, protocol)
            http_probe = None
            if protocol == "tcp" and should_probe_http(
                port_id,
                service,
                expected_service=expected_service,
                script_items=script_items,
            ):
                opportunistic = not _looks_like_http(port_id, service)
                http_probe = probe_http(
                    address,
                    port_id,
                    service,
                    force=True,
                    opportunistic=opportunistic,
                )

            effective_service = effective_http_service_name(http_probe, service_name)
            if (
                _normalize_probe_service_name(service) is None
                and not (http_probe and http_probe.get("confirmed"))
                and any(str(s.get("id") or "").lower().startswith("http") for s in script_items)
            ):
                effective_service = "http"

            profile = catalog.lookup(port_id, protocol, effective_service)
            mismatch = catalog.service_mismatch(port_id, protocol, effective_service)
            narrative = catalog.build_narrative(
                profile,
                host=address,
                port=port_id,
                protocol=protocol,
                service_name=effective_service,
                service_details=service_details,
                http_probe=http_probe,
                script_outputs=script_outputs,
                mismatch=mismatch,
            )

            evidence = (
                f"Host: {address}, Port: {port_id}, Protocol: {protocol}, "
                f"State: open, Service: {effective_service}"
            )
            if mismatch and mismatch.get("message"):
                evidence = f"{evidence}\nDivergencia: {mismatch['message']}"
            if http_probe and (
                http_probe.get("confirmed")
                or _looks_like_http(port_id, service)
            ):
                evidence = f"{evidence}\n{http_probe['evidence']}"
            if script_outputs:
                evidence = f"{evidence}\n\nScripts NSE:\n{script_outputs}"

            affected = http_probe.get("url") if http_probe and http_probe.get("confirmed") else None
            affected_url = affected or _network_location(address, port_id, protocol) or target_url

            canonical_key = f"network.port.{protocol}.{port_id}"
            external_id = f"open-port:{protocol}:{port_id}"
            finding_name = str(narrative["name"])

            vtype = ensure_vulnerability_type(
                db,
                canonical_key=canonical_key,
                name=finding_name,
                category="network",
                scope="endpoint",
                severity=str(narrative["severity"]),
                cwe_id=narrative.get("cwe_id"),
                description=str(narrative["description"]),
                impacto=str(narrative["impacto"]),
                remediation=str(narrative["remediacao"]),
                cvss_score=narrative.get("cvss_score"),
                cvss_metrics=narrative.get("cvss_metrics"),
                origin="catalog",
            )
            upsert_vulnerability_alias(
                db,
                vulnerability_type=vtype,
                source_key="nmap",
                external_id=external_id,
                external_name=finding_name,
                raw_metadata={
                    "host": address,
                    "port": port_id,
                    "protocol": protocol,
                    "service_name": effective_service,
                    "profile_key": narrative.get("profile_key"),
                    "mismatch": mismatch,
                },
            )

            _, created = upsert_vulnerability(
                db,
                scan,
                source="nmap",
                external_id=external_id,
                name=finding_name,
                severity=str(narrative["severity"]),
                confidence=100,
                description=str(narrative["description"]),
                evidence=evidence,
                url=str(affected_url)[:2048],
                remediation=str(narrative["remediacao"]),
                impacto=str(narrative["impacto"]),
                cwe_id=narrative.get("cwe_id"),
                cvss_score=narrative.get("cvss_score"),
                cvss_metrics=narrative.get("cvss_metrics"),
                parameter_key=f"{protocol}:{port_id}",
                raw_metadata={
                    "host": address,
                    "port": port_id,
                    "protocol": protocol,
                    "state": state.get("state"),
                    "reason": state.get("reason"),
                    "reason_ttl": state.get("reason_ttl"),
                    "service": _service_metadata(service),
                    "service_name": effective_service,
                    "reported_service_name": service_name,
                    "expected_service_name": expected_service,
                    "service_details": service_details,
                    "scripts": script_items,
                    "http_probe": http_probe,
                    "mismatch": mismatch,
                    "target_url": target_url,
                    "profile_key": narrative.get("profile_key"),
                    "risk_tier": narrative.get("risk_tier"),
                },
            )
            vulns_found += int(created)

    return vulns_found


def _host_address(host: ET.Element) -> str:
    address = host.find("address")
    return address.get("addr", "unknown") if address is not None else "unknown"


def _service_details(service: ET.Element | None) -> str:
    if service is None:
        return "desconhecido"

    details = [
        service.get("name", ""),
        service.get("product", ""),
        service.get("version", ""),
        service.get("extrainfo", ""),
    ]
    return " ".join(part for part in details if part) or "desconhecido"


def _service_name(service: ET.Element | None) -> str:
    if service is None:
        return "desconhecido"
    name = service.get("name") or "desconhecido"
    tunnel = service.get("tunnel")
    if tunnel:
        return f"{tunnel}/{name}"
    return name


def _script_items(port: ET.Element) -> list[dict[str, str]]:
    scripts = []
    for script in port.findall("script"):
        script_id = script.get("id", "script")
        output = script.get("output", "").strip()
        if output:
            scripts.append({"id": script_id, "output": output})
    return scripts


def _script_outputs(scripts: list[dict[str, str]]) -> str:
    return "\n".join(f"{script['id']}: {script['output']}" for script in scripts)


def _service_metadata(service: ET.Element | None) -> dict:
    if service is None:
        return {}
    return {key: value for key, value in service.attrib.items() if value not in (None, "")}


def _network_location(host: str, port_id: str, protocol: str) -> str:
    host_value = host or "unknown"
    if ":" in host_value and not host_value.startswith("["):
        host_value = f"[{host_value}]"
    return f"{host_value}:{port_id}/{protocol}"


# === merged from services/nmap/runner.py ===
# Documentação leiga: documentacao-leiga/backend/servicos/nmap_service.md
"""Execucao do nmap.exe: perfis de scan, ambiente isolado e progresso."""
import os
import re
import subprocess
import sys
import tempfile
from datetime import datetime
from urllib.parse import quote, urlparse

from sqlalchemy.orm import Session

from app.core.config import get_settings
from app.models.scan import Scan
from app.models.target import Target
from app.models.vulnerability import Vulnerabilidade
from app.models.vulnerability_catalog import VulnerabilityEvidence

settings = get_settings()

NMAP_PROGRESS_RE = re.compile(r"About\s+([0-9]+(?:\.[0-9]+)?)%\s+done", re.IGNORECASE)

# Keep network scan profiles separate from the SAST precision profiles below.
# Both domains used to share ``SCAN_PROFILES``; the later SAST declaration then
# replaced this map and a normal Port Scan failed with KeyError('nmap').
NMAP_SCAN_PROFILES = {
    "rapido": ["-F", "-sT", "-Pn", "-sV", "-T3", "--open", "--reason"],
    "nmap":   ["--top-ports", "1000", "-sT", "-Pn", "-sV", "-sC", "--script-timeout", "15s", "-T3", "--open", "--reason"],
    "full": [
        "-p", "1-65535",
        "-sT",       # TCP Connect — funciona sem Npcap (nao precisa de raw sockets)
        "-Pn",
        "-T4",
        "-sV",
        "--version-all",
        "--open",
        "--reason",
    ],
}


_WINDOWS_EXIT_CODES = {
    # 0xC000007B — STATUS_INVALID_IMAGE_FORMAT
    # O Windows encontrou uma DLL de arquitetura errada (ex: x64 carregada por
    # nmap.exe x86). nmap_process_env() ja isola o PATH, mas algum diretorio
    # com DLLs x64 (Python, PHP, Node) pode ter escapado se herdado do processo pai.
    3221225595: (
        "Nmap nao conseguiu iniciar (STATUS_INVALID_IMAGE_FORMAT).\n"
        "Uma DLL nativa de arquitetura incompativel foi carregada pelo nmap.exe (32-bit).\n"
        "O PATH do ambiente de dev contem diretórios com DLLs x64 (Python/PHP/Node) "
        "que estao conflitando com as DLLs x86 do Nmap em Tools_bin.\n"
        "O processo ja tenta isolar o PATH do nmap, mas a correcao definitiva "
        "esta sendo aplicada automaticamente. Tente o scan novamente."
    ),
    # 0xC0000135 — STATUS_DLL_NOT_FOUND
    3221225781: (
        "Nmap nao encontrou uma DLL necessaria (STATUS_DLL_NOT_FOUND).\n"
        "Reinstale o Npcap em: https://npcap.com/#download"
    ),
    # 0xC0000142 — STATUS_DLL_INIT_FAILED
    3221225794: (
        "Uma DLL do Nmap falhou ao inicializar (STATUS_DLL_INIT_FAILED).\n"
        "Reinicie o sistema e tente novamente. Se o problema persistir, reinstale o Npcap."
    ),
}


def nmap_process_env() -> dict[str, str]:
    """Return an isolated environment for nmap.exe (32-bit / x86).

    Three bugs were found in earlier versions — all fixed here:

    1. PATH case mismatch on Windows:
       os.environ.copy() produces a case-sensitive Python dict, but Windows
       environment variables are case-insensitive. The real key may be "Path"
       (not "PATH"). If we write env["PATH"] = ... while the original "Path"
       key remains, CreateProcess receives BOTH, and Windows uses the last one
       — which may be the original dirty PATH with x64 DLL directories.
       Fix: delete every PATH variant before setting the canonical "PATH".

    2. VCRUNTIME140.dll / MSVCP140.dll architecture conflict:
       nmap.exe (x86) needs the x86 MSVC runtime. The dev toolchain PATH
       (Python, PHP, Node) ships x64 versions with the same filename. With a
       clean PATH that has no inherited directories, the loader falls back to
       SysWOW64 — but not all machines have the x86 VC++ Redist there.
       Fix: vcruntime140.dll and msvcp140.dll (x86) are now copied into the
       nmap folder itself (Tools_bin/nmap/), so they are found from the
       application directory (highest priority after KnownDLLs).

    3. Npcap DLLs not found with a clean PATH:
       wpcap.dll and Packet.dll are installed by Npcap into SysWOW64/Npcap/,
       NOT into SysWOW64 directly. With a stripped PATH that only had SysWOW64,
       nmap could not find them -> STATUS_DLL_NOT_FOUND.
       Fix: include SysWOW64/Npcap/ when it exists.
    """
    env = os.environ.copy()
    nmap_dir = settings.NMAP_DIR
    system_root = env.get("SystemRoot") or env.get("WINDIR") or r"C:\Windows"
    wow64     = os.path.join(system_root, "SysWOW64")
    wow64_npcap = os.path.join(wow64, "Npcap")
    sys32     = os.path.join(system_root, "System32")

    # Fix #1 — remove every PATH variant (case-insensitive) before writing ours.
    for key in list(env.keys()):
        if key.upper() == "PATH":
            del env[key]

    path_parts = [
        nmap_dir,           # x86 DLLs bundled with nmap + vcruntime140/msvcp140 x86
        wow64_npcap,        # wpcap.dll + Packet.dll (Npcap x86 install location)
        wow64,              # x86 system DLLs
        sys32,              # WOW64 redirects this to SysWOW64 for 32-bit processes
        system_root,
    ]

    env["PATH"] = os.pathsep.join(p for p in path_parts if p and os.path.isdir(p))
    env["SystemRoot"] = system_root
    env["WINDIR"]     = system_root
    return env


def _translate_nmap_exit_code(code: int, output: str) -> str:
    """Traduz codigos de saida do nmap para mensagens legíveis em portugues."""
    if code in _WINDOWS_EXIT_CODES:
        return _WINDOWS_EXIT_CODES[code]
    return (
        f"Nmap falhou. Codigo de erro: {code} (0x{code & 0xFFFFFFFF:08X}).\n"
        f"Saida do processo:\n{output[:500] if output else '(sem saida)'}"
    )


class NmapExecutionError(RuntimeError):
    def __init__(self, message: str, output: str = "", xml_output: str = ""):
        super().__init__(message)
        self.output = output
        self.xml_output = xml_output


def normalize_target_for_nmap(target_url: str) -> str:
    raw_target = (target_url or "").strip()
    if not raw_target:
        raise ValueError("URL do alvo nao encontrada.")

    if "://" in raw_target:
        parsed = urlparse(raw_target)
        host = parsed.hostname
        if not host:
            raise ValueError("URL do alvo invalida.")
        return host

    if "/" in raw_target and raw_target.count("/") == 1 and raw_target.split("/", 1)[1].isdigit():
        return raw_target

    return raw_target.split("/", 1)[0]


def build_nmap_args(scan_type: str | None) -> list[str]:
    profile = NMAP_SCAN_PROFILES.get(scan_type or "nmap", NMAP_SCAN_PROFILES["nmap"])
    return [*profile, "--stats-every", "5s"]


class NmapService:
    def __init__(self, db: Session):
        self.db = db

    def run_scan(self, scan_id: int, standalone: bool = True):
        scan = self.db.query(Scan).filter(Scan.id == scan_id).first()
        if not scan:
            return False, 0

        if standalone:
            begin_standalone_scan(self.db, scan)
        set_scan_progress(scan_id, 1, "Scan iniciado", "running")
        vulns_found = 0

        try:
            target_url = scan.configuracoes.get("url") if scan.configuracoes else None
            if not target_url:
                target = self.db.query(Target).filter(Target.id == scan.target_id).first()
                target_url = target.url if target else None

            clean_target = normalize_target_for_nmap(target_url)
            nmap_args = build_nmap_args(scan.tipo_scan)
            set_scan_progress(scan_id, 3, f"Preparando Nmap para {clean_target}", "running")

            if is_cancelled(scan_id):
                return

            output, xml_output = self._run_nmap(scan_id, clean_target, nmap_args)
            if is_cancelled(scan_id):
                return

            scan.resultado_bruto = output

            existing_vulnerability_ids = self.db.query(Vulnerabilidade.id).filter(
                Vulnerabilidade.scan_id == scan.id
            )
            self.db.query(VulnerabilityEvidence).filter(
                VulnerabilityEvidence.vulnerability_id.in_(existing_vulnerability_ids)
            ).delete(synchronize_session=False)
            self.db.query(Vulnerabilidade).filter(
                Vulnerabilidade.scan_id == scan.id
            ).delete(synchronize_session=False)
            vulns_found = persist_open_ports(self.db, scan, str(target_url), xml_output)
            host_rtt_ms = extract_average_host_rtt_ms(xml_output)

            if standalone:
                scan.status = "concluido"
            scan.total_vulnerabilidades = vulns_found
            progress = get_scan_progress(scan_id) or {}
            service_urls = [
                str(v.url_afetada)
                for v in self.db.query(Vulnerabilidade).filter(Vulnerabilidade.scan_id == scan.id).all()
                if v.url_afetada
            ]
            update_scan_config(
                scan,
                progress_metrics={
                    "req_count": 0,
                    "req_rate": 0.0,
                    "resp_time": host_rtt_ms,
                    "mapped_urls": progress.get("mapped_urls") or service_urls[:250],
                    "open_services": vulns_found,
                },
                last_message=f"Scan concluido: {vulns_found} servicos abertos.",
            )
            if standalone:
                # O estado concluído precisa registrar o instante final para
                # que a interface consiga calcular duração e exibir “Fim”.
                finish_scan_progress(scan_id, "Scan concluido")
                scan.finalizado_em = datetime.utcnow()
            self.db.commit()
            return True, vulns_found

        except NmapExecutionError as exc:
            if is_cancelled(scan_id):
                return False, 0
            if standalone:
                scan.status = "falhou"
            scan.resultado_bruto = f"{exc.output}\n\nErro: {str(exc)}"
            if standalone:
                fail_scan_progress(scan_id, f"Scan falhou: {str(exc)}")
        except Exception as exc:
            if is_cancelled(scan_id):
                return False, 0
            if standalone:
                scan.status = "falhou"
            scan.resultado_bruto = f"Erro: {str(exc)}"
            if standalone:
                fail_scan_progress(scan_id, f"Scan falhou: {str(exc)}")

        if is_cancelled(scan_id):
            return False, 0

        if standalone:
            scan.finalizado_em = datetime.utcnow()
        scan.updated_at = datetime.utcnow()
        self.db.commit()
        return False, 0

    def _run_nmap(self, scan_id: int, clean_target: str, nmap_args: list[str]) -> tuple[str, str]:
        # ── Verificar Npcap antes de tentar rodar (apenas Windows) ───────────
        # Scans com raw sockets precisam de Npcap. O modo padrao usa -sT/-Pn
        # justamente para funcionar tambem em Windows limpo.
        if sys.platform == "win32" and not settings.NPCAP_AVAILABLE:
            # Scans que NAO precisam de Npcap: -sT, -sV sem SYN
            needs_raw = any(a in ("-sS", "-sU", "-sO", "-O", "--osscan-guess") for a in nmap_args)
            if needs_raw:
                raise NmapExecutionError(
                    "Npcap nao encontrado no sistema.\n"
                    "O Npcap e necessario para scans SYN (-sS) e deteccao de OS.\n"
                    "Instale o Npcap em: https://npcap.com/#download\n"
                    "Apos instalar, reinicie o Vulnix."
                )

        with tempfile.NamedTemporaryFile(delete=False, suffix=".xml") as xml_file:
            xml_path = xml_file.name

        command = [settings.NMAP_EXECUTABLE, *nmap_args, "-oX", xml_path, clean_target]
        output_lines: list[str] = [f"Comando: {' '.join(command)}\n"]
        creationflags = getattr(subprocess, "CREATE_NO_WINDOW", 0)

        # cwd = diretorio do nmap.exe para garantir que seus DLLs sejam encontrados
        # (libssl-3.dll, libcrypto-3.dll, wpcap.dll ficam na mesma pasta)
        nmap_cwd = settings.NMAP_DIR

        try:
            process = subprocess.Popen(
                command,
                stdout=subprocess.PIPE,
                stderr=subprocess.STDOUT,
                text=True,
                encoding="utf-8",
                errors="replace",
                bufsize=1,
                cwd=nmap_cwd,
                env=nmap_process_env(),
                creationflags=creationflags,
            )

            register_active_process(scan_id, process)

            set_scan_progress(scan_id, 5, "Nmap em execucao", "running")

            if process.stdout is None:
                raise RuntimeError("Nmap process stdout is None")
            for line in process.stdout:
                if is_cancelled(scan_id):
                    try:
                        process.terminate()
                    except Exception:
                        pass
                    break
                output_lines.append(line)
                self._update_progress_from_nmap_line(scan_id, line)

            return_code = process.wait()
            if return_code != 0:
                partial_xml = ""
                if os.path.exists(xml_path):
                    with open(xml_path, "r", encoding="utf-8", errors="replace") as file:
                        partial_xml = file.read()

                # Traduzir codigos de erro conhecidos do Windows
                error_msg = _translate_nmap_exit_code(return_code, "\n".join(output_lines))
                raise NmapExecutionError(error_msg, "".join(output_lines), partial_xml)

            if not os.path.exists(xml_path):
                raise RuntimeError("Nmap nao gerou arquivo XML de resultado.")

            with open(xml_path, "r", encoding="utf-8", errors="replace") as file:
                xml_output = file.read()

            return "".join(output_lines), xml_output
        finally:
            unregister_active_process(scan_id)
            if os.path.exists(xml_path):
                os.remove(xml_path)

    def _update_progress_from_nmap_line(self, scan_id: int, line: str):
        match = NMAP_PROGRESS_RE.search(line)
        if match:
            set_scan_progress(scan_id, float(match.group(1)), line.strip(), "running")
        elif "Initiating" in line:
            set_scan_progress(scan_id, 8, line.strip(), "running")
        elif "Completed" in line:
            set_scan_progress(scan_id, 90, line.strip(), "running")


run_nmap_scan_job = make_scan_job(
    lambda db, scan_id: NmapService(db).run_scan(scan_id)
)


# === merged from services/nuclei/templates.py ===
"""Nuclei template export backed by the offline catalog database."""


import logging
import threading
from pathlib import Path, PurePosixPath

from sqlalchemy.orm import Session

from app.core.config import Settings, get_settings
from app.models.vulnerability_catalog import VulnerabilityImportBatch, VulnerabilitySourceItem
from app.catalog import best_cached_nuclei_template_dir

logger = logging.getLogger(__name__)
_cache_lock = threading.Lock()
_cached_template_dir: Path | None = None
_cached_fingerprint: str | None = None


def _safe_destination(root: Path, relative_path: str) -> Path | None:
    normalized = str(relative_path or "").replace("\\", "/").strip("/")
    posix_path = PurePosixPath(normalized)
    if not normalized or posix_path.is_absolute():
        return None
    if any(part in {"", ".", ".."} or part.endswith(":") for part in posix_path.parts):
        return None

    destination = root.joinpath(*posix_path.parts)
    resolved_root = root.resolve()
    resolved_destination = destination.resolve()
    try:
        resolved_destination.relative_to(resolved_root)
    except ValueError:
        return None
    return destination


def _parse_csv_set(value: str) -> set[str]:
    return {part.strip().lower() for part in str(value or "").split(",") if part.strip()}


def _should_include_template(
    item: VulnerabilitySourceItem,
    *,
    severities: set[str],
    exclude_prefixes: tuple[str, ...],
) -> bool:
    if item.item_type != "template":
        return True

    severity = str(item.severity or "").strip().lower()
    if severities and severity and severity not in severities:
        return False

    relative_path = str(item.relative_path or "").replace("\\", "/").lower()
    for prefix in exclude_prefixes:
        if relative_path.startswith(prefix):
            return False
    return True


def nuclei_catalog_fingerprint(db: Session) -> str:
    batch = (
        db.query(VulnerabilityImportBatch)
        .filter(
            VulnerabilityImportBatch.source_key == "nuclei",
            VulnerabilityImportBatch.status == "success",
        )
        .order_by(VulnerabilityImportBatch.id.desc())
        .first()
    )
    if batch is None:
        return "empty"
    return str(batch.checksum or "unknown")


def _bootstrap_nuclei_catalog_if_needed(db: Session) -> None:
    has_items = (
        db.query(VulnerabilitySourceItem.id)
        .filter(VulnerabilitySourceItem.source_key == "nuclei")
        .limit(1)
        .first()
        is not None
    )
    if has_items:
        return

    from app.catalog import prepare_offline_vulnerability_catalog

    logger.info("Nuclei: catalogo offline ausente — preparando importacao embutida...")
    prepare_offline_vulnerability_catalog(db)


def export_nuclei_templates_from_db(
    db: Session,
    destination: Path,
    *,
    severities: set[str] | None = None,
    exclude_prefixes: tuple[str, ...] = (),
) -> int:
    """Restore Nuclei templates/assets from SQLite into a directory."""

    destination.mkdir(parents=True, exist_ok=True)
    restored_templates = 0
    items = db.query(VulnerabilitySourceItem).filter(
        VulnerabilitySourceItem.source_key == "nuclei",
        VulnerabilitySourceItem.item_type.in_(("template", "asset")),
    ).yield_per(500)

    for item in items:
        if not _should_include_template(
            item,
            severities=severities or set(),
            exclude_prefixes=exclude_prefixes,
        ):
            continue

        target = _safe_destination(destination, item.relative_path)
        if target is None:
            continue
        target.parent.mkdir(parents=True, exist_ok=True)

        if item.content_text is not None:
            target.write_text(item.content_text, encoding="utf-8")
        elif item.content_blob is not None:
            target.write_bytes(item.content_blob)
        else:
            continue

        if item.item_type == "template":
            restored_templates += 1

    return restored_templates


def resolve_nuclei_template_dir(db: Session, settings: Settings | None = None) -> tuple[Path, int]:
    """Return a reusable on-disk template directory and template count."""

    settings = settings or get_settings()
    _bootstrap_nuclei_catalog_if_needed(db)
    severities = _parse_csv_set(settings.NUCLEI_SEVERITIES)
    exclude_prefixes = tuple(
        prefix.strip().lower().rstrip("/") + "/"
        for prefix in settings.NUCLEI_EXCLUDE_PATH_PREFIXES.split(",")
        if prefix.strip()
    )
    fingerprint = nuclei_catalog_fingerprint(db)
    cache_root = Path(settings.DATA_DIR) / "cache" / "nuclei-templates"
    cache_dir = cache_root / fingerprint[:16]
    marker = cache_dir / ".vulnix-template-count"

    global _cached_template_dir, _cached_fingerprint
    with _cache_lock:
        if (
            _cached_template_dir is not None
            and _cached_fingerprint == fingerprint
            and _cached_template_dir.exists()
            and marker.exists()
        ):
            return _cached_template_dir, int(marker.read_text(encoding="utf-8").strip() or "0")

        if marker.exists():
            try:
                count = int(marker.read_text(encoding="utf-8").strip() or "0")
                if count > 0:
                    _cached_template_dir = cache_dir
                    _cached_fingerprint = fingerprint
                    return cache_dir, count
            except ValueError:
                pass

        logger.info("Nuclei: exportando templates filtrados para %s", cache_dir)
        count = export_nuclei_templates_from_db(
            db,
            cache_dir,
            severities=severities,
            exclude_prefixes=exclude_prefixes,
        )
        if count <= 0:
            reused = best_cached_nuclei_template_dir(Path(settings.DATA_DIR))
            if reused is not None:
                try:
                    count = int((reused / ".vulnix-template-count").read_text(encoding="utf-8").strip() or "0")
                except ValueError:
                    count = 0
                if count > 0:
                    logger.info("Nuclei: reutilizando cache local de templates (%s)", reused)
                    _cached_template_dir = reused
                    _cached_fingerprint = fingerprint
                    return reused, count

        marker.write_text(str(count), encoding="utf-8")
        _cached_template_dir = cache_dir
        _cached_fingerprint = fingerprint
        return cache_dir, count


# === merged from services/nuclei/parser.py ===
"""Parsing of Nuclei output, progress statistics and canonical persistence."""

import json
from datetime import datetime
from pathlib import Path

from sqlalchemy.orm import Session

from app.models.scan import Scan
from app.models.target import Target
from app.catalog import upsert_vulnerability

REQUEST_STAT_KEYS = {
    "requests",
    "total_requests",
    "request_count",
    "req_count",
    "http_requests",
}
RATE_STAT_KEYS = {
    "rps",
    "req_per_second",
    "requests_per_second",
    "request_rate",
    "rate",
}
LATENCY_STAT_KEYS = {
    "avg_latency_ms",
    "average_latency_ms",
    "latency_ms",
    "response_time_ms",
    "avg_response_time_ms",
}


def map_nuclei_severity(severity: str) -> str:
    severity = severity.lower()
    if severity in ["critical", "high", "medium", "low", "info"]:
        return severity
    return "info"


def _find_numeric(payload, accepted_keys: set[str]):
    if isinstance(payload, dict):
        for key, value in payload.items():
            normalized = str(key).lower().replace("-", "_")
            if normalized in accepted_keys:
                try:
                    return float(value)
                except (TypeError, ValueError):
                    pass

            found = _find_numeric(value, accepted_keys)
            if found is not None:
                return found

    if isinstance(payload, list):
        for item in payload:
            found = _find_numeric(item, accepted_keys)
            if found is not None:
                return found

    return None


def extract_nuclei_stats(payload: dict, req_count: int, req_rate: float, resp_time: int) -> tuple[int, float, int]:
    parsed_count = _find_numeric(payload, REQUEST_STAT_KEYS)
    parsed_rate = _find_numeric(payload, RATE_STAT_KEYS)
    parsed_latency = _find_numeric(payload, LATENCY_STAT_KEYS)

    return (
        int(parsed_count) if parsed_count is not None else req_count,
        float(parsed_rate) if parsed_rate is not None else req_rate,
        int(parsed_latency) if parsed_latency is not None else resp_time,
    )


def looks_like_nuclei_stats(payload: dict) -> bool:
    return (
        _find_numeric(payload, REQUEST_STAT_KEYS) is not None
        or _find_numeric(payload, RATE_STAT_KEYS) is not None
        or _find_numeric(payload, LATENCY_STAT_KEYS) is not None
    )


def persist_progress_metrics(scan: Scan, req_count: int, req_rate: float, resp_time: int) -> None:
    progress = get_scan_progress(scan.id) or {}
    config = scan.configuracoes if isinstance(scan.configuracoes, dict) else {}
    scan.configuracoes = {
        **config,
        "progress_metrics": {
            "req_count": int(req_count),
            "req_rate": float(req_rate),
            "resp_time": int(resp_time),
            "mapped_urls": progress.get("mapped_urls", []),
            "updated_at": datetime.utcnow().isoformat(),
        },
    }


def _first_identifier(value, max_length: int = 20) -> str | None:
    if isinstance(value, list):
        value = next((item for item in value if item), None)
    return str(value)[:max_length] if value else None


def _persist_nuclei_finding(db_session: Session, scan: Scan, target_url: str, finding: dict) -> int:
    info = finding.get("info") or {}
    classification = info.get("classification") or {}
    evidence_parts = []
    for label, value in (
        ("template", finding.get("template-id")),
        ("matcher", finding.get("matcher-name")),
        ("type", finding.get("type")),
        ("host", finding.get("host")),
        ("matched_at", finding.get("matched-at")),
    ):
        if value not in (None, ""):
            evidence_parts.append(f"{label}: {value}")
    if finding.get("extracted-results"):
        evidence_parts.append(f"extracted_results: {finding['extracted-results']}")

    _, created = upsert_vulnerability(
        db_session,
        scan,
        source="nuclei",
        external_id=finding.get("template-id") or finding.get("template"),
        name=info.get("name") or "Achado identificado",
        description=info.get("description") or "",
        severity=map_nuclei_severity(info.get("severity", "info")),
        cve_id=_first_identifier(classification.get("cve-id")),
        cwe_id=_first_identifier(classification.get("cwe-id")),
        url=(finding.get("matched-at") or target_url)[:2048],
        evidence="\n".join(evidence_parts),
        remediation=info.get("remediation") or "",
        impacto=info.get("impact") or None,
        cvss_score=_first_identifier(classification.get("cvss-score"), max_length=10),
        cvss_metrics=_first_identifier(classification.get("cvss-metrics"), max_length=255),
        raw_metadata={
            **finding,
            "from_catalog": True,
            "template_id": finding.get("template-id") or finding.get("template"),
        },
    )
    return int(created)


def parse_and_persist_findings(
    db_session: Session,
    scan: Scan,
    target: Target,
    target_url: str,
    output_file: str,
) -> tuple[int, list]:
    """Read JSONL output and persist only unique canonical findings."""
    vulnerabilities_added = 0
    raw_results = []
    path = Path(output_file)

    if not (path.exists() and path.stat().st_size > 0):
        return vulnerabilities_added, raw_results

    with path.open("r", encoding="utf-8") as output:
        for line in output:
            if not line.strip():
                continue
            try:
                payload = json.loads(line)
            except json.JSONDecodeError:
                continue

            findings = payload if isinstance(payload, list) else [payload]
            for finding in findings:
                if not isinstance(finding, dict):
                    continue
                raw_results.append(finding)
                vulnerabilities_added += _persist_nuclei_finding(
                    db_session, scan, target_url, finding
                )

    return vulnerabilities_added, raw_results


# === merged from services/nuclei/runner.py ===
# Documentação leiga: documentacao-leiga/backend/servicos/nuclei_service.md
"""Execucao do nuclei.exe: subprocess com timeout, cancelamento e progresso."""
import json
import logging
import re
import shutil
import subprocess
import tempfile
import threading
from datetime import datetime
from pathlib import Path

from sqlalchemy.orm import Session

from app.core.config import get_settings
from app.models.scan import Scan
from app.models.target import Target
from app.catalog import unique_vulnerability_count

logger = logging.getLogger(__name__)


def _load_scan(db_session: Session, scan_id: int) -> Scan | None:
    return db_session.query(Scan).filter(Scan.id == scan_id).first()


def run_nuclei_scan_async(scan_id: int, db_session: Session, standalone: bool = True):
    settings = get_settings()

    scan = _load_scan(db_session, scan_id)
    if not scan:
        logger.error(f"Scan {scan_id} not found.")
        if standalone:
            return
        raise RuntimeError(f"Scan {scan_id} nao encontrado para o CVE Scan.")

    scan_config = dict(scan.configuracoes or {})
    nuclei_overrides = scan_config.get("nuclei") if isinstance(scan_config.get("nuclei"), dict) else {}
    nuclei_tags = str(nuclei_overrides.get("tags") or "").strip()
    nuclei_rate_limit = nuclei_overrides.get("rate_limit")
    nuclei_concurrency = nuclei_overrides.get("concurrency")
    nuclei_scan_timeout = nuclei_overrides.get("scan_timeout_seconds")

    if standalone:
        begin_standalone_scan(db_session, scan)
    set_scan_progress(scan_id, 5, "Nuclei: preparando execucao portatil...", "running")

    target = db_session.query(Target).filter(Target.id == scan.target_id).first()
    if not target or not target.url:
        if standalone:
            scan.status = "falhou"
            scan.finalizado_em = datetime.utcnow()
            update_scan_config(scan, last_error="Nuclei falhou: alvo sem URL valida.")
            db_session.commit()
            fail_scan_progress(scan_id, "Nuclei falhou: alvo sem URL valida.")
            return False, 0
        raise RuntimeError("CVE Scan: alvo sem URL valida.")

    target_url = target.url
    nuclei_exe = settings.NUCLEI_EXECUTABLE
    if not Path(nuclei_exe).exists() and not shutil.which(nuclei_exe):
        raise RuntimeError(f"Nuclei nao encontrado em {nuclei_exe}")

    with tempfile.NamedTemporaryFile(suffix=".json", delete=False) as tmp:
        output_file = tmp.name

    try:
        logger.info(f"Starting Nuclei scan for target {target_url}")
        set_scan_progress(scan_id, 10, "Nuclei: preparando templates do catalogo offline...", "running")
        template_dir, template_count = resolve_nuclei_template_dir(db_session, settings)
        if template_count <= 0:
            raise RuntimeError("Catalogo Nuclei nao encontrado no banco offline.")

        severity_arg = settings.NUCLEI_SEVERITIES.strip()
        progress_label = f"{template_count} templates ({severity_arg})"
        if nuclei_tags:
            progress_label = f"{template_count} templates, tags={nuclei_tags}"
        set_scan_progress(
            scan_id,
            12,
            f"Nuclei: executando {progress_label} em {target_url}...",
            "running",
        )
        update_scan_config(
            scan,
            last_message=f"Nuclei: executando {progress_label} em {target_url}...",
        )
        db_session.commit()

        command = [
            nuclei_exe,
            "-u", target_url,
            "-templates", str(template_dir),
            "-severity", severity_arg,
            "-json-export", output_file,
            "-stats-json",
            "-si", "5",
            "-disable-update-check",
            "-no-interactsh",
            "-rate-limit", str(nuclei_rate_limit or settings.NUCLEI_RATE_LIMIT),
            "-concurrency", str(nuclei_concurrency or settings.NUCLEI_CONCURRENCY),
            "-bulk-size", str(settings.NUCLEI_BULK_SIZE),
            "-timeout", str(settings.NUCLEI_TIMEOUT_SECONDS),
            "-retries", "0",
        ]
        if nuclei_tags:
            command.extend(["-tags", nuclei_tags])

        scan_timeout = int(nuclei_scan_timeout or settings.NUCLEI_SCAN_TIMEOUT_SECONDS)

        # Run nuclei using Popen to allow cancellation
        creationflags = getattr(subprocess, "CREATE_NO_WINDOW", 0)
        process = subprocess.Popen(
            command,
            stdout=subprocess.PIPE,
            stderr=subprocess.STDOUT,
            text=True,
            encoding="utf-8",
            errors="replace",
            bufsize=1,
            creationflags=creationflags
        )

        register_active_process(scan_id, process)
        scan_timed_out = False

        def timeout_process() -> None:
            nonlocal scan_timed_out
            scan_timed_out = True
            try:
                process.terminate()
            except Exception:
                pass

        timeout_timer = threading.Timer(scan_timeout, timeout_process)
        timeout_timer.daemon = True
        timeout_timer.start()

        # Read output stream dynamically to keep logs flowing
        output_lines = []
        real_req_count = 0
        real_req_rate = 0.0
        real_resp_time = 0
        try:
            if process.stdout:
                for line in process.stdout:
                    if is_cancelled(scan_id):
                        try:
                            process.terminate()
                        except Exception:
                            pass
                        break

                    output_lines.append(line)
                    clean_line = line.strip()
                    if not clean_line:
                        continue

                    # Try to parse as stats JSON first. Nuclei has changed the
                    # exact field names across versions, so accept nested stats.
                    if clean_line.startswith("{"):
                        try:
                            stats = json.loads(clean_line)
                            if not isinstance(stats, dict):
                                raise ValueError("stats payload is not an object")
                            if not looks_like_nuclei_stats(stats):
                                raise ValueError("not a Nuclei stats payload")
                            real_req_count, real_req_rate, real_resp_time = extract_nuclei_stats(
                                stats,
                                real_req_count,
                                real_req_rate,
                                real_resp_time,
                            )
                            percent = min(88.0, 10.0 + len(output_lines) * 0.1)
                            progress_message = f"Nuclei: {real_req_count} reqs / {real_req_rate:.1f} rps"
                            set_scan_progress(
                                scan_id=scan_id,
                                percent=percent,
                                message=progress_message,
                                phase="running",
                                req_rate=real_req_rate,
                                resp_time=real_resp_time,
                                req_count=real_req_count,
                            )
                            fresh = db_session.query(Scan).filter(Scan.id == scan_id).first()
                            if not fresh:
                                break
                            scan = fresh
                            update_scan_config(
                                _load_scan(db_session, scan_id) or scan,
                                progress_metrics={
                                    "req_count": real_req_count,
                                    "req_rate": real_req_rate,
                                    "resp_time": real_resp_time,
                                },
                                last_message=progress_message,
                            )
                            db_session.commit()
                            continue
                        except (json.JSONDecodeError, ValueError, TypeError):
                            pass

                    # Otherwise treat line as a finding URL/log
                    found_urls = re.findall(r'https?://[^\s\"\'\>\<\,\)\]]+', clean_line)
                    percent = min(88.0, 10.0 + len(output_lines) * 0.1)
                    set_scan_progress(
                        scan_id=scan_id,
                        percent=percent,
                        message=f"Nuclei: {clean_line[:60]}",
                        phase="running",
                        req_rate=real_req_rate,
                        resp_time=real_resp_time,
                        mapped_urls=found_urls if found_urls else None,
                        req_count=real_req_count
                    )
            return_code = process.wait()
        finally:
            timeout_timer.cancel()
            unregister_active_process(scan_id)

        if scan_timed_out:
            raise RuntimeError(
                f"Nuclei excedeu o limite de {scan_timeout}s sem finalizar."
            )

        db_session.refresh(scan)
        scan = _load_scan(db_session, scan_id)
        if not scan:
            return False, 0
        if scan.status == "cancelado" or is_cancelled(scan_id):
            if standalone:
                if not scan.finalizado_em:
                    scan.finalizado_em = datetime.utcnow()
                persist_progress_metrics(scan, real_req_count, real_req_rate, real_resp_time)
                db_session.commit()
                cancel_scan_progress(scan_id, "Nuclei cancelado pelo usuario.")
            return False, 0

        output_has_results = Path(output_file).exists() and Path(output_file).stat().st_size > 0
        if return_code != 0 and not output_has_results:
            err = "".join(output_lines[-10:])
            logger.error(f"Nuclei failed: {err}")
            if standalone:
                db_session.refresh(scan)
                if scan.status != "cancelado":
                    scan.status = "falhou"
                    scan.finalizado_em = datetime.utcnow()
                    persist_progress_metrics(scan, real_req_count, real_req_rate, real_resp_time)
                    update_scan_config(scan, last_error=f"Nuclei falhou: {err[:300]}")
                    db_session.commit()
                    fail_scan_progress(scan_id, f"Nuclei falhou: {err[:300]}")
                return False, 0
            raise RuntimeError(f"Nuclei falhou: {err[:300]}")
        elif return_code != 0:
            logger.warning("Nuclei returned %s but produced an output file; parsing partial results.", return_code)

        # Parse findings
        set_scan_progress(scan_id, 75, "Nuclei: processando resultados...", "running")
        vulnerabilities_added, raw_results = parse_and_persist_findings(
            db_session, scan, target, target_url, output_file
        )

        # Commit vulnerabilities regardless of standalone mode
        db_session.commit()

        if standalone:
            scan.resultado_bruto = json.dumps(raw_results)
            scan.total_vulnerabilidades = unique_vulnerability_count(db_session, scan.id)
            scan.status = "concluido"
            if not scan.iniciado_em:
                scan.iniciado_em = datetime.utcnow()
            scan.finalizado_em = datetime.utcnow()
            persist_progress_metrics(scan, real_req_count, real_req_rate, real_resp_time)
            update_scan_config(scan, last_message=f"Scan do Nuclei finalizado ({scan.total_vulnerabilidades} vulns unicas).")
            db_session.commit()
            finish_scan_progress(scan_id, f"Scan do Nuclei finalizado ({scan.total_vulnerabilidades} vulns unicas).")

        return True, vulnerabilities_added

    except Exception as e:
        logger.error(f"Error running Nuclei: {e}")
        db_session.rollback()
        if standalone:
            scan = _load_scan(db_session, scan_id)
            if scan and scan.status != "cancelado":
                scan.status = "falhou"
                scan.finalizado_em = datetime.utcnow()
                persist_progress_metrics(scan, 0, 0.0, 0)
                update_scan_config(scan, last_error=f"Erro no Nuclei: {str(e)}")
                db_session.commit()
                fail_scan_progress(scan_id, f"Erro no Nuclei: {str(e)}")
            elif scan:
                if not scan.finalizado_em:
                    scan.finalizado_em = datetime.utcnow()
                db_session.commit()
                cancel_scan_progress(scan_id, "Nuclei cancelado pelo usuario.")
        else:
            raise
        return False, 0
    finally:
        clear_cancel_event(scan_id)
        if Path(output_file).exists():
            try:
                Path(output_file).unlink()
            except OSError:
                pass


run_nuclei_scan_job = make_scan_job(
    lambda db, scan_id: run_nuclei_scan_async(scan_id, db, standalone=True)
)


# === merged from services/owasp/client.py ===
# Documentação leiga: documentacao-leiga/backend/servicos/owasp_service.md
"""Cliente HTTP da API local do OWASP: autenticacao, paginacao e consultas."""
import hashlib
import json
import logging
import time
from pathlib import Path

import requests
import urllib3

from app.core.config import Settings, get_settings

urllib3.disable_warnings(urllib3.exceptions.InsecureRequestWarning)

logger = logging.getLogger(__name__)

OWASP_PROFILES = {
    "full": "11111111-1111-1111-1111-111111111111",
    "highrisk": "11111111-1111-1111-1111-111111111112",
    "sqli": "11111111-1111-1111-1111-111111111113",
    "xss": "11111111-1111-1111-1111-111111111116",
    "passwords": "11111111-1111-1111-1111-111111111115",
    "crawl": "11111111-1111-1111-1111-111111111117",
}


def _base_url(settings) -> str:
    base_url = (settings.OWASP_API_URL or f"https://{settings.OWASP_HOST}:{settings.OWASP_PORT}").rstrip("/")
    if not base_url.endswith("/api/v1"):
        base_url = f"{base_url}/api/v1"
    return base_url


def _password_hash(settings) -> str:
    if settings.OWASP_PASSWORD_HASH:
        return settings.OWASP_PASSWORD_HASH
    if settings.OWASP_PASSWORD:
        return hashlib.sha256(settings.OWASP_PASSWORD.encode("utf-8")).hexdigest()
    return ""


def _parse_ini_file(path: Path) -> dict[str, str]:
    values: dict[str, str] = {}
    if not path.exists():
        return values
    for line in path.read_text("utf-8", errors="ignore").splitlines():
        if "=" in line and not line.startswith(("[", "#")):
            key, value = line.split("=", 1)
            values[key.strip()] = value.strip()
    return values


def _owasp_portable_roots(settings: Settings | None = None) -> list[Path]:
    settings = settings or get_settings()
    roots: list[Path] = []
    bundled = Path(settings.BASE_DIR) / "Tools_bin" / "owasp"
    if bundled.exists():
        roots.append(bundled)

    launcher = settings.OWASP_LAUNCHER
    if launcher:
        launcher_root = Path(launcher).resolve().parent
        if not any(str(launcher_root).lower() == str(root.resolve()).lower() for root in roots if root.exists()):
            roots.append(launcher_root)

    if settings.SCANNER_TOOLS_DIR:
        tool_root = Path(settings.SCANNER_TOOLS_DIR).expanduser()
        for candidate in (tool_root / "owasp", tool_root):
            if candidate.exists() and candidate not in roots:
                roots.append(candidate)

    seen: set[str] = set()
    unique_roots: list[Path] = []
    for root in roots:
        key = str(root.resolve() if root.exists() else root).lower()
        if key in seen:
            continue
        seen.add(key)
        if root.exists():
            unique_roots.append(root)
    return unique_roots


def _load_portable_owasp_config(settings: Settings | None = None) -> tuple[str, str]:
    settings = settings or get_settings()
    for root in _owasp_portable_roots(settings):
        config_path = root / "config.json"
        email = ""
        password_hash = ""
        if config_path.exists():
            try:
                payload = json.loads(config_path.read_text(encoding="utf-8"))
            except json.JSONDecodeError:
                payload = {}
            email = str(payload.get("email") or "").strip()
            password_hash = str(payload.get("pw_hash") or payload.get("password_hash") or "").strip()

        if not email:
            for ini_name in ("settings.ini", "settings.ini.original"):
                ini_values = _parse_ini_file(root / "data" / ini_name)
                email = str(ini_values.get("admin_email") or "").strip()
                if email:
                    break

        if email and password_hash:
            logger.info("Credenciais OWASP carregadas do pacote portatil em %s", root)
            return email, password_hash
    return "", ""


def resolve_owasp_credentials(settings: Settings | None = None) -> tuple[str, str]:
    """Resolve email + hash SHA-256 da senha para /me/login."""

    settings = settings or get_settings()
    email = str(settings.OWASP_EMAIL or "").strip()
    password_hash = _password_hash(settings)

    if email and password_hash:
        return email, password_hash

    portable_email, portable_hash = _load_portable_owasp_config(settings)
    if not email:
        email = portable_email
    if not password_hash:
        password_hash = portable_hash

    if not email or not password_hash:
        raise RuntimeError(
            "Credenciais do OWASP nao configuradas. Defina OWASP_EMAIL e OWASP_PASSWORD "
            "ou instale o motor portatil com config.json (launcher owasp)."
        )
    return email, password_hash


def _auth_headers(token: str) -> dict[str, str]:
    return {
        "X-Auth": token,
        "x-auth": token,
        "Cookie": f"ui_session={token}",
        "Content-Type": "application/json",
    }


def _verify_api_token(base_url: str, token: str) -> bool:
    if not token:
        return False
    try:
        response = requests.get(
            f"{base_url}/targets?l=1",
            headers={
                "X-Auth": token,
                "x-auth": token,
                "Cookie": f"ui_session={token}",
            },
            verify=False,
            timeout=8,
        )
        return response.status_code in (200, 201, 204)
    except Exception:
        return False


def get_owasp_auth_token(base_url: str, api_key: str, email: str, password_hash: str) -> str:
    if api_key and _verify_api_token(base_url, api_key):
        return api_key

    if not email or not password_hash:
        email, password_hash = resolve_owasp_credentials()

    resp = requests.post(
        f"{base_url}/me/login",
        json={"email": email, "password": password_hash},
        verify=False,
        timeout=15,
    )
    if resp.status_code not in (200, 201, 204):
        raise RuntimeError(f"Login OWASP falhou: HTTP {resp.status_code} - {resp.text[:300]}")

    token = resp.headers.get("X-Auth") or resp.headers.get("x-auth")
    if not token:
        raise RuntimeError("Login OWASP nao retornou header X-Auth.")
    return token


def _request_json(method: str, url: str, headers: dict[str, str], **kwargs) -> dict:
    for attempt in range(4):
        resp = requests.request(method, url, headers=headers, verify=False, timeout=kwargs.get("timeout", 20), **kwargs)
        if resp.status_code == 429:
            retry_after = resp.headers.get("Retry-After")
            try:
                delay = int(retry_after) if retry_after else 3
            except ValueError:
                delay = 3
            logger.warning("OWASP API retornou 429 (Too Many Requests). Aguardando %s segundos (tentativa %s/3)...", delay, attempt + 1)
            time.sleep(delay)
            continue
        if resp.status_code not in (200, 201, 202, 204):
            raise RuntimeError(f"{method} {url} falhou: HTTP {resp.status_code} - {resp.text[:500]}")
        if not resp.text.strip():
            return {}
        return resp.json()
    raise RuntimeError(f"{method} {url} falhou por excesso de 429 (Too Many Requests)")


def _paginate(base_url: str, headers: dict[str, str], path: str, key: str, limit: int = 100) -> list[dict]:
    items: list[dict] = []
    cursor = None
    for _ in range(200):
        params = {"l": limit}
        if cursor:
            params["c"] = cursor
        data = _request_json("GET", f"{base_url}{path}", headers, params=params)
        items.extend(data.get(key, []))
        cursors = data.get("pagination", {}).get("cursors", [])
        next_cursor = cursors[1] if len(cursors) > 1 else None
        if not next_cursor or next_cursor == cursor:
            break
        cursor = next_cursor
    return items


def _profile_id(profile: str) -> str:
    value = (profile or "full").strip()
    mapped = OWASP_PROFILES.get(value.lower())
    return mapped or value


def _find_or_create_target(base_url: str, headers: dict[str, str], target_url: str) -> str:
    normalized = target_url.rstrip("/")
    for item in _paginate(base_url, headers, "/targets", "targets", limit=100):
        if (item.get("address") or "").rstrip("/") == normalized:
            return item["target_id"]

    payload = {"address": target_url, "description": "Scan disparado via Vulnix", "type": "default"}
    created = _request_json("POST", f"{base_url}/targets", headers, json=payload)
    target_id = created.get("target_id")
    if not target_id:
        raise RuntimeError(f"OWASP nao retornou target_id ao criar target: {created}")
    return target_id


def _fetch_statistics(base_url: str, headers: dict[str, str], scan_id: str, session_id: str | None) -> dict:
    if not session_id:
        return {}
    try:
        return _request_json(
            "GET",
            f"{base_url}/scans/{scan_id}/results/{session_id}/statistics",
            headers,
            timeout=10,
        )
    except Exception:
        return {}


def _fetch_vulnerabilities(base_url: str, headers: dict[str, str], scan_id: str, session_id: str | None) -> list[dict]:
    if not session_id:
        return []
    try:
        return _paginate(
            base_url,
            headers,
            f"/scans/{scan_id}/results/{session_id}/vulnerabilities",
            "vulnerabilities",
            limit=100,
        )
    except Exception:
        return []


def _fetch_vulnerability_details(
    base_url: str,
    headers: dict[str, str],
    scan_id: str,
    session_id: str,
    vuln: dict,
) -> dict:
    vuln_id = vuln.get("vuln_id")
    if not vuln_id:
        return vuln

    paths = [
        f"/scans/{scan_id}/results/{session_id}/vulnerabilities/{vuln_id}",
        f"/vulnerabilities/{vuln_id}",
    ]
    for path in paths:
        try:
            data = _request_json("GET", f"{base_url}{path}", headers, timeout=15)
            detail = data.get("vulnerability", data)
            return {**vuln, **detail}
        except Exception:
            continue
    return vuln


# === merged from services/owasp/crawl_data.py ===
"""Mapa de site do Acunetix via API crawldata (/results/{id}/crawldata/...)."""

import logging
from urllib.parse import urljoin, urlparse


logger = logging.getLogger(__name__)


def resolve_result_id(
    base_url: str,
    headers: dict[str, str],
    owasp_scan_id: str,
    session_id: str | None,
) -> str | None:
    if session_id:
        return str(session_id)
    try:
        data = _request_json("GET", f"{base_url}/scans/{owasp_scan_id}/results", headers, timeout=15)
        results = data.get("results") or []
        if not results:
            return None
        first = results[0]
        return str(first.get("result_id") or first.get("scan_session_id") or "")
    except Exception as exc:
        logger.debug("resolve_result_id failed for %s: %s", owasp_scan_id, exc)
        return None


def _origin(target_url: str) -> str:
    parsed = urlparse(target_url)
    if not parsed.scheme or not parsed.netloc:
        return target_url.rstrip("/")
    return f"{parsed.scheme}://{parsed.netloc}"


def location_to_url(target_url: str, location: dict, details_url: str | None = None) -> str | None:
    if details_url and str(details_url).startswith("http"):
        return str(details_url).strip()
    path = str(location.get("path") or "").strip()
    name = str(location.get("name") or "").strip()
    if path.startswith("http"):
        return path
    base = _origin(target_url)
    if path:
        return urljoin(base + "/", path.lstrip("/"))
    if name and name not in ("/", "."):
        return urljoin(base + "/", name.lstrip("/"))
    return base + "/"


def _fetch_location_url(
    base_url: str,
    headers: dict[str, str],
    owasp_scan_id: str,
    result_id: str,
    loc_id: int,
) -> str | None:
    try:
        data = _request_json(
            "GET",
            f"{base_url}/scans/{owasp_scan_id}/results/{result_id}/crawldata/{loc_id}",
            headers,
            timeout=10,
        )
        url = data.get("url")
        return str(url).strip() if url else None
    except Exception:
        return None


def fetch_crawl_urls(
    base_url: str,
    headers: dict[str, str],
    owasp_scan_id: str,
    session_id: str | None,
    target_url: str,
    *,
    max_urls: int = 500,
    max_folder_visits: int = 250,
) -> list[str]:
    """Percorre a arvore crawldata do Acunetix e retorna URLs de arquivos."""
    result_id = resolve_result_id(base_url, headers, owasp_scan_id, session_id)
    if not result_id:
        return []

    urls: list[str] = []
    seen_urls: set[str] = set()
    visited_folders: set[int] = set()
    queue: list[int] = [0]

    while queue and len(urls) < max_urls and len(visited_folders) < max_folder_visits:
        loc_id = queue.pop(0)
        if loc_id in visited_folders:
            continue
        visited_folders.add(loc_id)

        try:
            children = _paginate(
                base_url,
                headers,
                f"/scans/{owasp_scan_id}/results/{result_id}/crawldata/{loc_id}/children",
                "locations",
                limit=100,
            )
        except Exception as exc:
            logger.warning("Acunetix crawldata children loc_id=%s: %s", loc_id, exc)
            continue

        for child in children:
            loc_type = str(child.get("loc_type") or "").lower()
            child_id = child.get("loc_id")
            if loc_type == "folder":
                if child_id is not None:
                    queue.append(int(child_id))
                continue
            if loc_type != "file":
                continue

            url = location_to_url(target_url, child)
            if not url and child_id is not None:
                url = _fetch_location_url(base_url, headers, owasp_scan_id, result_id, int(child_id))
            if not url or url in seen_urls:
                continue
            seen_urls.add(url)
            urls.append(url)

    return urls


def merge_mapped_urls(*groups: list[str] | None, limit: int = 500) -> list[str]:
    merged: list[str] = []
    seen: set[str] = set()
    for group in groups:
        if not group:
            continue
        for item in group:
            if not item:
                continue
            url = str(item).strip()
            if not url or url in seen:
                continue
            seen.add(url)
            merged.append(url)
            if len(merged) >= limit:
                return merged
    return merged


# === merged from services/owasp/parser.py ===
# Documentação leiga: documentacao-leiga/backend/servicos/owasp_service.md
"""Tratamento dos achados do OWASP: severidade, limpeza de HTML e persistencia."""
import re
from datetime import datetime
from typing import Any

from sqlalchemy.orm import Session

from app.models.scan import Scan
from app.models.target import Target
from app.catalog import upsert_vulnerability


def map_owasp_severity(severity: int | str | None) -> str:
    try:
        sev = int(severity or 0)
    except (TypeError, ValueError):
        sev = 0
    return {4: "critical", 3: "high", 2: "medium", 1: "low", 0: "info"}.get(sev, "info")


def _confidence_percent(value: Any) -> int | None:
    if value is None:
        return None
    if isinstance(value, (int, float)):
        return max(0, min(100, int(value)))
    normalized = str(value).strip().lower().replace("%", "")
    if normalized.isdigit():
        return max(0, min(100, int(normalized)))
    return {
        "confirmed": 100,
        "certain": 100,
        "high": 90,
        "medium": 70,
        "low": 40,
    }.get(normalized)


def _strip_html(value: Any) -> str:
    if value is None:
        return ""
    text = str(value)
    text = re.sub(r"<br\s*/?>", "\n", text, flags=re.I)
    text = re.sub(r"</p\s*>", "\n", text, flags=re.I)
    text = re.sub(r"<[^>]+>", "", text)
    return re.sub(r"\n{3,}", "\n\n", text).strip()


def _severity_counts_label(current_session: dict) -> str:
    counts = current_session.get("severity_counts") or {}
    normalized = {
        "critical": int(counts.get("critical") or 0),
        "high": int(counts.get("high") or 0),
        "medium": int(counts.get("medium") or 0),
        "low": int(counts.get("low") or 0),
        "info": int(counts.get("info") or 0),
    }
    total = sum(normalized.values())
    return (
        f"{total} vulns "
        f"(C{normalized['critical']} H{normalized['high']} "
        f"M{normalized['medium']} L{normalized['low']} I{normalized['info']})"
    )


def _statistics_progress(statistics: dict) -> int:
    main = (((statistics.get("scanning_app") or {}).get("wvs") or {}).get("main") or {})
    value = main.get("progress") or statistics.get("progress") or 0
    try:
        return max(0, min(100, int(value or 0)))
    except (TypeError, ValueError):
        return 0


def _to_model_fields(finding: dict, target_url: str) -> dict:
    nome = (finding.get("vt_name") or finding.get("name") or "OWASP Finding")[:500]
    tags = finding.get("tags") or []
    cve_id = next((tag.upper() for tag in tags if isinstance(tag, str) and tag.upper().startswith("CVE-")), None)
    cwe_id = next((tag.upper() for tag in tags if isinstance(tag, str) and tag.upper().startswith("CWE-")), None)

    evidence_parts = []
    for label, key in (
        ("vuln_id", "vuln_id"),
        ("confidence", "confidence"),
        ("parametro", "affects_detail"),
        ("status", "status"),
    ):
        value = finding.get(key)
        if value not in (None, ""):
            evidence_parts.append(f"{label}: {value}")

    details = finding.get("details") or finding.get("request") or finding.get("impact") or ""
    if details:
        evidence_parts.append(_strip_html(details))

    description = (
        finding.get("description")
        or finding.get("long_description")
        or finding.get("vt_description")
        or ""
    )
    remediation = finding.get("recommendation") or finding.get("remediation") or ""
    impacto = finding.get("impact") or finding.get("issue_background_detail") or ""

    return {
        "nome": nome,
        "descricao": _strip_html(description),
        "impacto": _strip_html(impacto),
        "severidade": map_owasp_severity(finding.get("severity")),
        "confianca": _confidence_percent(finding.get("confidence")),
        "cve_id": (cve_id or None),
        "cwe_id": (cwe_id or None),
        "external_id": (
            finding.get("vt_id")
            or finding.get("vuln_id")
            or finding.get("check_id")
            or finding.get("key")
            or nome
        ),
        "parameter_key": finding.get("affects_detail") or finding.get("parameter"),
        "url_afetada": (finding.get("affects_url") or target_url)[:2048],
        "evidencia": "\n".join(part for part in evidence_parts if part),
        "sugestao_ia": _strip_html(remediation),
    }


def _persist_owasp_findings(
    db_session: Session,
    scan: Scan,
    target: Target,
    target_url: str,
    findings: list[dict],
    base_url: str,
    headers: dict[str, str],
    owasp_scan_id: str,
    session_id: str | None,
    fetch_details: bool,
) -> tuple[int, list[dict]]:
    vulnerabilities_added = 0
    detailed_findings: list[dict] = []

    for finding in findings:
        full_finding = finding
        if fetch_details and session_id:
            full_finding = _fetch_vulnerability_details(base_url, headers, owasp_scan_id, session_id, finding)
        detailed_findings.append(full_finding)
        fields = _to_model_fields(full_finding, target_url)

        _, created = upsert_vulnerability(
            db_session,
            scan,
            source="owasp",
            name=fields["nome"],
            description=fields["descricao"],
            severity=fields["severidade"],
            confidence=fields["confianca"],
            external_id=fields["external_id"],
            cve_id=fields["cve_id"],
            cwe_id=fields["cwe_id"],
            url=fields["url_afetada"],
            evidence=fields["evidencia"],
            remediation=fields["sugestao_ia"],
            impacto=fields["impacto"] or None,
            parameter_key=fields["parameter_key"],
            raw_metadata=full_finding,
        )
        vulnerabilities_added += int(created)

    return vulnerabilities_added, detailed_findings


# === merged from services/owasp/runner.py ===
# Documentação leiga: documentacao-leiga/backend/servicos/owasp_service.md
"""Orquestracao do scan OWASP: disparo, polling ate estado terminal e persistencia."""
import json
import logging
import time
from datetime import datetime

from sqlalchemy.orm import Session

from app.core.config import get_settings
from app.models.scan import Scan
from app.models.target import Target
from app.models.vulnerability import Vulnerabilidade
from app.catalog import unique_vulnerability_count

logger = logging.getLogger(__name__)

TERMINAL_STATES = {"completed", "failed", "aborted", "timed_out"}


def _numeric_metric(data, aliases: set[str]) -> float | None:
    if isinstance(data, dict):
        for key, value in data.items():
            if str(key).lower() in aliases and isinstance(value, (int, float)):
                return float(value)
        for value in data.values():
            metric = _numeric_metric(value, aliases)
            if metric is not None:
                return metric
    elif isinstance(data, list):
        for value in data:
            metric = _numeric_metric(value, aliases)
            if metric is not None:
                return metric
    return None


def run_owasp_scan_async(
    scan_id: int,
    db_session: Session,
    standalone: bool = True,
    ensure_service: bool = True,
):
    settings = get_settings()

    scan = db_session.query(Scan).filter(Scan.id == scan_id).first()
    if not scan:
        logger.error("Scan %s not found.", scan_id)
        return False, 0

    if standalone:
        begin_standalone_scan(db_session, scan)

    set_scan_progress(scan_id, 5, "Iniciando comunicacao com OWASP API...", "running")

    try:
        if ensure_service and not ensure_owasp_running():
            raise RuntimeError("API portatil do OWASP nao ficou disponivel.")

        target = db_session.query(Target).filter(Target.id == scan.target_id).first()
        if not target or not target.url:
            raise RuntimeError("URL do alvo nao configurada.")

        target_url = target.url
        config = dict(scan.configuracoes or {})
        profile_name = str(config.get("owasp_profile") or settings.OWASP_PROFILE or "full").strip().lower()
        profile_id = _profile_id(profile_name)
        config["owasp_profile"] = profile_name
        owasp_state = dict(config.get("owasp") or {})
        owasp_state.update({"profile": profile_name, "profile_id": profile_id})
        config["owasp"] = owasp_state
        scan.configuracoes = config
        db_session.commit()
        base_url = _base_url(settings)
        email, password_hash = resolve_owasp_credentials(settings)
        token = get_owasp_auth_token(
            base_url,
            settings.OWASP_API_KEY,
            email,
            password_hash,
        )
        headers = _auth_headers(token)

        set_scan_progress(scan_id, 10, "OWASP: verificando target...", "running")
        owasp_target_id = _find_or_create_target(base_url, headers, target_url)
        owasp_state["target_id"] = owasp_target_id
        config["owasp"] = owasp_state
        scan.configuracoes = config
        db_session.commit()

        set_scan_progress(scan_id, 15, "OWASP: disparando scan...", "running")
        created_scan = _request_json(
            "POST",
            f"{base_url}/scans",
            headers,
            json={
                "target_id": owasp_target_id,
                "profile_id": profile_id,
                "schedule": {"disable": False, "start_date": None, "time_sensitive": False},
            },
        )
        owasp_scan_id = created_scan.get("scan_id")
        if not owasp_scan_id:
            raise RuntimeError(f"OWASP nao retornou scan_id: {created_scan}")
        owasp_state["scan_id"] = owasp_scan_id
        owasp_state["status"] = "starting"
        config["owasp"] = owasp_state
        scan.configuracoes = config
        db_session.commit()

        started_at = time.time()
        session_id = None
        terminal_status = "unknown"
        vulnerabilities_added = 0
        last_live_total = 0
        total_reqs = 0
        last_req_rate = 0.0
        last_resp_time = 0
        last_mapped_urls = []
        poll_tick = 0
        while True:
            if is_cancelled(scan_id):
                try:
                    _request_json("POST", f"{base_url}/scans/{owasp_scan_id}/abort", headers, timeout=5)
                except Exception:
                    pass
                break

            if time.time() - started_at > settings.OWASP_SCAN_TIMEOUT_SECONDS:
                raise RuntimeError(f"Timeout aguardando OWASP scan {owasp_scan_id}.")

            time.sleep(max(2, int(settings.OWASP_POLL_SECONDS)))
            scan_data = _request_json("GET", f"{base_url}/scans/{owasp_scan_id}", headers)
            current_session = scan_data.get("current_session", {}) or {}
            terminal_status = (current_session.get("status") or scan_data.get("status") or "unknown").lower()
            session_id = current_session.get("scan_session_id") or session_id
            owasp_state["status"] = terminal_status
            if session_id:
                owasp_state["session_id"] = session_id
            config = dict(scan.configuracoes or {})
            config["owasp"] = owasp_state
            scan.configuracoes = config

            try:
                progress = int(current_session.get("progress") or scan_data.get("progress") or 0)
            except (TypeError, ValueError):
                progress = 0

            statistics = _fetch_statistics(base_url, headers, owasp_scan_id, session_id)
            stats_progress = _statistics_progress(statistics)
            real_progress = max(progress, stats_progress)

            live_findings = _fetch_vulnerabilities(base_url, headers, owasp_scan_id, session_id)
            if live_findings:
                new_count, _ = _persist_owasp_findings(
                    db_session,
                    scan,
                    target,
                    target_url,
                    live_findings,
                    base_url,
                    headers,
                    owasp_scan_id,
                    session_id,
                    fetch_details=False,
                )
                vulnerabilities_added += new_count
                last_live_total = len(live_findings)

            display_progress = 100 if terminal_status in TERMINAL_STATES else min(max(real_progress, 15), 99)
            real_req_count = _numeric_metric(
                statistics,
                {"requests", "request_count", "requests_count", "total_requests", "http_requests"},
            )
            real_req_rate = _numeric_metric(
                statistics,
                {"requests_per_second", "request_rate", "req_rate"},
            )
            real_resp_time = _numeric_metric(
                statistics,
                {"average_response_time", "avg_response_time", "response_time"},
            )
            if real_req_count is not None:
                total_reqs = max(total_reqs, int(real_req_count))
            if real_req_rate is not None:
                last_req_rate = round(real_req_rate, 1)
            if real_resp_time is not None:
                last_resp_time = int(real_resp_time)

            vuln_urls = [f.get("affects_url") for f in live_findings if f.get("affects_url")] if live_findings else []
            poll_tick += 1
            crawl_urls: list[str] = []
            if session_id and (poll_tick % 3 == 0 or terminal_status in TERMINAL_STATES):
                try:
                    crawl_urls = fetch_crawl_urls(
                        base_url,
                        headers,
                        str(owasp_scan_id),
                        str(session_id) if session_id else None,
                        target_url,
                    )
                except Exception as exc:
                    logger.debug("fetch_crawl_urls: %s", exc)
            last_mapped_urls = merge_mapped_urls(crawl_urls, vuln_urls, last_mapped_urls)
            mapped_for_progress = last_mapped_urls or None

            message = (
                f"OWASP [{profile_name}]: {terminal_status} ({real_progress}%) | "
                f"{_severity_counts_label(current_session)} | {last_live_total} resultados"
                + (f" | {len(last_mapped_urls)} URLs mapeadas" if last_mapped_urls else "")
            )
            set_scan_progress(
                scan_id,
                display_progress,
                message,
                "running",
                req_rate=last_req_rate,
                resp_time=last_resp_time,
                mapped_urls=mapped_for_progress,
                req_count=total_reqs
            )
            update_scan_config(
                scan,
                progress_metrics={
                    "req_count": total_reqs,
                    "req_rate": last_req_rate,
                    "resp_time": last_resp_time,
                    "mapped_urls": last_mapped_urls,
                },
                last_message=message,
            )
            db_session.commit()

            if terminal_status in TERMINAL_STATES:
                break

        findings = _fetch_vulnerabilities(base_url, headers, owasp_scan_id, session_id)
        new_count, detailed_findings = _persist_owasp_findings(
            db_session,
            scan,
            target,
            target_url,
            findings,
            base_url,
            headers,
            owasp_scan_id,
            session_id,
            fetch_details=True,
        )
        vulnerabilities_added += new_count
        scanner_total = len(findings) if findings else vulnerabilities_added
        unique_total = unique_vulnerability_count(db_session, scan.id)

        if session_id:
            try:
                final_crawl = fetch_crawl_urls(
                    base_url,
                    headers,
                    str(owasp_scan_id),
                    str(session_id),
                    target_url,
                )
                vuln_urls = [f.get("affects_url") for f in (findings or []) if f.get("affects_url")]
                last_mapped_urls = merge_mapped_urls(final_crawl, vuln_urls, last_mapped_urls)
            except Exception as exc:
                logger.warning("Final crawl fetch failed: %s", exc)

        failed_terminal = terminal_status in {"failed", "aborted", "timed_out"}
        ok = terminal_status == "completed" or (scanner_total > 0 and not failed_terminal)
        config = dict(scan.configuracoes or {})
        owasp_state["status"] = terminal_status
        owasp_state["findings"] = scanner_total
        config["owasp"] = owasp_state
        scan.configuracoes = config
        if standalone:
            db_session.refresh(scan)
            if scan.status == "cancelado":
                scan.total_vulnerabilidades = db_session.query(Vulnerabilidade).filter(
                    Vulnerabilidade.scan_id == scan.id
                ).count()
                update_scan_config(
                    scan,
                    progress_metrics={
                        "req_count": total_reqs,
                        "req_rate": last_req_rate,
                        "resp_time": last_resp_time,
                        "mapped_urls": last_mapped_urls,
                    },
                    last_message="Scan do OWASP cancelado pelo usuario.",
                )
                db_session.commit()
                return False, scanner_total

            scan.resultado_bruto = json.dumps(detailed_findings, ensure_ascii=False)
            scan.total_vulnerabilidades = unique_total
            scan.status = "concluido" if ok else "falhou"
            scan.finalizado_em = datetime.utcnow()
            update_scan_config(
                scan,
                progress_metrics={
                    "req_count": total_reqs,
                    "req_rate": last_req_rate,
                    "resp_time": last_resp_time,
                    "mapped_urls": last_mapped_urls,
                },
                last_message=f"Scan do OWASP finalizado ({unique_total} vulns unicas).",
                last_error=f"OWASP terminou com status {terminal_status}." if not ok else None,
            )
            db_session.commit()
            finish_scan_progress(scan_id, f"Scan do OWASP finalizado ({unique_total} vulns unicas).")

        return ok, unique_total if standalone else vulnerabilities_added

    except Exception as exc:
        logger.error("Error running OWASP scan: %s", exc, exc_info=True)
        db_session.rollback()
        if standalone:
            scan.status = "falhou"
            scan.finalizado_em = datetime.utcnow()
            update_scan_config(scan, last_error=f"Erro no OWASP: {str(exc)}")
            db_session.commit()
            fail_scan_progress(scan_id, f"Erro no OWASP: {str(exc)}")
        return False, 0
    finally:
        clear_cancel_event(scan_id)


run_owasp_scan_job = make_scan_job(
    lambda db, scan_id: run_owasp_scan_async(scan_id, db, standalone=True)
)


# === merged from services/owaspr_service.py ===
# DocumentaÃ§Ã£o leiga: documentacao-leiga/backend/servicos/owaspr_service.md
import time
import requests
from datetime import datetime
from sqlalchemy.orm import Session
from app.core.config import get_settings
from app.models.scan import Scan
from app.models.vulnerability import Vulnerabilidade
from app.catalog import unique_vulnerability_count, upsert_vulnerability

settings = get_settings()


def _owaspr_task_id_from_location(location: str | None) -> str | None:
    if not location:
        return None
    location = str(location).strip()
    if not location:
        return None
    if location.isdigit():
        return location
    return location.rstrip("/").split("/")[-1] or None


def _owaspr_req_rate(req_count: int, last_req_count: int, elapsed_seconds: float) -> float:
    if elapsed_seconds <= 0:
        return 0.0
    delta = max(req_count - last_req_count, 0)
    return round(delta / elapsed_seconds, 2)


def _owaspr_scan_idle(metrics: dict) -> bool:
    return (
        int(metrics.get("crawl_requests_queued") or 0) == 0
        and int(metrics.get("audit_queue_items_waiting") or 0) == 0
        and int(metrics.get("audit_queue_items_completed") or 0) > 0
    )


def _owaspr_confidence_percent(value):
    if value is None:
        return None
    normalized = str(value).strip().lower()
    if normalized in {"certain", "100", "confirmed"}:
        return 100
    if normalized in {"firm", "80"}:
        return 80
    if normalized in {"tentative", "50"}:
        return 50
    if normalized.isdigit():
        percent = int(normalized)
        return max(0, min(100, percent))
    return None


def _burp_target_scope(target_url: str) -> tuple[str, int, str]:
    """Return the exact scheme/host/port scope for a web audit task."""
    parsed = urlparse(target_url if "://" in target_url else f"http://{target_url}")
    if parsed.scheme not in {"http", "https"} or not parsed.hostname:
        raise ValueError("A URL do alvo precisa usar HTTP ou HTTPS e conter um host valido.")

    hostname = parsed.hostname.lower()
    port = parsed.port or (443 if parsed.scheme == "https" else 80)
    host_for_url = f"[{hostname}]" if ":" in hostname else hostname
    path = parsed.path or "/"
    scope_prefix = f"{parsed.scheme}://{host_for_url}:{port}{path}"
    return hostname, port, scope_prefix


def _burp_url_in_scope(candidate_url: str | None, target_url: str) -> bool:
    """Keep Burp results and telemetry limited to the authorized target."""
    if not candidate_url:
        return False
    try:
        target = urlparse(target_url if "://" in target_url else f"http://{target_url}")
        candidate = urlparse(str(candidate_url))
        target_port = target.port or (443 if target.scheme == "https" else 80)
        candidate_port = candidate.port or (443 if candidate.scheme == "https" else 80)
        target_path = target.path or "/"
        candidate_path = candidate.path or "/"
        path_matches = target_path == "/" or candidate_path == target_path
        return (
            candidate.scheme in {"http", "https"}
            and candidate.hostname
            and candidate.hostname.lower() == (target.hostname or "").lower()
            and candidate_port == target_port
            and candidate.scheme == target.scheme
            and path_matches
        )
    except ValueError:
        return False


def _burp_api_root(settings) -> str:
    """Build the local REST API root without exposing credentials in logs."""
    base_url = settings.BURP_API_URL.rstrip("/")
    if base_url.endswith("/v0.1"):
        return base_url

    api_key = str(getattr(settings, "BURP_API_KEY", "") or "").strip()
    insecure_mode = bool(getattr(settings, "BURP_API_INSECURE_MODE", True))
    if api_key and not insecure_mode:
        return f"{base_url}/{quote(api_key, safe='')}/v0.1"
    return f"{base_url}/v0.1"

class BurpService:
    def __init__(self, db: Session):
        self.db = db
        self.base_url = settings.BURP_API_URL.rstrip('/')
        self.api_root = _burp_api_root(settings)
        self.headers = {}

    def run_scan(self, scan_id: int, standalone: bool = True, ensure_service: bool = True):
        scan = self.db.query(Scan).filter(Scan.id == scan_id).first()
        if not scan:
            return

        if standalone:
            begin_standalone_scan(self.db, scan)

        set_scan_progress(scan_id, 5, "Auditoria web: iniciando a API local...", "running")

        try:
            return self._run_scan_body(scan_id, scan, standalone, ensure_service)
        except Exception as e:
            if standalone:
                scan.status = "falhou"
                update_scan_config(scan, last_error=f"Erro na auditoria web: {str(e)}")
                fail_scan_progress(scan_id, f"Erro na auditoria web: {str(e)}")
                return False, 0
            raise
        finally:
            clear_cancel_event(scan_id)
            if standalone:
                scan.finalizado_em = datetime.utcnow()
                self.db.commit()

    def _run_scan_body(self, scan_id: int, scan: Scan, standalone: bool, ensure_service: bool):
        if ensure_service:
            runtime = burp_runtime_status()
            if not runtime["launchable"]:
                raise RuntimeError(
                    "A Auditoria web não está disponível neste pacote. "
                    "Abra Configurações e Diagnósticos para concluir a preparação."
                )
            if not ensure_burp_running():
                raise RuntimeError(
                    "Não foi possível iniciar a Auditoria web. "
                    "Abra Configurações e Diagnósticos, confirme a preparação local e tente novamente."
                )

        # The target record is authoritative. Other engines update the shared
        # scan configuration while Full is running, so a copied `url` value
        # could otherwise point the web audit at a different host or IP.
        from app.models.target import Target
        target = self.db.query(Target).filter(Target.id == scan.target_id).first()
        target_url = target.url if target else None
        if not target_url and scan.configuracoes and isinstance(scan.configuracoes, dict):
            target_url = scan.configuracoes.get("url")

        if not target_url:
            raise ValueError("URL do alvo nao configurada para o scan e nao encontrada no target.")

        # 1. Iniciar o scan na API REST v0.1 do Burp.
        endpoint = f"{self.api_root}/scan"
        _target_host, _target_port, scope_prefix = _burp_target_scope(target_url)
        # The API's scope is intentionally exact: same scheme, host and port;
        # no subdomains and no links to third-party hosts.
        payload = {
            "urls": [target_url],
            "scope": {
                "include": [{"rule": scope_prefix}],
                "exclude": [],
            },
        }
        
        response = self._start_scan_when_project_is_ready(scan_id, endpoint, payload)
        
        task_id = _owaspr_task_id_from_location(response.headers.get("Location"))
        
        if not task_id:
            raise RuntimeError("A API de auditoria web não retornou o identificador da tarefa.")

        config = dict(scan.configuracoes or {})
        owaspr_config = dict(config.get("owaspr") or {})
        owaspr_config["task_id"] = task_id
        config["owaspr"] = owaspr_config
        scan.configuracoes = config
        self.db.commit()

        set_scan_progress(scan_id, 10, f"Auditoria web iniciada (ID: {task_id}). Monitorando...", "running")
        update_scan_config(scan, last_message=f"Auditoria web iniciada (ID: {task_id}).")
        self.db.commit()

        # 2. Monitorar em loop
        vulns_count = 0
        last_req_count = 0
        last_poll_at = time.monotonic()
        last_mapped_urls = []
        last_message = f"Scan web iniciado (ID: {task_id})."
        final_status = "unknown"
        idle_polls = 0
        poll_interval = max(2, int(settings.BURP_POLL_SECONDS))
        scan_deadline = time.monotonic() + max(60, int(settings.BURP_SCAN_TIMEOUT_SECONDS))
        while True:
            if is_cancelled(scan_id):
                try:
                    requests.delete(f"{endpoint}/{task_id}", headers=self.headers, timeout=5)
                except Exception:
                    pass
                break

            if time.monotonic() >= scan_deadline:
                raise RuntimeError(
                    "A auditoria web excedeu o tempo máximo configurado antes de finalizar a tarefa."
                )

            status_resp = requests.get(f"{endpoint}/{task_id}", headers=self.headers, timeout=10)
            if status_resp.status_code != 200:
                raise RuntimeError(f"A API de auditoria web retornou HTTP {status_resp.status_code} ao consultar a tarefa: {status_resp.text[:300]}")
            
            data = status_resp.json()
            status = data.get('scan_status', 'unknown')
            final_status = status
            metrics = data.get('scan_metrics', {}) or {}
            caption = metrics.get('crawl_and_audit_caption') or ''
            config = dict(scan.configuracoes or {})
            owaspr_config = dict(config.get("owaspr") or {})
            owaspr_config["status"] = status
            config["owaspr"] = owaspr_config
            scan.configuracoes = config
            
            # Calculo de progresso
            crawl_items = data.get('crawl_items', [])
            audit_items = data.get('audit_queue_items', [])
            total = len(crawl_items) + len(audit_items)
            finished = len([i for i in crawl_items if i.get('status') == 'crawled'])
            
            owaspr_progress = metrics.get('crawl_and_audit_progress')
            if isinstance(owaspr_progress, (int, float)) and owaspr_progress > 0:
                prog = owaspr_progress
            elif total > 0:
                prog = (finished / total) * 100
            else:
                prog = 100 if status == 'succeeded' else 10
            
            # Garantir que o progresso no backend reflita o status
            display_prog = min(max(prog, 10), 99) if status != 'succeeded' else 100
            new_vulns = self._persist_results(scan, data, target_url, update_scan_total=False)
            vulns_count += new_vulns
            live_issues = len(data.get('issue_events', []))
            req_count = int(metrics.get('crawl_requests_made') or 0) + int(metrics.get('audit_requests_made') or 0)
            now = time.monotonic()
            req_rate = _owaspr_req_rate(req_count, last_req_count, now - last_poll_at)
            last_poll_at = now
            mapped_urls = []
            for item in crawl_items:
                candidate = f"{item.get('host', '')}{item.get('path', '')}"
                if _burp_url_in_scope(candidate, target_url):
                    mapped_urls.append(candidate)
            progress_pct = metrics.get('crawl_and_audit_progress')
            waiting = int(metrics.get('audit_queue_items_waiting') or 0)
            message = f"Auditoria web: {status.capitalize()} | {live_issues} achados | {req_count} requisições"
            if isinstance(progress_pct, (int, float)) and progress_pct > 0:
                message = f"{message} | {int(progress_pct)}%"
            if waiting > 0:
                message = f"{message} | fila audit: {waiting}"
            if caption:
                message = f"{message} | {caption}"
            last_req_count = req_count
            last_mapped_urls = mapped_urls
            last_message = message
            set_scan_progress(
                scan_id,
                display_prog,
                message,
                "running",
                req_count=req_count,
                req_rate=req_rate,
                mapped_urls=mapped_urls,
            )
            update_scan_config(
                scan,
                progress_metrics={
                    "req_count": req_count,
                    "req_rate": req_rate,
                    "resp_time": 0,
                    "mapped_urls": mapped_urls,
                },
                last_message=message,
            )
            self.db.commit()

            if status == 'paused':
                caption_lower = (caption or "").lower()
                if "could not connect" in caption_lower or "seed url" in caption_lower:
                    raise RuntimeError(
                        "A auditoria web não conseguiu acessar a URL inicial do alvo. "
                        "Verifique conectividade, proxy e autorizacao de escopo."
                    )
                if self._paused_without_work(metrics, audit_items):
                    reason = caption or "A auditoria web pausou a tarefa sem itens auditáveis pendentes."
                    raise RuntimeError(f"A auditoria web pausou o scan: {reason}")

            if status == 'auditing' and _owaspr_scan_idle(metrics):
                idle_polls += 1
            else:
                idle_polls = 0

            if status in ['succeeded', 'failed'] or (
                status == 'auditing' and idle_polls >= 3 and isinstance(progress_pct, (int, float)) and progress_pct >= 100
            ):
                if status == 'auditing':
                    final_status = 'succeeded'
                break
            
            time.sleep(poll_interval)

        if final_status == "failed":
            raise RuntimeError(last_message or "A auditoria web finalizou a tarefa com erro.")

        if standalone:
            self.db.refresh(scan)
            if scan.status == "cancelado":
                scan.total_vulnerabilidades = self.db.query(Vulnerabilidade).filter(
                    Vulnerabilidade.scan_id == scan.id
                ).count()
                update_scan_config(scan, last_message="Scan cancelado pelo usuario.")
                return False, vulns_count

            scan.total_vulnerabilidades = self.db.query(Vulnerabilidade).filter(
                Vulnerabilidade.scan_id == scan.id
            ).count()
            scan.status = "concluido"
            update_scan_config(
                scan,
                progress_metrics={
                    "req_count": last_req_count,
                    "req_rate": 0.0,
                    "resp_time": 0,
                    "mapped_urls": last_mapped_urls,
                },
                last_message=f"Auditoria web finalizada com sucesso. {scan.total_vulnerabilidades} achados.",
            )
            finish_scan_progress(scan_id, "Auditoria web finalizada com sucesso")
        return True, vulns_count

    def _start_scan_when_project_is_ready(self, scan_id: int, endpoint: str, payload: dict) -> requests.Response:
        deadline = time.time() + min(settings.BURP_START_TIMEOUT_SECONDS, 120)
        attempt = 0

        while True:
            attempt += 1
            response = requests.post(endpoint, headers=self.headers, json=payload, timeout=10)

            if response.status_code == 201:
                return response

            body = response.text or ""
            project_loading = (
                response.status_code == 500
                and "project not yet loaded" in body.lower()
            )

            if not project_loading or time.time() >= deadline:
                raise RuntimeError(f"Erro ao iniciar scan web: HTTP {response.status_code} - {body}")

            set_scan_progress(
                scan_id,
                min(9, 5 + attempt),
                "A API de auditoria web abriu, aguardando o projeto carregar...",
                "running",
            )
            time.sleep(3)

    def _paused_without_work(self, metrics: dict, audit_items: list) -> bool:
        return (
            int(metrics.get('crawl_requests_queued') or 0) == 0
            and int(metrics.get('audit_queue_items_waiting') or 0) == 0
            and len(audit_items or []) == 0
        )

    def _persist_results(self, scan, data, target_url, update_scan_total: bool = True):
        issues = data.get('issue_events', [])
        vulns_count = 0
        
        # Removido: Limpeza de vulnerabilidades anteriores, pois apagava os achados do Nuclei no modo combinado.

        for event in issues:
            issue = event.get('issue', {})
            
            severity_map = {
                "high": "high",
                "medium": "medium",
                "low": "low",
                "info": "info",
                "information": "info",
                "informational": "info",
                "critical": "critical",
            }
            severity = severity_map.get(issue.get('severity', '').lower(), "info")
            
            nome = issue.get('name', 'Vulnerabilidade web')[:500]
            issue_origin = issue.get('origin')
            if isinstance(issue_origin, dict):
                issue_origin = issue_origin.get('url') or issue_origin.get('host')
            issue_path = issue.get('path') or ''
            if issue.get('url'):
                affected = issue.get('url')
            elif issue_origin:
                affected = f"{str(issue_origin).rstrip('/')}/{str(issue_path).lstrip('/')}"
            else:
                affected = target_url
            url_afetada = str(affected)[:2048]
            if not _burp_url_in_scope(url_afetada, target_url):
                logger.warning("Resultado web fora do escopo autorizado ignorado: %s", url_afetada)
                continue
            remediation = issue.get('remediation_background') or issue.get('remediation_detail') or ''
            confidence = _owaspr_confidence_percent(issue.get('confidence'))
            now = datetime.utcnow()
            
            _, created = upsert_vulnerability(
                self.db,
                scan,
                source="owaspr",
                external_id=(
                    issue.get('type')
                    or issue.get('issue_type')
                    or issue.get('issueType')
                    or issue.get('serial_number')
                    or issue.get('id')
                ),
                name=nome,
                severity=severity,
                confidence=confidence,
                cwe_id=issue.get('cwe_id') or issue.get('cwe'),
                description=issue.get('issue_background', '').replace('<p>', '').replace('</p>', ''),
                evidence=f"Caminho: {issue.get('path')}\nConfianca: {issue.get('confidence')}",
                url=url_afetada,
                remediation=remediation.replace('<p>', '').replace('</p>', ''),
                parameter_key=issue.get('parameter') or issue.get('insertion_point'),
                raw_metadata=event,
            )
            vulns_count += int(created)
        
        if update_scan_total:
            scan.total_vulnerabilidades = unique_vulnerability_count(self.db, scan.id)
        self.db.commit()
        return vulns_count

run_burp_scan_job = make_scan_job(
    lambda db, scan_id: BurpService(db).run_scan(scan_id)
)

# Nomes históricos mantidos apenas para as rotas e registros já existentes;
# o executor é o BurpService acima.
OWASPRService = BurpService
run_owaspr_scan_job = run_burp_scan_job


# === merged from services/subfinder_service.py ===
# Documentação leiga: documentacao-leiga/backend/servicos/subfinder_service.md
import json
import logging
import os
import shutil
import subprocess
import tempfile
from datetime import datetime
from pathlib import Path
from urllib.parse import urlparse

from sqlalchemy.orm import Session
from app.core.config import get_settings
from app.models.scan import Scan
from app.models.target import Target
from app.models.vulnerability import Vulnerabilidade

logger = logging.getLogger(__name__)


def _root_domain(url: str) -> str:
    parsed = urlparse(url if "://" in url else f"http://{url}")
    return (parsed.hostname or url).strip()


def _resolve_subfinder_executable() -> str:
    settings = get_settings()
    executable = settings.SUBFINDER_EXECUTABLE
    if Path(executable).exists() or shutil.which(executable):
        return executable
    raise RuntimeError(
        "Subfinder nao encontrado no pacote. Execute scripts/lib/Install-Subfinder.ps1 "
        "ou defina SUBFINDER_EXECUTABLE_PATH."
    )


def run_subfinder_scan_async(scan_id: int, db: Session, standalone: bool = True):
    scan = db.query(Scan).filter(Scan.id == scan_id).first()
    if not scan:
        return False, 0

    target = db.query(Target).filter(Target.id == scan.target_id).first()
    if not target or not target.url:
        if standalone:
            scan.status = "falhou"
            scan.finalizado_em = datetime.utcnow()
            update_scan_config(scan, last_error="Subfinder: target sem URL")
            db.commit()
        fail_scan_progress(scan_id, "Subfinder: target sem URL")
        return False, 0

    if standalone:
        begin_standalone_scan(db, scan)

    root = _root_domain(target.url)
    set_scan_progress(scan_id, 5, f"Subfinder: enumerando subdomínios de {root}...", "running")

    with tempfile.NamedTemporaryFile(suffix=".json", delete=False) as tmp:
        out_path = tmp.name

    try:
        subfinder_exe = _resolve_subfinder_executable()
        cmd = [subfinder_exe, "-d", root, "-silent", "-json", "-o", out_path]
        creationflags = getattr(subprocess, "CREATE_NO_WINDOW", 0)
        process = subprocess.Popen(
            cmd,
            stdout=subprocess.PIPE,
            stderr=subprocess.STDOUT,
            text=True,
            encoding="utf-8",
            errors="replace",
            creationflags=creationflags,
            cwd=str(Path(subfinder_exe).parent) if Path(subfinder_exe).exists() else None,
        )

        register_active_process(scan_id, process)

        try:
            found_count = 0
            found_subs: list[str] = []
            if process.stdout:
                for line in process.stdout:
                    if is_cancelled(scan_id):
                        try:
                            process.terminate()
                        except Exception:
                            pass
                        break
                    clean = line.strip()
                    if not clean:
                        continue
                    found_subs.append(clean)
                    found_count += 1
                    percent = min(85.0, 5.0 + found_count * 2.0)
                    message = f"Subfinder: {found_count} subdomínios encontrados"
                    set_scan_progress(
                        scan_id,
                        percent,
                        message,
                        "running",
                        mapped_urls=[clean],
                        req_count=found_count,
                    )
                    update_scan_config(
                        scan,
                        progress_metrics={"req_count": found_count, "req_rate": 0.0, "resp_time": 0},
                        last_message=message,
                    )
                    db.commit()
            ret = process.wait()
        finally:
            unregister_active_process(scan_id)

        db.refresh(scan)
        if scan.status == "cancelado" or is_cancelled(scan_id):
            if standalone:
                update_scan_config(scan, last_message="Subfinder cancelado pelo usuario.")
                db.commit()
            return False, 0

        hosts_from_file: list[str] = []
        if Path(out_path).exists() and Path(out_path).stat().st_size > 0:
            with open(out_path, "r", encoding="utf-8") as f:
                for line in f:
                    line = line.strip()
                    if not line:
                        continue
                    try:
                        rec = json.loads(line)
                        host = rec.get("host") or rec.get("subdomain")
                    except json.JSONDecodeError:
                        host = line
                    if host:
                        hosts_from_file.append(str(host))

        if not hosts_from_file and found_subs:
            for line in found_subs:
                try:
                    rec = json.loads(line)
                    host = rec.get("host") or rec.get("subdomain")
                except json.JSONDecodeError:
                    host = line
                if host:
                    hosts_from_file.append(str(host))

        if ret != 0 and not hosts_from_file:
            tail = "\n".join(found_subs[-5:])
            raise RuntimeError(
                f"Subfinder encerrou com codigo {ret} sem resultados."
                + (f" Saida: {tail[:300]}" if tail else "")
            )

        # Persist findings as low-severity informational vulns
        vulns_added = 0
        seen_hosts: set[str] = set()
        for host in hosts_from_file:
            if host in seen_hosts:
                continue
            seen_hosts.add(host)
            exists = db.query(Vulnerabilidade).filter_by(
                scan_id=scan_id, target_id=target.id, url_afetada=host
            ).first()
            if exists:
                now = datetime.utcnow()
                exists.last_seen = now
                exists.updated_at = now
                continue
            now = datetime.utcnow()
            db.add(Vulnerabilidade(
                scan_id=scan_id,
                target_id=target.id,
                nome=f"Subdomínio descoberto: {host}",
                descricao=f"Subdomínio enumerado pelo Subfinder para {root}.",
                severidade="info",
                url_afetada=host,
                evidencia=f"Subfinder output: {host}",
                last_seen=now,
                created_at=now,
                updated_at=now,
            ))
            vulns_added += 1

        db.commit()

        if standalone:
            scan.total_vulnerabilidades = db.query(Vulnerabilidade).filter(
                Vulnerabilidade.scan_id == scan_id
            ).count()
            scan.status = "concluido"
            scan.finalizado_em = datetime.utcnow()
            update_scan_config(
                scan,
                progress_metrics={
                    "req_count": len(seen_hosts),
                    "req_rate": 0.0,
                    "resp_time": 0,
                    "mapped_urls": sorted(seen_hosts),
                },
                last_message=f"Subfinder concluido: {vulns_added} subdominios.",
            )
            db.commit()
            finish_scan_progress(scan_id, f"Subfinder concluído: {vulns_added} subdomínios.")

        return True, vulns_added
    except Exception as e:
        logger.error("[Subfinder] erro: %s", e, exc_info=True)
        if standalone:
            db.refresh(scan)
            if scan.status != "cancelado":
                scan.status = "falhou"
                scan.finalizado_em = datetime.utcnow()
                update_scan_config(scan, last_error=f"Subfinder falhou: {e}")
                db.commit()
                fail_scan_progress(scan_id, f"Subfinder falhou: {e}")
        return False, 0
    finally:
        clear_cancel_event(scan_id)
        if Path(out_path).exists():
            try:
                os.unlink(out_path)
            except OSError:
                pass


run_subfinder_scan_job = make_scan_job(
    lambda db, scan_id: run_subfinder_scan_async(scan_id, db, standalone=True)
)


# === merged from services/combined_service.py ===
# DocumentaÃ§Ã£o leiga: documentacao-leiga/backend/servicos/combined_service.md
"""
combined_service.py
===================
Orquestra o perfil Full usando rede, discovery, CVEs e auditoria web.
Cada módulo roda em sua própria sessão de banco para evitar conflito entre
threads, e o status final do scan é consolidado no fim.
"""

import json
import logging
import threading
import time
from datetime import datetime

from app.core.config import get_settings
from app.core.database import SessionLocal
from app.models.scan import Scan
from app.catalog import unique_vulnerability_count

logger = logging.getLogger(__name__)

SCANNER_LABELS = {
    "nmap": "Port Scan",
    "subdomain": "Discovery",
    "nuclei": "CVE Scan",
    "owaspr": "Auditoria web",
}


def _labels(names: list[str]) -> str:
    return ", ".join(SCANNER_LABELS.get(name, name) for name in names) if names else "nenhum"


def _friendly_combined_error() -> str:
    return (
        "Nao foi possivel concluir a varredura completa. "
        "Verifique se os servicos internos estao disponiveis e tente novamente."
    )


def _sync_combined_live_progress(scan_id: int) -> None:
    """Push merged DB metrics into progress_store while Full scan threads run."""
    db = SessionLocal()
    try:
        scan = db.query(Scan).filter(Scan.id == scan_id).first()
        if not scan or scan.status != "em_progresso":
            return

        config = dict(scan.configuracoes or {}) if isinstance(scan.configuracoes, dict) else {}
        metrics = config.get("progress_metrics") if isinstance(config.get("progress_metrics"), dict) else {}
        live = get_scan_progress(scan_id) or {}
        percent = float(live.get("percent") or 10)
        message = str(
            live.get("message")
            or config.get("last_message")
            or "Varredura completa em execucao..."
        )
        mapped = metrics.get("mapped_urls") if isinstance(metrics.get("mapped_urls"), list) else []

        set_scan_progress(
            scan_id,
            percent,
            message,
            "running",
            req_count=int(metrics.get("req_count") or 0),
            req_rate=float(metrics.get("req_rate") or 0.0),
            resp_time=int(metrics.get("resp_time") or 0),
            mapped_urls=mapped or None,
        )
    finally:
        db.close()


def _combined_progress_watcher(scan_id: int, threads: list[threading.Thread]) -> None:
    while any(thread.is_alive() for thread in threads):
        if is_cancelled(scan_id):
            break
        _sync_combined_live_progress(scan_id)
        time.sleep(2)
    _sync_combined_live_progress(scan_id)


def run_combined_scan_async(scan_id: int):
    """Executa Port Scan + Discovery + CVE Scan + auditoria web."""
    settings = get_settings()
    db_session = SessionLocal()
    try:
        scan = db_session.query(Scan).filter(Scan.id == scan_id).first()
        if not scan:
            logger.error("Combined scan %s not found.", scan_id)
            return

        scan.status = "em_progresso"
        scan.iniciado_em = datetime.utcnow()
        scan.total_vulnerabilidades = 0
        db_session.commit()

        set_scan_progress(scan_id, 2, "Iniciando varredura completa...", "running")
        set_scan_progress(scan_id, 5, "Verificando modulos locais de analise...", "running")

        results = {
            "nmap": (False, 0),
            "subdomain": (False, 0),
            "nuclei": (False, 0),
            "owaspr": (False, 0),
        }
        errors: dict[str, str] = {}

        # O Port Scan roda primeiro, antes de os módulos seguintes persistirem
        # seus próprios resultados no mesmo scan.
        nmap_db = SessionLocal()
        try:
            set_scan_progress(scan_id, 8, "[1/4] Port Scan: iniciando...", "running")
            results["nmap"] = NmapService(nmap_db).run_scan(scan_id, standalone=False)
            set_scan_progress(
                scan_id,
                20,
                f"[1/4] Port Scan: concluído ({results['nmap'][1]} achados)",
                "running",
            )
        except Exception as exc:
            errors["nmap"] = str(exc)
            logger.error("[Port Scan] Erro: %s", exc, exc_info=True)
        finally:
            nmap_db.close()

        if is_cancelled(scan_id):
            return

        owaspr_ok = ensure_burp_running(timeout=settings.BURP_START_TIMEOUT_SECONDS)

        if not owaspr_ok:
            logger.warning("[Combined] Auditoria web indisponível; seguindo sem ela.")

        set_scan_progress(scan_id, 22, "Módulos verificados. Iniciando as análises restantes...", "running")

        prep_db = SessionLocal()
        try:

            _, template_count = resolve_nuclei_template_dir(prep_db, settings)
            if template_count <= 0:
                logger.warning("[Combined] Nuclei templates indisponiveis antes do scan paralelo.")
            else:
                logger.info("[Combined] Nuclei templates prontos (%s).", template_count)
        except Exception as exc:
            logger.warning("[Combined] Falha ao preparar templates Nuclei: %s", exc)
        finally:
            prep_db.close()

        def run_nuclei():
            if is_cancelled(scan_id):
                return
            db = SessionLocal()
            try:
                set_scan_progress(scan_id, 45, "[3/4] CVE Scan: iniciando...", "running")
                ok, count = run_nuclei_scan_async(scan_id, db, standalone=False)
                results["nuclei"] = (ok, count)
                set_scan_progress(scan_id, 65, f"[3/4] CVE Scan: concluído ({count} achados)", "running")
            except Exception as exc:
                errors["nuclei"] = str(exc)
                logger.error("[CVE Scan] Erro: %s", exc, exc_info=True)
            finally:
                db.close()

        def run_subdomain():
            if is_cancelled(scan_id):
                return
            db = SessionLocal()
            try:
                set_scan_progress(scan_id, 68, "[2/4] Discovery: iniciando...", "running")
                ok, count = run_subfinder_scan_async(scan_id, db, standalone=False)
                results["subdomain"] = (ok, count)
                set_scan_progress(scan_id, 45, f"[2/4] Discovery: concluído ({count} achados)", "running")
            except Exception as exc:
                errors["subdomain"] = str(exc)
                logger.error("[Discovery] Erro: %s", exc, exc_info=True)
            finally:
                db.close()

        def run_web_audit():
            if is_cancelled(scan_id):
                return
            if not owaspr_ok:
                set_scan_progress(scan_id, 70, "[4/4] Auditoria web: pulada (serviço indisponível)", "running")
                return
            db = SessionLocal()
            try:
                set_scan_progress(scan_id, 70, "[4/4] Auditoria web: iniciando...", "running")
                ok, count = BurpService(db).run_scan(scan_id, standalone=False, ensure_service=False)
                results["owaspr"] = (ok, count)
                set_scan_progress(scan_id, 95, f"[4/4] Auditoria web: concluída ({count} achados)", "running")
            except Exception as exc:
                errors["owaspr"] = str(exc)
                logger.error("[Auditoria web] Erro: %s", exc, exc_info=True)
            finally:
                db.close()

        # Keep Nuclei isolated from the web audit. Both engines actively
        # exercise the same target and running them together can make the
        # target throttle or reset one worker, producing false failures.
        run_nuclei()
        threads = [
            threading.Thread(target=run_subdomain, name="scanner-subdomain", daemon=True),
            threading.Thread(target=run_web_audit, name="scanner-web-audit", daemon=True),
        ]
        for thread in threads:
            thread.start()
        watcher = threading.Thread(
            target=_combined_progress_watcher,
            args=(scan_id, threads),
            name=f"combined-progress-{scan_id}",
            daemon=True,
        )
        watcher.start()
        for thread in threads:
            thread.join()
        watcher.join(timeout=3)

        scanners_ok = [name for name, (ok, _) in results.items() if ok]
        scanners_fail = sorted(set(errors) | {name for name, (ok, _) in results.items() if not ok})

        db_final = SessionLocal()
        try:
            scan_final = db_final.query(Scan).filter(Scan.id == scan_id).first()
            if scan_final and scan_final.status != "cancelado":
                total_vulns = unique_vulnerability_count(db_final, scan_id)
                scan_final.total_vulnerabilidades = total_vulns
                scan_final.status = "concluido" if scanners_ok else "falhou"
                scan_final.finalizado_em = datetime.utcnow()
                motor_results = {
                    key: {"ok": value[0], "count": value[1]}
                    for key, value in results.items()
                }
                scan_final.resultado_bruto = json.dumps({
                    "scanners": {
                        key: {"ok": value[0], "vulns": value[1]}
                        for key, value in results.items()
                    },
                    "errors": errors,
                })
                config = dict(scan_final.configuracoes or {})
                metrics = config.get("progress_metrics") if isinstance(config.get("progress_metrics"), dict) else {}
                update_scan_config(
                    scan_final,
                    progress_metrics=metrics,
                    motor_results=motor_results,
                    last_error=_friendly_combined_error() if scanners_fail and not scanners_ok else None,
                    last_message=(
                        f"Varredura completa: {total_vulns} achados | "
                        f"OK: [{_labels(scanners_ok)}] | "
                        f"Falha: [{_labels(scanners_fail)}]"
                    ),
                )
                db_final.commit()
            else:
                total_vulns = unique_vulnerability_count(db_final, scan_id)
        finally:
            db_final.close()

        if not is_cancelled(scan_id):
            if scanners_ok:
                finish_scan_progress(
                    scan_id,
                    f"Varredura completa: {total_vulns} achados | OK: [{_labels(scanners_ok)}] | Falha: [{_labels(scanners_fail)}]",
                )
            else:
                fail_scan_progress(scan_id, _friendly_combined_error())
        logger.info("[Combined] Scan %s finalizado. Total vulns: %s", scan_id, total_vulns)

    except Exception as exc:
        logger.error("[Combined] Erro critico: %s", exc, exc_info=True)
        try:
            db_session.rollback()
            scan = db_session.query(Scan).filter(Scan.id == scan_id).first()
            if scan and scan.status != "cancelado":
                scan.status = "falhou"
                scan.finalizado_em = datetime.utcnow()
                update_scan_config(scan, last_error=_friendly_combined_error())
                db_session.commit()
        except Exception:
            pass
        if not is_cancelled(scan_id):
            fail_scan_progress(scan_id, _friendly_combined_error())
    finally:
        clear_cancel_event(scan_id)
        db_session.close()


# === merged from services/scanner_runtime.py ===
# DocumentaÃ§Ã£o leiga: documentacao-leiga/backend/servicos/scanner_runtime.md
import atexit
import logging
import importlib.util
import os
import shutil
import socket
import subprocess
import sys
import threading
import time
from pathlib import Path

from app.core.config import get_settings

logger = logging.getLogger(__name__)

_managed_launcher_scripts: set[Path] = set()
_managed_processes: list[object] = []
_managed_stop_callbacks: list[object] = []
_managed_cleanup_images: set[str] = set()
_registry_lock = threading.Lock()


class _ManagedPid:
    def __init__(self, pid: int):
        self.pid = pid

    def terminate(self) -> None:
        if sys.platform == "win32":
            subprocess.run(
                ["taskkill", "/F", "/T", "/PID", str(self.pid)],
                stdout=subprocess.DEVNULL,
                stderr=subprocess.DEVNULL,
            )
            return
        try:
            os.kill(self.pid, 15)
        except OSError:
            pass


def _register_launcher_script(script: Path) -> None:
    with _registry_lock:
        _managed_launcher_scripts.add(script.resolve())


def _register_process(process: object) -> None:
    with _registry_lock:
        _managed_processes.append(process)


def _register_stop_callback(callback: object) -> None:
    with _registry_lock:
        _managed_stop_callbacks.append(callback)


def _register_cleanup_image(image_name: str) -> None:
    with _registry_lock:
        _managed_cleanup_images.add(image_name)


def stop_managed_scanners() -> None:
    with _registry_lock:
        callbacks = list(_managed_stop_callbacks)
        scripts = list(_managed_launcher_scripts)
        processes = list(_managed_processes)
        cleanup_images = list(_managed_cleanup_images)
        _managed_stop_callbacks.clear()
        _managed_launcher_scripts.clear()
        _managed_processes.clear()
        _managed_cleanup_images.clear()

    for callback in callbacks:
        try:
            callback()
        except Exception as exc:
            logger.warning("Portable scanner stop callback failed: %s", exc)

    if _can_spawn_python():
        for script in scripts:
            try:
                subprocess.run(
                    [sys.executable, str(script), "stop"],
                    cwd=str(script.parent),
                    stdout=subprocess.DEVNULL,
                    stderr=subprocess.DEVNULL,
                    stdin=subprocess.DEVNULL,
                    creationflags=_creation_flags(),
                    timeout=20,
                )
            except Exception as exc:
                logger.warning("Portable scanner stop command failed: %s", exc)

    for process in processes:
        try:
            if hasattr(process, "terminate"):
                process.terminate()
        except Exception as exc:
            logger.warning("Portable scanner process cleanup failed: %s", exc)

    for image_name in cleanup_images:
        _terminate_windows_image(image_name)


atexit.register(stop_managed_scanners)


def port_open(host: str, port: int, timeout: float = 1.0) -> bool:
    try:
        with socket.create_connection((host, port), timeout=timeout):
            return True
    except OSError:
        return False


def _creation_flags() -> int:
    if sys.platform != "win32":
        return 0
    return subprocess.CREATE_NO_WINDOW


def _terminate_windows_image(image_name: str) -> None:
    if sys.platform != "win32":
        return
    try:
        subprocess.run(
            ["taskkill", "/F", "/T", "/IM", image_name],
            stdout=subprocess.DEVNULL,
            stderr=subprocess.DEVNULL,
            stdin=subprocess.DEVNULL,
            creationflags=_creation_flags(),
            timeout=15,
        )
    except Exception as exc:
        logger.warning("Portable scanner worker cleanup failed for %s: %s", image_name, exc)


def _start_hidden_desktop_process(args: list[str], cwd: str | None = None) -> object | None:
    """Start a Windows process on a private desktop so child splash windows stay invisible."""
    if sys.platform != "win32":
        try:
            process = subprocess.Popen(
                args,
                cwd=cwd,
                stdout=subprocess.DEVNULL,
                stderr=subprocess.DEVNULL,
                stdin=subprocess.DEVNULL,
            )
            _register_process(process)
            return process
        except Exception as exc:
            logger.error("Could not start process %s: %s", args[0], exc)
            return None

    try:
        import ctypes
        import ctypes.wintypes as wt

        k32 = ctypes.windll.kernel32
        u32 = ctypes.windll.user32

        STARTF_USESHOWWINDOW = 0x00000001
        SW_HIDE = 0
        CREATE_NO_WINDOW = 0x08000000
        NORMAL_PRIORITY_CLASS = 0x00000020
        DESKTOP_ALL_ACCESS = 0x000F01FF
        WAIT_OBJECT_0 = 0

        class STARTUPINFO(ctypes.Structure):
            _fields_ = [
                ("cb", wt.DWORD),
                ("lpReserved", wt.LPWSTR),
                ("lpDesktop", wt.LPWSTR),
                ("lpTitle", wt.LPWSTR),
                ("dwX", wt.DWORD),
                ("dwY", wt.DWORD),
                ("dwXSize", wt.DWORD),
                ("dwYSize", wt.DWORD),
                ("dwXCountChars", wt.DWORD),
                ("dwYCountChars", wt.DWORD),
                ("dwFillAttribute", wt.DWORD),
                ("dwFlags", wt.DWORD),
                ("wShowWindow", wt.WORD),
                ("cbReserved2", wt.WORD),
                ("lpReserved2", wt.LPVOID),
                ("hStdInput", wt.HANDLE),
                ("hStdOutput", wt.HANDLE),
                ("hStdError", wt.HANDLE),
            ]

        class PROCESS_INFORMATION(ctypes.Structure):
            _fields_ = [
                ("hProcess", wt.HANDLE),
                ("hThread", wt.HANDLE),
                ("dwProcessId", wt.DWORD),
                ("dwThreadId", wt.DWORD),
            ]

        u32.CreateDesktopW.argtypes = [wt.LPCWSTR, wt.LPCWSTR, wt.LPVOID, wt.DWORD, wt.DWORD, wt.LPVOID]
        u32.CreateDesktopW.restype = wt.HANDLE
        k32.CreateProcessW.argtypes = [
            wt.LPCWSTR,
            wt.LPWSTR,
            wt.LPVOID,
            wt.LPVOID,
            wt.BOOL,
            wt.DWORD,
            wt.LPVOID,
            wt.LPCWSTR,
            ctypes.POINTER(STARTUPINFO),
            ctypes.POINTER(PROCESS_INFORMATION),
        ]
        k32.CreateProcessW.restype = wt.BOOL

        desktop_name = f"VulnixHiddenScanner_{os.getpid()}_{int(time.time() * 1000)}"
        hdesk = u32.CreateDesktopW(desktop_name, None, None, 0, DESKTOP_ALL_ACCESS, None)
        if not hdesk:
            desktop_name = None

        si = STARTUPINFO()
        si.cb = ctypes.sizeof(STARTUPINFO)
        si.dwFlags = STARTF_USESHOWWINDOW
        si.wShowWindow = SW_HIDE
        si.lpDesktop = desktop_name
        pi = PROCESS_INFORMATION()

        cmdline = subprocess.list2cmdline(args)
        ok = k32.CreateProcessW(
            None,
            ctypes.create_unicode_buffer(cmdline),
            None,
            None,
            False,
            CREATE_NO_WINDOW | NORMAL_PRIORITY_CLASS,
            None,
            cwd,
            ctypes.byref(si),
            ctypes.byref(pi),
        )
        if not ok and desktop_name:
            si.lpDesktop = None
            ok = k32.CreateProcessW(
                None,
                ctypes.create_unicode_buffer(cmdline),
                None,
                None,
                False,
                CREATE_NO_WINDOW | NORMAL_PRIORITY_CLASS,
                None,
                cwd,
                ctypes.byref(si),
                ctypes.byref(pi),
            )
        if not ok:
            if hdesk:
                u32.CloseDesktop(hdesk)
            logger.error("Could not start hidden process %s: %s", args[0], ctypes.get_last_error())
            return None

        k32.CloseHandle(pi.hThread)

        def _watch_process():
            try:
                while k32.WaitForSingleObject(pi.hProcess, 1000) != WAIT_OBJECT_0:
                    time.sleep(0.2)
            finally:
                k32.CloseHandle(pi.hProcess)
                if hdesk:
                    u32.CloseDesktop(hdesk)

        threading.Thread(target=_watch_process, name="hidden-scanner-desktop", daemon=True).start()
        logger.info("Started hidden process %s (PID %s)", args[0], int(pi.dwProcessId))
        handle = _ManagedPid(int(pi.dwProcessId))
        _register_process(handle)
        return handle
    except Exception as exc:
        logger.error("Could not start hidden desktop process %s: %s", args[0], exc, exc_info=True)
        return None


def _can_spawn_python() -> bool:
    return Path(sys.executable).name.lower().startswith("python")


def _load_module(script: Path):
    module_name = f"_vulnix_launcher_{script.stem}_{abs(hash(str(script)))}"
    spec = importlib.util.spec_from_file_location(module_name, script)
    if spec is None or spec.loader is None:
        raise RuntimeError("Could not load portable launcher module.")
    module = importlib.util.module_from_spec(spec)
    spec.loader.exec_module(module)
    return module


def _spawn_python_script(script: str, *args: str, managed: bool = False) -> object | None:
    path = Path(script)
    if not path.exists():
        logger.error("Portable launcher not found.")
        return None
    if not _can_spawn_python():
        return None

    try:
        process = subprocess.Popen(
            [sys.executable, str(path), *args],
            cwd=str(path.parent),
            stdout=subprocess.DEVNULL,
            stderr=subprocess.DEVNULL,
            stdin=subprocess.DEVNULL,
            creationflags=_creation_flags(),
        )
        if managed:
            _register_launcher_script(path)
            _register_process(process)
        return process
    except Exception as exc:
        logger.error("Could not start portable launcher: %s", exc)
        return None


def _callable_with_prefix(module, prefix: str):
    for name in dir(module):
        value = getattr(module, name, None)
        if name.startswith(prefix) and callable(value):
            return value
    return None


def _start_owasp_launcher(script: str) -> bool:
    settings = get_settings()
    if _spawn_python_script(script, "start", managed=True):
        _register_cleanup_image("wvsc.exe")
        return True

    path = Path(script)
    try:
        module = _load_module(path)
        module.__dict__["print"] = lambda *args, **kwargs: None
        if hasattr(module, "p"):
            module.p = lambda *args, **kwargs: None
        if hasattr(module, "pn"):
            module.pn = lambda *args, **kwargs: None
        stop_fn = getattr(module, "do_stop", None) or _callable_with_prefix(module, "stop_")
        if callable(stop_fn):
            _register_stop_callback(stop_fn)

        original_bg = getattr(module, "bg", None)

        def _hidden_bg(args, cwd=None):
            exe = Path(str(args[0])).name.lower() if args else ""
            if exe == "opsrv.exe":
                return bool(_start_hidden_desktop_process([str(item) for item in args], cwd=str(cwd) if cwd else None))
            if original_bg:
                process = original_bg(args, cwd=cwd)
                if process is not None:
                    _register_process(process)
                return process
            return bool(_start_hidden_desktop_process([str(item) for item in args], cwd=str(cwd) if cwd else None))

        module.bg = _hidden_bg
        if hasattr(module, "bg_hidden_opsrv") and hasattr(module, "ENGINE") and hasattr(module, "DATA"):
            def _hidden_worker():
                return bool(_start_hidden_desktop_process(
                    [
                        str(module.ENGINE / "opsrv.exe"),
                        "--conf",
                        str(module.DATA / "settings.ini"),
                    ],
                    cwd=str(getattr(module, "ROOT", path.parent)),
                ))

            module.bg_hidden_opsrv = _hidden_worker

        threading.Thread(
            target=module.do_start,
            kwargs={"port": settings.OWASP_PORT},
            name="owasp-portable-launcher",
            daemon=True,
        ).start()
        _register_cleanup_image("wvsc.exe")
        return True
    except Exception as exc:
        logger.error("Could not start OWASP launcher in-process: %s", exc, exc_info=True)
        return False


def wait_for_port(host: str, port: int, timeout: int, interval: float = 2.0) -> bool:
    deadline = time.time() + timeout
    while time.time() < deadline:
        if port_open(host, port):
            return True
        time.sleep(interval)
    return False


_burp_process: object | None = None
_burp_bootstrap_process: object | None = None


def _burp_api_config_path(settings) -> Path:
    data_dir = Path(settings.DATA_DIR)
    data_dir.mkdir(parents=True, exist_ok=True)
    return data_dir / "burp-api-user.json"


def _write_burp_api_config(settings) -> Path:
    """Write the native user-options shape used by the local runtime."""
    config_path = _burp_api_config_path(settings)
    api_key = str(getattr(settings, "BURP_API_KEY", "") or "").strip()
    api_config = {
        "user_options": {
            "misc": {
                "api": {
                    "address": "127.0.0.1",
                    "enabled": True,
                    "insecure_mode": bool(getattr(settings, "BURP_API_INSECURE_MODE", True)),
                    "keys": [api_key] if api_key else [],
                    "listen_mode": "loopback_only",
                    "port": int(settings.BURP_PORT),
                },
            }
        }
    }
    config_path.write_text(json.dumps(api_config, ensure_ascii=False, indent=2), encoding="utf-8")
    return config_path


def _burp_extracted_cli() -> Path:
    return (
        Path(tempfile.gettempdir())
        / "BurpSuiteAPI_Standalone_v3"
        / "BurpSuiteCLI"
        / "BurpSuiteCLI.exe"
    )


def _burp_cli_runtime_ready(cli: Path) -> bool:
    """The launcher writes the executable before the embedded runtime is complete."""
    return cli.is_file() and (cli.parent / "runtime" / "lib" / "jvm.cfg").is_file()


def _resolve_burp_cli(settings, timeout: int) -> Path | None:
    configured_cli = settings.BURP_CLI
    if configured_cli and _burp_cli_runtime_ready(Path(configured_cli)):
        return Path(configured_cli)

    launcher = settings.BURP_LAUNCHER
    if launcher:
        launcher_path = Path(launcher)
        if launcher_path.is_file():
            # The packaged launcher is responsible for extracting and starting
            # its own runtime, including the native API configuration.
            return launcher_path

    extracted_cli = _burp_extracted_cli()
    if _burp_cli_runtime_ready(extracted_cli):
        return extracted_cli

    logger.error("Burp executable not configured or bundled.")
    return None


def _burp_extracted_processes() -> list[object]:
    """Find only the core child created by the packaged launcher."""
    if sys.platform != "win32":
        return []

    cli = _burp_extracted_cli()
    if not cli.is_file():
        return []

    escaped = str(cli).replace("'", "''")
    command = (
        "$target='" + escaped + "'; "
        "Get-CimInstance Win32_Process -Filter \"Name = 'BurpSuiteCore.exe'\" | "
        "Where-Object { $_.ExecutablePath -eq $target -or "
        "($_.CommandLine -and $_.CommandLine -like ('*' + $target + '*')) } | "
        "Select-Object -ExpandProperty ProcessId"
    )
    try:
        result = subprocess.run(
            ["powershell.exe", "-NoProfile", "-Command", command],
            capture_output=True,
            text=True,
            timeout=5,
            check=False,
        )
    except (OSError, subprocess.SubprocessError):
        return []

    processes: list[object] = []
    for line in result.stdout.splitlines():
        try:
            pid = int(line.strip())
        except ValueError:
            continue
        if pid > 0:
            processes.append(_ManagedPid(pid))
    return processes


def _burp_api_ready(settings) -> bool:
    try:
        response = requests.get(f"{_burp_api_root(settings)}/", timeout=3)
        return response.status_code == 200
    except requests.RequestException:
        return False


def ensure_burp_running(timeout: int | None = None) -> bool:
    settings = get_settings()
    host = "127.0.0.1"
    port = settings.BURP_PORT
    timeout = timeout or settings.BURP_START_TIMEOUT_SECONDS

    if port_open(host, port) and _burp_api_ready(settings):
        logger.info("Burp REST API already listening on %s:%s", host, port)
        return True

    cli = _resolve_burp_cli(settings, timeout)
    if not cli:
        return False

    config_path = _write_burp_api_config(settings)
    global _burp_process
    launcher_mode = Path(settings.BURP_LAUNCHER or "").resolve() == cli.resolve()
    process_args = [str(cli)]
    if not launcher_mode:
        process_args.append(f"--user-config-file={config_path}")
    logger.info("Starting the local web-audit runtime.")
    _burp_process = _start_hidden_desktop_process(
        process_args,
        cwd=str(cli.parent),
    )
    if _burp_process is None:
        return False

    _register_stop_callback(stop_burp)
    deadline = time.monotonic() + max(30, int(timeout))
    while time.monotonic() < deadline:
        if port_open(host, port, timeout=0.3) and _burp_api_ready(settings):
            for process in _burp_extracted_processes():
                _register_process(process)
            logger.info("Burp REST API is ready on %s:%s", host, port)
            return True
        time.sleep(2)

    logger.error("Timeout waiting for the Burp REST API on %s:%s", host, port)
    return False


def stop_burp() -> bool:
    global _burp_process, _burp_bootstrap_process
    processes = [_burp_process, _burp_bootstrap_process, *_burp_extracted_processes()]
    for process in processes:
        if process is None:
            continue
        try:
            process.terminate()
        except Exception:
            pass
    _burp_process = None
    _burp_bootstrap_process = None

    settings = get_settings()
    deadline = time.monotonic() + 20
    while time.monotonic() < deadline and port_open("127.0.0.1", settings.BURP_PORT):
        time.sleep(0.5)
    return not port_open("127.0.0.1", settings.BURP_PORT)


def burp_runtime_status() -> dict[str, object]:
    settings = get_settings()
    online = port_open("127.0.0.1", settings.BURP_PORT, timeout=0.3) and _burp_api_ready(settings)
    return {
        "online": online,
        "launchable": settings.BURP_LAUNCHER is not None or settings.BURP_CLI is not None,
        "configured": settings.BURP_LAUNCHER is not None or settings.BURP_CLI is not None,
    }


def warm_start_burp() -> None:
    settings = get_settings()
    if not settings.BURP_WARM_START:
        return
    if port_open("127.0.0.1", settings.BURP_PORT, timeout=0.3):
        return
    if not settings.BURP_LAUNCHER and not settings.BURP_CLI:
        return
    logger.info("Warm-starting the Burp REST API in the background.")
    ensure_burp_running(timeout=settings.BURP_START_TIMEOUT_SECONDS)


# Backward-compatible route names. They now resolve only to Burp and never
# invoke the removed OWASPR/ZAP launcher.
ensure_owaspr_running = ensure_burp_running
stop_owaspr = stop_burp
owaspr_runtime_status = burp_runtime_status
warm_start_owaspr = warm_start_burp


def ensure_owasp_running(timeout: int | None = None) -> bool:
    settings = get_settings()
    host = settings.OWASP_HOST
    port = settings.OWASP_PORT
    timeout = timeout or settings.OWASP_START_TIMEOUT_SECONDS

    if port_open(host, port):
        logger.info("[OWASP] API already listening on %s:%s", host, port)
        return True

    launcher = settings.OWASP_LAUNCHER
    if not launcher:
        logger.error("[OWASP] Portable launcher not configured/found.")
        return False

    logger.info("[OWASP] Starting portable launcher.")
    if not _start_owasp_launcher(launcher):
        return False

    ok = wait_for_port(host, port, timeout, interval=5)
    if not ok:
        logger.error("[OWASP] Timeout waiting for API on %s:%s", host, port)
    return ok


# === merged from services/sast/vulnix_ai_scanner.py ===
import os
import sys
import re
import time
import json
import argparse
import subprocess
import shutil
import threading
import concurrent.futures
from pathlib import Path
try:
    from openai import OpenAI
except ImportError:
    OpenAI = None

try:
    from dotenv import load_dotenv
except ImportError:
    load_dotenv = None

if load_dotenv:
    load_dotenv()

sys.stdout.reconfigure(encoding='utf-8', errors='replace')

# Refresh PATH para pegar ferramentas recém-instaladas (winget)
os.environ["PATH"] = os.environ.get("PATH", "") + ";" + ";".join([
    p for p in (
        os.path.expandvars(r"%LOCALAPPDATA%\Microsoft\WinGet\Packages"),
    ) if os.path.exists(p)
])
# Busca recursiva por binários winget
for root, dirs, fnames in os.walk(os.path.expandvars(r"%LOCALAPPDATA%\Microsoft\WinGet\Packages")):
    for fn in fnames:
        if fn in ("trivy.exe", "gitleaks.exe", "osv-scanner.exe"):
            os.environ["PATH"] = root + ";" + os.environ["PATH"]
            break

# ==========================================
# CONFIGURAÇÕES
# ==========================================

IGNORE_DIRS = {
    '.git', 'node_modules', 'venv', '.venv', '__pycache__', 'vendor',
    'dist', 'build', '.next', '.idea', '.vscode', '.scannerwork'
}

IGNORE_EXTS = {
    '.min.js', '.min.css', '.map',
    '.png', '.jpg', '.jpeg', '.gif', '.svg', '.ico',
    '.pdf', '.zip', '.tar', '.gz', '.rar',
    '.exe', '.dll', '.so', '.dylib',
    '.sqlite3', '.db', '.pyc', '.class',
    '.eot', '.ttf', '.woff', '.woff2', '.otf',
}

SKIP_FILENAMES = {
    'package-lock.json', 'yarn.lock', 'pnpm-lock.yaml',
    'composer.lock', 'Gemfile.lock', 'poetry.lock',
}

CODE_EXTS = {
    '.js', '.ts', '.jsx', '.tsx', '.mjs', '.cjs',
    '.py', '.php', '.rb', '.java', '.go', '.rs',
    '.c', '.cpp', '.h', '.cs', '.swift', '.kt',
    '.vue', '.svelte',
}

ROUTER_FILENAMES = {
    'router.js', 'routes.js', 'urls.py', 'web.php', 'api.php',
    'routes.rb', 'routes.go', 'router.ts', 'app.py', 'main.py',
}

MAX_FILE_SIZE = 50 * 1024

# ==========================================
# OPENCODE API (Minimax)
# ==========================================

_API_KEY = os.environ.get("OPENCODE_API_KEY", "")
LLM_BASE_URL = os.environ.get("OPENCODE_BASE_URL", "https://opencode.ai/zen/v1")
MODEL_ID = os.environ.get("OPENCODE_MODEL", "minimax-m2.5-free")
LLM_SYSTEM_PROMPT = "Voce e um auditor de seguranca SAST, util, direto e rigoroso com evidencias."
LLM_ENABLED = bool(_API_KEY)
client = OpenAI(
    base_url=LLM_BASE_URL,
    api_key=_API_KEY
) if _API_KEY and OpenAI is not None else None
LLM_WORKERS = 2
LLM_MAX_BUNDLES = 80
LLM_MIN_INTERVAL_SECONDS = 2.0
LLM_MAX_RETRIES = 10
LLM_RETRY_DELAY_SECONDS = 20.0
LLM_RATE_LIMIT_RETRY_DELAY_SECONDS = 60.0
LLM_RATE_LOCK = threading.Lock()
LLM_NEXT_CALL_AT = 0.0

SCAN_PROFILE = os.environ.get("VULNIX_SCAN_PROFILE", "audit").lower()
SCAN_PROFILES = {
    "ci": {
        "max_bundles": 80,
        "exploration_ratio": 0.0,
        "min_bundle_score": 55,
        "strict": True,
        "name": "ci",
    },
    "audit": {
        "max_bundles": 160,
        "exploration_ratio": 0.20,
        "min_bundle_score": 15,
        "strict": True,
        "name": "audit",
    },
    "research": {
        "max_bundles": 250,
        "exploration_ratio": 0.45,
        "min_bundle_score": 1,
        "strict": False,
        "name": "research",
    },
}


def scan_profile_config(profile=None):
    return SCAN_PROFILES.get((profile or SCAN_PROFILE or "audit").lower(), SCAN_PROFILES["audit"])


def wait_for_llm_slot():
    global LLM_NEXT_CALL_AT
    with LLM_RATE_LOCK:
        now = time.time()
        wait = max(0.0, LLM_NEXT_CALL_AT - now)
        if wait > 0:
            time.sleep(wait)
        LLM_NEXT_CALL_AT = time.time() + LLM_MIN_INTERVAL_SECONDS


def llm_backoff_delay(error, attempt):
    text = str(error).lower()
    if "429" in text or "too many requests" in text:
        return LLM_RATE_LIMIT_RETRY_DELAY_SECONDS
    return LLM_RETRY_DELAY_SECONDS


def create_completion(prompt, max_tokens, stream):
    wait_for_llm_slot()
    return client.chat.completions.create(
        model=MODEL_ID,
        messages=[
            {"role": "system", "content": LLM_SYSTEM_PROMPT},
            {"role": "user", "content": prompt},
        ],
        temperature=0.1,
        top_p=0.95,
        max_tokens=max_tokens,
        stream=stream,
    )

def call_llm(prompt: str, max_tokens: int = 4096) -> str:
    if not LLM_ENABLED or client is None:
        raise RuntimeError("LLM desativada ou OPENCODE_API_KEY nao definida.")

    text = ""
    max_retries = LLM_MAX_RETRIES
    for attempt in range(max_retries):
        try:
            completion = create_completion(prompt, max_tokens, stream=True)
            
            text = ""
            for chunk in completion:
                if not getattr(chunk, "choices", None):
                    continue
                if len(chunk.choices) == 0 or getattr(chunk.choices[0], "delta", None) is None:
                    continue
                delta = chunk.choices[0].delta
                
                if getattr(delta, "content", None) is not None:
                    text += delta.content

            if not text.strip():
                completion = create_completion(prompt, max_tokens, stream=False)
                text = completion.choices[0].message.content or ""
            break
        except Exception as e:
            text_error = str(e).lower()
            if "peer closed" in text_error or "incomplete chunked" in text_error:
                try:
                    completion = create_completion(prompt, max_tokens, stream=False)
                    text = completion.choices[0].message.content or ""
                    break
                except Exception as fallback_error:
                    e = fallback_error

            if attempt < max_retries - 1:
                delay = llm_backoff_delay(e, attempt)
                print(f"\n  [AVISO] LLM falhou ({e}). Retentando em {delay:.1f}s (Tentativa {attempt + 1}/{max_retries})...")
                time.sleep(delay)
            else:
                print(f"\n  [ERRO LLM] Falhou após {max_retries} tentativas: {e}")
                return "{}"
    
    if "```json" in text:
        text = text.split("```json")[1].split("```")[0].strip()
    elif "```" in text:
        text = text.split("```")[1].split("```")[0].strip()
    return text


# ==========================================
# FASE 1A: TRIVY (dependências + secrets + misconfig)
# ==========================================

def run_trivy(target_dir: str) -> dict:
    print("\n" + "=" * 50)
    print("  FASE 1A: TRIVY (deps + secrets + misconfig)")
    print("=" * 50)

    if not shutil.which("trivy"):
        print("  [SKIP] Trivy não instalado.")
        return {"vulnerabilities": [], "secrets": [], "misconfigurations": []}

    results = {"vulnerabilities": [], "secrets": [], "misconfigurations": []}
    out_file = os.path.join(target_dir, ".trivy_results.json")

    try:
        cmd = [
            "trivy", "fs",
            "--scanners", "vuln,secret,misconfig",
            "--format", "json",
            "--output", out_file,
            target_dir
        ]
        print(f"  Executando: {' '.join(cmd)}")
        subprocess.run(cmd, capture_output=True, text=True, timeout=300, encoding='utf-8', errors='replace')

        if os.path.exists(out_file):
            with open(out_file, 'r', encoding='utf-8') as f:
                data = json.load(f)

            for result in data.get("Results", []):
                target = result.get("Target", "")
                for vuln in result.get("Vulnerabilities", []):
                    results["vulnerabilities"].append({
                        "id": vuln.get("VulnerabilityID", ""),
                        "package": vuln.get("PkgName", ""),
                        "installed_version": vuln.get("InstalledVersion", ""),
                        "fixed_version": vuln.get("FixedVersion", ""),
                        "severity": vuln.get("Severity", ""),
                        "title": vuln.get("Title", ""),
                        "target": target
                    })
                for secret in result.get("Secrets", []):
                    results["secrets"].append({
                        "rule": secret.get("RuleID", ""),
                        "category": secret.get("Category", ""),
                        "title": secret.get("Title", ""),
                        "match": secret.get("Match", ""),
                        "file": target,
                        "line": secret.get("StartLine", 0)
                    })
                for mc in result.get("Misconfigurations", []):
                    results["misconfigurations"].append({
                        "id": mc.get("ID", ""),
                        "title": mc.get("Title", ""),
                        "severity": mc.get("Severity", ""),
                        "message": mc.get("Message", ""),
                        "file": target
                    })

            os.remove(out_file)

        v = len(results["vulnerabilities"])
        s = len(results["secrets"])
        m = len(results["misconfigurations"])
        print(f"  Resultado: {v} CVEs | {s} secrets | {m} misconfigs")

    except Exception as e:
        print(f"  [ERRO] Trivy falhou: {e}")

    return results


# ==========================================
# FASE 1B: SEMGREP (patterns SAST)
# ==========================================

def run_semgrep(target_dir: str) -> list:
    print("\n" + "=" * 50)
    print("  FASE 1B: SEMGREP (patterns SAST/OWASP)")
    print("=" * 50)

    if not shutil.which("semgrep"):
        print("  [SKIP] Semgrep não instalado.")
        return []

    findings = []

    try:
        cmd = [
            "semgrep", "scan",
            "--quiet",
            "--config", "p/security-audit",
            "--config", "p/owasp-top-ten",
            "--config", "r/javascript.lang.security",
            "--config", "r/javascript.express",
            "--config", "r/python.lang.security",
            "--config", "r/python.django.security",
            "--config", "r/python.flask.security",
            "--config", "r/java.lang.security",
            "--config", "r/csharp.lang.security",
            "--config", "r/go.lang.security",
            "--config", "r/ruby.lang.security",
            "--config", "r/php.lang.security",
            "--json",
            target_dir
        ]
        env = os.environ.copy()
        env["PYTHONIOENCODING"] = "utf-8"
        print(f"  Executando semgrep (pode demorar)...")
        proc = subprocess.run(cmd, capture_output=True, text=True, timeout=600, env=env, encoding='utf-8', errors='replace')
        output = (proc.stdout or "").strip()
        if not output:
            raise ValueError((proc.stderr or "Semgrep nao retornou JSON").strip()[:500])

        json_start = output.find("{")
        if json_start < 0:
            raise ValueError(output[:500])
        data, _ = json.JSONDecoder().raw_decode(output[json_start:])

        for r in data.get("results", []):
            findings.append({
                "rule_id": r.get("check_id", ""),
                "message": r.get("extra", {}).get("message", ""),
                "severity": r.get("extra", {}).get("severity", ""),
                "file": r.get("path", ""),
                "line": r.get("start", {}).get("line", 0),
                "code": r.get("extra", {}).get("lines", ""),
                "metadata": {
                    "cwe": r.get("extra", {}).get("metadata", {}).get("cwe", []),
                    "owasp": r.get("extra", {}).get("metadata", {}).get("owasp", []),
                }
            })

        print(f"  Resultado: {len(findings)} findings")

    except Exception as e:
        print(f"  [ERRO] Semgrep falhou: {e}")

    return findings


# ==========================================
# FASE 1C: GITLEAKS (secrets)
# ==========================================

def run_gitleaks(target_dir: str) -> list:
    print("\n" + "=" * 50)
    print("  FASE 1C: GITLEAKS (secrets/keys)")
    print("=" * 50)

    if not shutil.which("gitleaks"):
        print("  [SKIP] Gitleaks não instalado.")
        return []

    out_file = os.path.join(target_dir, ".gitleaks_results.json")
    findings = []

    try:
        cmd = ["gitleaks", "dir", target_dir, "--report-format", "json", "--report-path", out_file, "--redact", "--no-git"]
        print(f"  Executando gitleaks...")
        subprocess.run(cmd, capture_output=True, text=True, timeout=120, encoding='utf-8', errors='replace')

        if os.path.exists(out_file):
            with open(out_file, 'r', encoding='utf-8') as f:
                data = json.load(f)
            for item in data:
                findings.append({
                    "rule": item.get("RuleID", ""),
                    "description": item.get("Description", ""),
                    "file": item.get("File", ""),
                    "line": item.get("StartLine", 0),
                    "match": item.get("Match", ""),
                    "entropy": item.get("Entropy", 0),
                })
            os.remove(out_file)

        print(f"  Resultado: {len(findings)} secrets encontrados")
    except Exception as e:
        print(f"  [ERRO] Gitleaks falhou: {e}")

    return findings


# ==========================================
# FASE 2: MAPEAMENTO + EXTRAÇÃO DE ROTAS
# ==========================================

def scan_directory(root_dir: str):
    root_path = Path(root_dir).resolve()
    if not root_path.exists() or not root_path.is_dir():
        return []
    files = []
    for dirpath, dirnames, filenames in os.walk(root_path):
        dirnames[:] = [d for d in dirnames if d not in IGNORE_DIRS]
        for filename in filenames:
            if filename in SKIP_FILENAMES:
                continue
            ext = Path(filename).suffix.lower()
            if ext in IGNORE_EXTS:
                continue
            filepath = Path(dirpath) / filename
            try:
                size = filepath.stat().st_size
                if size > MAX_FILE_SIZE or size == 0:
                    continue
            except OSError:
                continue
            try:
                content = filepath.read_text(encoding='utf-8')
            except (UnicodeDecodeError, PermissionError, OSError):
                continue
            if not content.strip():
                continue
            rel_path = str(filepath.relative_to(root_path)).replace('\\', '/')
            files.append({
                'path': rel_path, 'abs_path': str(filepath),
                'name': filename, 'ext': ext, 'size': size,
                'content': content, 'is_code': ext in CODE_EXTS,
            })
    return files


def extract_imports(file_info: dict) -> list[str]:
    content = file_info['content']
    imports = set()
    for m in re.finditer(r"""require\s*\(\s*['"]([^'"]+)['"]\s*\)""", content):
        if m.group(1).startswith('.'): imports.add(m.group(1))
    for m in re.finditer(r"""import\s+.*?\s+from\s+['"]([^'"]+)['"]""", content):
        if m.group(1).startswith('.'): imports.add(m.group(1))
    for m in re.finditer(r"""from\s+(\.[.\w]*)\s+import""", content):
        imports.add(m.group(1))
    return list(imports)


def resolve_import(source_file, import_path, all_files):
    source_dir = str(Path(source_file).parent).replace('\\', '/')
    if import_path.startswith('./'):
        candidate = source_dir + '/' + import_path[2:]
    elif import_path.startswith('../'):
        parts = source_dir.split('/')
        up = import_path.count('../')
        rem = import_path.replace('../', '', up)
        candidate = '/'.join(parts[:-up]) + '/' + rem if parts[:-up] else rem
    else:
        candidate = import_path
    for attempt in [candidate, candidate+'.js', candidate+'.ts', candidate+'/index.js', candidate+'.py']:
        norm = str(Path(attempt)).replace('\\', '/')
        if norm in all_files:
            return norm
    return None


def build_dependency_graph(files):
    lookup = {f['path']: f for f in files}
    graph = {}
    for f in files:
        if not f['is_code']: continue
        raw = extract_imports(f)
        resolved = [r for imp in raw if (r := resolve_import(f['path'], imp, lookup))]
        graph[f['path']] = resolved
    return graph


def find_router_file(files):
    for f in files:
        if f['name'].lower() in ROUTER_FILENAMES:
            return f
    for f in files:
        if f['is_code'] and ('route' in f['name'].lower() or 'router' in f['name'].lower()):
            return f
    return None


def extract_route_table(router_file):
    if not router_file:
        return "Nenhum arquivo de rotas encontrado."
    if not LLM_ENABLED or client is None:
        return "LLM desativada; extracao de rotas por LLM pulada."
    prompt = f"""Extraia a tabela de rotas deste arquivo. Retorne APENAS JSON:
{{"routes": [{{"method": "GET", "path": "/example", "handler": "controller.func", "middleware": ["auth"]}}]}}

--- ARQUIVO: {router_file['path']} ---
{router_file['content']}
"""
    response = call_llm(prompt, max_tokens=4096)
    try:
        return json.loads(response)
    except:
        return response


def generate_project_map(files, dep_graph):
    lines = ["=== MAPA DO PROJETO ===", ""]
    dirs = {}
    for f in files:
        d = str(Path(f['path']).parent)
        dirs.setdefault(d, []).append(f)
    for d in sorted(dirs.keys()):
        lines.append(f"  {d}/")
        for f in sorted(dirs[d], key=lambda x: x['name']):
            imps = dep_graph.get(f['path'], [])
            imp_str = f" -> [{', '.join(imps)}]" if imps else ""
            lines.append(f"    {f['name']} ({f['size']}B){imp_str}")
        lines.append("")
    return "\n".join(lines)


def run_phase_2(target_dir):
    print("\n" + "=" * 50)
    print("  FASE 2: MAPEAMENTO + ROTAS")
    print("=" * 50)
    files = scan_directory(target_dir)
    print(f"  Arquivos: {len(files)} | Codigo: {sum(1 for f in files if f['is_code'])}")
    dep_graph = build_dependency_graph(files)
    print(f"  Dependencias mapeadas: {sum(len(v) for v in dep_graph.values())}")
    project_map = generate_project_map(files, dep_graph)

    router_file = find_router_file(files)
    if router_file:
        print(f"  Router encontrado: {router_file['path']}")
        print(f"  Extraindo tabela de rotas via LLM...")
        route_table = extract_route_table(router_file)
    else:
        print(f"  Nenhum router encontrado.")
        route_table = None

    return files, dep_graph, project_map, route_table, router_file


# ==========================================
# FASE 3: TRIAGEM DETERMINÍSTICA (sem LLM)
# ==========================================

# Patterns universais (funcionam para qualquer linguagem/framework)
SKIP_PATH_PATTERNS = {
    'test/', 'tests/', 'spec/', '__test__', '.test.', '_test.',
    'mock', 'fixture', 'seed', 'migration/', 'static/', 'assets/',
    'docs/', 'example/', 'vendor/', 'generated/',
}
CRITICAL_PATH_PATTERNS = {
    # Entry points / HTTP handlers (universal)
    'controller', 'handler', 'endpoint', 'api/', 'route', 'router',
    'middleware', 'interceptor', 'filter', 'guard',
    # Business logic
    'service', 'repository', 'dao', 'model',
    # Dangerous utilities
    'auth', 'session', 'crypto', 'secret', 'shell', 'exec',
    'upload', 'download', 'proxy', 'redirect', 'deserializ',
    # Web views (potential XSS)
    'view', 'template', 'render', 'page',
}

RUNTIME_ROLES = {"runtime", "backend_runtime", "frontend_runtime", "shared_runtime"}
NON_RUNTIME_ROLES = {"test", "example", "training", "docs", "static_asset", "generated", "third_party"}
TOOLING_ROLES = {"tooling"}
ACTIONABLE_ROLES = RUNTIME_ROLES

def file_role(path):
    """Classifica escopo do arquivo sem depender de linguagem/framework."""
    lower = str(path or '').replace('\\', '/').lower().strip()
    name = Path(lower).name
    ext = Path(lower).suffix

    if not lower:
        return "backend_runtime"
    if "/node_modules/" in lower or "/vendor/" in lower or "/third_party/" in lower:
        return "third_party"
    if "/dist/" in lower or "/build/" in lower or "/coverage/" in lower or "/generated/" in lower:
        return "generated"
    if lower.startswith(".github/") or "/.github/" in lower or name in {"dockerfile", "compose.yml", "docker-compose.yml"}:
        return "tooling"
    if lower.endswith((".yml", ".yaml", ".toml", ".ini")) and any(marker in lower for marker in ("/ci/", "/cd/", "/deploy/", "docker", "kubernetes", "helm")):
        return "tooling"
    if lower.startswith("data/static/codefixes/") or "/data/static/codefixes/" in lower or "/hacking-instructor/" in lower or "/ctf/" in lower:
        return "training"
    if any(marker in lower for marker in ("/test/", "/tests/", "/spec/", "/__tests__/", ".spec.", ".test.", "_test.")):
        return "test"
    if any(marker in lower for marker in ("/fixture", "/fixtures/", "/mock/", "/mocks/", "/seed/", "/seeds/")):
        return "test"
    if any(marker in lower for marker in ("/docs/", "/documentation/")) or name.startswith(("readme", "license", "changelog")):
        return "docs"
    if any(marker in lower for marker in ("/example/", "/examples/", "/sample/", "/samples/", "/demo/", "/demos/")):
        return "example"
    if any(marker in lower for marker in ("/assets/", "/public/assets/", "/screenshots/")):
        return "static_asset"

    frontend_markers = (
        "frontend/", "client/", "web/", "ui/", "browser/",
        "/frontend/", "/client/", "/web/", "/ui/",
        "/src/app/", "/src/components/", "/src/pages/", "/components/", "/pages/",
    )
    frontend_exts = {".jsx", ".tsx", ".vue", ".svelte", ".component.ts", ".component.js", ".component.html"}
    frontend_import_markers = ("/react/", "/vue/", "/angular/", "@angular", "/svelte/")
    if any(marker in lower for marker in frontend_markers):
        return "frontend_runtime"
    if name.endswith((".component.ts", ".component.js", ".component.html")):
        return "frontend_runtime"
    if ext in {".jsx", ".tsx", ".vue", ".svelte"}:
        return "frontend_runtime"
    if any(marker in lower for marker in frontend_import_markers):
        return "frontend_runtime"

    backend_markers = (
        "routes/", "controllers/", "middleware/", "server.", "api/",
        "repositories/", "repository/", "dao/", "models/", "model/",
        "handlers/", "handler/", "endpoints/", "endpoint/",
    )
    if lower.startswith(backend_markers) or any(f"/{marker}" in lower for marker in backend_markers):
        return "backend_runtime"

    shared_markers = ("lib/", "utils/", "helpers/", "shared/", "common/", "config/")
    if lower.startswith(shared_markers) or any(f"/{marker}" in lower for marker in shared_markers):
        return "shared_runtime"

    return "backend_runtime"


def dominant_file_role(files):
    roles = {file_role(path) for path in (files or [])}
    if not roles:
        return "backend_runtime"
    if "backend_runtime" in roles:
        return "backend_runtime"
    if "runtime" in roles:
        return "backend_runtime"
    if "shared_runtime" in roles:
        return "shared_runtime"
    if "frontend_runtime" in roles:
        return "frontend_runtime"
    if "tooling" in roles:
        return "tooling"
    for role in ("training", "test", "example", "docs", "static_asset", "generated", "third_party"):
        if role in roles:
            return role
    return sorted(roles)[0]


def classify_file(path, semgrep_files):
    lower = path.lower().replace('\\', '/')
    role = file_role(path)
    if role in {"docs", "static_asset", "generated", "third_party"}:
        return 'skip'
    if role in {"test", "example", "training", "tooling"}:
        return 'review'
    # Se semgrep já achou algo → critical
    if path in semgrep_files:
        return 'critical'
    for pat in SKIP_PATH_PATTERNS:
        if pat in lower:
            return 'skip'
    for pat in CRITICAL_PATH_PATTERNS:
        if pat in lower:
            return 'critical'
    return 'review'

def run_phase_3(files, dep_graph, project_map, semgrep_findings):
    print("\n" + "=" * 50)
    print("  FASE 3: TRIAGEM DETERMINÍSTICA")
    print("=" * 50)

    known_files = set(f['path'] for f in files)
    semgrep_files = set(normalize_finding_file(f.get("file", ""), known_files) for f in semgrep_findings)
    triage = {"critical": [], "review": [], "skip": []}
    role_counts = {}

    for f in files:
        if not f['is_code']:
            continue
        role = file_role(f['path'])
        role_counts[role] = role_counts.get(role, 0) + 1
        cat = classify_file(f['path'], semgrep_files)
        triage[cat].append(f['path'])

    c, r, s = len(triage['critical']), len(triage['review']), len(triage['skip'])
    print(f"  Resultado: {c} critical | {r} review | {s} skip")
    print("  Escopo: " + " | ".join(f"{k}: {v}" for k, v in sorted(role_counts.items())))
    return triage


# ==========================================
# FATOS UNIVERSAIS DE SAST
# ==========================================

# O core do scanner trabalha com conceitos universais. Os regexes abaixo nao
# tentam "entender Node.js" especificamente; eles extraem sinais comuns de
# source/sink/sanitizer em varias linguagens para ajudar a LLM e a consolidacao.
FACT_PATTERNS = {
    "source": [
        r"\b(req|request)\.(query|params|body|cookies|headers|url|form|args|data|json)\b",
        r"\bcontext\.query\b",
        r"\breadForm\s*\(",
        r"\b(Request|HttpRequest)\.(Query|Form|Body|Cookies|Headers)\b",
        r"\b@Request(Param|Body|Header|CookieValue)\b",
        r"\brequest\.(args|form|json|cookies|headers|GET|POST|body)\b",
        r"\b(input|stdin|argv|process\.argv|os\.environ|System\.getenv|Environment\.GetEnvironmentVariable)\b",
        r"\bscanf\s*\(|\bgets\s*\(|\bfgets\s*\(|\brecv\s*\(",
    ],
    "sink_command": [
        r"\bexec\s*\(", r"\bexecSync\s*\(", r"\bspawn\s*\(", r"\bchild_process\b",
        r"\bsubprocess\.", r"\bos\.system\s*\(", r"\bpopen\s*\(",
        r"Runtime\.getRuntime\(\)\.exec\s*\(", r"\bProcessBuilder\s*\(",
        r"\bProcess\.Start\s*\(", r"\bsystem\s*\(",
        r"\bCommand::new\s*\(",
    ],
    "sink_code_eval": [
        r"\beval\s*\(", r"\bnew\s+Function\s*\(", r"\bFunction\s*\(",
        r"\bvm\.runIn(NewContext|ThisContext|Context)\s*\(",
        r"\bexecScript\s*\(",
    ],
    "sink_file": [
        r"\bfs\.(readFile|readFileSync|writeFile|writeFileSync)\s*\(",
        r"\breadFile\s*\(", r"\bopen\s*\(", r"\bFile(Read|Write|Stream)\b",
        r"\bpath\.(join|resolve)\s*\(", r"\bPaths\.get\s*\(",
        r"\bstd::fs::", r"\bFile::open\s*\(",
    ],
    "sink_sql": [
        r"\b(query|execute|exec|raw|prepare)\s*\(",
        r"\bSELECT\b|\bINSERT\b|\bUPDATE\b|\bDELETE\b",
        r"\bStatement\b|\bcreateStatement\s*\(",
    ],
    "sink_xss": [
        r"\bsendHtml\s*\(", r"\bres\.(send|end|write)\s*\(",
        r"\binnerHTML\b", r"\bdangerouslySetInnerHTML\b",
        r"\brender_template_string\s*\(", r"<%-", r"\bHtml\.Raw\s*\(",
        r"\bResponse\.Write\s*\(", r"\bwriteHead\s*\(",
    ],
    "sink_ssrf": [
        r"\bfetch\s*\(", r"\bhttp\.(get|request)\s*\(", r"\bhttps\.(get|request)\s*\(",
        r"\brequests\.(get|post|put|delete)\s*\(", r"\bclient\.get\s*\(",
        r"\bHttpClient\b", r"\bRestTemplate\b", r"\bURL\(", r"\breqwest::",
    ],
    "sink_redirect": [
        r"\bredirect\s*\(", r"\bres\.redirect\s*\(", r"\bRedirect\s*\(",
        r"\bLocation\b", r"\bResponse\.Redirect\s*\(",
    ],
    "sink_deserialization": [
        r"\bpickle\.loads?\s*\(", r"\byaml\.load\s*\(", r"\bObjectInputStream\b",
        r"\bBinaryFormatter\b", r"\bJsonConvert\.DeserializeObject\s*\(",
        r"\bserde_json::from_str\s*\(", r"\bparseXml\s*\(", r"\bnoent\b",
    ],
    "sink_secret": [
        r"\b(password|passwd|secret|token|api[_-]?key|apikey|private[_-]?key|databaseurl)\b\s*[:=]",
        r"postgres://|mysql://|mongodb://|AKIA[0-9A-Z]{16}|ghp_[A-Za-z0-9_]+|nvapi-",
    ],
    "sink_proto": [
        r"__proto__", r"\bconstructor\b", r"\bprototype\b",
        r"\bObject\.assign\s*\(", r"\bmerge\w*\s*\(",
    ],
    "sink_session": [
        r"\bSet-Cookie\b", r"\bsetHeader\s*\(\s*['\"]Set-Cookie",
        r"\brandomBytes\s*\(\s*[0-9]+\s*\)", r"\bsession\b", r"\bcookie\b",
    ],
    "sink_csrf": [
        r"\bmethod=[\"']POST[\"']", r"\bPOST\b", r"\bform\b",
    ],
    "sink_crypto": [
        r"\b(md5|sha1)\b", r"\bcreateHash\s*\(\s*['\"](md5|sha1)['\"]",
        r"\bMessageDigest\.getInstance\s*\(\s*['\"](MD5|SHA-1)['\"]",
        r"\bCryptoJS\.(MD5|SHA1)\b", r"\bBCryptPasswordEncoder\s*\(\s*0\s*\)",
        r"\bbtoa\s*\(", r"\batob\s*\(",
    ],
    "sink_authz": [
        r"\b(req|request)\.(user|session)\b", r"\b(auth|authorize|permission|role|admin)\b",
        r"\bUserDetails\b", r"\bPrincipal\b", r"\bClaimsPrincipal\b",
    ],
    "sanitizer": [
        r"\bescapeHtml\s*\(", r"\bescapeAttribute\s*\(", r"\bhtml\.escape\s*\(",
        r"\bHtmlEncoder\b", r"\bEncode\b", r"\bsanitize\w*\s*\(",
        r"\bprepared\b", r"\bparameterized\b", r"\bexecFile\s*\(",
        r"\bisLocalRedirect\s*\(", r"\bsafeRelativeFile\s*\(",
        r"\bnet\.isIP\s*\(", r"\bpath\.basename\s*\(",
        r"\bparseInt\s*\(", r"\bNumber\s*\(",
    ],
}

CATEGORY_REQUIREMENTS = {
    "command_injection": {"sinks": {"sink_command"}, "sources": True},
    "code_injection": {"sinks": {"sink_code_eval"}, "sources": True},
    "sql_injection": {"sinks": {"sink_sql"}, "sources": True},
    "path_traversal": {"sinks": {"sink_file"}, "sources": True},
    "ssrf": {"sinks": {"sink_ssrf"}, "sources": True},
    "xss": {"sinks": {"sink_xss"}, "sources": True},
    "open_redirect": {"sinks": {"sink_redirect"}, "sources": True},
    "deserialization": {"sinks": {"sink_deserialization"}, "sources": True},
    "prototype_pollution": {"sinks": {"sink_proto"}, "sources": True},
    "hardcoded_secret": {"sinks": {"sink_secret"}, "sources": False},
    "session": {"sinks": {"sink_session"}, "sources": False},
    "csrf": {"sinks": {"sink_csrf"}, "sources": False},
    "access_control": {"sinks": {"sink_authz"}, "sources": True},
    "mass_assignment": {"sinks": {"source"}, "sources": True},
    "info_disclosure": {"sinks": {"sink_secret", "sink_xss", "sink_file"}, "sources": False},
    "crypto_weakness": {"sinks": {"sink_crypto"}, "sources": False},
    "csv_injection": {"sinks": {"sink_xss"}, "sources": False},
    "header_injection": {"sinks": {"sink_xss"}, "sources": True},
    "xxe": {"sinks": {"sink_deserialization"}, "sources": True},
    "format_string": {"sinks": {"sink_command"}, "sources": True},
    "weak_auth": {"sinks": set(), "sources": False},
    "denial_of_service": {"sinks": set(), "sources": False},
    "dependency": {"sinks": set(), "sources": False},
    "misconfiguration": {"sinks": set(), "sources": False},
    "rate_limit": {"sinks": set(), "sources": False},
    "business_logic": {"sinks": set(), "sources": False},
}


def normalize_text(value):
    return ' '.join(str(value or '').split())


def line_matches(patterns, line):
    return any(re.search(pattern, line, re.IGNORECASE) for pattern in patterns)


def extract_universal_facts(path, content):
    facts = []
    for idx, line in enumerate(content.splitlines(), 1):
        stripped = line.strip()
        if not stripped:
            continue
        for kind, patterns in FACT_PATTERNS.items():
            if line_matches(patterns, stripped):
                facts.append({
                    "kind": kind,
                    "file": path,
                    "line": idx,
                    "snippet": stripped[:220],
                })
    return facts


def facts_for_bundle(bundle_files):
    facts = []
    for path, content in bundle_files:
        facts.extend(extract_universal_facts(path, content))
    return facts


def format_facts_for_prompt(facts, limit=80):
    if not facts:
        return "=== FATOS SAST EXTRAIDOS ===\nNenhum source/sink/sanitizer obvio detectado por heuristica local."
    lines = ["=== FATOS SAST EXTRAIDOS (source/sink/sanitizer) ==="]
    for fact in facts[:limit]:
        lines.append(f"- {fact['kind']} | {fact['file']}:{fact['line']} | {fact['snippet']}")
    if len(facts) > limit:
        lines.append(f"- ... {len(facts) - limit} fatos omitidos para economizar tokens")
    return "\n".join(lines)


def categorize_vulnerability(vuln):
    title = str(vuln.get("vulnerability", "")).lower()
    if "xss" in title or "cross-site scripting" in title:
        return "xss"
    if "code injection" in title or "arbitrary code" in title:
        return "code_injection"
    if "mass assignment" in title or "over-posting" in title or "overposting" in title:
        return "mass_assignment"
    if "directory listing" in title:
        return "misconfiguration"
    text = " ".join([
        str(vuln.get("vulnerability", "")),
        str(vuln.get("description", "")),
        str(vuln.get("attack_vector", "")),
        str(vuln.get("cwe", "")),
    ]).lower()
    checks = [
        ("code_injection", ("code injection", "eval(", " eval", "cwe-94", "dynamic code", "arbitrary code")),
        ("command_injection", ("command injection", "os command", "cwe-78", "child_process", "shell command", "runtime.exec", "process.start")),
        ("sql_injection", ("sql injection", "sqli", "cwe-89", "legacy query", "nosql injection", "query injection")),
        ("path_traversal", ("path traversal", "lfi", "directory traversal", "cwe-22", "arbitrary file")),
        ("ssrf", ("ssrf", "server-side request forgery", "cwe-918", "metadata service")),
        ("xss", ("xss", "cross-site scripting", "html rendering", "cwe-79", "dom xss")),
        ("open_redirect", ("open redirect", "unvalidated redirect", "cwe-601")),
        ("deserialization", ("deserialization", "deserialize", "pickle", "binaryformatter", "yaml.load", "objectinputstream", "cwe-502")),
        ("prototype_pollution", ("prototype pollution", "__proto__", "cwe-1321")),
        ("csrf", ("csrf", "cross-site request forgery", "anti-csrf", "cwe-352")),
        ("access_control", ("idor", "access control", "missing auth", "authorization", "authentication", "cwe-639", "cwe-862", "cwe-306", "privilege escalation")),
        ("mass_assignment", ("mass assignment", "over-posting", "overposting", "cwe-915")),
        ("session", ("session", "cookie", "samesite", "secure flag", "httponly", "cwe-614", "cwe-1004")),
        ("info_disclosure", ("information disclosure", "debug endpoint", "verbose error", "stack trace", "exposure", "leak", "cwe-200", "cwe-209")),
        ("header_injection", ("header injection", "crlf", "response splitting", "cwe-93")),
        ("crypto_weakness", ("weak hashing", "weak cryptography", "md5", "sha1", "cwe-327", "cwe-328", "weak random")),
        ("weak_auth", ("weak password", "password policy", "password strength", "cwe-521")),
        ("hardcoded_secret", ("hardcoded", "hard-coded", "credential", "api key", "private key", "password in source", "cwe-798")),
        ("xxe", ("xxe", "xml external entity", "cwe-611")),
        ("format_string", ("format string", "cwe-134")),
        ("denial_of_service", ("denial of service", "resource exhaustion", "size limit", "cwe-400", "redos")),
        ("csv_injection", ("csv", "formula injection", "cwe-1236")),
        ("rate_limit", ("rate limiting", "brute force", "cwe-307")),
        ("dependency", ("dependency vulnerabilities", "vulnerable dependency", "cve", "cwe-1395")),
        ("misconfiguration", ("misconfiguration", "dockerfile", "security misconfiguration", "directory listing", "cwe-16")),
        ("business_logic", ("business logic", "inventory", "stock")),
    ]
    for category, needles in checks:
        if any(needle in text for needle in needles):
            return category
    return "unknown"


def fact_kinds_for_files(files, facts_by_file):
    kinds = set()
    for path in files:
        for fact in facts_by_file.get(path, []):
            kinds.add(fact["kind"])
    return kinds


def facts_for_paths(paths, facts_by_file, kinds=None):
    selected = []
    wanted = set(kinds or [])
    for path in paths or []:
        for fact in facts_by_file.get(path, []):
            if not wanted or fact["kind"] in wanted:
                selected.append(fact)
    return selected


def fact_public(fact):
    if not fact:
        return None
    return {
        "kind": fact.get("kind", ""),
        "file": fact.get("file", ""),
        "line": fact.get("line", 0),
        "snippet": fact.get("snippet", ""),
    }


def build_evidence_flow(category, affected_files, bundle_files, facts_by_file):
    """Monta um rastro source->sink auditavel para o finding."""
    required = CATEGORY_REQUIREMENTS.get(category, {"sinks": set(), "sources": False})
    sink_kinds = set(required.get("sinks", set()))
    source_required = bool(required.get("sources"))
    bundle_paths = list(bundle_files or affected_files or [])

    source_facts = facts_for_paths(bundle_paths, facts_by_file, {"source"}) if source_required else []
    affected_sink_facts = facts_for_paths(affected_files, facts_by_file, sink_kinds) if sink_kinds else []
    bundle_sink_facts = facts_for_paths(bundle_paths, facts_by_file, sink_kinds) if sink_kinds else []
    sink_facts = affected_sink_facts or bundle_sink_facts
    sanitizer_facts = facts_for_paths(bundle_paths, facts_by_file, {"sanitizer"})

    first_source = source_facts[0] if source_facts else None
    first_sink = sink_facts[0] if sink_facts else None
    source_to_sink = ""
    if first_source and first_sink:
        source_to_sink = f"{first_source['file']}:{first_source['line']} -> {first_sink['file']}:{first_sink['line']}"
    elif first_sink:
        source_to_sink = f"sink: {first_sink['file']}:{first_sink['line']}"

    return {
        "category": category,
        "source_required": source_required,
        "sink_kinds": sorted(sink_kinds),
        "has_source": (not source_required) or bool(source_facts),
        "has_sink": (not sink_kinds) or bool(sink_facts),
        "source_file": first_source.get("file", "") if first_source else "",
        "sink_file": first_sink.get("file", "") if first_sink else "",
        "source_to_sink": source_to_sink,
        "sources": [fact_public(f) for f in source_facts[:3]],
        "sinks": [fact_public(f) for f in sink_facts[:3]],
        "sanitizers": [fact_public(f) for f in sanitizer_facts[:5]],
    }


def snippet_in_files(snippet, files, file_contents):
    normalized = normalize_text(snippet)
    if not normalized or len(normalized) < 15:
        return False
    for path in files:
        content = file_contents.get(path, "")
        if normalized in normalize_text(content):
            return True
    return False


def has_semgrep_overlap(files, semgrep_findings, known_files):
    rel_files = set(files)
    for finding in semgrep_findings:
        normalized = normalize_finding_file(finding.get("file", ""), known_files)
        if normalized in rel_files:
            return True
    return False


RISKY_SINK_KINDS = {
    "sink_command", "sink_code_eval", "sink_file", "sink_sql", "sink_xss", "sink_ssrf",
    "sink_redirect", "sink_deserialization", "sink_proto", "sink_session",
    "sink_crypto", "sink_authz",
}


LOW_RUNTIME_PATH_MARKERS = (
    "/test/", "/tests/", ".spec.", ".test.", "/fixture", "/fixtures/",
    "/examples/", "/docs/", "/documentation/", "/screenshots/", "/data/static/",
)


def bundle_priority(bundle_files, semgrep_findings, known_files):
    paths = [path for path, _ in bundle_files]
    facts = facts_for_bundle(bundle_files)
    kinds = {fact["kind"] for fact in facts}
    score = 0
    reasons = []
    role = dominant_file_role(paths)

    if has_semgrep_overlap(paths, semgrep_findings, known_files):
        score += 100
        reasons.append("semgrep")

    risky_sinks = kinds & RISKY_SINK_KINDS
    if "source" in kinds and risky_sinks:
        score += 60
        reasons.append("source+sink")
    elif risky_sinks:
        score += 25
        reasons.append("sink")

    if "sink_secret" in kinds:
        score += 45
        reasons.append("secret")
    if "sink_csrf" in kinds and "source" in kinds:
        score += 15
        reasons.append("csrf-signal")

    score += min(25, len(facts) // 3)

    if role in NON_RUNTIME_ROLES:
        score -= 45
        reasons.append(f"non-runtime:{role}")
    elif role in TOOLING_ROLES:
        score -= 20
        reasons.append("tooling")

    return score, ", ".join(reasons) if reasons else "baixo sinal"


def bundle_analysis_mode(score, reason):
    reason = reason or ""
    strong_markers = ("semgrep", "source+sink", "secret")
    if any(marker in reason for marker in strong_markers) or score >= 80:
        return "confirmed"
    return "exploration"


def select_bundles_for_profile(scored_bundles, max_bundles, profile):
    profile_cfg = scan_profile_config(profile)
    min_score = profile_cfg["min_bundle_score"]
    exploration_budget = int(max_bundles * profile_cfg["exploration_ratio"])
    confirmed_budget = max(0, max_bundles - exploration_budget)

    confirmed = []
    exploration = []
    for score, reason, name, bundle_files in scored_bundles:
        if score < min_score:
            continue
        mode = bundle_analysis_mode(score, reason)
        item = (name, bundle_files, mode, score, reason)
        if mode == "confirmed":
            confirmed.append(item)
        else:
            exploration.append(item)

    selected = confirmed[:confirmed_budget]
    remaining = max(0, max_bundles - len(selected))
    selected.extend(exploration[:min(exploration_budget, remaining)])

    if len(selected) < max_bundles and profile_cfg["name"] != "ci":
        used = {(name, tuple(path for path, _ in files)) for name, files, *_ in selected}
        for item in confirmed[confirmed_budget:] + exploration[exploration_budget:]:
            key = (item[0], tuple(path for path, _ in item[1]))
            if key not in used:
                selected.append(item)
                used.add(key)
            if len(selected) >= max_bundles:
                break

    return selected, len(confirmed), len(exploration)


# ==========================================
# FASE 4: ANALISE PROFUNDA
# ==========================================

def analyze_bundle(bundle_name, bundle_files, semgrep_findings, route_context, print_lock, counter, project_inventory="", analysis_mode="confirmed"):
    """Analisa um bundle (fluxo completo: controller+service+repo+view)"""
    code_parts = []
    all_paths = []
    for path, content in bundle_files:
        code_parts.append(f"=== {path} ===\n{content}")
        all_paths.append(path)
    local_facts = facts_for_bundle(bundle_files)
    facts_context = format_facts_for_prompt(local_facts)

    # Semgrep hints for files in this bundle
    semgrep_ctx = ""
    bundle_semgrep = [f for f in semgrep_findings if any(p in f.get("file", "") for p in all_paths)]
    if bundle_semgrep:
        semgrep_ctx = f"\n=== SEMGREP JA ENCONTROU NESTES ARQUIVOS ===\n{json.dumps(bundle_semgrep, indent=2, ensure_ascii=False)}\n"

    prompt = f"""Voce e um auditor de seguranca especialista em SAST. Analise este fluxo de arquivos.

CONTEXTO: Voce recebeu FATOS locais extraidos por heuristicas universais, achados Semgrep e codigo-fonte.
MODO DE ANALISE: {analysis_mode}

SUA TAREFA:
1. Valide se existe fluxo source->sink sem sanitizer usando os FATOS SAST abaixo.
2. Use Semgrep como evidencia forte, mas NAO dependa dele como unica fonte.
3. Identifique vulnerabilidades adicionais apenas quando o codigo fornecido provar o fluxo.
4. Para todo finding: OBRIGATORIO citar code_snippet LITERAL do codigo fornecido.

REGRAS ABSOLUTAS:
1. affected_files DEVE conter APENAS caminhos do INVENTARIO abaixo
2. code_snippet DEVE ser citacao LITERAL de codigo que aparece nos arquivos fornecidos
3. Se nao pode provar com codigo FORNECIDO, NAO reporte
4. NAO invente arquivos, funcoes ou variaveis que nao existem no codigo
5. Se o arquivo analisado for trivial (apenas imports/setup), reporte APENAS o que e VISIVEL
6. Reporte cada vulnerabilidade UMA UNICA VEZ
7. Formulario ou link que apenas aponta para outra rota NAO e vulnerabilidade por si so; reporte no handler/sink real.
8. Nao reporte "potential" ou "se algum outro codigo..." sem sink mostrado neste bundle.
9. Se MODO DE ANALISE for exploration, seja ainda mais conservador: reporte apenas achados com fluxo claro e deixe ideias fracas em notes.

CATEGORIAS (universal, qualquer linguagem):
- Injection (SQL, Command, Template, LDAP, XPath)
- XSS (Reflected, Stored, DOM-based)
- Broken Access Control (IDOR, Missing Auth, Privilege Escalation)
- Cryptographic Failures (Hardcoded secrets, Weak hashing, Plaintext storage)
- Security Misconfiguration (Debug mode, Default credentials, Verbose errors)
- SSRF (Server-Side Request Forgery)
- Path Traversal / LFI / Directory Traversal
- Open Redirect
- Insecure Deserialization
- Mass Assignment / Prototype Pollution
- Insecure Session/Cookie Management
- CSRF (missing anti-CSRF on state-changing operations)

JSON: {{"vulnerabilities": [{{"vulnerability": "Nome", "severity": "Critical|High|Medium|Low",
"affected_files": ["path/to/file"], "line_number": 0,
"code_snippet": "citacao LITERAL do codigo vulneravel",
"description": "fluxo source->sink com explicacao",
"attack_vector": "como explorar", "fix_suggestion": "correcao", "cwe": "CWE-XXX"}}],
"notes": ""}}

{project_inventory}
{facts_context}
{route_context}
{semgrep_ctx}
{chr(10).join(code_parts)}"""

    response = call_llm(prompt, max_tokens=8192)

    try:
        result = json.loads(response)
    except:
        result = {"vulnerabilities": [], "notes": "Erro parsing"}

    vulns = result.get("vulnerabilities", [])

    with print_lock:
        counter[0] += 1
        status = f"[{len(vulns)} vulns]" if vulns else "[LIMPO]"
        files_str = ", ".join(all_paths[:3]) + ("..." if len(all_paths) > 3 else "")
        print(f"  [{counter[0]}/{counter[1]}] {status} {analysis_mode} {bundle_name} ({len(all_paths)} arquivos: {files_str})")

    return {
        "bundle": bundle_name, "files": all_paths,
        "analysis_mode": analysis_mode,
        "analysis": result
    }


def build_bundles(triage, dep_graph, files):
    """Agrupa arquivos em bundles por fluxo (entry point + seus imports transitivos)"""
    lookup = {f['path']: f for f in files}
    targets = set(triage.get("critical", []) + triage.get("review", []))
    used = set()
    bundles = []

    # Entry points: qualquer arquivo com handler/controller/route/endpoint/api (universal)
    entry_keywords = ('controller', 'handler', 'endpoint', 'route', 'api/', 'views/', 'pages/')
    entry_points = [p for p in targets if any(k in p.lower().replace('\\', '/') for k in entry_keywords)]

    for ep in sorted(entry_points):
        if ep in used:
            continue
        # Coletar imports transitivos (max depth 3)
        bundle_paths = [ep]
        to_visit = list(dep_graph.get(ep, []))
        depth = 0
        while to_visit and depth < 3:
            next_visit = []
            for imp in to_visit:
                if imp not in used and imp not in bundle_paths and imp in targets:
                    bundle_paths.append(imp)
                    next_visit.extend(dep_graph.get(imp, []))
            to_visit = next_visit
            depth += 1
        for p in bundle_paths:
            used.add(p)
        name = Path(ep).stem
        bundle_files = [(p, lookup[p]['content']) for p in bundle_paths if p in lookup]
        if bundle_files:
            bundles.append((name, bundle_files))

    # Arquivos solo (não importados por ninguém, ex: secrets.js, store.js, server.js)
    # TODOS são analisados sem exceção — o filtro anti-alucinação cuida do resto
    for p in sorted(targets - used):
        if p in lookup:
            name = Path(p).stem
            bundles.append((name, [(p, lookup[p]['content'])]))

    return bundles

def run_phase_4(triage, dep_graph, files, route_table, router_file, semgrep_findings):
    print("\n" + "=" * 50)
    print("  FASE 4: ANALISE POR FLUXO (BUNDLES)")
    print("=" * 50)

    if not LLM_ENABLED or client is None:
        print("  [SKIP] LLM desativada; usando apenas Trivy/Semgrep/Gitleaks na consolidacao.")
        return []

    route_context = ""
    if route_table and isinstance(route_table, dict):
        route_context = f"\n=== TABELA DE ROTAS DO PROJETO ===\n{json.dumps(route_table, indent=2, ensure_ascii=False)}\n"
    elif route_table and isinstance(route_table, str):
        route_context = f"\n=== TABELA DE ROTAS DO PROJETO ===\n{route_table}\n"

    # Inventário de arquivos do projeto (grounding anti-alucinação)
    all_project_paths = sorted(f['path'] for f in files if f['is_code'])
    inventory = "=== INVENTARIO DO PROJETO (GROUND TRUTH) ===\n"
    inventory += "Estes sao os UNICOS arquivos que existem. NUNCA referencie um arquivo fora desta lista:\n"
    inventory += "\n".join(f"- {p}" for p in all_project_paths)

    bundles = build_bundles(triage, dep_graph, files)
    scored_bundles = []
    known_files = set(all_project_paths)
    for name, bundle_files in bundles:
        score, reason = bundle_priority(bundle_files, semgrep_findings, known_files)
        if score > 0:
            scored_bundles.append((score, reason, name, bundle_files))

    scored_bundles.sort(key=lambda item: item[0], reverse=True)
    selected_bundles, strong_count, exploration_count = select_bundles_for_profile(scored_bundles, LLM_MAX_BUNDLES, SCAN_PROFILE)
    skipped = max(0, len(bundles) - len(selected_bundles))
    selected_modes = {mode: sum(1 for _, _, m, _, _ in selected_bundles if m == mode) for mode in ("confirmed", "exploration")}

    print(f"  Bundles criados: {len(bundles)} (agrupando {sum(len(bf) for _, bf in bundles)} arquivos)")
    print(f"  Bundles selecionados para LLM: {len(selected_bundles)} | Pulados por baixo sinal/orcamento: {skipped}")
    print(f"  Perfil: {SCAN_PROFILE} | Fortes disponiveis: {strong_count} | Exploratorios disponiveis: {exploration_count}")
    print(f"  Selecionados: {selected_modes['confirmed']} confirmed | {selected_modes['exploration']} exploration")
    print(f"  Workers LLM: {LLM_WORKERS} | Intervalo global: {LLM_MIN_INTERVAL_SECONDS:.1f}s | Orcamento: {LLM_MAX_BUNDLES}")

    print_lock = threading.Lock()
    counter = [0, len(selected_bundles)]
    results = []

    with concurrent.futures.ThreadPoolExecutor(max_workers=LLM_WORKERS) as executor:
        future_to_name = {}
        for name, bundle_files, analysis_mode, score, reason in selected_bundles:
            future = executor.submit(
                analyze_bundle, name, bundle_files, semgrep_findings,
                route_context, print_lock, counter, inventory, analysis_mode
            )
            future_to_name[future] = name

        for future in concurrent.futures.as_completed(future_to_name):
            try:
                res = future.result()
                results.append(res)
            except Exception as exc:
                name = future_to_name[future]
                print(f"  [ERRO] Falha no bundle {name}: {exc}")

    return results


# ==========================================
# FASE 5: CONSOLIDACAO MULTI-FONTE
# ==========================================

def compute_confidence_legacy(vuln, known_files, all_content_blob, semgrep_findings):
    """Calcula score de confiança para um finding."""
    score = 0

    # +3 se veio de ferramenta determinística (não LLM)
    if vuln.get('source', '') != 'llm':
        score += 3

    # +2 se affected_files existem
    claimed = vuln.get('affected_files', [])
    if isinstance(claimed, list):
        valid = [f for f in claimed if f in known_files]
        if valid:
            score += 2

    # +2 se code_snippet aparece no código real
    snippet = vuln.get('code_snippet', '').strip()
    if snippet and len(snippet) >= 15 and all_content_blob:
        normalized = ' '.join(snippet.split())
        if normalized in all_content_blob:
            score += 2

    # +1 se tem CWE
    if vuln.get('cwe'):
        score += 1

    # +2 se Semgrep confirmou no mesmo arquivo
    for sf in semgrep_findings:
        if sf.get('file') in claimed:
            score += 2
            break

    # Classificação
    if score >= 7: return score, "confirmed"
    if score >= 5: return score, "likely"
    if score >= 3: return score, "needs_review"
    return score, "suspicious"


def run_phase_5_legacy(raw_results, trivy_results, semgrep_findings, gitleaks_findings, project_files=None, file_contents=None):
    print("\n" + "=" * 50)
    print("  FASE 5: CONSOLIDACAO + SCORE DE CONFIANCA")
    print("=" * 50)

    SEVERITY_ORDER = {"critical": 0, "high": 1, "medium": 2, "low": 3}
    SEVERITY_MAP = {"error": "High", "warning": "Medium", "info": "Low"}
    known_files = set(project_files or [])
    contents = file_contents or {}
    normalized_contents = {}
    for path, content in contents.items():
        normalized_contents[path] = ' '.join(content.split())
    all_content_blob = ' '.join(normalized_contents.values())

    vulns = []
    seen = set()
    vuln_id = 1
    hallucination_count = 0
    snippet_hallucination_count = 0

    # 1. LLM findings
    for r in raw_results:
        bundle_files = r.get('files', [r.get('file', '')])
        for v in r['analysis'].get('vulnerabilities', []):
            vuln_type = v.get('vulnerability', '').lower().strip()
            key = vuln_type
            if key in seen:
                continue

            # FILTRO 1: validar affected_files
            claimed_files = v.get('affected_files', bundle_files)
            if known_files and isinstance(claimed_files, list):
                valid_files = [f for f in claimed_files if f in known_files]
                if not valid_files:
                    hallucination_count += 1
                    continue
                claimed_files = valid_files

            # FILTRO 2: validar code_snippet
            snippet = v.get('code_snippet', '').strip()
            if snippet and all_content_blob and len(snippet) >= 15:
                snippet_normalized = ' '.join(snippet.split())
                if snippet_normalized not in all_content_blob:
                    core = snippet_normalized[:80]
                    if core not in all_content_blob:
                        snippet_hallucination_count += 1
                        continue

            sev = v.get('severity', 'Medium')
            sev = SEVERITY_MAP.get(sev.lower(), sev)

            seen.add(key)
            vulns.append({
                "id": f"VULN-{vuln_id:03d}",
                "vulnerability": v.get('vulnerability', ''),
                "severity": sev,
                "source": "llm",
                "affected_files": claimed_files,
                "code_snippet": v.get('code_snippet', ''),
                "description": v.get('description', ''),
                "attack_vector": v.get('attack_vector', ''),
                "fix_suggestion": v.get('fix_suggestion', ''),
                "cwe": v.get('cwe', ''),
            })
            vuln_id += 1

    if hallucination_count:
        print(f"  [FILTRO] {hallucination_count} achados descartados (arquivos inexistentes)")
    if snippet_hallucination_count:
        print(f"  [FILTRO] {snippet_hallucination_count} achados descartados (code_snippet fabricado)")

    # 2. Gitleaks findings
    if gitleaks_findings:
        secret_files = list(set(s.get('file', '') for s in gitleaks_findings))
        rules = list(set(s.get('rule', '') for s in gitleaks_findings))
        key = "hardcoded secrets (gitleaks)"
        if key not in seen:
            seen.add(key)
            vulns.append({
                "id": f"VULN-{vuln_id:03d}",
                "vulnerability": "Hardcoded Secrets/Keys",
                "severity": "High",
                "source": "gitleaks",
                "affected_files": secret_files[:10],
                "code_snippet": "",
                "description": f"Gitleaks encontrou {len(gitleaks_findings)} secrets. Rules: {', '.join(rules[:5])}",
                "attack_vector": "Acesso ao repositório expõe credenciais, tokens e chaves de API.",
                "fix_suggestion": "Usar variáveis de ambiente ou gerenciador de segredos.",
                "cwe": "CWE-798",
            })
            vuln_id += 1

    # 3. Semgrep findings
    for sf in semgrep_findings:
        rule = sf.get('rule_id', '').split('.')[-1].lower()
        key = f"semgrep-{rule}-{sf.get('file','')}-{sf.get('line',0)}"
        if key in seen:
            continue
        seen.add(key)
        raw_sev = sf.get('severity', 'Medium')
        sev = SEVERITY_MAP.get(raw_sev.lower(), raw_sev.capitalize())
        vulns.append({
            "id": f"VULN-{vuln_id:03d}",
            "vulnerability": sf.get('message', rule)[:100],
            "severity": sev,
            "source": "semgrep",
            "affected_files": [sf.get('file', '')],
            "code_snippet": sf.get('code', ''),
            "description": sf.get('message', ''),
            "attack_vector": "",
            "fix_suggestion": "",
            "cwe": ", ".join(sf.get('metadata', {}).get('cwe', [])),
        })
        vuln_id += 1

    # 4. Trivy CVEs
    trivy_vulns = trivy_results.get('vulnerabilities', [])
    if trivy_vulns:
        by_sev = {}
        for tv in trivy_vulns:
            s = tv.get('severity', 'UNKNOWN').capitalize()
            by_sev.setdefault(s, []).append(tv)
        for sev, items in by_sev.items():
            pkgs = list(set(f"{v['package']}@{v['installed_version']}" for v in items))
            vulns.append({
                "id": f"VULN-{vuln_id:03d}",
                "vulnerability": f"Dependency Vulnerabilities ({sev})",
                "severity": sev if sev in ('Critical', 'High', 'Medium', 'Low') else 'Medium',
                "source": "trivy",
                "affected_files": ["package.json"],
                "code_snippet": "",
                "description": f"{len(items)} CVEs: {', '.join(pkgs[:8])}{'...' if len(pkgs) > 8 else ''}",
                "attack_vector": "Exploração de pacotes desatualizados.",
                "fix_suggestion": "Atualizar dependências para versões corrigidas.",
                "cwe": "CWE-1395",
            })
            vuln_id += 1

    # 5. Score de confiança
    for v in vulns:
        score, classification = compute_confidence(v, known_files, all_content_blob, semgrep_findings)
        v['confidence_score'] = score
        v['confidence'] = classification

    # Ordenar por severidade, depois por score
    vulns.sort(key=lambda v: (SEVERITY_ORDER.get(v['severity'].lower(), 9), -v.get('confidence_score', 0)))

    counts = {"critical": 0, "high": 0, "medium": 0, "low": 0}
    conf_counts = {"confirmed": 0, "likely": 0, "needs_review": 0, "suspicious": 0}
    for v in vulns:
        s = v['severity'].lower()
        if s in counts:
            counts[s] += 1
        c = v.get('confidence', 'suspicious')
        if c in conf_counts:
            conf_counts[c] += 1

    summary = {
        "total_vulnerabilities": len(vulns),
        **counts,
        "confidence": conf_counts,
        "top_risk": vulns[0]['vulnerability'] if vulns else "Nenhuma vulnerabilidade encontrada"
    }

    print(f"  LLM findings: {sum(1 for v in vulns if v['source'] == 'llm')}")
    print(f"  Semgrep findings: {sum(1 for v in vulns if v['source'] == 'semgrep')}")
    print(f"  Trivy dep groups: {sum(1 for v in vulns if v['source'] == 'trivy')}")
    print(f"  Total: {len(vulns)} vulns")
    print(f"  {counts['critical']} Critical | {counts['high']} High | {counts['medium']} Medium | {counts['low']} Low")
    print(f"  Confiança: {conf_counts['confirmed']} confirmed | {conf_counts['likely']} likely | {conf_counts['needs_review']} review | {conf_counts['suspicious']} suspicious")

    return {"vulnerabilities": vulns, "summary": summary}

# ==========================================
# FASE 5.1: CONSOLIDACAO UNIVERSAL COM EVIDENCIA
# ==========================================

def normalize_finding_file(path, known_files):
    raw = str(path or '').replace('\\', '/')
    if raw in known_files:
        return raw
    for known in known_files:
        if raw.endswith('/' + known) or raw.endswith(known):
            return known
    return raw


def normalize_claimed_files(claimed_files, bundle_files, known_files):
    if not isinstance(claimed_files, list) or not claimed_files:
        claimed_files = bundle_files
    bundle_set = set(bundle_files)
    valid = []
    for item in claimed_files:
        normalized = normalize_finding_file(item, known_files)
        if normalized in known_files and normalized in bundle_set and normalized not in valid:
            valid.append(normalized)
    return valid


def semgrep_category(rule_text):
    lower = str(rule_text or '').lower()
    if any(x in lower for x in ('eval', 'code injection', 'cwe-94')):
        return 'code_injection'
    if any(x in lower for x in ('child-process', 'command', 'exec', 'processbuilder', 'subprocess')):
        return 'command_injection'
    if any(x in lower for x in ('sql', 'sequelize', 'mongoose', 'nosql', 'injection')):
        return 'sql_injection'
    if any(x in lower for x in ('path traversal', 'lfi', 'fs', 'file', 'readfile', 'non-literal-fs')):
        return 'path_traversal'
    if any(x in lower for x in ('ssrf', 'request', 'fetch', 'axios', 'http')):
        return 'ssrf'
    if any(x in lower for x in ('xss', 'html', 'template', 'innerhtml')):
        return 'xss'
    if any(x in lower for x in ('csrf', 'cross-site request')):
        return 'csrf'
    if any(x in lower for x in ('xxe', 'xml external entity', 'noent')):
        return 'xxe'
    if any(x in lower for x in ('format string', 'externally-controlled format')):
        return 'format_string'
    if any(x in lower for x in ('unmaintained', 'third party components', 'vulnerable package')):
        return 'dependency'
    if any(x in lower for x in ('redirect', 'location header')):
        return 'open_redirect'
    if any(x in lower for x in ('cookie', 'session', 'jwt')):
        return 'session'
    if any(x in lower for x in ('secret', 'password', 'token', 'apikey', 'api-key')):
        return 'hardcoded_secret'
    if any(x in lower for x in ('md5', 'sha1', 'crypto', 'random')):
        return 'crypto_weakness'
    if any(x in lower for x in ('deserial', 'pickle', 'yaml.load')):
        return 'deserialization'
    return 'unknown'


def best_core_file(category, files, facts_by_file):
    required = CATEGORY_REQUIREMENTS.get(category, {})
    sink_kinds = required.get("sinks", set())
    for path in files:
        kinds = {fact["kind"] for fact in facts_by_file.get(path, [])}
        if kinds & sink_kinds:
            return path
    return files[0] if files else ''


def slug_part(value, limit=80):
    text = normalize_text(value).lower()
    text = re.sub(r"[^a-z0-9._:/-]+", "-", text)
    return text[:limit].strip("-")


def fingerprint_for_finding(category, files, facts_by_file, vuln=None):
    vuln = vuln or {}
    core = best_core_file(category, files, facts_by_file)
    name = slug_part(vuln.get("vulnerability", ""), 64)
    snippet = slug_part(vuln.get("code_snippet", ""), 64)
    return f"{category}:{core}:{name}:{snippet}"


def speculative_text(vuln):
    text = " ".join([
        str(vuln.get("vulnerability", "")),
        str(vuln.get("description", "")),
        str(vuln.get("attack_vector", "")),
    ]).lower()
    markers = (
        "potential", "potencial", "if ", "could", "poderia",
        "pode haver", "sem validacao visivel", "nao visivel",
        "no visible", "presumably", "possivel",
    )
    return any(marker in text for marker in markers)


def score_llm_finding(vuln, files, bundle_files, file_contents, facts_by_file, semgrep_findings, known_files):
    category = categorize_vulnerability(vuln)
    role = dominant_file_role(files)
    affected_kinds = fact_kinds_for_files(files, facts_by_file)
    bundle_kinds = fact_kinds_for_files(bundle_files, facts_by_file)
    required = CATEGORY_REQUIREMENTS.get(category, {"sinks": set(), "sources": False})
    sink_kinds = required.get("sinks", set())

    has_sink = not sink_kinds or bool((affected_kinds | bundle_kinds) & sink_kinds)
    has_source = (not required.get("sources")) or ("source" in bundle_kinds)
    has_semgrep = has_semgrep_overlap(files, semgrep_findings, known_files)
    snippet_ok = snippet_in_files(vuln.get("code_snippet", ""), files, file_contents)

    score = 0
    reasons = []
    score += 2
    reasons.append("affected_files existem e pertencem ao bundle")

    if snippet_ok:
        score += 3
        reasons.append("code_snippet literal encontrado nos affected_files")

    if vuln.get("cwe"):
        score += 1
        reasons.append("CWE informado")

    if has_source:
        score += 2
        reasons.append("source compativel detectado no fluxo")
    else:
        reasons.append("source nao comprovado no fluxo")

    if has_sink:
        score += 3
        reasons.append("sink compativel detectado no fluxo")
    else:
        reasons.append("sink compativel nao comprovado")

    if has_semgrep:
        score += 3
        reasons.append("Semgrep confirmou arquivo relacionado")

    if speculative_text(vuln):
        score -= 2
        reasons.append("texto especulativo detectado")

    if category == "unknown":
        score = min(score, 4)
        reasons.append("categoria desconhecida exige revisao manual")

    if category in {"business_logic", "rate_limit", "weak_auth", "denial_of_service"}:
        score = min(score, 4)
        reasons.append("categoria exige revisao manual por ser regra de negocio/controle ausente")

    if category in {"csrf", "access_control"} and not has_semgrep:
        score = min(score, 5)
        reasons.append("controle ausente sem ferramenta confirmando fica limitado")

    if role in NON_RUNTIME_ROLES:
        score = min(score, 4)
        reasons.append(f"arquivo fora do runtime ({role}); nao entra como vulnerabilidade de producao")
    elif role in TOOLING_ROLES:
        score = min(score, 6)
        reasons.append("achado em tooling/CI separado do runtime")

    if not has_sink and category not in {"hardcoded_secret", "access_control", "csrf", "rate_limit", "business_logic", "dependency", "misconfiguration", "weak_auth", "denial_of_service"}:
        score = min(score, 4)
        reasons.append("sem sink, nao entra como vulnerabilidade confirmada")

    if not has_source and required.get("sources"):
        score = min(score, 5)
        reasons.append("sem source, fica limitado")

    if score >= 8:
        confidence = "confirmed"
    elif score >= 6:
        confidence = "likely"
    elif score >= 4:
        confidence = "needs_review"
    else:
        confidence = "suspicious"

    return score, confidence, category, reasons


def score_tool_finding(source, severity="Medium"):
    if source in {"trivy", "gitleaks"}:
        return 9, "confirmed"
    if source == "semgrep":
        if str(severity).lower() in {"error", "critical", "high"}:
            return 9, "confirmed"
        return 7, "confirmed"
    return 4, "needs_review"


STRICT_GATE_CATEGORIES = {
    "access_control", "csrf", "open_redirect", "mass_assignment",
    "business_logic", "weak_auth", "rate_limit",
}
FRONTEND_CONFIRMED_CATEGORIES = {"xss", "code_injection", "hardcoded_secret"}
NO_SOURCE_STRONG_CATEGORIES = {"hardcoded_secret", "crypto_weakness", "misconfiguration", "dependency", "session"}
HIGH_CONFIDENCE_FLOW_CATEGORIES = {
    "sql_injection", "command_injection", "code_injection", "path_traversal",
    "ssrf", "xss", "deserialization", "xxe", "header_injection",
    "format_string", "hardcoded_secret", "crypto_weakness", "misconfiguration",
}


def has_tool_confirmation(item):
    return item.get("source") != "llm" or bool(item.get("tool_overlap"))


def has_strong_evidence_flow(item):
    flow = item.get("evidence_flow") or {}
    category = item.get("category", "")
    if category in NO_SOURCE_STRONG_CATEGORIES:
        return bool(flow.get("has_sink")) or bool(item.get("code_snippet"))
    return bool(flow.get("has_source")) and bool(flow.get("has_sink")) and bool(flow.get("source_to_sink"))


def profile_gate_item(item, scan_profile=None):
    """Decide se um finding pode entrar no relatorio principal."""
    profile_cfg = scan_profile_config(scan_profile)
    profile = profile_cfg["name"]
    category = item.get("category", "unknown")
    role = item.get("file_role", dominant_file_role(item.get("affected_files", [])))
    analysis_mode = item.get("analysis_mode", "confirmed")
    source = item.get("source", "")

    if category == "unknown":
        return "novel", "categoria desconhecida: novel_candidate"

    if role == "frontend_runtime" and category not in FRONTEND_CONFIRMED_CATEGORIES:
        return "review", f"frontend_runtime + {category} exige revisao"

    if source == "llm" and category in STRICT_GATE_CATEGORIES:
        if not has_tool_confirmation(item) and not has_strong_evidence_flow(item):
            return "review", f"{category} exige source_to_sink forte ou ferramenta confirmando"

    if source == "llm" and analysis_mode == "exploration":
        if not (has_strong_evidence_flow(item) and category in HIGH_CONFIDENCE_FLOW_CATEGORIES and item.get("confidence_score", 0) >= 12):
            return "review", "bundle exploratorio nao promove achado fraco para confirmed"

    if source == "llm" and profile == "ci":
        if category not in NO_SOURCE_STRONG_CATEGORIES and not has_strong_evidence_flow(item):
            return "review", "perfil ci exige fluxo forte"
        if item.get("confidence_score", 0) < 8:
            return "review", "perfil ci exige score confirmado"

    if source == "llm" and profile in {"audit", "ci"}:
        if category in {"open_redirect", "mass_assignment", "info_disclosure"} and role == "frontend_runtime":
            return "review", f"{category} frontend fica em revisao no perfil {profile}"

    return "primary", "passou nos gates do perfil"


def run_phase_5(raw_results, trivy_results, semgrep_findings, gitleaks_findings, project_files=None, file_contents=None, scan_profile=None):
    print("\n" + "=" * 50)
    print("  FASE 5: CONSOLIDACAO + EVIDENCIA UNIVERSAL")
    print("=" * 50)

    SEVERITY_ORDER = {"critical": 0, "high": 1, "medium": 2, "low": 3}
    SEVERITY_MAP = {"error": "High", "warning": "Medium", "info": "Low"}
    active_profile = (scan_profile or SCAN_PROFILE or "audit").lower()
    known_files = set(project_files or [])
    contents = file_contents or {}
    facts_by_file = {path: extract_universal_facts(path, content) for path, content in contents.items()}

    primary = []
    review = []
    novel = []
    tooling = []
    non_runtime = []
    discarded = []
    llm_candidates = []
    seen_tool = set()
    vuln_id = 1
    hallucination_count = 0
    snippet_hallucination_count = 0

    for r in raw_results:
        bundle_files = r.get('files', [r.get('file', '')])
        analysis_mode = r.get("analysis_mode", "confirmed")
        for v in r['analysis'].get('vulnerabilities', []):
            claimed_files = normalize_claimed_files(v.get('affected_files', bundle_files), bundle_files, known_files)
            if not claimed_files:
                hallucination_count += 1
                discarded.append({
                    "reason": "affected_files inexistentes ou fora do bundle",
                    "vulnerability": v.get("vulnerability", ""),
                    "bundle": r.get("bundle", ""),
                    "affected_files": v.get("affected_files", []),
                })
                continue

            snippet = v.get('code_snippet', '').strip()
            if not snippet or not snippet_in_files(snippet, claimed_files, contents):
                snippet_hallucination_count += 1
                discarded.append({
                    "reason": "code_snippet ausente ou nao encontrado nos affected_files",
                    "vulnerability": v.get("vulnerability", ""),
                    "bundle": r.get("bundle", ""),
                    "affected_files": claimed_files,
                    "code_snippet": snippet,
                })
                continue

            sev = v.get('severity', 'Medium')
            sev = SEVERITY_MAP.get(sev.lower(), sev)
            score, confidence, category, reasons = score_llm_finding(
                v, claimed_files, bundle_files, contents, facts_by_file, semgrep_findings, known_files
            )
            evidence_flow = build_evidence_flow(category, claimed_files, bundle_files, facts_by_file)

            llm_candidates.append({
                "vulnerability": v.get('vulnerability', ''),
                "severity": sev,
                "source": "llm",
                "affected_files": claimed_files,
                "file_role": dominant_file_role(claimed_files),
                "code_snippet": v.get('code_snippet', ''),
                "description": v.get('description', ''),
                "attack_vector": v.get('attack_vector', ''),
                "fix_suggestion": v.get('fix_suggestion', ''),
                "cwe": v.get('cwe', ''),
                "category": category,
                "confidence_score": score,
                "confidence": confidence,
                "evidence": reasons,
                "evidence_flow": evidence_flow,
                "source_file": evidence_flow.get("source_file", ""),
                "sink_file": evidence_flow.get("sink_file", ""),
                "source_to_sink": evidence_flow.get("source_to_sink", ""),
                "bundle": r.get("bundle", ""),
                "analysis_mode": analysis_mode,
                "_fingerprint": fingerprint_for_finding(category, claimed_files, facts_by_file, v),
            })

    grouped = {}
    for candidate in llm_candidates:
        key = candidate["_fingerprint"]
        current = grouped.get(key)
        if not current or candidate["confidence_score"] > current["confidence_score"]:
            grouped[key] = candidate

    for candidate in grouped.values():
        candidate.pop("_fingerprint", None)
        role = candidate.get("file_role", dominant_file_role(candidate.get("affected_files", [])))
        if role in NON_RUNTIME_ROLES:
            non_runtime.append(candidate)
        elif role in TOOLING_ROLES:
            tooling.append(candidate)
        else:
            gate, gate_reason = profile_gate_item(candidate, active_profile)
            candidate.setdefault("evidence", []).append(gate_reason)
            candidate["profile_gate"] = gate
            candidate["scan_profile"] = active_profile
            if gate == "novel":
                candidate["candidate_type"] = "novel_candidate"
                novel.append(candidate)
            elif gate == "review":
                candidate["confidence"] = "needs_review"
                review.append(candidate)
            elif candidate["confidence"] in {"confirmed", "likely"}:
                primary.append(candidate)
            elif candidate["confidence"] == "needs_review":
                review.append(candidate)
            else:
                discarded.append({"reason": "score baixo/suspeito", **candidate})
            continue

        if candidate.get("category") == "unknown":
            candidate["candidate_type"] = "novel_candidate"
            candidate.setdefault("evidence", []).append("categoria nao mapeada; mantida como candidata nova para revisao")
            novel.append(candidate)
        elif candidate["confidence"] in {"confirmed", "likely"}:
            primary.append(candidate)
        elif candidate["confidence"] == "needs_review":
            review.append(candidate)
        else:
            discarded.append({"reason": "score baixo/suspeito", **candidate})

    if hallucination_count:
        print(f"  [FILTRO] {hallucination_count} achados descartados (arquivos inexistentes/fora do bundle)")
    if snippet_hallucination_count:
        print(f"  [FILTRO] {snippet_hallucination_count} achados descartados (code_snippet invalido)")

    if gitleaks_findings:
        secret_files = list(set(normalize_finding_file(s.get('file', ''), known_files) for s in gitleaks_findings))
        rules = list(set(s.get('rule', '') for s in gitleaks_findings))
        key = "hardcoded secrets (gitleaks)"
        if key not in seen_tool:
            seen_tool.add(key)
            score, conf = score_tool_finding("gitleaks", "High")
            item = {
                "vulnerability": "Hardcoded Secrets/Keys",
                "severity": "High",
                "source": "gitleaks",
                "affected_files": secret_files[:10],
                "file_role": dominant_file_role(secret_files),
                "code_snippet": "",
                "description": f"Gitleaks encontrou {len(gitleaks_findings)} secrets. Rules: {', '.join(rules[:5])}",
                "attack_vector": "Acesso ao repositorio expoe credenciais, tokens e chaves de API.",
                "fix_suggestion": "Usar variaveis de ambiente ou gerenciador de segredos.",
                "cwe": "CWE-798",
                "category": "hardcoded_secret",
                "confidence_score": score,
                "confidence": conf,
                "evidence": ["achado confirmado por Gitleaks"],
            }
            item["evidence_flow"] = build_evidence_flow(item["category"], item["affected_files"], item["affected_files"], facts_by_file)
            item["source_file"] = item["evidence_flow"].get("source_file", "")
            item["sink_file"] = item["evidence_flow"].get("sink_file", "")
            item["source_to_sink"] = item["evidence_flow"].get("source_to_sink", "")
            role = item["file_role"]
            if role in NON_RUNTIME_ROLES:
                non_runtime.append(item)
            elif role in TOOLING_ROLES:
                tooling.append(item)
            else:
                primary.append(item)

    for sf in semgrep_findings:
        rule = sf.get('rule_id', '').split('.')[-1].lower()
        key = f"semgrep-{rule}-{sf.get('file','')}-{sf.get('line',0)}"
        if key in seen_tool:
            continue
        seen_tool.add(key)
        raw_sev = sf.get('severity', 'Medium')
        sev = SEVERITY_MAP.get(raw_sev.lower(), raw_sev.capitalize())
        score, conf = score_tool_finding("semgrep", raw_sev)
        normalized_file = normalize_finding_file(sf.get('file', ''), known_files)
        category = semgrep_category(sf.get('rule_id', '') + ' ' + sf.get('message', ''))
        merged = False
        for existing in primary + review + tooling + non_runtime:
            if existing.get("category") == category and normalized_file in existing.get("affected_files", []):
                existing.setdefault("tool_overlap", []).append(f"semgrep:{sf.get('rule_id', rule)}")
                existing.setdefault("evidence", []).append("Semgrep confirmou arquivo/categoria relacionados")
                existing["confidence_score"] = max(existing.get("confidence_score", 0), score)
                if existing.get("file_role") == "runtime" and existing.get("confidence") == "likely":
                    existing["confidence"] = "confirmed"
                merged = True
                break
        if merged:
            continue

        item = {
            "vulnerability": sf.get('message', rule)[:100],
            "severity": sev,
            "source": "semgrep",
            "affected_files": [normalized_file],
            "file_role": file_role(normalized_file),
            "code_snippet": sf.get('code', ''),
            "description": sf.get('message', ''),
            "attack_vector": "",
            "fix_suggestion": "",
            "cwe": ", ".join(sf.get('metadata', {}).get('cwe', [])),
            "category": category,
            "confidence_score": score,
            "confidence": conf,
            "evidence": ["achado confirmado por Semgrep"],
        }
        item["evidence_flow"] = build_evidence_flow(category, item["affected_files"], item["affected_files"], facts_by_file)
        item["source_file"] = item["evidence_flow"].get("source_file", "")
        item["sink_file"] = item["evidence_flow"].get("sink_file", "")
        item["source_to_sink"] = item["evidence_flow"].get("source_to_sink", "")
        role = item["file_role"]
        if role in NON_RUNTIME_ROLES:
            non_runtime.append(item)
        elif role in TOOLING_ROLES:
            tooling.append(item)
        elif category == "unknown":
            item["confidence"] = "needs_review"
            item.setdefault("evidence", []).append("categoria Semgrep sem mapeamento; exige triagem")
            review.append(item)
        else:
            primary.append(item)

    trivy_vulns = trivy_results.get('vulnerabilities', [])
    if trivy_vulns:
        by_sev = {}
        for tv in trivy_vulns:
            s = tv.get('severity', 'UNKNOWN').capitalize()
            by_sev.setdefault(s, []).append(tv)
        for sev, items in by_sev.items():
            pkgs = list(set(f"{v['package']}@{v['installed_version']}" for v in items))
            final_sev = sev if sev in ('Critical', 'High', 'Medium', 'Low') else 'Medium'
            score, conf = score_tool_finding("trivy", final_sev)
            item = {
                "vulnerability": f"Dependency Vulnerabilities ({sev})",
                "severity": final_sev,
                "source": "trivy",
                "affected_files": ["package.json"],
                "file_role": "runtime",
                "code_snippet": "",
                "description": f"{len(items)} CVEs: {', '.join(pkgs[:8])}{'...' if len(pkgs) > 8 else ''}",
                "attack_vector": "Exploracao de pacotes desatualizados.",
                "fix_suggestion": "Atualizar dependencias para versoes corrigidas.",
                "cwe": "CWE-1395",
                "category": "dependency",
                "confidence_score": score,
                "confidence": conf,
                "evidence": ["achado confirmado por Trivy"],
            }
            item["evidence_flow"] = build_evidence_flow(item["category"], item["affected_files"], item["affected_files"], facts_by_file)
            item["source_file"] = item["evidence_flow"].get("source_file", "")
            item["sink_file"] = item["evidence_flow"].get("sink_file", "")
            item["source_to_sink"] = item["evidence_flow"].get("source_to_sink", "")
            primary.append(item)

    trivy_secrets = trivy_results.get('secrets', [])
    if trivy_secrets:
        secret_files = list(set(normalize_finding_file(s.get('file', ''), known_files) for s in trivy_secrets if s.get('file')))
        rules = list(set(s.get('rule', '') for s in trivy_secrets if s.get('rule')))
        score, conf = score_tool_finding("trivy", "High")
        item = {
            "vulnerability": "Secrets Detected by Trivy",
            "severity": "High",
            "source": "trivy",
            "affected_files": secret_files[:10],
            "file_role": dominant_file_role(secret_files),
            "code_snippet": "",
            "description": f"Trivy encontrou {len(trivy_secrets)} secrets. Rules: {', '.join(rules[:5])}",
            "attack_vector": "Acesso ao repositorio pode expor tokens, chaves privadas ou credenciais.",
            "fix_suggestion": "Remover segredos do codigo, rotacionar credenciais e usar variaveis de ambiente/secret manager.",
            "cwe": "CWE-798",
            "category": "hardcoded_secret",
            "confidence_score": score,
            "confidence": conf,
            "evidence": ["achado confirmado por Trivy secret scanner"],
        }
        item["evidence_flow"] = build_evidence_flow(item["category"], item["affected_files"], item["affected_files"], facts_by_file)
        item["source_file"] = item["evidence_flow"].get("source_file", "")
        item["sink_file"] = item["evidence_flow"].get("sink_file", "")
        item["source_to_sink"] = item["evidence_flow"].get("source_to_sink", "")
        role = item["file_role"]
        if role in NON_RUNTIME_ROLES:
            non_runtime.append(item)
        elif role in TOOLING_ROLES:
            tooling.append(item)
        else:
            primary.append(item)

    trivy_misconfigs = trivy_results.get('misconfigurations', [])
    if trivy_misconfigs:
        by_sev = {}
        for mc in trivy_misconfigs:
            s = mc.get('severity', 'UNKNOWN').capitalize()
            by_sev.setdefault(s, []).append(mc)
        for sev, items in by_sev.items():
            final_sev = sev if sev in ('Critical', 'High', 'Medium', 'Low') else 'Medium'
            files = list(set(normalize_finding_file(m.get('file', ''), known_files) for m in items if m.get('file')))
            titles = list(dict.fromkeys(m.get('title', '') for m in items if m.get('title')))
            score, conf = score_tool_finding("trivy", final_sev)
            item = {
                "vulnerability": f"Security Misconfigurations ({final_sev})",
                "severity": final_sev,
                "source": "trivy",
                "affected_files": files[:10],
                "file_role": "tooling",
                "code_snippet": "",
                "description": f"{len(items)} misconfigs: {', '.join(titles[:6])}",
                "attack_vector": "Configuracoes inseguras podem expor servicos, containers ou imagens a risco operacional.",
                "fix_suggestion": "Revisar Dockerfiles/IaC e aplicar as recomendacoes do Trivy.",
                "cwe": "CWE-16",
                "category": "misconfiguration",
                "confidence_score": score,
                "confidence": conf,
                "evidence": ["achado confirmado por Trivy misconfig scanner"],
            }
            item["evidence_flow"] = build_evidence_flow(item["category"], item["affected_files"], item["affected_files"], facts_by_file)
            item["source_file"] = item["evidence_flow"].get("source_file", "")
            item["sink_file"] = item["evidence_flow"].get("sink_file", "")
            item["source_to_sink"] = item["evidence_flow"].get("source_to_sink", "")
            tooling.append(item)

    primary.sort(key=lambda v: (SEVERITY_ORDER.get(v['severity'].lower(), 9), -v.get('confidence_score', 0)))
    review.sort(key=lambda v: (SEVERITY_ORDER.get(v['severity'].lower(), 9), -v.get('confidence_score', 0)))
    novel.sort(key=lambda v: (SEVERITY_ORDER.get(v['severity'].lower(), 9), -v.get('confidence_score', 0)))
    tooling.sort(key=lambda v: (SEVERITY_ORDER.get(v['severity'].lower(), 9), -v.get('confidence_score', 0)))
    non_runtime.sort(key=lambda v: (SEVERITY_ORDER.get(v['severity'].lower(), 9), -v.get('confidence_score', 0)))

    for collection in (primary, review, novel, tooling, non_runtime):
        for item in collection:
            item["id"] = f"VULN-{vuln_id:03d}"
            vuln_id += 1

    counts = {"critical": 0, "high": 0, "medium": 0, "low": 0}
    conf_counts = {"confirmed": 0, "likely": 0, "needs_review": 0, "suspicious": 0}
    for item in primary:
        severity = item['severity'].lower()
        if severity in counts:
            counts[severity] += 1
    for item in primary + review + novel + tooling + non_runtime:
        confidence = item.get('confidence', 'suspicious')
        if confidence in conf_counts:
            conf_counts[confidence] += 1

    summary = {
        "total_vulnerabilities": len(primary),
        "scan_profile": active_profile,
        **counts,
        "confidence": conf_counts,
        "needs_review": len(review),
        "novel_candidates": len(novel),
        "tooling_findings": len(tooling),
        "non_runtime_findings": len(non_runtime),
        "discarded": len(discarded),
        "top_risk": primary[0]['vulnerability'] if primary else "Nenhuma vulnerabilidade encontrada"
    }

    print(f"  LLM findings: {sum(1 for v in primary if v['source'] == 'llm')}")
    print(f"  Semgrep findings: {sum(1 for v in primary if v['source'] == 'semgrep')}")
    print(f"  Trivy dep groups: {sum(1 for v in primary if v['source'] == 'trivy')}")
    print(f"  Total confirmado/provavel: {len(primary)} vulns")
    print(f"  Needs review: {len(review)} | Novel: {len(novel)} | Tooling: {len(tooling)} | Non-runtime: {len(non_runtime)} | Descartados: {len(discarded)}")
    print(f"  {counts['critical']} Critical | {counts['high']} High | {counts['medium']} Medium | {counts['low']} Low")
    print(f"  Confianca: {conf_counts['confirmed']} confirmed | {conf_counts['likely']} likely | {conf_counts['needs_review']} review | {conf_counts['suspicious']} suspicious")

    return {
        "vulnerabilities": primary,
        "needs_review": review,
        "novel_candidates": novel,
        "tooling_findings": tooling,
        "non_runtime_findings": non_runtime,
        "discarded_findings": discarded[:100],
        "summary": summary,
    }


# ==========================================
# SARIF EXPORT
# ==========================================

SARIF_LEVEL = {
    "critical": "error",
    "high": "error",
    "medium": "warning",
    "low": "note",
}


def sarif_rule_id(item):
    category = item.get("category") or "unknown"
    source = item.get("source") or "vulnix"
    return f"vulnix.{source}.{category}".replace(" ", "_")


def sarif_location(path, line=1):
    return {
        "physicalLocation": {
            "artifactLocation": {"uri": str(path or "").replace("\\", "/")},
            "region": {"startLine": max(1, int(line or 1))}
        }
    }


def first_location_for_item(item):
    evidence_flow = item.get("evidence_flow") or {}
    sinks = evidence_flow.get("sinks") or []
    sources = evidence_flow.get("sources") or []
    if sinks:
        return sarif_location(sinks[0].get("file", ""), sinks[0].get("line", 1))
    if sources:
        return sarif_location(sources[0].get("file", ""), sources[0].get("line", 1))
    files = item.get("affected_files") or [""]
    return sarif_location(files[0], item.get("line_number", 1))


def build_sarif_report(consolidated_report, target_dir):
    all_items = []
    for section, kind in (
        ("vulnerabilities", "runtime"),
        ("needs_review", "needs_review"),
        ("novel_candidates", "novel_candidate"),
        ("tooling_findings", "tooling"),
        ("non_runtime_findings", "non_runtime"),
    ):
        for item in consolidated_report.get(section, []) or []:
            copy = dict(item)
            copy["result_kind"] = kind
            all_items.append(copy)

    rules = {}
    results = []
    for item in all_items:
        rule_id = sarif_rule_id(item)
        if rule_id not in rules:
            rules[rule_id] = {
                "id": rule_id,
                "name": item.get("category") or item.get("vulnerability") or rule_id,
                "shortDescription": {"text": item.get("category") or "Vulnix finding"},
                "fullDescription": {"text": item.get("description") or item.get("vulnerability") or ""},
                "properties": {
                    "source": item.get("source", ""),
                    "category": item.get("category", ""),
                    "cwe": item.get("cwe", ""),
                }
            }

        evidence_flow = item.get("evidence_flow") or {}
        message_parts = [
            item.get("vulnerability", "Vulnix finding"),
            item.get("description", ""),
        ]
        if evidence_flow.get("source_to_sink"):
            message_parts.append(f"Flow: {evidence_flow['source_to_sink']}")
        if item.get("fix_suggestion"):
            message_parts.append(f"Fix: {item['fix_suggestion']}")

        related_locations = []
        for fact in (evidence_flow.get("sources") or []) + (evidence_flow.get("sinks") or []) + (evidence_flow.get("sanitizers") or []):
            if fact and fact.get("file"):
                related_locations.append({
                    **sarif_location(fact.get("file"), fact.get("line", 1)),
                    "message": {"text": f"{fact.get('kind')}: {fact.get('snippet', '')}"}
                })

        results.append({
            "ruleId": rule_id,
            "level": SARIF_LEVEL.get(str(item.get("severity", "")).lower(), "warning"),
            "message": {"text": normalize_text(" | ".join(p for p in message_parts if p))[:4000]},
            "locations": [first_location_for_item(item)],
            "relatedLocations": related_locations[:20],
            "properties": {
                "id": item.get("id", ""),
                "severity": item.get("severity", ""),
                "confidence": item.get("confidence", ""),
                "confidence_score": item.get("confidence_score", 0),
                "file_role": item.get("file_role", ""),
                "result_kind": item.get("result_kind", ""),
                "source": item.get("source", ""),
                "source_to_sink": evidence_flow.get("source_to_sink", ""),
            }
        })

    return {
        "$schema": "https://json.schemastore.org/sarif-2.1.0.json",
        "version": "2.1.0",
        "runs": [{
            "tool": {
                "driver": {
                    "name": "Vulnix AI Scanner",
                    "informationUri": "https://github.com/",
                    "rules": list(rules.values()),
                }
            },
            "originalUriBaseIds": {
                "SRCROOT": {
                    "uri": Path(target_dir).resolve().as_uri() + "/"
                }
            },
            "results": results,
        }]
    }


def write_sarif_report(consolidated_report, target_dir, output_path):
    sarif = build_sarif_report(consolidated_report, target_dir)
    output = Path(output_path).resolve()
    output.parent.mkdir(parents=True, exist_ok=True)
    output.write_text(json.dumps(sarif, indent=2, ensure_ascii=False), encoding="utf-8")
    return output


def should_fail_ci(summary, threshold):
    threshold = (threshold or "none").lower()
    if threshold == "none":
        return False
    order = ["critical", "high", "medium", "low"]
    if threshold not in order:
        return False
    start = order.index(threshold)
    return any(int(summary.get(level, 0) or 0) > 0 for level in order[:start + 1])

# ==========================================
# MAIN
# ==========================================

def main():
    global LLM_ENABLED, LLM_WORKERS, LLM_MAX_BUNDLES, LLM_MIN_INTERVAL_SECONDS, SCAN_PROFILE

    parser = argparse.ArgumentParser(description="Vulnix AI Scanner")
    parser.add_argument("target", nargs="?", default=".", help="Diretorio/projeto alvo")
    parser.add_argument("--output", default="vulnix_report.json", help="Arquivo JSON de saida")
    parser.add_argument("--no-llm", action="store_true", help="Roda somente ferramentas factuais/offline")
    parser.add_argument("--skip-gitleaks", action="store_true", help="Pula Gitleaks")
    parser.add_argument("--workers", type=int, default=LLM_WORKERS, help="Workers paralelos para chamadas LLM")
    parser.add_argument("--scan-profile", choices=["ci", "audit", "research"], default=SCAN_PROFILE if SCAN_PROFILE in SCAN_PROFILES else "audit", help="Perfil de precisao/cobertura do scan")
    parser.add_argument("--max-llm-bundles", type=int, default=None, help="Orcamento maximo de bundles enviados para LLM (sobrescreve o perfil)")
    parser.add_argument("--llm-min-interval", type=float, default=LLM_MIN_INTERVAL_SECONDS, help="Intervalo minimo global entre chamadas LLM")
    parser.add_argument("--sarif", help="Arquivo SARIF 2.1.0 opcional para CI/code scanning")
    parser.add_argument("--fail-on", choices=["none", "critical", "high", "medium", "low"], default="none", help="Codigo de saida 1 se houver achado runtime neste nivel ou acima")
    args = parser.parse_args()

    SCAN_PROFILE = args.scan_profile
    profile_cfg = scan_profile_config(SCAN_PROFILE)
    LLM_WORKERS = max(1, args.workers)
    LLM_MAX_BUNDLES = max(0, args.max_llm_bundles if args.max_llm_bundles is not None else profile_cfg["max_bundles"])
    LLM_MIN_INTERVAL_SECONDS = max(0.0, args.llm_min_interval)
    if args.no_llm:
        LLM_ENABLED = False
    elif not _API_KEY:
        print("[ERRO FATAL] Variavel de ambiente OPENCODE_API_KEY nao definida.")
        print("  Configure com: $env:OPENCODE_API_KEY='sk-...'")
        print("  Ou crie um arquivo .env com: OPENCODE_API_KEY=sk-...")
        print("  Ou rode em modo offline: python vulnix_ai_scanner.py ./alvo --no-llm")
        sys.exit(1)

    print("=" * 55)
    print("  VULNIX AI SCANNER v5.1 - Universal SAST")
    print("  Semgrep + Trivy + Gitleaks + LLM (Evidence Scoring)")
    print("=" * 55)
    print(f"  Perfil: {SCAN_PROFILE} | Orcamento LLM: {LLM_MAX_BUNDLES}")
    if not LLM_ENABLED:
        print("  Modo: --no-llm (somente ferramentas factuais)")

    target_dir = args.target
    target_dir = str(Path(target_dir).resolve())

    # FASE 1A: Trivy
    trivy_results = run_trivy(target_dir)

    # FASE 1B: Semgrep
    semgrep_findings = run_semgrep(target_dir)

    # FASE 1C: Gitleaks
    if args.skip_gitleaks:
        print("\n" + "=" * 50)
        print("  FASE 1C: GITLEAKS (secrets/keys)")
        print("=" * 50)
        print("  [SKIP] Desativado por --skip-gitleaks")
        gitleaks_findings = []
    else:
        gitleaks_findings = run_gitleaks(target_dir)

    # FASE 2: Mapeamento + Rotas
    files, dep_graph, project_map, route_table, router_file = run_phase_2(target_dir)
    if not files:
        print("\nNenhum arquivo encontrado.")
        return

    # FASE 3: Triagem determinística
    triage = run_phase_3(files, dep_graph, project_map, semgrep_findings)

    # FASE 4: Analise por fluxo (bundles)
    raw_results = run_phase_4(triage, dep_graph, files, route_table, router_file, semgrep_findings)

    # FASE 5: Consolidação + Score de confiança
    project_files = [f['path'] for f in files]
    file_contents = {f['path']: f['content'] for f in files if f.get('content')}
    final = run_phase_5(raw_results, trivy_results, semgrep_findings, gitleaks_findings, project_files, file_contents, SCAN_PROFILE)

    # SALVAR
    print("\n" + "=" * 50)
    print("  SALVANDO RELATORIO")
    print("=" * 50)

    report = {
        "scanner": "Vulnix AI Scanner v5.1 - Universal SAST",
        "model": MODEL_ID if LLM_ENABLED else None,
        "scan_profile": SCAN_PROFILE,
        "target": target_dir,
        "timestamp": time.strftime("%Y-%m-%dT%H:%M:%S"),
        "tools_used": {
            "trivy": bool(shutil.which("trivy")),
            "semgrep": bool(shutil.which("semgrep")),
            "gitleaks": bool(shutil.which("gitleaks")),
        },
        "phases": {
            "trivy_cves": len(trivy_results.get("vulnerabilities", [])),
            "trivy_secrets": len(trivy_results.get("secrets", [])),
            "trivy_misconfigs": len(trivy_results.get("misconfigurations", [])),
            "semgrep_findings": len(semgrep_findings),
            "gitleaks_secrets": len(gitleaks_findings),
            "files_scanned": len(files),
            "dependencies_mapped": sum(len(v) for v in dep_graph.values()),
            "bundles_analyzed": len(raw_results),
            "scan_profile": SCAN_PROFILE,
            "llm_bundle_budget": LLM_MAX_BUNDLES,
            "bundles_confirmed_mode": sum(1 for r in raw_results if r.get("analysis_mode") == "confirmed"),
            "bundles_exploration_mode": sum(1 for r in raw_results if r.get("analysis_mode") == "exploration"),
        },
        "consolidated_report": final,
        "raw_results": raw_results,
        "trivy_raw": trivy_results,
        "semgrep_raw": semgrep_findings,
        "gitleaks_raw": gitleaks_findings,
    }

    output_path = Path(args.output).resolve()
    output_path.parent.mkdir(parents=True, exist_ok=True)
    with open(output_path, 'w', encoding='utf-8') as f:
        json.dump(report, f, indent=4, ensure_ascii=False)

    print(f"  Relatorio salvo: {output_path}")
    if args.sarif:
        sarif_path = write_sarif_report(final, target_dir, args.sarif)
        print(f"  SARIF salvo: {sarif_path}")
    print("\n  Scan completo!")

    if should_fail_ci(final.get("summary", {}), args.fail_on):
        print(f"  [CI] Falhando por --fail-on {args.fail_on}")
        sys.exit(1)


if __name__ == "__main__":
    main()
