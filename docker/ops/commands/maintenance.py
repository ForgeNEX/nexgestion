from __future__ import annotations

import argparse
from pathlib import Path

from ..config import resolve_tools_config
from ..context import StackContext
from ..paths import tenants_base_dir
from ..services.maintenance import billing_lifecycle, cleanup_demo_tenants, ensure_global_tenants_cron_scheduler, generate_partner_commissions, run_all_tenants_cron, smoke_check


def register(subparsers: argparse._SubParsersAction[argparse.ArgumentParser]) -> None:
    parser = subparsers.add_parser("maintenance", help="Tareas de mantenimiento.")
    maint_sub = parser.add_subparsers(dest="maintenance_action", required=True)

    cleanup = maint_sub.add_parser("cleanup-demos", help="Purga demos expiradas.")
    cleanup.set_defaults(handler=handle_cleanup)

    commissions = maint_sub.add_parser("commissions", help="Genera comisiones mensuales.")
    commissions.set_defaults(handler=handle_commissions)

    billing = maint_sub.add_parser("billing-lifecycle", help="Aplica suspensión y purga de suscripciones Stripe.")
    billing.add_argument("--dry-run", action="store_true")
    billing.set_defaults(handler=handle_billing_lifecycle)

    cron = maint_sub.add_parser("run-cron", help="Ejecuta cron en todos los tenants.")
    cron.add_argument("--base-dir")
    cron.add_argument("--php-bin", default="php")
    cron.add_argument("--app-root", default="/var/www/html")
    cron.add_argument("--queues", default="default,email,fiscal", help="Colas a procesar dentro de cada tenant Docker.")
    cron.set_defaults(handler=handle_cron)

    install_scheduler = maint_sub.add_parser("install-scheduler", help="Instala o actualiza el cron global de tenants.")
    install_scheduler.add_argument("--base-dir")
    install_scheduler.set_defaults(handler=handle_install_scheduler)

    smoke = maint_sub.add_parser("smoke", help="Verifica cron, migraciones y enlace control->ops.")
    smoke.add_argument("--base-dir")
    smoke.add_argument("--tenant")
    smoke.add_argument("--php-bin", default="php")
    smoke.add_argument("--app-root", default="/var/www/html")
    smoke.set_defaults(handler=handle_smoke)


def handle_cleanup(_args: argparse.Namespace, context: StackContext) -> int:
    return cleanup_demo_tenants(context)


def handle_commissions(_args: argparse.Namespace, context: StackContext) -> int:
    return generate_partner_commissions(context)


def handle_billing_lifecycle(args: argparse.Namespace, context: StackContext) -> int:
    return billing_lifecycle(context, dry_run=bool(args.dry_run))


def handle_cron(args: argparse.Namespace, context: StackContext) -> int:
    return run_all_tenants_cron(
        context,
        base_dir=Path(args.base_dir) if args.base_dir else tenants_base_dir(context),
        php_bin=args.php_bin,
        app_root=args.app_root,
        queues=args.queues,
    )


def handle_install_scheduler(args: argparse.Namespace, context: StackContext) -> int:
    base_dir = Path(args.base_dir) if args.base_dir else tenants_base_dir(context)
    ensure_global_tenants_cron_scheduler(context, base_dir, resolve_tools_config(context).values)
    return 0


def handle_smoke(args: argparse.Namespace, context: StackContext) -> int:
    return smoke_check(
        context,
        base_dir=Path(args.base_dir) if args.base_dir else tenants_base_dir(context),
        tenant_slug=(args.tenant or "").strip() or None,
        php_bin=args.php_bin,
        app_root=args.app_root,
    )
