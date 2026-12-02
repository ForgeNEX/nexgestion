#!/usr/bin/env python3
"""
Sincroniza docker/tenant/.env.crm.example desde /.env.example aplicando overrides.
"""

from __future__ import annotations

from pathlib import Path


SCRIPT_DIR = Path(__file__).resolve().parent
ROOT_DIR = SCRIPT_DIR.parent
BASE_ENV = ROOT_DIR / ".env.example"
OVERRIDE_ENV = SCRIPT_DIR / "tenant" / ".env.override"
OUT_ENV = SCRIPT_DIR / "tenant" / ".env.crm.example"

TENANT_HEADER = [
    "# Identidad tenant (compose)",
    "TENANT_CONTAINER_NAME=nexgestion_tenant_acme",
    "TENANT_BIND_IP=127.0.0.1",
    "TENANT_PORT=8180",
    "CRM_IMAGE=sergewinters/nexgestion:latest",
    "",
]


def parse_override(path: Path) -> dict[str, str]:
    out: dict[str, str] = {}
    if not path.exists():
        return out
    for raw in path.read_text(encoding="utf-8").splitlines():
        line = raw.strip()
        if line == "" or line.startswith("#") or "=" not in line:
            continue
        k, v = line.split("=", 1)
        out[k.strip()] = v.strip()
    return out


def sync() -> None:
    if not BASE_ENV.exists():
        raise RuntimeError(f"No existe {BASE_ENV}")

    overrides = parse_override(OVERRIDE_ENV)
    base_lines = BASE_ENV.read_text(encoding="utf-8").splitlines()
    out_lines: list[str] = []
    out_lines.extend(TENANT_HEADER)

    for raw in base_lines:
        line = raw.rstrip("\n")
        stripped = line.strip()
        if stripped == "" or stripped.startswith("#") or "=" not in stripped:
            out_lines.append(line)
            continue

        key, _ = line.split("=", 1)
        key = key.strip()
        if key in {"TENANT_CONTAINER_NAME", "TENANT_BIND_IP", "TENANT_PORT", "CRM_IMAGE"}:
            continue
        if key in overrides:
            out_lines.append(f"{key}={overrides[key]}")
        else:
            out_lines.append(line)

    OUT_ENV.write_text("\n".join(out_lines).rstrip() + "\n", encoding="utf-8")
    print(f"Generado: {OUT_ENV}")


if __name__ == "__main__":
    sync()
