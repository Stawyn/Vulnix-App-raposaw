"""Model Scan (varreduras)."""

from sqlalchemy import BigInteger, Column, DateTime, Enum, ForeignKey, Integer, JSON, String, Text

from app.core.database import Base


# DocumentaÃ§Ã£o leiga: documentacao-leiga/backend/04_MODELOS_DADOS.md



class Scan(Base):
    __tablename__ = "scans"

    id = Column(BigInteger, primary_key=True, index=True)
    target_id = Column(BigInteger, ForeignKey("targets.id"))
    tipo_scan = Column(Enum("full", "rapido", "nuclei", "nmap", "subdomain", "owaspr", "owasp", "owasp_owaspr"))
    status = Column(Enum("aguardando", "em_progresso", "concluido", "falhou", "cancelado"), default="aguardando")
    configuracoes = Column(JSON)
    agendamento = Column(DateTime)
    recorrencia = Column(String(20), nullable=True)
    proxima_execucao = Column(DateTime, nullable=True)
    iniciado_em = Column(DateTime)
    finalizado_em = Column(DateTime)
    total_vulnerabilidades = Column(Integer, default=0)
    resultado_bruto = Column(Text)
    created_at = Column(DateTime)
    updated_at = Column(DateTime)
    deleted_at = Column(DateTime)


