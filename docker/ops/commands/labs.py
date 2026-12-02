from __future__ import annotations

import argparse

from ..context import StackContext
from ..services.labs import deploy_labs, labs_logs, restart_labs


def register(subparsers: argparse._SubParsersAction[argparse.ArgumentParser]) -> None:
    parser = subparsers.add_parser("labs", help="Operaciones sobre Module Lab.")
    labs_sub = parser.add_subparsers(dest="labs_action", required=True)

    deploy = labs_sub.add_parser("deploy", help="Despliega o actualiza Labs.")
    deploy.add_argument("--skip-infra", action="store_true")
    deploy.add_argument("--force-infra", action="store_true")
    deploy.add_argument("--skip-edge", action="store_true")
    deploy.add_argument("--no-pull", action="store_true")
    deploy.add_argument("--force-recreate", action="store_true")
    deploy.set_defaults(handler=handle_deploy)

    restart = labs_sub.add_parser("restart", help="Reinicia Labs.")
    restart.set_defaults(handler=handle_restart)

    logs = labs_sub.add_parser("logs", help="Abre logs de Labs.")
    logs.set_defaults(handler=handle_logs)


def handle_deploy(args: argparse.Namespace, context: StackContext) -> int:
    return deploy_labs(
        context,
        pull=not bool(args.no_pull),
        force_recreate=bool(args.force_recreate),
        skip_infra=bool(args.skip_infra),
        skip_edge=bool(args.skip_edge),
    )


def handle_restart(_args: argparse.Namespace, context: StackContext) -> int:
    return restart_labs(context)


def handle_logs(_args: argparse.Namespace, context: StackContext) -> int:
    return labs_logs(context)
