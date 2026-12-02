from __future__ import annotations

import argparse

from ..context import StackContext
from ..services.doctor import audit


def register(subparsers: argparse._SubParsersAction[argparse.ArgumentParser]) -> None:
    parser = subparsers.add_parser("doctor", help="Audita el stack y detecta referencias rotas.")
    parser.set_defaults(handler=handle_doctor)


def handle_doctor(_args: argparse.Namespace, context: StackContext) -> int:
    findings = audit(context)
    if not findings:
        print("Doctor OK: no se detectaron referencias obsoletas ni scripts faltantes.")
        return 0
    print("Doctor findings:")
    for kind, detail in findings:
        print(f"- {kind}: {detail}")
    return 2
