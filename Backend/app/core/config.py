"""Configuracao do backend (Settings, paths, Tools_bin)."""

# Documentacao leiga: documentacao-leiga/backend/05_CONFIG.md
from functools import lru_cache
import os
import sys
from pathlib import Path

from pydantic import field_validator
from pydantic_settings import BaseSettings


def _bundle_dir() -> Path:
    """Pasta base somente-leitura (Backend em dev; pasta do .exe empacotado)."""
    if getattr(sys, "frozen", False):
        meipass = getattr(sys, "_MEIPASS", None)
        exe_dir = Path(sys.executable).resolve().parent
        if meipass and Path(meipass) != exe_dir:
            return Path(meipass)
        return exe_dir
    return Path(__file__).resolve().parent.parent.parent


def _data_dir() -> Path:
    """Pasta gravavel (Backend/var em dev; ao lado do .exe se empacotado)."""
    env_data_dir = os.getenv("VULNIX_DATA_DIR")
    if env_data_dir:
        return Path(env_data_dir).expanduser().resolve()
    if getattr(sys, "frozen", False):
        return Path(sys.executable).resolve().parent
    return _bundle_dir() / "var"


class Settings(BaseSettings):
    # Paths
    BASE_DIR: str = str(_bundle_dir())
    DATA_DIR: str = str(_data_dir())
    DB_PATH: str = "vulnix.db"
    API_PORT: int = 8001

    # Assistente: chave/modelo via env (.env / assistant.env). Vazio = extras usa API_KEYS_LIST.
    GEMINI_API_KEY: str = ""
    GEMINI_MODEL: str = ""

    @field_validator("GEMINI_API_KEY", mode="before")
    @classmethod
    def _normalize_gemini_api_key(cls, value: object) -> str:
        if value is None:
            return ""
        return str(value).strip()

    @field_validator("GEMINI_MODEL", mode="before")
    @classmethod
    def _normalize_gemini_model(cls, value: object) -> str:
        if value is None:
            return ""
        return str(value).strip()

    # Overrides opcionais de binarios (vazio = Tools_bin empacotado)
    NMAP_PATH: str = "nmap"
    NUCLEI_EXECUTABLE_PATH: str = ""
    SUBFINDER_EXECUTABLE_PATH: str = ""
    SCANNER_TOOLS_DIR: str = ""

    NUCLEI_RATE_LIMIT: int = 20
    NUCLEI_CONCURRENCY: int = 5
    NUCLEI_BULK_SIZE: int = 5
    NUCLEI_TIMEOUT_SECONDS: int = 6
    # Full runs serialize CVE checks with the web audit; keep enough time for
    # the offline catalog without marking a healthy engine as failed early.
    NUCLEI_SCAN_TIMEOUT_SECONDS: int = 1800
    NUCLEI_SEVERITIES: str = "critical,high,medium,low"
    NUCLEI_EXCLUDE_PATH_PREFIXES: str = "cloud/,dns/,network/,file/,headless/"

    # Auditoria web: Burp Suite Professional REST API em loopback.
    # O caminho externo só é usado quando explicitamente configurado pelo
    # instalador/dev runner; builds empacotados procuram o binário em Tools_bin.
    BURP_API_URL: str = "http://127.0.0.1:1337"
    BURP_API_KEY: str = ""
    BURP_PORT: int = 1337
    BURP_EXECUTABLE_PATH: str = ""
    BURP_CLI_PATH: str = ""
    BURP_API_INSECURE_MODE: bool = True
    BURP_START_TIMEOUT_SECONDS: int = 180
    BURP_SCAN_TIMEOUT_SECONDS: int = 3600
    BURP_POLL_SECONDS: int = 5
    BURP_WARM_START: bool = True

    # Compatibilidade de configuração histórica. O fluxo web não usa mais
    # o launcher antigo; estes campos ficam apenas para não quebrar .envs.
    OWASPR_API_URL: str = "http://127.0.0.1:1337"
    OWASPR_API_KEY: str = "vulnix_api_key_123"
    OWASPR_PORT: int = 1337
    OWASPR_LAUNCHER_PATH: str = ""
    OWASPR_START_TIMEOUT_SECONDS: int = 120
    OWASPR_SCAN_TIMEOUT_SECONDS: int = 3600
    OWASPR_POLL_SECONDS: int = 5
    OWASPR_WARM_START: bool = True

    OWASP_API_URL: str = "https://127.0.0.1:3443"
    OWASP_API_KEY: str = ""
    OWASP_HOST: str = "127.0.0.1"
    OWASP_PORT: int = 3443
    OWASP_LAUNCHER_PATH: str = ""
    OWASP_EMAIL: str = ""
    OWASP_PASSWORD: str = ""
    OWASP_PASSWORD_HASH: str = ""
    OWASP_PROFILE: str = "full"
    OWASP_POLL_SECONDS: int = 10
    OWASP_START_TIMEOUT_SECONDS: int = 120
    OWASP_SCAN_TIMEOUT_SECONDS: int = 7200

    def _tools_bin(self, *parts: str) -> Path:
        return Path(self.BASE_DIR) / "Tools_bin" / Path(*parts)

    def _tools_bin_exe(self, *relative_parts: str) -> str | None:
        """Primeiro executavel existente em Tools_bin (e ao lado do .exe se frozen)."""
        names = list(relative_parts)
        candidates: list[Path] = []
        if getattr(sys, "frozen", False):
            candidates.append(Path(sys.executable).resolve().parent / "Tools_bin" / Path(*names))
        candidates.append(self._tools_bin(*names))
        for candidate in candidates:
            if candidate.is_file():
                return str(candidate)
        return None

    @property
    def NMAP_EXECUTABLE(self) -> str:
        if sys.platform == "win32":
            found = self._tools_bin_exe("nmap", "nmap.exe")
            if found:
                return found
        return self.NMAP_PATH

    @property
    def NMAP_DIR(self) -> str | None:
        """Diretorio do nmap.exe (cwd do subprocess para achar DLLs)."""
        exe = self.NMAP_EXECUTABLE
        if exe and exe != "nmap" and os.path.isfile(exe):
            return os.path.dirname(exe)
        return None

    @property
    def NPCAP_AVAILABLE(self) -> bool:
        """Npcap.dll disponivel (arquivo; sem WinDLL)."""
        nmap_dir = self.NMAP_DIR
        if nmap_dir and os.path.exists(os.path.join(nmap_dir, "wpcap.dll")):
            return True
        sys32 = os.path.join(os.environ.get("SystemRoot", r"C:\Windows"), "System32")
        syswow64 = os.path.join(os.environ.get("SystemRoot", r"C:\Windows"), "SysWOW64")
        for base in (syswow64, sys32):
            if os.path.exists(os.path.join(base, "Npcap", "wpcap.dll")):
                return True
            if os.path.exists(os.path.join(base, "wpcap.dll")):
                return True
        return False

    @property
    def SUBFINDER_EXECUTABLE(self) -> str:
        if self.SUBFINDER_EXECUTABLE_PATH.strip():
            return str(Path(self.SUBFINDER_EXECUTABLE_PATH).expanduser())
        if sys.platform == "win32":
            found = self._tools_bin_exe("subfinder", "subfinder.exe")
            if found:
                return found
        return "subfinder"

    @property
    def NUCLEI_EXECUTABLE(self) -> str:
        if self.NUCLEI_EXECUTABLE_PATH.strip():
            return str(Path(self.NUCLEI_EXECUTABLE_PATH).expanduser())
        if sys.platform == "win32":
            found = self._tools_bin_exe("nuclei", "nuclei.exe")
            if found:
                return found
        return "nuclei"

    @property
    def BURP_LAUNCHER(self) -> str | None:
        """Executável explicitamente escolhido para iniciar o runtime web."""
        if self.BURP_EXECUTABLE_PATH.strip():
            candidate = self._resolve_launcher_path(self.BURP_EXECUTABLE_PATH)
            if candidate.is_file():
                return str(candidate)

        bundled = self._tools_bin_exe("burp", "BurpSuiteAPI.exe")
        return bundled

    @property
    def BURP_CLI(self) -> str | None:
        """CLI já extraído ou empacotado, quando disponível."""
        if self.BURP_CLI_PATH.strip():
            candidate = self._resolve_launcher_path(self.BURP_CLI_PATH)
            if candidate.is_file():
                return str(candidate)

        return self._tools_bin_exe("burp", "BurpSuiteCLI.exe")

    def _resolve_launcher_path(self, value: str) -> Path:
        path = Path(value).expanduser()
        if not path.is_absolute():
            path = Path(self.BASE_DIR) / path
        return path

    def _external_scanner_roots(self) -> list[Path]:
        """Raizes extras so via SCANNER_TOOLS_DIR (sem pastas de Desktop de desenvolvedor)."""
        if not self.SCANNER_TOOLS_DIR.strip():
            return []
        root = Path(self.SCANNER_TOOLS_DIR).expanduser()
        return [root.resolve() if root.exists() else root]

    def _find_launcher_in_dir(self, search_dir: Path, markers: tuple[str, ...]) -> str | None:
        if not search_dir.is_dir():
            return None
        candidates: list[Path] = []
        for candidate in search_dir.rglob("*.py"):
            candidates.append(candidate)
        for candidate in sorted(candidates, key=lambda item: (len(item.parts), str(item).lower())):
            try:
                text = candidate.read_text(encoding="utf-8", errors="ignore")
            except OSError:
                continue
            if all(marker in text for marker in markers):
                return str(candidate)
        return None

    @property
    def OWASPR_LAUNCHER(self) -> str | None:
        if self.OWASPR_LAUNCHER_PATH:
            candidate = self._resolve_launcher_path(self.OWASPR_LAUNCHER_PATH)
            if candidate.exists():
                return str(candidate)

        bundled_dir = self._tools_bin("owaspr")
        bundled_launcher = bundled_dir / "owaspr_start_portable.py"
        if bundled_launcher.is_file():
            try:
                text = bundled_launcher.read_text(encoding="utf-8", errors="ignore")
            except OSError:
                text = ""
            if "API_PORT" in text and "1337" in text:
                return str(bundled_launcher)

        found = self._find_launcher_in_dir(bundled_dir, ("API_PORT", "1337"))
        if found:
            return found

        for root in self._external_scanner_roots():
            found = self._find_launcher_in_dir(root, ("API_PORT", "1337"))
            if found:
                return found
        return None

    @property
    def OWASP_LAUNCHER(self) -> str | None:
        if self.OWASP_LAUNCHER_PATH:
            candidate = self._resolve_launcher_path(self.OWASP_LAUNCHER_PATH)
            if candidate.exists():
                return str(candidate)

        bundled_launcher = self._tools_bin("owasp", "acx.py")
        if bundled_launcher.is_file():
            try:
                text = bundled_launcher.read_text(encoding="utf-8", errors="ignore")
            except OSError:
                text = ""
            if "do_start" in text and "3443" in text:
                return str(bundled_launcher)

        found = self._find_launcher_in_dir(self._tools_bin("owasp"), ("do_start", "3443"))
        if found:
            return found

        for root in self._external_scanner_roots():
            found = self._find_launcher_in_dir(root, ("do_start", "3443"))
            if found:
                return found
        return None

    @property
    def DATABASE_URL(self) -> str:
        db_path = Path(self.DB_PATH)
        if not db_path.is_absolute():
            db_path = Path(self.DATA_DIR) / db_path
        db_path.parent.mkdir(parents=True, exist_ok=True)
        return f"sqlite:///{db_path.as_posix()}"

    @property
    def DB_NAME(self) -> str:
        return Path(self.DB_PATH).name

    class Config:
        env_file = (
            str(_bundle_dir() / ".env"),
            str(_bundle_dir() / "assistant.env"),
        )
        env_file_encoding = "utf-8-sig"
        extra = "ignore"


@lru_cache
def get_settings():
    return Settings()
