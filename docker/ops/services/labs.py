from __future__ import annotations

import json
import re
import secrets
import shutil
import string
from pathlib import Path
from urllib.parse import quote, unquote, urlparse

from ..config import resolve_infra_config
from ..context import StackContext
from ..env import parse_env_file
from ..paths import tenants_base_dir
from ..shell import run
from .crm import ensure_labs_workspace_bridge
from .edge import cloudflare_upsert_a_record, detect_public_ip, npmplus_publish_proxy
from .infra import infra_up


def deploy_labs(context: StackContext, *, pull: bool = True, force_recreate: bool = False, skip_infra: bool = False, skip_edge: bool = False) -> int:
    if not skip_infra:
        code = infra_up(context)
        if code != 0:
            return code
    _ensure_env_file(context.labs_dir / ".env", context.labs_dir / ".env.example")
    labs_env = parse_env_file(context.labs_dir / ".env")
    _ensure_labs_database_env(context, labs_env)
    labs_env = parse_env_file(context.labs_dir / ".env")
    _ensure_labs_data_path(context, labs_env)
    _ensure_shared_network((labs_env.get("LABS_NETWORK") or "nexgestion_shared").strip() or "nexgestion_shared")
    write_runtime_manifest(context, labs_env)
    sync_existing_tenant_bridges(context, labs_env)
    if pull:
        result = run(["docker", "compose", "--env-file", ".env", "pull"], cwd=context.labs_dir)
        if result.returncode != 0:
            return int(result.returncode)
    cmd = ["docker", "compose", "--env-file", ".env", "up", "-d"]
    if force_recreate:
        cmd.extend(["--force-recreate", "--remove-orphans"])
    result = run(cmd, cwd=context.labs_dir)
    if result.returncode != 0:
        return int(result.returncode)
    run(["docker", "compose", "--env-file", ".env", "ps"], cwd=context.labs_dir)
    if skip_edge:
        return 0
    return publish_labs_edge(context)


def restart_labs(context: StackContext) -> int:
    return int(run(["docker", "compose", "--env-file", ".env", "restart", "module_lab"], cwd=context.labs_dir).returncode)


def labs_logs(context: StackContext) -> int:
    return int(run(["docker", "compose", "--env-file", ".env", "logs", "-f", "module_lab"], cwd=context.labs_dir).returncode)


def publish_labs_edge(context: StackContext) -> int:
    labs_env = parse_env_file(context.labs_dir / ".env")
    infra_env = resolve_infra_config(context).values
    domains = collect_edge_domains(labs_env)
    host_port = (labs_env.get("LABS_HOST_PORT") or "3210").strip() or "3210"
    public_ip = detect_public_ip()
    code = 0
    for domain in domains:
        cf_ok, cf_msg = cloudflare_upsert_a_record(infra_env, domain, public_ip)
        print(f"[cloudflare] {domain}: {cf_msg}")
        npm_ok, npm_msg = npmplus_publish_proxy(infra_env, domain=domain, target_host="127.0.0.1", target_port=host_port, expected_public_ip=public_ip)
        print(f"[npmplus] {domain}: {npm_msg}")
        if not cf_ok or not npm_ok:
            code = 1
    return code


def collect_edge_domains(labs_env: dict[str, str]) -> list[str]:
    domains: list[str] = []
    public_url = (labs_env.get("LABS_PUBLIC_BASE_URL") or "").strip()
    if public_url:
        parsed = urlparse(public_url)
        host = (parsed.hostname or "").strip().lower()
        if host:
            domains.append(host)
    legacy_host = (labs_env.get("LABS_HOST") or "").strip().lower()
    if legacy_host:
        domains.append(legacy_host)
    extra = (labs_env.get("LABS_EDGE_DOMAINS") or "").strip()
    if extra:
        for item in extra.split(","):
            domain = item.strip().lower()
            if domain:
                domains.append(domain)
    unique: list[str] = []
    seen: set[str] = set()
    for domain in domains:
        if domain and domain not in seen:
            unique.append(domain)
            seen.add(domain)
    return unique


def write_runtime_manifest(context: StackContext, labs_env: dict[str, str] | None = None) -> None:
    labs_env = labs_env or parse_env_file(context.labs_dir / ".env")
    public_url = (labs_env.get("LABS_PUBLIC_BASE_URL") or "").strip()
    parsed = urlparse(public_url) if public_url else None
    payload = {
        "service": "module_lab",
        "public_base_url": public_url,
        "public_host": (parsed.hostname or "") if parsed else "",
        "standalone_entry_url": f"{public_url.rstrip('/')}/" if public_url else "",
        "edge_domains": collect_edge_domains(labs_env),
        "host_port": (labs_env.get("LABS_HOST_PORT") or "3210").strip() or "3210",
        "network": (labs_env.get("LABS_NETWORK") or "nexgestion_shared").strip() or "nexgestion_shared",
        "tenants_root": (labs_env.get("MODULES_LAB_TENANTS_ROOT") or "/workspace/tenants").strip() or "/workspace/tenants",
        "tenants_mount_path": (labs_env.get("LABS_TENANTS_MOUNT_PATH") or "/srv/nexgestion/tenants").strip() or "/srv/nexgestion/tenants",
        "sandbox_root": (labs_env.get("MODULES_LAB_SANDBOX_ROOT") or "/workspace/sandboxes").strip() or "/workspace/sandboxes",
        "shell_command": (labs_env.get("MODULES_LAB_SHELL_COMMAND") or "/usr/local/bin/forgenex-lab-shell").strip() or "/usr/local/bin/forgenex-lab-shell",
        "shell_args": (labs_env.get("MODULES_LAB_SHELL_ARGS") or "").strip(),
        "blocked_commands": (labs_env.get("MODULES_LAB_BLOCKED_COMMANDS") or "curl,wget,sudo,su,apt,apt-get,apt-cache,apt-key,dpkg,rpm,apk,pip,pip3,python,python3,perl,ruby").strip(),
        "promotion": {
            "publish_endpoint_path": "/labs_publish.php",
            "target_scope": "modules_custom",
            "source_modes": ["tenant", "sandbox", "external_invite"],
        },
    }
    (context.labs_dir / "runtime.generated.json").write_text(json.dumps(payload, ensure_ascii=False, indent=2) + "\n", encoding="utf-8")


def sync_existing_tenant_bridges(context: StackContext, labs_env: dict[str, str] | None = None) -> None:
    labs_env = labs_env or parse_env_file(context.labs_dir / ".env")
    base_dir = tenants_base_dir(context)
    if not base_dir.exists():
        print(f"[labs] Base de tenants no encontrada para sincronia: {base_dir}")
        return
    synced = 0
    for tenant_dir in base_dir.iterdir():
        if not tenant_dir.is_dir():
            continue
        env_file = tenant_dir / ".env.crm"
        modules_custom_dir = tenant_dir / "modules_custom"
        if not env_file.exists() or not modules_custom_dir.is_dir():
            continue
        tenant_env = parse_env_file(env_file)
        tenant_slug = (tenant_env.get("TENANT_SLUG") or tenant_dir.name).strip().lower()
        if not tenant_slug:
            continue
        bridge_path = ensure_labs_workspace_bridge(context, tenant_slug, modules_custom_dir)
        if bridge_path is not None:
            synced += 1
    print(f"[labs] Bridges CRM->Labs sincronizados: {synced}")


def _ensure_env_file(path: Path, example: Path) -> None:
    if path.exists():
        return
    if not example.exists():
        raise RuntimeError(f"Falta plantilla de entorno: {example}")
    shutil.copy2(example, path)
    print(f"[env] Creado {path} desde {example.name}.")


def _ensure_labs_data_path(context: StackContext, labs_env: dict[str, str]) -> Path:
    raw = (labs_env.get("LABS_DATA_PATH") or "../module_labs/data").strip()
    path = Path(raw)
    if not path.is_absolute():
        path = (context.labs_dir / path).resolve()
    path.mkdir(parents=True, exist_ok=True)
    return path


def _ensure_labs_database_env(context: StackContext, labs_env: dict[str, str]) -> None:
    """Provisiona la base dedicada de Labs y persiste su URL de runtime.

    La credencial root sólo se lee de infra para ejecutar el aprovisionamiento.
    Labs recibe después un usuario limitado a su propia base mediante
    DATABASE_URL.
    """
    infra_env = resolve_infra_config(context).values
    root_password = (infra_env.get("MARIADB_ROOT_PASSWORD") or "").strip()
    if root_password == "":
        raise RuntimeError("Falta MARIADB_ROOT_PASSWORD en docker/infra/.env para aprovisionar Labs DB.")

    db_name, db_user, db_password = _labs_database_credentials(labs_env.get("DATABASE_URL", ""))
    mariadb_container = (infra_env.get("MARIADB_CONTAINER") or "nexgestion_mariadb").strip() or "nexgestion_mariadb"
    _provision_labs_database(
        mariadb_container=mariadb_container,
        root_password=root_password,
        db_name=db_name,
        db_user=db_user,
        db_password=db_password,
    )

    env_path = context.labs_dir / ".env"
    _upsert_env_value(env_path, "LABS_DB_NAME", db_name)
    _upsert_env_value(env_path, "LABS_DB_USER", db_user)
    _upsert_env_value(
        env_path,
        "DATABASE_URL",
        f"mysql://{quote(db_user, safe='._-')}:{quote(db_password, safe='._-')}@mariadb:3306/{quote(db_name, safe='._-')}",
    )
    try:
        env_path.chmod(0o600)
    except OSError:
        pass
    print(f"[labs] Base MariaDB aprovisionada: {db_name} con usuario {db_user}.")


def _labs_database_credentials(database_url: str) -> tuple[str, str, str]:
    default_name = "modules_lab"
    default_user = "modules_lab"
    parsed = urlparse((database_url or "").strip())
    password = unquote(parsed.password or "")
    name = (parsed.path or "").lstrip("/").split("/", 1)[0].strip()
    user = unquote(parsed.username or "").strip()

    if parsed.scheme != "mysql" or not name or not user or not password or _is_placeholder_password(password):
        return default_name, default_user, _random_labs_secret()
    if user.lower() == "root":
        return default_name, default_user, _random_labs_secret()
    if not re.fullmatch(r"[A-Za-z0-9_]+", name) or not re.fullmatch(r"[A-Za-z0-9_]+", user):
        raise RuntimeError("DATABASE_URL de Labs debe usar nombres MySQL alfanuméricos o con `_`.")
    return name, user, password


def _provision_labs_database(*, mariadb_container: str, root_password: str, db_name: str, db_user: str, db_password: str) -> None:
    sql = ";".join(
        [
            f"CREATE DATABASE IF NOT EXISTS `{_sql_identifier(db_name)}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci",
            f"CREATE USER IF NOT EXISTS '{_sql_literal(db_user)}'@'%' IDENTIFIED BY '{_sql_literal(db_password)}'",
            f"ALTER USER '{_sql_literal(db_user)}'@'%' IDENTIFIED BY '{_sql_literal(db_password)}'",
            f"GRANT ALL PRIVILEGES ON `{_sql_identifier(db_name)}`.* TO '{_sql_literal(db_user)}'@'%'",
            "FLUSH PRIVILEGES",
        ]
    ) + ";"
    result = run(
        ["docker", "exec", mariadb_container, "mariadb", "-uroot", f"-p{root_password}", "-e", sql],
        capture_output=True,
    )
    if result.returncode != 0:
        detail = (result.stderr or result.stdout or "").strip()
        raise RuntimeError(detail or "No se pudo aprovisionar la base MySQL de Labs.")


def _sql_identifier(value: str) -> str:
    if not re.fullmatch(r"[A-Za-z0-9_]+", value):
        raise RuntimeError("Identificador MySQL inválido para Labs.")
    return value


def _sql_literal(value: str) -> str:
    return value.replace("\\", "\\\\").replace("'", "\\'")


def _random_labs_secret(length: int = 32) -> str:
    alphabet = string.ascii_letters + string.digits + "-_"
    return "".join(secrets.choice(alphabet) for _ in range(length))


def _is_placeholder_password(value: str) -> bool:
    lowered = (value or "").strip().lower()
    return lowered == "" or lowered.startswith("change_me") or lowered.startswith("<")


def _upsert_env_value(path: Path, key: str, value: str) -> None:
    lines = path.read_text(encoding="utf-8").splitlines() if path.exists() else []
    out: list[str] = []
    found = False
    for raw in lines:
        if "=" in raw and raw.split("=", 1)[0].strip() == key:
            out.append(f"{key}={value}")
            found = True
        else:
            out.append(raw)
    if not found:
        out.append(f"{key}={value}")
    path.write_text("\n".join(out).rstrip() + "\n", encoding="utf-8")


def _ensure_shared_network(network_name: str) -> None:
    proc = run(["docker", "network", "inspect", network_name], capture_output=True)
    if proc.returncode == 0:
        return
    result = run(["docker", "network", "create", network_name])
    if result.returncode != 0:
        raise RuntimeError(f"No se pudo crear la red docker {network_name}")
