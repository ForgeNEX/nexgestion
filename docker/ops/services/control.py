from __future__ import annotations

import shutil
from pathlib import Path

from ..config import resolve_infra_config
from ..context import StackContext
from ..env import parse_env_file
from ..shell import run
from .edge import cloudflare_upsert_a_record, detect_public_ip, npmplus_publish_proxy
from .infra import infra_up


def control_install(context: StackContext, *, skip_infra: bool = False) -> int:
    if not skip_infra:
        code = infra_up(context)
        if code != 0:
            return code
    return int(run([str(_resolve_control_python(context)), str(context.control_plane_dir / "bootstrap.py"), "install"], cwd=context.stack_root).returncode)


def control_start(context: StackContext) -> int:
    return int(run([str(_resolve_control_python(context)), str(context.control_plane_dir / "bootstrap.py"), "start"], cwd=context.stack_root).returncode)


def control_install_service(context: StackContext) -> int:
    return int(run([str(_resolve_control_python(context)), str(context.control_plane_dir / "bootstrap.py"), "install-service"], cwd=context.stack_root).returncode)


def control_requeue_webhook(context: StackContext, *, event_id: str) -> int:
    return int(run([str(_resolve_control_python(context)), str(context.control_plane_dir / "requeue_webhook.py"), "--event-id", event_id], cwd=context.stack_root).returncode)


def control_migrate(context: StackContext, *, skip_infra: bool = False) -> int:
    if not skip_infra:
        code = infra_up(context)
        if code != 0:
            return code
    return int(run([str(_resolve_control_python(context)), str(context.control_plane_dir / "run_migrations.py")], cwd=context.stack_root).returncode)


CONTROL_WEB_SERVICE = "nexgestion-server.service"
CONTROL_WORKER_SERVICE = "nexgestion-control-worker.service"


def _control_systemctl(action: str, services: list[str]) -> int:
    if shutil.which("systemctl") is None:
        print(f"Aviso: systemctl no disponible; se omite {action} del control plane.")
        return 0
    return int(run(["systemctl", action, *services]).returncode)


def control_restart_service(_context: StackContext) -> int:
    return _control_systemctl("restart", [CONTROL_WEB_SERVICE, CONTROL_WORKER_SERVICE])


def control_stop_services(_context: StackContext) -> int:
    return _control_systemctl("stop", [CONTROL_WEB_SERVICE, CONTROL_WORKER_SERVICE])


def control_start_services(_context: StackContext) -> int:
    return _control_systemctl("start", [CONTROL_WEB_SERVICE, CONTROL_WORKER_SERVICE])


def control_refresh(context: StackContext, *, skip_infra: bool = True) -> int:
    dependencies_code = int(run([str(_resolve_control_python(context)), str(context.control_plane_dir / "bootstrap.py"), "dependencies"], cwd=context.stack_root).returncode)
    if dependencies_code != 0:
        return dependencies_code
    stop_code = control_stop_services(context)
    if stop_code != 0:
        return stop_code
    migration_code = 1
    try:
        migration_code = control_migrate(context, skip_infra=skip_infra)
    finally:
        start_code = control_start_services(context)
        if start_code != 0:
            print("Error: no se pudieron arrancar todos los servicios del control plane tras la actualización.")
    if migration_code != 0:
        return migration_code
    return start_code


def publish_control_edge(context: StackContext, *, domain: str, port: str) -> int:
    infra_env = resolve_infra_config(context).values
    public_ip = detect_public_ip()
    cf_ok, cf_msg = cloudflare_upsert_a_record(infra_env, domain, public_ip)
    print(f"Cloudflare control-plane: {cf_msg}")
    npm_ok, npm_msg = npmplus_publish_proxy(infra_env, domain=domain, target_host="127.0.0.1", target_port=port, expected_public_ip=public_ip)
    print(f"NPMplus control-plane: {npm_msg}")
    return 0 if cf_ok and npm_ok else 1


def _resolve_control_python(context: StackContext) -> Path:
    win_path = context.control_plane_dir / ".venv" / "Scripts" / "python.exe"
    if win_path.exists():
        return win_path
    venv_path = context.control_plane_dir / ".venv" / "bin" / "python"
    if venv_path.exists():
        return venv_path
    return context.python_bin
