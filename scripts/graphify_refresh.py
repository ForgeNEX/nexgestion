from __future__ import annotations

import argparse
import shutil
import subprocess
import sys
from pathlib import Path


def run(command: list[str], cwd: Path) -> int:
    print(f"$ {' '.join(command)}")
    completed = subprocess.run(command, cwd=str(cwd))
    return completed.returncode


def main() -> int:
    parser = argparse.ArgumentParser(
        description="Actualiza o reconstruye el grafo de Graphify para NEXGestion."
    )
    parser.add_argument(
        "--force",
        action="store_true",
        help="Fuerza reconstrucción completa con extract --force.",
    )
    parser.add_argument(
        "--cluster",
        action="store_true",
        help="Tras actualizar/reconstruir, regenera clustering y reportes.",
    )
    parser.add_argument(
        "--root",
        default=str(Path(__file__).resolve().parents[1]),
        help="Ruta del repositorio. Por defecto, la raíz del repo actual.",
    )
    args = parser.parse_args()

    graphify = shutil.which("graphify")
    if not graphify:
        print("graphify no está instalado o no está en PATH.", file=sys.stderr)
        return 1

    root = Path(args.root).resolve()
    if not root.exists():
        print(f"La ruta del repositorio no existe: {root}", file=sys.stderr)
        return 1

    if args.force:
        command = [graphify, "extract", ".", "--code-only", "--no-cluster", "--force"]
    else:
        command = [graphify, "update", "."]

    code = run(command, root)
    if code != 0:
        return code

    if args.cluster:
        code = run([graphify, "cluster-only", "."], root)
        if code != 0:
            return code

    return 0


if __name__ == "__main__":
    raise SystemExit(main())
