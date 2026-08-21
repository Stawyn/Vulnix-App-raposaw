# Documentação leiga: documentacao-leiga/backend/00_VISAO_BACKEND.md
import logging
import multiprocessing
import os
import shutil
import sys
import threading
from logging.handlers import RotatingFileHandler
from pathlib import Path
from time import perf_counter
from uuid import uuid4

from fastapi import FastAPI, Request
from fastapi.middleware.cors import CORSMiddleware

# Routers modulares em app/api/
from app.api.assistant import router as assistant_router
from app.api.breach import router as breach_router
from app.api.discovery import router as discovery_router
from app.api.scans import router as scan_router
from app.api.scans import scanner_router
from app.core.config import get_settings
from app.core.schema import ensure_vulnerability_schema
from app.catalog import catalog_runtime_status, start_catalog_preparation_async
from app.scanners import burp_runtime_status, stop_managed_scanners, warm_start_burp
from app.extras import screenshot_runtime_status_async, shutdown_screenshot_pool

settings = get_settings()


def _configure_action_logger() -> logging.Logger:
    """Cria o log de acoes HTTP do backend dentro do diretorio de dados."""
    log_dir = Path(settings.DATA_DIR) / "logs"
    log_dir.mkdir(parents=True, exist_ok=True)
    log_path = log_dir / "backend-actions.log"

    logger = logging.getLogger("vulnix.actions")
    logger.setLevel(logging.INFO)
    logger.propagate = False

    if not any(getattr(handler, "baseFilename", None) == str(log_path) for handler in logger.handlers):
        handler = RotatingFileHandler(
            log_path,
            maxBytes=2_000_000,
            backupCount=5,
            encoding="utf-8",
        )
        handler.setFormatter(logging.Formatter("%(asctime)s %(levelname)s %(message)s"))
        logger.addHandler(handler)

    return logger


def _ensure_stdio_for_packaged_app():
    """PyInstaller windowed builds can start with stdout/stderr set to None.

    Uvicorn checks stderr.isatty() while configuring its log formatter. When the
    app is packaged without a console, that crashes before the API starts.
    """
    if sys.stdout is None:
        sys.stdout = open(os.devnull, "w", encoding="utf-8")
    if sys.stderr is None:
        sys.stderr = open(os.devnull, "w", encoding="utf-8")
    if sys.stdin is None:
        sys.stdin = open(os.devnull, "r", encoding="utf-8")


_ensure_stdio_for_packaged_app()
action_logger = _configure_action_logger()

app = FastAPI(title="Vulnix Scanning Engine", version="1.0.0")

app.add_middleware(
    CORSMiddleware,
    allow_origins=["*"],
    allow_credentials=False,
    allow_methods=["*"],
    allow_headers=["*"],
)


@app.middleware("http")
async def log_api_action(request: Request, call_next):
    """Registra chamadas da API para diagnostico sem salvar payload sensivel."""
    started_at = perf_counter()
    request_id = str(uuid4())

    try:
        response = await call_next(request)
    except Exception as exc:
        duration_ms = int((perf_counter() - started_at) * 1000)
        action_logger.exception(
            "api.exception request_id=%s method=%s path=%s duration_ms=%s error=%s",
            request_id,
            request.method,
            request.url.path,
            duration_ms,
            exc,
        )
        raise

    duration_ms = int((perf_counter() - started_at) * 1000)
    action_logger.info(
        "api.request request_id=%s method=%s path=%s status=%s duration_ms=%s query_keys=%s",
        request_id,
        request.method,
        request.url.path,
        response.status_code,
        duration_ms,
        ",".join(request.query_params.keys()),
    )
    return response


# API modular: um router por area
app.include_router(scan_router, prefix="/api/v1")
app.include_router(discovery_router, prefix="/api/v1")
app.include_router(scanner_router, prefix="/api/v1")
app.include_router(assistant_router, prefix="/api/v1")
app.include_router(breach_router, prefix="/api/v1")


@app.on_event("startup")
def prepare_vulnerability_catalog():
    playwright_browsers = Path(settings.BASE_DIR).parent / ".build" / "playwright-browsers"
    if not os.environ.get("PLAYWRIGHT_BROWSERS_PATH"):
        playwright_browsers.mkdir(parents=True, exist_ok=True)
        os.environ["PLAYWRIGHT_BROWSERS_PATH"] = str(playwright_browsers)

    ensure_vulnerability_schema()
    start_catalog_preparation_async()

    threading.Thread(target=warm_start_burp, name="burp-warm-start", daemon=True).start()


@app.on_event("shutdown")
def shutdown_portable_scanners():
    stop_managed_scanners()
    shutdown_screenshot_pool()


@app.get("/")
def read_root():
    return {"message": "Vulnix Scanning Engine is running"}


@app.get("/health")
async def health_check():
    from app.scanners import port_open

    nmap_path = settings.NMAP_EXECUTABLE
    database_path = settings.DATABASE_URL.replace("sqlite:///", "", 1)
    nmap_available = os.path.exists(nmap_path) or shutil.which(nmap_path) is not None
    subfinder_exe = settings.SUBFINDER_EXECUTABLE
    subfinder_available = os.path.exists(subfinder_exe) or shutil.which(subfinder_exe) is not None
    nuclei_exe = settings.NUCLEI_EXECUTABLE
    nuclei_available = os.path.exists(nuclei_exe) or shutil.which(nuclei_exe) is not None

    burp_status = burp_runtime_status()
    owaspr_online = bool(burp_status["online"])
    owaspr_launchable = bool(burp_status["launchable"])
    web_audit_available = owaspr_launchable or owaspr_online
    full_profile_available = nmap_available and subfinder_available and nuclei_available and web_audit_available

    scanner_profiles = {
        "nmap": {
            "available": nmap_available,
            "online": nmap_available,
            "launchable": False,
            "message": None if nmap_available else "Motor de rede indisponível no pacote.",
        },
        "subdomain": {
            "available": subfinder_available,
            "online": subfinder_available,
            "launchable": False,
            "message": None if subfinder_available else "Módulo de discovery indisponível no pacote.",
        },
        "nuclei": {
            "available": nuclei_available,
            "online": nuclei_available,
            "launchable": False,
            "message": None if nuclei_available else "Verificador de CVEs indisponível no pacote.",
        },
        "owaspr": {
            "available": owaspr_launchable or owaspr_online,
            "online": owaspr_online,
            "launchable": owaspr_launchable,
            "message": None if (owaspr_launchable or owaspr_online) else "Módulo de auditoria web não configurado.",
        },
        "owasp_owaspr": {
            "available": full_profile_available,
            "online": nmap_available and subfinder_available and nuclei_available and owaspr_online,
            "launchable": full_profile_available,
            "message": None if full_profile_available else "Um ou mais módulos do perfil Full estão indisponíveis.",
        },
    }

    screenshot_status = await screenshot_runtime_status_async(full=False)
    from app.extras import ip_intel_health_status

    return {
        "status": "ok",
        "service": "vulnix-scanning-engine",
        "api_port": settings.API_PORT,
        "database": settings.DB_NAME,
        "database_path": database_path,
        "catalog": catalog_runtime_status(),
        "nmap_executable": nmap_path,
        "nmap_available": nmap_available,
        "npcap_available": settings.NPCAP_AVAILABLE if sys.platform == "win32" else True,
        "npcap_required": "Instale o Npcap em https://npcap.com/#download" if (sys.platform == "win32" and not settings.NPCAP_AVAILABLE) else None,
        "scanner_profiles": scanner_profiles,
        "screenshot": {
            "available": screenshot_status.get("available", False),
            "message": screenshot_status.get("message"),
        },
        "ip_intel": ip_intel_health_status(),
    }


if __name__ == "__main__":
    import uvicorn

    # Required for PyInstaller Windows executables that use multiprocessing
    multiprocessing.freeze_support()

    # Bind only to localhost: the backend is a private sidecar for the desktop
    # app and must not be reachable from the network.
    host = "127.0.0.1"
    uvicorn.run(app, host=host, port=settings.API_PORT)
