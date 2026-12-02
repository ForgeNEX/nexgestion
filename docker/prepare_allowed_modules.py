"""Prepara un árbol modules/ filtrado por .allowmodules para la build Docker."""
from __future__ import annotations

import argparse
import shutil
from pathlib import Path

from module_allowlist import MODULES_DIR, resolve_allowed_modules


ROOT = Path(__file__).resolve().parent.parent
DEFAULT_OUTPUT = ROOT / "docker" / "build" / "modules"


def copy_entry(source: Path, target: Path) -> None:
    if source.is_dir():
        shutil.copytree(source, target)
        return
    shutil.copy2(source, target)


def prepare_modules(output: Path) -> int:
    selected_modules = resolve_allowed_modules()
    selected_dir_names = {str(item["dir_name"]) for item in selected_modules}

    if output.exists():
        shutil.rmtree(output)
    output.mkdir(parents=True, exist_ok=True)

    for entry in sorted(MODULES_DIR.iterdir(), key=lambda item: item.name.lower()):
        target = output / entry.name
        if entry.is_file():
            copy_entry(entry, target)
            continue
        manifest_path = entry / "manifest.json"
        if manifest_path.exists():
            if entry.name in selected_dir_names:
                copy_entry(entry, target)
            continue
        copy_entry(entry, target)

    print(
        f"Árbol modules preparado: {output} · módulos publicados={len(selected_modules)}"
    )
    return 0


def main() -> int:
    parser = argparse.ArgumentParser(
        description="Prepara modules/ filtrado por .allowmodules para Docker"
    )
    parser.add_argument("--output", type=Path, default=DEFAULT_OUTPUT)
    args = parser.parse_args()
    try:
        return prepare_modules(args.output.resolve())
    except ValueError as exc:
        print(f"ERROR: {exc}")
        return 2


if __name__ == "__main__":
    raise SystemExit(main())
