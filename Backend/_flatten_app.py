# -*- coding: utf-8 -*-
"""Collapse Backend/app into flat modules per restructure plan."""
from __future__ import annotations

import re
import shutil
from pathlib import Path

APP = Path(__file__).resolve().parent / "app"

# Same-file import prefixes (matched as `from <prefix> import ...` including multiline).
CORE_SELF = [
    r"app\.core\.config",
    r"app\.core\.database",
    r"app\.core\.schema",
    r"app\.models\.\w+",
]
CATALOG_SELF = [
    r"app\.services\.vulnerability_catalog",
    r"app\.services\.network_service_catalog",
    r"app\.services\.catalog_importers",
    r"app\.services\.catalog_runtime",
    r"app\.services\.nuclei\.catalog_pt",
]
SCANNERS_SELF = [
    r"app\.services\.nmap(?:\.\w+)?",
    r"app\.services\.nuclei(?:\.\w+)?",
    r"app\.services\.owasp(?:\.\w+)?",
    r"app\.services\.base_scanner",
    r"app\.services\.progress_store",
    r"app\.services\.process_registry",
    r"app\.services\.scan_state",
    r"app\.services\.scanner_runtime",
    r"app\.services\.owaspr_service",
    r"app\.services\.combined_service",
    r"app\.services\.subfinder_service",
    r"app\.services\.sast(?:\.\w+)?",
]
EXTRAS_SELF = [
    r"app\.assistant\.service",
    r"app\.assistant\.gemini_pool",
    r"app\.assistant\.memory",
    r"app\.assistant\.prompt",
    r"app\.services\.screenshot_service",
    r"app\.services\.screenshot_worker",
    r"app\.services\.ip_intel_service",
    r"app\.services\.email_breach_service",
]
API_SELF = [
    r"app\.api\.v1\.\w+",
    r"app\.schemas\.\w+",
    r"app\.assistant\.routes",
]


def read(path: Path) -> str:
    text = path.read_text(encoding="utf-8-sig")
    return text.replace("\ufeff", "")


def _is_self_import(stripped: str, prefixes: list[str]) -> bool:
    if stripped.startswith("import app.services.screenshot_worker"):
        return any("screenshot_worker" in p for p in prefixes)
    m = re.match(r"^from\s+(\S+)\s+import\b", stripped)
    if not m:
        return False
    mod = m.group(1)
    for pref in prefixes:
        if re.fullmatch(pref, mod):
            return True
    return False


def _skip_import_block(lines: list[str], start: int) -> int:
    """Advance past a (possibly multiline) import statement starting at start."""
    i = start
    # Balance parentheses for `from x import (`
    depth = lines[i].count("(") - lines[i].count(")")
    i += 1
    while i < len(lines) and depth > 0:
        depth += lines[i].count("(") - lines[i].count(")")
        i += 1
    # Also skip trailing backslash continuations (rare)
    while i < len(lines) and lines[i - 1].rstrip().endswith("\\"):
        i += 1
    return i


def clean_source(text: str, self_prefixes: list[str], drop_main: bool = False) -> str:
    lines = text.splitlines()
    out: list[str] = []
    i = 0
    while i < len(lines):
        line = lines[i]
        stripped = line.strip()
        if drop_main and stripped.startswith("if __name__"):
            break
        if _is_self_import(stripped, self_prefixes):
            i = _skip_import_block(lines, i)
            continue
        out.append(line)
        i += 1
    return "\n".join(out).rstrip() + "\n"


def rewrite_cross(text: str) -> str:
    repls = [
        (r"from app\.core\.config import ", "from app.core import "),
        (r"from app\.core\.database import ", "from app.core import "),
        (r"from app\.core\.schema import ", "from app.core import "),
        (r"from app\.models\.\w+ import ", "from app.core import "),
        (r"from app\.services\.vulnerability_catalog import ", "from app.catalog import "),
        (r"from app\.services\.network_service_catalog import ", "from app.catalog import "),
        (r"from app\.services\.catalog_importers import ", "from app.catalog import "),
        (r"from app\.services\.catalog_runtime import ", "from app.catalog import "),
        (r"from app\.services\.nuclei\.catalog_pt import ", "from app.catalog import "),
        (r"from app\.services\.nmap(?:\.\w+)? import ", "from app.scanners import "),
        (r"from app\.services\.nuclei(?:\.\w+)? import ", "from app.scanners import "),
        (r"from app\.services\.owasp(?:\.\w+)? import ", "from app.scanners import "),
        (r"from app\.services\.base_scanner import ", "from app.scanners import "),
        (r"from app\.services\.progress_store import ", "from app.scanners import "),
        (r"from app\.services\.process_registry import ", "from app.scanners import "),
        (r"from app\.services\.scan_state import ", "from app.scanners import "),
        (r"from app\.services\.scanner_runtime import ", "from app.scanners import "),
        (r"from app\.services\.owaspr_service import ", "from app.scanners import "),
        (r"from app\.services\.combined_service import ", "from app.scanners import "),
        (r"from app\.services\.subfinder_service import ", "from app.scanners import "),
        (r"from app\.services\.sast\.vulnix_ai_scanner import ", "from app.scanners import "),
        (r"from app\.assistant\.service import ", "from app.extras import "),
        (r"from app\.assistant\.gemini_pool import ", "from app.extras import "),
        (r"from app\.assistant\.memory import ", "from app.extras import "),
        (r"from app\.assistant\.prompt import ", "from app.extras import "),
        (r"from app\.services\.screenshot_service import ", "from app.extras import "),
        (r"from app\.services\.screenshot_worker import ", "from app.extras import "),
        (r"from app\.services\.ip_intel_service import ", "from app.extras import "),
        (r"from app\.services\.email_breach_service import ", "from app.extras import "),
        (r"from app\.services import screenshot_worker", "from app import extras as screenshot_worker"),
        (r"import app\.services\.screenshot_worker as screenshot_worker", "import app.extras as screenshot_worker"),
        (r"from app\.schemas\.discovery_schema import ", "from app.api import "),
    ]
    for pat, repl in repls:
        text = re.sub(pat, repl, text, flags=re.M)
    return text


def concat(paths: list[Path], header: str, self_prefixes: list[str], drop_main_except_last: bool = False) -> str:
    parts = [header.rstrip() + "\n"]
    for idx, p in enumerate(paths):
        if not p.exists():
            raise FileNotFoundError(p)
        drop = drop_main_except_last and idx < len(paths) - 1
        body = clean_source(read(p), self_prefixes, drop_main=drop)
        parts.append(f"\n\n# === merged from {p.relative_to(APP).as_posix()} ===\n")
        parts.append(body)
    return rewrite_cross("".join(parts))


def build_core() -> str:
    paths = [
        APP / "core/config.py",
        APP / "core/database.py",
        APP / "models/target_model.py",
        APP / "models/scan_model.py",
        APP / "models/vuln_model.py",
        APP / "models/vulnerability_catalog_model.py",
        APP / "models/network_service_profile_model.py",
        APP / "core/schema.py",
    ]
    return concat(paths, '"""Vulnix core: settings, database, models, schema."""\n', CORE_SELF)


def build_catalog() -> str:
    paths = [
        APP / "services/nuclei/catalog_pt.py",
        APP / "services/network_service_catalog.py",
        APP / "services/vulnerability_catalog.py",
        APP / "services/catalog_importers.py",
        APP / "services/catalog_runtime.py",
    ]
    return concat(paths, '"""Offline vulnerability and network service catalogs."""\n', CATALOG_SELF)


def build_scanners() -> str:
    paths = [
        APP / "services/base_scanner.py",
        APP / "services/progress_store.py",
        APP / "services/process_registry.py",
        APP / "services/scan_state.py",
        APP / "services/nmap/http_prober.py",
        APP / "services/nmap/parser.py",
        APP / "services/nmap/runner.py",
        APP / "services/nuclei/templates.py",
        APP / "services/nuclei/parser.py",
        APP / "services/nuclei/runner.py",
        APP / "services/owasp/client.py",
        APP / "services/owasp/crawl_data.py",
        APP / "services/owasp/parser.py",
        APP / "services/owasp/runner.py",
        APP / "services/owaspr_service.py",
        APP / "services/subfinder_service.py",
        APP / "services/combined_service.py",
        APP / "services/scanner_runtime.py",
        APP / "services/sast/vulnix_ai_scanner.py",
    ]
    # catalog_pt lives in catalog.py — nuclei templates import catalog_importers (cross)
    # Strip catalog_pt only if present; do not put catalog into scanners self strip for importers
    # because templates.py imports catalog_importers → must rewrite to app.catalog
    return concat(
        paths,
        '"""All Vulnix scan engines and runtime (incl. SAST CLI)."""\n',
        SCANNERS_SELF,
        drop_main_except_last=True,
    )


def build_extras() -> str:
    paths = [
        APP / "assistant/gemini_pool.py",
        APP / "assistant/prompt.py",
        APP / "assistant/memory.py",
        APP / "assistant/service.py",
        APP / "services/screenshot_worker.py",
        APP / "services/screenshot_service.py",
        APP / "services/ip_intel_service.py",
        APP / "services/email_breach_service.py",
    ]
    return concat(paths, '"""Optional extras: assistant IA, screenshots, intel, breach."""\n', EXTRAS_SELF)


def build_api() -> str:
    paths = [
        APP / "schemas/discovery_schema.py",
        APP / "api/v1/scan_routes.py",
        APP / "api/v1/discovery_routes.py",
        APP / "api/v1/scanner_routes.py",
        APP / "api/v1/breach_routes.py",
        APP / "assistant/routes.py",
    ]
    header = '"""All FastAPI HTTP routes."""\n'
    return concat(paths, header, API_SELF)


def fix_api_routers(text: str) -> str:
    """Each merged routes file defines `router`. Rename to unique names."""
    mapping = [
        ("api/v1/scan_routes.py", "scan_router"),
        ("api/v1/discovery_routes.py", "discovery_router"),
        ("api/v1/scanner_routes.py", "scanner_router"),
        ("api/v1/breach_routes.py", "breach_router"),
        ("assistant/routes.py", "assistant_router"),
    ]
    parts = re.split(r"(# === merged from .+? ===\n)", text)
    out = [parts[0]]
    i = 1
    while i < len(parts):
        marker = parts[i]
        body = parts[i + 1] if i + 1 < len(parts) else ""
        new_name = None
        for frag, name in mapping:
            if frag in marker.replace("\\", "/"):
                new_name = name
                break
        if new_name:
            body = re.sub(r"^router\s*=", f"{new_name} =", body, count=1, flags=re.M)
            body = re.sub(r"@router\.", f"@{new_name}.", body)
            # Do NOT global-replace \brouter\b — would smash unrelated names.
        out.append(marker)
        out.append(body)
        i += 2
    text = "".join(out)
    text += (
        "\n\n# Back-compat names used by main.py\n"
        "scan_routes = type('NS', (), {'router': scan_router})()\n"
        "discovery_routes = type('NS', (), {'router': discovery_router})()\n"
        "scanner_routes = type('NS', (), {'router': scanner_router})()\n"
        "breach_routes = type('NS', (), {'router': breach_router})()\n"
        "assistant_routes = type('NS', (), {'router': assistant_router})()\n"
    )
    return text


def write_main() -> str:
    text = read(APP / "main.py")
    text = rewrite_cross(text)
    text = re.sub(
        r"from app\.api\.v1 import scan_routes, discovery_routes, scanner_routes, breach_routes\s*\n"
        r"from app\.assistant import routes as assistant_routes",
        "from app.api import scan_routes, discovery_routes, scanner_routes, breach_routes, assistant_routes",
        text,
    )
    text = re.sub(
        r"from app\.api\.v1 import scan_routes, discovery_routes, scanner_routes, breach_routes",
        "from app.api import scan_routes, discovery_routes, scanner_routes, breach_routes, assistant_routes",
        text,
    )
    text = re.sub(r"from app\.assistant import routes as assistant_routes\n?", "", text)
    text = re.sub(r"from app\.core\.config import get_settings", "from app.core import get_settings", text)
    text = re.sub(
        r"from app\.core\.schema import ensure_vulnerability_schema",
        "from app.core import ensure_vulnerability_schema",
        text,
    )
    return text


def hoist_futures(text: str) -> str:
    """Move any mid-file ``from __future__`` imports to the module top."""
    lines = text.splitlines()
    futures: list[str] = []
    body: list[str] = []
    seen: set[str] = set()
    for line in lines:
        stripped = line.strip()
        if stripped.startswith("from __future__ import"):
            if stripped not in seen:
                futures.append(stripped)
                seen.add(stripped)
            continue
        body.append(line)
    if not futures:
        return text
    # Keep module docstring / header first if present
    out: list[str] = []
    i = 0
    if body and (body[0].startswith('"""') or body[0].startswith("'''")):
        # single-line or multi-line docstring
        out.append(body[0])
        i = 1
        if body[0].count('"""') == 1 or body[0].count("'''") == 1:
            while i < len(body):
                out.append(body[i])
                if '"""' in body[i] or "'''" in body[i]:
                    i += 1
                    break
                i += 1
    out.extend(futures)
    out.append("")
    out.extend(body[i:])
    return "\n".join(out).rstrip() + "\n"


def fix_bundle_paths(core: str) -> str:
    """core.py lives at app/core.py (was app/core/config.py) — one fewer parent."""
    return core.replace(
        "Path(__file__).resolve().parent.parent.parent",
        "Path(__file__).resolve().parent.parent",
    )


def fix_catalog_paths(catalog: str) -> str:
    """catalog.py is under app/; resources/ is a sibling of this file."""
    return catalog.replace(
        'Path(__file__).resolve().parents[1] / "resources"',
        'Path(__file__).resolve().parent / "resources"',
    )


def ensure_backend_on_path(text: str) -> str:
    """Prepend sys.path bootstrap so CLI `python app/scanners.py` resolves app.*."""
    marker = 'from __future__ import annotations\n'
    bootstrap = (
        "\nimport sys\n"
        "from pathlib import Path\n\n"
        "# Allow `python app/scanners.py` (Laravel SAST cwd) to resolve `app.*`.\n"
        "_BACKEND_ROOT = Path(__file__).resolve().parent.parent\n"
        "if str(_BACKEND_ROOT) not in sys.path:\n"
        "    sys.path.insert(0, str(_BACKEND_ROOT))\n"
    )
    if "_BACKEND_ROOT" in text:
        return text
    if marker in text:
        return text.replace(marker, marker + bootstrap, 1)
    return bootstrap + text


def main():
    core = fix_bundle_paths(build_core())
    catalog = fix_catalog_paths(build_catalog())
    scanners = ensure_backend_on_path(build_scanners())
    extras = build_extras()
    api = fix_api_routers(build_api())
    main_py = write_main()

    (APP / "core.py").write_text(hoist_futures(core), encoding="utf-8", newline="\n")
    (APP / "catalog.py").write_text(hoist_futures(catalog), encoding="utf-8", newline="\n")
    (APP / "scanners.py").write_text(hoist_futures(scanners), encoding="utf-8", newline="\n")
    (APP / "extras.py").write_text(hoist_futures(extras), encoding="utf-8", newline="\n")
    (APP / "api.py").write_text(hoist_futures(api), encoding="utf-8", newline="\n")
    (APP / "main.py").write_text(hoist_futures(main_py), encoding="utf-8", newline="\n")

    for name in ["core", "models", "api", "schemas", "services", "assistant"]:
        p = APP / name
        if p.exists() and p.is_dir():
            shutil.rmtree(p)
            print("removed", name)

    init = APP / "__init__.py"
    if not init.exists():
        init.write_text("", encoding="utf-8")

    print("flat-ok")
    print("files:", sorted(x.name for x in APP.iterdir() if x.suffix == ".py"))


if __name__ == "__main__":
    main()
