"""Genera el catálogo técnico del Control Plane desde los manifests permitidos."""
from __future__ import annotations

import argparse
import json
from pathlib import Path
from typing import Any

from module_allowlist import resolve_allowed_modules

ROOT = Path(__file__).resolve().parent.parent
DEFAULT_OUTPUT = ROOT / "docker" / "control_plane" / "module_catalog.json"
DEFAULT_RUNTIME_OUTPUT = ROOT / "assets" / "data" / "module_catalog.json"


def module_icon(manifest: dict[str, Any]) -> str:
    """Obtiene el icono de la vista principal sin inventar otra identidad visual."""
    declared = str(manifest.get("icon") or "").strip().lower()
    if declared:
        return declared
    views = manifest.get("views")
    if isinstance(views, list):
        for view in views:
            if not isinstance(view, dict):
                continue
            icon = str(view.get("icon") or "").strip().lower()
            if icon:
                return icon
    return "package"

def build_catalog() -> list[dict[str, Any]]:
    records: list[dict[str, Any]] = []
    for module in resolve_allowed_modules():
        manifest = module["manifest"]
        slug = module["slug"]
        name = str(manifest.get("name") or "").strip()
        version = str(manifest.get("version") or "").strip()
        author = manifest.get("author") if isinstance(manifest.get("author"), dict) else {}
        records.append(
            {
                "slug": slug,
                "name": name,
                "description": str(manifest.get("description") or "").strip(),
                "version": version,
                "icon": module_icon(manifest),
                "author": {
                    "name": str(author.get("name") or "").strip(),
                    "email": str(author.get("email") or "").strip().lower(),
                },
            }
        )
    return records


def write_catalog(output: Path, records: list[dict[str, Any]]) -> None:
    output.parent.mkdir(parents=True, exist_ok=True)
    output.write_text(json.dumps({"schema_version": 2, "modules": records}, ensure_ascii=False, indent=2) + "\n", encoding="utf-8")


def export_catalog(output: Path, runtime_output: Path | None = None) -> int:
    records = build_catalog()
    write_catalog(output, records)
    if runtime_output is not None and runtime_output != output:
        write_catalog(runtime_output, records)
    print(f"Catálogo generado: {output} · módulos={len(records)}")
    if runtime_output is not None and runtime_output != output:
        print(f"Catálogo runtime generado: {runtime_output}")
    return 0


def main() -> int:
    parser = argparse.ArgumentParser(description="Exporta catálogo de módulos para el Control Plane")
    parser.add_argument("--output", type=Path, default=DEFAULT_OUTPUT)
    parser.add_argument("--runtime-output", type=Path, default=DEFAULT_RUNTIME_OUTPUT)
    args = parser.parse_args()
    try:
        return export_catalog(args.output.resolve(), args.runtime_output.resolve())
    except ValueError as exc:
        print(f"ERROR: {exc}")
        return 2


if __name__ == "__main__":
    raise SystemExit(main())
