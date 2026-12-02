from __future__ import annotations

import os
import sys
from pathlib import Path

from db import connect, load_config
from migrations import apply_pending_migrations


CP_DIR = Path(__file__).resolve().parent
ENV_FILE = CP_DIR / ".env"
ROOT_ENV_FILE = CP_DIR.parents[1] / ".env"


def load_env_file(path: Path) -> None:
    if not path.exists():
        return
    for raw in path.read_text(encoding="utf-8").splitlines():
        line = raw.strip()
        if not line or line.startswith("#") or "=" not in line:
            continue
        key, value = line.split("=", 1)
        if key not in os.environ:
            os.environ[key] = value.strip().strip('"').strip("'")


def main() -> int:
    load_env_file(ENV_FILE)
    load_env_file(ROOT_ENV_FILE)
    config = load_config()
    conn = connect(config)
    try:
        applied = apply_pending_migrations(conn)
    finally:
        conn.close()
    if applied:
        print(f"Migraciones aplicadas: {', '.join(applied)}")
    else:
        print("No hay migraciones pendientes.")
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
