from __future__ import annotations

import json
import sys
import tempfile
import unittest
from pathlib import Path
from subprocess import CompletedProcess
from unittest.mock import patch

sys.path.insert(0, str(Path(__file__).resolve().parents[2]))

from ops.context import StackContext
from ops.commands import crm as crm_command
from ops.services import crm, edge, infra, labs, store
from ops import cli
from ops.shell import format_cmd


class InfraReadinessTests(unittest.TestCase):
    def _context(self, root: Path) -> StackContext:
        (root / "infra").mkdir()
        (root / "infra" / ".env").write_text("MARIADB_ROOT_PASSWORD=root-secret\n", encoding="utf-8")
        return StackContext(stack_root=root, python_bin=Path(sys.executable))

    def test_tenant_infra_start_never_pulls_or_recreates(self) -> None:
        with tempfile.TemporaryDirectory() as tmp_raw:
            context = self._context(Path(tmp_raw))
            with patch("ops.services.infra.run", return_value=CompletedProcess([], 0)) as run:
                self.assertEqual(0, infra.infra_up(context, no_recreate=True, wait_ready=False))

        self.assertEqual(
            ["docker", "compose", "--env-file", ".env", "up", "-d", "--no-recreate"],
            run.call_args.args[0],
        )

    def test_infra_wait_requires_running_and_healthy_containers(self) -> None:
        responses = [
            CompletedProcess([], 0, "running|healthy\n"),
            CompletedProcess([], 0, "running|healthy\n"),
            CompletedProcess([], 0, "running|\n"),
        ]
        with patch("ops.services.infra.run", side_effect=responses):
            infra.wait_for_infra_ready(timeout_s=0)

    def test_infra_up_returns_error_when_readiness_fails(self) -> None:
        with tempfile.TemporaryDirectory() as tmp_raw:
            context = self._context(Path(tmp_raw))
            with patch("ops.services.infra.run", return_value=CompletedProcess([], 0)):
                with patch("ops.services.infra.wait_for_infra_ready", side_effect=RuntimeError("not ready")):
                    self.assertEqual(2, infra.infra_up(context))

    def test_command_format_redacts_mariadb_credentials(self) -> None:
        command = ["mariadb", "-uroot", "-proot-secret", "-e", "ALTER USER 'user'@'%' IDENTIFIED BY 'tenant-secret'"]
        rendered = format_cmd(command)
        self.assertNotIn("root-secret", rendered)
        self.assertNotIn("tenant-secret", rendered)

    def test_tenant_edge_targets_host_loopback(self) -> None:
        self.assertEqual("127.0.0.1", crm.tenant_edge_target_host())

    def test_tenant_compose_requires_env_file_instead_of_default_port(self) -> None:
        with tempfile.TemporaryDirectory() as tmp_raw:
            tenant_dir = Path(tmp_raw)
            compose_path = tenant_dir / "docker-compose.yml"
            compose_path.write_text(
                "container_name: ${TENANT_CONTAINER_NAME:-nexgestion_tenant_default}\n"
                "ports:\n"
                "  - \"${TENANT_BIND_IP:-127.0.0.1}:${TENANT_PORT:-8180}:8080\"\n",
                encoding="utf-8",
            )

            crm.ensure_tenant_compose_runtime_contract(tenant_dir)

            content = compose_path.read_text(encoding="utf-8")
        self.assertIn("${TENANT_CONTAINER_NAME:?Usa --env-file .env.crm}", content)
        self.assertIn("${TENANT_BIND_IP:?Usa --env-file .env.crm}:${TENANT_PORT:?Usa --env-file .env.crm}:8080", content)
        self.assertNotIn("nexgestion_tenant_default", content)

    def test_publish_tenant_edge_uses_loopback_upstream(self) -> None:
        with patch("ops.services.crm.cloudflare_upsert_a_record", return_value=(True, "dns ok")) as cloudflare, patch(
            "ops.services.crm.npmplus_publish_proxy", return_value=(True, "proxy ok")
        ) as npmplus:
            result = crm.publish_tenant_edge(
                {"CLOUDFLARE_ENABLED": "1"},
                {"NPMPLUS_ENABLED": "1"},
                domain="adt.nexgestion.es",
                tenant_port="8180",
                public_ip="203.0.113.8",
            )

        self.assertEqual((True, "dns ok", True, "proxy ok"), result)
        cloudflare.assert_called_once_with({"CLOUDFLARE_ENABLED": "1"}, "adt.nexgestion.es", "203.0.113.8")
        npmplus.assert_called_once_with(
            {"NPMPLUS_ENABLED": "1"},
            domain="adt.nexgestion.es",
            target_host="127.0.0.1",
            target_port="8180",
            expected_public_ip="203.0.113.8",
        )

    def test_existing_npmplus_proxy_is_updated_before_attempting_create(self) -> None:
        calls: list[tuple[str, str, dict | None]] = []

        class Response:
            headers: dict[str, str] = {}

            def __init__(self, body: object) -> None:
                self.body = body

            def __enter__(self):
                return self

            def __exit__(self, exc_type, exc, traceback) -> None:
                return None

            def read(self) -> bytes:
                return json.dumps(self.body).encode("utf-8")

        class Opener:
            def open(self, request, timeout: int):
                payload = json.loads(request.data.decode("utf-8")) if request.data else None
                calls.append((request.get_method(), request.full_url, payload))
                if request.full_url.endswith("/api/tokens"):
                    return Response({"token": "test-token"})
                if request.get_method() == "GET" and request.full_url.endswith("/api/nginx/proxy-hosts"):
                    return Response([{"id": 41, "domain_names": ["forgenex.nexgestion.es"]}])
                if request.get_method() == "PUT" and request.full_url.endswith("/api/nginx/proxy-hosts/41"):
                    return Response({"id": 41})
                raise AssertionError(f"Petición inesperada: {request.get_method()} {request.full_url}")

        with patch("ops.services.edge.urllib.request.build_opener", return_value=Opener()):
            ok, message = edge.npmplus_publish_proxy(
                {
                    "NPMPLUS_ENABLED": "1",
                    "NPMPLUS_BASE_URL": "https://npmplus.test",
                    "NPMPLUS_EMAIL": "ops@example.test",
                    "NPMPLUS_PASSWORD": "test-password",
                    "NPMPLUS_AUTO_TLS": "0",
                },
                domain="forgenex.nexgestion.es",
                target_host="127.0.0.1",
                target_port="8180",
            )

        self.assertTrue(ok, message)
        self.assertIn(("PUT", "https://npmplus.test/api/nginx/proxy-hosts/41", {"domain_names": ["forgenex.nexgestion.es"], "forward_scheme": "http", "forward_host": "127.0.0.1", "forward_port": 8180, "block_exploits": True, "allow_websocket_upgrade": True}), calls)
        self.assertFalse(any(method == "POST" and url.endswith("/api/nginx/proxy-hosts") for method, url, _payload in calls))

    def test_republish_all_tenant_edges_reconciles_every_existing_tenant(self) -> None:
        with tempfile.TemporaryDirectory() as tmp_raw:
            root = Path(tmp_raw)
            for slug in ("forgenex", "pepe"):
                tenant = root / slug
                tenant.mkdir()
                (tenant / "docker-compose.yml").write_text("services: {}\n", encoding="utf-8")
                (tenant / ".env.crm").write_text("TENANT_DOMAIN=example.test\nTENANT_PORT=8180\n", encoding="utf-8")
            context = StackContext(stack_root=root, python_bin=Path(sys.executable))
            with patch("ops.services.crm.reconcile_tenant_edge", return_value=(True, "edge ok")) as reconcile:
                result = crm.republish_all_tenant_edges(context, base_dir=root)

        self.assertEqual(0, result)
        self.assertEqual(2, reconcile.call_count)

    def test_publish_edge_all_routes_to_batch_reconciliation(self) -> None:
        args = type("Args", (), {"base_dir": "/tmp/tenants", "all": True, "tenant": None})()
        context = StackContext(stack_root=Path("/tmp"), python_bin=Path(sys.executable))
        with patch("ops.commands.crm.republish_all_tenant_edges", return_value=0) as publish_all:
            self.assertEqual(0, crm_command.handle_publish_edge(args, context))

        publish_all.assert_called_once_with(context, base_dir=Path("/tmp/tenants"))

    def test_store_smtp_sync_copies_only_smtp_values(self) -> None:
        with tempfile.TemporaryDirectory() as tmp_raw:
            env_path = Path(tmp_raw) / ".env"
            env_path.write_text("STORE_HOST=store.test\n", encoding="utf-8")
            store._sync_store_smtp_env(env_path, {"SMTP_HOST": "smtp.test", "SMTP_PASS": "smtp-secret", "CLOUDFLARE_API_TOKEN": "not-copied"})
            values = env_path.read_text(encoding="utf-8")

        self.assertIn("STORE_SMTP_HOST=smtp.test", values)
        self.assertIn("STORE_SMTP_PASS=smtp-secret", values)
        self.assertNotIn("CLOUDFLARE_API_TOKEN", values)

    def test_labs_database_credentials_replace_placeholder_without_using_root(self) -> None:
        name, user, password = labs._labs_database_credentials(
            "mysql://modules_lab:<password>@mariadb:3306/modules_lab"
        )

        self.assertEqual(("modules_lab", "modules_lab"), (name, user))
        self.assertEqual(32, len(password))
        self.assertNotEqual("root", user)
        self.assertRegex(password, r"^[A-Za-z0-9_-]+$")

    def test_labs_database_credentials_reuse_dedicated_url(self) -> None:
        self.assertEqual(
            ("modules_lab", "labs_app", "secret-value"),
            labs._labs_database_credentials("mysql://labs_app:secret-value@mariadb:3306/modules_lab"),
        )

    def test_labs_database_env_is_provisioned_from_infra_root(self) -> None:
        with tempfile.TemporaryDirectory() as tmp_raw:
            root = Path(tmp_raw)
            context = self._context(root)
            (root / "labs").mkdir()
            env_path = root / "labs" / ".env"
            env_path.write_text("DATABASE_URL=mysql://modules_lab:<password>@mariadb:3306/modules_lab\n", encoding="utf-8")
            with patch("ops.services.labs._provision_labs_database") as provision:
                labs._ensure_labs_database_env(context, {"DATABASE_URL": "mysql://modules_lab:<password>@mariadb:3306/modules_lab"})

            values = env_path.read_text(encoding="utf-8")
            self.assertIn("LABS_DB_NAME=modules_lab", values)
            self.assertIn("LABS_DB_USER=modules_lab", values)
            self.assertRegex(values, r"DATABASE_URL=mysql://modules_lab:[A-Za-z0-9_-]+@mariadb:3306/modules_lab")
            self.assertEqual("nexgestion_mariadb", provision.call_args.kwargs["mariadb_container"])
            self.assertEqual("root-secret", provision.call_args.kwargs["root_password"])
            self.assertEqual("modules_lab", provision.call_args.kwargs["db_name"])
            self.assertEqual("modules_lab", provision.call_args.kwargs["db_user"])
            self.assertNotEqual("root-secret", provision.call_args.kwargs["db_password"])

    def test_rollback_restores_previous_tenant_environment(self) -> None:
        with tempfile.TemporaryDirectory() as tmp_raw:
            tenant_dir = Path(tmp_raw)
            env_path = tenant_dir / ".env.crm"
            env_path.write_text("CRM_IMAGE=new\n", encoding="utf-8")
            with patch("ops.services.crm.run_captured", return_value=CompletedProcess([], 0)), patch(
                "ops.services.crm.wait_for_app_ready", return_value=(True, "ok")
            ):
                result = crm.rollback_tenant_runtime(tenant_dir, "CRM_IMAGE=previous\n", 10)

            self.assertEqual("CRM_IMAGE=previous\n", env_path.read_text(encoding="utf-8"))
        self.assertEqual("rollback OK", result)

    def test_module_sync_uses_live_cli_without_recreating_the_tenant(self) -> None:
        with tempfile.TemporaryDirectory() as tmp_raw:
            tenant_dir = Path(tmp_raw)
            env_path = tenant_dir / ".env.crm"
            env_path.write_text(
                "TENANT_CONTAINER_NAME=nexgestion_tenant_demo\nMODULES_ALLOWED=calendar,contracts\n",
                encoding="utf-8",
            )

            completed = CompletedProcess([], 0, "", "")
            with patch("ops.services.crm.compose_container_id", return_value="current-container"), patch(
                "ops.services.crm.named_container_id", return_value="current-container"
            ), patch("ops.services.crm.run_captured", return_value=completed) as run_captured:
                crm.synchronize_tenant_modules_runtime(tenant_dir, "contracts,calendar")

            self.assertIn("MODULES_ALLOWED=calendar,contracts\n", env_path.read_text(encoding="utf-8"))
            self.assertEqual(
                [
                    "docker", "compose", "--env-file", ".env.crm", "exec", "-T", "app",
                    "php", "bin/sync_tenant_module_entitlements.php", "--modules=calendar,contracts",
                ],
                run_captured.call_args.args[0],
            )

    def test_module_sync_refuses_name_conflict_before_changing_tenant_env(self) -> None:
        with tempfile.TemporaryDirectory() as tmp_raw:
            tenant_dir = Path(tmp_raw)
            env_path = tenant_dir / ".env.crm"
            original = "TENANT_CONTAINER_NAME=nexgestion_tenant_demo\nMODULES_ALLOWED=calendar\n"
            env_path.write_text(original, encoding="utf-8")

            with patch("ops.services.crm.compose_container_id", return_value="compose-container"), patch(
                "ops.services.crm.named_container_id", return_value="foreign-container"
            ):
                with self.assertRaisesRegex(RuntimeError, "proteger el CRM"):
                    crm.synchronize_tenant_modules_runtime(tenant_dir, "calendar,contracts")

            self.assertEqual(original, env_path.read_text(encoding="utf-8"))

    def test_module_sync_restores_previous_entitlements_after_live_cli_failure(self) -> None:
        with tempfile.TemporaryDirectory() as tmp_raw:
            tenant_dir = Path(tmp_raw)
            env_path = tenant_dir / ".env.crm"
            original = "TENANT_CONTAINER_NAME=nexgestion_tenant_demo\nMODULES_ALLOWED=calendar\n"
            env_path.write_text(original, encoding="utf-8")
            failed_sync = CompletedProcess([], 1, "", "module migration failed")
            restored_sync = CompletedProcess([], 0, "", "")

            with patch("ops.services.crm.compose_container_id", return_value="previous-container"), patch(
                "ops.services.crm.named_container_id", return_value="previous-container"
            ), patch("ops.services.crm.run_captured", side_effect=[failed_sync, restored_sync]) as run_captured:
                with self.assertRaisesRegex(RuntimeError, "derechos anteriores"):
                    crm.synchronize_tenant_modules_runtime(tenant_dir, "calendar,contracts")

            self.assertEqual(original, env_path.read_text(encoding="utf-8"))
            self.assertEqual(
                [
                    "docker", "compose", "--env-file", ".env.crm", "exec", "-T", "app",
                    "php", "bin/sync_tenant_module_entitlements.php", "--modules=calendar,contracts",
                ],
                run_captured.call_args_list[0].args[0],
            )
            self.assertEqual(
                [
                    "docker", "compose", "--env-file", ".env.crm", "exec", "-T", "app",
                    "php", "bin/sync_tenant_module_entitlements.php", "--modules=calendar",
                ],
                run_captured.call_args_list[1].args[0],
            )

    def test_ensure_infra_waits_for_the_requested_mariadb_container(self) -> None:
        with tempfile.TemporaryDirectory() as tmp_raw:
            context = self._context(Path(tmp_raw))
            with patch("ops.services.crm.infra_up", return_value=0) as infra_up, patch(
                "ops.services.crm.wait_for_mariadb_ready"
            ) as wait:
                config = crm.ensure_infra_ready(
                    context,
                    mariadb_container="mariadb-custom",
                    mariadb_root_password="root-secret",
                )

        self.assertEqual("root-secret", config["MARIADB_ROOT_PASSWORD"])
        infra_up.assert_called_once_with(context, pull=False, recreate=False, no_recreate=True)
        wait.assert_called_once_with("mariadb-custom", "root-secret")

    def test_mariadb_wait_fails_without_exposing_root_password(self) -> None:
        failed_ping = CompletedProcess([], 1, stdout="", stderr="socket unavailable")
        with patch("ops.services.crm.subprocess.run", return_value=failed_ping):
            with self.assertRaisesRegex(RuntimeError, "mariadb-test") as error:
                crm.wait_for_mariadb_ready("mariadb-test", "root-secret", timeout_s=0)

        self.assertNotIn("root-secret", str(error.exception))

    def test_interactive_deploy_shows_domain_resolved_from_environment(self) -> None:
        with tempfile.TemporaryDirectory() as tmp_raw:
            root = Path(tmp_raw)
            context = self._context(root)
            (root / ".env.tools").write_text("OPS_TENANT_BASE_DOMAIN=example.test\n", encoding="utf-8")
            with patch("builtins.input", side_effect=["2", "iberlux", "", "admin@example.test", "secret123"]):
                command = cli.interactive_menu(context)

        self.assertEqual("iberlux.example.test", command[command.index("--domain") + 1])
        self.assertNotIn("--reset-existing", command)

    def test_console_deploy_rejects_short_admin_password_before_infra(self) -> None:
        with tempfile.TemporaryDirectory() as tmp_raw:
            root = Path(tmp_raw)
            context = self._context(root)
            args = cli.build_parser().parse_args([
                "crm",
                "deploy",
                "--tenant-slug",
                "iberlux",
                "--admin-email",
                "admin@example.test",
                "--admin-password",
                "short",
            ])
            with patch("ops.commands.crm.resolve_infra_config") as resolve_infra, patch("ops.commands.crm.deploy_tenant") as deploy:
                with self.assertRaisesRegex(SystemExit, "al menos 8 caracteres"):
                    crm_command.handle_deploy(args, context)

        resolve_infra.assert_not_called()
        deploy.assert_not_called()

    def test_interactive_deploy_reprompts_short_admin_password(self) -> None:
        with tempfile.TemporaryDirectory() as tmp_raw:
            root = Path(tmp_raw)
            context = self._context(root)
            (root / ".env.tools").write_text("OPS_TENANT_BASE_DOMAIN=example.test\n", encoding="utf-8")
            with patch("builtins.input", side_effect=["2", "iberlux", "", "admin@example.test", "short", "secret123"]):
                command = cli.interactive_menu(context)

        self.assertEqual("secret123", command[command.index("--admin-password") + 1])

    def test_interactive_deploy_requires_confirmation_before_replacing_tenant(self) -> None:
        with tempfile.TemporaryDirectory() as tmp_raw:
            root = Path(tmp_raw)
            context = self._context(root)
            (root / "tenants" / "iberlux").mkdir(parents=True)
            with patch("builtins.input", side_effect=["2", "iberlux", "", "admin@example.test", "secret123", "s"]):
                command = cli.interactive_menu(context)

        self.assertIn("--reset-existing", command)

    def test_interactive_deploy_keeps_existing_tenant_when_replacement_is_declined(self) -> None:
        with tempfile.TemporaryDirectory() as tmp_raw:
            root = Path(tmp_raw)
            context = self._context(root)
            (root / "tenants" / "iberlux").mkdir(parents=True)
            with patch("builtins.input", side_effect=["2", "iberlux", "", "admin@example.test", "secret123", "n"]):
                with self.assertRaisesRegex(SystemExit, "no se ha modificado"):
                    cli.interactive_menu(context)


if __name__ == "__main__":
    unittest.main()
