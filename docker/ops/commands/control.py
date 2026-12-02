from __future__ import annotations

import argparse

from ..context import StackContext
from ..services.control import control_install, control_install_service, control_migrate, control_refresh, control_requeue_webhook, control_restart_service, control_start, publish_control_edge


def register(subparsers: argparse._SubParsersAction[argparse.ArgumentParser]) -> None:
    parser = subparsers.add_parser("control", help="Operaciones sobre el control plane.")
    control_sub = parser.add_subparsers(dest="control_action", required=True)

    for action in ("install", "start", "migrate"):
        sub = control_sub.add_parser(action, help=f"Ejecuta control {action}.")
        sub.add_argument("--skip-infra", action="store_true", help="No verificar infra.")
        sub.set_defaults(handler=handle_control, control_action_name=action)

    refresh = control_sub.add_parser("refresh", help="Aplica migraciones SQL y reinicia el servicio systemd.")
    refresh.add_argument("--skip-infra", action="store_true", help="No verificar infra.")
    refresh.set_defaults(handler=handle_control, control_action_name="refresh")

    restart = control_sub.add_parser("restart-service", help="Reinicia el servicio systemd del control plane.")
    restart.set_defaults(handler=handle_control, control_action_name="restart-service")

    install_service = control_sub.add_parser("install-service", help="Regenera la unidad systemd desde control_plane/.env sin reinstalar ni tocar la base de datos.")
    install_service.set_defaults(handler=handle_control, control_action_name="install-service")

    requeue = control_sub.add_parser("requeue-webhook", help="Reencola de forma controlada un evento Stripe que está en failed.")
    requeue.add_argument("--event-id", required=True)
    requeue.set_defaults(handler=handle_control, control_action_name="requeue-webhook")

    publish = control_sub.add_parser("publish-edge", help="Publica DNS/proxy del control plane.")
    publish.add_argument("--domain", required=True)
    publish.add_argument("--port", required=True)
    publish.set_defaults(handler=handle_publish)


def handle_control(args: argparse.Namespace, context: StackContext) -> int:
    if args.control_action_name == "install":
        return control_install(context, skip_infra=bool(args.skip_infra))
    if args.control_action_name == "start":
        return control_start(context)
    if args.control_action_name == "refresh":
        return control_refresh(context, skip_infra=bool(args.skip_infra) or True)
    if args.control_action_name == "restart-service":
        return control_restart_service(context)
    if args.control_action_name == "install-service":
        return control_install_service(context)
    if args.control_action_name == "requeue-webhook":
        return control_requeue_webhook(context, event_id=args.event_id.strip())
    return control_migrate(context, skip_infra=bool(args.skip_infra))


def handle_publish(args: argparse.Namespace, context: StackContext) -> int:
    return publish_control_edge(context, domain=args.domain.strip(), port=str(args.port).strip())
