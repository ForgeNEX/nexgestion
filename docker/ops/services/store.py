from __future__ import annotations

import getpass
import json
import os
import secrets
import string
import shutil
from pathlib import Path

from ..config import resolve_tools_config
from ..config import resolve_infra_config
from ..context import StackContext
from ..env import parse_env_file
from ..shell import run
from .edge import cloudflare_upsert_a_record, detect_public_ip, npmplus_publish_proxy
from .infra import infra_up


def smart_deploy_store(context: StackContext, *, build: bool = False, skip_infra: bool = False, skip_edge: bool = False) -> int:
    store_env = parse_env_file(context.store_dir / ".env")
    if _needs_initial_store_setup(store_env):
        return install_store(context, build=build, skip_infra=skip_infra, skip_edge=skip_edge)
    return refresh_store(context, build=build, skip_infra=skip_infra, skip_edge=skip_edge)


def install_store(context: StackContext, *, build: bool = False, skip_infra: bool = False, skip_edge: bool = False) -> int:
    return _deploy_store(context, build=build, skip_infra=skip_infra, skip_edge=skip_edge, initial_setup=True)


def refresh_store(context: StackContext, *, build: bool = False, skip_infra: bool = False, skip_edge: bool = False) -> int:
    return _deploy_store(context, build=build, skip_infra=skip_infra, skip_edge=skip_edge, initial_setup=False)


def _deploy_store(
    context: StackContext,
    *,
    build: bool = False,
    skip_infra: bool = False,
    skip_edge: bool = False,
    initial_setup: bool,
) -> int:
    should_import_seed = bool(initial_setup)
    if not skip_infra:
        code = infra_up(context)
        if code != 0:
            return code
    store_env = _prepare_store_env(context, initial_setup=initial_setup)
    data_path = _resolve_store_data_path(context, store_env)
    data_path.mkdir(parents=True, exist_ok=True)

    previous_mount = _get_existing_store_mount_source()
    if previous_mount is not None and previous_mount.resolve() != data_path.resolve():
        _copy_tree_if_needed(previous_mount, data_path)
    takeover_code = _take_over_legacy_store_container(context)
    if takeover_code != 0:
        return takeover_code

    cmd = ["docker", "compose", "--env-file", ".env", "up"]
    if build:
        cmd.append("--build")
    cmd.extend(["-d"])
    result = run(cmd, cwd=context.store_dir)
    if result.returncode != 0:
        return int(result.returncode)
    run(["docker", "compose", "--env-file", ".env", "ps"], cwd=context.store_dir)
    if should_import_seed:
        imported_seed = _auto_import_seed_if_empty(context)
        if imported_seed:
            print("[store] Catálogo inicial poblado desde seeder.")
        _mark_store_initialized(context.store_dir / ".env")
    if skip_edge:
        return 0
    return publish_store_edge(context)


def publish_store_edge(context: StackContext) -> int:
    store_env = parse_env_file(context.store_dir / ".env")
    infra_env = resolve_infra_config(context).values
    host_port = (store_env.get("MODULE_STORE_HOST_PORT") or "8091").strip() or "8091"
    public_ip = detect_public_ip()
    domains = [
        store_env.get("STORE_HOST", "store.nexgestion.es"),
        store_env.get("PLUGINS_HOST", "plugins.nexgestion.es"),
        store_env.get("THEMES_HOST", "themes.nexgestion.es"),
    ]
    code = 0
    for raw_domain in domains:
        domain = (raw_domain or "").strip().lower()
        if domain == "":
            continue
        cf_ok, cf_msg = cloudflare_upsert_a_record(infra_env, domain, public_ip)
        print(f"[cloudflare] {domain}: {cf_msg}")
        npm_ok, npm_msg = npmplus_publish_proxy(infra_env, domain=domain, target_host="127.0.0.1", target_port=host_port, expected_public_ip=public_ip)
        print(f"[npmplus] {domain}: {npm_msg}")
        if not cf_ok or not npm_ok:
            code = 1
    return code


def export_seeder(context: StackContext) -> int:
    result = run(
        ["docker", "compose", "--env-file", ".env", "exec", "-T", "module_store", "python", "/app/seeder_tool.py", "export"],
        cwd=context.store_dir,
    )
    return int(result.returncode)


def import_seeder(context: StackContext) -> int:
    result = run(
        ["docker", "compose", "--env-file", ".env", "exec", "-T", "module_store", "python", "/app/seeder_tool.py", "import"],
        cwd=context.store_dir,
    )
    return int(result.returncode)


def _ensure_env_file(path: Path, example: Path) -> None:
    if path.exists():
        return
    if not example.exists():
        raise RuntimeError(f"Falta plantilla de entorno: {example}")
    shutil.copy2(example, path)
    print(f"[env] Creado {path} desde {example.name}.")


def _prepare_store_env(context: StackContext, *, initial_setup: bool) -> dict[str, str]:
    env_path = context.store_dir / ".env"
    _ensure_env_file(env_path, context.store_dir / ".env.example")
    store_env = parse_env_file(env_path)
    tools_env = resolve_tools_config(context).values
    infra_env = resolve_infra_config(context).values

    persistent_root = _resolve_persistent_root(context, tools_env)
    data_path = _resolve_or_externalize_store_data_path(context, store_env, persistent_root)
    _upsert_env_value(env_path, "STORE_DATA_PATH", str(data_path))

    shared_secret = (store_env.get("STORE_SHARED_SECRET", "") or "").strip()
    tools_shared = (tools_env.get("STORE_SHARED_SECRET", "") or tools_env.get("MODULE_STORE_SHARED_SECRET", "") or "").strip()
    if _is_generic_placeholder(shared_secret):
        shared_secret = tools_shared or _random_secret(64)
        _upsert_env_value(env_path, "STORE_SHARED_SECRET", shared_secret)

    admin_token = (store_env.get("STORE_ADMIN_TOKEN", "") or "").strip()
    if _is_generic_placeholder(admin_token):
        admin_token = _random_secret(64)
        _upsert_env_value(env_path, "STORE_ADMIN_TOKEN", admin_token)

    session_secret = (store_env.get("STORE_SESSION_SECRET", "") or "").strip()
    if _is_generic_placeholder(session_secret):
        session_secret = _random_secret(64)
        _upsert_env_value(env_path, "STORE_SESSION_SECRET", session_secret)

    admin_email = (store_env.get("STORE_ADMIN_EMAIL", "") or "").strip().lower()
    admin_password = (store_env.get("STORE_ADMIN_PASSWORD", "") or "").strip()
    if initial_setup:
        if admin_email == "":
            admin_email = _ask("Email admin raíz Store", "admin@nexgestion.es").strip().lower()
            _upsert_env_value(env_path, "STORE_ADMIN_EMAIL", admin_email)
        if _is_admin_password_placeholder(admin_password):
            while True:
                first = getpass.getpass("Password admin raíz Store: ").strip()
                second = getpass.getpass("Repite password admin raíz Store: ").strip()
                if first == "" or second == "":
                    print("La contraseña no puede estar vacía.")
                    continue
                if first != second:
                    print("Las contraseñas no coinciden.")
                    continue
                admin_password = first
                _upsert_env_value(env_path, "STORE_ADMIN_PASSWORD", admin_password)
                break
    elif not _store_marked_initialized(store_env):
        raise RuntimeError(
            "Store no está inicializada. Ejecuta `python ops.py store install` para fijar persistencia y admin raíz."
        )

    _ensure_store_database_env(env_path, infra_env, initial_setup=initial_setup)
    _sync_store_smtp_env(env_path, tools_env)

    return parse_env_file(env_path)


def _sync_store_smtp_env(env_path: Path, tools_env: dict[str, str]) -> None:
    mappings = {
        "STORE_SMTP_HOST": ("STORE_SMTP_HOST", "SMTP_HOST", "SMTP_DEFAULT_HOST"),
        "STORE_SMTP_PORT": ("STORE_SMTP_PORT", "SMTP_PORT", "SMTP_DEFAULT_PORT"),
        "STORE_SMTP_ENCRYPTION": ("STORE_SMTP_ENCRYPTION", "SMTP_ENCRYPTION", "SMTP_DEFAULT_ENCRYPTION"),
        "STORE_SMTP_USER": ("STORE_SMTP_USER", "SMTP_USER", "SMTP_DEFAULT_USERNAME"),
        "STORE_SMTP_PASS": ("STORE_SMTP_PASS", "SMTP_PASS", "SMTP_DEFAULT_PASSWORD"),
        "STORE_SMTP_FROM_EMAIL": ("STORE_SMTP_FROM_EMAIL", "SMTP_FROM_EMAIL", "SMTP_DEFAULT_FROM_EMAIL"),
        "STORE_SMTP_FROM_NAME": ("STORE_SMTP_FROM_NAME", "SMTP_FROM_NAME", "SMTP_DEFAULT_FROM_NAME"),
    }
    current = parse_env_file(env_path)
    for target, candidates in mappings.items():
        if current.get(target, "").strip():
            continue
        value = next((tools_env.get(key, "").strip() for key in candidates if tools_env.get(key, "").strip()), "")
        if value:
            _upsert_env_value(env_path, target, value)


def _resolve_store_data_path(context: StackContext, store_env: dict[str, str]) -> Path:
    data_path_raw = (store_env.get("STORE_DATA_PATH") or "../module_store/data").strip()
    data_path = Path(data_path_raw)
    if not data_path.is_absolute():
        data_path = (context.store_dir / data_path).resolve()
    return data_path


def _resolve_or_externalize_store_data_path(context: StackContext, store_env: dict[str, str], persistent_root: Path) -> Path:
    current = _resolve_store_data_path(context, store_env)
    if not _path_is_within(current, context.stack_root):
        return current
    target = (persistent_root / "store").resolve()
    target.mkdir(parents=True, exist_ok=True)
    if current.exists() and current.resolve() != target.resolve():
        _copy_tree_if_needed(current, target)
    return target


def _resolve_persistent_root(context: StackContext, tools_env: dict[str, str]) -> Path:
    raw = (tools_env.get("OPS_SHARED_DATA_ROOT") or "").strip()
    if raw != "":
        path = Path(raw).expanduser()
        if not path.is_absolute():
            path = (context.stack_root / path).resolve()
        return path
    return (context.stack_root.parent / f"{context.stack_root.name}_persistent").resolve()


def _ensure_store_database_env(env_path: Path, infra_env: dict[str, str], *, initial_setup: bool) -> None:
    env = parse_env_file(env_path)
    db_name = (env.get("STORE_DB_NAME", "") or "").strip() or "nexgestion_module_store"
    db_user = (env.get("STORE_DB_USER", "") or "").strip() or "module_store_app"
    db_pass = (env.get("STORE_DB_PASS", "") or "").strip()
    host_port = (infra_env.get("MARIADB_HOST_PORT", "") or "3307").strip() or "3307"

    if db_pass == "" or initial_setup:
        if db_pass == "" or _is_generic_placeholder(db_pass):
            db_pass = _random_secret(32)

        mariadb_container = (infra_env.get("MARIADB_CONTAINER", "") or "nexgestion_mariadb").strip() or "nexgestion_mariadb"
        root_password = (infra_env.get("MARIADB_ROOT_PASSWORD", "") or "").strip()
        if root_password == "":
            raise RuntimeError("Falta MARIADB_ROOT_PASSWORD en infra para aprovisionar Store DB.")
        _provision_store_database(
            mariadb_container=mariadb_container,
            root_password=root_password,
            db_name=db_name,
            db_user=db_user,
            db_pass=db_pass,
            reset_existing=bool(initial_setup),
        )

    _upsert_env_value(env_path, "STORE_DB_HOST", "127.0.0.1")
    _upsert_env_value(env_path, "STORE_DB_PORT", host_port)
    _upsert_env_value(env_path, "STORE_DB_NAME", db_name)
    _upsert_env_value(env_path, "STORE_DB_USER", db_user)
    _upsert_env_value(env_path, "STORE_DB_PASS", db_pass)
    _upsert_env_value(env_path, "STORE_DB_DOCKER_HOST", "mariadb")
    _upsert_env_value(env_path, "STORE_DB_DOCKER_PORT", "3306")


def _get_existing_store_mount_source(container_name: str = "nexgestion_module_store") -> Path | None:
    proc = run(["docker", "inspect", container_name], capture_output=True)
    if proc.returncode != 0:
        return None
    try:
        payload = json.loads(proc.stdout or "[]")
        mounts = payload[0].get("Mounts", []) if isinstance(payload, list) and payload else []
        for mount in mounts:
            if isinstance(mount, dict) and str(mount.get("Destination", "")).strip() == "/data":
                src = str(mount.get("Source", "")).strip()
                if src:
                    return Path(src)
    except Exception:
        return None
    return None


def _take_over_legacy_store_container(context: StackContext, container_name: str = "nexgestion_module_store") -> int:
    inspect = run(["docker", "inspect", container_name], capture_output=True)
    if inspect.returncode != 0:
        return 0
    try:
        payload = json.loads(inspect.stdout or "[]")
    except Exception:
        return 0
    if not isinstance(payload, list) or not payload:
        return 0
    labels = payload[0].get("Config", {}).get("Labels", {}) or {}
    working_dir = str(labels.get("com.docker.compose.project.working_dir", "")).strip()
    service_name = str(labels.get("com.docker.compose.service", "")).strip()
    expected_dir = str(context.store_dir.resolve())
    if working_dir == expected_dir and service_name == "module_store":
        return 0

    print(f"[store] Reclamando contenedor legado {container_name} para el stack store.")
    stop_res = run(["docker", "stop", container_name], check=False)
    if stop_res.returncode != 0:
        return int(stop_res.returncode)
    rm_res = run(["docker", "rm", "-f", container_name], check=False)
    return int(rm_res.returncode)


def _provision_store_database(
    *,
    mariadb_container: str,
    root_password: str,
    db_name: str,
    db_user: str,
    db_pass: str,
    reset_existing: bool,
) -> None:
    statements: list[str] = []
    if reset_existing:
        statements.extend(
            [
                f"DROP DATABASE IF EXISTS `{_sql_ident(db_name)}`",
                f"DROP USER IF EXISTS '{_sql_literal(db_user)}'@'%'",
                f"DROP USER IF EXISTS '{_sql_literal(db_user)}'@'localhost'",
            ]
        )
    statements.extend(
        [
            f"CREATE DATABASE IF NOT EXISTS `{_sql_ident(db_name)}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci",
            f"CREATE USER IF NOT EXISTS '{_sql_literal(db_user)}'@'%' IDENTIFIED BY '{_sql_literal(db_pass)}'",
            f"ALTER USER '{_sql_literal(db_user)}'@'%' IDENTIFIED BY '{_sql_literal(db_pass)}'",
            f"GRANT ALL PRIVILEGES ON `{_sql_ident(db_name)}`.* TO '{_sql_literal(db_user)}'@'%'",
            "FLUSH PRIVILEGES",
        ]
    )
    sql = ";".join(statements) + ";"
    result = run(
        ["docker", "exec", mariadb_container, "mariadb", "-uroot", f"-p{root_password}", "-e", sql],
        capture_output=True,
    )
    if result.returncode != 0:
        detail = (result.stderr or result.stdout or "").strip()
        raise RuntimeError(detail or "No se pudo aprovisionar la base MySQL de Store.")


def _copy_tree_if_needed(src: Path, dst: Path) -> None:
    if not src.exists() or not src.is_dir():
        return
    dst.mkdir(parents=True, exist_ok=True)
    if any(dst.iterdir()):
        return
    print(f"[data] Migrando datos store desde {src} -> {dst}")
    for item in src.iterdir():
        target = dst / item.name
        if item.is_dir():
            shutil.copytree(item, target, dirs_exist_ok=True)
        else:
            shutil.copy2(item, target)


def _needs_initial_store_setup(store_env: dict[str, str]) -> bool:
    if not store_env:
        return True
    return not _store_marked_initialized(store_env)


def _auto_import_seed_if_empty(context: StackContext) -> bool:
    seeder_dir = context.stack_root / "module_store" / "seeder"
    if not seeder_dir.exists() or not any(seeder_dir.iterdir()):
        return False
    result = run(
        ["docker", "compose", "--env-file", ".env", "exec", "-T", "module_store", "python", "/app/seeder_tool.py", "import"],
        cwd=context.store_dir,
    )
    return result.returncode == 0


def _mark_store_initialized(env_path: Path) -> None:
    _upsert_env_value(env_path, "STORE_INITIALIZED", "1")


def _store_marked_initialized(store_env: dict[str, str]) -> bool:
    return (store_env.get("STORE_INITIALIZED", "") or "").strip() == "1"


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


def _random_secret(length: int) -> str:
    alphabet = string.ascii_letters + string.digits + "-_"
    return "".join(secrets.choice(alphabet) for _ in range(length))


def _path_is_within(path: Path, root: Path) -> bool:
    try:
        path.resolve().relative_to(root.resolve())
        return True
    except ValueError:
        return False


def _is_generic_placeholder(value: str) -> bool:
    current = (value or "").strip()
    if current == "":
        return True
    lowered = current.lower()
    return lowered.startswith("change_me_")


def _is_admin_password_placeholder(value: str) -> bool:
    current = (value or "").strip()
    if current == "":
        return True
    lowered = current.lower()
    return lowered.startswith("change_me_")


def _ask(prompt: str, default: str | None = None) -> str:
    suffix = f" [{default}]" if default else ""
    while True:
        value = input(f"{prompt}{suffix}: ").strip()
        if value:
            return value
        if default is not None:
            return default


def _sql_ident(value: str) -> str:
    return value.replace("`", "")


def _sql_literal(value: str) -> str:
    return value.replace("\\", "\\\\").replace("'", "\\'")
