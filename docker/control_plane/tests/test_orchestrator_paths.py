from __future__ import annotations

import os
import subprocess
import tempfile
import unittest
from pathlib import Path
from unittest.mock import patch

from orchestrator import _run_ops_command, provision_tenant_integration_client, provision_tenant_via_deployer, reset_tenant_admin_password


class OrchestratorPathTests(unittest.TestCase):
    def test_relative_stack_root_keeps_ops_entrypoint_absolute_after_cwd_change(self) -> None:
        with tempfile.TemporaryDirectory() as raw_root:
            stack_root = Path(raw_root) / "stack"
            control_plane = stack_root / "control_plane"
            control_plane.mkdir(parents=True)
            (stack_root / "ops.py").write_text("print('ops reachable')\n", encoding="utf-8")

            previous_cwd = Path.cwd()
            try:
                os.chdir(control_plane)
                ok, detail = _run_ops_command(Path(".."), ["crm", "deploy"])
            finally:
                os.chdir(previous_cwd)

        self.assertTrue(ok, detail)
        self.assertIn("ops reachable", detail)

    def test_execution_os_error_is_reported_as_a_controlled_failure(self) -> None:
        with tempfile.TemporaryDirectory() as raw_root:
            stack_root = Path(raw_root)
            (stack_root / "ops.py").write_text("print('unused')\n", encoding="utf-8")
            with patch("orchestrator.subprocess.run", side_effect=PermissionError("permission denied")):
                ok, detail = _run_ops_command(stack_root, ["crm", "replace-modules"])

        self.assertFalse(ok)
        self.assertIn("permission denied", detail)

    def test_integration_client_secret_is_passed_only_by_child_environment(self) -> None:
        with tempfile.TemporaryDirectory() as raw_root:
            stack_root = Path(raw_root)
            (stack_root / "ops.py").write_text("print('unused')\n", encoding="utf-8")
            with patch(
                "orchestrator.subprocess.run",
                return_value=subprocess.CompletedProcess([], 0, stdout="ok", stderr=""),
            ) as run:
                ok, detail = provision_tenant_via_deployer(
                    stack_root,
                    {"slug": "acme", "domain": "acme.example.test", "admin_email": "admin@example.test", "admin_password": "safe"},
                    integration_client={"client_id": "tic_acme", "secret": "integration-secret"},
                )

        self.assertTrue(ok, detail)
        command = run.call_args.args[0]
        self.assertNotIn("integration-secret", command)
        self.assertEqual("tic_acme", run.call_args.kwargs["env"]["NEX_INTEGRATION_CLIENT_ID"])
        self.assertEqual("integration-secret", run.call_args.kwargs["env"]["NEX_INTEGRATION_CLIENT_SECRET"])

    def test_integration_client_install_restores_env_after_restart_failure(self) -> None:
        with tempfile.TemporaryDirectory() as raw_root:
            stack_root = Path(raw_root)
            tenant_dir = stack_root / "tenants" / "acme"
            tenant_dir.mkdir(parents=True)
            env_path = tenant_dir / ".env.crm"
            original = "TENANT_CONTAINER_NAME=nexgestion_tenant_acme\n"
            env_path.write_text(original, encoding="utf-8")
            with patch(
                "orchestrator.subprocess.run",
                side_effect=[subprocess.CompletedProcess([], 1, stdout="", stderr="start failed"), subprocess.CompletedProcess([], 0, stdout="rollback ok", stderr="")],
            ):
                ok, detail = provision_tenant_integration_client(stack_root, "acme", "tic_acme", "secret")

            self.assertFalse(ok)
            self.assertIn("rollback=ok", detail)
            self.assertEqual(original, env_path.read_text(encoding="utf-8"))

    def test_tenant_admin_reset_uses_exact_existing_admin_and_does_not_recreate_stack(self) -> None:
        with tempfile.TemporaryDirectory() as raw_root:
            stack_root = Path(raw_root)
            tenant_dir = stack_root / "tenants" / "acme"
            tenant_dir.mkdir(parents=True)
            (tenant_dir / ".env.crm").write_text(
                "TENANT_CONTAINER_NAME=nexgestion_tenant_acme\n"
                "DB_DRIVER=mysql\nDB_HOST=mariadb\nDB_PORT=3306\n"
                "DB_NAME=crm_acme\nDB_USER=crm_acme\nDB_PASS=db-secret\n",
                encoding="utf-8",
            )
            with patch(
                "orchestrator.subprocess.run",
                return_value=subprocess.CompletedProcess([], 0, stdout="reset ok", stderr=""),
            ) as run:
                ok, detail = reset_tenant_admin_password(stack_root, "acme", "admin@example.com", "new-secret-123")

        self.assertTrue(ok, detail)
        command = run.call_args.args[0]
        self.assertEqual(command[:5], ["docker", "exec", "nexgestion_tenant_acme", "php", "bin/reset_tenant_admin_password.php"])
        self.assertIn("--admin-email=admin@example.com", command)
        self.assertIn("--admin-password=new-secret-123", command)
        self.assertNotIn("force-recreate", command)


if __name__ == "__main__":
    unittest.main()
