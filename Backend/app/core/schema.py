"""Small runtime schema upgrades for the portable backend."""

from threading import Lock

from sqlalchemy import inspect, text

from app.core.database import Base, engine
from app.models.network_service_profile import NetworkServiceProfile
from app.models.scan import Scan
from app.models.target import Target
from app.models.vulnerability import Vulnerabilidade
from app.models.vulnerability_catalog import (
    VulnerabilityAlias,
    VulnerabilityCatalog,
    VulnerabilityEvidence,
    VulnerabilityImportBatch,
    VulnerabilitySourceItem,
    VulnerabilityType,
)

_schema_lock = Lock()
_schema_ready = False


def ensure_vulnerability_schema() -> None:
    global _schema_ready
    if _schema_ready:
        return

    with _schema_lock:
        if _schema_ready:
            return

        VulnerabilityCatalog.__table__.create(bind=engine, checkfirst=True)
        NetworkServiceProfile.__table__.create(bind=engine, checkfirst=True)
        VulnerabilityType.__table__.create(bind=engine, checkfirst=True)
        VulnerabilityAlias.__table__.create(bind=engine, checkfirst=True)
        VulnerabilityImportBatch.__table__.create(bind=engine, checkfirst=True)
        VulnerabilitySourceItem.__table__.create(bind=engine, checkfirst=True)
        inspector = inspect(engine)

        if engine.dialect.name == "sqlite":
            with engine.connect() as connection:
                type_columns = {
                    row[1]
                    for row in connection.execute(text("PRAGMA table_info(vulnerability_types)")).fetchall()
                }
        else:
            type_columns = {column["name"] for column in inspector.get_columns("vulnerability_types")}

        type_additions = {
            "impacto": "TEXT",
            "cvss_score": "VARCHAR(10)",
            "cvss_metrics": "VARCHAR(255)",
        }

        with engine.begin() as connection:
            for column, definition in type_additions.items():
                if column not in type_columns:
                    connection.execute(text(
                        f"ALTER TABLE vulnerability_types ADD COLUMN {column} {definition}"
                    ))

        if "vulnerabilidades" not in inspector.get_table_names():
            Base.metadata.create_all(bind=engine)
            _schema_ready = True
            return

        VulnerabilityEvidence.__table__.create(bind=engine, checkfirst=True)

        if engine.dialect.name == "sqlite":
            with engine.connect() as connection:
                existing = {
                    row[1]
                    for row in connection.execute(text("PRAGMA table_info(vulnerabilidades)")).fetchall()
                }
        else:
            existing = {column["name"] for column in inspector.get_columns("vulnerabilidades")}
        additions = {
            "vulnerability_type_id": "INTEGER",
            "canonical_key": "VARCHAR(191)",
            "dedupe_key": "VARCHAR(64)",
            "location_key": "VARCHAR(512)",
            "parameter_key": "VARCHAR(191)",
            "cwe_id": "VARCHAR(20)",
            "fontes": "JSON",
            "evidencias_fontes": "JSON",
            "ocorrencias": "INTEGER NOT NULL DEFAULT 1",
        }

        with engine.begin() as connection:
            for column, definition in additions.items():
                if column not in existing:
                    connection.execute(text(f"ALTER TABLE vulnerabilidades ADD COLUMN {column} {definition}"))

            indexes = {index["name"] for index in inspect(connection).get_indexes("vulnerabilidades")}
            if "idx_vulns_type_id" not in indexes:
                connection.execute(text(
                    "CREATE INDEX idx_vulns_type_id ON vulnerabilidades (vulnerability_type_id)"
                ))
            if "idx_vulns_canonical_key" not in indexes:
                connection.execute(text(
                    "CREATE INDEX idx_vulns_canonical_key ON vulnerabilidades (canonical_key)"
                ))
            if "idx_vulns_location_key" not in indexes:
                connection.execute(text(
                    "CREATE INDEX idx_vulns_location_key ON vulnerabilidades (location_key)"
                ))
            if "uq_vulnerabilidades_scan_dedupe" not in indexes:
                connection.execute(text(
                    "CREATE UNIQUE INDEX uq_vulnerabilidades_scan_dedupe "
                    "ON vulnerabilidades (scan_id, dedupe_key)"
                ))

        _schema_ready = True
