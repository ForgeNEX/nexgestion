from __future__ import annotations

import sys
import tempfile
import unittest
from pathlib import Path
from subprocess import CompletedProcess
from unittest.mock import patch

sys.path.insert(0, str(Path(__file__).resolve().parents[2]))

from ops.context import StackContext
from ops.services import crm


class TenantPoolTests(unittest.TestCase):
    """Un slot de reserva es un tenant completo que NO se publica.

    Estas pruebas no comprueban docker -no hay docker aqui, y mockearlo solo
    probaria el mock-. Comprueban las DECISIONES que introduce el modo pool:
    que se salta exactamente tres cosas (DNS/proxy, alta en el Store y correo)
    y ni una mas, y que el resto del aprovisionamiento -migraciones, permisos,
    admin, VAPID- se ejecuta igual, porque ese trabajo es justo el que el pool
    existe para pre-pagar.
    """

    def _context(self, root: Path) -> StackContext:
        (root / "infra").mkdir(parents=True, exist_ok=True)
        (root / "infra" / ".env").write_text("MARIADB_ROOT_PASSWORD=root-secret\n", encoding="utf-8")
        template = root / "tenant"
        template.mkdir(parents=True, exist_ok=True)
        (template / "docker-compose.yml").write_text("services: {}\n", encoding="utf-8")
        (template / ".env.crm").write_text("TENANT_SLUG=\nTENANT_DOMAIN=\n", encoding="utf-8")
        return StackContext(stack_root=root, python_bin=Path(sys.executable))

    def _deploy(self, *, pool_mode: bool, tmp: Path, **overrides):
        """Ejecuta deploy_tenant con todo lo que toca el sistema neutralizado."""
        context = self._context(tmp)
        base_dir = tmp / "tenants"
        base_dir.mkdir(parents=True, exist_ok=True)
        patches = {
            "run": patch("ops.services.crm.run", return_value=CompletedProcess([], 0, "")),
            "tools": patch(
                "ops.services.crm.resolve_tools_config",
                return_value=type("C", (), {"values": {
                    # El camino normal exige SMTP para poder avisar al cliente;
                    # el modo pool no debe llegar siquiera a mirarlo.
                    "SMTP_HOST": "smtp.test",
                    "SMTP_PORT": "587",
                    "SMTP_FROM_EMAIL": "no-reply@test",
                }})(),
            ),
            "service_cfg": patch("ops.services.crm.resolve_service_config", return_value=type("C", (), {"values": {}})()),
            "infra": patch("ops.services.crm.ensure_infra_ready", return_value={}),
            "edge_cfg": patch("ops.services.crm.tenant_edge_config", return_value={}),
            "ip": patch("ops.services.crm.detect_public_ip", return_value="203.0.113.10"),
            "port": patch("ops.services.crm.is_effective_host_port_available", return_value=True),
            "mariadb": patch("ops.services.crm.provision_mariadb_database"),
            "up": patch("ops.services.crm.compose_up_with_port_retry", return_value="8180"),
            "ready": patch("ops.services.crm.wait_for_tenant_app_ready", return_value=(True, "ok")),
            "vapid": patch("ops.services.crm.generate_vapid_in_container", return_value={}),
            "migrate": patch("ops.services.crm.run_migrations_in_container"),
            "registry": patch("ops.services.crm.run_module_registry_sync_in_container"),
            "store": patch("ops.services.crm.register_crm_in_store", return_value=(True, "ok")),
            "edge": patch("ops.services.crm.publish_tenant_edge", return_value=(True, "cf", True, "npm")),
            "mail": patch("ops.services.crm.send_email", return_value=(True, "sent")),
            "cron": patch("ops.services.crm.ensure_global_tenants_cron_scheduler"),
            "bridge": patch("ops.services.crm.ensure_labs_workspace_bridge", return_value=None),
            "perms": patch("ops.services.crm.ensure_tenant_bind_permissions"),
            "verify": patch("ops.services.crm.verify_tenant_bridge_status", return_value=("ok", "ok", {})),
        }
        started = {name: ctx.start() for name, ctx in patches.items()}
        self.addCleanup(lambda: [ctx.stop() for ctx in patches.values()])

        kwargs = dict(
            base_dir=base_dir,
            tenant_slug="acme",
            domain="acme.nexgestion.es",
            tenant_port="8180",
            admin_name="Admin",
            admin_email="admin@acme.test",
            admin_password="una-clave-larga-1",
            official_contact_name="",
            official_contact_email="",
            official_contact_phone="",
            modules_allowed="",
            mariadb_container="nexgestion_mariadb",
            mariadb_root_password="root-secret",
            db_name="crm_acme",
            db_user="crm_acme",
            db_pass="dbpass",
            reset_existing=False,
            send_email_enabled=True,
            mail_to="admin@acme.test",
            pool_mode=pool_mode,
        )
        kwargs.update(overrides)
        code = crm.deploy_tenant(context, **kwargs)
        return code, started, base_dir

    def test_pool_slot_skips_dns_store_and_mail_and_nothing_else(self) -> None:
        with tempfile.TemporaryDirectory() as tmp_raw:
            code, m, base_dir = self._deploy(pool_mode=True, tmp=Path(tmp_raw))
            # Dentro del `with`: fuera, el temporal ya no existe y la
            # comprobacion de fichero pasaria a medir el borrado, no el deploy.
            env_written = (base_dir / "acme" / ".env.crm").exists()

        self.assertEqual(0, code)
        # Lo que NO debe pasar: nada sale hacia fuera.
        m["edge"].assert_not_called()
        m["store"].assert_not_called()
        m["mail"].assert_not_called()
        # Lo que SI debe pasar: el trabajo caro queda pre-pagado.
        m["mariadb"].assert_called_once()
        m["migrate"].assert_called_once()
        m["registry"].assert_called_once()
        m["vapid"].assert_called_once()
        self.assertTrue(env_written, "el slot deja su .env.crm igual que un tenant normal")

    def test_normal_deploy_still_publishes_everything(self) -> None:
        with tempfile.TemporaryDirectory() as tmp_raw:
            code, m, _ = self._deploy(pool_mode=False, tmp=Path(tmp_raw))

        self.assertEqual(0, code)
        # DETECCION DE DANO: si el modo pool se colase en el camino normal,
        # un alta de cliente dejaria de publicar DNS y de avisar.
        m["edge"].assert_called_once()
        m["store"].assert_called_once()
        m["mail"].assert_called_once()

    def test_pool_slot_provisions_admin_and_migrations_inside_the_container(self) -> None:
        with tempfile.TemporaryDirectory() as tmp_raw:
            _, m, _ = self._deploy(pool_mode=True, tmp=Path(tmp_raw))

        executed = [call.args[0] for call in m["run"].call_args_list if call.args]
        provision = [cmd for cmd in executed if any("provision_tenant.php" in str(part) for part in cmd)]
        self.assertEqual(1, len(provision), "el slot se provisiona con el mismo script que un alta normal")

    def test_resource_key_is_opaque_lowercase_and_free_on_disk(self) -> None:
        with tempfile.TemporaryDirectory() as tmp_raw:
            base = Path(tmp_raw)
            key = crm.generate_pool_resource_key(base)
            self.assertTrue(key.startswith(crm.POOL_RESOURCE_PREFIX))
            self.assertEqual(key, key.lower(), "sirve tal cual como nombre de base de datos y de contenedor")
            self.assertRegex(key, r"^[a-z0-9]+$", "sin guiones: MariaDB y Redis lo usan sin escapar")
            self.assertTrue(crm.is_pool_resource_key(key))
            # No reutiliza una clave ya ocupada en disco.
            (base / key).mkdir()
            self.assertNotEqual(key, crm.generate_pool_resource_key(base))

    def test_a_customer_slug_is_not_mistaken_for_a_slot(self) -> None:
        for slug in ("acme", "iberlux", "cliente-2026", "nxs", "nxs-abcdefgh"):
            self.assertFalse(crm.is_pool_resource_key(slug), slug)


class TenantPoolClaimTests(unittest.TestCase):
    """Reclamar un slot cambia identidad de cliente, no identidad de recurso."""

    SLOT = "nxsabcd1234"

    def _slot(self, tmp: Path) -> tuple[StackContext, Path, Path]:
        (tmp / "infra").mkdir(parents=True, exist_ok=True)
        (tmp / "infra" / ".env").write_text("MARIADB_ROOT_PASSWORD=root-secret\n", encoding="utf-8")
        context = StackContext(stack_root=tmp, python_bin=Path(sys.executable))
        base_dir = tmp / "tenants"
        slot_dir = base_dir / self.SLOT
        slot_dir.mkdir(parents=True)
        (slot_dir / "docker-compose.yml").write_text("services: {}\n", encoding="utf-8")
        # Un slot recien llenado: identidad interna y secretos irrecuperables.
        (slot_dir / ".env.crm").write_text(
            "\n".join([
                f"TENANT_CONTAINER_NAME=nexgestion_tenant_{self.SLOT}",
                f"TENANT_SLUG={self.SLOT}",
                f"TENANT_DOMAIN={self.SLOT}.slot.invalid",
                "TENANT_PORT=8180",
                f"DB_NAME=crm_{self.SLOT}",
                f"DB_USER=crm_{self.SLOT}",
                "DB_PASS=secreto-db",
                f"REDIS_PREFIX=crm:{self.SLOT}:",
                "APP_CRYPTO_KEY=clave-de-cifrado-irrecuperable",
                "WEBPUSH_VAPID_PRIVATE_KEY=vapid-privada-irrecuperable",
                "ADMIN_EMAIL=slot+" + self.SLOT + "@invalid",
                "",
            ]),
            encoding="utf-8",
        )
        return context, base_dir, slot_dir

    def _claim(self, tmp: Path, **overrides):
        context, base_dir, slot_dir = self._slot(tmp)
        patches = {
            "run": patch("ops.services.crm.run", return_value=CompletedProcess([], 0, "")),
            "tools": patch("ops.services.crm.resolve_tools_config", return_value=type("C", (), {"values": {}})()),
            "infra": patch("ops.services.crm.resolve_infra_config", return_value=type("C", (), {"values": {}})()),
            "edge_cfg": patch("ops.services.crm.tenant_edge_config", return_value={}),
            "ip": patch("ops.services.crm.detect_public_ip", return_value="203.0.113.10"),
            "ready": patch("ops.services.crm.wait_for_tenant_app_ready", return_value=(True, "ok")),
            "edge": patch("ops.services.crm.publish_tenant_edge", return_value=(True, "cf", True, "npm")),
            "store": patch("ops.services.crm.register_crm_in_store", return_value=(True, "ok")),
            "mail": patch("ops.services.crm.send_email", return_value=(True, "sent")),
            "migrate": patch("ops.services.crm.run_migrations_in_container"),
            "registry": patch("ops.services.crm.run_module_registry_sync_in_container"),
        }
        started = {name: ctx.start() for name, ctx in patches.items()}
        self.addCleanup(lambda: [ctx.stop() for ctx in patches.values()])
        kwargs = dict(
            base_dir=base_dir,
            resource_key=self.SLOT,
            tenant_slug="acme",
            domain="acme.nexgestion.es",
            admin_name="Ana",
            admin_email="ana@acme.test",
            admin_password="una-clave-larga-1",
        )
        kwargs.update(overrides)
        code = crm.pool_claim_slot(context, **kwargs)
        return code, started, slot_dir

    def test_claim_changes_identity_of_client_not_of_resource(self) -> None:
        with tempfile.TemporaryDirectory() as tmp_raw:
            code, m, slot_dir = self._claim(Path(tmp_raw))
            env = dict(
                line.split("=", 1)
                for line in (slot_dir / ".env.crm").read_text(encoding="utf-8").splitlines()
                if "=" in line
            )
            dir_name = slot_dir.name

        self.assertEqual(0, code)
        # Cambia lo personal.
        self.assertEqual("acme", env["TENANT_SLUG"])
        self.assertEqual("acme.nexgestion.es", env["TENANT_DOMAIN"])
        self.assertEqual("https://acme.nexgestion.es", env["APP_URL"])
        self.assertEqual("ana@acme.test", env["ADMIN_EMAIL"])
        # NO cambia lo que es recurso: ni directorio, ni contenedor, ni BD,
        # ni prefijo de Redis. Ahi esta el motivo de que sea instantaneo.
        self.assertEqual(self.SLOT, dir_name)
        self.assertEqual(f"nexgestion_tenant_{self.SLOT}", env["TENANT_CONTAINER_NAME"])
        self.assertEqual(f"crm_{self.SLOT}", env["DB_NAME"])
        self.assertEqual(f"crm:{self.SLOT}:", env["REDIS_PREFIX"])

    def test_claim_preserves_secrets_that_cannot_be_regenerated(self) -> None:
        with tempfile.TemporaryDirectory() as tmp_raw:
            _, _, slot_dir = self._claim(Path(tmp_raw))
            text = (slot_dir / ".env.crm").read_text(encoding="utf-8")

        # DETECCION DE DANO: reescribir desde plantilla con write_tenant_env()
        # en vez de upsert perderia estas dos, y con APP_CRYPTO_KEY se pierde
        # todo lo que el tenant hubiera cifrado.
        self.assertIn("APP_CRYPTO_KEY=clave-de-cifrado-irrecuperable", text)
        self.assertIn("WEBPUSH_VAPID_PRIVATE_KEY=vapid-privada-irrecuperable", text)

    def test_claim_publishes_dns_and_store_because_now_there_is_a_client(self) -> None:
        with tempfile.TemporaryDirectory() as tmp_raw:
            _, m, _ = self._claim(Path(tmp_raw))

        m["edge"].assert_called_once()
        m["store"].assert_called_once()
        # El Store se indexa por la clave de recurso, que no cambia nunca, no
        # por el slug, que el cliente puede querer cambiar manana.
        self.assertEqual(self.SLOT, m["store"].call_args.kwargs["crm_id"])
        self.assertEqual("acme", m["store"].call_args.kwargs["tenant_slug"])

    def test_claim_rewrites_the_admin_with_the_same_script_as_a_normal_deploy(self) -> None:
        with tempfile.TemporaryDirectory() as tmp_raw:
            _, m, _ = self._claim(Path(tmp_raw))

        executed = [call.args[0] for call in m["run"].call_args_list if call.args]
        provision = [cmd for cmd in executed if any("provision_tenant.php" in str(p) for p in cmd)]
        self.assertEqual(1, len(provision))
        self.assertIn("--admin-email=ana@acme.test", provision[0])

    def test_a_slot_cannot_be_claimed_twice(self) -> None:
        with tempfile.TemporaryDirectory() as tmp_raw:
            _, _, slot_dir = self._claim(Path(tmp_raw))
            context = StackContext(stack_root=Path(tmp_raw), python_bin=Path(sys.executable))
            with self.assertRaises(RuntimeError) as ctx:
                crm.pool_claim_slot(
                    context,
                    base_dir=slot_dir.parent,
                    resource_key=self.SLOT,
                    tenant_slug="otro-cliente",
                    domain="otro.nexgestion.es",
                    admin_name="Otro",
                    admin_email="otro@test",
                    admin_password="una-clave-larga-2",
                )
        self.assertIn("ya esta asignado", str(ctx.exception))

    def test_modules_granted_at_claim_run_their_own_migrations(self) -> None:
        with tempfile.TemporaryDirectory() as tmp_raw:
            _, m, _ = self._claim(Path(tmp_raw), modules_allowed="informatica_ti,energia")
        # Un modulo autorizado al reclamar puede traer migraciones que el slot
        # no aplico al nacer, porque entonces no lo tenia activo.
        m["migrate"].assert_called_once()
        m["registry"].assert_called_once()

    def test_a_slot_without_modules_does_not_run_migrations_again(self) -> None:
        with tempfile.TemporaryDirectory() as tmp_raw:
            _, m, _ = self._claim(Path(tmp_raw))
        m["migrate"].assert_not_called()


class TenantPoolRetireTests(unittest.TestCase):
    """Retirar un slot es destructivo: borra contenedor, base de datos y
    carpeta. La unica propiedad que importa de verdad aqui es que NUNCA pueda
    tocar el CRM de un cliente."""

    def _write(self, tmp: Path, name: str, *, slug: str, domain: str) -> Path:
        d = tmp / "tenants" / name
        d.mkdir(parents=True)
        (d / "docker-compose.yml").write_text("services: {}\n", encoding="utf-8")
        (d / ".env.crm").write_text(
            f"TENANT_SLUG={slug}\nTENANT_DOMAIN={domain}\n"
            f"TENANT_CONTAINER_NAME=nexgestion_tenant_{name}\nDB_NAME=crm_{name}\nDB_USER=crm_{name}\n",
            encoding="utf-8",
        )
        return d

    def _context(self, tmp: Path) -> StackContext:
        (tmp / "infra").mkdir(parents=True, exist_ok=True)
        (tmp / "infra" / ".env").write_text("MARIADB_ROOT_PASSWORD=root-secret\n", encoding="utf-8")
        return StackContext(stack_root=tmp, python_bin=Path(sys.executable))

    def test_an_unclaimed_slot_is_recognised(self) -> None:
        with tempfile.TemporaryDirectory() as raw:
            tmp = Path(raw)
            self._write(tmp, "nxsabcd1234", slug="nxsabcd1234", domain="nxsabcd1234.slot.invalid")
            ok, reason = crm.pool_slot_is_unclaimed(tmp / "tenants", "nxsabcd1234")
        self.assertTrue(ok, reason)

    def test_a_claimed_tenant_is_never_retired_not_even_with_force(self) -> None:
        with tempfile.TemporaryDirectory() as raw:
            tmp = Path(raw)
            # Un slot ya asignado a un cliente: slug real y dominio publicado.
            target = self._write(tmp, "nxsabcd1234", slug="iberlux", domain="iberlux.nexgestion.es")
            context = self._context(tmp)
            with patch("ops.services.crm.destroy_existing_tenant") as destroy:
                for force in (False, True):
                    with self.assertRaises(RuntimeError) as ctx:
                        crm.pool_retire_slot(
                            context,
                            base_dir=tmp / "tenants",
                            resource_key="nxsabcd1234",
                            mariadb_container="nexgestion_mariadb",
                            mariadb_root_password="root-secret",
                            force=force,
                        )
                    self.assertIn("iberlux", str(ctx.exception))
            destroy.assert_not_called()
            self.assertTrue(target.exists(), "no se ha tocado un solo fichero del cliente")

    def test_a_published_domain_alone_is_enough_to_refuse(self) -> None:
        """Se exigen las DOS marcas. Si una sola se perdiera, la otra frena."""
        with tempfile.TemporaryDirectory() as raw:
            tmp = Path(raw)
            # Slug aun de slot, pero dominio ya publicado: algo no cuadra.
            self._write(tmp, "nxsabcd1234", slug="nxsabcd1234", domain="cliente.nexgestion.es")
            ok, reason = crm.pool_slot_is_unclaimed(tmp / "tenants", "nxsabcd1234")
        self.assertFalse(ok)
        self.assertIn("dominio publicado", reason)

    def test_a_missing_slot_is_refused_instead_of_assumed(self) -> None:
        with tempfile.TemporaryDirectory() as raw:
            ok, reason = crm.pool_slot_is_unclaimed(Path(raw) / "tenants", "nxsnoexiste1")
        self.assertFalse(ok)
        self.assertIn("No existe", reason)

    def test_retiring_a_real_unclaimed_slot_destroys_it(self) -> None:
        with tempfile.TemporaryDirectory() as raw:
            tmp = Path(raw)
            self._write(tmp, "nxsabcd1234", slug="nxsabcd1234", domain="nxsabcd1234.slot.invalid")
            context = self._context(tmp)
            with patch("ops.services.crm.destroy_existing_tenant") as destroy:
                code = crm.pool_retire_slot(
                    context,
                    base_dir=tmp / "tenants",
                    resource_key="nxsabcd1234",
                    mariadb_container="nexgestion_mariadb",
                    mariadb_root_password="root-secret",
                )
        self.assertEqual(0, code)
        destroy.assert_called_once()
        # Se le pasa la clave de recurso, no un slug inventado: es lo que da
        # nombre al contenedor y a la base de datos que hay que borrar.
        self.assertEqual("nxsabcd1234", destroy.call_args.kwargs["tenant_slug"])

    def test_a_broken_slot_without_marks_needs_force(self) -> None:
        with tempfile.TemporaryDirectory() as raw:
            tmp = Path(raw)
            # Un llenado que murio antes de escribir el dominio marcador.
            self._write(tmp, "nxsroto00001", slug="nxsroto00001", domain="")
            context = self._context(tmp)
            with patch("ops.services.crm.destroy_existing_tenant") as destroy:
                with self.assertRaises(RuntimeError):
                    crm.pool_retire_slot(
                        context, base_dir=tmp / "tenants", resource_key="nxsroto00001",
                        mariadb_container="c", mariadb_root_password="p",
                    )
                destroy.assert_not_called()
                crm.pool_retire_slot(
                    context, base_dir=tmp / "tenants", resource_key="nxsroto00001",
                    mariadb_container="c", mariadb_root_password="p", force=True,
                )
                destroy.assert_called_once()


class TenantPoolCostTests(unittest.TestCase):
    """Lo que hace que reclamar sea rapido es lo que NO hace.

    Estas pruebas fijan el coste, no el comportamiento. Son las que se caen el
    dia que alguien anada al reclamo un `pull`, un arranque en frio o un
    `CREATE DATABASE` sin darse cuenta de que con eso el pool deja de servir
    para nada: volveria a tardar lo mismo que un despliegue completo.
    """

    SLOT = "nxsabcd1234"

    def _claimed_commands(self, **overrides) -> list[list[str]]:
        issued: list[list[str]] = []

        def _capture(cmd, **kwargs):
            issued.append([str(part) for part in cmd])
            return CompletedProcess(cmd, 0, "")

        with tempfile.TemporaryDirectory() as raw:
            tmp = Path(raw)
            (tmp / "infra").mkdir(parents=True)
            (tmp / "infra" / ".env").write_text("MARIADB_ROOT_PASSWORD=x\n", encoding="utf-8")
            context = StackContext(stack_root=tmp, python_bin=Path(sys.executable))
            slot = tmp / "tenants" / self.SLOT
            slot.mkdir(parents=True)
            (slot / "docker-compose.yml").write_text("services: {}\n", encoding="utf-8")
            (slot / ".env.crm").write_text(
                f"TENANT_CONTAINER_NAME=nexgestion_tenant_{self.SLOT}\nTENANT_SLUG={self.SLOT}\n"
                f"TENANT_DOMAIN={self.SLOT}.slot.invalid\nTENANT_PORT=8180\n"
                f"DB_NAME=crm_{self.SLOT}\nDB_USER=crm_{self.SLOT}\nDB_PASS=p\n",
                encoding="utf-8",
            )
            patches = [
                patch("ops.services.crm.run", side_effect=_capture),
                patch("ops.services.crm.resolve_tools_config", return_value=type("C", (), {"values": {}})()),
                patch("ops.services.crm.resolve_infra_config", return_value=type("C", (), {"values": {}})()),
                patch("ops.services.crm.tenant_edge_config", return_value={}),
                patch("ops.services.crm.detect_public_ip", return_value="203.0.113.10"),
                patch("ops.services.crm.wait_for_tenant_app_ready", return_value=(True, "ok")),
                patch("ops.services.crm.publish_tenant_edge", return_value=(True, "cf", True, "npm")),
                patch("ops.services.crm.register_crm_in_store", return_value=(True, "ok")),
                patch("ops.services.crm.send_email", return_value=(True, "ok")),
                patch("ops.services.crm.run_migrations_in_container"),
                patch("ops.services.crm.run_module_registry_sync_in_container"),
            ]
            for item in patches:
                item.start()
            try:
                kwargs = dict(
                    base_dir=tmp / "tenants",
                    resource_key=self.SLOT,
                    tenant_slug="acme",
                    domain="acme.nexgestion.es",
                    admin_name="Ana",
                    admin_email="ana@acme.test",
                    admin_password="una-clave-larga-1",
                )
                kwargs.update(overrides)
                crm.pool_claim_slot(context, **kwargs)
            finally:
                for item in patches:
                    item.stop()
        return issued

    def test_claiming_never_pulls_an_image(self) -> None:
        for cmd in self._claimed_commands():
            self.assertNotIn("pull", cmd, f"reclamar no descarga imagen: {cmd}")

    def test_claiming_never_touches_the_database_server(self) -> None:
        issued = self._claimed_commands()
        joined = " ".join(" ".join(cmd) for cmd in issued).upper()
        # La base del slot ya existe y conserva su nombre: crear otra seria
        # haber renombrado el recurso, que es justo lo que este diseno evita.
        self.assertNotIn("CREATE DATABASE", joined)
        self.assertNotIn("DROP DATABASE", joined)
        # Y no se abre un cliente de administracion contra MariaDB. Ojo: que
        # `--db-host=mariadb` aparezca en la linea de provision_tenant.php es
        # correcto, es el nombre de red del contenedor compartido; lo que no
        # puede haber es un `docker exec <mariadb> mariadb -uroot`.
        for cmd in issued:
            self.assertNotIn("mariadb", cmd, f"reclamar no ejecuta nada en el servidor de base de datos: {cmd}")
            self.assertFalse(any(str(part).startswith("-uroot") for part in cmd), cmd)

    def test_claiming_restarts_the_container_exactly_once(self) -> None:
        ups = [cmd for cmd in self._claimed_commands() if "up" in cmd and "-d" in cmd]
        self.assertEqual(1, len(ups), "un solo reinicio: mas de uno serian segundos regalados")
        self.assertIn("--force-recreate", ups[0])

    def test_claiming_without_modules_is_two_docker_steps(self) -> None:
        issued = self._claimed_commands()
        # Reinicio + reescritura del admin. Nada mas. Ese es el coste real de
        # un alta cuando hay un slot esperando.
        self.assertEqual(2, len(issued), [" ".join(c) for c in issued])
        self.assertIn("--force-recreate", issued[0])
        self.assertTrue(any("provision_tenant.php" in part for part in issued[1]))

    def test_granting_modules_at_claim_costs_one_extra_step(self) -> None:
        issued = self._claimed_commands(modules_allowed="informatica_ti")
        # Activar modulos anade activate_tenant_modules.php. Las migraciones y
        # el sync van aparte y estan mockeados, asi que no cuentan aqui.
        self.assertEqual(3, len(issued), [" ".join(c) for c in issued])
        self.assertTrue(any("activate_tenant_modules.php" in part for part in issued[2]))


if __name__ == "__main__":
    unittest.main(verbosity=2)
