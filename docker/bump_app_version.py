#!/usr/bin/env python3
"""
Incrementa una versión numérica monotónica del CRM y la propaga a los entornos base.

Origen de verdad:
- docker/.app_version_counter

Espejos actualizados:
- .env.example
- .env                (si existe)
- docker/tenant/.env.crm

Notas:
- La plantilla docker/tenant/.env.crm.example se regenerará después desde .env.example.
- La versión es entera y monotónica: 1, 2, 3, ...
"""

from __future__ import annotations

from pathlib import Path
import re


SCRIPT_DIR = Path(__file__).resolve().parent
ROOT_DIR = SCRIPT_DIR.parent
COUNTER_FILE = SCRIPT_DIR / ".app_version_counter"
TARGETS = [
    ROOT_DIR / ".env.example",
    ROOT_DIR / ".env",
    SCRIPT_DIR / "tenant" / ".env.crm",
]
KEY = "APP_VERSION"
LINE_RE = re.compile(rf"^\s*(?:export\s+)?{re.escape(KEY)}\s*=\s*(.*)\s*$")


def parse_numeric_version(raw: str) -> int:
    value = raw.strip().strip('"').strip("'")
    if value.isdigit():
        return int(value)

    legacy_digits = "".join(ch for ch in value if ch.isdigit())
    return int(legacy_digits) if legacy_digits else 0


def detect_current_version() -> int:
    candidates: list[int] = []
    if COUNTER_FILE.exists():
        try:
            candidates.append(parse_numeric_version(COUNTER_FILE.read_text(encoding="utf-8")))
        except Exception:
            pass

    for path in TARGETS:
        if not path.exists():
            continue
        try:
            for raw in path.read_text(encoding="utf-8").splitlines():
                match = LINE_RE.match(raw)
                if match:
                    candidates.append(parse_numeric_version(match.group(1)))
                    break
        except Exception:
            continue

    return max(candidates) if candidates else 0


def upsert_env_key(path: Path, key: str, value: str) -> None:
    if not path.exists():
        return

    lines = path.read_text(encoding="utf-8").splitlines()
    out: list[str] = []
    changed = False
    key_pattern = re.compile(rf"^\s*(?:export\s+)?{re.escape(key)}\s*=")

    for line in lines:
        if key_pattern.match(line):
            if not changed:
                if '"' in line or "'" in line:
                    out.append(f'{key}="{value}"')
                else:
                    out.append(f"{key}={value}")
                changed = True
        else:
            out.append(line)

    if not changed:
        out.append(f'{key}="{value}"')

    path.write_text("\n".join(out).rstrip() + "\n", encoding="utf-8")


def main() -> int:
    current = detect_current_version()
    next_version = str(max(0, current) + 1)

    COUNTER_FILE.write_text(next_version + "\n", encoding="utf-8")
    for target in TARGETS:
        upsert_env_key(target, KEY, next_version)

    print(next_version)
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
