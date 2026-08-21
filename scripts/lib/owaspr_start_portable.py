#!/usr/bin/env python3
"""
Motor Crawler (OWASPR) portatil — REST API local na porta 1337.

A API REST sobe automaticamente via:
  --user-config-file=_owaspr_user_config.json  (user_options.misc.api)
  --config-file=rest_api_config.json           (project_options.misc.rest_api)

Instalado em backend/Tools_bin/owaspr/ pelo Install-Owaspr.ps1.
"""

from __future__ import annotations

import json
import os
import socket
import subprocess
import sys
import time
from pathlib import Path

OWASPR_DIR = Path(__file__).resolve().parent
LOADER_DIR = OWASPR_DIR / "loader"


def _first_existing(*names: str, base: Path | None = None) -> Path:
    root = base or OWASPR_DIR
    for name in names:
        path = root / name
        if path.exists():
            return path
    return root / names[0]


def _resolve_engine_jar() -> Path:
    preferred = OWASPR_DIR / "engine.jar"
    if preferred.exists():
        return preferred
    legacy = sorted(OWASPR_DIR.glob("burpsuite*.jar"), key=lambda item: item.name.lower())
    if legacy:
        return legacy[0]
    return preferred


def _resolve_loader_jar() -> Path:
    preferred = LOADER_DIR / "owaspr_loader.jar"
    if preferred.exists():
        return preferred
    return _first_existing("owaspr_loader.jar", "Dr-FarFar.jar")


ENGINE_JAR = _resolve_engine_jar()
LOADER_JAR = _resolve_loader_jar()
LOADER_CONFIG_SOURCE = _first_existing("loader.config", base=LOADER_DIR)
if not LOADER_CONFIG_SOURCE.exists():
    LOADER_CONFIG_SOURCE = OWASPR_DIR / "loader.config"
REG_FILE = OWASPR_DIR / "owaspr_license.reg"
JAVA_EXE = OWASPR_DIR / "jre" / "bin" / "java.exe"
PROJECT_FILE = _first_existing("owaspr_project", "vulnix.burp")
PID_FILE = OWASPR_DIR / "owaspr.pid"

USER_CONFIG_PATH = OWASPR_DIR / "_owaspr_user_config.json"
REST_CONFIG_PATH = OWASPR_DIR / "rest_api_config.json"
API_PORT = 1337
API_KEY = "vulnix_api_key_123"

USER_CONFIG = {
    "user_options": {
        "misc": {
            "api": {
                "address": "127.0.0.1",
                "enabled": True,
                "insecure_mode": True,
                "keys": [API_KEY],
                "listen_mode": "loopback_only",
                "port": API_PORT,
            },
            "automatic_project_backup": {"enabled": False},
            "enable_proxy_interception_at_startup": "never",
            "pause_tasks_at_startup_default": False,
            "submit_feedback": False,
        }
    }
}

REST_CONFIG = {
    "project_options": {
        "misc": {
            "rest_api": {
                "api_keys": [API_KEY],
                "bind_address": "127.0.0.1",
                "bind_port": API_PORT,
                "cors_allowed_origins": ["*"],
                "enabled": True,
                "use_default_api_keys": False,
            }
        }
    }
}


def _resolve_java() -> Path:
    candidates = [
        JAVA_EXE,
        OWASPR_DIR / "runtime" / "bin" / "java.exe",
        OWASPR_DIR / "java" / "bin" / "java.exe",
    ]
    for candidate in candidates:
        if candidate.exists():
            return candidate
    from shutil import which

    discovered = which("java")
    if discovered:
        return Path(discovered)
    raise FileNotFoundError("Java runtime nao encontrado no pacote nem no sistema.")


def _prepare_loader_config() -> None:
    LOADER_DIR.mkdir(parents=True, exist_ok=True)
    if not LOADER_CONFIG_SOURCE.exists():
        LOADER_CONFIG_SOURCE.write_text("Auto_Run=0\nIgnore=0\n", encoding="utf-8")
    legacy_runtime = OWASPR_DIR / "Config.Dr-FarFar"
    if legacy_runtime.exists():
        try:
            legacy_runtime.unlink()
        except OSError:
            pass


def _apply_license() -> None:
    if not REG_FILE.exists():
        return
    try:
        subprocess.run(
            ["reg", "import", str(REG_FILE)],
            check=True,
            capture_output=True,
            text=True,
        )
    except Exception:
        pass


def _write_configs() -> None:
    USER_CONFIG_PATH.write_text(json.dumps(USER_CONFIG, indent=2), encoding="utf-8")
    REST_CONFIG_PATH.write_text(json.dumps(REST_CONFIG, indent=2), encoding="utf-8")


def _write_pid(pid: int) -> None:
    PID_FILE.write_text(str(pid), encoding="utf-8")


def _read_pid() -> int | None:
    if not PID_FILE.exists():
        return None
    try:
        return int(PID_FILE.read_text(encoding="utf-8").strip())
    except ValueError:
        return None


def _clear_pid() -> None:
    try:
        PID_FILE.unlink(missing_ok=True)
    except OSError:
        pass


def _pid_alive(pid: int) -> bool:
    if pid <= 0:
        return False
    if sys.platform == "win32":
        result = subprocess.run(
            ["tasklist", "/FI", f"PID eq {pid}", "/FO", "CSV", "/NH"],
            capture_output=True,
            text=True,
            check=False,
        )
        return str(pid) in result.stdout
    try:
        os.kill(pid, 0)
        return True
    except OSError:
        return False


def _port_open(port: int, timeout: float = 1.0) -> bool:
    try:
        with socket.create_connection(("127.0.0.1", port), timeout=timeout):
            return True
    except OSError:
        return False


def wait_for_api(timeout: int = 120) -> bool:
    deadline = time.time() + timeout
    while time.time() < deadline:
        if _port_open(API_PORT):
            return True
        time.sleep(2)
    return False


class _HiddenProcess:
    def __init__(self, pid: int):
        self.pid = pid

    def poll(self):
        if not _pid_alive(self.pid):
            return 0
        return None

    def terminate(self) -> None:
        if sys.platform == "win32":
            subprocess.run(
                ["taskkill", "/F", "/T", "/PID", str(self.pid)],
                stdout=subprocess.DEVNULL,
                stderr=subprocess.DEVNULL,
                check=False,
            )
        else:
            try:
                os.kill(self.pid, 15)
            except OSError:
                pass


def _spawn_hidden(cmd: list[str], cwd: str) -> _HiddenProcess:
    if sys.platform != "win32":
        proc = subprocess.Popen(
            cmd,
            cwd=cwd,
            stdout=subprocess.DEVNULL,
            stderr=subprocess.DEVNULL,
            stdin=subprocess.DEVNULL,
            start_new_session=True,
        )
        return _HiddenProcess(proc.pid)

    import ctypes
    from ctypes import wintypes as wt

    k32 = ctypes.windll.kernel32

    CREATE_NO_WINDOW = 0x08000000
    NORMAL_PRIORITY_CLASS = 0x00000020
    STARTF_USESHOWWINDOW = 0x00000001
    STARTF_USESTDHANDLES = 0x00000100
    SW_HIDE = 0
    HANDLE_FLAG_INHERIT = 0x00000001

    class STARTUPINFO(ctypes.Structure):
        _fields_ = [
            ("cb", wt.DWORD),
            ("lpReserved", wt.LPWSTR),
            ("lpDesktop", wt.LPWSTR),
            ("lpTitle", wt.LPWSTR),
            ("dwX", wt.DWORD),
            ("dwY", wt.DWORD),
            ("dwXSize", wt.DWORD),
            ("dwYSize", wt.DWORD),
            ("dwXCountChars", wt.DWORD),
            ("dwYCountChars", wt.DWORD),
            ("dwFillAttribute", wt.DWORD),
            ("dwFlags", wt.DWORD),
            ("wShowWindow", wt.WORD),
            ("cbReserved2", wt.WORD),
            ("lpReserved2", wt.LPVOID),
            ("hStdInput", wt.HANDLE),
            ("hStdOutput", wt.HANDLE),
            ("hStdError", wt.HANDLE),
        ]

    class PROCESS_INFORMATION(ctypes.Structure):
        _fields_ = [
            ("hProcess", wt.HANDLE),
            ("hThread", wt.HANDLE),
            ("dwProcessId", wt.DWORD),
            ("dwThreadId", wt.DWORD),
        ]

    k32.CreateProcessW.argtypes = [
        wt.LPCWSTR,
        wt.LPWSTR,
        wt.LPVOID,
        wt.LPVOID,
        wt.BOOL,
        wt.DWORD,
        wt.LPVOID,
        wt.LPCWSTR,
        ctypes.POINTER(STARTUPINFO),
        ctypes.POINTER(PROCESS_INFORMATION),
    ]
    k32.CreateProcessW.restype = wt.BOOL

    null_handle = k32.CreateFileW("NUL", 0x40000000, 0, None, 3, 0, None)
    if null_handle == wt.HANDLE(-1).value:
        null_handle = None

    si = STARTUPINFO()
    si.cb = ctypes.sizeof(STARTUPINFO)
    si.dwFlags = STARTF_USESHOWWINDOW
    si.wShowWindow = SW_HIDE
    if null_handle is not None:
        si.dwFlags |= STARTF_USESTDHANDLES
        si.hStdInput = null_handle
        si.hStdOutput = null_handle
        si.hStdError = null_handle
        k32.SetHandleInformation(null_handle, HANDLE_FLAG_INHERIT, HANDLE_FLAG_INHERIT)
    pi = PROCESS_INFORMATION()

    cmdline = subprocess.list2cmdline(cmd)
    ok = k32.CreateProcessW(
        None,
        ctypes.create_unicode_buffer(cmdline),
        None,
        None,
        bool(null_handle is not None),
        CREATE_NO_WINDOW | NORMAL_PRIORITY_CLASS,
        None,
        cwd,
        ctypes.byref(si),
        ctypes.byref(pi),
    )
    if null_handle is not None:
        k32.CloseHandle(null_handle)
    if not ok:
        raise OSError(f"CreateProcessW failed: {ctypes.get_last_error()}")

    k32.CloseHandle(pi.hThread)
    k32.CloseHandle(pi.hProcess)
    return _HiddenProcess(int(pi.dwProcessId))


def start_owaspr() -> _HiddenProcess | None:
    if _port_open(API_PORT):
        return None

    if not ENGINE_JAR.exists():
        raise FileNotFoundError(f"Motor OWASPR ausente em {OWASPR_DIR}")
    if not LOADER_JAR.exists():
        raise FileNotFoundError(f"Loader JAR ausente em {OWASPR_DIR}")

    _apply_license()
    _prepare_loader_config()
    _write_configs()

    java_exe = _resolve_java()
    cmd = [
        str(java_exe),
        "-Djava.awt.headless=true",
        "--add-opens=java.desktop/javax.swing=ALL-UNNAMED",
        "--add-opens=java.base/java.lang=ALL-UNNAMED",
        "--add-opens=java.base/jdk.internal.org.objectweb.asm=ALL-UNNAMED",
        "--add-opens=java.base/jdk.internal.org.objectweb.asm.tree=ALL-UNNAMED",
        "--add-opens=java.base/jdk.internal.org.objectweb.asm.Opcodes=ALL-UNNAMED",
        f"-javaagent:{LOADER_JAR}",
        "-noverify",
        "-jar",
        str(ENGINE_JAR),
        f"--project-file={PROJECT_FILE}",
        f"--user-config-file={USER_CONFIG_PATH}",
        f"--config-file={REST_CONFIG_PATH}",
        "--unpause-spider-and-scanner",
    ]

    proc = _spawn_hidden(cmd, str(OWASPR_DIR))
    _write_pid(proc.pid)
    return proc


def stop_owaspr() -> None:
    pid = _read_pid()
    if pid and _pid_alive(pid):
        if sys.platform == "win32":
            subprocess.run(
                ["taskkill", "/F", "/T", "/PID", str(pid)],
                stdout=subprocess.DEVNULL,
                stderr=subprocess.DEVNULL,
                check=False,
            )
        else:
            try:
                os.kill(pid, 15)
            except OSError:
                pass
    _clear_pid()


if __name__ == "__main__":
    if len(sys.argv) > 1 and sys.argv[1] == "stop":
        stop_owaspr()
        sys.exit(0)

    proc = start_owaspr()
    if proc is None:
        sys.exit(0)

    ok = wait_for_api(timeout=120)
    if not ok:
        stop_owaspr()
        if proc.poll() is None:
            proc.terminate()
        sys.exit(1)

    sys.exit(0)
