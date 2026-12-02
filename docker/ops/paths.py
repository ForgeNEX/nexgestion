from __future__ import annotations

from pathlib import Path

from .config import resolve_tools_config
from .context import StackContext


def _resolve_path(raw: str, base_dir: Path, default: Path) -> Path:
    value = raw.strip()
    if value == "":
        return default.resolve()
    path = Path(value).expanduser()
    if not path.is_absolute():
        path = (base_dir / path).resolve()
    return path


def tenants_base_dir(context: StackContext) -> Path:
    tools_cfg = resolve_tools_config(context)
    return _resolve_path(
        tools_cfg.get("OPS_TENANTS_BASE_DIR", ""),
        context.stack_root,
        context.stack_root / "tenants",
    )


def backups_base_dir(context: StackContext) -> Path:
    tools_cfg = resolve_tools_config(context)
    return _resolve_path(
        tools_cfg.get("OPS_BACKUPS_BASE_DIR", ""),
        context.stack_root,
        context.stack_root / "backups",
    )
