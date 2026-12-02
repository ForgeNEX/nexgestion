from __future__ import annotations

import argparse
import getpass
import os
import platform
import re
import shlex
import subprocess
import sys
from pathlib import Path

ROOT_DIR = Path(__file__).resolve().parents[2]
CP_DIR = Path(__file__).resolve().parent
ENV_FILE = CP_DIR / ".env"
VENV_DIR = CP_DIR / ".venv"
REQUIREMENTS_FILE = CP_DIR / "requirements.txt"
SYSTEMD_FILE = Path("/etc/systemd/system/nexgestion-server.service")
SYSTEMD_WORKER_FILE = Path("/etc/systemd/system/nexgestion-control-worker.service")
BOOTSTRAP_REEXEC_FLAG = "CP_BOOTSTRAP_REEXEC"
DEFAULT_CP_DOMAIN = os.environ.get("CP_DEFAULT_DOMAIN", "").strip()
DEFAULT_MYSQL_DB_NAME = "nexgestion_control_plane"
DEFAULT_MYSQL_APP_USER = "nexgestion_cp"
DEFAULT_GUNICORN_WORKERS = "2"
DEFAULT_GUNICORN_THREADS = "4"
TRUE_VALUES = {"1", "true", "yes", "y", "si", "sí", "on"}
FALSE_VALUES = {"0", "false", "no", "n", "off"}


def ask(prompt: str, default: str | None = None) -> str:
    suffix = f" [{default}]" if default else ""
    while True:
        value = input(f"{prompt}{suffix}: ").strip()
        if value:
            return value
        if default is not None:
            return default


def parse_bool(value: str | None, default: bool = False) -> bool:
    if value is None:
        return default
    normalized = value.strip().lower()
    if normalized in TRUE_VALUES:
        return True
    if normalized in FALSE_VALUES:
        return False
    return default


def _db_runtime():
    from db import connect, generate_mysql_password, init_schema, provision_mysql_database

    return {
        "connect": connect,
        "generate_mysql_password": generate_mysql_password,
        "init_schema": init_schema,
        "provision_mysql_database": provision_mysql_database,
    }


def _apply_pending_migrations(conn) -> None:
    from migrations import apply_pending_migrations

    apply_pending_migrations(conn)


def write_env(values: dict[str, str]) -> None:
    lines = [f"{k}={v}" for k, v in values.items()]
    ENV_FILE.write_text("\n".join(lines) + "\n", encoding="utf-8")
    if not platform.system().lower().startswith("win"):
        ENV_FILE.chmod(0o600)


def load_env() -> dict[str, str]:
    data: dict[str, str] = {}
    if not ENV_FILE.exists():
        return data
    for raw in ENV_FILE.read_text(encoding="utf-8").splitlines():
        line = raw.strip()
        if not line or line.startswith("#") or "=" not in line:
            continue
        k, v = line.split("=", 1)
        data[k.strip()] = v.strip().strip('"').strip("'")
    return data


def load_env_file(path: Path) -> dict[str, str]:
    data: dict[str, str] = {}
    if not path.exists():
        return data
    for raw in path.read_text(encoding="utf-8").splitlines():
        line = raw.strip()
        if not line or line.startswith("#") or "=" not in line or line.startswith("export "):
            continue
        k, v = line.split("=", 1)
        data[k.strip()] = v.strip().strip('"').strip("'")
    return data


def resolve_stack_root_path(stack_root: str) -> Path:
    raw = Path(stack_root).expanduser()
    if not raw.is_absolute():
        raw = (CP_DIR / raw).resolve()
    candidates: list[Path] = [raw]

    # Si el usuario apunta directamente a la carpeta docker, remontamos a la raíz real.
    if raw.name == "docker":
        candidates.append(raw.parent)

    # Si el usuario apunta a la raíz del stack, también contemplamos su subcarpeta docker.
    candidates.append(raw / "docker")

    for candidate in candidates:
        if (candidate / "docker" / "infra").is_dir() and (candidate / "docker" / "control_plane").is_dir():
            return candidate
        if (candidate / "infra").is_dir() and (candidate / "control_plane").is_dir():
            return candidate

    return raw


def slug_mysql_identifier(raw: str, fallback: str) -> str:
    value = re.sub(r"[^a-z0-9_]+", "_", raw.strip().lower()).strip("_")
    return value or fallback


def resolve_infra_env_path(stack_root: str) -> Path:
    root = resolve_stack_root_path(stack_root)
    candidates = [
        root / "docker" / "infra" / ".env",
        root / "infra" / ".env",
        ROOT_DIR / "docker" / "infra" / ".env",
    ]
    for candidate in candidates:
        if candidate.exists():
            return candidate
    return candidates[0]


def build_mysql_app_credentials(existing_env: dict[str, str], database_name: str) -> tuple[str, str]:
    generate_mysql_password = _db_runtime()["generate_mysql_password"]
    existing_user = existing_env.get("CP_DB_USER", "").strip()
    existing_password = existing_env.get("CP_DB_PASS", "").strip()
    app_user = existing_user or slug_mysql_identifier(DEFAULT_MYSQL_APP_USER, DEFAULT_MYSQL_APP_USER)
    if app_user == "root":
        app_user = slug_mysql_identifier(f"{database_name}_app", DEFAULT_MYSQL_APP_USER)
    app_password = existing_password or generate_mysql_password()
    return app_user[:80], app_password


def provision_mysql_from_infra(stack_root: str, existing_env: dict[str, str], database_name: str):
    provision_mysql_database = _db_runtime()["provision_mysql_database"]
    infra_env_path = resolve_infra_env_path(stack_root)
    infra_env = load_env_file(infra_env_path)
    if not infra_env:
        raise SystemExit(
            "No se encontro docker/infra/.env. Debe existir antes de instalar el control_plane.\n"
            f"Ruta esperada: {infra_env_path}"
        )

    root_password = infra_env.get("MARIADB_ROOT_PASSWORD", "").strip()
    if root_password == "":
        raise SystemExit(f"Falta MARIADB_ROOT_PASSWORD en {infra_env_path}")

    db_host = infra_env.get("MARIADB_HOST", "").strip() or "127.0.0.1"
    db_port = int(infra_env.get("MARIADB_HOST_PORT", "3307").strip() or "3307")
    app_user, app_password = build_mysql_app_credentials(existing_env, database_name)
    return provision_mysql_database(
        host=db_host,
        port=db_port,
        root_password=root_password,
        database_name=database_name,
        app_user=app_user,
        app_password=app_password,
    )


def run(cmd: list[str]) -> None:
    print("$", " ".join(cmd))
    subprocess.run(cmd, check=True)


def ensure_venv() -> Path:
    if not VENV_DIR.exists():
        run([sys.executable, "-m", "venv", str(VENV_DIR)])
    py = VENV_DIR / ("Scripts/python.exe" if platform.system().lower().startswith("win") else "bin/python")
    if not py.exists():
        raise SystemExit(f"No se encontro python del venv en {py}")
    if not REQUIREMENTS_FILE.exists():
        REQUIREMENTS_FILE.write_text("flask\nwerkzeug\n", encoding="utf-8")
    pip_check = subprocess.run([str(py), "-m", "pip", "--version"], text=True, capture_output=True)
    if pip_check.returncode != 0:
        boot = subprocess.run([str(py), "-m", "ensurepip", "--upgrade"], text=True, capture_output=True)
        if boot.returncode != 0:
            msg = (boot.stderr or boot.stdout or "").strip()
            raise SystemExit(
                "El venv no tiene pip y ensurepip falló. "
                "Instala dependencias del sistema: apt-get update && apt-get install -y python3-venv python3-pip\n"
                f"Detalle: {msg}"
            )
    run([str(py), "-m", "pip", "install", "--upgrade", "pip"])
    run([str(py), "-m", "pip", "install", "-r", str(REQUIREMENTS_FILE)])
    return py


def reexec_inside_venv(py_path: Path) -> None:
    current = Path(sys.executable).resolve()
    target = py_path.resolve()
    if current == target:
        return
    if os.environ.get(BOOTSTRAP_REEXEC_FLAG) == "1":
        return
    env = os.environ.copy()
    env[BOOTSTRAP_REEXEC_FLAG] = "1"
    cmd = [str(py_path), str(Path(__file__).resolve()), *sys.argv[1:]]
    print("$", " ".join(cmd))
    raise SystemExit(subprocess.run(cmd, env=env).returncode)


def hash_password_with_venv(py_path: Path, plain_password: str) -> str:
    cmd = [
        str(py_path),
        "-c",
        "from werkzeug.security import generate_password_hash; import sys; print(generate_password_hash(sys.argv[1]))",
        plain_password,
    ]
    result = subprocess.run(cmd, check=True, text=True, capture_output=True)
    hashed = (result.stdout or "").strip()
    if not hashed:
        raise SystemExit("No se pudo generar hash de password en el venv.")
    return hashed


def build_gunicorn_command(py_path: Path, env_values: dict[str, str]) -> list[str]:
    scripts_dir = py_path.parent
    gunicorn_bin = scripts_dir / ("gunicorn.exe" if platform.system().lower().startswith("win") else "gunicorn")
    workers = str(env_values.get("CP_GUNICORN_WORKERS", DEFAULT_GUNICORN_WORKERS) or DEFAULT_GUNICORN_WORKERS).strip()
    threads = str(env_values.get("CP_GUNICORN_THREADS", DEFAULT_GUNICORN_THREADS) or DEFAULT_GUNICORN_THREADS).strip()
    bind = f"{env_values['CP_HOST']}:{env_values['CP_PORT']}"
    if gunicorn_bin.exists():
        return [
            str(gunicorn_bin),
            "--workers",
            workers,
            "--threads",
            threads,
            "--bind",
            bind,
            "app:app",
        ]
    return [
        str(py_path),
        "-m",
        "gunicorn",
        "--workers",
        workers,
        "--threads",
        threads,
        "--bind",
        bind,
        "app:app",
    ]


def build_systemd_unit(py_path: Path, env_values: dict[str, str]) -> str:
    """Construye una unidad sin copiar secretos dentro de /etc/systemd."""
    exec_start = shlex.join(build_gunicorn_command(py_path, env_values))
    return "\n".join(
        [
            "[Unit]",
            "Description=NEXGestion Control Plane",
            "After=network.target docker.service",
            "",
            "[Service]",
            "Type=simple",
            f"WorkingDirectory={CP_DIR}",
            f"EnvironmentFile={ENV_FILE}",
            f"ExecStart={exec_start}",
            "Restart=always",
            "RestartSec=5",
            "UMask=0077",
            "Environment=CP_DEBUG=0",
            "",
            "[Install]",
            "WantedBy=multi-user.target",
            "",
        ]
    )


def build_systemd_worker_unit(py_path: Path) -> str:
    """Construye el consumidor único de trabajos, separado del servidor HTTP."""
    exec_start = shlex.join([str(py_path), str(CP_DIR / "worker.py")])
    return "\n".join(
        [
            "[Unit]",
            "Description=NEXGestion Control Plane background worker",
            "After=network.target docker.service",
            "",
            "[Service]",
            "Type=simple",
            f"WorkingDirectory={CP_DIR}",
            f"EnvironmentFile={ENV_FILE}",
            f"ExecStart={exec_start}",
            "Restart=always",
            "RestartSec=5",
            "TimeoutStopSec=15min",
            "UMask=0077",
            "Environment=CP_DEBUG=0",
            "",
            "[Install]",
            "WantedBy=multi-user.target",
            "",
        ]
    )


def install_systemd_service(env_values: dict[str, str], py_path: Path) -> None:
    if platform.system().lower().startswith("win"):
        print("systemd no aplica en Windows.")
        return
    if not ENV_FILE.exists():
        raise SystemExit(f"No existe el archivo de entorno requerido: {ENV_FILE}")
    ENV_FILE.chmod(0o600)
    SYSTEMD_FILE.write_text(build_systemd_unit(py_path, env_values), encoding="utf-8")
    SYSTEMD_WORKER_FILE.write_text(build_systemd_worker_unit(py_path), encoding="utf-8")
    run(["systemctl", "daemon-reload"])
    run(["systemctl", "enable", "nexgestion-server.service", "nexgestion-control-worker.service"])
    run(["systemctl", "restart", "nexgestion-server.service", "nexgestion-control-worker.service"])
    print(f"Servicios systemd instalados y reiniciados: {SYSTEMD_FILE}, {SYSTEMD_WORKER_FILE}")


def publish_control_plane_dns(domain: str, cp_port: str, stack_root: str) -> None:
    stack_root_path = resolve_stack_root_path(stack_root)
    ops_entrypoint = stack_root_path / "ops.py"
    if not ops_entrypoint.exists():
        print(f"No se encontro ops.py para publicar DNS/proxy: {ops_entrypoint}")
        return
    cmd = [sys.executable, str(ops_entrypoint), "control", "publish-edge", "--domain", domain, "--port", cp_port]
    print("$", " ".join(cmd))
    completed = subprocess.run(cmd, cwd=str(stack_root_path), check=False)
    if completed.returncode != 0:
        print("Aviso: publicacion DNS/proxy incompleta. Revisa la configuración de infra y edge.")


def install() -> None:
    print("=== Asistente Instalacion nexgestion-server ===")
    CP_DIR.joinpath("data").mkdir(parents=True, exist_ok=True)
    py_path = ensure_venv()
    existing_env = load_env()
    default_host = existing_env.get("CP_HOST", "127.0.0.1").strip() or "127.0.0.1"
    default_port = existing_env.get("CP_PORT", "5099").strip() or "5099"
    default_domain = existing_env.get("CP_DOMAIN", DEFAULT_CP_DOMAIN).strip() or DEFAULT_CP_DOMAIN
    default_secret = existing_env.get("CP_SECRET_KEY", "cambia-este-secret").strip() or "cambia-este-secret"
    default_stack_root = existing_env.get("CP_STACK_ROOT", str(ROOT_DIR)).strip() or str(ROOT_DIR)

    host = default_host
    port = default_port
    cp_domain = default_domain
    app_secret = default_secret
    stack_root = default_stack_root
    stack_root_path = resolve_stack_root_path(stack_root)
    root_env = load_env_file(stack_root_path / ".env")

    # Preserva variables no gestionadas por este instalador (Stripe, legal,
    # límites, etc.) para que una reinstalación no borre producción.
    env_values = dict(existing_env)
    env_values.update({
        "CP_HOST": host,
        "CP_PORT": port,
        "CP_DOMAIN": cp_domain,
        "CP_SECRET_KEY": app_secret,
        "CP_PASSWORD_RESET_TTL_MINUTES": existing_env.get("CP_PASSWORD_RESET_TTL_MINUTES", "60"),
        "CP_DB_DRIVER": "mysql",
        "CP_STACK_ROOT": str(stack_root_path),
        "CP_GUNICORN_WORKERS": existing_env.get("CP_GUNICORN_WORKERS", DEFAULT_GUNICORN_WORKERS),
        "CP_GUNICORN_THREADS": existing_env.get("CP_GUNICORN_THREADS", DEFAULT_GUNICORN_THREADS),
        "CP_DEBUG": existing_env.get("CP_DEBUG", "0"),
        "CP_TURNSTILE_SITE_KEY": existing_env.get("CP_TURNSTILE_SITE_KEY", root_env.get("CAPTCHA_SITE_KEY", "")),
        "CP_TURNSTILE_SECRET_KEY": existing_env.get("CP_TURNSTILE_SECRET_KEY", root_env.get("CAPTCHA_SECRET_KEY", "")),
        "CP_LOGIN_TURNSTILE_ENABLED": existing_env.get(
            "CP_LOGIN_TURNSTILE_ENABLED",
            "1" if root_env.get("CAPTCHA_SITE_KEY", "").strip() and root_env.get("CAPTCHA_SECRET_KEY", "").strip() else "0",
        ),
        "CP_LOGIN_HONEYPOT_FIELD": existing_env.get("CP_LOGIN_HONEYPOT_FIELD", "company_website"),
        "CP_PUBLIC_ORDER_TURNSTILE_ENABLED": existing_env.get("CP_PUBLIC_ORDER_TURNSTILE_ENABLED", "1"),
        "CP_PUBLIC_ORDER_HONEYPOT_FIELD": existing_env.get("CP_PUBLIC_ORDER_HONEYPOT_FIELD", "company_website"),
        "CP_PUBLIC_ORDER_RATE_LIMIT_WINDOW_SECONDS": existing_env.get("CP_PUBLIC_ORDER_RATE_LIMIT_WINDOW_SECONDS", "3600"),
        "CP_PUBLIC_ORDER_RATE_LIMIT_MAX_ATTEMPTS": existing_env.get("CP_PUBLIC_ORDER_RATE_LIMIT_MAX_ATTEMPTS", "5"),
    })

    db_name = existing_env.get("CP_DB_NAME", DEFAULT_MYSQL_DB_NAME).strip() or DEFAULT_MYSQL_DB_NAME
    db_target = provision_mysql_from_infra(str(stack_root_path), existing_env, db_name)
    env_values.update(
        {
            "CP_DB_HOST": db_target.host,
            "CP_DB_PORT": str(db_target.port),
            "CP_DB_NAME": db_target.name,
            "CP_DB_USER": db_target.user,
            "CP_DB_PASS": db_target.password,
        }
    )
    print(f"MySQL aprovisionado en {db_target.host}:{db_target.port}/{db_target.name} con usuario {db_target.user}")

    admin_email = existing_env.get("CP_SUPERADMIN_EMAIL", "").strip() or ask("Email superadmin")
    admin_password = os.environ.get("CP_SUPERADMIN_PASSWORD", "").strip() or getpass.getpass("Password superadmin: ").strip()
    if not admin_password:
        raise SystemExit("Password vacia.")
    password_hash = hash_password_with_venv(py_path, admin_password)
    for passthrough_key in ("CP_INSTALL_SYSTEMD", "CP_PUBLISH_EDGE", "CP_SUPERADMIN_EMAIL"):
        if existing_env.get(passthrough_key, "").strip():
            env_values[passthrough_key] = existing_env[passthrough_key].strip()
    env_values["CP_SUPERADMIN_EMAIL"] = admin_email
    write_env(env_values)
    os.environ.update(env_values)

    db_runtime = _db_runtime()
    connect = db_runtime["connect"]
    init_schema = db_runtime["init_schema"]
    conn = connect(db_target)
    init_schema(conn)
    _apply_pending_migrations(conn)
    existing_admin = conn.execute("SELECT id FROM users WHERE email = ? LIMIT 1", (admin_email,)).fetchone()
    if existing_admin is None:
        conn.execute(
            "INSERT INTO users (email, password_hash, role, is_active) VALUES (?, ?, 'superadmin', 1)",
            (admin_email, password_hash),
        )
    conn.commit()
    conn.close()
    print(f"Instalado OK. Env: {ENV_FILE}")
    install_service = parse_bool(existing_env.get("CP_INSTALL_SYSTEMD"), default=not platform.system().lower().startswith("win"))
    if install_service:
        install_systemd_service(env_values, py_path)
    publish_dns = parse_bool(existing_env.get("CP_PUBLISH_EDGE"), default=cp_domain.strip() != "")
    if publish_dns:
        domain_final = cp_domain.strip()
        if domain_final == "":
            print("Se omite publicacion DNS/Proxy: dominio vacio.")
        else:
            print(f"Publicando DNS/Proxy para: {domain_final} ...")
            publish_control_plane_dns(domain_final, port.strip(), str(stack_root_path))
            print("Proceso de publicacion DNS/Proxy finalizado.")
    else:
        print("Publicacion DNS/Proxy omitida por seleccion del usuario.")
    if platform.system().lower().startswith("win"):
        print(f"Prueba: {py_path} {CP_DIR / 'app.py'}")
    else:
        print(f"Prueba: {py_path} {CP_DIR / 'app.py'}")


def start() -> None:
    py_path = ensure_venv()
    env = load_env()
    if not env:
        print("No existe docker/control_plane/.env. Ejecuta primero instalar.")
        return
    print("Configuracion detectada:")
    print(f"- Host: {env.get('CP_HOST', '-')}")
    print(f"- Puerto: {env.get('CP_PORT', '-')}")
    print(f"- Driver DB: {env.get('CP_DB_DRIVER', 'mysql')}")
    print(f"- MySQL: {env.get('CP_DB_USER', '-')}@{env.get('CP_DB_HOST', '-')}:{env.get('CP_DB_PORT', '-')}/{env.get('CP_DB_NAME', '-')}")
    print(f"- Stack root: {env.get('CP_STACK_ROOT', '-')}")
    print(f"Arranque manual app dev: {py_path} {CP_DIR / 'app.py'}")
    print(f"Arranque manual prod: {' '.join(build_gunicorn_command(py_path, env))}")
    print(f"Arranque manual worker: {py_path} {CP_DIR / 'worker.py'}")
    print(f"Migraciones manuales: {py_path} {CP_DIR / 'run_migrations.py'}")


def install_service() -> None:
    if platform.system().lower().startswith("win"):
        print("systemd no aplica en Windows.")
        return
    py_path = VENV_DIR / ("Scripts/python.exe" if platform.system().lower().startswith("win") else "bin/python")
    if not py_path.exists():
        raise SystemExit("No existe el entorno virtual del Control Plane. Ejecuta primero control install.")
    env = load_env()
    if not env:
        raise SystemExit("No existe docker/control_plane/.env. Ejecuta primero instalar.")
    required = ("CP_HOST", "CP_PORT", "CP_SECRET_KEY", "CP_DB_DRIVER", "CP_STACK_ROOT")
    missing = [key for key in required if not env.get(key, "").strip()]
    if missing:
        raise SystemExit(f"Faltan variables requeridas en {ENV_FILE}: {', '.join(missing)}")
    install_systemd_service(env, py_path)


def dependencies() -> None:
    py_path = ensure_venv()
    print(f"Dependencias del Control Plane sincronizadas: {py_path}")


def main() -> None:
    parser = argparse.ArgumentParser(description="Bootstrap del control plane.")
    parser.add_argument("action", nargs="?", choices=["install", "start", "dependencies", "install-service"], help="Acción directa.")
    args = parser.parse_args()
    if args.action != "install-service":
        py_path = ensure_venv()
        reexec_inside_venv(py_path)
    if args.action == "install":
        install()
        return
    if args.action == "start":
        start()
        return
    if args.action == "dependencies":
        dependencies()
        return
    if args.action == "install-service":
        install_service()
        return
    print("1) iniciar")
    print("2) instalar")
    op = ask("Seleccion", "1")
    if op == "2":
        install()
        return
    start()


if __name__ == "__main__":
    main()
