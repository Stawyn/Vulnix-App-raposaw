"""Rotas de varredura e motores locais.

  /api/v1/scans/...      — rodar, cancelar, progresso, vulnerabilidades
  /api/v1/scanners/...   — liga/desliga crawler local (uso interno)
"""

# Documentacao leiga: documentacao-leiga/backend/02_ENDPOINTS.md
import asyncio
import json
from datetime import datetime

from fastapi import APIRouter, BackgroundTasks, Depends, HTTPException, status
from fastapi.responses import StreamingResponse
from sqlalchemy.orm import Session

from app.core.database import get_db
from app.core.config import get_settings
from app.models.scan import Scan
from app.models.vulnerability import Vulnerabilidade
from app.models.vulnerability_catalog import VulnerabilityEvidence
from app.scanners import (
    clear_cancel_event,
    get_active_process,
    get_cancel_event,
)
from app.scanners import (
    cancel_scan_progress,
    get_scan_progress,
    reset_scan_progress,
    set_scan_progress,
)
from app.scanners import scan_config
from app.scanners import run_nmap_scan_job
from app.scanners import run_burp_scan_job
from app.scanners import run_nuclei_scan_job
from app.scanners import run_combined_scan_async
from app.scanners import run_subfinder_scan_job
from app.scanners import (
    ensure_burp_running,
    burp_runtime_status,
    stop_burp,
)

router = APIRouter(prefix="/scans", tags=["Scans"])
scanner_router = APIRouter(prefix="/scanners", tags=["Scanners"])
FINAL_STATUSES = {"concluido", "falhou", "cancelado"}


@router.post("/{scan_id}/run", status_code=status.HTTP_202_ACCEPTED)
def run_scan(scan_id: int, background_tasks: BackgroundTasks, db: Session = Depends(get_db)):
    scan = db.query(Scan).filter(Scan.id == scan_id).first()
    if not scan:
        raise HTTPException(status_code=404, detail="Scan nÃ£o encontrado")

    if scan.status == "em_progresso":
        raise HTTPException(status_code=409, detail="Scan jÃ¡ estÃ¡ em progresso")

    clear_cancel_event(scan_id)
    reset_scan_progress(scan_id)
    scan.status = "em_progresso"
    scan.iniciado_em = datetime.utcnow()
    scan.finalizado_em = None
    if isinstance(scan.configuracoes, dict):
        config = dict(scan.configuracoes)
        config.pop("progress_metrics", None)
        config.pop("last_error", None)
        config.pop("last_message", None)
        scan.configuracoes = config
    db.commit()

    set_scan_progress(
        scan_id,
        1,
        "Scan iniciado e enfileirado no motor",
        "running",
        req_count=0,
        req_rate=0.0,
        resp_time=0,
    )
    
    if scan.tipo_scan == "owasp_owaspr":
        # Passa apenas scan_id, pois o db_session Ã© recriado internamente na run_combined_scan_async
        # se usarmos o session global, ele nÃ£o pode ser passado pra background task
        background_tasks.add_task(run_combined_scan_async, scan_id)
    elif scan.tipo_scan == "nuclei":
        background_tasks.add_task(run_nuclei_scan_job, scan_id)
    elif scan.tipo_scan in {"owasp", "owaspr"}:
        # O perfil web antigo apontava para o módulo removido. Ambos os nomes
        # históricos agora usam o serviço web portátil integrado.
        background_tasks.add_task(run_burp_scan_job, scan_id)
    elif scan.tipo_scan == "subdomain":
        background_tasks.add_task(run_subfinder_scan_job, scan_id)
    else:
        background_tasks.add_task(run_nmap_scan_job, scan_id)

    return {"message": "Scan enfileirado com sucesso", "scan_id": scan_id}


@router.delete("/{scan_id}/cancel", status_code=status.HTTP_200_OK)
def cancel_scan(scan_id: int, db: Session = Depends(get_db)):
    scan = db.query(Scan).filter(Scan.id == scan_id).first()
    if not scan:
        raise HTTPException(status_code=404, detail="Scan nÃ£o encontrado")

    if scan.status in FINAL_STATUSES:
        return {"message": "Scan jÃ¡ foi finalizado", "status": scan.status}

    # Signal the cancel event for threads
    get_cancel_event(scan_id).set()

    # 1. Terminate local subprocess if registered
    proc = get_active_process(scan_id)
    if proc:
        try:
            if hasattr(proc, "terminate"):
                proc.terminate()
            elif isinstance(proc, dict) and "cancel_func" in proc:
                proc["cancel_func"]()
        except Exception:
            pass

    # 2. Update status in Database
    scan.status = "cancelado"
    scan.finalizado_em = datetime.utcnow()
    scan.total_vulnerabilidades = db.query(Vulnerabilidade).filter(Vulnerabilidade.scan_id == scan.id).count()
    db.commit()

    # 3. Update status in Progress Store
    cancel_scan_progress(scan_id, "Scan cancelado pelo usuÃ¡rio.")

    return {"message": "Scan cancelado com sucesso", "scan_id": scan_id}



@router.get("/{scan_id}/status")
def get_scan_status(scan_id: int, db: Session = Depends(get_db)):
    scan = db.query(Scan).filter(Scan.id == scan_id).first()
    if not scan:
        raise HTTPException(status_code=404, detail="Scan nÃ£o encontrado")

    return {
        "id": scan.id,
        "target_id": scan.target_id,
        "tipo_scan": scan.tipo_scan,
        "status": scan.status,
        "vulns": scan.total_vulnerabilidades,
        "progress": _scan_progress_payload(scan, db),
        "iniciado_em": scan.iniciado_em,
        "finalizado_em": scan.finalizado_em,
    }

@router.get("/{scan_id}/progress")
def get_progress(scan_id: int, db: Session = Depends(get_db)):
    scan = db.query(Scan).filter(Scan.id == scan_id).first()
    if not scan:
        raise HTTPException(status_code=404, detail="Scan nÃ£o encontrado")

    return _scan_progress_payload(scan, db)


@router.get("/{scan_id}/events")
async def scan_events(scan_id: int, db: Session = Depends(get_db)):
    scan = db.query(Scan).filter(Scan.id == scan_id).first()
    if not scan:
        raise HTTPException(status_code=404, detail="Scan nÃ£o encontrado")

    async def event_stream():
        while True:
            current_scan = db.query(Scan).filter(Scan.id == scan_id).first()
            payload = _scan_progress_payload(current_scan, db)
            yield f"data: {json.dumps(payload, default=str)}\n\n"

            if current_scan.status in FINAL_STATUSES:
                break

            await asyncio.sleep(2)

    return StreamingResponse(event_stream(), media_type="text/event-stream")


@router.get("/{scan_id}/vulnerabilities")
def list_scan_vulnerabilities(scan_id: int, db: Session = Depends(get_db)):
    scan = db.query(Scan).filter(Scan.id == scan_id).first()
    if not scan:
        raise HTTPException(status_code=404, detail="Scan nÃ£o encontrado")

    vulnerabilities = (
        db.query(Vulnerabilidade)
        .filter(Vulnerabilidade.scan_id == scan_id)
        .order_by(Vulnerabilidade.id.asc())
        .all()
    )

    payload = []
    for item in vulnerabilities:
        evidences = (
            db.query(VulnerabilityEvidence)
            .filter(VulnerabilityEvidence.vulnerability_id == item.id)
            .order_by(VulnerabilityEvidence.id.asc())
            .all()
        )
        payload.append({
            "id": item.id,
            "vulnerability_type_id": item.vulnerability_type_id,
            "nome": item.nome,
            "severidade": item.severidade,
            "descricao": item.descricao,
            "evidencia": item.evidencia,
            "url_afetada": item.url_afetada,
            "cve_id": item.cve_id,
            "cwe_id": item.cwe_id,
            "canonical_key": item.canonical_key,
            "dedupe_key": item.dedupe_key,
            "location_key": item.location_key,
            "parameter_key": item.parameter_key,
            "fontes": item.fontes or [],
            "ocorrencias": item.ocorrencias or 1,
            "evidencias_fontes": item.evidencias_fontes or [],
            "evidences": [
                {
                    "id": evidence.id,
                    "source_key": evidence.source_key,
                    "external_id": evidence.external_id,
                    "external_name": evidence.external_name,
                    "severity": evidence.severity,
                    "confidence": evidence.confidence,
                    "affected_url": evidence.affected_url,
                    "location_key": evidence.location_key,
                    "parameter_key": evidence.parameter_key,
                    "evidence": evidence.evidence,
                    "remediation": evidence.remediation,
                    "raw_metadata": evidence.raw_metadata,
                    "first_seen": evidence.first_seen,
                    "last_seen": evidence.last_seen,
                }
                for evidence in evidences
            ],
            "created_at": item.created_at,
            "updated_at": item.updated_at,
        })
    return payload


def _live_vulnerability_snapshot(db: Session | None, scan_id: int) -> tuple[int | None, list[dict]]:
    if db is None:
        return None, []

    count = db.query(Vulnerabilidade).filter(Vulnerabilidade.scan_id == scan_id).count()
    latest = (
        db.query(Vulnerabilidade)
        .filter(Vulnerabilidade.scan_id == scan_id)
        .order_by(Vulnerabilidade.id.desc())
        .limit(10)
        .all()
    )
    return count, [
        {
            "id": item.id,
            "nome": item.nome,
            "severidade": item.severidade,
            "url_afetada": item.url_afetada,
            "fontes": item.fontes or [],
            "ocorrencias": item.ocorrencias or 1,
            "created_at": item.created_at,
        }
        for item in latest
    ]


def _safe_int(value, default: int = 0) -> int:
    try:
        return int(value)
    except (TypeError, ValueError):
        return default


def _safe_float(value, default: float = 0.0) -> float:
    try:
        return float(value)
    except (TypeError, ValueError):
        return default


def _persisted_progress_metrics(scan: Scan) -> dict:
    config = scan_config(scan)
    metrics = config.get("progress_metrics")
    return metrics if isinstance(metrics, dict) else {}


def _scan_progress_payload(scan: Scan, db: Session | None = None) -> dict:
    live_count, latest_vulnerabilities = _live_vulnerability_snapshot(db, scan.id)
    vulns = live_count if live_count is not None else scan.total_vulnerabilidades
    config = scan_config(scan)
    metrics = _persisted_progress_metrics(scan)
    last_error = config.get("last_error")
    last_message = config.get("last_message")
    progress = get_scan_progress(scan.id)
    if progress:
        mapped_urls = progress.get("mapped_urls") or metrics.get("mapped_urls") or []
        return {
            **progress,
            "status": scan.status,
            "vulns": vulns,
            "message": progress.get("message") or last_error or last_message or "Scan em progresso",
            "last_error": last_error,
            "req_count": _safe_int(progress.get("req_count") or metrics.get("req_count")),
            "req_rate": _safe_float(progress.get("req_rate") or metrics.get("req_rate")),
            "resp_time": _safe_int(progress.get("resp_time") or metrics.get("resp_time")),
            "mapped_urls": mapped_urls if isinstance(mapped_urls, list) else [],
            "latest_vulnerabilities": latest_vulnerabilities,
        }

    if scan.status == "concluido":
        percent = 100
        phase = "finished"
        message = last_message or "Scan concluido"
    elif scan.status == "falhou":
        percent = 100
        phase = "failed"
        message = last_error or last_message or "Scan falhou"
    elif scan.status == "cancelado":
        percent = 100
        phase = "cancelled"
        message = last_message or "Scan cancelado"
    elif scan.status == "em_progresso":
        percent = 50
        phase = "running"
        message = "Scan em progresso sem progresso em memoria"
    else:
        percent = 0
        phase = scan.status
        message = f"Scan {scan.status}"

    return {
        "scan_id": scan.id,
        "status": scan.status,
        "vulns": vulns,
        "percent": percent,
        "phase": phase,
        "message": message,
        "last_error": last_error,
        "req_count": _safe_int(metrics.get("req_count")),
        "req_rate": _safe_float(metrics.get("req_rate")),
        "resp_time": _safe_int(metrics.get("resp_time")),
        "mapped_urls": metrics.get("mapped_urls") if isinstance(metrics.get("mapped_urls"), list) else [],
        "latest_vulnerabilities": latest_vulnerabilities,
        "updated_at": None,
    }


@scanner_router.get("/owaspr/status")
def owaspr_status():
    return burp_runtime_status()


@scanner_router.post("/owaspr/start")
def owaspr_start():
    settings = get_settings()
    if not settings.BURP_LAUNCHER and not settings.BURP_CLI:
        return {"ok": False, "online": False, "message": "Launcher do Crawler não configurado."}

    ok = ensure_burp_running(timeout=settings.BURP_START_TIMEOUT_SECONDS)
    status = burp_runtime_status()
    return {
        "ok": ok,
        "online": status["online"],
        "message": None if ok else "Crawler não respondeu na porta configurada a tempo.",
    }


@scanner_router.post("/owaspr/stop")
def owaspr_stop():
    ok = stop_burp()
    status = burp_runtime_status()
    return {
        "ok": ok,
        "online": status["online"],
        "message": None if ok else "Crawler ainda responde na porta local.",
    }
