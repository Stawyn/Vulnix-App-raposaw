# -*- mode: python ; coding: utf-8 -*-

from pathlib import Path

try:
    spec_path = Path(__file__).resolve()
except NameError:
    # Fallback for tooling that evaluates the spec without defining __file__.
    spec_path = None

root = spec_path.parents[2] if spec_path is not None else Path.cwd()
backend_dir = root / "Backend"

# Keep the compatibility spec behaviorally aligned with the canonical build.
# README/index/examples are source documentation/demo data, not runtime inputs.
resources_dir = backend_dir / "app" / "resources"
runtime_resource_files = [
    resources_dir / "catalog" / "nmap" / "curated_profiles.json",
    resources_dir / "catalog" / "nmap" / "nmap-services",
    resources_dir / "catalog" / "nuclei" / "curated_narratives.json",
]
missing_resources = [path for path in runtime_resource_files if not path.is_file()]
if missing_resources:
    raise FileNotFoundError(
        "Recursos offline obrigatorios ausentes: "
        + ", ".join(str(path) for path in missing_resources)
    )

# External tools are copied by Build-Backend.ps1 after PyInstaller finishes.
# Do not put Nmap/Subfinder inside PyInstaller binaries/datas: they are external
# portable executables, and keeping them outside _internal avoids DLL conflicts
# between the Python runtime and Nmap's own native DLLs.
datas = [
    (
        str(source),
        str(source.parent.relative_to(backend_dir)).replace("\\", "/"),
    )
    for source in runtime_resource_files
]
binaries = []

hiddenimports = [
    "uvicorn.lifespan.on",
    "uvicorn.loops.auto",
    "uvicorn.protocols.http.auto",
    "uvicorn.protocols.websockets.auto",
    "httptools.parser.parser",
    "websockets.legacy.protocol",
    "multiprocessing",
]

a = Analysis(
    [str(backend_dir / "app" / "main.py")],
    pathex=[str(backend_dir)],
    binaries=binaries,
    datas=datas,
    hiddenimports=hiddenimports,
    hookspath=[],
    hooksconfig={},
    runtime_hooks=[],
    excludes=["tkinter", "_tkinter", "zenmap"],
    noarchive=False,
    optimize=0,
)

pyz = PYZ(a.pure)

# onedir: one folder, no extraction to %TEMP% on every run.
exe = EXE(
    pyz,
    a.scripts,
    [],
    exclude_binaries=True,
    name="vulnix-api",
    debug=False,
    bootloader_ignore_signals=False,
    strip=False,
    upx=False,
    console=False,
    disable_windowed_traceback=False,
    argv_emulation=False,
    target_arch=None,
    codesign_identity=None,
    entitlements_file=None,
)

coll = COLLECT(
    exe,
    a.binaries,
    a.datas,
    strip=False,
    upx=False,
    upx_exclude=[],
    name="vulnix-api",
)
