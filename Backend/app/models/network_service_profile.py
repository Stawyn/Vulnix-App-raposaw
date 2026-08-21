"""Model NetworkServiceProfile (fichas de portas/servicos)."""

from sqlalchemy import Column, DateTime, Integer, String, Text, UniqueConstraint

from app.core.database import Base


class NetworkServiceProfile(Base):
    __tablename__ = "network_service_profiles"
    __table_args__ = (
        UniqueConstraint("profile_key", name="uq_network_service_profile_key"),
    )

    id = Column(Integer, primary_key=True, index=True)
    profile_key = Column(String(64), nullable=False, unique=True, index=True)
    port = Column(Integer, nullable=True, index=True)
    protocol = Column(String(8), nullable=False, default="tcp")
    service_name = Column(String(64), nullable=True, index=True)
    display_name = Column(String(120), nullable=False)
    description = Column(Text, nullable=True)
    impacto = Column(Text, nullable=True)
    remediacao = Column(Text, nullable=True)
    cwe_id = Column(String(20), nullable=True)
    cvss_score = Column(String(10), nullable=True)
    cvss_metrics = Column(String(255), nullable=True)
    severity = Column(String(20), nullable=False, default="info")
    risk_tier = Column(String(20), nullable=False, default="low")
    source = Column(String(30), nullable=False, default="curated")
    created_at = Column(DateTime)
    updated_at = Column(DateTime)


