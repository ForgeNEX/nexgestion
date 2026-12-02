from __future__ import annotations

from dataclasses import dataclass
from pathlib import Path
import sys


@dataclass(frozen=True)
class StackContext:
    stack_root: Path
    python_bin: Path

    @property
    def ops_entrypoint(self) -> Path:
        return self.stack_root / "ops.py"

    @property
    def infra_dir(self) -> Path:
        return self.stack_root / "infra"

    @property
    def labs_dir(self) -> Path:
        return self.stack_root / "labs"

    @property
    def store_dir(self) -> Path:
        return self.stack_root / "store"

    @property
    def control_plane_dir(self) -> Path:
        return self.stack_root / "control_plane"

    @property
    def tenant_template_dir(self) -> Path:
        return self.stack_root / "tenant"

    def script(self, name: str) -> Path:
        return self.stack_root / name


def discover_context() -> StackContext:
    stack_root = Path(__file__).resolve().parent.parent
    return StackContext(stack_root=stack_root, python_bin=Path(sys.executable).resolve())
