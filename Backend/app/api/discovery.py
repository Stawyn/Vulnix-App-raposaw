"""Rotas /api/v1/discovery — subdominios e inventario de portas."""

# Documentacao leiga: documentacao-leiga/backend/02_ENDPOINTS.md
import logging
import os
import subprocess
import tempfile
import uuid
import re
import sys
import shlex
import xml.etree.ElementTree as ET
from threading import Thread

from fastapi import APIRouter, HTTPException, Query

from app.core.config import get_settings
from app.scanners import _translate_nmap_exit_code, nmap_process_env, normalize_target_for_nmap
from app.extras import enrich_ip
from app.extras import capture_screenshot_async, screenshot_runtime_status_async

from app.api.schemas import (
    DiscoveryScanRequest,
    DiscoveredPort,
    HostInfo,
    SubfinderRequest,
)

logger = logging.getLogger(__name__)
router = APIRouter(prefix="/discovery", tags=["Discovery"])
settings = get_settings()

def _has_npcap() -> bool:
    """Check if Npcap (or WinPcap) is installed on Windows."""
    if sys.platform != "win32":
        return True  # Linux/Mac don't need it
    npcap_path = os.path.join(os.environ.get("SystemRoot", r"C:\Windows"), "System32", "Npcap", "wpcap.dll")
    winpcap_path = os.path.join(os.environ.get("SystemRoot", r"C:\Windows"), "System32", "wpcap.dll")
    return os.path.exists(npcap_path) or os.path.exists(winpcap_path)

HAS_NPCAP = _has_npcap()

# Compatible mode by default: TCP connect scan works on clean Windows installs.
# Raw-socket scans and OS detection can be added later behind an explicit advanced option.
DISCOVERY_NMAP_ARGS = [
    "-p", "1-65535", "-sT", "-Pn", "-sV",
    "--version-intensity", "5",
    "--host-timeout", "300s",
    "-T4", "--open", "--reason", "--stats-every", "3s", "-v"
]
logger.info("Discovery configured for TCP connect scan (portable compatible mode)")

NMAP_PROGRESS_RE = re.compile(r"About\s+([0-9]+(?:\.[0-9]+)?)%\s+done", re.IGNORECASE)
NMAP_PROGRESS_PHASES = (
    ("Connect Scan", 0.0, 75.0),
    ("Service scan", 75.0, 99.0)
)

# Max subdomains to scan at once (prevents massive scans)
MAX_SCAN_TARGETS = 50

# In-memory store for discovery jobs
_discovery_jobs: dict[str, dict] = {}
_subfinder_jobs: dict[str, dict] = {}


def _run_subfinder_job(job_id: str, domain: str):
    """Background thread that runs subfinder on a given domain."""
    job = _subfinder_jobs[job_id]
    try:
        sub_cmd = [settings.SUBFINDER_EXECUTABLE, "-d", domain, "-silent"]
        print(f"[DEBUG] Running async subfinder: {' '.join(sub_cmd)}")
        creationflags = getattr(subprocess, "CREATE_NO_WINDOW", 0)
        
        process = subprocess.Popen(
            sub_cmd,
            stdout=subprocess.PIPE,
            stderr=subprocess.PIPE,
            text=True,
            creationflags=creationflags
        )
        job["process"] = process
        
        stdout, stderr = process.communicate(timeout=180)
        
        if job["status"] == "cancelled":
            return
            
        subdomains = []
        if process.returncode == 0 and stdout:
            subdomains = sorted(set(
                line.strip() for line in stdout.splitlines() if line.strip()
            ))
        
        job["subdomains"] = subdomains
        job["status"] = "done"
        job["message"] = f"Busca concluída: {len(subdomains)} subdomínios encontrados."
    except subprocess.TimeoutExpired:
        if job["process"]:
            try:
                job["process"].kill()
            except Exception:
                pass
        job["status"] = "failed"
        job["message"] = "Busca interrompida por tempo limite (180s)"
    except Exception as e:
        job["status"] = "failed"
        job["message"] = f"Erro na busca: {str(e)}"


@router.post("/subfinder/start")
def start_subfinder_job(request: SubfinderRequest):
    """Start an async subdomain enumeration job. Returns a job_id."""
    domain = request.domain.strip()
    if not domain:
        raise HTTPException(status_code=400, detail="Domain is required")
        
    job_id = str(uuid.uuid4())[:8]
    _subfinder_jobs[job_id] = {
        "job_id": job_id,
        "domain": domain,
        "status": "running",
        "subdomains": [],
        "process": None,
        "message": "Enumerando subdomínios..."
    }
    
    thread = Thread(target=_run_subfinder_job, args=(job_id, domain), daemon=True)
    thread.start()
    
    return {"job_id": job_id, "status": "running"}


@router.get("/subfinder/{job_id}/status")
def get_subfinder_status(job_id: str):
    """Poll progress/status of a subfinder job."""
    job = _subfinder_jobs.get(job_id)
    if not job:
        raise HTTPException(status_code=404, detail="Job not found")
    
    return {
        "job_id": job["job_id"],
        "domain": job["domain"],
        "status": job["status"],
        "subdomains": job["subdomains"],
        "message": job["message"]
    }


@router.delete("/subfinder/{job_id}/cancel")
def cancel_subfinder_job(job_id: str):
    """Cancel a running subfinder job."""
    job = _subfinder_jobs.get(job_id)
    if not job:
        raise HTTPException(status_code=404, detail="Job not found")
        
    if job["status"] == "running":
        job["status"] = "cancelled"
        job["message"] = "Enumeração cancelada pelo usuário."
        process = job.get("process")
        if process:
            try:
                process.terminate()
                process.kill()
            except Exception:
                pass
    return {"status": "cancelled"}


def _map_nmap_progress(line: str, phase_percent: float) -> float:
    """Map Nmap's per-phase progress percentage to one overall scan percentage."""
    for phase_name, start, end in NMAP_PROGRESS_PHASES:
        if phase_name.lower() in line.lower():
            return start + (min(max(phase_percent, 0.0), 100.0) / 100.0) * (end - start)
    return min(max(phase_percent, 0.0), 97.0)


@router.post("/subfinder")
def enumerate_subdomains(request: SubfinderRequest):
    """Run subfinder to find subdomains of a domain. Returns a list synchronously."""
    domain = request.domain.strip()
    if not domain:
        raise HTTPException(status_code=400, detail="Domain is required")

    try:
        sub_cmd = [settings.SUBFINDER_EXECUTABLE, "-d", domain, "-silent"]
        print(f"[DEBUG] Running subfinder: {' '.join(sub_cmd)}")
        creationflags = getattr(subprocess, "CREATE_NO_WINDOW", 0)
        sub_process = subprocess.run(
            sub_cmd,
            capture_output=True,
            text=True,
            timeout=180, # Aumentado para 3 minutos para domínios grandes
            creationflags=creationflags
        )
        subdomains = []
        if sub_process.returncode == 0 and sub_process.stdout:
            subdomains = sorted(set(
                line.strip() for line in sub_process.stdout.splitlines() if line.strip()
            ))
        return {"domain": domain, "subdomains": subdomains, "count": len(subdomains)}
    except subprocess.TimeoutExpired:
        print(f"[WARN] Subfinder timed out for {domain}")
        return {"domain": domain, "subdomains": [], "count": 0, "message": "Busca interrompida por tempo limite"}
    except FileNotFoundError:
        print(f"[ERROR] Subfinder binary not found at {settings.SUBFINDER_EXECUTABLE}")
        raise HTTPException(status_code=500, detail=f"Subdomain scanner binary not found at {settings.SUBFINDER_EXECUTABLE}")
    except Exception as e:
        print(f"[ERROR] Subfinder crash: {str(e)}")
        raise HTTPException(status_code=500, detail=f"Subdomain enumeration error: {str(e)}")


@router.post("/start")
def start_discovery(request: DiscoveryScanRequest):
    """Start an async discovery scan. Returns a job_id to poll for progress."""
    domain = request.domain.strip()
    if not domain:
        raise HTTPException(status_code=400, detail="Domain is required")

    try:
        clean_target = normalize_target_for_nmap(domain)
    except ValueError as e:
        raise HTTPException(status_code=400, detail=str(e))

    # Build targets list
    if request.targets:
        # User selected specific subdomains
        scan_targets = list(set(request.targets[:MAX_SCAN_TARGETS]))
    else:
        scan_targets = [clean_target]

    job_id = str(uuid.uuid4())[:8]
    _discovery_jobs[job_id] = {
        "job_id": job_id,
        "domain": domain,
        "target": clean_target,
        "status": "scanning",
        "progress": 0,
        "message": f"Iniciando varredura em {len(scan_targets)} alvo(s)...",
        "results": [],
        "process": None,
        "logs": [],
    }

    timing = request.timing_template or "T4"
    ports = request.ports_range or "top1000"

    thread = Thread(target=_run_discovery_job, args=(job_id, scan_targets, domain, timing, ports), daemon=True)
    thread.start()

    return {"job_id": job_id, "domain": domain, "status": "scanning", "targets_count": len(scan_targets)}


# ─── Screenshot + IP Intel (must be before /{job_id}/ routes) ───────────────

@router.get("/screenshot/status")
async def screenshot_status():
    """Diagnóstico completo do motor de snapshot (lança Chromium uma vez)."""
    return await screenshot_runtime_status_async(full=True)


@router.get("/screenshot")
async def take_screenshot(url: str = Query(..., description="URL completo do site a capturar")):
    """
    Captura um screenshot real do site via Playwright headless Chromium.
    Retorna { screenshot_b64: "<base64 PNG>" } ou HTTP 503 com { error, code }.
    """
    if not url.startswith(("http://", "https://")):
        url = "https://" + url

    b64, error_code, error_message = await capture_screenshot_async(url, timeout_ms=20000)

    if b64 is None:
        raise HTTPException(
            status_code=503,
            detail={
                "error": error_message or "Não foi possível capturar screenshot do site.",
                "code": error_code or "capture_failed",
            },
        )

    return {"screenshot_b64": b64, "url": url}


@router.get("/ip-intel")
async def get_ip_intel(ip: str = Query(..., description="Endereço IP para consultar inteligência")):
    """
    Enriquece um endereço IP com geolocalização, ASN, ISP e detecção de CDN.
    Usa cache em memória e lookup WHOIS/RDAP offline local.
    """
    try:
        data = enrich_ip(ip)
        return data
    except Exception as e:
        raise HTTPException(status_code=500, detail=str(e))


@router.get("/{job_id}/status")
def get_discovery_status(job_id: str):
    """Poll for discovery scan progress and results."""
    job = _discovery_jobs.get(job_id)
    if not job:
        raise HTTPException(status_code=404, detail="Job not found")
    # Create a copy without the process object to avoid serialization errors
    job_resp = {k: v for k, v in job.items() if k != "process"}
    return job_resp


@router.delete("/{job_id}/cancel")
def cancel_discovery(job_id: str):
    """Cancel a running discovery scan."""
    job = _discovery_jobs.get(job_id)
    if not job:
        raise HTTPException(status_code=404, detail="Job not found")
    
    if job["status"] == "scanning":
        job["status"] = "cancelled"
        job["message"] = "Varredura cancelada pelo usuário."
        process = job.get("process")
        if process and process.poll() is None:
            try:
                process.terminate()
            except Exception:
                pass
    
    return {"status": "cancelled", "job_id": job_id}


def _run_discovery_job(job_id: str, scan_targets: list[str], domain: str, timing: str = "T4", ports: str = "top1000"):
    """Background thread that runs Nmap on given targets, then enriches IPs."""
    job = _discovery_jobs[job_id]
    xml_path = None
    targets_list_path = None

    try:
        job["message"] = f"Preparando {len(scan_targets)} alvo(s)..."

        with tempfile.NamedTemporaryFile(delete=False, suffix=".txt", mode="w", encoding="utf-8") as t_file:
            targets_list_path = t_file.name
            t_file.write("\n".join(scan_targets))

        job["message"] = "Inicializando scanner de portas..."

        with tempfile.NamedTemporaryFile(delete=False, suffix=".xml") as xml_file:
            xml_path = xml_file.name

        # Build custom Nmap args based on user selections
        nmap_args = ["-sT", "-Pn", "-sV", "--version-intensity", "5", "--host-timeout", "300s", "--open", "--reason", "--stats-every", "3s", "-v"]
        
        t_val = timing if timing in ("T3", "T4", "T5") else "T4"
        nmap_args.append(f"-{t_val}")
        
        if ports == "all":
            nmap_args.extend(["-p", "1-65535"])
        elif ports.startswith("p:"):
            single_port = ports[2:].strip()
            if single_port.isdigit() and 1 <= int(single_port) <= 65535:
                nmap_args.extend(["-p", single_port])
            else:
                nmap_args.extend(["-p", "80"])
        else:
            nmap_args.extend(["--top-ports", "1000"])

        command = [settings.NMAP_EXECUTABLE, *nmap_args, "-oX", xml_path, "-iL", targets_list_path]
        
        if sys.platform != "win32":
            command = ["script", "-q", "-e", "-c", shlex.join(command), "/dev/null"]
            
        creationflags = getattr(subprocess, "CREATE_NO_WINDOW", 0)

        job["message"] = f"Escaneando {len(scan_targets)} alvo(s)..."

        process = subprocess.Popen(
            command,
            stdout=subprocess.PIPE,
            stderr=subprocess.STDOUT,
            text=True,
            encoding="utf-8",
            errors="replace",
            bufsize=1,
            cwd=settings.NMAP_DIR,
            env=nmap_process_env(),
            creationflags=creationflags,
        )
            
        job["process"] = process

        scan_started = False
        for line in process.stdout:
            clean_line = line.strip()
            if clean_line:
                # Scrub Nmap mentions and version
                display_line = clean_line.replace("Nmap 7.99", "Vulnix Engine v0.1")
                display_line = display_line.replace("Nmap 7.95", "Vulnix Engine v0.1")
                display_line = display_line.replace("Nmap", "Vulnix Engine")
                display_line = display_line.replace("nmap", "vulnix")
                
                # Filter unwanted noisy logs
                unwanted_phrases = [
                    "Please report any incorrect results",
                    "OS fingerprint not ideal because",
                    "Didn't receive UDP response",
                    "Please try again with",
                    "Some closed ports may be reported as filtered",
                    "OS and Service detection performed",
                    "unrecognized despite returning data",
                    "please submit the following fingerprint",
                    "If you know the service/version, please submit",
                    "SF:",
                    "SF-Port",
                    "Stats:",
                    "Timing:",
                    "NEXT SERVICE FINGERPRINT",
                    "NSE: Loaded",
                    "Initiating",
                    "Completed"
                ]
                
                if not any(phrase.lower() in display_line.lower() for phrase in unwanted_phrases):
                    job["logs"].append(display_line)
                    if len(job["logs"]) > 100:
                        job["logs"].pop(0)

            match = NMAP_PROGRESS_RE.search(line)
            if match:
                base_prog = float(match.group(1))
                overall_prog = _map_nmap_progress(line, base_prog)
                job["progress"] = max(float(job.get("progress", 0)), overall_prog)
                
                # Dynamic message based on scan type
                scan_type = "Escaneando"
                if "Service scan" in line:
                    scan_type = "Detectando serviços"
                elif "Connect Scan" in line:
                    scan_type = "Descobrindo portas"
                elif "NSE Timing" in line:
                    scan_type = "Executando scripts"
                elif "OS scan" in line:
                    scan_type = "Detectando S.O."
                
                job["message"] = f"{scan_type}... {base_prog:.1f}%"
            elif "Nmap scan report" in line:
                if not scan_started:
                    scan_started = True
                    job["message"] = "Descobrindo portas abertas..."
            elif "Initiating" in line and "Connect" in line:
                job["message"] = "Varredura de portas em andamento..."
            elif "Initiating" in line and "Service" in line:
                job["message"] = "Detectando versões de serviços..."
            elif "Nmap done" in line:
                job["progress"] = max(float(job.get("progress", 0)), 97)
                job["message"] = "Analisando resultados..."
            
        return_code = process.wait()

        if job.get("status") == "cancelled":
            return

        job["progress"] = max(float(job.get("progress", 0)), 97)
        job["message"] = "Analisando resultados..."

        if not os.path.exists(xml_path):
            job["status"] = "failed"
            job["progress"] = 100
            job["message"] = "A varredura de portas não gerou resultados"
            return

        with open(xml_path, "r", encoding="utf-8", errors="replace") as f:
            xml_output = f.read()

        if not xml_output.strip() or return_code != 0:
            job["status"] = "failed"
            job["progress"] = 100
            
            error_hint = "Nmap falhou."
            logs_str = " ".join(job["logs"]).lower()
            if "npcap" in logs_str or "winpcap" in logs_str or "could not open" in logs_str:
                 error_hint += " O Npcap não está instalado no Windows ou falta permissão de Administrador."
            elif return_code != 0:
                 error_hint += " " + _translate_nmap_exit_code(return_code, " ".join(job["logs"]))
            
            job["message"] = error_hint
            return

        try:
            results = _parse_discovery_xml(xml_output, domain)
        except Exception as e:
            job["status"] = "failed"
            job["progress"] = 100
            job["message"] = f"Erro ao interpretar resultados: {str(e)}"
            return

        # ── Enrich IPs with intelligence ──
        job["progress"] = max(float(job.get("progress", 0)), 98)
        job["message"] = "Enriquecendo inteligência de IP..."

        unique_ips = list({r.ip for r in results if r.ip and r.ip != "unknown"})
        ip_intel_map: dict[str, dict] = {}

        for i, ip in enumerate(unique_ips):
            try:
                ip_intel_map[ip] = enrich_ip(ip)
                pct = 98 + ((i + 1) / max(len(unique_ips), 1) * 1.5)
                job["progress"] = max(float(job.get("progress", 0)), min(pct, 99.5))
                job["message"] = f"Enriquecendo {ip}... ({i+1}/{len(unique_ips)})"
            except Exception as e:
                ip_intel_map[ip] = {"ip": ip, "error": str(e)}

        # Attach host_info and os_name to each result
        # Note: os_name will be parsed per-port from _parse_discovery_xml, but we can set it in HostInfo
        for r in results:
            intel = ip_intel_map.get(r.ip, {})
            r.host_info = HostInfo(**{
                k: intel.get(k, "") for k in HostInfo.model_fields.keys() if k != "os_name"
            })
            r.host_info.os_name = r.os_name

        job["status"] = "completed"
        job["progress"] = 100
        job["message"] = f"Descobertas {len(results)} portas abertas"
        job["results"] = [r.model_dump() for r in results]

    except Exception as e:
        job["status"] = "failed"
        job["progress"] = 100
        job["message"] = f"Erro: {str(e)}"
    finally:
        if xml_path and os.path.exists(xml_path):
            os.remove(xml_path)
        if targets_list_path and os.path.exists(targets_list_path):
            os.remove(targets_list_path)


def _parse_discovery_xml(xml_output: str, original_target: str) -> list[DiscoveredPort]:
    """Parse Nmap XML and extract open ports with service info."""
    root = ET.fromstring(xml_output)
    results: list[DiscoveredPort] = []

    for host in root.findall("host"):
        addr_elem = host.find("address")
        ip = addr_elem.get("addr", "unknown") if addr_elem is not None else "unknown"

        hostname = original_target
        hostnames_elem = host.find("hostnames")
        if hostnames_elem is not None:
            name_elem = hostnames_elem.find("hostname")
            if name_elem is not None:
                hostname = name_elem.get("name", original_target)

        # Extract OS Name
        os_name = ""
        os_elem = host.find("os")
        if os_elem is not None:
            osmatch_elem = os_elem.find("osmatch")
            if osmatch_elem is not None:
                os_name = osmatch_elem.get("name", "")

        for port in host.findall("ports/port"):
            state = port.find("state")
            if state is None or state.get("state") != "open":
                continue

            protocol = port.get("protocol", "tcp")
            port_id = port.get("portid", "0")
            service = port.find("service")

            service_name = "unknown"
            service_detail = ""
            if service is not None:
                service_name = service.get("name", "unknown")
                tunnel = service.get("tunnel")
                if tunnel:
                    service_name = f"{tunnel}/{service_name}"

                parts = [
                    service.get("product", ""),
                    service.get("version", ""),
                    service.get("extrainfo", ""),
                ]
                service_detail = " ".join(p for p in parts if p)

            port_obj = DiscoveredPort(
                host=hostname,
                ip=ip,
                port=port_id,
                protocol=protocol,
                service=service_name,
                service_detail=service_detail or service_name,
                os_name=os_name,
            )
            results.append(port_obj)

    return results


# ==============================================================================
#
