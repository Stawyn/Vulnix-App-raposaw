"""Regression coverage for the local web-audit runtime bootstrap."""

from __future__ import annotations

import json
import sys
import tempfile
import unittest
from pathlib import Path
from types import SimpleNamespace


BACKEND_DIR = Path(__file__).resolve().parents[1]
if str(BACKEND_DIR) not in sys.path:
    sys.path.insert(0, str(BACKEND_DIR))

from app import scanners  # noqa: E402
from app.scanners import _burp_api_root, _burp_cli_runtime_ready, _write_burp_api_config  # noqa: E402


class BurpRuntimeConfigTest(unittest.TestCase):
    def test_runtime_is_not_ready_until_the_embedded_jvm_is_extracted(self) -> None:
        with tempfile.TemporaryDirectory() as temp_dir:
            cli = Path(temp_dir) / "BurpSuiteCLI.exe"
            cli.touch()

            self.assertFalse(_burp_cli_runtime_ready(cli))

            jvm_config = cli.parent / "runtime" / "lib" / "jvm.cfg"
            jvm_config.parent.mkdir(parents=True)
            jvm_config.write_text("-server\n", encoding="utf-8")

            self.assertTrue(_burp_cli_runtime_ready(cli))

    def test_generated_config_enables_native_loopback_api(self) -> None:
        with tempfile.TemporaryDirectory() as temp_dir:
            settings = SimpleNamespace(
                DATA_DIR=temp_dir,
                BURP_PORT=1337,
                BURP_API_INSECURE_MODE=True,
                BURP_API_KEY="",
            )

            config_path = _write_burp_api_config(settings)

            self.assertEqual(
                {
                    "user_options": {
                        "misc": {
                            "api": {
                                "address": "127.0.0.1",
                                "enabled": True,
                                "insecure_mode": True,
                                "keys": [],
                                "listen_mode": "loopback_only",
                                "port": 1337,
                            },
                        }
                    }
                },
                json.loads(config_path.read_text(encoding="utf-8")),
            )

    def test_secure_api_key_is_part_of_the_api_path(self) -> None:
        settings = SimpleNamespace(
            BURP_API_URL="http://127.0.0.1:1337",
            BURP_API_KEY="runtime-key",
            BURP_API_INSECURE_MODE=False,
        )

        self.assertEqual(
            "http://127.0.0.1:1337/runtime-key/v0.1",
            _burp_api_root(settings),
        )

    def test_missing_runtime_explains_how_to_recover(self) -> None:
        original_status = scanners.burp_runtime_status
        scanners.burp_runtime_status = lambda: {
            "online": False,
            "launchable": False,
            "configured": False,
        }
        try:
            with self.assertRaisesRegex(RuntimeError, "Configurações e Diagnósticos"):
                object.__new__(scanners.BurpService)._run_scan_body(1, None, False, True)
        finally:
            scanners.burp_runtime_status = original_status


if __name__ == "__main__":
    unittest.main()
