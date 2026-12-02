"""Pruebas de contrato para la selección de módulos publicados."""
from __future__ import annotations

import json
import tempfile
import unittest
from pathlib import Path

from module_allowlist import resolve_allowed_modules


class ModuleAllowlistTest(unittest.TestCase):
    def create_module(self, modules_dir: Path, directory: str, slug: str) -> None:
        module_dir = modules_dir / directory
        module_dir.mkdir()
        (module_dir / "manifest.json").write_text(
            json.dumps({"slug": slug, "name": slug, "version": "1.0.0"}),
            encoding="utf-8",
        )

    def test_wildcard_selects_all_modules_once(self) -> None:
        with tempfile.TemporaryDirectory() as temp_dir:
            root = Path(temp_dir)
            modules_dir = root / "modules"
            modules_dir.mkdir()
            self.create_module(modules_dir, "zeta-directory", "zeta")
            self.create_module(modules_dir, "alpha-directory", "alpha")
            allowlist = root / ".allowmodules"
            allowlist.write_text("zeta\n*\nalpha\n", encoding="utf-8")

            selected = resolve_allowed_modules(allowlist, modules_dir)

            self.assertEqual([module["slug"] for module in selected], ["zeta", "alpha"])


if __name__ == "__main__":
    unittest.main()
