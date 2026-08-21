"""Model Target (alvos)."""

from sqlalchemy import BigInteger, Boolean, Column, DateTime, Enum, String, Text

from app.core.database import Base


# Documentação leiga: documentacao-leiga/backend/04_MODELOS_DADOS.md

class Target(Base):
    __tablename__ = "targets"
    id = Column(BigInteger, primary_key=True, index=True)
    url = Column(String(2048), nullable=False)
    descricao = Column(Text)
    tipo = Column(Enum("web", "api", "network"), default="web")
    ativo = Column(Boolean, default=True)
    created_at = Column(DateTime)
    updated_at = Column(DateTime)
    deleted_at = Column(DateTime)


