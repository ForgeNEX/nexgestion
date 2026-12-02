from __future__ import annotations

import os
from pathlib import Path


def parse_env_file(path: Path) -> dict[str, str]:
    data: dict[str, str] = {}
    if not path.exists():
        return data
    for raw_line in path.read_text(encoding="utf-8").splitlines():
        line = raw_line.strip()
        if line == "" or line.startswith("#") or "=" not in line:
            continue
        key, value = line.split("=", 1)
        data[key.strip()] = value.strip().strip('"').strip("'")
    return data


def load_env_file(path: Path, *, override: bool = False) -> dict[str, str]:
    data = parse_env_file(path)
    for key, value in data.items():
        if override or key not in os.environ:
            os.environ[key] = value
    return data


def parse_bool(value: str | None, default: bool = False) -> bool:
    if value is None:
        return default
    normalized = value.strip().lower()
    if normalized in {"1", "true", "yes", "y", "on", "si", "sí", "s"}:
        return True
    if normalized in {"0", "false", "no", "n", "off"}:
        return False
    return default
