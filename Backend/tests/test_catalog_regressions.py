"""Regression checks for offline network-result narratives."""

import sys
from pathlib import Path
import unittest


BACKEND_DIR = Path(__file__).resolve().parents[1]
if str(BACKEND_DIR) not in sys.path:
    sys.path.insert(0, str(BACKEND_DIR))

from app.catalog import NetworkServiceCatalog  # noqa: E402


class NetworkCatalogRegressionTest(unittest.TestCase):
    def setUp(self):
        self.catalog = NetworkServiceCatalog()

    def test_standard_smb_port_uses_standard_narrative(self):
        profile = self.catalog.lookup(445, "tcp", "microsoft-ds")

        self.assertEqual("SMB", profile.display_name)
        self.assertNotIn("Não Padrão", profile.display_name)

    def test_standard_rdp_port_uses_standard_narrative(self):
        profile = self.catalog.lookup(3389, "tcp", "ms-wbt-server")

        self.assertEqual("RDP", profile.display_name)
        self.assertNotIn("Não Padrão", profile.display_name)

    def test_legacy_mojibake_is_repaired_at_catalog_boundary(self):
        profile = self.catalog.lookup(445, "tcp", "microsoft-ds")

        self.assertNotIn("Ã", profile.description)
        self.assertNotIn("Â", profile.description)


if __name__ == "__main__":
    unittest.main()
