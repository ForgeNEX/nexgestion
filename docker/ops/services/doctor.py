from __future__ import annotations

from ..context import StackContext
from ..config import resolve_infra_config, resolve_service_config, resolve_tools_config


def audit(context: StackContext) -> list[tuple[str, str]]:
    findings: list[tuple[str, str]] = []
    stale_refs = [
        context.stack_root / "README.md",
        context.control_plane_dir / "README.md",
        context.control_plane_dir / "orchestrator.py",
        context.control_plane_dir / "bootstrap.py",
    ]
    for path in stale_refs:
        if not path.exists():
            continue
        content = path.read_text(encoding="utf-8")
        if "deployer_local.py" in content or "deploy_crm.py" in content or "deploy_control.py" in content or "deploy_labs.py" in content or "deploy_store.py" in content:
            findings.append(("stale-reference", str(path)))
    if not context.ops_entrypoint.exists():
        findings.append(("missing-ops-entrypoint", str(context.ops_entrypoint)))
    findings.extend(_audit_runtime_config(context))
    return findings


def _audit_runtime_config(context: StackContext) -> list[tuple[str, str]]:
    findings: list[tuple[str, str]] = []

    infra_cfg = resolve_infra_config(context)
    for key in infra_cfg.require("MARIADB_ROOT_PASSWORD"):
        findings.append(("missing-infra-key", key))

    tools_cfg = resolve_tools_config(context)
    shared_secret_keys = ["STORE_SHARED_SECRET", "MODULE_STORE_SHARED_SECRET"]
    if all(tools_cfg.get(key, "").strip() == "" for key in shared_secret_keys):
        findings.append(("missing-shared-key", "STORE_SHARED_SECRET / MODULE_STORE_SHARED_SECRET"))

    labs_cfg = resolve_service_config(context, "labs")
    findings.extend(_require_scope(labs_cfg, "LABS_PUBLIC_BASE_URL", "LABS_SHARED_SECRET"))

    store_cfg = resolve_service_config(context, "store")
    findings.extend(_require_scope(store_cfg, "STORE_HOST"))

    findings.extend(_detect_overlap_conflicts(infra_cfg, labs_cfg, ["STORE_SHARED_SECRET", "NPMPLUS_BASE_URL"]))
    return findings


def _require_scope(config, *keys: str) -> list[tuple[str, str]]:
    findings: list[tuple[str, str]] = []
    for key in config.require(*keys):
        findings.append((f"missing-{config.scope}-key", key))
    return findings


def _detect_overlap_conflicts(primary, secondary, keys: list[str]) -> list[tuple[str, str]]:
    findings: list[tuple[str, str]] = []
    for key in keys:
        p_value = primary.get(key, "").strip()
        s_value = secondary.get(key, "").strip()
        if p_value and s_value and p_value != s_value:
            findings.append(
                (
                    "config-conflict",
                    f"{key}: {primary.scope}={p_value!r} != {secondary.scope}={s_value!r}",
                )
            )
    return findings
