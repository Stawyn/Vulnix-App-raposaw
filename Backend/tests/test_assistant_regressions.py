"""Regression checks for deterministic assistant intents."""

import sys
from pathlib import Path
import unittest


BACKEND_DIR = Path(__file__).resolve().parents[1]
if str(BACKEND_DIR) not in sys.path:
    sys.path.insert(0, str(BACKEND_DIR))

from app.extras import _local_assistant_reply  # noqa: E402


class AssistantIntentRegressionTest(unittest.TestCase):
    def test_conceptual_question_is_answered_in_assistant(self):
        reply = _local_assistant_reply("Como explico severidade e confiança?")

        self.assertIsNotNone(reply)
        self.assertIn("Severidade", reply)
        self.assertIn("Confiança", reply)
        self.assertNotIn("[COPILOT:", reply)

    def test_explicit_navigation_is_not_captured_as_explanation(self):
        reply = _local_assistant_reply("Me mostre as vulnerabilidades")

        self.assertIsNone(reply)


if __name__ == "__main__":
    unittest.main()
