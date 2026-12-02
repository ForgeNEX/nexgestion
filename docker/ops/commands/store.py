from __future__ import annotations

import argparse

from ..context import StackContext
from ..services.store import export_seeder, import_seeder, install_store, refresh_store, smart_deploy_store


def register(subparsers: argparse._SubParsersAction[argparse.ArgumentParser]) -> None:
    parser = subparsers.add_parser("store", help="Operaciones sobre la tienda de módulos.")
    store_sub = parser.add_subparsers(dest="store_action", required=True)

    deploy = store_sub.add_parser("deploy", help="Modo inteligente: instala inicial o refresca según estado actual.")
    deploy.add_argument("--skip-infra", action="store_true")
    deploy.add_argument("--force-infra", action="store_true")
    deploy.add_argument("--skip-edge", action="store_true")
    deploy.add_argument("--build", action="store_true")
    deploy.set_defaults(handler=handle_deploy)

    install = store_sub.add_parser("install", help="Instalación inicial de Store con persistencia y admin raíz.")
    install.add_argument("--skip-infra", action="store_true")
    install.add_argument("--skip-edge", action="store_true")
    install.add_argument("--build", action="store_true")
    install.set_defaults(handler=handle_install)

    refresh = store_sub.add_parser("refresh", help="Refresca Store ya instalada sin tocar credenciales raíz.")
    refresh.add_argument("--skip-infra", action="store_true")
    refresh.add_argument("--skip-edge", action="store_true")
    refresh.add_argument("--build", action="store_true")
    refresh.set_defaults(handler=handle_refresh)

    export_seed = store_sub.add_parser("export-seeder", help="Exporta catálogo actual al seeder.")
    export_seed.set_defaults(handler=handle_export)

    import_seed = store_sub.add_parser("import-seeder", help="Importa catálogo desde el seeder.")
    import_seed.set_defaults(handler=handle_import)


def handle_deploy(args: argparse.Namespace, context: StackContext) -> int:
    return smart_deploy_store(context, build=bool(args.build), skip_infra=bool(args.skip_infra), skip_edge=bool(args.skip_edge))


def handle_install(args: argparse.Namespace, context: StackContext) -> int:
    return install_store(context, build=bool(args.build), skip_infra=bool(args.skip_infra), skip_edge=bool(args.skip_edge))


def handle_refresh(args: argparse.Namespace, context: StackContext) -> int:
    return refresh_store(context, build=bool(args.build), skip_infra=bool(args.skip_infra), skip_edge=bool(args.skip_edge))


def handle_export(_args: argparse.Namespace, context: StackContext) -> int:
    return export_seeder(context)


def handle_import(_args: argparse.Namespace, context: StackContext) -> int:
    return import_seeder(context)
