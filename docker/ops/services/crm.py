from __future__ import annotations

import json
import os
import re
import secrets
import socket
import smtplib
import shutil
import ssl
import string
import subprocess
import tarfile
import tempfile
import time
from datetime import datetime, timezone
from email.message import EmailMessage
from pathlib import Path
from urllib import request as urllib_request
from urllib.parse import urlparse

from ..config import resolve_infra_config, resolve_service_config, resolve_tools_config
from ..context import StackContext
from ..env import parse_bool, parse_env_file
from ..shell import format_cmd, run
from .edge import cloudflare_upsert_a_record, detect_public_ip, npmplus_publish_proxy
from .infra import infra_up
from .maintenance import ensure_global_tenants_cron_scheduler


def ask(prompt: str, default: str | None = None) -> str:
    suffix = f" [{default}]" if default else ""
    while True:
        value = input(f"{prompt}{suffix}: ").strip()
        if value:
            return value
        if default is not None:
            return default


VALID_TAG = re.compile(r"^[A-Za-z0-9][A-Za-z0-9._-]{0,127}$")
DOCKER_HOST_PORT_PATTERN = re.compile(r"(?:0\.0\.0\.0|::|:::|\[::\]):(\d+)->")
REPORT_TEXT_LIMIT = 24000
REPORT_LOG_LINES = 200
MARIADB_READY_TIMEOUT_S = 180
MARIADB_READY_POLL_S = 2
MIN_ADMIN_PASSWORD_LENGTH = 8


def validate_admin_password(value: str) -> str:
    """Normaliza y valida la contraseña del administrador antes del deploy."""
    password = (value or "").strip()
    if len(password) < MIN_ADMIN_PASSWORD_LENGTH:
        raise ValueError(
            f"La contraseña del admin debe tener al menos {MIN_ADMIN_PASSWORD_LENGTH} caracteres."
        )
    return password


def tenant_edge_target_host() -> str:
    """NPMplus comparte la red del host y los tenants sólo escuchan en loopback."""
    return "127.0.0.1"


def tenant_edge_config(tools_env: dict[str, str], infra_env: dict[str, str]) -> dict[str, str]:
    """Combina la configuración de NPMplus con sus overrides de infraestructura."""
    config = dict(tools_env)
    for key in (
        "NPMPLUS_ENABLED", "NPMPLUS_BASE_URL", "NPMPLUS_EMAIL", "NPMPLUS_PASSWORD",
        "NPMPLUS_SCHEME", "NPMPLUS_ACME_EMAIL", "NPMPLUS_AUTO_TLS", "NPMPLUS_VERIFY_TLS", "NPMPLUS_DNS_WAIT_SECONDS",
    ):
        if infra_env.get(key, "").strip():
            config[key] = infra_env[key]
    return config


def publish_tenant_edge(
    infra_env: dict[str, str],
    npplus_cfg: dict[str, str],
    *,
    domain: str,
    tenant_port: str,
    public_ip: str,
) -> tuple[bool, str, bool, str]:
    """Publica el DNS y upstream de un tenant sin alterar su runtime ni datos."""
    cf_ok, cf_msg = cloudflare_upsert_a_record(infra_env, domain, public_ip)
    npm_ok, npm_msg = npmplus_publish_proxy(
        npplus_cfg,
        domain=domain,
        target_host=tenant_edge_target_host(),
        target_port=tenant_port,
        expected_public_ip=public_ip if public_ip else "",
    )
    return cf_ok, cf_msg, npm_ok, npm_msg


def republish_tenant_edge(context: StackContext, *, base_dir: Path, tenant_slug: str) -> int:
    """Repara sólo DNS/NPMplus de un tenant existente; no recrea contenedor ni BD."""
    slug = slugify(tenant_slug)
    current_tenant_dir = tenant_dir(base_dir, slug)
    ok, message = reconcile_tenant_edge(context, current_tenant_dir)
    print(message)
    return 0 if ok else 2


def republish_all_tenant_edges(context: StackContext, *, base_dir: Path) -> int:
    """Reconcila el edge declarativo de todos los tenants sin recrearlos."""
    tenants = tenant_dirs(base_dir)
    if not tenants:
        raise RuntimeError("No se encontraron tenants (carpetas con docker-compose.yml y .env.crm).")
    failures = 0
    for current_tenant_dir in tenants:
        ok, message = reconcile_tenant_edge(context, current_tenant_dir)
        print(f"--- {current_tenant_dir.name} ---")
        print(message)
        if not ok:
            failures += 1
    return 0 if failures == 0 else 2


def reconcile_tenant_edge(context: StackContext, current_tenant_dir: Path) -> tuple[bool, str]:
    """Sincroniza DNS y upstream del tenant ya desplegado con su .env.crm."""
    tenant_env = parse_env_file(current_tenant_dir / ".env.crm")
    domain = tenant_env.get("TENANT_DOMAIN", "").strip().lower()
    tenant_port = tenant_env.get("TENANT_PORT", "").strip()
    if domain == "" or tenant_port == "":
        return False, "El tenant no tiene TENANT_DOMAIN o TENANT_PORT en .env.crm"
    try:
        port = int(tenant_port)
    except ValueError:
        return False, f"TENANT_PORT inválido: {tenant_port}"
    if not 1 <= port <= 65535:
        return False, f"TENANT_PORT fuera de rango: {tenant_port}"

    infra_env = resolve_infra_config(context).values
    npplus_cfg = tenant_edge_config(resolve_tools_config(context).values, infra_env)
    public_ip = detect_public_ip()
    cf_ok, cf_msg, npm_ok, npm_msg = publish_tenant_edge(
        infra_env,
        npplus_cfg,
        domain=domain,
        tenant_port=tenant_port,
        public_ip=public_ip,
    )
    if cf_ok and npm_ok:
        return True, f"Cloudflare: {cf_msg}\nNPMplus: {npm_msg}\nEdge publicado: https://{domain} -> {tenant_edge_target_host()}:{tenant_port}"
    return False, f"Cloudflare: {cf_msg}\nNPMplus: {npm_msg}\n[error] No se pudo publicar completamente el edge del tenant; revisar las credenciales de Cloudflare/NPMplus."


def bounded_report_text(value: str, limit: int = REPORT_TEXT_LIMIT) -> str:
    """Conserva evidencia útil sin permitir reportes ilimitados."""
    text = str(value or '').strip()
    if len(text) <= limit:
        return text
    return text[: max(0, limit - 180)] + "\n...[salida truncada; revisar logs del contenedor]...\n" + text[-160:]


def redact_report_text(value: str, env_data: dict[str, str] | None = None) -> str:
    """Evita copiar secretos conocidos del tenant a un reporte operativo."""
    text = str(value or '')
    for key, raw_value in (env_data or {}).items():
        secret = str(raw_value or '').strip().strip('"').strip("'")
        normalized_key = key.upper()
        if secret and len(secret) >= 8 and any(token in normalized_key for token in ('PASS', 'SECRET', 'TOKEN', 'KEY', 'CRYPTO')):
            text = text.replace(secret, '[REDACTED]')
    return bounded_report_text(text)


def command_evidence(cmd: list[str], result: subprocess.CompletedProcess[str], env_data: dict[str, str] | None = None) -> str:
    parts = [f"Comando: {format_cmd(cmd)}", f"Exit: {result.returncode}"]
    stdout = redact_report_text(result.stdout or '', env_data)
    stderr = redact_report_text(result.stderr or '', env_data)
    if stdout:
        parts.extend(['STDOUT:', stdout])
    if stderr:
        parts.extend(['STDERR:', stderr])
    if len(parts) == 2:
        parts.append('Sin salida.')
    return '\n'.join(parts)


def run_captured(cmd: list[str], *, cwd: Path | None = None) -> subprocess.CompletedProcess[str]:
    """Ejecuta un comando conservando la salida visible y reutilizable en reportes."""
    result = run(cmd, cwd=cwd, check=False, capture_output=True)
    for output in (result.stdout or '', result.stderr or ''):
        if output:
            print(output, end='' if output.endswith('\n') else '\n')
    return result


def record_update_phase(
    report: dict[str, object],
    name: str,
    ok: bool,
    detail: str,
    env_data: dict[str, str] | None = None,
    started: datetime | None = None,
    finished: datetime | None = None,
) -> None:
    phases = report.setdefault('phases', [])
    if isinstance(phases, list):
        phase: dict[str, object] = {
            'name': name,
            'status': 'OK' if ok else 'FAIL',
            'detail': redact_report_text(detail, env_data),
        }
        if started is not None and finished is not None:
            phase.update({
                'started_at': started.isoformat(),
                'finished_at': finished.isoformat(),
                'duration_ms': round((finished - started).total_seconds() * 1000, 1),
            })
        phases.append(phase)


def run_reported_phase(
    report: dict[str, object],
    name: str,
    operation,
    env_data: dict[str, str] | None = None,
) -> tuple[bool, str]:
    started = datetime.now(timezone.utc)
    try:
        result = operation()
        ok, detail = result if isinstance(result, tuple) and len(result) == 2 else (True, str(result or 'ok'))
    except Exception as exc:
        ok, detail = False, f"{type(exc).__name__}: {exc}"
    finished = datetime.now(timezone.utc)
    phases = report.setdefault('phases', [])
    safe_detail = redact_report_text(str(detail), env_data)
    if isinstance(phases, list):
        phases.append({
            'name': name,
            'status': 'OK' if ok else 'FAIL',
            'started_at': started.isoformat(),
            'finished_at': finished.isoformat(),
            'duration_ms': round((finished - started).total_seconds() * 1000, 1),
            'detail': safe_detail,
        })
    return bool(ok), safe_detail


def slugify(value: str) -> str:
    current = value.strip().lower()
    current = re.sub(r"[^a-z0-9_-]+", "-", current)
    current = re.sub(r"-+", "-", current).strip("-")
    if not current:
        raise ValueError("Slug de tenant invalido")
    return current


def random_secret(length: int = 64) -> str:
    alphabet = string.ascii_letters + string.digits
    return "".join(secrets.choice(alphabet) for _ in range(length))


# Prefijo de las claves de recurso del pool. Sirve para dos cosas: que un
# operador distinga de un vistazo un slot de un tenant de cliente, y que el
# barrido de mantenimiento pueda reconocerlos sin consultar al control plane.
POOL_RESOURCE_PREFIX = "nxs"

# Dominio marcador de un slot sin reclamar. `.invalid` es un TLD reservado por
# la RFC 2606 que no puede resolver: sirve de marca inequivoca de "esto no es
# de nadie todavia", y si algo intentase navegarlo falla en vez de apuntar a un
# sitio real.
POOL_PLACEHOLDER_DOMAIN_SUFFIX = ".slot.invalid"


def generate_pool_resource_key(base_dir: Path, prefix: str = POOL_RESOURCE_PREFIX) -> str:
    """Clave de recurso aleatoria y libre para un slot nuevo.

    Es minuscula y sin guiones para poder usarse tal cual como nombre de base
    de datos MariaDB, de contenedor Docker y de prefijo de Redis, sin
    transformaciones intermedias que luego haya que deshacer. Se comprueba
    contra el disco para no chocar con un slot existente; la unicidad fuerte
    la da ademas el UNIQUE de `tenant_pool_slots.resource_key` en el control
    plane.
    """
    alphabet = string.ascii_lowercase + string.digits
    for _ in range(64):
        candidate = prefix + "".join(secrets.choice(alphabet) for _ in range(8))
        if not (base_dir / candidate).exists():
            return candidate
    raise RuntimeError("No se pudo generar una clave de recurso libre para el pool")


def is_pool_resource_key(value: str, prefix: str = POOL_RESOURCE_PREFIX) -> bool:
    """Si una cadena TIENE LA FORMA de una clave de recurso del pool.

    Es una heuristica para diagnostico y para que un operador reconozca un
    slot de un vistazo, no una autorizacion: un slug de cliente que fuese
    literalmente `nxs` + 8 alfanumericos daria un falso positivo. La verdad
    sobre que es un slot vive en `tenant_pool_slots` del control plane.
    """
    return bool(re.fullmatch(rf"{re.escape(prefix)}[a-z0-9]{{8}}", (value or "").strip().lower()))


def provision_tenant_secrets(context: StackContext, tenant_dir: Path) -> None:
    """Replica secretos compartidos del template al montaje privado del tenant."""
    source = context.tenant_template_dir / "secrets" / "firebase-service-account.json"
    if not source.is_file():
        return
    destination_dir = tenant_dir / "secrets"
    destination_dir.mkdir(parents=True, exist_ok=True)
    shutil.copy2(source, destination_dir / source.name)


def sql_escape(value: str) -> str:
    return value.replace("\\", "\\\\").replace("'", "\\'")


def build_trusted_origins(domain: str, tenant_port: str) -> str:
    normalized_domain = domain.strip().lower()
    normalized_port = str(tenant_port).strip()
    if normalized_domain == "":
        return ""
    base_https = f"https://{normalized_domain}"
    host_port = f"{normalized_domain}:{normalized_port}" if normalized_port else normalized_domain
    return f"{base_https},{host_port}"


def resolve_default_tenant_base_domain(context: StackContext) -> str:
    tools_cfg = resolve_tools_config(context).values
    raw = (tools_cfg.get("OPS_TENANT_BASE_DOMAIN") or "").strip().strip(".").lower()
    if raw:
        return raw
    labs_cfg = resolve_service_config(context, "labs").values
    raw = (labs_cfg.get("NEXT_PUBLIC_MODULES_LAB_TENANT_BASE_DOMAIN") or "").strip().strip(".").lower()
    if raw:
        return raw
    infra_cfg = resolve_infra_config(context).values
    raw = (infra_cfg.get("CLOUDFLARE_ZONE_NAME") or "").strip().strip(".").lower()
    if raw:
        return raw
    return "nexgestion.es"


def resolve_tenant_domain(context: StackContext, tenant_slug: str, explicit_domain: str | None) -> str:
    raw = (explicit_domain or "").strip().lower().strip(".")
    if raw:
        return raw
    return f"{slugify(tenant_slug)}.{resolve_default_tenant_base_domain(context)}"


def is_host_port_available(port: int) -> bool:
    with socket.socket(socket.AF_INET, socket.SOCK_STREAM) as sock:
        sock.setsockopt(socket.SOL_SOCKET, socket.SO_REUSEADDR, 1)
        try:
            sock.bind(("0.0.0.0", port))
            return True
        except OSError:
            return False


def list_docker_reserved_host_ports() -> set[int]:
    try:
        result = subprocess.run(
            ["docker", "ps", "-a", "--format", "{{.Ports}}"],
            text=True,
            capture_output=True,
            check=False,
        )
    except Exception:
        return set()
    if result.returncode != 0:
        return set()
    reserved: set[int] = set()
    for raw_line in (result.stdout or "").splitlines():
        line = raw_line.strip()
        if not line:
            continue
        for match in DOCKER_HOST_PORT_PATTERN.finditer(line):
            try:
                reserved.add(int(match.group(1)))
            except ValueError:
                continue
    return reserved


def is_effective_host_port_available(port: int) -> bool:
    if not is_host_port_available(port):
        return False
    return port not in list_docker_reserved_host_ports()


def find_next_available_port(start_port: int, max_tries: int = 500) -> int:
    current = int(start_port)
    for _ in range(max_tries):
        if is_effective_host_port_available(current):
            return current
        current += 1
    raise RuntimeError(f"No se encontro puerto libre desde {start_port} en {max_tries} intentos")


def is_docker_port_allocation_error(detail: str) -> bool:
    lowered = str(detail or "").lower()
    return "port is already allocated" in lowered or "bind for 0.0.0.0:" in lowered


def compose_up_with_port_retry(
    *,
    cwd: Path,
    env_path: str,
    current_port: str,
    on_port_change,
    max_attempts: int = 3,
) -> str:
    tenant_port = str(current_port).strip()
    for attempt in range(max_attempts):
        result = run(
            ["docker", "compose", "--env-file", env_path, "up", "-d"],
            cwd=cwd,
            check=False,
            capture_output=True,
        )
        if result.returncode == 0:
            if result.stdout:
                print(result.stdout, end="" if result.stdout.endswith("\n") else "\n")
            if result.stderr:
                print(result.stderr, end="" if result.stderr.endswith("\n") else "\n")
            return tenant_port
        detail = ((result.stdout or "") + "\n" + (result.stderr or "")).strip()
        if attempt >= (max_attempts - 1) or not is_docker_port_allocation_error(detail):
            raise RuntimeError(detail or "docker compose up -d fallo sin detalle")
        next_port = str(find_next_available_port(int(tenant_port) + 1))
        print(f"Puerto {tenant_port} rechazado por Docker. Reintentando con {next_port}.")
        tenant_port = next_port
        on_port_change(tenant_port)
        run(["docker", "compose", "--env-file", env_path, "down", "--remove-orphans"], cwd=cwd, check=False)
    return tenant_port


def refresh_tenant_env_template(context: StackContext) -> None:
    template_path = tenant_base_env_path(context)
    if not template_path.exists():
        raise RuntimeError(f"Falta base tenant: {template_path}")


def tenant_base_env_path(context: StackContext) -> Path:
    primary = context.tenant_template_dir / ".env.crm"
    if primary.exists():
        return primary
    return context.tenant_template_dir / ".env.crm.example"


def write_tenant_env(context: StackContext, env_path: Path, mapping: dict[str, str]) -> None:
    template_path = tenant_base_env_path(context)
    env_text = template_path.read_text(encoding="utf-8")
    override_path = context.tenant_template_dir / ".env.override"
    override_map = parse_env_file(override_path)
    for key, value in override_map.items():
        pattern = re.compile(rf"^(?:export\s+)?{re.escape(key)}=.*$", re.MULTILINE)
        replacement = f"{key}={value}"
        if pattern.search(env_text):
            env_text = pattern.sub(replacement, env_text)
        else:
            if not env_text.endswith("\n"):
                env_text += "\n"
            env_text += replacement + "\n"
    for key, value in mapping.items():
        pattern = re.compile(rf"^(?:export\s+)?{re.escape(key)}=.*$", re.MULTILINE)
        replacement = f"{key}={value}"
        if pattern.search(env_text):
            env_text = pattern.sub(replacement, env_text)
        else:
            if not env_text.endswith("\n"):
                env_text += "\n"
            env_text += replacement + "\n"
    env_path.write_text(env_text if env_text.endswith("\n") else env_text + "\n", encoding="utf-8")


def grant_tenant_modules(context: StackContext, *, base_dir: Path, tenant_slug: str, modules: str) -> int:
    slug = slugify(tenant_slug)
    tenant_dir = (base_dir / slug).resolve()
    base_dir_resolved = base_dir.resolve()
    if slug == "" or tenant_dir.parent != base_dir_resolved or not (tenant_dir / ".env.crm").is_file():
        raise RuntimeError(f"Tenant no encontrado: {tenant_slug}")

    requested = {slugify(item) for item in modules.split(",")}
    requested.discard("")
    if not requested:
        raise RuntimeError("Debes indicar al menos un módulo válido.")

    current = parse_env_file(tenant_dir / ".env.crm")
    allowed = {slugify(item) for item in (current.get("MODULES_ALLOWED", "") or "").split(",")}
    allowed.discard("")
    merged = ",".join(sorted(allowed | requested))
    synchronize_tenant_modules_runtime(tenant_dir, merged)
    print(f"Módulos concedidos a {slug}: {merged}")
    return 0


def replace_tenant_modules(context: StackContext, *, base_dir: Path, tenant_slug: str, modules: str) -> int:
    slug = slugify(tenant_slug)
    tenant_dir = (base_dir / slug).resolve()
    base_dir_resolved = base_dir.resolve()
    if slug == "" or tenant_dir.parent != base_dir_resolved or not (tenant_dir / ".env.crm").is_file():
        raise RuntimeError(f"Tenant no encontrado: {tenant_slug}")

    requested = {slugify(item) for item in modules.split(",") if item.strip()}
    requested.discard("")

    selected = ",".join(sorted(requested))
    synchronize_tenant_modules_runtime(tenant_dir, selected)
    print(f"Módulos sincronizados en {slug}: {selected}")
    return 0


def sync_partner_delegate(
    context: StackContext,
    *,
    base_dir: Path,
    tenant_slug: str,
    mode: str,
    partner_id: int,
    user_id: int,
    email: str,
    name: str,
) -> int:
    slug = slugify(tenant_slug)
    tenant_dir = (base_dir / slug).resolve()
    if tenant_dir.parent != base_dir.resolve() or not (tenant_dir / '.env.crm').is_file():
        raise RuntimeError('Tenant no encontrado o sin .env.crm.')
    if mode not in {'upsert', 'revoke'} or partner_id <= 0 or user_id <= 0 or not email.strip():
        raise RuntimeError('Datos de delegación inválidos.')
    result = run_captured(
        [
            'docker', 'compose', '--env-file', '.env.crm', 'exec', '-T', 'app',
            'php', 'bin/sync_partner_delegate.php', f'--mode={mode}',
            f'--partner-id={partner_id}', f'--user-id={user_id}',
            f'--email={email.strip().lower()}', f'--name={name.strip()}',
        ],
        cwd=tenant_dir,
    )
    if result.returncode != 0:
        raise RuntimeError((result.stderr or result.stdout or 'No se pudo sincronizar el delegado.')[-2000:])
    print((result.stdout or 'Delegación sincronizada.').strip())
    return 0


def wait_for_mariadb_ready(
    mariadb_container: str,
    mariadb_root_password: str,
    *,
    timeout_s: int = MARIADB_READY_TIMEOUT_S,
) -> None:
    """Espera la disponibilidad de MariaDB sin imprimir la credencial root."""
    command = [
        "docker", "exec", mariadb_container, "mariadb-admin", "ping",
        "-h", "127.0.0.1", "-uroot", f"-p{mariadb_root_password}",
    ]
    deadline = time.monotonic() + max(0, timeout_s)
    while True:
        result = subprocess.run(command, text=True, capture_output=True, check=False)
        if result.returncode == 0:
            return
        if time.monotonic() >= deadline:
            raise RuntimeError(
                f"MariaDB no está disponible en el contenedor {mariadb_container} "
                f"tras {timeout_s}s. Revisa 'python ops.py infra status' y los logs del contenedor."
            )
        time.sleep(MARIADB_READY_POLL_S)


def provision_mariadb_database(mariadb_container: str, mariadb_root_password: str, sql: str) -> None:
    result = run(
        ["docker", "exec", mariadb_container, "mariadb", "-uroot", f"-p{mariadb_root_password}", "-e", sql],
        check=False,
        capture_output=True,
    )
    if result.returncode != 0:
        raise RuntimeError("No se pudo crear la base de datos y el usuario del tenant.")


def ensure_infra_ready(
    context: StackContext,
    *,
    mariadb_container: str,
    mariadb_root_password: str,
) -> dict[str, str]:
    env_path = context.infra_dir / ".env"
    example_path = context.infra_dir / ".env.example"
    if not env_path.exists():
        if not example_path.exists():
            raise RuntimeError("No existe docker/infra/.env ni .env.example")
        shutil.copy2(example_path, env_path)
    cfg = resolve_infra_config(context).values
    if (cfg.get("MARIADB_ROOT_PASSWORD") or "").strip() == "":
        raise RuntimeError(f"Falta MARIADB_ROOT_PASSWORD en {env_path}")
    # Un deploy de tenant no puede actualizar ni recrear servicios compartidos.
    # Solo arranca los que falten y conserva los contenedores ya en producción.
    code = infra_up(context, pull=False, recreate=False, no_recreate=True)
    if code != 0:
        raise RuntimeError(f"Fallo levantando infra (exit {code})")
    wait_for_mariadb_ready(mariadb_container, mariadb_root_password)
    return parse_env_file(env_path)


def ensure_tenant_bind_permissions(tenant_dir: Path) -> None:
    data_root = tenant_dir / "data"
    targets = [data_root / "uploads", data_root / "storage", tenant_dir / "modules_custom"]
    for target in targets:
        target.mkdir(parents=True, exist_ok=True)
        for path in [target, *target.rglob("*")]:
            try:
                os.chmod(path, 0o775 if path.is_dir() else 0o664)
            except Exception:
                pass
        if os.name == "posix":
            for path in [target, *target.rglob("*")]:
                try:
                    os.chown(path, 33, 33)
                except Exception:
                    pass


def resolve_labs_data_path(context: StackContext) -> Path | None:
    labs_cfg = resolve_service_config(context, "labs")
    raw = labs_cfg.get("LABS_DATA_PATH", "../module_labs/data").strip()
    if raw == "":
        return None
    path = Path(raw)
    if not path.is_absolute():
        path = (context.labs_dir / path).resolve()
    return path


def resolve_labs_tenants_mount_path(context: StackContext) -> Path:
    labs_cfg = resolve_service_config(context, "labs")
    raw = labs_cfg.get("LABS_TENANTS_MOUNT_PATH", "").strip()
    if raw == "":
        return Path("/srv/nexgestion/tenants")
    return Path(raw)


def resolve_labs_bridge_target(context: StackContext, tenant_slug: str) -> Path:
    return resolve_labs_tenants_mount_path(context) / tenant_slug / "modules_custom"


def ensure_labs_workspace_bridge(context: StackContext, tenant_slug: str, tenant_modules_custom_dir: Path) -> Path | None:
    labs_data_path = resolve_labs_data_path(context)
    if labs_data_path is None:
        return None
    workspace_root = labs_data_path / "tenants" / tenant_slug
    workspace_root.mkdir(parents=True, exist_ok=True)
    target = workspace_root / "modules_custom"
    desired_target = resolve_labs_bridge_target(context, tenant_slug)
    if target.exists() or target.is_symlink():
        try:
            if target.is_symlink() and target.readlink() == desired_target:
                return target
        except Exception:
            pass
        if target.is_symlink() or target.is_file():
            target.unlink()
        elif target.is_dir():
            shutil.rmtree(target, ignore_errors=False)
    try:
        target.symlink_to(desired_target, target_is_directory=True)
    except OSError:
        shutil.copytree(tenant_modules_custom_dir, target, dirs_exist_ok=True)
    return target


def verify_tenant(tenant_dir: Path, labs_env: dict[str, str], context: StackContext) -> dict[str, object]:
    env_file = tenant_dir / ".env.crm"
    tenant_env = parse_env_file(env_file)
    tenant_slug = (tenant_env.get("TENANT_SLUG", "") or tenant_dir.name).strip().lower()
    runtime_json = context.labs_dir / "runtime.generated.json"

    def ok(message: str) -> dict[str, object]:
        return {"ok": True, "message": message}

    def fail(message: str) -> dict[str, object]:
        return {"ok": False, "message": message}

    result: dict[str, object] = {
        "tenant_dir": str(tenant_dir.resolve()),
        "tenant_slug": tenant_slug,
        "checks": [],
        "status": "ok",
    }
    checks: list[dict[str, object]] = result["checks"]  # type: ignore[assignment]

    if not env_file.exists():
        checks.append(fail(f"Falta {env_file.name}"))
        result["status"] = "error"
        return result

    for key in ["TENANT_SLUG", "TENANT_DOMAIN", "APP_URL", "MODULES_CUSTOM_PATH", "LABS_PUBLIC_BASE_URL", "LABS_SHARED_SECRET"]:
        checks.append(ok(f"{key} presente") if tenant_env.get(key, "").strip() else fail(f"{key} vacío o ausente"))

    labs_public_base_url = labs_env.get("LABS_PUBLIC_BASE_URL", "").strip().rstrip("/")
    tenant_public_base_url = tenant_env.get("LABS_PUBLIC_BASE_URL", "").strip().rstrip("/")
    checks.append(
        ok("LABS_PUBLIC_BASE_URL sincronizada")
        if tenant_public_base_url and tenant_public_base_url == labs_public_base_url
        else fail("LABS_PUBLIC_BASE_URL no coincide entre tenant y Labs")
    )

    labs_shared_secret = labs_env.get("LABS_SHARED_SECRET", "").strip()
    tenant_shared_secret = tenant_env.get("LABS_SHARED_SECRET", "").strip()
    checks.append(
        ok("LABS_SHARED_SECRET sincronizado")
        if tenant_shared_secret and tenant_shared_secret == labs_shared_secret
        else fail("LABS_SHARED_SECRET no coincide entre tenant y Labs")
    )

    tenant_modules_custom_dir = tenant_dir / "modules_custom"
    checks.append(
        ok(f"Directorio modules_custom presente: {tenant_modules_custom_dir}")
        if tenant_modules_custom_dir.is_dir()
        else fail(f"No existe modules_custom en {tenant_modules_custom_dir}")
    )

    labs_data_path = resolve_labs_data_path(context)
    expected_bridge_target = resolve_labs_bridge_target(context, tenant_slug)
    bridge_dir = (labs_data_path / "tenants" / tenant_slug / "modules_custom") if labs_data_path else None
    if bridge_dir and (bridge_dir.exists() or bridge_dir.is_symlink()):
        checks.append(ok(f"Bridge Labs presente: {bridge_dir}"))
        if bridge_dir.is_symlink():
            try:
                current_target = bridge_dir.readlink()
                checks.append(
                    ok("Bridge symlink apunta a la ruta montada configurada para Labs")
                    if current_target == expected_bridge_target
                    else fail(f"Bridge symlink apunta a {current_target}, esperado {expected_bridge_target}")
                )
            except Exception as exc:
                checks.append(fail(f"No se pudo resolver el symlink del bridge: {exc}"))
        elif bridge_dir.is_dir():
            checks.append(ok("Bridge tipo directorio presente (modo copia/sin symlink)"))
    else:
        checks.append(fail(f"Bridge Labs ausente: {bridge_dir}"))

    app_url = tenant_env.get("APP_URL", "").strip().rstrip("/")
    tenant_domain = tenant_env.get("TENANT_DOMAIN", "").strip().lower()
    parsed_app_url = urlparse(app_url) if app_url else None
    checks.append(
        ok("APP_URL corresponde al dominio del tenant")
        if parsed_app_url and (parsed_app_url.hostname or "").lower() == tenant_domain
        else fail("APP_URL no coincide con TENANT_DOMAIN")
    )

    if runtime_json.exists():
        runtime_payload = json.loads(runtime_json.read_text(encoding="utf-8"))
        runtime_public_url = str(runtime_payload.get("public_base_url", "") or "").strip().rstrip("/")
        runtime_host = str(runtime_payload.get("public_host", "") or "").strip().lower()
        labs_host = (urlparse(labs_public_base_url).hostname or "").lower() if labs_public_base_url else ""
        checks.append(
            ok("runtime.generated.json coincide con LABS_PUBLIC_BASE_URL")
            if runtime_public_url == labs_public_base_url and runtime_host == labs_host
            else fail("runtime.generated.json no coincide con la configuración pública de Labs")
        )
        promotion = runtime_payload.get("promotion") or {}
        runtime_source_modes = promotion.get("source_modes") or []
        if not isinstance(runtime_source_modes, list):
            runtime_source_modes = []
        normalized_source_modes = sorted({str(mode).strip().lower() for mode in runtime_source_modes if str(mode).strip()})
        checks.append(
            ok("Contrato de promoción Labs -> tenant presente")
            if str(promotion.get("publish_endpoint_path") or "").strip() == "/labs_publish.php"
            and str(promotion.get("target_scope") or "").strip() == "modules_custom"
            and normalized_source_modes == ["external_invite", "sandbox", "tenant"]
            and app_url != ""
            else fail("runtime.generated.json no declara el contrato de promoción esperado")
        )

    checks.append(
        ok("Entrada standalone de Labs resoluble desde tenant")
        if labs_public_base_url
        else fail("No se puede resolver la entrada standalone de Labs")
    )

    if any(check["ok"] is False for check in checks):
        result["status"] = "error"
    return result


def verify_tenant_bridge_status(context: StackContext, tenant_dir: Path) -> tuple[str, str, dict[str, object] | None]:
    labs_env = resolve_service_config(context, "labs").values
    if not labs_env:
        return "skip", f"Labs no configurado: falta {context.labs_dir / '.env'}", None
    tenant_report = verify_tenant(tenant_dir.resolve(), labs_env, context)
    status = str(tenant_report.get("status", "error")).lower()
    if status == "ok":
        return "ok", "bridge CRM <-> Labs verificado", tenant_report
    failed_checks = [str(check.get("message", "error desconocido")) for check in tenant_report.get("checks", []) if not bool(check.get("ok"))]
    summary = "; ".join(failed_checks[:4]).strip() or "falló la verificación del bridge CRM <-> Labs"
    return "error", summary, tenant_report


def run_verify(context: StackContext, tenant_dir: Path | None, tenants_base_dir: Path | None, tenant_slug: str | None, emit_json: bool) -> int:
    labs_env = resolve_service_config(context, "labs").values
    if not labs_env:
        print(f"[error] Falta {context.labs_dir / '.env'} o está vacío.")
        return 2
    tenants: list[Path] = []
    if tenant_dir:
        tenants.append(tenant_dir.resolve())
    else:
        base_dir = tenants_base_dir
        if base_dir is None:
            raw = labs_env.get("LABS_TENANTS_BASE_DIR", "../tenants")
            path = Path(raw)
            if not path.is_absolute():
                path = (context.labs_dir / path).resolve()
            base_dir = path
        if not base_dir.exists():
            print(f"[error] Base de tenants no encontrada: {base_dir}")
            return 2
        for entry in sorted(base_dir.iterdir()):
            if not entry.is_dir():
                continue
            if tenant_slug and entry.name.strip().lower() != tenant_slug.strip().lower():
                continue
            tenants.append(entry)
    if not tenants:
        print("[error] No se encontraron tenants para verificar.")
        return 2
    report = {"labs_env": str((context.labs_dir / '.env').resolve()), "tenants": []}
    has_errors = False
    for current in tenants:
        tenant_report = verify_tenant(current, labs_env, context)
        report["tenants"].append(tenant_report)
        slug = str(tenant_report.get("tenant_slug", current.name))
        status = str(tenant_report.get("status", "error")).upper()
        print(f"\n[{status}] {slug} -> {current}")
        for check in tenant_report.get("checks", []):
            marker = "OK" if bool(check.get("ok")) else "FAIL"
            print(f"  - [{marker}] {check.get('message', '')}")
        if tenant_report.get("status") != "ok":
            has_errors = True
    if emit_json:
        print("\n" + json.dumps(report, ensure_ascii=False, indent=2))
    return 1 if has_errors else 0


def tenant_dir(base_dir: Path, slug: str) -> Path:
    path = base_dir / slug
    if not (path / ".env.crm").exists():
        raise RuntimeError(f"No existe .env.crm para tenant '{slug}' en {path}")
    return path


def tenant_dirs(base_dir: Path) -> list[Path]:
    result: list[Path] = []
    if not base_dir.exists():
        return result
    for entry in sorted(base_dir.iterdir(), key=lambda item: item.name):
        if not entry.is_dir():
            continue
        if (entry / "docker-compose.yml").exists() and (entry / ".env.crm").exists():
            result.append(entry)
    return result


def backup_tenant(
    context: StackContext,
    *,
    base_dir: Path,
    slug: str,
    output_dir: Path,
    mariadb_container: str,
    mariadb_root_password: str,
    yes: bool,
) -> int:
    if mariadb_root_password.strip() == "":
        raise RuntimeError("Falta MARIADB_ROOT_PASSWORD para ejecutar el backup")
    output_dir.mkdir(parents=True, exist_ok=True)
    tdir = tenant_dir(base_dir, slug)
    env = parse_env_file(tdir / ".env.crm")
    db_name = env.get("DB_NAME", "")
    db_user = env.get("DB_USER", "")
    db_host = env.get("DB_HOST", "")
    image = env.get("CRM_IMAGE", "")
    if db_name == "":
        raise RuntimeError("DB_NAME vacío en .env.crm")
    ts = datetime.now(timezone.utc).strftime("%Y%m%dT%H%M%SZ")
    backup_path = output_dir / f"{slug}_{ts}.tar.gz"
    if not yes:
        print(f"Tenant: {slug}")
        print(f"DB: {db_name}")
        print(f"Host DB: {db_host}")
        print(f"Imagen: {image}")
        confirm = ask("Continuar backup? (s/n)", "n").lower()
        if confirm not in {"s", "si", "sí", "y", "yes"}:
            print("Cancelado.")
            return 0
    with tempfile.TemporaryDirectory(prefix=f"nxg_backup_{slug}_") as tmp_raw:
        tmp = Path(tmp_raw)
        export_dir = tmp / "export"
        export_dir.mkdir(parents=True, exist_ok=True)
        dump_file = export_dir / "db.sql"
        with dump_file.open("w", encoding="utf-8", newline="\n") as fh:
            print("$ docker exec ... mariadb-dump", db_name)
            proc = subprocess.run(
                [
                    "docker", "exec", mariadb_container, "mariadb-dump", "-uroot", f"-p{mariadb_root_password}",
                    "--single-transaction", "--routines", "--events", db_name,
                ],
                text=True,
                stdout=fh,
                stderr=subprocess.PIPE,
            )
            if proc.returncode != 0:
                raise RuntimeError(proc.stderr.strip() or "mariadb-dump falló")
        shutil.copy2(tdir / ".env.crm", export_dir / ".env.crm")
        if (tdir / "docker-compose.yml").exists():
            shutil.copy2(tdir / "docker-compose.yml", export_dir / "docker-compose.yml")
        for rel in ["data/uploads", "data/storage", "modules_custom"]:
            src = tdir / rel
            if src.exists():
                shutil.copytree(src, export_dir / rel, dirs_exist_ok=True)
        manifest = {
            "tenant_slug": slug,
            "created_at_utc": ts,
            "db_name": db_name,
            "db_user": db_user,
            "db_host": db_host,
            "crm_image": image,
            "source_tenant_path": str(tdir),
        }
        (export_dir / "manifest.json").write_text(json.dumps(manifest, indent=2, ensure_ascii=False) + "\n", encoding="utf-8")
        with tarfile.open(backup_path, "w:gz") as tar:
            tar.add(export_dir, arcname=slug)
    print(f"Backup OK: {backup_path}")
    return 0


def _sql_escape(value: str) -> str:
    return value.replace("\\", "\\\\").replace("'", "\\'")


def _replace_tag(image: str, tag: str) -> str:
    repo = image.rsplit(":", 1)[0] if ":" in image else image
    return f"{repo}:{tag}"


def restore_tenant(
    context: StackContext,
    *,
    backup: Path,
    base_dir: Path,
    tenant_slug: str | None,
    tenant_port: str | None,
    image_tag: str | None,
    mariadb_container: str,
    mariadb_root_password: str,
    yes: bool,
) -> int:
    if mariadb_root_password.strip() == "":
        raise RuntimeError("Falta MARIADB_ROOT_PASSWORD para ejecutar el restore")
    if not backup.exists():
        raise RuntimeError(f"No existe backup: {backup}")
    base_dir.mkdir(parents=True, exist_ok=True)
    compose_template = context.tenant_template_dir / "docker-compose.yml"
    with tempfile.TemporaryDirectory(prefix="nxg_restore_") as tmp_raw:
        tmp = Path(tmp_raw)
        with tarfile.open(backup, "r:gz") as tar:
            tar.extractall(tmp)
        top_dirs = [path for path in tmp.iterdir() if path.is_dir()]
        if not top_dirs:
            raise RuntimeError("Backup inválido: no hay carpeta raíz")
        src = top_dirs[0]
        manifest_file = src / "manifest.json"
        manifest = json.loads(manifest_file.read_text(encoding="utf-8")) if manifest_file.exists() else {}
        src_env = parse_env_file(src / ".env.crm")
        src_slug = manifest.get("tenant_slug") or src.name
        dst_slug = tenant_slug or ask("Slug destino", str(src_slug))
        dst_port = tenant_port or src_env.get("TENANT_PORT", "8180")
        try:
            dst_port_int = int(str(dst_port).strip())
        except ValueError as exc:
            raise RuntimeError(f"Puerto destino inválido: {dst_port}") from exc
        if not is_effective_host_port_available(dst_port_int):
            new_port = find_next_available_port(dst_port_int + 1)
            print(f"Puerto {dst_port_int} ocupado. Se reasigna automáticamente a {new_port}.")
            dst_port = str(new_port)
        dst_dir = base_dir / dst_slug
        if dst_dir.exists():
            raise RuntimeError(f"Ya existe tenant destino: {dst_dir}")
        db_name = src_env.get("DB_NAME", f"crm_{dst_slug}")
        db_user = src_env.get("DB_USER", f"crm_{dst_slug}")
        db_pass = src_env.get("DB_PASS", "")
        if db_pass == "":
            raise RuntimeError("DB_PASS vacío en backup")
        image = src_env.get("CRM_IMAGE", "sergewinters/nexgestion:latest")
        if image_tag:
            image = _replace_tag(image, image_tag)
        if not yes:
            print(f"Backup: {backup}")
            print(f"Origen: {src_slug}")
            print(f"Destino: {dst_slug}")
            print(f"Puerto: {dst_port}")
            print(f"DB: {db_name} ({db_user})")
            print(f"Imagen: {image}")
            confirm = ask("Continuar restore? (s/n)", "n").lower()
            if confirm not in {"s", "si", "sí", "y", "yes"}:
                print("Cancelado.")
                return 0
        dst_dir.mkdir(parents=True, exist_ok=False)
        compose_src = src / "docker-compose.yml"
        shutil.copy2(compose_src if compose_src.exists() else compose_template, dst_dir / "docker-compose.yml")
        (dst_dir / "data" / "uploads").mkdir(parents=True, exist_ok=True)
        (dst_dir / "data" / "storage").mkdir(parents=True, exist_ok=True)
        (dst_dir / "modules_custom").mkdir(parents=True, exist_ok=True)
        provision_tenant_secrets(context, dst_dir)
        for rel in ["data/uploads", "data/storage", "modules_custom"]:
            source = src / rel
            if source.exists():
                shutil.copytree(source, dst_dir / rel, dirs_exist_ok=True)
        env_out = dict(src_env)
        env_out["TENANT_CONTAINER_NAME"] = f"nexgestion_tenant_{dst_slug}"
        env_out["TENANT_BIND_IP"] = env_out.get("TENANT_BIND_IP", "127.0.0.1")
        env_out["TENANT_PORT"] = str(dst_port)
        env_out["TENANT_SLUG"] = dst_slug
        env_out["CRM_IMAGE"] = image
        env_out["DB_HOST"] = "mariadb"
        env_out["DB_PORT"] = "3306"
        env_out["DB_NAME"] = db_name
        env_out["DB_USER"] = db_user
        env_out["DB_PASS"] = db_pass
        env_out["REDIS_HOST"] = "redis"
        env_out["REDIS_PORT"] = "6379"
        env_out["CRM_INSTALLED"] = "true"
        env_out["MODULES_CUSTOM_PATH"] = "/var/www/html/modules_custom"
        lines = [f"{key}={env_out[key]}" for key in sorted(env_out.keys())]
        (dst_dir / ".env.crm").write_text("\n".join(lines) + "\n", encoding="utf-8")
        ensure_tenant_bind_permissions(dst_dir)
        ensure_labs_workspace_bridge(context, dst_slug, dst_dir / "modules_custom")
        sql = (
            f"CREATE DATABASE IF NOT EXISTS `{db_name}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
            f"CREATE USER IF NOT EXISTS '{_sql_escape(db_user)}'@'%' IDENTIFIED BY '{_sql_escape(db_pass)}';"
            f"ALTER USER '{_sql_escape(db_user)}'@'%' IDENTIFIED BY '{_sql_escape(db_pass)}';"
            f"GRANT ALL PRIVILEGES ON `{db_name}`.* TO '{_sql_escape(db_user)}'@'%';"
            "FLUSH PRIVILEGES;"
        )
        subprocess.run(["docker", "exec", mariadb_container, "mariadb", "-uroot", f"-p{mariadb_root_password}", "-e", sql], check=True, text=True)
        dump_file = src / "db.sql"
        if not dump_file.exists():
            raise RuntimeError("Backup inválido: falta db.sql")
        with dump_file.open("r", encoding="utf-8") as fh:
            proc = subprocess.run(
                ["docker", "exec", "-i", mariadb_container, "mariadb", "-uroot", f"-p{mariadb_root_password}", db_name],
                stdin=fh,
                text=True,
                stderr=subprocess.PIPE,
            )
            if proc.returncode != 0:
                raise RuntimeError(proc.stderr.strip() or "Import SQL falló")
        def _persist_restore_port(next_port: str) -> None:
            nonlocal dst_port
            dst_port = next_port
            env_out["TENANT_PORT"] = dst_port
            lines = [f"{key}={env_out[key]}" for key in sorted(env_out.keys())]
            (dst_dir / ".env.crm").write_text("\n".join(lines) + "\n", encoding="utf-8")

        dst_port = compose_up_with_port_retry(
            cwd=dst_dir,
            env_path=".env.crm",
            current_port=str(dst_port),
            on_port_change=_persist_restore_port,
        )
        labs_status, labs_message, _ = verify_tenant_bridge_status(context, dst_dir)
        if labs_status == "ok":
            print(f"Labs verify: {labs_message}")
        elif labs_status == "skip":
            print(f"Labs verify: SKIP ({labs_message})")
        else:
            raise RuntimeError(f"Labs verify: {labs_message}")
        print(f"Restore OK en: {dst_dir}")
        print(f"Tenant: {dst_slug}")
        print(f"Puerto: {dst_port}")
    return 0


def destroy_existing_tenant(
    context: StackContext,
    *,
    tenant_dir: Path,
    mariadb_container: str,
    mariadb_root_password: str,
    fallback_container_name: str,
    fallback_db_name: str,
    fallback_db_user: str,
    tenant_slug: str,
) -> None:
    env = parse_env_file(tenant_dir / ".env.crm")
    container_name = (env.get("TENANT_CONTAINER_NAME") or fallback_container_name).strip() or fallback_container_name
    db_name = (env.get("DB_NAME") or fallback_db_name).strip() or fallback_db_name
    db_user = (env.get("DB_USER") or fallback_db_user).strip() or fallback_db_user
    if tenant_dir.exists():
        run(["docker", "compose", "--env-file", ".env.crm", "down", "-v", "--remove-orphans"], cwd=tenant_dir, check=False)
    if mariadb_root_password.strip():
        sql = (
            f"DROP DATABASE IF EXISTS `{db_name}`;"
            f"DROP USER IF EXISTS '{sql_escape(db_user)}'@'%';"
            "FLUSH PRIVILEGES;"
        )
        run(["docker", "exec", mariadb_container, "mariadb", "-uroot", f"-p{mariadb_root_password}", "-e", sql], check=False)
    if tenant_dir.exists():
        shutil.rmtree(tenant_dir, ignore_errors=False)
    bridge_root = resolve_labs_data_path(context)
    if bridge_root is not None:
        workspace_root = bridge_root / "tenants" / tenant_slug
        if workspace_root.exists():
            shutil.rmtree(workspace_root, ignore_errors=True)


def wait_for_tenant_app_ready(tenant_dir: Path, timeout_s: int = 90) -> tuple[bool, str]:
    return wait_for_app_ready(tenant_dir, timeout_s=timeout_s, strict=True)


def generate_vapid_in_container(container_name: str, subject_email: str) -> dict[str, str]:
    proc = run(["docker", "exec", container_name, "php", "bin/webpush_generate_vapid.php"], capture_output=True)
    data: dict[str, str] = {}
    for raw in (proc.stdout or "").splitlines():
        line = raw.strip()
        if "=" not in line:
            continue
        key, value = line.split("=", 1)
        key = key.strip()
        value = value.strip()
        if key in {"WEBPUSH_VAPID_PUBLIC_KEY", "WEBPUSH_VAPID_PRIVATE_KEY", "WEBPUSH_VAPID_SUBJECT"}:
            data[key] = value
    if "WEBPUSH_VAPID_PUBLIC_KEY" not in data or "WEBPUSH_VAPID_PRIVATE_KEY" not in data:
        raise RuntimeError("No se pudieron generar claves VAPID en el contenedor")
    data["WEBPUSH_VAPID_SUBJECT"] = f"mailto:{subject_email}"
    return data


def run_migrations_in_container(container_name: str) -> None:
    commands = [
        ["docker", "exec", container_name, "php", "bin/migrate_core_and_modules.php"],
        ["docker", "exec", container_name, "php", "bin/migrate_modules.php"],
    ]
    for index, cmd in enumerate(commands):
        result = run(cmd, check=False, capture_output=True)
        if result.returncode == 0:
            if index == 1:
                print("Migraciones ejecutadas con fallback legacy (migrate_modules.php).")
            return
        detail = (result.stderr or "").strip() or (result.stdout or "").strip() or f"exit {result.returncode}"
        if "Could not open input file" in detail and index < len(commands) - 1:
            continue
        raise RuntimeError(detail)


def run_module_registry_sync_in_container(container_name: str) -> None:
    result = run(["docker", "exec", container_name, "php", "bin/sync_module_registry.php"], check=False, capture_output=True)
    if result.returncode == 0:
        return
    detail = (result.stderr or "").strip() or (result.stdout or "").strip() or f"exit {result.returncode}"
    if "Could not open input file" in detail:
        print("Sync de registro/rutas públicas no disponible en esta versión (skip).")
        return
    raise RuntimeError(detail)


def register_crm_in_store(
    store_url: str,
    admin_token: str,
    crm_id: str,
    tenant_slug: str,
    tenant_domain: str,
    admin_email: str,
    verify_tls: bool = True,
) -> tuple[bool, str]:
    base = store_url.strip().rstrip("/")
    token = admin_token.strip()
    if base == "" or token == "":
        return False, "Store URL/token no configurados"

    payload = {
        "crm_id": crm_id,
        "tenant_slug": tenant_slug,
        "tenant_domain": tenant_domain,
        "admin_email": admin_email,
    }
    data = json.dumps(payload).encode("utf-8")
    req = urllib_request.Request(
        base + "/api/v1/crm/register",
        data=data,
        headers={"Content-Type": "application/json", "Accept": "application/json", "X-STORE-ADMIN-TOKEN": token},
        method="POST",
    )
    try:
        ssl_ctx = ssl.create_default_context() if verify_tls else ssl._create_unverified_context()
        with urllib_request.urlopen(req, timeout=12, context=ssl_ctx) as resp:
            raw = resp.read().decode("utf-8", errors="ignore")
            body = json.loads(raw or "{}")
            if isinstance(body, dict) and bool(body.get("ok", False)):
                return True, "ok"
            return False, str(body.get("error", "respuesta invalida"))
    except Exception as exc:
        return False, str(exc)


def deploy_tenant(
    context: StackContext,
    *,
    base_dir: Path,
    tenant_slug: str,
    domain: str,
    tenant_port: str,
    admin_name: str,
    admin_email: str,
    admin_password: str,
    official_contact_name: str,
    official_contact_email: str,
    official_contact_phone: str,
    modules_allowed: str,
    mariadb_container: str,
    mariadb_root_password: str,
    db_name: str,
    db_user: str,
    db_pass: str,
    reset_existing: bool,
    send_email_enabled: bool,
    mail_to: str | None,
    integration_client_id: str = "",
    integration_client_secret: str = "",
    pool_mode: bool = False,
) -> int:
    """Despliega un tenant.

    Con ``pool_mode=True`` despliega un SLOT DE RESERVA: el mismo tenant, con
    la misma imagen, el mismo esquema migrado y los mismos permisos
    materializados, pero sin publicar nada hacia fuera. En concreto omite:

    - ``publish_tenant_edge()``: ni registro A en Cloudflare ni proxy/certificado
      en NPMplus. Un slot no tiene dominio publico hasta que se reclama, asi que
      no hay nada que publicar ni certificado que gastar contra el rate-limit de
      Let's Encrypt.
    - ``register_crm_in_store()``: el Store indexa por ``crm_id`` y lo veria como
      un CRM vivo de un cliente que aun no existe.
    - El correo de bienvenida: no hay destinatario todavia.

    Todo lo demas -pull, arranque, VAPID, alta de admin de servicio,
    ``sincronizar()``, migraciones de core y modulos, sync de registro- se
    ejecuta igual, que es justo el trabajo que el pool existe para pre-pagar.

    El ``tenant_slug`` que recibe en modo pool es la CLAVE DE RECURSO aleatoria,
    no un slug de cliente: da nombre al directorio, al contenedor, a la base de
    datos y al prefijo de Redis, y no se renombra nunca. Ver
    PROMPTS/planes/plan-pool-tenants-onboarding-instantaneo.md.
    """
    if mariadb_root_password.strip() == "":
        raise RuntimeError("Falta MARIADB_ROOT_PASSWORD para ejecutar el deploy")
    refresh_tenant_env_template(context)
    if not (context.tenant_template_dir / "docker-compose.yml").exists() or not tenant_base_env_path(context).exists():
        raise RuntimeError("No se encontraron plantillas tenant en docker/tenant")
    tools_env = resolve_tools_config(context).values
    infra_env = ensure_infra_ready(
        context,
        mariadb_container=mariadb_container,
        mariadb_root_password=mariadb_root_password,
    )
    npplus_cfg = tenant_edge_config(tools_env, infra_env)
    normalized_slug = slugify(tenant_slug)
    try:
        port_int = int(tenant_port)
    except ValueError as exc:
        raise RuntimeError(f"Puerto tenant inválido: {tenant_port}") from exc
    if not is_effective_host_port_available(port_int):
        new_port = find_next_available_port(port_int + 1)
        print(f"Puerto {port_int} ocupado. Se reasigna automáticamente a {new_port}.")
        tenant_port = str(new_port)
    public_url = f"https://{domain}"
    public_ip = detect_public_ip()
    tenant_dir = base_dir / normalized_slug
    container_name = f"nexgestion_tenant_{normalized_slug}"
    if tenant_dir.exists():
        if not reset_existing:
            raise RuntimeError(f"La carpeta tenant ya existe: {tenant_dir}. Usa --reset-existing para destruirla y recrearla.")
        print("\n--- Eliminando tenant previo para recreación limpia ---")
        destroy_existing_tenant(
            context,
            tenant_dir=tenant_dir,
            mariadb_container=mariadb_container,
            mariadb_root_password=mariadb_root_password,
            fallback_container_name=container_name,
            fallback_db_name=db_name,
            fallback_db_user=db_user,
            tenant_slug=normalized_slug,
        )
    print("\n--- Preparando carpeta tenant ---")
    tenant_dir.mkdir(parents=True, exist_ok=False)
    shutil.copy2(context.tenant_template_dir / "docker-compose.yml", tenant_dir / "docker-compose.yml")
    (tenant_dir / "data" / "uploads").mkdir(parents=True, exist_ok=True)
    (tenant_dir / "data" / "storage").mkdir(parents=True, exist_ok=True)
    modules_custom_dir = tenant_dir / "modules_custom"
    modules_custom_dir.mkdir(parents=True, exist_ok=True)
    provision_tenant_secrets(context, tenant_dir)
    ensure_tenant_bind_permissions(tenant_dir)
    labs_bridge_path = ensure_labs_workspace_bridge(context, normalized_slug, modules_custom_dir)
    redis_prefix = f"crm:{normalized_slug}:"
    session_redis_prefix = f"sess:crm:{normalized_slug}:"
    cookie_name = "nxg_sid_" + random_secret(20).lower()
    labs_cfg = resolve_service_config(context, "labs").values
    store_url = tools_env.get("MODULE_STORE_URL", "").strip() or "https://store.nexgestion.es"
    store_secret = tools_env.get("MODULE_STORE_SHARED_SECRET", "").strip() or tools_env.get("STORE_SHARED_SECRET", "").strip()
    env_map = {
        "TENANT_CONTAINER_NAME": container_name,
        "TENANT_BIND_IP": "127.0.0.1",
        "TENANT_PORT": tenant_port,
        "TENANT_SLUG": normalized_slug,
        "TENANT_DOMAIN": domain,
        "APP_URL": public_url,
        "MODULES_CUSTOM_PATH": "/var/www/html/modules_custom",
        "MODULES_ALLOWED": modules_allowed,
        "CRM_IMAGE": "sergewinters/nexgestion:latest",
        "CRM_INSTALLED": "true",
        "APP_NAME": "NEXGestion",
        "ASSET_VERSION": f"initial-{datetime.now().strftime('%Y%m%d%H%M%S%f')}",
        "APP_CRYPTO_KEY": random_secret(64),
        "DB_DRIVER": "mysql",
        "DB_HOST": "mariadb",
        "DB_PORT": "3306",
        "DB_NAME": db_name,
        "DB_USER": db_user,
        "DB_PASS": db_pass,
        "CACHE_DRIVER": "redis",
        "REDIS_HOST": "redis",
        "REDIS_PORT": "6379",
        "REDIS_PREFIX": redis_prefix,
        "SESSION_DRIVER": "redis",
        "SESSION_REDIS_HOST": "redis",
        "SESSION_REDIS_PORT": "6379",
        "SESSION_REDIS_DB": "1",
        "SESSION_REDIS_PREFIX": session_redis_prefix,
        "SESSION_COOKIE_NAME": cookie_name,
        "ADMIN_NAME": admin_name,
        "ADMIN_EMAIL": admin_email,
        "ADMIN_CONTACT_NAME": official_contact_name,
        "ADMIN_CONTACT_EMAIL": official_contact_email,
        "ADMIN_CONTACT_PHONE": official_contact_phone,
        "OFFICIAL_PARTNER_NAME": official_contact_name,
        "OFFICIAL_PARTNER_EMAIL": official_contact_email,
        "OFFICIAL_PARTNER_PHONE": official_contact_phone,
        "MODULE_STORE_ENABLED": "0",
        "MODULE_STORE_URL": store_url,
        "MODULE_STORE_TIMEOUT": tools_env.get("MODULE_STORE_TIMEOUT", "10").strip() or "10",
        "MODULE_STORE_SHARED_SECRET": store_secret,
        "CONTROL_PLANE_URL": tools_env.get("CONTROL_PLANE_URL", "").strip(),
        "CONTROL_PLANE_INTEGRATION_CLIENT_ID": integration_client_id.strip(),
        "CONTROL_PLANE_INTEGRATION_CLIENT_SECRET": integration_client_secret.strip(),
        "LABS_ENABLED": "0",
        "LABS_PUBLIC_BASE_URL": labs_cfg.get("LABS_PUBLIC_BASE_URL", "").strip() or "https://labs.nexgestion.es",
        "LABS_SHARED_SECRET": labs_cfg.get("LABS_SHARED_SECRET", "").strip() or labs_cfg.get("AUTH_SECRET", "").strip(),
    }
    trusted_origins = [build_trusted_origins(domain, tenant_port)]
    if public_ip:
        trusted_origins.append(f"{public_ip}:{tenant_port}")
    env_map["APP_TRUSTED_ORIGINS"] = ",".join([item for item in trusted_origins if item]).strip(",")
    warnings: list[str] = []
    write_tenant_env(context, tenant_dir / ".env.crm", env_map)
    print("\n--- Creando DB y usuario ---")
    sql = (
        f"CREATE DATABASE IF NOT EXISTS `{db_name}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
        f"CREATE USER IF NOT EXISTS '{sql_escape(db_user)}'@'%' IDENTIFIED BY '{sql_escape(db_pass)}';"
        f"ALTER USER '{sql_escape(db_user)}'@'%' IDENTIFIED BY '{sql_escape(db_pass)}';"
        f"GRANT ALL PRIVILEGES ON `{db_name}`.* TO '{sql_escape(db_user)}'@'%';"
        "FLUSH PRIVILEGES;"
    )
    provision_mariadb_database(mariadb_container, mariadb_root_password, sql)
    print("\n--- Descargando imagen app del tenant ---")
    run(["docker", "compose", "--env-file", ".env.crm", "pull", "app"], cwd=tenant_dir, check=True)
    print("\n--- Levantando tenant ---")
    def _persist_tenant_port(next_port: str) -> None:
        nonlocal tenant_port
        tenant_port = next_port
        env_map["TENANT_PORT"] = tenant_port
        trusted_origins = [build_trusted_origins(domain, tenant_port)]
        if public_ip:
            trusted_origins.append(f"{public_ip}:{tenant_port}")
        env_map["APP_TRUSTED_ORIGINS"] = ",".join([item for item in trusted_origins if item]).strip(",")
        write_tenant_env(context, tenant_dir / ".env.crm", env_map)

    tenant_port = compose_up_with_port_retry(
        cwd=tenant_dir,
        env_path=".env.crm",
        current_port=tenant_port,
        on_port_change=_persist_tenant_port,
    )
    ready_ok, ready_detail = wait_for_tenant_app_ready(tenant_dir)
    if not ready_ok:
        raise RuntimeError(f"Error arranque app tenant: {ready_detail}")
    ensure_tenant_bind_permissions(tenant_dir)
    print("\n--- Generando claves VAPID por tenant ---")
    vapid_map = generate_vapid_in_container(container_name, admin_email)
    env_map.update(vapid_map)
    write_tenant_env(context, tenant_dir / ".env.crm", env_map)
    run(["docker", "compose", "--env-file", ".env.crm", "pull", "app"], cwd=tenant_dir, check=True)
    run(["docker", "compose", "--env-file", ".env.crm", "up", "-d", "--force-recreate"], cwd=tenant_dir, check=True)
    ready_ok, ready_detail = wait_for_tenant_app_ready(tenant_dir)
    if not ready_ok:
        raise RuntimeError(f"Error arranque app tenant tras VAPID: {ready_detail}")
    print("\n--- Provision inicial CRM (admin + migraciones) ---")
    run(
        [
            "docker", "exec", container_name, "php", "bin/provision_tenant.php",
            f"--admin-name={admin_name}", f"--admin-email={admin_email}", f"--admin-password={admin_password}",
            "--db-driver=mysql", "--db-host=mariadb", "--db-port=3306",
            f"--db-name={db_name}", f"--db-user={db_user}", f"--db-pass={db_pass}", "--write-env=0",
        ],
        check=True,
    )
    if modules_allowed.strip():
        print("\n--- Activando módulos autorizados para el tenant ---")
        run(["docker", "exec", container_name, "php", "bin/activate_tenant_modules.php"], check=True)
    print("\n--- Aplicando migraciones core+módulos instalados ---")
    run_migrations_in_container(container_name)
    print("\n--- Sincronizando registro y rutas públicas de módulos ---")
    run_module_registry_sync_in_container(container_name)
    if pool_mode:
        print("\n--- Store: omitido (slot de reserva sin cliente asignado) ---")
        reg_ok, reg_msg = True, "omitido en modo pool"
    else:
        print("\n--- Registrando CRM en Store central ---")
        store_admin_token = tools_env.get("STORE_ADMIN_TOKEN", "").strip() or tools_env.get("MODULE_STORE_ADMIN_TOKEN", "").strip()
        reg_ok, reg_msg = register_crm_in_store(
            store_url=store_url,
            admin_token=store_admin_token,
            crm_id=normalized_slug,
            tenant_slug=normalized_slug,
            tenant_domain=domain,
            admin_email=admin_email,
            verify_tls=parse_bool(tools_env.get("STORE_VERIFY_TLS"), False),
        )
        print("Store register: ok" if reg_ok else f"Store register warning: {reg_msg}")
    print("\n--- Verificando CRM_INSTALLED en runtime ---")
    run(["docker", "exec", container_name, "php", "-r", "require 'config.php'; echo CRM_INSTALLED ? 'true' : 'false';"], check=True)
    if pool_mode:
        # Un slot no publica dominio: no hay DNS que apuntar ni certificado que
        # emitir hasta que alguien lo reclame. Es tambien lo que evita gastar
        # cuota de Let's Encrypt en dominios que nadie va a usar.
        cf_ok, cf_msg = True, "omitido en modo pool"
        npm_ok, npm_msg = True, "omitido en modo pool"
        print("\n--- Edge: omitido (slot de reserva sin dominio publico) ---")
    else:
        cf_ok, cf_msg, npm_ok, npm_msg = publish_tenant_edge(
            infra_env,
            npplus_cfg,
            domain=domain,
            tenant_port=tenant_port,
            public_ip=public_ip,
        )
        print(f"Cloudflare: {cf_msg}")
        print(f"NPMplus: {npm_msg}")
    if send_email_enabled and not pool_mode:
        smtp_host = tools_env.get("SMTP_HOST", "").strip()
        smtp_port_raw = tools_env.get("SMTP_PORT", "").strip()
        smtp_encryption = tools_env.get("SMTP_ENCRYPTION", "").strip().lower() or "tls"
        smtp_user = tools_env.get("SMTP_USER", "").strip()
        smtp_pass = tools_env.get("SMTP_PASS", "").strip()
        smtp_from_email = tools_env.get("SMTP_FROM_EMAIL", "").strip()
        smtp_from_name = tools_env.get("SMTP_FROM_NAME", "").strip() or "NEXGestion"
        if not smtp_host or not smtp_from_email:
            raise RuntimeError("SMTP incompleto para enviar correo de acceso")
        smtp_port = int(smtp_port_raw or "587")
        destination = (mail_to or admin_email).strip()
        ops_to = tools_env.get("SMTP_NOTIFY_TO", "").strip()
        send_ok, send_detail = send_email(
            tools_env,
            to_email=destination,
            cc_email=ops_to,
            subject=f"NEXGestion listo: {normalized_slug}",
            body="\n".join(
                [
                    "Hola,",
                    "",
                    "Tu tenant de NEXGestion ha sido desplegado correctamente.",
                    "",
                    f"URL: {public_url}",
                    f"Usuario admin: {admin_email}",
                    f"Clave admin: {admin_password}",
                    f"Contacto oficial: {official_contact_name}",
                    f"Correo oficial: {official_contact_email}",
                    f"Teléfono oficial: {official_contact_phone}",
                ]
            ),
        )
        if not send_ok:
            warning = f"No se pudo enviar correo de acceso: {send_detail}"
            warnings.append(warning)
            print(f"WARNING: {warning}")
        else:
            print("Correo de acceso enviado.")
        if ops_to:
            send_email(
                tools_env,
                to_email=ops_to,
                cc_email="",
                subject=f"[Deploy] Tenant {normalized_slug} listo",
                body="\n".join(
                    [
                        f"Tenant: {normalized_slug}",
                        f"Dominio: {domain}",
                        f"URL: {public_url}",
                        f"IP detectada: {public_ip or 'n/d'}",
                        f"Puerto: {tenant_port}",
                        f"Cloudflare: {'OK' if cf_ok else 'FAIL'} - {cf_msg}",
                        f"NPMplus: {'OK' if npm_ok else 'FAIL'} - {npm_msg}",
                    ]
                ),
            )
    try:
        ensure_global_tenants_cron_scheduler(context, base_dir, tools_env)
    except Exception as exc:
        print(f"No se pudo instalar/actualizar cron scheduler global: {exc}")
    labs_verify_status, labs_verify_message, _ = verify_tenant_bridge_status(context, tenant_dir)
    if labs_verify_status == "error":
        raise RuntimeError(f"Labs verify: {labs_verify_message}")
    print("\n=== OK ===")
    if pool_mode:
        print("SLOT DE RESERVA listo (sin dominio publico, sin cliente asignado)")
        print(f"Clave de recurso: {normalized_slug}")
    else:
        print(f"Tenant: {normalized_slug}")
    print(f"Dominio: {domain}")
    print(f"URL publica: {public_url}")
    print(f"Puerto: {tenant_port}")
    print(f"Carpeta: {tenant_dir}")
    print(f"Contenedor: {container_name}")
    if labs_bridge_path is not None:
        print(f"Bridge Labs: {labs_bridge_path}")
    for warning in warnings:
        print(f"Warning: {warning}")
    if pool_mode:
        print("Reclamalo con: ops.py crm pool-claim --resource-key " + normalized_slug)
    else:
        print("NPMplus apunta a 127.0.0.1:" + tenant_port)
        print("Nota: no necesitas pasar por install.php; el tenant ya quedó provisionado automáticamente.")
    return 0


def pool_fill_slot(
    context: StackContext,
    *,
    base_dir: Path,
    resource_key: str,
    tenant_port: str,
    mariadb_container: str,
    mariadb_root_password: str,
    modules_allowed: str = "",
    reset_existing: bool = False,
) -> tuple[int, str]:
    """Llena un slot de reserva y devuelve (codigo, clave de recurso usada).

    El slot se despliega con una identidad completamente interna:

    - La clave de recurso da nombre al directorio, al contenedor, a la base de
      datos y al prefijo de Redis. No se renombra nunca; al reclamar solo
      cambian dominio, slug visible y credenciales.
    - El dominio es un marcador `<clave>.slot.invalid`. Se usa `.invalid`
      porque es un TLD reservado por la RFC 2606 que no puede resolver: si
      algo intentase publicarlo o navegar a el por error, falla en vez de
      apuntar a un sitio real. En modo pool no se publica ningun DNS, asi que
      este valor solo viaja por `.env.crm` hasta que el reclamo lo sustituye.
    - El admin es de servicio: correo interno y contrasena aleatoria que nadie
      recibe. `bin/provision_tenant.php` la reescribe al reclamar, por el mismo
      camino que ya usa hoy para un admin existente.
    """
    key = (resource_key or "").strip().lower() or generate_pool_resource_key(base_dir)
    service_password = random_secret(28)
    code = deploy_tenant(
        context,
        base_dir=base_dir,
        tenant_slug=key,
        domain=f"{key}{POOL_PLACEHOLDER_DOMAIN_SUFFIX}",
        tenant_port=tenant_port,
        admin_name="Slot sin asignar",
        admin_email=f"slot+{key}@invalid",
        admin_password=service_password,
        official_contact_name="",
        official_contact_email="",
        official_contact_phone="",
        modules_allowed=modules_allowed,
        mariadb_container=mariadb_container,
        mariadb_root_password=mariadb_root_password,
        db_name=f"crm_{key}",
        db_user=f"crm_{key}",
        db_pass=random_secret(24),
        reset_existing=reset_existing,
        send_email_enabled=False,
        mail_to=None,
        pool_mode=True,
    )
    return code, key


def pool_claim_slot(
    context: StackContext,
    *,
    base_dir: Path,
    resource_key: str,
    tenant_slug: str,
    domain: str,
    admin_name: str,
    admin_email: str,
    admin_password: str,
    official_contact_name: str = "",
    official_contact_email: str = "",
    official_contact_phone: str = "",
    modules_allowed: str = "",
    integration_client_id: str = "",
    integration_client_secret: str = "",
    send_email_enabled: bool = False,
    mail_to: str | None = None,
) -> int:
    """Asigna un slot de reserva a un cliente. No renombra NADA.

    El directorio, el contenedor, la base de datos y el prefijo de Redis
    conservan la clave de recurso con la que nacieron. Lo unico que cambia es
    lo que de verdad hace personal a un tenant: su dominio y su autenticacion.
    Por eso no hay que renombrar una base de datos MariaDB -que no admite
    RENAME DATABASE- ni parar nada mas que el reinicio que el cambio de
    entorno ya exige.

    Se escribe con `upsert_env_key` y no con `write_tenant_env`: esta ultima
    regenera el fichero desde la plantilla y se llevaria por delante lo que el
    slot genero al nacer y no se puede recuperar -APP_CRYPTO_KEY y las claves
    VAPID-.
    """
    key = slugify(resource_key)
    slug = slugify(tenant_slug)
    tenant_path = base_dir / key
    env_path = tenant_path / ".env.crm"
    if not env_path.exists():
        raise RuntimeError(f"No existe el slot {key} en {base_dir}")

    env = parse_env_file(env_path)
    previous_slug = (env.get("TENANT_SLUG") or "").strip()
    if previous_slug and previous_slug != key:
        raise RuntimeError(
            f"El slot {key} ya esta asignado a '{previous_slug}'. Un slot se reclama una sola vez."
        )

    container_name = (env.get("TENANT_CONTAINER_NAME") or f"nexgestion_tenant_{key}").strip()
    tenant_port = (env.get("TENANT_PORT") or "8180").strip() or "8180"
    public_url = f"https://{domain}"
    public_ip = detect_public_ip()
    tools_env = resolve_tools_config(context).values
    # Se lee la configuracion de infra, no se aprovisiona: el slot ya esta en
    # marcha, asi que MariaDB y Redis llevan levantados desde que se lleno.
    # `ensure_infra_ready()` ademas exige la contrasena de root, que un
    # reclamo no necesita porque no crea ninguna base de datos.
    infra_env = resolve_infra_config(context).values
    npplus_cfg = tenant_edge_config(tools_env, infra_env)

    trusted = [build_trusted_origins(domain, tenant_port)]
    if public_ip:
        trusted.append(f"{public_ip}:{tenant_port}")

    print(f"\n--- Asignando slot {key} a {slug} ({domain}) ---")
    assignments = {
        "TENANT_SLUG": slug,
        "TENANT_DOMAIN": domain,
        "APP_URL": public_url,
        "SESSION_COOKIE_DOMAIN": domain,
        "APP_TRUSTED_ORIGINS": ",".join(item for item in trusted if item).strip(","),
        "ADMIN_NAME": admin_name,
        "ADMIN_EMAIL": admin_email,
        "ADMIN_CONTACT_NAME": official_contact_name,
        "ADMIN_CONTACT_EMAIL": official_contact_email,
        "ADMIN_CONTACT_PHONE": official_contact_phone,
        "OFFICIAL_PARTNER_NAME": official_contact_name,
        "OFFICIAL_PARTNER_EMAIL": official_contact_email,
        "OFFICIAL_PARTNER_PHONE": official_contact_phone,
        "MODULES_ALLOWED": modules_allowed,
        "CONTROL_PLANE_INTEGRATION_CLIENT_ID": integration_client_id.strip(),
        "CONTROL_PLANE_INTEGRATION_CLIENT_SECRET": integration_client_secret.strip(),
    }
    for env_key, env_value in assignments.items():
        upsert_env_key(env_path, env_key, env_value)

    print("\n--- Reiniciando con la identidad nueva ---")
    run(["docker", "compose", "--env-file", ".env.crm", "up", "-d", "--force-recreate"], cwd=tenant_path, check=True)
    ready_ok, ready_detail = wait_for_tenant_app_ready(tenant_path)
    if not ready_ok:
        raise RuntimeError(f"El slot no volvio a levantar tras la asignacion: {ready_detail}")

    print("\n--- Reescribiendo el administrador ---")
    run(
        [
            "docker", "exec", container_name, "php", "bin/provision_tenant.php",
            f"--admin-name={admin_name}", f"--admin-email={admin_email}", f"--admin-password={admin_password}",
            "--db-driver=mysql", "--db-host=mariadb", "--db-port=3306",
            f"--db-name={env.get('DB_NAME', '')}", f"--db-user={env.get('DB_USER', '')}",
            f"--db-pass={env.get('DB_PASS', '')}", "--write-env=0",
        ],
        check=True,
    )
    if modules_allowed.strip():
        print("\n--- Activando modulos del cliente ---")
        run(["docker", "exec", container_name, "php", "bin/activate_tenant_modules.php"], check=True)
        # Un modulo recien autorizado puede traer migraciones propias que el
        # slot no aplico al nacer, porque entonces no lo tenia activo.
        run_migrations_in_container(container_name)
        run_module_registry_sync_in_container(container_name)

    print("\n--- Publicando DNS y proxy ---")
    cf_ok, cf_msg, npm_ok, npm_msg = publish_tenant_edge(
        infra_env,
        npplus_cfg,
        domain=domain,
        tenant_port=tenant_port,
        public_ip=public_ip,
    )
    print(f"Cloudflare: {cf_msg}")
    print(f"NPMplus: {npm_msg}")

    store_url = tools_env.get("MODULE_STORE_URL", "").strip() or "https://store.nexgestion.es"
    store_admin_token = tools_env.get("STORE_ADMIN_TOKEN", "").strip() or tools_env.get("MODULE_STORE_ADMIN_TOKEN", "").strip()
    reg_ok, reg_msg = register_crm_in_store(
        store_url=store_url,
        admin_token=store_admin_token,
        # El Store indexa por crm_id y ese identificador no puede cambiar
        # despues: se usa la clave de recurso, que es estable de por vida,
        # y no el slug, que el cliente puede querer cambiar.
        crm_id=key,
        tenant_slug=slug,
        tenant_domain=domain,
        admin_email=admin_email,
        verify_tls=parse_bool(tools_env.get("STORE_VERIFY_TLS"), False),
    )
    print("Store register: ok" if reg_ok else f"Store register warning: {reg_msg}")

    if send_email_enabled:
        send_email(
            tools_env,
            to_email=(mail_to or admin_email).strip(),
            cc_email=tools_env.get("SMTP_NOTIFY_TO", "").strip(),
            subject=f"NEXGestion listo: {slug}",
            body="\n".join(
                [
                    "Hola,",
                    "",
                    "Tu NEXGestion ya esta disponible.",
                    "",
                    f"URL: {public_url}",
                    f"Usuario admin: {admin_email}",
                ]
            ),
        )

    print("\n=== OK ===")
    print(f"Clave de recurso: {key} (no cambia nunca)")
    print(f"Tenant: {slug}")
    print(f"Dominio: {domain}")
    print(f"URL publica: {public_url}")
    print(f"Contenedor: {container_name}")
    return 0 if (cf_ok and npm_ok) else 2


def describe_pool_slot(base_dir: Path, resource_key: str) -> dict[str, str]:
    """Lee de disco el estado de un slot, sin tocarlo."""
    key = slugify(resource_key)
    env = parse_env_file(base_dir / key / ".env.crm")
    return {
        "resource_key": key,
        "tenant_slug": (env.get("TENANT_SLUG") or "").strip(),
        "tenant_domain": (env.get("TENANT_DOMAIN") or "").strip(),
        "container": (env.get("TENANT_CONTAINER_NAME") or "").strip(),
        "db_name": (env.get("DB_NAME") or "").strip(),
    }


def pool_slot_is_unclaimed(base_dir: Path, resource_key: str) -> tuple[bool, str]:
    """Si un directorio es un slot que NADIE ha reclamado todavia.

    Es la guarda de la operacion destructiva, asi que falla cerrado: cualquier
    duda cuenta como "esto podria ser de un cliente". Se piden las dos marcas
    a la vez, y las dos las escribe el reclamo:

    - `TENANT_SLUG` sigue siendo la clave de recurso. En cuanto se reclama
      pasa a ser el slug del cliente.
    - `TENANT_DOMAIN` sigue bajo `.slot.invalid`. En cuanto se reclama pasa a
      ser un dominio real y publicado.

    Con una sola marca bastaria en teoria; se exigen las dos porque el coste
    de equivocarse aqui es destruir el CRM de un cliente.
    """
    key = slugify(resource_key)
    tenant_path = base_dir / key
    if not (tenant_path / ".env.crm").exists():
        return False, f"No existe el slot {key} en {base_dir}"
    info = describe_pool_slot(base_dir, key)
    if info["tenant_slug"] != key:
        return False, (
            f"'{key}' esta asignado a '{info['tenant_slug']}': es un tenant de cliente, no un slot libre."
        )
    if not info["tenant_domain"].endswith(POOL_PLACEHOLDER_DOMAIN_SUFFIX):
        return False, (
            f"'{key}' tiene dominio publicado '{info['tenant_domain']}': no es un slot libre."
        )
    return True, f"'{key}' es un slot sin reclamar."


def pool_retire_slot(
    context: StackContext,
    *,
    base_dir: Path,
    resource_key: str,
    mariadb_container: str,
    mariadb_root_password: str,
    force: bool = False,
) -> int:
    """Destruye un slot sin reclamar: contenedor, base de datos y carpeta.

    Se usa para el slot que caduco sin cliente y para el que quedo a medias
    tras un reclamo fallido. NUNCA para un tenant de cliente: la guarda de
    `pool_slot_is_unclaimed()` corta antes, y `force` solo sirve para un slot
    tan roto que no conserva sus marcas -no para saltarse la comprobacion de
    que hay un cliente detras, porque esa se vuelve a hacer igualmente-.
    """
    key = slugify(resource_key)
    tenant_path = base_dir / key
    unclaimed, reason = pool_slot_is_unclaimed(base_dir, key)
    if not unclaimed:
        info = describe_pool_slot(base_dir, key) if (tenant_path / ".env.crm").exists() else {}
        claimed_by = info.get("tenant_slug", "")
        if claimed_by and claimed_by != key:
            # Ni con force: esto tiene un cliente dentro.
            raise RuntimeError(f"Retirada abortada. {reason}")
        if not force:
            raise RuntimeError(f"Retirada abortada. {reason} Usa --force si el slot quedo roto.")
        print(f"Aviso: {reason} Se continua por --force.")

    print(f"\n--- Retirando slot {key} ---")
    destroy_existing_tenant(
        context,
        tenant_dir=tenant_path,
        mariadb_container=mariadb_container,
        mariadb_root_password=mariadb_root_password,
        fallback_container_name=f"nexgestion_tenant_{key}",
        fallback_db_name=f"crm_{key}",
        fallback_db_user=f"crm_{key}",
        tenant_slug=key,
    )
    print(f"Slot {key} retirado.")
    return 0


def ensure_http_healthcheck(tenant_dir: Path) -> None:
    compose_path = tenant_dir / "docker-compose.yml"
    if not compose_path.exists():
        return
    content = compose_path.read_text(encoding="utf-8")
    required_healthcheck = '      test: ["CMD-SHELL", "php -r \'exit(extension_loaded(\\\"openssl\\\") ? 0 : 1);\' && curl -fsS --max-time 8 http://127.0.0.1:8080/login.php >/dev/null || exit 1"]'
    updated = content.replace(
        '      test: ["CMD-SHELL", "php -v >/dev/null 2>&1 || exit 1"]',
        required_healthcheck,
    ).replace(
        '      test: ["CMD-SHELL", "curl -fsS http://127.0.0.1:8080/api/v1/ping >/dev/null || exit 1"]',
        required_healthcheck,
    ).replace(
        '      test: ["CMD-SHELL", "php -r \'exit(extension_loaded(\\\"openssl\\\") ? 0 : 1);\' && curl -fsS http://127.0.0.1:8080/api/v1/ping >/dev/null || exit 1"]',
        required_healthcheck,
    ).replace(
        "      test:\n        - CMD-SHELL\n        - php -v >/dev/null 2>&1 || exit 1",
        "      test:\n        - CMD-SHELL\n        - php -r 'exit(extension_loaded(\"openssl\") ? 0 : 1);' && curl -fsS --max-time 8 http://127.0.0.1:8080/login.php >/dev/null || exit 1",
    )
    if updated != content:
        compose_path.write_text(updated, encoding="utf-8")


def ensure_tenant_compose_runtime_contract(tenant_dir: Path) -> None:
    """Evita que Compose use los defaults globales si se omite `.env.crm`.

    `env_file` sólo inyecta variables dentro del contenedor; no sirve para
    interpolar `container_name` ni `ports`. Por ello una ejecución manual sin
    `--env-file .env.crm` debe fallar antes de reemplazar un tenant válido.
    """
    compose_path = tenant_dir / "docker-compose.yml"
    if not compose_path.exists():
        return
    content = compose_path.read_text(encoding="utf-8")
    updated = content.replace(
        "${TENANT_CONTAINER_NAME:-nexgestion_tenant_default}",
        "${TENANT_CONTAINER_NAME:?Usa --env-file .env.crm}",
    ).replace(
        "${TENANT_BIND_IP:-127.0.0.1}:${TENANT_PORT:-8180}:8080",
        "${TENANT_BIND_IP:?Usa --env-file .env.crm}:${TENANT_PORT:?Usa --env-file .env.crm}:8080",
    )
    if updated != content:
        compose_path.write_text(updated, encoding="utf-8")


def replace_image_tag(env_path: Path, tag: str) -> None:
    lines = env_path.read_text(encoding="utf-8").splitlines()
    out: list[str] = []
    changed = False
    for line in lines:
        if line.strip().startswith("CRM_IMAGE="):
            value = line.split("=", 1)[1].strip().strip('"').strip("'")
            repo = value.rsplit(":", 1)[0] if ":" in value else value
            out.append(f"CRM_IMAGE={repo}:{tag}")
            changed = True
        else:
            out.append(line)
    if not changed:
        out.append(f"CRM_IMAGE=sergewinters/nexgestion:{tag}")
    env_path.write_text("\n".join(out) + "\n", encoding="utf-8")


def upsert_env_key(env_path: Path, key: str, value: str) -> None:
    lines = env_path.read_text(encoding="utf-8").splitlines() if env_path.exists() else []
    out: list[str] = []
    changed = False
    key_pattern = re.compile(rf"^\s*(?:export\s+)?{re.escape(key)}\s*=")
    for line in lines:
        if key_pattern.match(line):
            if not changed:
                out.append(f"{key}={value}")
                changed = True
        else:
            out.append(line)
    if not changed:
        out.append(f"{key}={value}")
    env_path.write_text("\n".join(out).rstrip() + "\n", encoding="utf-8")


def sync_app_version_from_template(context: StackContext, env_path: Path, fallback_version: str = "") -> str:
    template_data = parse_env_file(tenant_base_env_path(context))
    version = template_data.get("APP_VERSION", "").strip() or fallback_version.strip()
    if version:
        upsert_env_key(env_path, "APP_VERSION", version)
    return version


def stamp_tenant_asset_version(env_path: Path, tag: str) -> str:
    """Genera una revisión de assets por despliegue para evitar estáticos obsoletos."""
    safe_tag = re.sub(r"[^A-Za-z0-9._-]+", "-", tag.strip())[:48] or "deploy"
    revision = f"{safe_tag}-{datetime.now().strftime('%Y%m%d%H%M%S%f')}"
    upsert_env_key(env_path, "ASSET_VERSION", revision)
    return revision


def compose_container_id(tenant_dir: Path) -> str:
    proc = run(["docker", "compose", "--env-file", ".env.crm", "ps", "-a", "-q", "app"], cwd=tenant_dir, check=False, capture_output=True)
    return (proc.stdout or "").strip()


def named_container_id(container_name: str) -> str:
    """Resuelve un contenedor por su nombre explícito sin alterar Docker."""
    proc = run(
        ["docker", "container", "inspect", "--format", "{{.Id}}", container_name],
        check=False,
        capture_output=True,
    )
    if proc.returncode != 0:
        return ""
    return (proc.stdout or "").strip()


def container_env_value(container_id: str, key: str) -> str:
    """Lee una variable efectiva del contenedor, no del archivo preparado."""
    proc = run(
        ["docker", "container", "inspect", "--format", "{{range .Config.Env}}{{println .}}{{end}}", container_id],
        check=False,
        capture_output=True,
    )
    if proc.returncode != 0:
        return ""
    prefix = f"{key}="
    for line in (proc.stdout or "").splitlines():
        if line.startswith(prefix):
            return line[len(prefix):]
    return ""


def module_csv(value: str) -> str:
    return ",".join(sorted({slugify(item) for item in value.split(",") if slugify(item)}))


def replace_modules_allowed(env_text: str, modules: str) -> str:
    pattern = re.compile(r"^(?:export\s+)?MODULES_ALLOWED=.*$", re.MULTILINE)
    replacement = f"MODULES_ALLOWED={modules}"
    if pattern.search(env_text):
        updated = pattern.sub(replacement, env_text)
    else:
        updated = env_text.rstrip() + "\n" + replacement
    return updated if updated.endswith("\n") else updated + "\n"


def recover_tenant_after_module_sync_failure(
    tenant_dir: Path,
    *,
    previous_env: str,
    previous_container_id: str,
    was_running: bool,
) -> bool:
    """Restaura la configuración y, si estaba vivo, el contenedor previo.

    Nunca elimina contenedores: ante un conflicto de nombre es preferible
    conservar la instancia que atendía al cliente y pedir intervención.
    """
    (tenant_dir / ".env.crm").write_text(previous_env, encoding="utf-8")
    if not was_running:
        return True

    started = run_captured(["docker", "start", previous_container_id], cwd=tenant_dir)
    if started.returncode != 0:
        started = run_captured(
            ["docker", "compose", "--env-file", ".env.crm", "up", "-d", "--no-deps", "app"],
            cwd=tenant_dir,
        )
    if started.returncode != 0:
        return False
    ready, _detail = wait_for_app_ready(tenant_dir, timeout_s=25, strict=False)
    return ready


def synchronize_tenant_modules_runtime(tenant_dir: Path, modules: str) -> None:
    """Sincroniza derechos locales sin recrear ni desconectar el CRM."""
    env_path = tenant_dir / ".env.crm"
    previous_env = env_path.read_text(encoding="utf-8")
    current_modules = module_csv(parse_env_file(env_path).get("MODULES_ALLOWED", ""))
    desired_modules = module_csv(modules)
    env_data = parse_env_file(env_path)
    container_name = (env_data.get("TENANT_CONTAINER_NAME") or "").strip()
    previous_container_id = compose_container_id(tenant_dir)
    if container_name == "" or previous_container_id == "":
        raise RuntimeError("No se puede sincronizar módulos porque el runtime actual del tenant no es identificable.")
    owner_container_id = named_container_id(container_name)
    if owner_container_id != previous_container_id:
        raise RuntimeError("La sincronización se canceló para proteger el CRM: el nombre del contenedor pertenece a otro runtime.")
    if current_modules != desired_modules:
        env_path.write_text(replace_modules_allowed(previous_env, desired_modules), encoding="utf-8")

    command = [
        "docker", "compose", "--env-file", ".env.crm", "exec", "-T", "app",
        "php", "bin/sync_tenant_module_entitlements.php", f"--modules={desired_modules}",
    ]
    synced = run_captured(command, cwd=tenant_dir)
    if synced.returncode == 0:
        return

    # El snapshot de disco sólo se confirma cuando la base del tenant y el
    # lifecycle modular se han aplicado. Restaurar ambos no requiere reinicio.
    env_path.write_text(previous_env, encoding="utf-8")
    previous_modules = module_csv(parse_env_file(env_path).get("MODULES_ALLOWED", ""))
    rollback = run_captured(
        [
            "docker", "compose", "--env-file", ".env.crm", "exec", "-T", "app",
            "php", "bin/sync_tenant_module_entitlements.php", f"--modules={previous_modules}",
        ],
        cwd=tenant_dir,
    )
    if rollback.returncode == 0:
        raise RuntimeError("No se pudo activar el módulo ahora; los derechos anteriores del CRM fueron restaurados.")
    raise RuntimeError("No se pudo activar el módulo y la restauración de derechos requiere revisión operativa.")


def inspect_container_state(container_id: str) -> tuple[str, str]:
    proc = run(
        ["docker", "inspect", "-f", "{{.State.Status}}|{{if .State.Health}}{{.State.Health.Status}}{{end}}", container_id],
        check=False,
        capture_output=True,
    )
    raw = (proc.stdout or "").strip()
    if raw == "":
        return "unknown", ""
    if "|" not in raw:
        return raw, ""
    status, health = raw.split("|", 1)
    return status.strip(), health.strip()


def tail_container_logs(container_id: str, lines: int = 120) -> str:
    proc = run(["docker", "logs", "--timestamps", "--tail", str(lines), container_id], check=False, capture_output=True)
    stdout = (proc.stdout or "").strip()
    stderr = (proc.stderr or "").strip()
    return (stdout + ("\n" if stdout and stderr else "") + stderr).strip()


def probe_app_http(container_id: str) -> tuple[bool, str]:
    proc = run(
        ["docker", "exec", container_id, "sh", "-lc", "curl -fsS --max-time 5 http://127.0.0.1:8080/api/v1/ping >/dev/null"],
        check=False,
        capture_output=True,
    )
    if proc.returncode == 0:
        return True, "ok"
    proc = run(
        ["docker", "exec", container_id, "sh", "-lc", "curl -fsS --max-time 8 http://127.0.0.1:8080/login.php >/dev/null"],
        check=False,
        capture_output=True,
    )
    if proc.returncode == 0:
        return True, "ok-login"
    detail = ((proc.stderr or "").strip() or (proc.stdout or "").strip() or f"exit {proc.returncode}")
    return False, detail


def wait_for_app_ready(tenant_dir: Path, timeout_s: int = 25, strict: bool = False) -> tuple[bool, str]:
    container_id = compose_container_id(tenant_dir)
    if container_id == "":
        return False, "no se pudo resolver container id de app tras compose up"
    if not strict:
        state, health = inspect_container_state(container_id)
        if state != "running":
            return False, f"app no running (state={state}, health={health or 'n/a'})\n{tail_container_logs(container_id)}"
        if health == "unhealthy":
            return False, f"app unhealthy\n{tail_container_logs(container_id)}"
        return True, "ok (fast-ready)"
    deadline = datetime.now().timestamp() + max(15, timeout_s)
    last_state = "unknown"
    last_health = ""
    while datetime.now().timestamp() < deadline:
        state, health = inspect_container_state(container_id)
        last_state = state
        last_health = health
        if state != "running":
            return False, f"app no running (state={state}, health={health or 'n/a'})\n{tail_container_logs(container_id)}"
        if health in {"healthy", ""}:
            http_ok, http_detail = probe_app_http(container_id)
            if http_ok:
                return True, "ok"
            last_health = f"{health or 'n/a'}; http={http_detail}"
        if health == "unhealthy":
            return False, f"app unhealthy\n{tail_container_logs(container_id)}"
        import time
        time.sleep(2)
    return False, f"timeout esperando app ready (state={last_state}, health={last_health or 'n/a'})\n{tail_container_logs(container_id)}"


def collect_tenant_runtime_evidence(tenant_dir: Path, env_data: dict[str, str] | None = None) -> dict[str, object]:
    """Captura evidencia final de cada tenant, incluso cuando la fase falló."""
    evidence: dict[str, object] = {
        'container_id': '',
        'state': 'unknown',
        'health': '',
        'compose_ps': '',
        'migration_failures': [],
        'docker_logs': '',
    }
    try:
        container_id = compose_container_id(tenant_dir)
        evidence['container_id'] = container_id
        if container_id:
            state, health = inspect_container_state(container_id)
            evidence['state'] = state
            evidence['health'] = health
            evidence['docker_logs'] = redact_report_text(tail_container_logs(container_id, REPORT_LOG_LINES), env_data)
        ps_result = run(
            ["docker", "compose", "--env-file", ".env.crm", "ps", "--all", "app"],
            cwd=tenant_dir,
            check=False,
            capture_output=True,
        )
        evidence['compose_ps'] = redact_report_text(
            (ps_result.stdout or '') + ("\n" if ps_result.stdout and ps_result.stderr else '') + (ps_result.stderr or ''),
            env_data,
        )
        migration_php = (
            'require "db_runtime.php"; '
            '$out=["core"=>[],"modules"=>[]]; '
            'foreach (["core"=>"schema_migrations","modules"=>"module_schema_migrations"] as $kind=>$table) {'
            'try { '
            '$stmt=$pdo->query("SELECT * FROM {$table} WHERE status = \'failed\' ORDER BY last_attempted_at DESC"); '
            '$out[$kind]=$stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : []; '
            '} catch (Throwable $e) { $out[$kind] = ["query_error"=>$e->getMessage()]; } '
            '} echo json_encode($out, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);'
        )
        migration_cmd = ["docker", "compose", "--env-file", ".env.crm", "exec", "-T", "app", "php", "-r", migration_php]
        migration_result = run(migration_cmd, cwd=tenant_dir, check=False, capture_output=True)
        migration_raw = (migration_result.stdout or '').strip()
        if migration_raw:
            try:
                evidence['migration_failures'] = json.loads(redact_report_text(migration_raw, env_data))
            except json.JSONDecodeError:
                evidence['migration_failures'] = {'raw': redact_report_text(migration_raw, env_data)}
        elif migration_result.returncode != 0:
            evidence['migration_failures'] = {'query_error': command_evidence(migration_cmd, migration_result, env_data)}
    except Exception as exc:
        evidence['evidence_error'] = f"{type(exc).__name__}: {exc}"
    return evidence


def rollback_tenant_runtime(tenant_dir: Path, previous_env: str, ready_timeout_s: int) -> str:
    env_path = tenant_dir / ".env.crm"
    env_path.write_text(previous_env, encoding="utf-8")
    rollback = run_captured(
        ["docker", "compose", "--env-file", ".env.crm", "up", "-d", "--force-recreate", "app"],
        cwd=tenant_dir,
    )
    if rollback.returncode != 0:
        return "rollback de contenedor falló"
    ready, detail = wait_for_app_ready(tenant_dir, timeout_s=ready_timeout_s, strict=True)
    return "rollback OK" if ready else f"rollback no quedó listo: {detail}"


def update_one_tenant(
    context: StackContext,
    tenant_dir: Path,
    previous_env: str,
    strict_ready: bool = True,
    ready_timeout_s: int = 25,
) -> tuple[bool, str]:
    try:
        env_data = parse_env_file(tenant_dir / ".env.crm")
        tenant_slug = (env_data.get("TENANT_SLUG", "") or tenant_dir.name).strip().lower()
        if tenant_slug:
            ensure_labs_workspace_bridge(context, tenant_slug, tenant_dir / "modules_custom")
        ensure_tenant_bind_permissions(tenant_dir)
        pull_cmd = ["docker", "compose", "--env-file", ".env.crm", "pull", "app"]
        pull_result = run_captured(pull_cmd, cwd=tenant_dir)
        if pull_result.returncode != 0:
            return False, command_evidence(pull_cmd, pull_result, env_data)
        up_cmd = ["docker", "compose", "--env-file", ".env.crm", "up", "-d", "--force-recreate", "app"]
        up_result = run_captured(up_cmd, cwd=tenant_dir)
        if up_result.returncode != 0:
            return False, command_evidence(up_cmd, up_result, env_data) + "\n" + rollback_tenant_runtime(tenant_dir, previous_env, ready_timeout_s)
        ready_ok, ready_detail = wait_for_app_ready(tenant_dir, timeout_s=ready_timeout_s, strict=strict_ready)
        summary = f"pull exit=0; recreate exit=0; readiness={'OK' if ready_ok else 'FAIL'}"
        if not ready_ok:
            return False, summary + "\n" + redact_report_text(ready_detail, env_data) + "\n" + rollback_tenant_runtime(tenant_dir, previous_env, ready_timeout_s)
        return True, summary
    except Exception as exc:
        return False, f"Preparación/recreación del tenant: {type(exc).__name__}: {exc}"


def clear_tenant_runtime_cache(tenant_dir: Path, env_data: dict[str, str] | None = None) -> tuple[bool, str]:
    """Limpia exclusivamente la caché de aplicación del tenant tras actualizarlo."""
    command = (
        'require "config.php"; require "helpers.php"; '
        'app_cache()->clear(); echo "cache-cleared";'
    )
    try:
        cmd = ["docker", "compose", "--env-file", ".env.crm", "exec", "-T", "app", "php", "-r", command]
        proc = run_captured(cmd, cwd=tenant_dir)
        evidence = command_evidence(cmd, proc, env_data)
        return proc.returncode == 0, evidence
    except Exception as exc:
        return False, f"Limpieza de caché: {type(exc).__name__}: {exc}"


def run_core_and_module_migrations(tenant_dir: Path, env_data: dict[str, str] | None = None) -> tuple[bool, str]:
    commands = [
        ["docker", "compose", "--env-file", ".env.crm", "exec", "-T", "app", "php", "bin/migrate_core_and_modules.php"],
        ["docker", "compose", "--env-file", ".env.crm", "exec", "-T", "app", "php", "bin/migrate_modules.php"],
    ]
    last_detail = ""
    for index, cmd in enumerate(commands):
        try:
            result = run_captured(cmd, cwd=tenant_dir)
            detail = command_evidence(cmd, result, env_data)
            if result.returncode == 0:
                return (True, detail + ("\nFallback legacy usado." if index == 1 else ""))
            last_detail = detail
            if "Could not open input file" in detail and index < len(commands) - 1:
                continue
            return False, detail
        except Exception as exc:
            last_detail = f"{type(exc).__name__}: {exc}"
            return False, last_detail
    return False, last_detail or "falló ejecución de migraciones"


def run_module_registry_sync(tenant_dir: Path, env_data: dict[str, str] | None = None) -> tuple[bool, str]:
    cmd = ["docker", "compose", "--env-file", ".env.crm", "exec", "-T", "app", "php", "bin/sync_module_registry.php"]
    try:
        result = run_captured(cmd, cwd=tenant_dir)
        detail = command_evidence(cmd, result, env_data)
        if result.returncode == 0:
            return True, detail
        if "Could not open input file" in detail:
            return True, detail + "\nSKIP: bin/sync_module_registry.php no disponible en esta versión."
        return False, detail
    except Exception as exc:
        return False, f"{type(exc).__name__}: {exc}"


def merge_tenant_env_for_update(context: StackContext, env_path: Path) -> None:
    current = parse_env_file(env_path)
    base = parse_env_file(tenant_base_env_path(context))
    override = parse_env_file(context.tenant_template_dir / ".env.override")
    merged: dict[str, str] = {}
    merged.update(base)
    merged.update(current)
    merged.update(override)
    protected_keys = {
        "TENANT_SLUG", "TENANT_CONTAINER_NAME", "TENANT_BIND_IP", "TENANT_PORT", "TENANT_DOMAIN",
        "APP_URL", "MODULES_CUSTOM_PATH", "LABS_PUBLIC_BASE_URL", "LABS_SHARED_SECRET",
        "DB_HOST", "DB_PORT", "DB_NAME", "DB_USER", "DB_PASS", "DB_PASSWORD",
        "APP_CRYPTO_KEY", "SESSION_COOKIE_NAME",
        "ADMIN_EMAIL", "ADMIN_PASSWORD", "ADMIN_NAME",
        "REDIS_PREFIX", "SESSION_REDIS_PREFIX",
        "MODULE_STORE_SHARED_SECRET",
        "MODULES_ALLOWED",
    }
    for key in protected_keys:
        if key in current:
            merged[key] = current[key]
    ordered_keys: list[str] = []
    for source in (current, base, override):
        for key in source.keys():
            if key not in ordered_keys:
                ordered_keys.append(key)
    lines = [f"{key}={merged.get(key, '')}" for key in ordered_keys]
    env_path.write_text("\n".join(lines).rstrip() + "\n", encoding="utf-8")


def render_updated_email_html(template: str, tenant_name: str, public_url: str, admin_email: str, tag: str, app_version: str) -> str:
    safe_public_url = public_url.strip() or "#"
    safe_admin_email = admin_email.strip() or "-"
    safe_version = app_version.strip() or tag.strip() or "-"
    novedades_url = "https://www.nexgestion.es/index.php?page=novedades"
    return (
        template.replace("{{PUBLIC_URL}}", safe_public_url)
        .replace("{{ADMIN_EMAIL}}", safe_admin_email)
        .replace("{{TENANT_SLUG}}", tenant_name)
        .replace("{{TAG}}", tag)
        .replace("{{APP_VERSION}}", safe_version)
        .replace("{{NOVEDADES_URL}}", novedades_url)
    )


def send_email(tools: dict[str, str], to_email: str, cc_email: str, subject: str, body: str, html_body: str | None = None) -> tuple[bool, str]:
    host = tools.get("SMTP_HOST", "").strip()
    port = int((tools.get("SMTP_PORT", "") or "587").strip())
    enc = (tools.get("SMTP_ENCRYPTION", "tls") or "tls").strip().lower()
    user = tools.get("SMTP_USER", "").strip()
    pwd = tools.get("SMTP_PASS", "").strip()
    from_email = tools.get("SMTP_FROM_EMAIL", "").strip()
    from_name = tools.get("SMTP_FROM_NAME", "NEXGestion").strip()
    if not host or not from_email or not to_email:
        return False, "SMTP incompleto"
    msg = EmailMessage()
    msg["Subject"] = subject
    msg["From"] = f"{from_name} <{from_email}>" if from_name else from_email
    msg["To"] = to_email
    if cc_email.strip():
        msg["Cc"] = cc_email.strip()
    msg.set_content(body)
    if html_body:
        msg.add_alternative(html_body, subtype="html")
    try:
        if enc == "ssl":
            with smtplib.SMTP_SSL(host, port, timeout=20, context=ssl.create_default_context()) as smtp:
                if user:
                    smtp.login(user, pwd)
                smtp.send_message(msg)
            return True, "ok"
        with smtplib.SMTP(host, port, timeout=20) as smtp:
            smtp.ehlo()
            if enc == "tls":
                smtp.starttls(context=ssl.create_default_context())
                smtp.ehlo()
            if user:
                smtp.login(user, pwd)
            smtp.send_message(msg)
        return True, "ok"
    except Exception as exc:
        return False, str(exc)


def write_update_report(
    base_dir: Path,
    tag: str,
    tenants: list[Path],
    ok_count: int,
    fail_count: int,
    failures: list[tuple[str, str]],
    tenant_reports: list[dict[str, object]] | None = None,
) -> Path:
    now = datetime.now(timezone.utc)
    report_dir = base_dir / "update_reports"
    report_dir.mkdir(parents=True, exist_ok=True)
    report_path = report_dir / f"update_{now.strftime('%Y%m%d_%H%M%S')}.md"
    reports = tenant_reports or [{'tenant': tenant.name, 'status': 'UNKNOWN', 'phases': []} for tenant in tenants]
    payload = {
        'generated_at': now.isoformat(),
        'tag': tag,
        'scope': [tenant.name for tenant in tenants],
        'summary': {'ok': ok_count, 'fail': fail_count, 'total': len(tenants)},
        'failures': [{'tenant': name, 'detail': detail} for name, detail in failures],
        'tenants': reports,
    }
    json_path = report_path.with_suffix('.json')
    json_path.write_text(json.dumps(payload, ensure_ascii=False, indent=2) + "\n", encoding='utf-8')
    lines = [
        '# Bitácora detallada de actualización Docker tenants',
        '',
        f"- Fecha UTC: `{now.isoformat()}`",
        f"- Tag aplicado: `{tag}`",
        f"- Resultado: **OK {ok_count} / FAIL {fail_count} / TOTAL {len(tenants)}**",
        f"- Evidencia estructurada: `{json_path.name}`",
        '',
        '## Resultado por tenant',
    ]
    for report in reports:
        tenant_name = str(report.get('tenant', 'desconocido'))
        lines.extend(['', f"### {tenant_name}", f"- Estado: **{report.get('status', 'UNKNOWN')}**"])
        for key in ('started_at', 'finished_at', 'tag', 'asset_revision'):
            value = report.get(key)
            if value:
                lines.append(f"- {key}: `{value}`")
        failure = report.get('failure')
        if isinstance(failure, dict):
            lines.extend([f"- Fase fallida: **{failure.get('phase', 'desconocida')}**", f"- Motivo: `{failure.get('summary', '')}`"])
        lines.extend(['', '#### Fases'])
        phases = report.get('phases') if isinstance(report.get('phases'), list) else []
        if not phases:
            lines.append('- Sin fases registradas.')
        for phase in phases:
            if not isinstance(phase, dict):
                continue
            lines.extend([
                f"- **{phase.get('name', 'fase')}** — {phase.get('status', 'UNKNOWN')} — `{phase.get('duration_ms', '?')} ms`",
                '```text',
                str(phase.get('detail', 'Sin detalle.')),
                '```',
            ])
        runtime = report.get('runtime') if isinstance(report.get('runtime'), dict) else {}
        lines.extend([
            '', '#### Estado final Docker',
            f"- Contenedor: `{runtime.get('container_id', '') or 'no resuelto'}`",
            f"- Estado: `{runtime.get('state', 'unknown')}`",
            f"- Health: `{runtime.get('health', '') or 'n/a'}`",
        ])
        migration_failures = runtime.get('migration_failures')
        if migration_failures not in (None, [], {}, ''):
            lines.extend(['', '#### Migraciones fallidas detectadas', '```json', json.dumps(migration_failures, ensure_ascii=False, indent=2), '```'])
        lines.extend(['', '#### `docker compose ps --all app`', '```text', str(runtime.get('compose_ps', '') or 'Sin salida.'), '```'])
        lines.extend(['', f'#### `docker logs --timestamps --tail {REPORT_LOG_LINES}`', '```text', str(runtime.get('docker_logs', '') or 'Sin logs disponibles.'), '```'])
    if failures:
        lines.extend(['', '## Fallos consolidados'])
        for name, detail in failures:
            lines.extend([f"### {name}", '```text', bounded_report_text(detail), '```'])
    report_path.write_text('\n'.join(lines).rstrip() + '\n', encoding='utf-8')
    return report_path


def finalize_tenant_update_report(report: dict[str, object], tenant_dir: Path, env_data: dict[str, str]) -> None:
    report['finished_at'] = datetime.now(timezone.utc).isoformat()
    current_env = dict(env_data)
    try:
        current_env.update(parse_env_file(tenant_dir / '.env.crm'))
    except Exception:
        pass
    report['runtime'] = collect_tenant_runtime_evidence(tenant_dir, current_env)


def update_tenants(
    context: StackContext,
    *,
    base_dir: Path,
    tag: str,
    tenant_slug: str | None,
    strict_ready: bool,
    ready_timeout: int,
    send_email_override: bool | None,
    write_report: bool,
    yes: bool,
) -> int:
    if not VALID_TAG.match(tag):
        raise RuntimeError(f"Tag inválido: {tag}")
    if not base_dir.exists():
        raise RuntimeError(f"No existe la ruta base: {base_dir}")
    tools_env = resolve_tools_config(context).values
    try:
        ensure_global_tenants_cron_scheduler(context, base_dir, tools_env)
    except Exception as exc:
        print(f"WARNING: No se pudo instalar/actualizar cron scheduler global: {exc}")
    html_template = (context.stack_root / "actualizado.html").read_text(encoding="utf-8") if (context.stack_root / "actualizado.html").exists() else ""
    tenants = tenant_dirs(base_dir)
    if tenant_slug:
        tenants = [tenant for tenant in tenants if tenant.name == tenant_slug]
    if not tenants:
        raise RuntimeError("No se encontraron tenants (carpetas con docker-compose.yml y .env.crm).")
    if not yes:
        print(f"Tenants detectados: {len(tenants)}")
        for tenant in tenants:
            print(f"- {tenant.name}")
        confirm = ask(f"Aplicar actualización con tag '{tag}'? (s/n)", "s").lower()
        if confirm not in {"s", "si", "sí", "y", "yes"}:
            print("Cancelado.")
            return 0
    send_update_email: bool | None = send_email_override
    ok_count = 0
    fail_count = 0
    failures: list[tuple[str, str]] = []
    updated_tenants: list[tuple[Path, str]] = []
    tenant_reports: list[dict[str, object]] = []
    print("=== NEXGestion Tenant Updater ===")
    for tenant in tenants:
        env_file = tenant / ".env.crm"
        env_data: dict[str, str] = {}
        tenant_report: dict[str, object] = {
            'tenant': tenant.name,
            'status': 'RUNNING',
            'tag': tag,
            'started_at': datetime.now(timezone.utc).isoformat(),
            'phases': [],
        }
        tenant_reports.append(tenant_report)
        print(f"\n--- {tenant.name} ---")
        try:
            env_data = parse_env_file(env_file)
            previous_env = env_file.read_text(encoding="utf-8")
            prep_started = datetime.now(timezone.utc)
            ensure_tenant_bind_permissions(tenant)
            ensure_http_healthcheck(tenant)
            ensure_tenant_compose_runtime_contract(tenant)
            merge_tenant_env_for_update(context, env_file)
            replace_image_tag(env_file, tag)
            synced_version = sync_app_version_from_template(context, env_file, fallback_version=tag)
            asset_revision = stamp_tenant_asset_version(env_file, tag)
            tenant_report['asset_revision'] = asset_revision
            prep_finished = datetime.now(timezone.utc)
            record_update_phase(
                tenant_report,
                "Preparación de entorno y recursos",
                True,
                f"healthcheck, permisos, env y asset_revision={asset_revision}",
                env_data,
                prep_started,
                prep_finished,
            )
            print(f"Revisión de recursos: {asset_revision}")
        except Exception as exc:
            detail = f"Preparación de entorno y recursos: {type(exc).__name__}: {exc}"
            safe_detail = redact_report_text(detail, env_data)
            record_update_phase(tenant_report, "Preparación de entorno y recursos", False, safe_detail, env_data)
            tenant_report['status'] = 'FAIL'
            tenant_report['failure'] = {'phase': 'Preparación de entorno y recursos', 'summary': safe_detail}
            fail_count += 1
            failures.append((tenant.name, safe_detail))
            print(f"Resultado: FAIL -> {safe_detail}")
            finalize_tenant_update_report(tenant_report, tenant, env_data)
            continue

        phase_ok, detail = run_reported_phase(
            tenant_report,
            "Pull, recreate y readiness",
            lambda: update_one_tenant(
                context,
                tenant,
                previous_env,
                strict_ready=strict_ready,
                ready_timeout_s=max(10, ready_timeout),
            ),
            env_data,
        )
        if not phase_ok:
            fail_count += 1
            tenant_report['status'] = 'FAIL'
            tenant_report['failure'] = {'phase': 'Pull, recreate y readiness', 'summary': detail.splitlines()[0]}
            failures.append((tenant.name, f"pull/recreate/readiness: {detail}"))
            print(f"Resultado: FAIL -> {detail}")
            finalize_tenant_update_report(tenant_report, tenant, env_data)
            continue
        print("Resultado: OK")

        phases = [
            ("Limpieza de caché", lambda: clear_tenant_runtime_cache(tenant, env_data), "Limpieza de caché"),
            ("Migraciones core+módulos", lambda: run_core_and_module_migrations(tenant, env_data), "Migraciones core+módulos"),
            ("Sync registro/rutas públicas", lambda: run_module_registry_sync(tenant, env_data), "Sync registro/rutas públicas"),
            ("Push VAPID", lambda: ensure_vapid_keys_for_tenant_update(context, tenant), "Push VAPID"),
            ("Publicación DNS/NPMplus", lambda: reconcile_tenant_edge(context, tenant), "Publicación edge"),
        ]
        phase_failed = False
        for phase_name, operation, console_name in phases:
            phase_ok, phase_detail = run_reported_phase(tenant_report, phase_name, operation, env_data)
            if phase_ok:
                print(f"{console_name}: OK -> {phase_detail}")
                continue
            fail_count += 1
            tenant_report['status'] = 'FAIL'
            tenant_report['failure'] = {'phase': phase_name, 'summary': phase_detail.splitlines()[0]}
            failures.append((tenant.name, f"{phase_name}: {phase_detail}"))
            print(f"{console_name}: FAIL -> {phase_detail}")
            phase_failed = True
            break
        if phase_failed:
            finalize_tenant_update_report(tenant_report, tenant, env_data)
            continue

        labs_status, labs_message, _ = verify_tenant_bridge_status(context, tenant)
        labs_ok = labs_status in {"ok", "skip"}
        record_update_phase(tenant_report, "Labs bridge", labs_ok, labs_message, env_data)
        if labs_status == "ok":
            print(f"Labs verify: {labs_message}")
        elif labs_status == "skip":
            print(f"Labs verify: SKIP ({labs_message})")
        else:
            fail_count += 1
            tenant_report['status'] = 'FAIL'
            tenant_report['failure'] = {'phase': 'Labs bridge', 'summary': labs_message}
            failures.append((tenant.name, f"labs bridge: {labs_message}"))
            print(f"Labs verify: FAIL -> {labs_message}")
            finalize_tenant_update_report(tenant_report, tenant, env_data)
            continue
        ok_count += 1
        tenant_report['status'] = 'OK'
        updated_tenants.append((tenant, synced_version or tag))
        finalize_tenant_update_report(tenant_report, tenant, env_data)

    if send_update_email is None:
        send_email_answer = ask("Enviar correo avisando de la actualización? (s/n)", "n").lower()
        send_update_email = send_email_answer in {"s", "si", "sí", "y", "yes"}

    if send_update_email:
        for tenant, fallback_version in updated_tenants:
            env_file = tenant / ".env.crm"
            synced_version = sync_app_version_from_template(context, env_file, fallback_version=fallback_version)
            env_data = parse_env_file(env_file)
            to_email = env_data.get("ADMIN_CONTACT_EMAIL", "").strip()
            if not to_email:
                print(f"Email cliente: SKIP ({tenant.name}: sin ADMIN_CONTACT_EMAIL)")
                continue
            public_url = env_data.get("APP_URL", "").strip() or f"https://{env_data.get('TENANT_DOMAIN', tenant.name)}"
            admin_email = env_data.get("ADMIN_EMAIL", "").strip() or to_email
            app_version = env_data.get("APP_VERSION", "").strip() or synced_version or tag
            html_body = render_updated_email_html(html_template, tenant.name, public_url, admin_email, tag, app_version) if html_template else None
            sent_ok, sent_detail = send_email(
                tools_env,
                to_email=to_email,
                cc_email=tools_env.get("SMTP_NOTIFY_TO", "").strip(),
                subject=f"NEXGestion {app_version} actualizado ({tenant.name})",
                body="\n".join(
                    [
                        "Tu tenant ha sido actualizado correctamente.",
                        f"Tenant: {tenant.name}",
                        f"Versión: {app_version}",
                        f"Tag aplicado: {tag}",
                        f"Dominio: {env_data.get('TENANT_DOMAIN', tenant.name)}",
                        f"URL: {public_url or '-'}",
                        "Novedades: https://www.nexgestion.es/index.php?page=novedades",
                    ]
                ),
                html_body=html_body,
            )
            print(f"Email cliente: {'OK' if sent_ok else 'FAIL'} ({tenant.name}: {sent_detail})")

    # Reconcile it again after the tenant loop. Besides repairing manual
    # changes, this makes every successful update leave the host scheduler in
    # the exact form expected by the current ops release.
    try:
        ensure_global_tenants_cron_scheduler(context, base_dir, tools_env)
        print("Cron scheduler global: RECONFIRMADO")
    except Exception as exc:
        fail_count += 1
        failures.append(("cron-scheduler", f"no se pudo reconfirmar: {exc}"))
        print(f"Cron scheduler global: FAIL -> {exc}")

    print("\n=== Resumen ===")
    print(f"OK: {ok_count}")
    print(f"FAIL: {fail_count}")
    if write_report:
        report_path = write_update_report(base_dir, tag, tenants, ok_count, fail_count, failures, tenant_reports)
        print(f"Reporte Markdown: {report_path}")
        print(f"Reporte JSON: {report_path.with_suffix('.json')}")
    if failures:
        for name, detail in failures:
            print(f"- {name}: {detail}")
        return 2
    return 0


def ensure_vapid_keys_for_tenant_update(context: StackContext, tenant_dir: Path) -> tuple[bool, str]:
    env_file = tenant_dir / ".env.crm"
    env_data = parse_env_file(env_file)
    if env_data.get("WEBPUSH_VAPID_PUBLIC_KEY", "").strip() and env_data.get("WEBPUSH_VAPID_PRIVATE_KEY", "").strip() and env_data.get("WEBPUSH_VAPID_SUBJECT", "").strip():
        return True, "ya configurado"
    cmd = ["docker", "compose", "--env-file", ".env.crm", "exec", "-T", "app", "php", "bin/webpush_generate_vapid.php"]
    proc = run(cmd, cwd=tenant_dir, check=False, capture_output=True)
    if proc.returncode != 0:
        detail = redact_report_text((proc.stderr or '').strip() or 'generación VAPID fallida sin stderr', env_data)
        return False, f"no se pudieron generar claves VAPID (exit {proc.returncode}): {detail}"
    generated: dict[str, str] = {}
    for raw in (proc.stdout or "").splitlines():
        line = raw.strip()
        if "=" not in line:
            continue
        key, value = line.split("=", 1)
        if key.strip() in {"WEBPUSH_VAPID_PUBLIC_KEY", "WEBPUSH_VAPID_PRIVATE_KEY", "WEBPUSH_VAPID_SUBJECT"} and value.strip():
            generated[key.strip()] = value.strip()
    if not generated.get("WEBPUSH_VAPID_PUBLIC_KEY") or not generated.get("WEBPUSH_VAPID_PRIVATE_KEY"):
        return False, "salida VAPID inválida (faltan public/private key)"
    if not generated.get("WEBPUSH_VAPID_SUBJECT"):
        admin_contact = env_data.get("ADMIN_CONTACT_EMAIL", "").strip() or env_data.get("ADMIN_EMAIL", "").strip()
        if admin_contact:
            generated["WEBPUSH_VAPID_SUBJECT"] = f"mailto:{admin_contact}"
    lines = env_file.read_text(encoding="utf-8").splitlines() if env_file.exists() else []
    out: list[str] = []
    touched: set[str] = set()
    for line in lines:
        if "=" not in line or line.strip().startswith("#"):
            out.append(line)
            continue
        key, _ = line.split("=", 1)
        normalized = key.strip()
        if normalized in generated:
            out.append(f"{normalized}={generated[normalized]}")
            touched.add(normalized)
        else:
            out.append(line)
    for key, value in generated.items():
        if key not in touched:
            out.append(f"{key}={value}")
    env_file.write_text("\n".join(out).rstrip() + "\n", encoding="utf-8")
    up_ok, up_detail = update_one_tenant(context, tenant_dir, strict_ready=True, ready_timeout_s=25)
    if not up_ok:
        return False, f"VAPID escrito, pero no se pudo recrear app: {up_detail}"
    return True, "claves VAPID regeneradas y aplicadas"
