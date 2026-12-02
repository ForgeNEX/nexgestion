from __future__ import annotations

import os
import re
import subprocess
import sys
import unittest
from pathlib import Path

CP_DIR = Path(__file__).resolve().parents[1]
DOCKER_DIR = CP_DIR.parent

POOL_KEYS = {
    "CP_TENANT_POOL_ENABLED": "0",
    "CP_TENANT_POOL_TARGET_SIZE": "2",
    "CP_TENANT_POOL_MAX_AGE_DAYS": "14",
    "CP_TENANT_POOL_PRELOADED_MODULES": "",
    "CP_TENANT_POOL_ONLY_OWN_ZONE": "1",
    "CP_TENANT_POOL_FAILURE_BRAKE": "3",
}


def _parse_env(path: Path) -> dict[str, str]:
    values: dict[str, str] = {}
    for raw in path.read_text(encoding="utf-8").splitlines():
        line = raw.strip()
        if not line or line.startswith("#") or "=" not in line:
            continue
        key, value = line.split("=", 1)
        values[key.strip()] = value.strip()
    return values


class TenantPoolEnvContractTests(unittest.TestCase):
    """El contrato de configuracion del pool, de punta a punta.

    Se comprueba sobre `.env.example`, que es el fichero versionado; el `.env`
    real no esta en git y no existe fuera de la maquina donde se edita. Lo que
    se mide es que las claves esten documentadas, que el codigo las lea, y
    sobre todo que los valores por defecto dejen el pool APAGADO: desplegar
    esto no puede cambiar el comportamiento de nadie hasta que alguien lo
    encienda a proposito.
    """

    def test_every_pool_key_is_documented_in_the_example(self) -> None:
        values = _parse_env(CP_DIR / ".env.example")
        for key, expected in POOL_KEYS.items():
            self.assertIn(key, values, f"{key} falta en .env.example: nadie sabria que existe")
            self.assertEqual(expected, values[key], f"{key} documenta un valor distinto del previsto")

    def test_the_documented_defaults_leave_the_pool_off(self) -> None:
        values = _parse_env(CP_DIR / ".env.example")
        self.assertEqual("0", values["CP_TENANT_POOL_ENABLED"])

    def test_the_code_reads_those_keys_into_the_intended_values(self) -> None:
        """Importa app.py con esas variables y comprueba a que resuelven.

        Es el eslabon que ninguna revision a ojo cubre: que la cadena
        fichero -> systemd -> os.environ -> app.py acabe en el valor correcto,
        incluida la cadena vacia de PRELOADED_MODULES, que no puede reventar.
        """
        child = dict(os.environ)
        child.update(POOL_KEYS)
        child["PYTHONPATH"] = str(CP_DIR)
        code = (
            "import json, app;"
            "print('R'+json.dumps({"
            "'e': app.CP_TENANT_POOL_ENABLED,"
            "'t': app.CP_TENANT_POOL_TARGET_SIZE,"
            "'m': app.CP_TENANT_POOL_MAX_AGE_DAYS,"
            "'p': app.CP_TENANT_POOL_PRELOADED_MODULES,"
            "'z': app.CP_TENANT_POOL_ONLY_OWN_ZONE,"
            "'b': app.CP_TENANT_POOL_FAILURE_BRAKE}))"
        )
        result = subprocess.run(
            [sys.executable, "-c", code], capture_output=True, text=True, env=child, cwd=str(CP_DIR), timeout=180
        )
        payload = next((line[1:] for line in result.stdout.splitlines() if line.startswith("R{")), "")
        self.assertTrue(payload, f"app.py no arranco con el entorno del pool:\n{result.stderr[-800:]}")
        import json

        got = json.loads(payload)
        self.assertIs(False, got["e"], "con ENABLED=0 el pool tiene que quedar APAGADO")
        self.assertEqual(2, got["t"])
        self.assertEqual(14, got["m"])
        self.assertEqual("", got["p"], "la lista vacia de modulos no puede reventar ni volverse None")
        self.assertIs(True, got["z"])
        self.assertEqual(3, got["b"])

    def test_the_code_default_is_off_when_nobody_configures_anything(self) -> None:
        """Si alguien despliega el codigo y olvida anadir las claves al .env.

        Esto se comprueba sobre el FUENTE y no en ejecucion, y el motivo
        importa: `app.py` carga `docker/control_plane/.env` el mismo al
        importarse (`load_env_file(ENV_FILE)`, app.py:176), asi que en esta
        maquina siempre hay un valor de fichero y el defecto del codigo nunca
        llega a usarse. Quitar la variable del entorno no basta para
        ejercitarlo; lo unico que queda es leer el literal.

        La cadena real de precedencia, util para operar: variable de entorno
        (systemd EnvironmentFile o un `export` en la shell) gana al fichero
        `.env`, y el fichero gana al defecto del codigo.
        """
        source = (CP_DIR / "app.py").read_text(encoding="utf-8")
        match = re.search(
            r'CP_TENANT_POOL_ENABLED\s*=\s*\(os\.environ\.get\(\s*"CP_TENANT_POOL_ENABLED"\s*,\s*"([^"]*)"',
            source,
        )
        self.assertIsNotNone(match, "no se encontro el defecto de CP_TENANT_POOL_ENABLED en app.py")
        self.assertEqual(
            "0",
            match.group(1),
            "sin configuracion ninguna, el pool tiene que quedarse APAGADO",
        )

    def test_the_env_file_is_read_by_the_app_itself_not_only_by_systemd(self) -> None:
        """Doble via a proposito: aunque systemd no pase las variables, el
        panel lee su propio .env. Esto es lo que evita que un despliegue con
        la unidad de systemd mal puesta arranque con valores inesperados."""
        source = (CP_DIR / "app.py").read_text(encoding="utf-8")
        self.assertIn("load_env_file(ENV_FILE)", source)
        self.assertIn("if k not in os.environ:", source, "el entorno tiene que ganar al fichero, no al reves")

    def test_the_switch_actually_switches(self) -> None:
        child = dict(os.environ)
        child.update(POOL_KEYS)
        child["CP_TENANT_POOL_ENABLED"] = "1"
        child["PYTHONPATH"] = str(CP_DIR)
        result = subprocess.run(
            [sys.executable, "-c", "import app; print('ON' if app.CP_TENANT_POOL_ENABLED else 'OFF')"],
            capture_output=True, text=True, env=child, cwd=str(CP_DIR), timeout=180,
        )
        self.assertIn("ON", result.stdout, result.stderr[-800:])


class TenantEnvTemplateContractTests(unittest.TestCase):
    """La plantilla de tenant tiene que producir TENANT_SLUG y TENANT_DOMAIN.

    De esas dos claves dependen las etiquetas de Docker -lo unico que hace
    legible un `docker ps` con nombres opacos- y, mucho mas importante, la
    guarda de `pool-retire`, que decide si un directorio tiene un cliente
    dentro antes de destruirlo.

    Importa probarlo con `.env.crm.example` y no con `.env.crm`: el segundo no
    esta en git, asi que una instalacion nueva usa el primero, y el primero NO
    declara esas dos claves. Funciona porque `write_tenant_env()` anade las que
    falten; si algun dia dejara de anadirlas, esto se cae.
    """

    def test_identity_keys_are_written_even_when_the_template_lacks_them(self) -> None:
        import shutil
        import tempfile

        sys.path.insert(0, str(DOCKER_DIR))
        from ops.context import StackContext
        from ops.services import crm

        tmp = Path(tempfile.mkdtemp())
        template = tmp / "tenant"
        template.mkdir(parents=True)
        shutil.copy2(DOCKER_DIR / "tenant" / ".env.crm.example", template / ".env.crm.example")
        shutil.copy2(DOCKER_DIR / "tenant" / ".env.override", template / ".env.override")
        context = StackContext(stack_root=tmp, python_bin=Path(sys.executable))

        self.assertEqual(".env.crm.example", crm.tenant_base_env_path(context).name)

        out = tmp / "salida.env"
        crm.write_tenant_env(context, out, {
            "TENANT_SLUG": "nxsabcd1234",
            "TENANT_DOMAIN": "nxsabcd1234.slot.invalid",
        })
        written = _parse_env(out)
        self.assertEqual("nxsabcd1234", written.get("TENANT_SLUG"))
        self.assertEqual("nxsabcd1234.slot.invalid", written.get("TENANT_DOMAIN"))

    def test_the_shared_override_cannot_hijack_a_tenant_identity(self) -> None:
        override = _parse_env(DOCKER_DIR / "tenant" / ".env.override")
        # El override se aplica a TODOS los tenants. Si declarase el slug o el
        # dominio, todos compartirian identidad y el pool repartiria clones.
        for forbidden in ("TENANT_SLUG", "TENANT_DOMAIN", "APP_URL", "TENANT_CONTAINER_NAME", "DB_NAME"):
            self.assertNotIn(forbidden, override, f"{forbidden} no puede vivir en .env.override")


if __name__ == "__main__":
    unittest.main(verbosity=2)
