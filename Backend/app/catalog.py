"""Offline vulnerability and network service catalogs."""
from __future__ import annotations



# === merged from services/nuclei/catalog_pt.py ===
"""Narrativas PT offline para o catálogo Nuclei (sem MT/rede).

O YAML original do template permanece em vulnerability_source_items (para o binário).
As fichas em português vão para vulnerability_types no import.
"""


from typing import Any


def build_nuclei_pt_narrative(
    *,
    template_id: str,
    name: str | None = None,
    description: str | None = None,
    impact: str | None = None,
    remediation: str | None = None,
    severity: str | None = None,
    cve_id: str | None = None,
    cwe_id: str | None = None,
) -> dict[str, str]:
    """Monta nome/descrição/impacto/remediação em PT a partir do metadata do template."""
    display = (name or template_id or "Exposição").strip()
    detail = (description or "").strip()
    impact_raw = (impact or "").strip()
    fix_raw = (remediation or "").strip()
    sev = (severity or "info").strip().lower() or "info"

    refs: list[str] = []
    if cve_id:
        refs.append(str(cve_id))
    if cwe_id:
        refs.append(str(cwe_id))
    ref_suffix = f" Referências: {', '.join(refs)}." if refs else ""

    if detail:
        descricao = (
            f"Achado do catálogo de exposições web: {display}. "
            f"Detalhe técnico do perfil: {detail}.{ref_suffix}"
        )
    else:
        descricao = (
            f"Achado do catálogo de exposições web: {display}. "
            f"O perfil offline identificou uma condição relevante no alvo "
            f"(severidade {sev}).{ref_suffix}"
        )

    if impact_raw:
        impacto = (
            f"Impacto potencial conforme o perfil do catálogo: {impact_raw}"
        )
    else:
        impacto = (
            "Pode ampliar a superfície de ataque, expor dados ou serviços, "
            "ou facilitar etapas seguintes de exploração, conforme o contexto do alvo."
        )

    if fix_raw:
        remediacao = f"Remediação sugerida pelo perfil: {fix_raw}"
    else:
        remediacao = (
            "Valide o achado no alvo, aplique correção ou mitigação do fabricante "
            "e restrinja exposição desnecessária na rede."
        )

    return {
        "nome": display[:500],
        "descricao": descricao.strip(),
        "impacto": impacto.strip(),
        "remediacao": remediacao.strip(),
    }


def narrative_from_template_payload(payload: dict[str, Any]) -> dict[str, str]:
    info = payload.get("info") if isinstance(payload.get("info"), dict) else {}
    classification = info.get("classification") if isinstance(info.get("classification"), dict) else {}

    def first(value) -> str | None:
        if isinstance(value, list):
            value = next((item for item in value if item), None)
        if value in (None, ""):
            return None
        return str(value)

    template_id = str(payload.get("id") or "unknown")
    return build_nuclei_pt_narrative(
        template_id=template_id,
        name=info.get("name") or template_id,
        description=info.get("description") or "",
        impact=info.get("impact") or "",
        remediation=info.get("remediation") or "",
        severity=info.get("severity") or "info",
        cve_id=first(classification.get("cve-id")),
        cwe_id=first(classification.get("cwe-id")),
    )


# === merged from services/network_service_catalog.py ===
"""Catálogo offline de serviços de rede para o motor Nmap.

Camadas (100% offline — sem rede na geração do resultado):
1. ``nmap-services`` — mapa oficial porta/protocolo → nome do serviço
2. ``curated_profiles.json`` — narrativas PT + severidade (sobrescreve a camada 1)
3. ``generic_fallback`` — porta desconhecida

Armazenamento:
- Fonte empacotada: ``app/resources/catalog/nmap/``
- Runtime: tabela SQLite ``network_service_profiles``
"""


import json
import re
from dataclasses import dataclass
from datetime import datetime
from pathlib import Path
from typing import Any

from sqlalchemy.orm import Session

from app.models.network_service_profile import NetworkServiceProfile

_CATALOG_DIR = Path(__file__).resolve().parent / "resources" / "catalog" / "nmap"
_CURATED_PATH = _CATALOG_DIR / "curated_profiles.json"
_NMAP_SERVICES_PATH = _CATALOG_DIR / "nmap-services"

# Quantidade mínima de linhas nmap-services no DB para considerar catálogo completo.
_MIN_NMAP_SERVICES_ROWS = 5_000

_UNKNOWN_SERVICES = {"", "desconhecido", "unknown", "tcpwrapped"}


def _repair_catalog_text(value: Any) -> str:
    """Repair legacy UTF-8 text that was stored after a wrong decode.

    Older catalog snapshots contained strings such as ``ServiÃ§o``.  Repair
    them at the catalog boundary so both file imports and already-populated
    SQLite rows produce the same user-facing Portuguese text.
    """
    text = str(value or "")
    if not any(marker in text for marker in ("Ã", "Â", "â", "ð")):
        return text

    candidate = text
    for _ in range(2):
        try:
            repaired = candidate.encode("latin1").decode("utf-8")
        except (UnicodeEncodeError, UnicodeDecodeError):
            break
        if repaired == candidate:
            break
        candidate = repaired
    return candidate

# Preferência ao indexar: curated > nmap-services > generic (maior vence).
_SOURCE_PRIORITY = {
    "curated": 30,
    "nmap-services": 20,
    "fallback": 10,
    "meta": 0,
}


@dataclass(frozen=True)
class ServiceProfileView:
    profile_key: str
    port: int | None
    protocol: str
    service_name: str | None
    display_name: str
    description: str
    impacto: str
    remediacao: str
    cwe_id: str | None
    cvss_score: str | None
    cvss_metrics: str | None
    severity: str
    risk_tier: str
    source: str

    @classmethod
    def from_row(cls, row: NetworkServiceProfile) -> ServiceProfileView:
        return cls(
            profile_key=_repair_catalog_text(row.profile_key),
            port=row.port,
            protocol=_repair_catalog_text(row.protocol),
            service_name=_repair_catalog_text(row.service_name) if row.service_name else None,
            display_name=_repair_catalog_text(row.display_name),
            description=_repair_catalog_text(row.description),
            impacto=_repair_catalog_text(row.impacto),
            remediacao=_repair_catalog_text(row.remediacao),
            cwe_id=row.cwe_id,
            cvss_score=row.cvss_score,
            cvss_metrics=row.cvss_metrics,
            severity=row.severity or "info",
            risk_tier=row.risk_tier or "low",
            source=row.source or "curated",
        )

    @classmethod
    def from_dict(cls, payload: dict[str, Any]) -> ServiceProfileView:
        return cls(
            profile_key=_repair_catalog_text(payload.get("profile_key") or "unknown"),
            port=payload.get("port"),
            protocol=_repair_catalog_text(payload.get("protocol") or "tcp").lower(),
            service_name=(
                _repair_catalog_text(payload["service_name"]).lower()
                if payload.get("service_name") not in (None, "*")
                else None
            ),
            display_name=_repair_catalog_text(payload.get("display_name") or "Porta aberta"),
            description=_repair_catalog_text(payload.get("description") or ""),
            impacto=_repair_catalog_text(payload.get("impacto") or ""),
            remediacao=_repair_catalog_text(payload.get("remediacao") or ""),
            cwe_id=payload.get("cwe_id"),
            cvss_score=str(payload["cvss_score"])[:10] if payload.get("cvss_score") not in (None, "") else None,
            cvss_metrics=(
                str(payload["cvss_metrics"])[:255]
                if payload.get("cvss_metrics") not in (None, "")
                else None
            ),
            severity=str(payload.get("severity") or "info").lower(),
            risk_tier=str(payload.get("risk_tier") or "low"),
            source=str(payload.get("source") or "curated"),
        )


def catalog_dir() -> Path:
    return _CATALOG_DIR


def curated_catalog_path() -> Path:
    return _CURATED_PATH


def nmap_services_path() -> Path:
    return _NMAP_SERVICES_PATH


def catalog_json_path() -> Path:
    """Compat: caminho do JSON curado (antes network_service_profiles.json)."""
    return _CURATED_PATH


def load_catalog_json() -> dict[str, Any]:
    with _CURATED_PATH.open(encoding="utf-8") as handle:
        return json.load(handle)


def curated_catalog_version() -> str:
    try:
        return str(load_catalog_json().get("version") or "0")
    except OSError:
        return "0"


def _normalize_service_name(value: str | None) -> str | None:
    if value is None:
        return None
    name = str(value).strip().lower()
    if name in _UNKNOWN_SERVICES:
        return None
    if "/" in name:
        _, name = name.split("/", 1)
    return name or None


# Families that share narrative / identity for mismatch checks.
_SERVICE_ALIASES: dict[str, frozenset[str]] = {
    "http": frozenset({
        "http", "https", "http-proxy", "http-alt", "https-alt",
        "ssl", "http-proxy-ssl", "http-openproxy", "www", "http2",
    }),
    "mysql": frozenset({"mysql", "mysql-proxy", "mariadb"}),
    "postgresql": frozenset({"postgresql", "postgres", "pgsql"}),
    "ssh": frozenset({"ssh", "openssh"}),
    "smb": frozenset({"smb", "microsoft-ds", "netbios-ssn"}),
    "rdp": frozenset({"rdp", "ms-wbt-server"}),
    "dns": frozenset({"dns", "domain"}),
}


def _service_family(name: str | None) -> str | None:
    normalized = _normalize_service_name(name)
    if not normalized:
        return None
    for family, members in _SERVICE_ALIASES.items():
        if normalized == family or normalized in members:
            return family
    return normalized


def _services_compatible(expected: str | None, detected: str | None) -> bool:
    left = _service_family(expected)
    right = _service_family(detected)
    if not left or not right:
        return False
    return left == right


def _service_lookup_candidates(service_name: str) -> list[str]:
    """Ordered names to try against curated service_fallbacks."""
    normalized = _normalize_service_name(service_name)
    if not normalized:
        return []
    family = _service_family(normalized) or normalized
    candidates = [normalized]
    if family not in candidates:
        candidates.append(family)
    # Prefer https narrative when tunnel-style https is detected.
    if normalized == "https" and "http" not in candidates:
        candidates.append("http")
    return candidates


def _display_service(service_name: str | None) -> str:
    normalized = _normalize_service_name(service_name) or "desconhecido"
    labels = {
        "http": "HTTP",
        "https": "HTTPS",
        "mysql": "MySQL",
        "postgresql": "PostgreSQL",
        "ssh": "SSH",
        "smb": "SMB",
        "rdp": "RDP",
        "dns": "DNS",
        "ftp": "FTP",
        "smtp": "SMTP",
        "redis": "Redis",
        "mongodb": "MongoDB",
        "ms-sql-s": "MS SQL",
        "vnc": "VNC",
        "telnet": "Telnet",
    }
    family = _service_family(normalized) or normalized
    return labels.get(normalized) or labels.get(family) or normalized.upper()


def _parse_port(value: str | int | None) -> int | None:
    if value is None:
        return None
    try:
        port = int(value)
    except (TypeError, ValueError):
        return None
    return port if 0 < port <= 65535 else None


def _source_rank(source: str | None) -> int:
    return _SOURCE_PRIORITY.get(str(source or "").lower(), 5)


class NetworkServiceCatalog:
    """Lookup offline por porta, protocolo e nome de serviço detectado.

    Narrativas de UI (descrição/impacto/remediação) vêm só de perfis *curated*
    ou do ``generic_fallback``. O mapa ``nmap-services`` resolve apenas o
    nome do serviço (não vira copy do drawer).
    """

    def __init__(self, db: Session | None = None):
        self._db = db
        self._by_port: dict[tuple[str, int], ServiceProfileView] = {}
        self._by_service: dict[tuple[str, str], ServiceProfileView] = {}
        self._port_rank: dict[tuple[str, int], int] = {}
        self._service_rank: dict[tuple[str, str], int] = {}
        self._service_name_by_port: dict[tuple[str, int], str] = {}
        self._generic: ServiceProfileView | None = None
        self._load()

    def _load(self) -> None:
        if self._db is not None and self._load_from_db():
            return
        self._load_from_files()

    def _load_from_db(self) -> bool:
        rows = self._db.query(NetworkServiceProfile).all()
        usable = [row for row in rows if not str(row.profile_key).startswith("catalog.meta.")]
        if not usable:
            return False
        for row in usable:
            self._index_profile(ServiceProfileView.from_row(row))
        return True

    def _load_from_files(self) -> None:
        # 1) mapa completo nmap-services → só nomes de serviço
        if _NMAP_SERVICES_PATH.is_file():
            for item in parse_nmap_services_file(_NMAP_SERVICES_PATH):
                self._index_profile(ServiceProfileView.from_dict(item))

        # 2) curados (narrativas PT)
        payload = load_catalog_json()
        for item in payload.get("profiles", []):
            self._index_profile(ServiceProfileView.from_dict(item))
        for item in payload.get("service_fallbacks", []):
            self._index_profile(ServiceProfileView.from_dict(item))
        generic = payload.get("generic_fallback")
        if isinstance(generic, dict):
            self._generic = ServiceProfileView.from_dict(generic)

    def _index_profile(self, profile: ServiceProfileView) -> None:
        if profile.profile_key.startswith("generic.") or profile.profile_key.startswith("catalog.meta."):
            if profile.profile_key.startswith("generic."):
                self._generic = profile
            return

        source = str(profile.source or "").lower()
        # nmap-services: only service-name map (no UI narrative).
        if source == "nmap-services":
            if profile.port is not None and profile.service_name:
                key = (profile.protocol, profile.port)
                if key not in self._service_name_by_port:
                    self._service_name_by_port[key] = profile.service_name
            return

        # Narratives: curated (and any non-nmap-services overlay) only.
        rank = _source_rank(profile.source)

        if profile.port is not None:
            key = (profile.protocol, profile.port)
            if rank >= self._port_rank.get(key, -1):
                self._by_port[key] = profile
                self._port_rank[key] = rank
            if profile.service_name and key not in self._service_name_by_port:
                self._service_name_by_port[key] = profile.service_name

        if profile.service_name:
            skey = (profile.protocol, profile.service_name)
            if rank >= self._service_rank.get(skey, -1):
                self._by_service[skey] = profile
                self._service_rank[skey] = rank

    def expected_service_name(
        self,
        port: str | int | None,
        protocol: str = "tcp",
    ) -> str | None:
        """IANA / offline map expectation for the port number (hint only)."""
        protocol_key = str(protocol or "tcp").lower()
        port_int = _parse_port(port)
        if port_int is None:
            return None
        return self._service_name_by_port.get((protocol_key, port_int))

    def resolve_service_name(
        self,
        port: str | int | None,
        protocol: str = "tcp",
        service_name: str | None = None,
    ) -> str | None:
        """Prefer detected name; else offline nmap-services map."""
        detected = _normalize_service_name(service_name)
        if detected:
            return detected
        return self.expected_service_name(port, protocol)

    def lookup(
        self,
        port: str | int | None,
        protocol: str = "tcp",
        service_name: str | None = None,
    ) -> ServiceProfileView:
        """Resolve narrative profile.

        Detected service wins over the IANA/curated port profile so a web
        server on 3306 does not inherit the MySQL drawer copy.
        Port profile is only a fallback when the service is unknown.
        """
        protocol_key = str(protocol or "tcp").lower()
        port_int = _parse_port(port)
        detected = _normalize_service_name(service_name)

        # A service fallback is intentionally generic and often describes a
        # non-standard port. When detection agrees with the catalogued port,
        # the exact port narrative must win (445/SMB and 3389/RDP are the
        # common regressions this protects).
        port_hit = self._by_port.get((protocol_key, port_int)) if port_int is not None else None
        expected = self.expected_service_name(port, protocol)
        if port_hit is not None and detected and expected and _services_compatible(expected, detected):
            return port_hit

        if detected:
            for candidate in _service_lookup_candidates(detected):
                hit = self._by_service.get((protocol_key, candidate))
                if hit is not None:
                    return hit

        if port_hit is not None:
            return port_hit

        if expected:
            for candidate in _service_lookup_candidates(expected):
                hit = self._by_service.get((protocol_key, candidate))
                if hit is not None:
                    return hit

        if self._generic is not None:
            return self._generic

        return ServiceProfileView.from_dict({
            "profile_key": "generic.open_port",
            "display_name": "Porta aberta",
            "description": (
                "Porta de rede acessível com serviço ativo. "
                "A criticidade depende do protocolo, autenticação e dados expostos."
            ),
            "impacto": (
                "Amplia a superfície de ataque do host e pode permitir enumeração "
                "ou exploração se o serviço estiver desatualizado ou mal configurado."
            ),
            "remediacao": (
                "Confirme se o serviço precisa estar exposto, limite acesso por "
                "firewall ou lista de permissão e desative portas sem uso operacional."
            ),
            "severity": "info",
            "risk_tier": "low",
            "source": "fallback",
        })

    def service_mismatch(
        self,
        port: str | int | None,
        protocol: str,
        service_name: str | None,
    ) -> dict[str, str] | None:
        """Return expected vs detected labels when they diverge."""
        detected = _normalize_service_name(service_name)
        if not detected:
            return None
        expected = self.expected_service_name(port, protocol)
        if not expected:
            return None
        if _services_compatible(expected, detected):
            return None
        return {
            "expected_service": expected,
            "detected_service": detected,
            "message": (
                f"Porta tipicamente associada a {_display_service(expected)}; "
                f"serviço detectado: {_display_service(detected)}."
            ),
        }

    def build_narrative(
        self,
        profile: ServiceProfileView,
        *,
        host: str,
        port: str | int,
        protocol: str,
        service_name: str,
        service_details: str,
        http_probe: dict | None = None,
        script_outputs: str = "",
        mismatch: dict[str, str] | None = None,
    ) -> dict[str, str | None]:
        port_int = _parse_port(port)
        protocol_label = str(protocol or "tcp").upper()
        service_label = _normalize_service_name(service_name) or "desconhecido"
        display = profile.display_name

        detection_bits: list[str] = []
        if service_details and service_details.lower() not in _UNKNOWN_SERVICES:
            detection_bits.append(service_details)
        elif service_label not in _UNKNOWN_SERVICES:
            detection_bits.append(service_label)

        if http_probe:
            if http_probe.get("confirmed"):
                detection_bits.append(
                    f"HTTP confirmado (status {http_probe.get('status_code')})"
                )
            elif http_probe.get("attempted") and _service_family(service_label) == "http":
                detection_bits.append("HTTP não confirmado por requisição ativa")

        if mismatch and mismatch.get("message"):
            detection_bits.append(str(mismatch["message"]))

        if script_outputs.strip():
            first_line = script_outputs.strip().splitlines()[0][:160]
            detection_bits.append(f"Scripts: {first_line}")

        detection = "; ".join(bit for bit in detection_bits if bit)
        description = profile.description
        if detection:
            description = f"{description} Detecção: {detection}."

        name = (
            f"Porta aberta: {port_int}/{protocol_label} ({display})"
            if port_int is not None
            else f"Porta aberta detectada ({display})"
        )

        impacto = profile.impacto
        if mismatch and mismatch.get("message"):
            impacto = f"{mismatch['message']} {impacto}".strip()

        return {
            "name": name,
            "display_name": display,
            "description": description,
            "impacto": impacto,
            "remediacao": profile.remediacao,
            "cwe_id": profile.cwe_id,
            "cvss_score": profile.cvss_score,
            "cvss_metrics": profile.cvss_metrics,
            "severity": profile.severity,
            "risk_tier": profile.risk_tier,
            "profile_key": profile.profile_key,
            "host": host,
            "port": str(port_int or port),
            "protocol": protocol_label.lower(),
            "service_name": service_label,
            "mismatch": mismatch,
        }


def parse_nmap_services_file(path: Path) -> list[dict[str, Any]]:
    """Parse nmap-services: name port/protocol [probability] [# comment]."""
    profiles: list[dict[str, Any]] = []
    for line in path.read_text(encoding="utf-8", errors="ignore").splitlines():
        line = line.strip()
        if not line or line.startswith("#"):
            continue
        match = re.match(r"^(\S+)\s+(\d+)/(tcp|udp)\b", line)
        if not match:
            continue
        service_name, port_s, protocol = match.groups()
        port = int(port_s)
        pretty = service_name.replace("_", " ").replace("-", " ")
        display = pretty.upper() if len(pretty) <= 24 else pretty[:24].upper()
        profiles.append({
            "profile_key": f"nmap-services.{protocol}.{port}",
            "port": port,
            "protocol": protocol,
            "service_name": service_name[:64],
            "display_name": display[:120],
            "description": (
                f"Serviço de rede associado à porta {port}/{protocol} "
                f"({service_name}) segundo o mapa offline nmap-services."
            ),
            "impacto": (
                "Amplia a superfície de ataque do host. A criticidade depende "
                "da autenticação, versão e dados expostos por este serviço."
            ),
            "remediacao": (
                "Confirme se o serviço precisa estar acessível, restrinja origem "
                "por firewall e mantenha o software atualizado."
            ),
            "severity": "info",
            "risk_tier": "low",
            "source": "nmap-services",
        })
    return profiles


def upsert_profile_row(db: Session, payload: dict[str, Any]) -> NetworkServiceProfile:
    now = datetime.utcnow()
    profile_key = str(payload.get("profile_key") or "unknown")[:64]
    row = db.query(NetworkServiceProfile).filter(NetworkServiceProfile.profile_key == profile_key).first()
    if not row:
        row = NetworkServiceProfile(profile_key=profile_key, created_at=now)
        db.add(row)

    row.port = payload.get("port")
    row.protocol = str(payload.get("protocol") or "tcp").lower()[:8]
    row.service_name = (
        str(payload.get("service_name"))[:64]
        if payload.get("service_name") not in ("*", None)
        else None
    )
    row.display_name = str(payload.get("display_name") or "Porta aberta")[:120]
    row.description = payload.get("description")
    row.impacto = payload.get("impacto")
    row.remediacao = payload.get("remediacao")
    row.cwe_id = payload.get("cwe_id")
    row.cvss_score = str(payload["cvss_score"])[:10] if payload.get("cvss_score") not in (None, "") else None
    row.cvss_metrics = str(payload["cvss_metrics"])[:255] if payload.get("cvss_metrics") not in (None, "") else None
    row.severity = str(payload.get("severity") or "info").lower()[:20]
    row.risk_tier = str(payload.get("risk_tier") or "low")[:20]
    row.source = str(payload.get("source") or "curated")[:30]
    row.updated_at = now
    db.flush()
    return row


def network_service_catalog_is_ready(db: Session) -> bool:
    """True quando o mapa nmap-services e os curados já estão no SQLite."""
    nmap_count = (
        db.query(NetworkServiceProfile)
        .filter(NetworkServiceProfile.source == "nmap-services")
        .count()
    )
    curated_count = (
        db.query(NetworkServiceProfile)
        .filter(NetworkServiceProfile.source == "curated")
        .count()
    )
    return nmap_count >= _MIN_NMAP_SERVICES_ROWS and curated_count >= 10


def import_network_service_catalog(
    db: Session,
    *,
    nmap_services_file: Path | None = None,
    include_nmap_services: bool = True,
    force: bool = False,
) -> int:
    """Importa catálogo offline para ``network_service_profiles``.

    Ordem: nmap-services (base) → curated/fallbacks/generic (sobrescreve narrativas).
    """
    if not force and network_service_catalog_is_ready(db):
        # Ainda atualiza curados (poucos) para pegar narrativas novas.
        payload = load_catalog_json()
        count = 0
        for item in payload.get("profiles", []):
            upsert_profile_row(db, item)
            count += 1
        for item in payload.get("service_fallbacks", []):
            upsert_profile_row(db, item)
            count += 1
        generic = payload.get("generic_fallback")
        if isinstance(generic, dict):
            upsert_profile_row(db, generic)
            count += 1
        upsert_profile_row(db, {
            "profile_key": "catalog.meta.nmap",
            "protocol": "tcp",
            "display_name": "Nmap catalog",
            "description": curated_catalog_version(),
            "impacto": "",
            "remediacao": "",
            "severity": "info",
            "risk_tier": "low",
            "source": "meta",
        })
        db.commit()
        return count

    count = 0
    services_path = nmap_services_file or _NMAP_SERVICES_PATH
    if include_nmap_services and services_path.is_file():
        for item in parse_nmap_services_file(services_path):
            upsert_profile_row(db, item)
            count += 1
            if count % 1000 == 0:
                db.commit()

    payload = load_catalog_json()
    for item in payload.get("profiles", []):
        upsert_profile_row(db, item)
        count += 1
    for item in payload.get("service_fallbacks", []):
        upsert_profile_row(db, item)
        count += 1
    generic = payload.get("generic_fallback")
    if isinstance(generic, dict):
        upsert_profile_row(db, generic)
        count += 1

    upsert_profile_row(db, {
        "profile_key": "catalog.meta.nmap",
        "protocol": "tcp",
        "display_name": "Nmap catalog",
        "description": curated_catalog_version(),
        "impacto": "",
        "remediacao": "",
        "severity": "info",
        "risk_tier": "low",
        "source": "meta",
    })

    db.commit()
    return count


# === merged from services/vulnerability_catalog.py ===
"""Offline vulnerability catalog, aliases and conservative deduplication."""


import hashlib
import json
import re
import time
import unicodedata
from dataclasses import dataclass
from datetime import datetime
from threading import RLock
from urllib.parse import parse_qsl, urlsplit

from sqlalchemy.exc import IntegrityError, OperationalError
from sqlalchemy.orm import Session

from app.core.schema import ensure_vulnerability_schema
from app.models.scan import Scan
from app.models.vulnerability import Vulnerabilidade
from app.models.vulnerability_catalog import VulnerabilityAlias, VulnerabilityCatalog, VulnerabilityEvidence, VulnerabilityType
SEVERITY_RANK = {"info": 0, "low": 1, "medium": 2, "high": 3, "critical": 4}
SOURCE_LABELS = {
    "nuclei": "Nuclei",
    "owasp": "OWASP",
    "owaspr": "OWASPR",
    "nmap": "Nmap",
    "historico": "Historico",
}
_persist_lock = RLock()


@dataclass(frozen=True)
class FallbackRule:
    key: str
    name: str
    category: str
    scope: str
    aliases: tuple[str, ...]
    cwe_id: str | None = None
    severity: str = "info"


FALLBACK_RULES = (
    FallbackRule("transport.cleartext", "Comunicacao sem criptografia", "transport", "host", (
        r"\bunencrypted communications?\b",
        r"\binsecure http usage\b",
        r"\bssl\s*tls not implemented\b",
        r"\bcleartext\b",
        r"\bhttp without tls\b",
    ), "CWE-319", "medium"),
    FallbackRule("transport.hsts_missing", "HSTS nao habilitado", "headers", "host", (
        r"\bstrict transport security not (?:enforced|enabled)\b",
        r"\bhsts\b.*\bnot (?:enabled|implemented)\b",
        r"\bhttp strict transport security\b.*\bnot enabled\b",
        r"\bstrict transport security\b.*\bmissing\b",
        r"\bmissing hsts\b",
    ), "CWE-319", "low"),
    FallbackRule("headers.csp_missing", "Content Security Policy ausente", "headers", "host", (
        r"\bcontent security policy\b.*\bnot (?:implemented|enabled|set)\b",
        r"\bcontent security policy\b.*\bmissing\b",
        r"\bcsp\b.*\bmissing\b",
    ), "CWE-693", "info"),
    FallbackRule("headers.frame_protection_missing", "Protecao contra clickjacking ausente", "headers", "host", (
        r"\bframeable response\b",
        r"\bclickjacking\b",
        r"\bx-frame-options\b.*\bmissing\b",
    ), "CWE-1021", "info"),
    FallbackRule("headers.cors_misconfiguration", "Configuracao CORS insegura", "headers", "host", (
        r"\bcors\b.*\bmisconfig",
        r"\bcross-origin resource sharing\b.*\bmisconfig",
        r"\baccess-control-allow-origin\b.*\bwildcard\b",
    ), "CWE-942", "medium"),
    FallbackRule("web.open_redirect", "Redirecionamento aberto", "redirect", "endpoint", (
        r"\bopen redirection?\b",
        r"\bopen redirect\b",
        r"\bunvalidated redirects?\b",
    ), "CWE-601", "medium"),
    FallbackRule("web.sql_injection", "Injecao de SQL", "injection", "endpoint", (
        r"\bsql injection\b",
        r"\bsqli\b",
        r"\bblind sql\b",
    ), "CWE-89", "high"),
    FallbackRule("web.xss", "Cross-site scripting", "injection", "endpoint", (
        r"\bcross[- ]site scripting\b",
        r"\breflected xss\b",
        r"\bstored xss\b",
        r"\bdom xss\b",
        r"\bxss\b",
    ), "CWE-79", "medium"),
    FallbackRule("web.command_injection", "Injecao de comando", "injection", "endpoint", (
        r"\bcommand injection\b",
        r"\bos command injection\b",
        r"\bremote code execution\b",
    ), "CWE-78", "high"),
    FallbackRule("web.path_traversal", "Travessia de diretorios", "file_access", "endpoint", (
        r"\bpath traversal\b",
        r"\bdirectory traversal\b",
    ), "CWE-22", "high"),
    FallbackRule("web.file_inclusion", "Inclusao de arquivo", "file_access", "endpoint", (
        r"\blocal file inclusion\b",
        r"\bremote file inclusion\b",
        r"\bfile inclusion\b",
    ), "CWE-98", "high"),
    FallbackRule("web.ssrf", "Server-side request forgery", "request_forgery", "endpoint", (
        r"\bserver[- ]side request forgery\b",
        r"\bssrf\b",
    ), "CWE-918", "high"),
    FallbackRule("web.xxe", "XML external entity", "injection", "endpoint", (
        r"\bxml external entit",
        r"\bxxe\b",
    ), "CWE-611", "high"),
    FallbackRule("web.csrf", "Cross-site request forgery", "request_forgery", "endpoint", (
        r"\bcross[- ]site request forgery\b",
        r"\bcsrf\b",
    ), "CWE-352", "medium"),
    FallbackRule("web.cookie_secure_missing", "Cookie sem atributo Secure", "session", "host", (
        r"\bcookie\b.*\bsecure\b.*\bmissing\b",
        r"\bsecure flag\b.*\bnot set\b",
    ), "CWE-614", "low"),
    FallbackRule("web.cookie_httponly_missing", "Cookie sem atributo HttpOnly", "session", "host", (
        r"\bcookie\b.*\bhttponly\b.*\bmissing\b",
        r"\bhttponly flag\b.*\bnot set\b",
        r"\bcookie\b.*\bwithout httponly\b",
    ), "CWE-1004", "low"),
    FallbackRule("web.directory_listing", "Listagem de diretorio habilitada", "exposure", "endpoint", (
        r"\bdirectory listings?\b",
        r"\bdirectory listing enabled\b",
        r"\bvirtual host directory listing\b",
    ), "CWE-548", "medium"),
    FallbackRule("web.default_credentials", "Credenciais padrao", "authentication", "host", (
        r"\bdefault credentials\b",
        r"\bdefault password\b",
        r"\banonymous login\b",
    ), "CWE-1392", "high"),
    FallbackRule("web.dangerous_http_method", "Metodo HTTP perigoso habilitado", "configuration", "host", (
        r"\bhttp methods allowed\b",
        r"\btrace\b.*\benabled\b",
    ), "CWE-16", "low"),
    FallbackRule("network.open_port", "Porta aberta detectada", "network", "endpoint", (
        r"\bopen port\b",
        r"\bporta aberta\b",
        r"\bopen tcp port\b",
        r"\bopen udp port\b",
    ), None, "info"),
)


def normalize_text(value: str | None) -> str:
    text = unicodedata.normalize("NFKD", str(value or ""))
    text = "".join(char for char in text if not unicodedata.combining(char))
    text = re.sub(r"[^a-zA-Z0-9]+", " ", text.lower())
    return re.sub(r"\s+", " ", text).strip()


def _slug(value: str) -> str:
    normalized = normalize_text(value).replace(" ", ".")
    return normalized[:120] or "unknown"


def _json_safe(value):
    if value is None:
        return None
    try:
        return json.loads(json.dumps(value, default=str, ensure_ascii=True))
    except (TypeError, ValueError):
        return {"value": str(value)}


def _source_key(value: str | None) -> str:
    key = normalize_text(value).replace(" ", "_")
    if key in SOURCE_LABELS:
        return key
    return key[:30] or "historico"


def source_label(source_key: str | None) -> str:
    key = _source_key(source_key)
    return SOURCE_LABELS.get(key, key.upper())


def normalize_severity(value: str | None) -> str:
    severity = str(value or "info").strip().lower()
    if severity == "information":
        severity = "info"
    return severity if severity in SEVERITY_RANK else "info"


def _stronger_severity(current: str | None, incoming: str | None) -> str:
    current_severity = normalize_severity(current)
    incoming_severity = normalize_severity(incoming)
    return incoming_severity if SEVERITY_RANK[incoming_severity] > SEVERITY_RANK[current_severity] else current_severity


def _first_identifier(pattern: str, *values) -> str | None:
    for value in values:
        if isinstance(value, (list, tuple, set)):
            nested = _first_identifier(pattern, *value)
            if nested:
                return nested
            continue
        match = re.search(pattern, str(value or ""), flags=re.I)
        if match:
            return match.group(0).upper()
    return None


def normalize_cve(*values) -> str | None:
    return _first_identifier(r"CVE-\d{4}-\d{4,}", *values)


def normalize_cwe(*values) -> str | None:
    return _first_identifier(r"CWE-\d+", *values)


def _first_metadata_scalar(value) -> str | None:
    if value is None or value == "" or value == []:
        return None
    if isinstance(value, list):
        value = next((item for item in value if item not in (None, "")), None)
    if value is None or value == "":
        return None
    text = str(value).strip()
    return text or None


def _extract_narrative_from_metadata(raw_metadata: dict | None) -> dict[str, str]:
    """Extract catalog narrative fields from source-specific raw metadata."""
    if not isinstance(raw_metadata, dict) or not raw_metadata:
        return {}

    info = raw_metadata.get("info") if isinstance(raw_metadata.get("info"), dict) else {}
    issue = raw_metadata.get("issue") if isinstance(raw_metadata.get("issue"), dict) else {}
    classification = info.get("classification") if isinstance(info.get("classification"), dict) else {}
    if not classification and isinstance(raw_metadata.get("classification"), dict):
        classification = raw_metadata["classification"]

    narrative: dict[str, str] = {}

    description = (
        info.get("description")
        or issue.get("issue_background")
        or issue.get("description")
        or raw_metadata.get("description")
        or raw_metadata.get("long_description")
        or raw_metadata.get("vt_description")
        or ""
    )
    description = str(description).strip()
    if description:
        narrative["description"] = description

    impacto = (
        info.get("impact")
        or issue.get("issue_background_detail")
        or issue.get("impact")
        or raw_metadata.get("impact")
        or raw_metadata.get("issue_background_detail")
        or ""
    )
    impacto = str(impacto).strip()
    if impacto:
        narrative["impacto"] = impacto

    remediation = (
        info.get("remediation")
        or issue.get("remediation_background")
        or issue.get("remediation_detail")
        or raw_metadata.get("remediation")
        or raw_metadata.get("recommendation")
        or raw_metadata.get("remediation_background")
        or ""
    )
    remediation = str(remediation).strip()
    if remediation:
        narrative["remediation"] = remediation

    cvss_score = _first_metadata_scalar(classification.get("cvss-score") or classification.get("cvss_score"))
    if cvss_score:
        narrative["cvss_score"] = cvss_score[:10]

    cvss_metrics = _first_metadata_scalar(classification.get("cvss-metrics") or classification.get("cvss_metrics"))
    if cvss_metrics:
        narrative["cvss_metrics"] = cvss_metrics[:255]

    cwe = normalize_cwe(
        _first_metadata_scalar(classification.get("cwe-id")),
        issue.get("cwe_id"),
        issue.get("cwe"),
        raw_metadata.get("cwe_id"),
        raw_metadata.get("cwe-id"),
        raw_metadata.get("cwe"),
    )
    if cwe:
        narrative["cwe_id"] = cwe

    cve = normalize_cve(
        _first_metadata_scalar(classification.get("cve-id")),
        raw_metadata.get("cve_id"),
        raw_metadata.get("cve-id"),
        raw_metadata.get("cve"),
    )
    if cve:
        narrative["cve_id"] = cve

    return narrative


def _merge_catalog_narrative(
    item: VulnerabilityType,
    *,
    description: str | None = None,
    impacto: str | None = None,
    remediation: str | None = None,
    cwe_id: str | None = None,
    cve_id: str | None = None,
    cvss_score: str | None = None,
    cvss_metrics: str | None = None,
    force: bool = False,
) -> None:
    # Catálogo offline (Nmap/Nuclei PT): em runtime só preenche vazio; import usa force=True.
    protect = (item.origem or "") == "catalog" and not force
    if description:
        if force:
            item.descricao = description
        elif not item.descricao:
            item.descricao = description
        elif not protect and len(description) > len(item.descricao):
            item.descricao = description
    if impacto:
        if force:
            item.impacto = impacto
        elif not item.impacto:
            item.impacto = impacto
        elif not protect and len(impacto) > len(item.impacto):
            item.impacto = impacto
    if remediation:
        if force:
            item.remediacao = remediation
        elif not item.remediacao:
            item.remediacao = remediation
        elif not protect and len(remediation) > len(item.remediacao):
            item.remediacao = remediation
    item.cwe_id = item.cwe_id or normalize_cwe(cwe_id)
    item.cve_id = item.cve_id or normalize_cve(cve_id)
    if cvss_score and not item.cvss_score:
        item.cvss_score = str(cvss_score)[:10]
    if cvss_metrics and not item.cvss_metrics:
        item.cvss_metrics = str(cvss_metrics)[:255]


def _external_id(value: str | int | None, fallback_name: str) -> str:
    raw = str(value or "").strip()
    if not raw:
        normalized = normalize_text(fallback_name)
        digest = hashlib.sha256((normalized or fallback_name or "unknown").encode("utf-8")).hexdigest()[:24]
        return f"name:{digest}"
    if len(raw) > 240:
        digest = hashlib.sha256(raw.encode("utf-8")).hexdigest()[:48]
        return f"hash:{digest}"
    return raw


def _match_fallback_rule(name: str, description: str = "") -> FallbackRule | None:
    searchable = normalize_text(f"{name} {description}")
    for rule in FALLBACK_RULES:
        rule_name = normalize_text(rule.name)
        if searchable == rule_name or searchable.startswith(f"{rule_name} "):
            return rule
        if any(re.search(pattern, searchable, flags=re.I) for pattern in rule.aliases):
            return rule
    return None


def _host_location(value: str | None) -> tuple[str, object]:
    raw = str(value or "").strip()
    parsed = urlsplit(raw if "://" in raw else f"//{raw}", scheme="http")
    host = (parsed.hostname or "").lower()
    port = parsed.port
    if port and not ((parsed.scheme == "http" and port == 80) or (parsed.scheme == "https" and port == 443)):
        host = f"{host}:{port}"
    return host or normalize_text(raw), parsed


def location_key(url: str | None, scope: str) -> str:
    host, parsed = _host_location(url)
    if scope in {"host", "asset"}:
        return host
    path = re.sub(r"/+", "/", parsed.path or "/").rstrip("/") or "/"
    return f"{host}{path}" if host else normalize_text(str(url or ""))


def parameter_key(url: str | None, scope: str, explicit: str | None = None) -> str:
    if scope in {"host", "asset"}:
        return ""
    normalized = normalize_text(explicit).replace(" ", "_")
    if normalized:
        return normalized[:191]
    raw = str(url or "").strip()
    parsed = urlsplit(raw if "://" in raw else f"//{raw}", scheme="http")
    keys = sorted({normalize_text(key).replace(" ", "_") for key, _ in parse_qsl(parsed.query, keep_blank_values=True) if key})
    joined = ",".join(key for key in keys if key)
    if len(joined) > 191:
        return f"params:{hashlib.sha256(joined.encode('utf-8')).hexdigest()[:32]}"
    return joined


def calculate_dedupe_key(vulnerability_type_id: int, scope: str, location: str, parameter: str) -> str:
    raw = f"{vulnerability_type_id}|{scope}|{location}|{parameter}"
    return hashlib.sha256(raw.encode("utf-8")).hexdigest()


def evidence_hash(
    *,
    source_key: str,
    external_id: str | None,
    name: str,
    location: str,
    parameter: str,
    evidence: str,
) -> str:
    raw = "|".join([
        source_key,
        str(external_id or ""),
        normalize_text(name),
        location,
        parameter,
        normalize_text(evidence)[:500],
    ])
    return hashlib.sha256(raw.encode("utf-8")).hexdigest()


def ensure_vulnerability_type(
    db: Session,
    *,
    canonical_key: str,
    name: str,
    category: str,
    scope: str,
    severity: str = "info",
    cwe_id: str | None = None,
    cve_id: str | None = None,
    description: str | None = None,
    impacto: str | None = None,
    remediation: str | None = None,
    cvss_score: str | None = None,
    cvss_metrics: str | None = None,
    origin: str = "offline",
) -> VulnerabilityType:
    now = datetime.utcnow()
    name = (name or "")[:500]
    item = db.query(VulnerabilityType).filter(VulnerabilityType.canonical_key == canonical_key).first()
    if not item:
        item = VulnerabilityType(
            canonical_key=canonical_key,
            nome=(name or canonical_key)[:500],
            categoria=category or "learned",
            severidade_padrao=normalize_severity(severity),
            cwe_id=normalize_cwe(cwe_id),
            cve_id=normalize_cve(cve_id),
            escopo=scope or "endpoint",
            descricao=description or None,
            impacto=impacto or None,
            remediacao=remediation or None,
            cvss_score=str(cvss_score)[:10] if cvss_score else None,
            cvss_metrics=str(cvss_metrics)[:255] if cvss_metrics else None,
            origem=origin,
            created_at=now,
            updated_at=now,
        )
        db.add(item)
        db.flush()
        return item

    if origin == "catalog":
        item.origem = "catalog"
        if name:
            item.nome = name[:500]
        if category:
            item.categoria = category
    else:
        item.nome = item.nome or (name or canonical_key)[:500]
        item.categoria = item.categoria or category or "learned"
    item.severidade_padrao = _stronger_severity(item.severidade_padrao, severity)
    item.cwe_id = item.cwe_id or normalize_cwe(cwe_id)
    item.cve_id = item.cve_id or normalize_cve(cve_id)
    item.escopo = item.escopo or scope or "endpoint"
    _merge_catalog_narrative(
        item,
        description=description,
        impacto=impacto,
        remediation=remediation,
        cwe_id=cwe_id,
        cve_id=cve_id,
        cvss_score=cvss_score,
        cvss_metrics=cvss_metrics,
        force=(origin == "catalog"),
    )
    item.updated_at = now
    db.flush()
    return item


def upsert_vulnerability_alias(
    db: Session,
    *,
    vulnerability_type: VulnerabilityType,
    source_key: str,
    external_id: str | int | None,
    external_name: str,
    source_version: str | None = None,
    raw_metadata: dict | None = None,
) -> VulnerabilityAlias:
    now = datetime.utcnow()
    normalized_source = _source_key(source_key)
    alias_id = _external_id(external_id, external_name)
    normalized_name = normalize_text(external_name)
    alias = db.query(VulnerabilityAlias).filter(
        VulnerabilityAlias.source_key == normalized_source,
        VulnerabilityAlias.external_id == alias_id,
    ).first()
    if not alias:
        alias = VulnerabilityAlias(
            vulnerability_type_id=vulnerability_type.id,
            source_key=normalized_source,
            external_id=alias_id,
            external_name=(external_name or vulnerability_type.nome)[:500],
            normalized_name=normalized_name[:500],
            source_version=source_version,
            raw_metadata=_json_safe(raw_metadata),
            created_at=now,
            updated_at=now,
        )
        db.add(alias)
        db.flush()
        return alias

    alias.external_name = (external_name or alias.external_name)[:500]
    alias.normalized_name = normalized_name[:500] or alias.normalized_name
    alias.source_version = source_version or alias.source_version
    alias.raw_metadata = _json_safe(raw_metadata) or alias.raw_metadata
    alias.updated_at = now
    db.flush()
    return alias


def _upsert_name_alias(
    db: Session,
    *,
    vulnerability_type: VulnerabilityType,
    source_key: str,
    external_name: str,
    source_version: str | None = None,
    raw_metadata: dict | None = None,
) -> None:
    upsert_vulnerability_alias(
        db,
        vulnerability_type=vulnerability_type,
        source_key=source_key,
        external_id=None,
        external_name=external_name,
        source_version=source_version,
        raw_metadata=raw_metadata,
    )


def resolve_vulnerability_type(
    db: Session,
    *,
    source_key: str,
    external_id: str | int | None = None,
    name: str,
    description: str = "",
    severity: str = "info",
    cve_id: str | None = None,
    cwe_id: str | None = None,
    impacto: str | None = None,
    remediation: str | None = None,
    cvss_score: str | None = None,
    cvss_metrics: str | None = None,
    source_version: str | None = None,
    raw_metadata: dict | None = None,
) -> VulnerabilityType:
    extracted = _extract_narrative_from_metadata(raw_metadata)
    description = (description or extracted.get("description") or "").strip()
    impacto = (impacto or extracted.get("impacto") or "").strip() or None
    remediation = (remediation or extracted.get("remediation") or "").strip() or None
    cve_id = cve_id or extracted.get("cve_id")
    cwe_id = cwe_id or extracted.get("cwe_id")
    cvss_score = cvss_score or extracted.get("cvss_score")
    cvss_metrics = cvss_metrics or extracted.get("cvss_metrics")

    normalized_source = _source_key(source_key)
    normalized_name = normalize_text(name)
    explicit_alias_id = _external_id(external_id, name)
    name_alias_id = _external_id(None, name)

    for alias_id in dict.fromkeys([explicit_alias_id, name_alias_id]):
        alias = db.query(VulnerabilityAlias).filter(
            VulnerabilityAlias.source_key == normalized_source,
            VulnerabilityAlias.external_id == alias_id,
        ).first()
        if alias:
            item = db.get(VulnerabilityType, alias.vulnerability_type_id)
            if item:
                item.severidade_padrao = _stronger_severity(item.severidade_padrao, severity)
                # Tipos do catálogo offline: não misturar inglês do motor na ficha PT.
                merge_force = False
                if (item.origem or "") != "catalog":
                    _merge_catalog_narrative(
                        item,
                        description=description,
                        impacto=impacto,
                        remediation=remediation,
                        cwe_id=cwe_id or normalize_cwe(name, description),
                        cve_id=cve_id or normalize_cve(cve_id, name, description),
                        cvss_score=cvss_score,
                        cvss_metrics=cvss_metrics,
                        force=merge_force,
                    )
                else:
                    item.cwe_id = item.cwe_id or normalize_cwe(cwe_id or normalize_cwe(name, description))
                    item.cve_id = item.cve_id or normalize_cve(cve_id or normalize_cve(cve_id, name, description))
                    if cvss_score and not item.cvss_score:
                        item.cvss_score = str(cvss_score)[:10]
                    if cvss_metrics and not item.cvss_metrics:
                        item.cvss_metrics = str(cvss_metrics)[:255]
                item.updated_at = datetime.utcnow()
                upsert_vulnerability_alias(
                    db,
                    vulnerability_type=item,
                    source_key=normalized_source,
                    external_id=external_id,
                    external_name=name,
                    source_version=source_version,
                    raw_metadata=raw_metadata,
                )
                _upsert_name_alias(
                    db,
                    vulnerability_type=item,
                    source_key=normalized_source,
                    external_name=name,
                    source_version=source_version,
                    raw_metadata=raw_metadata,
                )
                return item

    cve = normalize_cve(cve_id, name, description)
    cwe = normalize_cwe(cwe_id, name, description)
    if cve:
        item = ensure_vulnerability_type(
            db,
            canonical_key=f"cve:{cve.lower()}",
            name=cve,
            category="cve",
            scope="host",
            severity=severity,
            cwe_id=cwe,
            cve_id=cve,
            description=description,
            impacto=impacto,
            remediation=remediation,
            cvss_score=cvss_score,
            cvss_metrics=cvss_metrics,
            origin="identifier",
        )
    else:
        rule = _match_fallback_rule(name, description)
        if rule:
            item = ensure_vulnerability_type(
                db,
                canonical_key=rule.key,
                name=rule.name,
                category=rule.category,
                scope=rule.scope,
                severity=severity or rule.severity,
                cwe_id=cwe or rule.cwe_id,
                description=description,
                impacto=impacto,
                remediation=remediation,
                cvss_score=cvss_score,
                cvss_metrics=cvss_metrics,
                origin="fallback",
            )
        else:
            source_slug = hashlib.sha256((explicit_alias_id or normalized_name or name).encode("utf-8")).hexdigest()[:20]
            item = ensure_vulnerability_type(
                db,
                canonical_key=f"source:{normalized_source}:{source_slug}",
                name=(name or "Achado sem titulo")[:500],
                category="learned",
                scope="endpoint",
                severity=severity,
                cwe_id=cwe,
                description=description,
                impacto=impacto,
                remediation=remediation,
                cvss_score=cvss_score,
                cvss_metrics=cvss_metrics,
                origin="learned",
            )

    upsert_vulnerability_alias(
        db,
        vulnerability_type=item,
        source_key=normalized_source,
        external_id=external_id,
        external_name=name,
        source_version=source_version,
        raw_metadata=raw_metadata,
    )
    _upsert_name_alias(
        db,
        vulnerability_type=item,
        source_key=normalized_source,
        external_name=name,
        source_version=source_version,
        raw_metadata=raw_metadata,
    )
    return item


def seed_catalog(db: Session) -> None:
    ensure_vulnerability_schema()
    now = datetime.utcnow()
    with _persist_lock:
        for rule in FALLBACK_RULES:
            item = ensure_vulnerability_type(
                db,
                canonical_key=rule.key,
                name=rule.name,
                category=rule.category,
                scope=rule.scope,
                severity=rule.severity,
                cwe_id=rule.cwe_id,
                origin="fallback",
            )
            legacy = db.get(VulnerabilityCatalog, rule.key)
            if not legacy:
                db.add(VulnerabilityCatalog(
                    canonical_key=rule.key,
                    nome=rule.name,
                    categoria=rule.category,
                    cwe_id=rule.cwe_id,
                    escopo=rule.scope,
                    aliases=list(rule.aliases),
                    created_at=now,
                    updated_at=now,
                ))
            else:
                legacy.nome = rule.name
                legacy.categoria = rule.category
                legacy.cwe_id = rule.cwe_id or legacy.cwe_id
                legacy.escopo = rule.scope
                legacy.aliases = list(rule.aliases)
                legacy.updated_at = now
            item.updated_at = now
        db.commit()


def _evidence_payload(
    *,
    source_key: str,
    source_label_value: str,
    external_id_value: str | None,
    name: str,
    severity: str,
    url: str,
    evidence: str,
    confidence: int | None,
    cve_id: str | None,
    cwe_id: str | None,
    seen_at: datetime,
) -> dict:
    return {
        "source": source_label_value,
        "source_key": source_key,
        "external_id": str(external_id_value or ""),
        "name": name[:500],
        "severity": normalize_severity(severity),
        "url": str(url or "")[:2048],
        "evidence": evidence,
        "confidence": confidence,
        "cve_id": cve_id,
        "cwe_id": cwe_id,
        "seen_at": seen_at.isoformat(),
    }


def _persist_vulnerability_once(
    db: Session,
    scan: Scan,
    *,
    source: str,
    name: str,
    severity: str,
    url: str,
    description: str = "",
    evidence: str = "",
    remediation: str = "",
    impacto: str | None = None,
    cvss_score: str | None = None,
    cvss_metrics: str | None = None,
    external_id: str | int | None = None,
    cve_id: str | None = None,
    cwe_id: str | None = None,
    confidence: int | None = None,
    raw_metadata: dict | None = None,
    parameter: str | None = None,
    source_version: str | None = None,
) -> tuple[Vulnerabilidade, bool]:
    ensure_vulnerability_schema()
    now = datetime.utcnow()
    normalized_source = _source_key(source)
    severity_value = normalize_severity(severity)
    metadata = _json_safe(raw_metadata)
    # Narrativas do catálogo offline (Nmap/Nuclei) já vêm em PT no DB — sem MT.
    name = (name or "")[:500]

    with _persist_lock:
        vtype = resolve_vulnerability_type(
            db,
            source_key=normalized_source,
            external_id=external_id,
            name=name,
            description=description,
            severity=severity_value,
            cve_id=cve_id,
            cwe_id=cwe_id,
            impacto=impacto,
            remediation=remediation,
            cvss_score=cvss_score,
            cvss_metrics=cvss_metrics,
            source_version=source_version,
            raw_metadata=metadata,
        )
        use_catalog_copy = (vtype.origem or "") == "catalog"
        display_name = (vtype.nome if use_catalog_copy else name)[:500]
        display_description = (vtype.descricao if use_catalog_copy else description) or vtype.descricao or ""
        display_remediation = (vtype.remediacao if use_catalog_copy else remediation) or vtype.remediacao or ""
        loc_key = location_key(url, vtype.escopo)
        param_key = parameter_key(url, vtype.escopo, parameter)
        dedupe = calculate_dedupe_key(vtype.id, vtype.escopo, loc_key, param_key)
        ext_alias = _external_id(external_id, name)
        ev_hash = evidence_hash(
            source_key=normalized_source,
            external_id=ext_alias,
            name=display_name,
            location=loc_key,
            parameter=param_key,
            evidence=evidence,
        )
        label = source_label(normalized_source)
        payload = _evidence_payload(
            source_key=normalized_source,
            source_label_value=label,
            external_id_value=external_id,
            name=display_name,
            severity=severity_value,
            url=url,
            evidence=evidence,
            confidence=confidence,
            cve_id=vtype.cve_id or normalize_cve(cve_id),
            cwe_id=vtype.cwe_id or normalize_cwe(cwe_id),
            seen_at=now,
        )

        existing = db.query(Vulnerabilidade).filter(
            Vulnerabilidade.scan_id == scan.id,
            Vulnerabilidade.dedupe_key == dedupe,
        ).first()
        created = False
        if not existing:
            existing = Vulnerabilidade(
                scan_id=scan.id,
                target_id=scan.target_id,
                vulnerability_type_id=vtype.id,
                canonical_key=vtype.canonical_key,
                dedupe_key=dedupe,
                location_key=loc_key,
                parameter_key=param_key,
                nome=display_name or vtype.nome,
                descricao=display_description or vtype.descricao,
                severidade=severity_value,
                confianca=confidence,
                cve_id=vtype.cve_id or normalize_cve(cve_id),
                cwe_id=vtype.cwe_id or normalize_cwe(cwe_id),
                url_afetada=str(url or "")[:2048],
                evidencia=evidence,
                fontes=[label],
                evidencias_fontes=[payload],
                ocorrencias=1,
                sugestao_ia=display_remediation or vtype.remediacao,
                last_seen=now,
                created_at=now,
                updated_at=now,
            )
            db.add(existing)
            db.flush()
            created = True
        else:
            sources = list(existing.fontes or [])
            if label not in sources:
                sources.append(label)

            existing.vulnerability_type_id = existing.vulnerability_type_id or vtype.id
            existing.canonical_key = vtype.canonical_key
            existing.location_key = loc_key
            existing.parameter_key = param_key
            existing.fontes = sources
            existing.severidade = _stronger_severity(existing.severidade, severity_value)
            existing.confianca = max(
                [value for value in (existing.confianca, confidence) if value is not None],
                default=None,
            )
            existing.cve_id = existing.cve_id or vtype.cve_id or normalize_cve(cve_id)
            existing.cwe_id = existing.cwe_id or vtype.cwe_id or normalize_cwe(cwe_id)
            if use_catalog_copy:
                existing.nome = vtype.nome or existing.nome
                if vtype.descricao:
                    existing.descricao = vtype.descricao
                if vtype.remediacao:
                    existing.sugestao_ia = vtype.remediacao
            else:
                if display_description and (
                    not existing.descricao or len(display_description) > len(existing.descricao)
                ):
                    existing.descricao = display_description
                if display_remediation and not existing.sugestao_ia:
                    existing.sugestao_ia = display_remediation
            if evidence and not existing.evidencia:
                existing.evidencia = evidence
            existing.last_seen = now
            existing.updated_at = now

        evidence_row = db.query(VulnerabilityEvidence).filter(
            VulnerabilityEvidence.vulnerability_id == existing.id,
            VulnerabilityEvidence.source_key == normalized_source,
            VulnerabilityEvidence.evidence_hash == ev_hash,
        ).first()
        if evidence_row:
            evidence_row.severity = _stronger_severity(evidence_row.severity, severity_value)
            evidence_row.confidence = max(
                [value for value in (evidence_row.confidence, confidence) if value is not None],
                default=None,
            )
            if metadata and not evidence_row.raw_metadata:
                evidence_row.raw_metadata = metadata
            evidence_row.last_seen = now
            evidence_row.updated_at = now
        else:
            db.add(VulnerabilityEvidence(
                vulnerability_id=existing.id,
                vulnerability_type_id=vtype.id,
                source_key=normalized_source,
                external_id=ext_alias,
                external_name=name[:500],
                severity=severity_value,
                confidence=confidence,
                affected_url=str(url or "")[:2048],
                location_key=loc_key,
                parameter_key=param_key,
                evidence=evidence,
                remediation=remediation,
                raw_metadata=metadata,
                evidence_hash=ev_hash,
                first_seen=now,
                last_seen=now,
                created_at=now,
                updated_at=now,
            ))
            evidence_items = list(existing.evidencias_fontes or [])
            evidence_items.append(payload)
            existing.evidencias_fontes = evidence_items[-100:]
            if not created:
                existing.ocorrencias = int(existing.ocorrencias or 1) + 1

        db.commit()
        return existing, created


def upsert_vulnerability(
    db: Session,
    scan: Scan,
    *,
    source: str,
    name: str,
    severity: str,
    url: str,
    description: str = "",
    evidence: str = "",
    remediation: str = "",
    impacto: str | None = None,
    cvss_score: str | None = None,
    cvss_metrics: str | None = None,
    external_id: str | int | None = None,
    cve_id: str | None = None,
    cwe_id: str | None = None,
    confidence: int | None = None,
    raw_metadata: dict | None = None,
    parameter_key: str | None = None,
    source_version: str | None = None,
) -> tuple[Vulnerabilidade, bool]:
    """Persist one visible row per canonical type, affected location and parameter."""
    last_error: Exception | None = None
    for attempt in range(4):
        try:
            return _persist_vulnerability_once(
                db,
                scan,
                source=source,
                name=name,
                severity=severity,
                url=url,
                description=description,
                evidence=evidence,
                remediation=remediation,
                impacto=impacto,
                cvss_score=cvss_score,
                cvss_metrics=cvss_metrics,
                external_id=external_id,
                cve_id=cve_id,
                cwe_id=cwe_id,
                confidence=confidence,
                raw_metadata=raw_metadata,
                parameter=parameter_key,
                source_version=source_version,
            )
        except IntegrityError:
            db.rollback()
            return _persist_vulnerability_once(
                db,
                scan,
                source=source,
                name=name,
                severity=severity,
                url=url,
                description=description,
                evidence=evidence,
                remediation=remediation,
                impacto=impacto,
                cvss_score=cvss_score,
                cvss_metrics=cvss_metrics,
                external_id=external_id,
                cve_id=cve_id,
                cwe_id=cwe_id,
                confidence=confidence,
                raw_metadata=raw_metadata,
                parameter=parameter_key,
                source_version=source_version,
            )
        except OperationalError as exc:
            if "database is locked" not in str(exc).lower() or attempt >= 3:
                raise
            last_error = exc
            db.rollback()
            time.sleep(0.25 * (attempt + 1))
    if last_error is not None:
        raise last_error
    raise RuntimeError("upsert_vulnerability failed without a captured error")


def unique_vulnerability_count(db: Session, scan_id: int) -> int:
    ensure_vulnerability_schema()
    return db.query(Vulnerabilidade).filter(Vulnerabilidade.scan_id == scan_id).count()


# === merged from services/catalog_importers.py ===
"""Offline catalog importers for the supported scan engines."""


import hashlib
import json
import os
import re
from datetime import datetime
from pathlib import Path
from typing import Iterable

from sqlalchemy.orm import Session

from app.core.config import get_settings
from app.models.vulnerability_catalog import VulnerabilityImportBatch, VulnerabilitySourceItem


OWASPR_SEED_ISSUES = (
    {
        "external_id": "seed:hsts-not-enforced",
        "name": "Strict transport security not enforced",
        "severity": "low",
        "description": "The target does not enforce HTTP Strict Transport Security.",
        "cwe_id": "CWE-319",
    },
    {
        "external_id": "seed:cleartext-transport",
        "name": "SSL/TLS not implemented",
        "severity": "medium",
        "description": "The target allows communication without transport encryption.",
        "cwe_id": "CWE-319",
    },
    {
        "external_id": "seed:open-redirection",
        "name": "Open redirection",
        "severity": "medium",
        "description": "A user-controllable URL can redirect visitors to an external location.",
        "cwe_id": "CWE-601",
    },
    {
        "external_id": "seed:frameable-response",
        "name": "Frameable response",
        "severity": "info",
        "description": "A response can be embedded in a frame.",
        "cwe_id": "CWE-1021",
    },
    {
        "external_id": "seed:content-security-policy",
        "name": "Content Security Policy not implemented",
        "severity": "info",
        "description": "The target does not return a Content Security Policy header.",
        "cwe_id": "CWE-693",
    },
    {
        "external_id": "seed:sql-injection",
        "name": "SQL injection",
        "severity": "high",
        "description": "User input appears to affect a database query.",
        "cwe_id": "CWE-89",
    },
    {
        "external_id": "seed:cross-site-scripting",
        "name": "Cross-site scripting",
        "severity": "medium",
        "description": "User input appears to be returned in executable client-side content.",
        "cwe_id": "CWE-79",
    },
    {
        "external_id": "seed:path-traversal",
        "name": "Path traversal",
        "severity": "high",
        "description": "User input appears to control file path resolution.",
        "cwe_id": "CWE-22",
    },
)


def _settings_paths() -> tuple[Path, Path]:
    settings = get_settings()
    return Path(settings.BASE_DIR), Path(settings.DATA_DIR)


def _sha256_file(path: Path) -> str:
    digest = hashlib.sha256()
    with path.open("rb") as handle:
        for chunk in iter(lambda: handle.read(1024 * 1024), b""):
            digest.update(chunk)
    return digest.hexdigest()


def _inventory_checksum(files: Iterable[Path]) -> str:
    digest = hashlib.sha256()
    for path in sorted(files, key=lambda item: str(item).lower()):
        try:
            stat = path.stat()
        except OSError:
            continue
        digest.update(str(path).encode("utf-8", errors="ignore"))
        digest.update(str(stat.st_size).encode("ascii"))
        digest.update(str(stat.st_mtime_ns).encode("ascii"))
    return digest.hexdigest()


def _source_item_count(db: Session, source_key: str, item_type: str | None = None) -> int:
    query = db.query(VulnerabilitySourceItem).filter(VulnerabilitySourceItem.source_key == source_key)
    if item_type:
        query = query.filter(VulnerabilitySourceItem.item_type == item_type)
    return query.count()


def _source_items_available_result(db: Session, source_key: str) -> dict | None:
    count = _source_item_count(db, source_key)
    if count <= 0:
        return None
    return {
        "source_key": source_key,
        "status": "database",
        "item_count": count,
        "checksum": "database",
    }


def _content_hash(text: str | None = None, blob: bytes | None = None) -> str:
    payload = blob if blob is not None else (text or "").encode("utf-8")
    return hashlib.sha256(payload).hexdigest()


def _upsert_source_item(
    db: Session,
    *,
    source_key: str,
    relative_path: str,
    item_type: str,
    external_id: str | None = None,
    name: str | None = None,
    severity: str | None = None,
    cve_id: str | None = None,
    cwe_id: str | None = None,
    tags=None,
    references=None,
    source_version: str | None = None,
    content_text: str | None = None,
    content_blob: bytes | None = None,
    content_encoding: str = "utf-8",
    raw_metadata: dict | None = None,
) -> VulnerabilitySourceItem:
    now = datetime.utcnow()
    normalized_path = str(relative_path).replace("\\", "/").lstrip("/")
    digest = _content_hash(content_text, content_blob)
    item = db.query(VulnerabilitySourceItem).filter(
        VulnerabilitySourceItem.source_key == source_key,
        VulnerabilitySourceItem.relative_path == normalized_path,
    ).first()
    if not item:
        item = VulnerabilitySourceItem(
            source_key=source_key,
            relative_path=normalized_path,
            created_at=now,
        )
        db.add(item)

    item.external_id = str(external_id)[:255] if external_id else None
    item.item_type = item_type
    item.name = str(name)[:500] if name else None
    item.severity = normalize_severity(severity) if severity else None
    item.cve_id = normalize_cve(cve_id)
    item.cwe_id = normalize_cwe(cwe_id)
    item.tags = tags if isinstance(tags, list) else ([tags] if tags else None)
    item.references = references if isinstance(references, list) else ([references] if references else None)
    item.source_version = source_version
    item.content_text = content_text
    item.content_blob = content_blob
    item.content_encoding = content_encoding
    item.content_hash = digest
    item.raw_metadata = raw_metadata
    item.updated_at = now
    db.flush()
    return item


def _store_source_file(
    db: Session,
    *,
    source_key: str,
    root: Path,
    path: Path,
    item_type: str,
    source_version: str,
    metadata: dict | None = None,
) -> tuple[str | None, bytes | None]:
    raw = path.read_bytes()
    text: str | None = None
    blob: bytes | None = None
    encoding = "utf-8"
    try:
        text = raw.decode("utf-8")
    except UnicodeDecodeError:
        blob = raw
        encoding = "binary"
    _upsert_source_item(
        db,
        source_key=source_key,
        relative_path=str(path.relative_to(root)),
        item_type=item_type,
        external_id=(metadata or {}).get("id"),
        name=(metadata or {}).get("name"),
        severity=(metadata or {}).get("severity"),
        cve_id=(metadata or {}).get("cve_id"),
        cwe_id=(metadata or {}).get("cwe_id"),
        tags=(metadata or {}).get("tags"),
        references=(metadata or {}).get("references"),
        source_version=source_version,
        content_text=text,
        content_blob=blob,
        content_encoding=encoding,
        raw_metadata=metadata,
    )
    return text, blob


def _batch_loaded(db: Session, source_key: str, checksum: str | None, status: str = "success") -> bool:
    if not checksum:
        return False
    return db.query(VulnerabilityImportBatch).filter(
        VulnerabilityImportBatch.source_key == source_key,
        VulnerabilityImportBatch.checksum == checksum,
        VulnerabilityImportBatch.status == status,
    ).first() is not None


def _record_batch(
    db: Session,
    *,
    source_key: str,
    source_path: str | None,
    source_version: str | None,
    checksum: str | None,
    item_count: int,
    status: str,
    errors: str | None = None,
) -> dict:
    now = datetime.utcnow()
    existing = None
    if checksum:
        existing = db.query(VulnerabilityImportBatch).filter(
            VulnerabilityImportBatch.source_key == source_key,
            VulnerabilityImportBatch.checksum == checksum,
            VulnerabilityImportBatch.status == status,
        ).first()
    if existing:
        return {
            "source_key": source_key,
            "status": "cached",
            "item_count": existing.item_count,
            "checksum": checksum,
        }

    db.add(VulnerabilityImportBatch(
        source_key=source_key,
        source_path=source_path,
        source_version=source_version,
        checksum=checksum,
        item_count=item_count,
        status=status,
        errors=errors,
        created_at=now,
        updated_at=now,
    ))
    db.commit()
    return {
        "source_key": source_key,
        "status": status,
        "item_count": item_count,
        "checksum": checksum,
        "errors": errors,
    }


def _candidate_owasp_checks_paths() -> list[Path]:
    settings = get_settings()
    base_dir, _ = _settings_paths()
    candidates = [
        base_dir / "Tools_bin" / "owasp" / "engine" / "ui" / "checks.json",
        base_dir / "Tools_bin" / "owasp" / "core" / "ui" / "checks.json",
        base_dir / "Tools_bin" / "owasp" / "ui" / "checks.json",
    ]
    launcher = settings.OWASP_LAUNCHER
    if launcher:
        launcher_path = Path(launcher)
        for root in [launcher_path.parent, *launcher_path.parents[:4]]:
            candidates.extend([
                root / "engine" / "ui" / "checks.json",
                root / "core" / "ui" / "checks.json",
                root / "ui" / "checks.json",
            ])

    for root in settings._external_scanner_roots():
        candidates.extend([
            root / "API" / "engine" / "ui" / "checks.json",
            root / "Dados1" / "core" / "ui" / "checks.json",
            root / "owasp" / "engine" / "ui" / "checks.json",
            root / "owasp" / "core" / "ui" / "checks.json",
        ])

    seen: set[str] = set()
    result: list[Path] = []
    for path in candidates:
        key = str(path).lower()
        if key not in seen and path.exists():
            seen.add(key)
            result.append(path)
    return result


def _iter_owasp_checks(node) -> Iterable[dict]:
    if isinstance(node, dict):
        key = str(node.get("key") or "")
        if key.endswith((".script", ".js")):
            yield node
        for value in node.values():
            if isinstance(value, (dict, list)):
                yield from _iter_owasp_checks(value)
    elif isinstance(node, list):
        for item in node:
            yield from _iter_owasp_checks(item)


def _owasp_severity(value) -> str:
    try:
        number = int(value or 0)
    except (TypeError, ValueError):
        return normalize_severity(value)
    return {4: "critical", 3: "high", 2: "medium", 1: "low", 0: "info"}.get(number, "info")


def import_owasp_checks(db: Session, source_path: str | None = None) -> dict:
    paths = [Path(source_path)] if source_path else _candidate_owasp_checks_paths()
    path = next((item for item in paths if item.exists()), None)
    if not path:
        database_result = _source_items_available_result(db, "owasp")
        if database_result:
            return database_result
        return _record_batch(
            db,
            source_key="owasp",
            source_path=source_path,
            source_version="offline-checks",
            checksum="missing:owasp-checks",
            item_count=0,
            status="skipped",
            errors="checks.json nao encontrado no pacote offline.",
        )

    checksum = _sha256_file(path)
    if _batch_loaded(db, "owasp", checksum) and _source_item_count(db, "owasp", "check") > 0:
        return {"source_key": "owasp", "status": "cached", "item_count": 0, "checksum": checksum}

    payload = json.loads(path.read_text(encoding="utf-8-sig"))
    checks = {str(item.get("key")): item for item in _iter_owasp_checks(payload) if item.get("key")}
    for item in checks.values():
        name = item.get("title") or item.get("name") or item.get("key") or "OWASP check"
        description = item.get("description") or item.get("details") or ""
        metadata = {
            "key": item.get("key"),
            "category": item.get("category"),
            "group": item.get("group"),
            "criticality": item.get("criticality"),
        }
        _upsert_source_item(
            db,
            source_key="owasp",
            relative_path=f"checks/{item.get('key')}.json",
            item_type="check",
            external_id=item.get("key"),
            name=name,
            severity=_owasp_severity(item.get("criticality")),
            cve_id=normalize_cve(name, description),
            cwe_id=normalize_cwe(name, description),
            source_version="checks.json",
            content_text=json.dumps(item, ensure_ascii=False, indent=2),
            raw_metadata=metadata,
        )
        resolve_vulnerability_type(
            db,
            source_key="owasp",
            external_id=item.get("key"),
            name=name,
            description=description,
            severity=_owasp_severity(item.get("criticality")),
            cve_id=normalize_cve(name, description),
            cwe_id=normalize_cwe(name, description),
            source_version="checks.json",
            raw_metadata=metadata,
        )
    db.commit()
    return _record_batch(
        db,
        source_key="owasp",
        source_path=str(path),
        source_version="checks.json",
        checksum=checksum,
        item_count=len(checks),
        status="success",
    )


def _candidate_nuclei_template_dirs() -> list[Path]:
    base_dir, data_dir = _settings_paths()
    env_path = os.getenv("NUCLEI_TEMPLATES_DIR")
    candidates = [
        Path(env_path).expanduser() if env_path else None,
        base_dir / "app" / "resources" / "catalog" / "nuclei" / "templates",
        base_dir / "catalog_sources" / "nuclei-templates",
        base_dir / "Tools_bin" / "nuclei-templates",
        data_dir / "catalog_sources" / "nuclei-templates",
    ]
    cached = best_cached_nuclei_template_dir(data_dir)
    if cached is not None:
        candidates.append(cached)
    return [path for path in candidates if path and path.exists() and path.is_dir()]


def best_cached_nuclei_template_dir(data_dir: Path | None = None) -> Path | None:
    """Return the largest previously exported Nuclei template cache, if any."""

    _, default_data_dir = _settings_paths()
    cache_root = Path(data_dir or default_data_dir) / "cache" / "nuclei-templates"
    if not cache_root.is_dir():
        return None

    best_dir: Path | None = None
    best_count = 0
    for child in cache_root.iterdir():
        if not child.is_dir():
            continue
        marker = child / ".vulnix-template-count"
        if not marker.exists():
            continue
        try:
            count = int(marker.read_text(encoding="utf-8").strip() or "0")
        except ValueError:
            continue
        if count > best_count:
            best_count = count
            best_dir = child
    return best_dir if best_count > 0 else None


def _first_value(value) -> str | None:
    if isinstance(value, list):
        return str(next((item for item in value if item), "") or "") or None
    if value:
        return str(value)
    return None


NUCLEI_CATALOG_PT_VERSION = "offline-pt-v1"
_NUCLEI_CATALOG_DIR = Path(__file__).resolve().parent / "resources" / "catalog" / "nuclei"
_NUCLEI_CURATED_PATH = _NUCLEI_CATALOG_DIR / "curated_narratives.json"


def nuclei_curated_narratives_path() -> Path:
    return _NUCLEI_CURATED_PATH


def load_nuclei_curated_narratives(path: Path | None = None) -> dict:
    """Lê ``curated_narratives.json`` (fonte editável offline das fichas PT)."""
    target = path or _NUCLEI_CURATED_PATH
    if not target.exists():
        return {"version": None, "count": 0, "profiles": []}
    payload = json.loads(target.read_text(encoding="utf-8"))
    if not isinstance(payload, dict):
        return {"version": None, "count": 0, "profiles": []}
    profiles = payload.get("profiles")
    if not isinstance(profiles, list):
        profiles = []
    return {
        "version": payload.get("version"),
        "count": int(payload.get("count") or len(profiles)),
        "profiles": profiles,
    }


def upsert_nuclei_catalog_type(
    db: Session,
    *,
    template_id: str,
    name: str | None = None,
    description: str | None = None,
    impact: str | None = None,
    remediation: str | None = None,
    severity: str | None = None,
    cve_id: str | None = None,
    cwe_id: str | None = None,
    cvss_score: str | None = None,
    cvss_metrics: str | None = None,
    raw_metadata: dict | None = None,
):
    """Grava ficha PT do template Nuclei em vulnerability_types (origem=catalog)."""

    tid = str(template_id or "").strip()
    if not tid:
        raise ValueError("template_id obrigatorio")

    narrative = build_nuclei_pt_narrative(
        template_id=tid,
        name=name or tid,
        description=description or "",
        impact=impact or "",
        remediation=remediation or "",
        severity=severity or "info",
        cve_id=cve_id,
        cwe_id=cwe_id,
    )
    item = ensure_vulnerability_type(
        db,
        canonical_key=f"nuclei:{tid.lower()}",
        name=narrative["nome"],
        category="nuclei",
        scope="endpoint",
        severity=normalize_severity(severity),
        cve_id=normalize_cve(cve_id),
        cwe_id=normalize_cwe(cwe_id),
        description=narrative["descricao"],
        impacto=narrative["impacto"],
        remediation=narrative["remediacao"],
        cvss_score=cvss_score,
        cvss_metrics=cvss_metrics,
        origin="catalog",
    )
    upsert_vulnerability_alias(
        db,
        vulnerability_type=item,
        source_key="nuclei",
        external_id=tid,
        external_name=narrative["nome"],
        source_version=NUCLEI_CATALOG_PT_VERSION,
        raw_metadata=raw_metadata,
    )
    upsert_vulnerability_alias(
        db,
        vulnerability_type=item,
        source_key="nuclei",
        external_id=None,
        external_name=narrative["nome"],
        source_version=NUCLEI_CATALOG_PT_VERSION,
        raw_metadata=raw_metadata,
    )
    return item


def apply_nuclei_curated_profile(db: Session, profile: dict):
    """Aplica ficha já pronta do JSON curado (sem remontar via build_nuclei_pt_narrative)."""
    if not isinstance(profile, dict):
        raise ValueError("profile invalido")
    tid = str(profile.get("template_id") or "").strip()
    if not tid:
        raise ValueError("template_id obrigatorio")

    name = str(profile.get("nome") or tid).strip() or tid
    item = ensure_vulnerability_type(
        db,
        canonical_key=str(profile.get("canonical_key") or f"nuclei:{tid.lower()}").strip(),
        name=name,
        category=str(profile.get("categoria") or "nuclei"),
        scope=str(profile.get("escopo") or "endpoint"),
        severity=normalize_severity(profile.get("severidade") or "info"),
        cve_id=normalize_cve(profile.get("cve_id")),
        cwe_id=normalize_cwe(profile.get("cwe_id")),
        description=str(profile.get("descricao") or ""),
        impacto=str(profile.get("impacto") or ""),
        remediation=str(profile.get("remediacao") or ""),
        cvss_score=profile.get("cvss_score"),
        cvss_metrics=profile.get("cvss_metrics"),
        origin="catalog",
    )
    upsert_vulnerability_alias(
        db,
        vulnerability_type=item,
        source_key="nuclei",
        external_id=tid,
        external_name=name,
        source_version=NUCLEI_CATALOG_PT_VERSION,
        raw_metadata={"from_curated_json": True, "template_id": tid},
    )
    return item


def import_nuclei_curated_narratives(db: Session, path: Path | None = None, *, force: bool = False) -> int:
    """Importa ``curated_narratives.json`` → ``vulnerability_types`` (sobrescreve narrativas)."""
    target = path or _NUCLEI_CURATED_PATH
    if not target.exists():
        return 0
    checksum = f"{target.stat().st_mtime_ns}:{target.stat().st_size}"
    if not force and _batch_loaded(db, "nuclei-curated-json", checksum):
        return 0

    payload = load_nuclei_curated_narratives(target)
    imported = 0
    for profile in payload.get("profiles") or []:
        try:
            apply_nuclei_curated_profile(db, profile)
            imported += 1
        except Exception:
            continue
    if imported:
        db.commit()
    _record_batch(
        db,
        source_key="nuclei-curated-json",
        source_path=str(target),
        source_version=str(payload.get("version") or NUCLEI_CATALOG_PT_VERSION),
        checksum=checksum,
        item_count=imported,
        status="success",
    )
    return imported


def seed_nuclei_catalog_types(db: Session) -> int:
    """Garante fichas PT: seed YAML se faltarem + JSON curado (sempre sobrescreve)."""
    existing = (
        db.query(VulnerabilityType)
        .filter(VulnerabilityType.canonical_key.like("nuclei:%"))
        .count()
    )
    seeded = 0
    if existing < 500:
        rows = (
            db.query(VulnerabilitySourceItem)
            .filter(
                VulnerabilitySourceItem.source_key == "nuclei",
                VulnerabilitySourceItem.item_type == "template",
                VulnerabilitySourceItem.external_id.isnot(None),
            )
            .all()
        )
        for row in rows:
            meta = row.raw_metadata if isinstance(row.raw_metadata, dict) else {}
            try:
                upsert_nuclei_catalog_type(
                    db,
                    template_id=str(row.external_id),
                    name=row.name or meta.get("name") or row.external_id,
                    description=str(meta.get("description") or ""),
                    impact=str(meta.get("impact") or ""),
                    remediation=str(meta.get("remediation") or ""),
                    severity=row.severity or meta.get("severity") or "info",
                    cve_id=row.cve_id or meta.get("cve_id"),
                    cwe_id=row.cwe_id or meta.get("cwe_id"),
                    cvss_score=meta.get("cvss_score"),
                    cvss_metrics=meta.get("cvss_metrics"),
                    raw_metadata=meta or {"id": row.external_id, "name": row.name},
                )
                seeded += 1
            except Exception:
                continue
        if seeded:
            db.commit()
    # JSON curado sobrescreve (mesmo padrão do Nmap curated_profiles.json).
    curated = import_nuclei_curated_narratives(db)
    return seeded + curated


def import_nuclei_templates(db: Session, source_path: str | None = None) -> dict:
    dirs = [Path(source_path)] if source_path else _candidate_nuclei_template_dirs()
    root = next((item for item in dirs if item.exists() and item.is_dir()), None)
    if not root:
        database_result = _source_items_available_result(db, "nuclei")
        if database_result:
            types_seeded = seed_nuclei_catalog_types(db)
            return {**database_result, "types_seeded": types_seeded}
        return _record_batch(
            db,
            source_key="nuclei",
            source_path=source_path,
            source_version=NUCLEI_CATALOG_PT_VERSION,
            checksum="missing:nuclei-templates",
            item_count=0,
            status="skipped",
            errors="Snapshot nuclei-templates nao encontrado no pacote offline.",
        )

    all_files = [path for path in root.rglob("*") if path.is_file()]
    files = [path for path in all_files if path.suffix.lower() in {".yaml", ".yml"}]
    checksum = _inventory_checksum(all_files)
    if _batch_loaded(db, "nuclei", checksum) and _source_item_count(db, "nuclei", "template") > 0:
        types_seeded = seed_nuclei_catalog_types(db)
        return {
            "source_key": "nuclei",
            "status": "cached",
            "item_count": 0,
            "checksum": checksum,
            "types_seeded": types_seeded,
        }

    try:
        import yaml
    except ImportError:
        return _record_batch(
            db,
            source_key="nuclei",
            source_path=str(root),
            source_version=NUCLEI_CATALOG_PT_VERSION,
            checksum=checksum,
            item_count=0,
            status="failed",
            errors="PyYAML nao instalado.",
        )

    imported = 0
    errors: list[str] = []
    yaml_paths = {str(path.resolve()).lower() for path in files}
    for path in all_files:
        if str(path.resolve()).lower() in yaml_paths:
            continue
        try:
            _store_source_file(
                db,
                source_key="nuclei",
                root=root,
                path=path,
                item_type="asset",
                source_version=NUCLEI_CATALOG_PT_VERSION,
            )
        except Exception as exc:
            if len(errors) < 20:
                errors.append(f"{path.name}: {exc}")

    for path in files:
        try:
            text = path.read_text(encoding="utf-8", errors="ignore")
            payload = yaml.safe_load(text) or {}
        except Exception as exc:
            if len(errors) < 20:
                errors.append(f"{path.name}: {exc}")
            continue
        if not isinstance(payload, dict) or not payload.get("id"):
            try:
                _store_source_file(
                    db,
                    source_key="nuclei",
                    root=root,
                    path=path,
                    item_type="asset",
                    source_version=NUCLEI_CATALOG_PT_VERSION,
                )
            except Exception:
                pass
            continue

        info = payload.get("info") if isinstance(payload.get("info"), dict) else {}
        classification = info.get("classification") if isinstance(info.get("classification"), dict) else {}
        name = info.get("name") or payload.get("id")
        description = info.get("description") or ""
        metadata = {
            "id": payload.get("id"),
            "name": name,
            "description": description,
            "impact": info.get("impact") or "",
            "remediation": info.get("remediation") or "",
            "severity": normalize_severity(info.get("severity")),
            "tags": info.get("tags"),
            "references": info.get("reference"),
            "cve_id": _first_value(classification.get("cve-id")),
            "cwe_id": _first_value(classification.get("cwe-id")),
            "cvss_score": _first_value(classification.get("cvss-score")),
            "cvss_metrics": _first_value(classification.get("cvss-metrics")),
            "template_path": str(path.relative_to(root)),
        }
        _upsert_source_item(
            db,
            source_key="nuclei",
            relative_path=str(path.relative_to(root)),
            item_type="template",
            external_id=payload.get("id"),
            name=name,
            severity=metadata["severity"],
            cve_id=metadata["cve_id"],
            cwe_id=metadata["cwe_id"],
            tags=metadata["tags"],
            references=metadata["references"],
            source_version=NUCLEI_CATALOG_PT_VERSION,
            content_text=text,
            raw_metadata=metadata,
        )
        upsert_nuclei_catalog_type(
            db,
            template_id=str(payload.get("id")),
            name=name,
            description=description,
            impact=info.get("impact") or "",
            remediation=info.get("remediation") or "",
            severity=normalize_severity(info.get("severity")),
            cve_id=_first_value(classification.get("cve-id")),
            cwe_id=_first_value(classification.get("cwe-id")),
            cvss_score=_first_value(classification.get("cvss-score")),
            cvss_metrics=_first_value(classification.get("cvss-metrics")),
            raw_metadata=metadata,
        )
        imported += 1

    db.commit()
    types_seeded = seed_nuclei_catalog_types(db)
    result = _record_batch(
        db,
        source_key="nuclei",
        source_path=str(root),
        source_version=NUCLEI_CATALOG_PT_VERSION,
        checksum=checksum,
        item_count=imported,
        status="success" if not errors else "partial",
        errors="\n".join(errors) if errors else None,
    )
    result["types_seeded"] = types_seeded
    return result


def _candidate_owaspr_catalog_files() -> list[Path]:
    base_dir, data_dir = _settings_paths()
    roots = [
        base_dir / "catalog_sources" / "owaspr",
        base_dir / "Tools_bin" / "owaspr" / "catalog",
        data_dir / "catalog_sources" / "owaspr",
    ]
    files: list[Path] = []
    for root in roots:
        if root.exists() and root.is_dir():
            files.extend(path for path in root.rglob("*") if path.suffix.lower() in {".json", ".html", ".htm"})
    unique: list[Path] = []
    seen: set[str] = set()
    for path in files:
        key = str(path.resolve()).lower()
        if key not in seen:
            seen.add(key)
            unique.append(path)
    return unique


def _issue_dicts_from_json(payload) -> Iterable[dict]:
    if isinstance(payload, list):
        for item in payload:
            if isinstance(item, dict):
                yield item
        return
    if not isinstance(payload, dict):
        return
    for key in ("issues", "issue_types", "vulnerabilities", "issue_events"):
        value = payload.get(key)
        if isinstance(value, list):
            for item in value:
                if isinstance(item, dict):
                    yield item.get("issue") if isinstance(item.get("issue"), dict) else item


def _issue_dicts_from_html(text: str) -> Iterable[dict]:
    heading_pattern = re.compile(r"<h[23][^>]*>(.*?)</h[23]>", flags=re.I | re.S)
    for match in heading_pattern.finditer(text):
        name = re.sub(r"<[^>]+>", "", match.group(1))
        name = re.sub(r"\s+", " ", name).strip()
        if name and len(name) <= 180:
            yield {"name": name, "external_id": None, "source": "html"}


def _import_owaspr_issue(db: Session, issue: dict, source_version: str) -> bool:
    name = (
        issue.get("name")
        or issue.get("issue_name")
        or issue.get("title")
        or issue.get("issueBackground")
        or ""
    )
    if not name:
        return False
    description = (
        issue.get("description")
        or issue.get("issue_background")
        or issue.get("issueBackground")
        or ""
    )
    remediation = (
        issue.get("remediation")
        or issue.get("remediation_background")
        or issue.get("remediationBackground")
        or ""
    )
    impacto = (
        issue.get("issue_background_detail")
        or issue.get("issueBackgroundDetail")
        or issue.get("impact")
        or ""
    )
    external_id = (
        issue.get("external_id")
        or issue.get("type")
        or issue.get("issue_type")
        or issue.get("issueType")
        or issue.get("id")
    )
    resolve_vulnerability_type(
        db,
        source_key="owaspr",
        external_id=external_id,
        name=name,
        description=description,
        severity=normalize_severity(issue.get("severity")),
        cve_id=normalize_cve(name, description),
        cwe_id=normalize_cwe(issue.get("cwe_id"), issue.get("cwe"), name, description),
        impacto=impacto,
        remediation=remediation,
        source_version=source_version,
        raw_metadata=issue,
    )
    return True


def import_owaspr_sources(db: Session) -> dict:
    checksum_seed = hashlib.sha256(json.dumps(OWASPR_SEED_ISSUES, sort_keys=True).encode("utf-8")).hexdigest()
    imported = 0
    if (
        not _batch_loaded(db, "owaspr", checksum_seed)
        or _source_item_count(db, "owaspr", "seed") < len(OWASPR_SEED_ISSUES)
    ):
        for issue in OWASPR_SEED_ISSUES:
            _upsert_source_item(
                db,
                source_key="owaspr",
                relative_path=f"seed/{issue['external_id']}.json",
                item_type="seed",
                external_id=issue.get("external_id"),
                name=issue.get("name"),
                severity=issue.get("severity"),
                cwe_id=issue.get("cwe_id"),
                source_version="offline-seed",
                content_text=json.dumps(issue, ensure_ascii=False, indent=2),
                raw_metadata=issue,
            )
            imported += int(_import_owaspr_issue(db, issue, "offline-seed"))
        db.commit()
        _record_batch(
            db,
            source_key="owaspr",
            source_path="embedded-seed",
            source_version="offline-seed",
            checksum=checksum_seed,
            item_count=imported,
            status="success",
        )

    files = _candidate_owaspr_catalog_files()
    if not files:
        database_result = _source_items_available_result(db, "owaspr")
        if database_result:
            return database_result
        return {"source_key": "owaspr", "status": "success", "item_count": imported, "checksum": checksum_seed}

    checksum = _inventory_checksum(files)
    if _batch_loaded(db, "owaspr", checksum) and _source_item_count(db, "owaspr", "issue") > 0:
        return {"source_key": "owaspr", "status": "cached", "item_count": 0, "checksum": checksum}

    file_imported = 0
    errors: list[str] = []
    for path in files:
        try:
            text = path.read_text(encoding="utf-8", errors="ignore")
            _upsert_source_item(
                db,
                source_key="owaspr",
                relative_path=str(path.name),
                item_type="snapshot",
                source_version="offline-source",
                content_text=text,
                raw_metadata={"path": str(path)},
            )
            if path.suffix.lower() == ".json":
                payload = json.loads(text)
                issues = _issue_dicts_from_json(payload)
            else:
                issues = _issue_dicts_from_html(text)
            for issue in issues:
                issue_external_id = (
                    issue.get("external_id")
                    or issue.get("type")
                    or issue.get("issue_type")
                    or issue.get("issueType")
                    or issue.get("id")
                    or issue.get("name")
                )
                _upsert_source_item(
                    db,
                    source_key="owaspr",
                    relative_path=f"issues/{issue_external_id}.json",
                    item_type="issue",
                    external_id=issue_external_id,
                    name=issue.get("name") or issue.get("title"),
                    severity=issue.get("severity"),
                    cve_id=normalize_cve(issue.get("cve_id"), issue.get("name")),
                    cwe_id=normalize_cwe(issue.get("cwe_id"), issue.get("cwe"), issue.get("name")),
                    source_version="offline-source",
                    content_text=json.dumps(issue, ensure_ascii=False, indent=2),
                    raw_metadata=issue,
                )
                file_imported += int(_import_owaspr_issue(db, issue, "offline-source"))
        except Exception as exc:
            if len(errors) < 20:
                errors.append(f"{path.name}: {exc}")

    db.commit()
    return _record_batch(
        db,
        source_key="owaspr",
        source_path=";".join(str(path) for path in files[:5]),
        source_version="offline-source",
        checksum=checksum,
        item_count=file_imported,
        status="success" if not errors else "partial",
        errors="\n".join(errors) if errors else None,
    )


def offline_catalog_is_ready(db: Session) -> bool:
    """Fast check used to skip heavy imports when SQLite already has the offline catalog."""
    if _source_item_count(db, "nuclei", "template") <= 0:
        return False
    if _source_item_count(db, "owasp") <= 0:
        return False
    if _source_item_count(db, "owaspr") <= 0:
        return False


    return network_service_catalog_is_ready(db)


def prepare_offline_vulnerability_catalog(db: Session) -> dict:

    # Nmap catalog is independent and must stay complete even if vuln sources are cached.
    network_count = import_network_service_catalog(db, include_nmap_services=True)

    if offline_catalog_is_ready(db):
        nuclei_types = seed_nuclei_catalog_types(db)
        curated_count = len(load_nuclei_curated_narratives().get("profiles") or [])
        return {
            "status": "cached",
            "skipped": True,
            "owasp": {"status": "cached"},
            "nuclei": {
                "status": "cached",
                "types_seeded": nuclei_types,
                "curated_json": curated_count,
                "curated_path": str(nuclei_curated_narratives_path()),
            },
            "owaspr": {"status": "cached"},
            "network_services": network_count,
        }

    seed_catalog(db)
    return {
        "owasp": import_owasp_checks(db),
        "nuclei": import_nuclei_templates(db),
        "owaspr": import_owaspr_sources(db),
        "network_services": network_count,
    }


# === merged from services/catalog_runtime.py ===
"""Background preparation of the offline vulnerability catalog."""


import logging
import threading
import time
from typing import Literal

from sqlalchemy.exc import OperationalError

from app.core.database import SessionLocal
from app.core.schema import ensure_vulnerability_schema

logger = logging.getLogger(__name__)

CatalogState = Literal["idle", "running", "ready", "failed", "skipped"]

_catalog_lock = threading.Lock()
_catalog_thread: threading.Thread | None = None
_catalog_state: CatalogState = "idle"
_catalog_error: str | None = None
_catalog_started_at: float | None = None
_catalog_finished_at: float | None = None


def catalog_runtime_status() -> dict:
    with _catalog_lock:
        return {
            "state": _catalog_state,
            "error": _catalog_error,
            "started_at": _catalog_started_at,
            "finished_at": _catalog_finished_at,
        }


def _set_catalog_state(state: CatalogState, error: str | None = None) -> None:
    global _catalog_state, _catalog_error, _catalog_finished_at
    with _catalog_lock:
        _catalog_state = state
        _catalog_error = error
        if state in ("ready", "failed", "skipped"):
            _catalog_finished_at = time.time()


def _run_catalog_preparation() -> None:

    ensure_vulnerability_schema()

    # Give the desktop shell a moment to finish login/migrations before heavy writes.
    time.sleep(2)

    for attempt in range(8):
        db = SessionLocal()
        try:
            result = prepare_offline_vulnerability_catalog(db)
            if result.get("skipped"):
                _set_catalog_state("skipped")
            else:
                _set_catalog_state("ready")
            logger.info("Catalog preparation finished: %s", result)
            return
        except OperationalError as exc:
            db.rollback()
            message = str(exc).lower()
            if "database is locked" not in message and "locked" not in message:
                _set_catalog_state("failed", str(exc))
                logger.exception("Catalog preparation failed")
                return
            wait_seconds = min(30, 2 ** attempt)
            logger.warning(
                "Catalog preparation blocked by SQLite lock (attempt %s/8); retrying in %ss",
                attempt + 1,
                wait_seconds,
            )
            time.sleep(wait_seconds)
        except Exception as exc:
            db.rollback()
            _set_catalog_state("failed", str(exc))
            logger.exception("Catalog preparation failed")
            return
        finally:
            db.close()

    _set_catalog_state("failed", "SQLite permaneceu bloqueado apos varias tentativas")


def start_catalog_preparation_async() -> None:
    """Start catalog import in a daemon thread so /health is available immediately."""
    global _catalog_thread, _catalog_started_at, _catalog_state

    with _catalog_lock:
        if _catalog_state in ("running", "ready", "skipped"):
            return
        if _catalog_thread is not None and _catalog_thread.is_alive():
            return

        _catalog_started_at = time.time()
        _catalog_thread = threading.Thread(
            target=_run_catalog_preparation,
            name="vulnix-catalog-prepare",
            daemon=True,
        )
        _catalog_thread.start()
        _catalog_state = "running"
