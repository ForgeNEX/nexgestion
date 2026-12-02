from __future__ import annotations

import time

from ..config import resolve_infra_config
from ..context import StackContext
from ..shell import run
from .edge import cloudflare_upsert_a_record, detect_public_ip, npmplus_publish_proxy


INFRA_CONTAINERS = ("nexgestion_mariadb", "nexgestion_redis", "nexgestion_npmplus")
INFRA_READY_TIMEOUT_S = 180
INFRA_READY_POLL_S = 2


def wait_for_infra_ready(timeout_s: int = INFRA_READY_TIMEOUT_S) -> None:
    deadline = time.monotonic() + max(0, timeout_s)
    last_states: list[str] = []
    while True:
        states: list[str] = []
        ready = True
        for container in INFRA_CONTAINERS:
            result = run(
                ["docker", "inspect", "--format", "{{.State.Status}}|{{if .State.Health}}{{.State.Health.Status}}{{end}}", container],
                check=False,
                capture_output=True,
            )
            value = (result.stdout or "").strip()
            state, _, health = value.partition("|")
            states.append(f"{container}={state or 'missing'}/{health or 'n/a'}")
            if result.returncode != 0 or state != "running" or health in {"starting", "unhealthy"}:
                ready = False
        if ready:
            return
        last_states = states
        if time.monotonic() >= deadline:
            raise RuntimeError("Infraestructura no lista: " + ", ".join(last_states))
        time.sleep(INFRA_READY_POLL_S)


def infra_up(
    context: StackContext,
    *,
    pull: bool = False,
    recreate: bool = False,
    no_recreate: bool = False,
    wait_ready: bool = True,
) -> int:
    if recreate and no_recreate:
        raise ValueError("recreate y no_recreate no pueden usarse a la vez")
    env_file = context.infra_dir / ".env"
    if pull:
        pull_res = run(["docker", "compose", "--env-file", str(env_file.name), "pull"], cwd=context.infra_dir)
        if pull_res.returncode != 0:
            return int(pull_res.returncode)
    cmd = ["docker", "compose", "--env-file", str(env_file.name), "up", "-d"]
    if recreate:
        cmd.extend(["--force-recreate", "--remove-orphans"])
    elif no_recreate:
        cmd.append("--no-recreate")
    result = run(cmd, cwd=context.infra_dir)
    if result.returncode != 0:
        return int(result.returncode)
    if wait_ready:
        try:
            wait_for_infra_ready()
        except RuntimeError as exc:
            print(f"Infra unhealthy: {exc}")
            return 2
    publish_infra_edge(context)
    return 0


def publish_infra_edge(context: StackContext) -> int:
    infra_env = resolve_infra_config(context).values
    domain = (infra_env.get("DOCKHAND_DOMAIN") or "").strip().lower()
    if not domain:
        return 0
    public_ip = detect_public_ip()
    code = 0
    cf_ok, cf_msg = cloudflare_upsert_a_record(infra_env, domain, public_ip)
    print(f"[cloudflare] {domain}: {cf_msg}")
    npm_ok, npm_msg = npmplus_publish_proxy(infra_env, domain=domain, target_host="127.0.0.1", target_port="3000", expected_public_ip=public_ip)
    print(f"[npmplus] {domain}: {npm_msg}")
    if not cf_ok or not npm_ok:
        code = 1
    return code


def infra_status(context: StackContext) -> int:
    env_file = context.infra_dir / ".env"
    result = run(["docker", "compose", "--env-file", str(env_file.name), "ps"], cwd=context.infra_dir)
    if result.returncode != 0:
        return int(result.returncode)
    try:
        wait_for_infra_ready(timeout_s=0)
    except RuntimeError as exc:
        print(f"Infra unhealthy: {exc}")
        return 2
    return 0


def infra_restart(context: StackContext) -> int:
    env_file = context.infra_dir / ".env"
    result = run(["docker", "compose", "--env-file", str(env_file.name), "restart"], cwd=context.infra_dir)
    if result.returncode != 0:
        return int(result.returncode)
    try:
        wait_for_infra_ready()
    except RuntimeError as exc:
        print(f"Infra unhealthy: {exc}")
        return 2
    return 0
