"""Regressões da configuração local e privada da chave do assistente."""

from __future__ import annotations

import sys
import tempfile
import unittest
from pathlib import Path


BACKEND_DIR = Path(__file__).resolve().parents[1]
if str(BACKEND_DIR) not in sys.path:
    sys.path.insert(0, str(BACKEND_DIR))

from app import assistant_key_store  # noqa: E402
from app import extras  # noqa: E402
from app.api import assistant as assistant_api  # noqa: E402


class AssistantKeyStoreTest(unittest.TestCase):
    def setUp(self) -> None:
        self.temp_dir = tempfile.TemporaryDirectory()
        self.path = Path(self.temp_dir.name) / "assistant_user_key.json"
        self.original_store_path = assistant_key_store._store_path
        self.original_cache = assistant_key_store._cache
        self.original_loaded = assistant_key_store._loaded
        assistant_key_store._store_path = lambda: self.path
        assistant_key_store._cache = None
        assistant_key_store._loaded = False

    def tearDown(self) -> None:
        assistant_key_store._store_path = self.original_store_path
        assistant_key_store._cache = self.original_cache
        assistant_key_store._loaded = self.original_loaded
        self.temp_dir.cleanup()

    def test_key_is_persisted_outside_the_application_bundle(self) -> None:
        assistant_key_store.set_user_key("test-private-key")

        self.assertTrue(self.path.is_file())
        self.assertTrue(assistant_key_store.has_user_key())
        self.assertEqual("test-private-key", assistant_key_store.get_user_key())

    def test_user_key_has_priority_and_can_be_removed(self) -> None:
        assistant_key_store.set_user_key("user-key")

        self.assertEqual("user-key", extras._assistant_primary_key())
        self.assertEqual({"has_key": True}, assistant_api.key_status())

        assistant_key_store.set_user_key(None)

        self.assertFalse(self.path.exists())
        self.assertFalse(assistant_key_store.has_user_key())
        self.assertEqual({"has_key": False}, assistant_api.key_status())


if __name__ == "__main__":
    unittest.main()
