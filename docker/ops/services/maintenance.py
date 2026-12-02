from __future__ import annotations

import os
import shutil
import shlex
import subprocess
import sys
from datetime import datetime, timedelta
from pathlib import Path

from ..context import StackContext
from ..env import parse_bool, parse_env_file
from ..paths import tenants_base_dir
from ..shell import run

SCHEDULER_MARKER = "# nexgestion-tenants-cron"
DEMO_CLEANUP_MARKER = "# nexgestion-demo-cleanup"
COMMISSION_LEDGER_MARKER = "# nexgestion-commission-ledger"
BILLING_LIFECYCLE_MARKER = "# nexgestion-billing-lifecycle"
# Cron does not inherit the interactive shell profile. Keep the runtime PATH
# explicit so docker is available whether it was installed in /usr/bin or
# /usr/local/bin (the two usual locations on supported hosts).
CRON_RUNTIME_PATH = "/usr/local/sbin:/usr/local/bin:/usr/sbin:/usr/bin:/sbin:/bin"


def run_all_tenants_cron(
    context: StackContext,
    *,
    base_dir: Path | None = None,
    php_bin: str = "php",
    app_root: str = "/var/www/html",
    queues: str = "default,email,fiscal",
) -> int:
    target_base_dir = base_dir or tenants_base_dir(context)
    entries = _tenant_dirs(target_base_dir)
    if not entries:
        print(f"[cron] No se encontraron tenants en {target_base_dir}")
        return 0

    ok_count = 0
    fail_count = 0
    for tenant in entries:
        env = parse_env_file(tenant / ".env.crm")
        container_name = (env.get("TENANT_CONTAINER_NAME") or "").strip() or f"nexgestion_tenant_{tenant.name}"
        if not _container_is_running(container_name):
            fail_count += 1
            print(f"[cron][{tenant.name}] SKIP contenedor no running: {container_name}")
            continue
        try:
            result = run(
                [
                    _docker_bin(),
                    "exec",
                    container_name,
                    php_bin,
                    f"{app_root.rstrip('/')}/bin/cron_entry.php",
                    f"--queue={queues}",
                ],
                capture_output=True,
            )
        except OSError as exc:
            fail_count += 1
            print(f"[cron][{tenant.name}] FAIL no se pudo ejecutar Docker: {exc}")
            continue
        if result.returncode == 0:
            ok_count += 1
            print(f"[cron][{tenant.name}] OK")
        else:
            fail_count += 1
            detail = (result.stderr or "").strip() or (result.stdout or "").strip() or f"exit {result.returncode}"
            print(f"[cron][{tenant.name}] FAIL {detail}")

    print(f"[cron] Resumen OK={ok_count} FAIL={fail_count}")
    return 0 if fail_count == 0 else 2


def smoke_check(
    context: StackContext,
    *,
    base_dir: Path | None = None,
    tenant_slug: str | None = None,
    php_bin: str = "php",
    app_root: str = "/var/www/html",
) -> int:
    target_base_dir = base_dir or tenants_base_dir(context)
    failures: list[str] = []
    warnings: list[str] = []

    print("[smoke] Verificando control plane -> ops")
    control_ok, control_detail = _check_control_plane_orchestration(context)
    if control_ok:
        print("[smoke][control] OK")
    else:
        failures.append(f"control: {control_detail}")
        print(f"[smoke][control] FAIL {control_detail}")

    print("[smoke] Verificando cron global")
    cron_ok, cron_detail = _check_global_cron_scheduler()
    if cron_ok:
        print("[smoke][cron-global] OK")
    elif cron_detail.startswith("WARN:"):
        warnings.append(f"cron-global: {cron_detail[5:].strip()}")
        print(f"[smoke][cron-global] WARN {cron_detail[5:].strip()}")
    else:
        failures.append(f"cron-global: {cron_detail}")
        print(f"[smoke][cron-global] FAIL {cron_detail}")

    entries = _tenant_dirs(target_base_dir)
    if tenant_slug:
        entries = [entry for entry in entries if entry.name == tenant_slug]
        if not entries:
            failures.append(f"tenant {tenant_slug} no encontrado en {target_base_dir}")
    elif not entries:
        warnings.append(f"sin tenants en {target_base_dir}")

    for tenant_dir in entries:
        tenant_failures, tenant_warnings = _smoke_check_tenant(tenant_dir, php_bin=php_bin, app_root=app_root)
        failures.extend(tenant_failures)
        warnings.extend(tenant_warnings)

    if warnings:
        print("[smoke] Warnings:")
        for item in warnings:
            print(f" - {item}")
    if failures:
        print("[smoke] Fallos:")
        for item in failures:
            print(f" - {item}")
        return 2
    print("[smoke] OK")
    return 0


def cleanup_demo_tenants(context: StackContext) -> int:
    env_path = context.control_plane_dir / ".env"
    if not env_path.exists():
        print("[demo-cleanup] control_plane/.env no existe; se omite.")
        return 0

    _load_env_into_process(env_path)
    sys.path.insert(0, str(context.control_plane_dir))
    from db import connect, load_config  # type: ignore
    from orchestrator import destroy_tenant_completely  # type: ignore

    cfg = load_config()
    conn = connect(cfg)
    rows = conn.execute(
        """
        SELECT *
        FROM demo_tenants
        WHERE status = 'active'
          AND expires_at <= ?
        ORDER BY id ASC
        """,
        (_now_utc_iso(),),
    ).fetchall()

    if not rows:
        print("[demo-cleanup] Sin demos expiradas.")
        conn.close()
        return 0

    ok_count = 0
    fail_count = 0
    for row in rows:
        demo_id = int(row["id"])
        slug = str(row["tenant_slug"] or row["slot_slug"] or "").strip()
        ok, detail = destroy_tenant_completely(context.stack_root, slug)
        if ok:
            conn.execute(
                "UPDATE demo_tenants SET status = 'purged', purged_at = ?, last_error = NULL WHERE id = ?",
                (_now_utc_iso(), demo_id),
            )
            conn.execute("DELETE FROM tenant_requests WHERE slug = ?", (slug,))
            conn.execute("DELETE FROM tenants WHERE slug = ?", (slug,))
            conn.execute(
                """
                INSERT INTO audit_log (actor_user_id, actor_email, action, target_type, target_id, target_label, detail)
                VALUES (NULL, 'system', 'demo.auto_purge', 'demo', ?, ?, ?)
                """,
                (str(demo_id), slug, "Purga automática por expiración 48h"),
            )
            ok_count += 1
            print(f"[demo-cleanup][{slug}] PURGED")
        else:
            conn.execute(
                "UPDATE demo_tenants SET status = 'failed', last_error = ? WHERE id = ?",
                (detail[:1500], demo_id),
            )
            conn.execute(
                """
                INSERT INTO audit_log (actor_user_id, actor_email, action, target_type, target_id, target_label, detail)
                VALUES (NULL, 'system', 'demo.auto_purge_failed', 'demo', ?, ?, ?)
                """,
                (str(demo_id), slug, detail[:1500]),
            )
            fail_count += 1
            print(f"[demo-cleanup][{slug}] FAIL {detail}")
        conn.commit()

    conn.close()
    print(f"[demo-cleanup] Resumen OK={ok_count} FAIL={fail_count}")
    return 0 if fail_count == 0 else 2


def generate_partner_commissions(context: StackContext) -> int:
    _load_env_into_process(context.control_plane_dir / ".env")
    sys.path.insert(0, str(context.control_plane_dir))
    from db import connect, load_config  # type: ignore
    from app import generate_commission_ledger_for_period  # type: ignore

    period_month = os.environ.get("COMMISSION_LEDGER_PERIOD", "").strip() or _previous_period_month()
    cfg = load_config()
    conn = connect(cfg)
    try:
        result = generate_commission_ledger_for_period(conn, period_month)
        print(f"[ok] partner commission ledger {result['period_month']} created={result['created']} updated={result['updated']}")
        return 0
    finally:
        conn.close()


def billing_lifecycle(context: StackContext, *, dry_run: bool = False) -> int:
    _load_env_into_process(context.control_plane_dir / ".env")
    sys.path.insert(0, str(context.control_plane_dir))
    from app import CP_STRIPE_PAST_DUE_GRACE_DAYS, CP_STRIPE_RETENTION_DAYS, destroy_tenant_completely, now_utc_iso, send_billing_notification  # type: ignore
    from db import connect, load_config  # type: ignore

    now = datetime.utcnow()
    past_due_cutoff = (now - timedelta(days=CP_STRIPE_PAST_DUE_GRACE_DAYS)).strftime("%Y-%m-%d %H:%M:%S")
    now_iso = now.strftime("%Y-%m-%d %H:%M:%S")
    try:
        conn = connect(load_config())
    except Exception as exc:
        print(f"[billing] No se pudo conectar al control plane: {exc}")
        return 2
    suspended = 0
    purged = 0
    failed = 0
    try:
        checkout_expired = conn.execute(
            """
            SELECT tr.*
            FROM billing_subscriptions bs
            INNER JOIN tenant_requests tr ON tr.billing_subscription_id = bs.id
            WHERE bs.status = 'checkout_pending' AND bs.checkout_expires_at IS NOT NULL AND bs.checkout_expires_at <= ?
            """,
            (now_iso,),
        ).fetchall()
        for request_row in checkout_expired:
            slug = str(request_row["slug"] or "").strip()
            print(f"[billing][{slug}] CHECKOUT-EXPIRED {'DRY-RUN' if dry_run else ''}".rstrip())
            if dry_run:
                continue
            retention_ends_at = (now + timedelta(days=CP_STRIPE_RETENTION_DAYS)).strftime("%Y-%m-%d %H:%M:%S")
            conn.execute("UPDATE billing_subscriptions SET status = 'cancelled', cancelled_at = CURRENT_TIMESTAMP, retention_ends_at = ? WHERE id = ?", (retention_ends_at, request_row["billing_subscription_id"]))
            conn.execute("UPDATE tenant_requests SET billing_status = 'cancelled' WHERE id = ?", (request_row["id"],))
            conn.execute("UPDATE tenants SET status = 'suspended', billing_status = 'cancelled' WHERE request_id = ?", (request_row["id"],))
            send_billing_notification(
                conn, request_row, "checkout_expired", "Tenant NEXGestion suspendido: pago pendiente",
                f"El enlace de pago del tenant {slug} ha vencido. El servicio queda suspendido y sus datos se conservarán hasta {retention_ends_at} UTC.",
            )
            suspended += 1
            conn.commit()

        overdue = conn.execute(
            """
            SELECT tr.*
            FROM billing_subscriptions bs
            INNER JOIN tenant_requests tr ON tr.billing_subscription_id = bs.id
            WHERE bs.status = 'past_due' AND bs.past_due_at IS NOT NULL AND bs.past_due_at <= ?
            """,
            (past_due_cutoff,),
        ).fetchall()
        for request_row in overdue:
            slug = str(request_row["slug"] or "")
            print(f"[billing][{slug}] SUSPEND {'DRY-RUN' if dry_run else ''}".rstrip())
            if dry_run:
                continue
            conn.execute("UPDATE tenants SET status = 'suspended', billing_status = 'past_due' WHERE request_id = ?", (request_row["id"],))
            send_billing_notification(
                conn,
                request_row,
                "past_due_suspended",
                "Tenant NEXGestion suspendido por impago",
                f"El tenant {slug} ha sido suspendido después de {CP_STRIPE_PAST_DUE_GRACE_DAYS} días de gracia. Actualiza el método de pago para recuperar el servicio.",
            )
            suspended += 1
            conn.commit()

        expired = conn.execute(
            """
            SELECT tr.*
            FROM billing_subscriptions bs
            INNER JOIN tenant_requests tr ON tr.billing_subscription_id = bs.id
            WHERE bs.status = 'cancelled' AND bs.retention_ends_at IS NOT NULL AND bs.retention_ends_at <= ?
            """,
            (now_iso,),
        ).fetchall()
        for request_row in expired:
            slug = str(request_row["slug"] or "").strip()
            print(f"[billing][{slug}] PURGE {'DRY-RUN' if dry_run else ''}".rstrip())
            if dry_run:
                continue
            ok, detail = destroy_tenant_completely(context.stack_root, slug)
            if not ok:
                failed += 1
                print(f"[billing][{slug}] FAIL {detail}")
                continue
            conn.execute("UPDATE tenants SET status = 'deleted', billing_status = 'cancelled' WHERE request_id = ?", (request_row["id"],))
            conn.execute("UPDATE billing_subscriptions SET status = 'purged' WHERE id = ?", (request_row["billing_subscription_id"],))
            send_billing_notification(
                conn,
                request_row,
                "purged",
                "Datos del tenant NEXGestion eliminados",
                f"El periodo de retención ha terminado y el tenant {slug} ha sido purgado definitivamente.",
            )
            purged += 1
            conn.commit()
    finally:
        conn.close()
    print(f"[billing] Resumen suspendidos={suspended} purgados={purged} fallos={failed}")
    return 0 if failed == 0 else 2


def ensure_global_tenants_cron_scheduler(context: StackContext, base_dir: Path, tools_env: dict[str, str]) -> None:
    enabled = parse_bool(tools_env.get("SCHEDULER_ENABLED"), True)
    if not enabled:
        print("Cron scheduler global desactivado por SCHEDULER_ENABLED=0.")
        return

    python_bin = (tools_env.get("SCHEDULER_PYTHON_BIN") or str(context.python_bin)).strip() or str(context.python_bin)
    cron_expr = (tools_env.get("SCHEDULER_CRON_EXPR") or "* * * * *").strip() or "* * * * *"
    log_file = (tools_env.get("SCHEDULER_LOG_FILE") or "/var/log/nexgestion/cron-scheduler.log").strip()
    log_files = [log_file]
    demo_log = ""
    commission_log = ""
    billing_log = ""
    if parse_bool(tools_env.get("DEMO_CLEANUP_ENABLED"), True):
        demo_log = (tools_env.get("DEMO_CLEANUP_LOG_FILE") or "/var/log/nexgestion/demo-cleanup.log").strip()
        log_files.append(demo_log)
    if parse_bool(tools_env.get("COMMISSION_LEDGER_ENABLED"), True):
        commission_log = (tools_env.get("COMMISSION_LEDGER_LOG_FILE") or "/var/log/nexgestion/commission-ledger.log").strip()
        log_files.append(commission_log)
    if parse_bool(tools_env.get("BILLING_LIFECYCLE_ENABLED"), True):
        billing_log = (tools_env.get("BILLING_LIFECYCLE_LOG_FILE") or "/var/log/nexgestion/billing-lifecycle.log").strip()
        log_files.append(billing_log)
    _ensure_scheduler_log_directories(log_files)

    cron_lines = [
        _cron_line(
            cron_expr,
            context,
            python_bin,
            f"maintenance run-cron --base-dir {shlex.quote(str(base_dir))}",
            log_file,
            SCHEDULER_MARKER,
        )
    ]

    if demo_log:
        demo_expr = (tools_env.get("DEMO_CLEANUP_CRON_EXPR") or "*/15 * * * *").strip() or "*/15 * * * *"
        cron_lines.append(_cron_line(demo_expr, context, python_bin, "maintenance cleanup-demos", demo_log, DEMO_CLEANUP_MARKER))

    if commission_log:
        commission_expr = (tools_env.get("COMMISSION_LEDGER_CRON_EXPR") or "5 0 1 * *").strip() or "5 0 1 * *"
        cron_lines.append(_cron_line(commission_expr, context, python_bin, "maintenance commissions", commission_log, COMMISSION_LEDGER_MARKER))

    if billing_log:
        billing_expr = (tools_env.get("BILLING_LIFECYCLE_CRON_EXPR") or "15 * * * *").strip() or "15 * * * *"
        cron_lines.append(_cron_line(billing_expr, context, python_bin, "maintenance billing-lifecycle", billing_log, BILLING_LIFECYCLE_MARKER))

    current_lines: list[str] = []
    current = subprocess.run(["crontab", "-l"], text=True, capture_output=True)
    if current.returncode == 0:
        current_lines = (current.stdout or "").splitlines()
    else:
        stderr = (current.stderr or "").lower()
        if "no crontab for" not in stderr:
            raise RuntimeError(f"No se pudo leer crontab actual: {(current.stderr or '').strip()}")

    filtered = [line for line in current_lines if SCHEDULER_MARKER not in line and DEMO_CLEANUP_MARKER not in line and COMMISSION_LEDGER_MARKER not in line and BILLING_LIFECYCLE_MARKER not in line]
    filtered.extend(cron_lines)
    new_content = "\n".join(filtered).rstrip() + "\n"
    install = subprocess.run(["crontab", "-"], input=new_content, text=True, capture_output=True)
    if install.returncode != 0:
        detail = (install.stderr or install.stdout or "").strip()
        raise RuntimeError(f"No se pudo instalar cron scheduler global: {detail}")
    print("Cron scheduler global instalado/actualizado.")


def _tenant_dirs(base_dir: Path) -> list[Path]:
    result: list[Path] = []
    if not base_dir.exists():
        return result
    for entry in sorted(base_dir.iterdir(), key=lambda path: path.name):
        if entry.is_dir() and (entry / "docker-compose.yml").exists() and (entry / ".env.crm").exists():
            result.append(entry)
    return result


def _cron_line(
    expression: str,
    context: StackContext,
    python_bin: str,
    arguments: str,
    log_file: str,
    marker: str,
) -> str:
    """Build a self-contained cron command independent from shell profiles."""
    return (
        f"{expression} cd {shlex.quote(str(context.stack_root))} && "
        f"PATH={shlex.quote(CRON_RUNTIME_PATH)} PYTHONUNBUFFERED=1 "
        f"{shlex.quote(python_bin)} {shlex.quote(str(context.ops_entrypoint))} {arguments} "
        f">> {shlex.quote(log_file)} 2>&1 {marker}"
    )


def _ensure_scheduler_log_directories(log_files: list[str]) -> None:
    for log_file in log_files:
        path = Path(log_file).expanduser()
        parent = path.parent
        if not str(parent) or str(parent) == ".":
            continue
        parent.mkdir(parents=True, exist_ok=True)


def _smoke_check_tenant(tenant_dir: Path, *, php_bin: str, app_root: str) -> tuple[list[str], list[str]]:
    slug = tenant_dir.name
    failures: list[str] = []
    warnings: list[str] = []
    env = parse_env_file(tenant_dir / ".env.crm")
    container_name = (env.get("TENANT_CONTAINER_NAME") or "").strip() or f"nexgestion_tenant_{slug}"

    print(f"[smoke][{slug}] Verificando contenedor {container_name}")
    if not _container_is_running(container_name):
        return ([f"{slug}: contenedor no running ({container_name})"], warnings)

    required_scripts = [
        "bin/cron_entry.php",
        "bin/provision_tenant.php",
    ]
    migration_candidates = [
        "bin/migrate_core_and_modules.php",
        "bin/migrate_modules.php",
    ]
    optional_scripts = [
        "bin/sync_module_registry.php",
    ]

    for script in required_scripts:
        ok, detail = _container_file_exists(container_name, f"{app_root.rstrip('/')}/{script}")
        if ok:
            print(f"[smoke][{slug}] OK {script}")
        else:
            failures.append(f"{slug}: falta {script} ({detail})")

    mig_ok = False
    for script in migration_candidates:
        ok, _ = _container_file_exists(container_name, f"{app_root.rstrip('/')}/{script}")
        if ok:
            mig_ok = True
            print(f"[smoke][{slug}] OK {script}")
            break
    if not mig_ok:
        failures.append(f"{slug}: faltan scripts de migracion ({', '.join(migration_candidates)})")

    for script in optional_scripts:
        ok, detail = _container_file_exists(container_name, f"{app_root.rstrip('/')}/{script}")
        if ok:
            print(f"[smoke][{slug}] OK {script}")
        else:
            warnings.append(f"{slug}: no existe {script} ({detail})")

    cron_result = run(
        [
            _docker_bin(),
            "exec",
            container_name,
            php_bin,
            f"{app_root.rstrip('/')}/bin/cron_entry.php",
            "--queue=default,email,fiscal",
        ],
        capture_output=True,
    )
    if cron_result.returncode == 0:
        print(f"[smoke][{slug}] OK cron exec")
    else:
        detail = (cron_result.stderr or "").strip() or (cron_result.stdout or "").strip() or f"exit {cron_result.returncode}"
        failures.append(f"{slug}: cron_entry fallo ({detail})")

    return failures, warnings


def _container_file_exists(container_name: str, path: str) -> tuple[bool, str]:
    proc = run(
        [_docker_bin(), "exec", container_name, "sh", "-lc", f"test -f {shlex.quote(path)}"],
        capture_output=True,
    )
    if proc.returncode == 0:
        return True, "ok"
    detail = (proc.stderr or "").strip() or (proc.stdout or "").strip() or f"exit {proc.returncode}"
    return False, detail


def _check_global_cron_scheduler() -> tuple[bool, str]:
    if not _command_exists("crontab"):
        return False, "WARN: crontab no disponible en este host"
    current = subprocess.run(["crontab", "-l"], text=True, capture_output=True)
    if current.returncode != 0:
        stderr = (current.stderr or "").lower()
        if "no crontab for" in stderr:
            return False, "no existe crontab instalada para el usuario actual"
        detail = (current.stderr or current.stdout or "").strip()
        return False, detail or "no se pudo leer crontab"
    content = current.stdout or ""
    missing: list[str] = []
    if SCHEDULER_MARKER not in content:
        missing.append(SCHEDULER_MARKER)
    if missing:
        return False, f"faltan marcadores en crontab: {', '.join(missing)}"
    return True, "ok"


def _check_control_plane_orchestration(context: StackContext) -> tuple[bool, str]:
    ops_entrypoint = context.ops_entrypoint
    if not ops_entrypoint.exists():
        return False, f"no existe {ops_entrypoint}"

    orchestrator_path = context.control_plane_dir / "orchestrator.py"
    if not orchestrator_path.exists():
        return False, f"no existe {orchestrator_path}"

    content = orchestrator_path.read_text(encoding="utf-8")
    required_tokens = [
        '"crm"',
        '"deploy"',
        '"update"',
        '"--all"',
        '"--yes"',
    ]
    for token in required_tokens:
        if token not in content:
            return False, f"orchestrator.py no contiene token requerido {token}"
    return True, "ok"


def _container_is_running(container_name: str) -> bool:
    try:
        proc = run([_docker_bin(), "inspect", "-f", "{{.State.Running}}", container_name], capture_output=True)
    except OSError as exc:
        print(f"[cron] Docker no disponible para inspeccionar {container_name}: {exc}")
        return False
    return proc.returncode == 0 and (proc.stdout or "").strip().lower() == "true"


def _docker_bin() -> str:
    configured = os.environ.get("DOCKER_BIN", "").strip()
    if configured:
        return configured
    resolved = shutil.which("docker")
    if resolved:
        return resolved
    for candidate in ("/usr/bin/docker", "/usr/local/bin/docker"):
        if Path(candidate).is_file():
            return candidate
    # Leave the system error intact if Docker is genuinely not installed; the
    # caller logs it per tenant instead of aborting the whole scheduler.
    return "docker"


def _command_exists(command: str) -> bool:
    return shutil.which(command) is not None


def _load_env_into_process(path: Path) -> None:
    for key, value in parse_env_file(path).items():
        if key not in os.environ:
            os.environ[key] = value


def _now_utc_iso() -> str:
    return datetime.utcnow().strftime("%Y-%m-%d %H:%M:%S")


def _previous_period_month() -> str:
    now = datetime.utcnow()
    first = datetime(now.year, now.month, 1)
    prev = first - timedelta(days=1)
    return prev.strftime("%Y-%m")
