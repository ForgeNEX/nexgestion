from __future__ import annotations

import argparse

from ..context import StackContext
from ..services.infra import infra_restart, infra_status, infra_up


def register(subparsers: argparse._SubParsersAction[argparse.ArgumentParser]) -> None:
    parser = subparsers.add_parser("infra", help="Operaciones sobre la infraestructura base.")
    infra_sub = parser.add_subparsers(dest="infra_action", required=True)

    install = infra_sub.add_parser("install", help="Levanta la infraestructura.")
    install.add_argument("--pull", action="store_true", help="Hace docker compose pull antes del up.")
    install.add_argument("--recreate", action="store_true", help="Fuerza recreación de contenedores.")
    install.set_defaults(handler=handle_install)

    update = infra_sub.add_parser("update", help="Actualiza y recrea la infraestructura.")
    update.set_defaults(handler=handle_update)

    status = infra_sub.add_parser("status", help="Muestra el estado del stack infra.")
    status.set_defaults(handler=handle_status)

    restart = infra_sub.add_parser("restart", help="Reinicia la infraestructura.")
    restart.set_defaults(handler=handle_restart)


def handle_install(args: argparse.Namespace, context: StackContext) -> int:
    return infra_up(context, pull=bool(args.pull), recreate=bool(args.recreate))


def handle_update(_args: argparse.Namespace, context: StackContext) -> int:
    return infra_up(context, pull=True, recreate=True)


def handle_status(_args: argparse.Namespace, context: StackContext) -> int:
    return infra_status(context)


def handle_restart(_args: argparse.Namespace, context: StackContext) -> int:
    return infra_restart(context)
