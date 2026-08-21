"""Modelos Pydantic da API (pedidos/respostas de descoberta)."""

from pydantic import BaseModel
from typing import Optional


class DiscoveryScanRequest(BaseModel):
    domain: str
    use_subfinder: bool = False
    targets: list[str] = []  # specific targets to scan (from subfinder selection)
    timing_template: Optional[str] = "T4"
    ports_range: Optional[str] = "top1000"


class SubfinderRequest(BaseModel):
    domain: str


class HostInfo(BaseModel):
    ip: str = ""
    hostname: str = ""
    country: str = ""
    country_code: str = ""
    city: str = ""
    region: str = ""
    asn: str = ""
    isp: str = ""
    org: str = ""
    os_name: str = ""
    is_cdn: bool = False
    cdn_name: str = ""
    ip_range: str = ""
    timezone: str = ""
    zip: str = ""
    lat: float = 0.0
    lon: float = 0.0



class DiscoveredPort(BaseModel):
    host: str
    ip: str
    port: str
    protocol: str
    service: str
    service_detail: str
    os_name: str = ""
    host_info: Optional[HostInfo] = None


# ==============================================================================
#
