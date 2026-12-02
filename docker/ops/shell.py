from __future__ import annotations

import shlex
import subprocess
import re
from pathlib import Path
from typing import Sequence

from .context import StackContext


def _redact_command_part(part: str) -> str:
    if part.startswith("-p") and len(part) > 2:
        return "-p[REDACTED]"
    return re.sub(
        r"(?i)(IDENTIFIED BY\s+)'(?:[^'\\]|\\.)*'",
        r"\1'[REDACTED]'",
        part,
    )


def format_cmd(cmd: Sequence[str]) -> str:
    return " ".join(shlex.quote(_redact_command_part(part)) for part in cmd)


def run(
    cmd: Sequence[str],
    *,
    cwd: Path | None = None,
    check: bool = False,
    capture_output: bool = False,
    env: dict[str, str] | None = None,
) -> subprocess.CompletedProcess[str]:
    print("$", format_cmd(cmd))
    return subprocess.run(
        list(cmd),
        cwd=str(cwd) if cwd else None,
        check=check,
        text=True,
        capture_output=capture_output,
        env=env,
    )


def run_python_script(
    context: StackContext,
    script_path: Path,
    args: Sequence[str],
    *,
    cwd: Path | None = None,
    check: bool = False,
    capture_output: bool = False,
) -> subprocess.CompletedProcess[str]:
    cmd = [str(context.python_bin), str(script_path), *args]
    return run(cmd, cwd=cwd or context.stack_root, check=check, capture_output=capture_output)
