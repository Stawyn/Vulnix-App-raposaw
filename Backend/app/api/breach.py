"""Rotas /api/v1/breach — consulta de e-mail vazado."""

from fastapi import APIRouter, HTTPException, Query

from app.extras import check_email_breaches

router = APIRouter(prefix="/breach", tags=["Email Breach"])


@router.get("/check")
def check_breach(email: str = Query(..., min_length=3, max_length=320)):
    try:
        return check_email_breaches(email)
    except ValueError as exc:
        raise HTTPException(status_code=422, detail=str(exc)) from exc
    except RuntimeError as exc:
        raise HTTPException(status_code=503, detail=str(exc)) from exc
