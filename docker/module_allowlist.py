from __future__ import annotations

import json
from pathlib import Path
from typing import Any


ROOT = Path(__file__).resolve().parent.parent
MODULES_DIR = ROOT / "modules"
ALLOWLIST_FILE = ROOT / ".allowmodules"


def load_allowlist(path: Path = ALLOWLIST_FILE) -> list[str]:
    if not path.exists():
        raise ValueError(f"Falta la allowlist de módulos: {path}")
    slugs: list[str] = []
    seen: set[str] = set()
    for line_no, raw_line in enumerate(path.read_text(encoding="utf-8").splitlines(), start=1):
        line = raw_line.split("#", 1)[0].strip().lower()
        if not line:
            continue
        if line in seen:
            raise ValueError(f"{path}:{line_no}: slug duplicado en allowlist: {line}")
        seen.add(line)
        slugs.append(line)
    return slugs


def discover_module_dirs(modules_dir: Path = MODULES_DIR) -> dict[str, dict[str, Any]]:
    modules: dict[str, dict[str, Any]] = {}
    for manifest_path in sorted(modules_dir.glob("*/manifest.json")):
        try:
            manifest = json.loads(manifest_path.read_text(encoding="utf-8"))
        except json.JSONDecodeError as exc:
            raise ValueError(f"JSON inválido en {manifest_path}: {exc}") from exc
        slug = str(manifest.get("slug") or "").strip().lower()
        name = str(manifest.get("name") or "").strip()
        version = str(manifest.get("version") or "").strip()
        if not slug or not name or not version:
            raise ValueError(f"{manifest_path}: slug, name y version son obligatorios")
        if slug in modules:
            raise ValueError(f"Slug de módulo duplicado: {slug}")
        modules[slug] = {
            "slug": slug,
            "dir_name": manifest_path.parent.name,
            "dir_path": manifest_path.parent,
            "manifest_path": manifest_path,
            "manifest": manifest,
        }
    return modules


def resolve_allowed_modules(
    allowlist_path: Path = ALLOWLIST_FILE,
    modules_dir: Path = MODULES_DIR,
) -> list[dict[str, Any]]:
    allowlist = load_allowlist(allowlist_path)
    discovered = discover_module_dirs(modules_dir)
    explicit_slugs = [slug for slug in allowlist if slug != "*"]
    missing = [slug for slug in explicit_slugs if slug not in discovered]
    if missing:
        raise ValueError(
            "Allowlist contiene módulos inexistentes en modules/: "
            + ", ".join(sorted(missing))
        )

    selected: list[str] = []
    seen: set[str] = set()
    for slug in allowlist:
        candidates = sorted(discovered) if slug == "*" else [slug]
        for candidate in candidates:
            if candidate not in seen:
                seen.add(candidate)
                selected.append(candidate)
    return [discovered[slug] for slug in selected]
