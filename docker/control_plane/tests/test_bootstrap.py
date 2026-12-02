from __future__ import annotations

import stat
import tempfile
import unittest
from pathlib import Path
from unittest.mock import patch

import bootstrap


class BootstrapSecurityTests(unittest.TestCase):
    def test_systemd_unit_reads_environment_file_without_embedded_secrets(self) -> None:
        values = {
            "CP_HOST": "127.0.0.1",
            "CP_PORT": "5099",
            "CP_GUNICORN_WORKERS": "2",
            "CP_GUNICORN_THREADS": "4",
            "CP_SECRET_KEY": "must-not-appear",
            "CP_DB_PASS": "must-not-appear-either",
        }
        unit = bootstrap.build_systemd_unit(Path("/opt/control/.venv/bin/python"), values)
        self.assertIn(f"EnvironmentFile={bootstrap.ENV_FILE}", unit)
        self.assertNotIn("Environment=CP_SECRET_KEY", unit)
        self.assertNotIn("Environment=CP_DB_PASS", unit)
        self.assertNotIn("must-not-appear", unit)
        self.assertIn("UMask=0077", unit)

    def test_worker_unit_is_a_separate_single_process_service(self) -> None:
        unit = bootstrap.build_systemd_worker_unit(Path("/opt/control/.venv/bin/python"))
        self.assertIn(f"EnvironmentFile={bootstrap.ENV_FILE}", unit)
        self.assertIn("worker.py", unit)
        self.assertNotIn("gunicorn", unit)
        self.assertIn("TimeoutStopSec=15min", unit)
        self.assertIn("UMask=0077", unit)

    def test_write_env_restricts_secret_file_permissions_on_linux(self) -> None:
        with tempfile.TemporaryDirectory() as temp_dir:
            env_path = Path(temp_dir) / ".env"
            with patch.object(bootstrap, "ENV_FILE", env_path), patch.object(bootstrap.platform, "system", return_value="Linux"):
                bootstrap.write_env({"CP_SECRET_KEY": "test"})
            self.assertEqual(0o600, stat.S_IMODE(env_path.stat().st_mode))


if __name__ == "__main__":
    unittest.main()
