from __future__ import annotations

import argparse

from ..context import StackContext
from ..services.global_update import global_services_update, global_update


def register(subparsers: argparse._SubParsersAction[argparse.ArgumentParser]) -> None:
    parser = subparsers.add_parser("global", help="Operaciones globales sobre servicios comunes.")
    global_sub = parser.add_subparsers(dest="global_action", required=True)
    update = global_sub.add_parser("update", help="Actualiza infra, control, labs y store.")
    update.set_defaults(handler=handle_update)
    services = global_sub.add_parser("services", help="Actualiza control, labs y store sin tocar infra.")
    services.set_defaults(handler=handle_services)


def handle_update(_args: argparse.Namespace, context: StackContext) -> int:
    return global_update(context)


def handle_services(_args: argparse.Namespace, context: StackContext) -> int:
    return global_services_update(context)
