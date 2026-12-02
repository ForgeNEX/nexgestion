from __future__ import annotations

import os
import argparse
import secrets
import string
from pathlib import Path

from ..config import resolve_infra_config
from ..context import StackContext
from ..paths import backups_base_dir, tenants_base_dir
from ..services.crm import backup_tenant, deploy_tenant, grant_tenant_modules, pool_claim_slot, pool_fill_slot, pool_retire_slot, republish_all_tenant_edges, republish_tenant_edge, replace_tenant_modules, resolve_tenant_domain, restore_tenant, run_verify, sync_partner_delegate, update_tenants, validate_admin_password


def register(subparsers: argparse._SubParsersAction[argparse.ArgumentParser]) -> None:
    parser = subparsers.add_parser("crm", help="Operaciones sobre tenants CRM.")
    crm_sub = parser.add_subparsers(dest="crm_action", required=True)

    deploy = crm_sub.add_parser("deploy", help="Despliega un tenant nuevo.")
    deploy.add_argument("--base-dir")
    deploy.add_argument("--tenant-slug")
    deploy.add_argument("--domain")
    deploy.add_argument("--tenant-port", default="8180")
    deploy.add_argument("--admin-name", default="Administrador")
    deploy.add_argument("--admin-email")
    deploy.add_argument("--admin-password")
    deploy.add_argument("--official-contact-name", default="")
    deploy.add_argument("--official-contact-email", default="")
    deploy.add_argument("--official-contact-phone", default="")
    deploy.add_argument("--modules-allowed", default="", help="Slugs internos autorizados, separados por comas.")
    deploy.add_argument("--mariadb-container", default="nexgestion_mariadb")
    deploy.add_argument("--mariadb-root-password")
    deploy.add_argument("--db-name")
    deploy.add_argument("--db-user")
    deploy.add_argument("--db-pass")
    deploy.add_argument("--reset-existing", action="store_true")
    deploy.add_argument("--send-email", action="store_true")
    deploy.add_argument("--mail-to")
    deploy.add_argument("--integration-client-id", default=os.environ.get("NEX_INTEGRATION_CLIENT_ID", ""), help=argparse.SUPPRESS)
    deploy.add_argument("--integration-client-secret", default=os.environ.get("NEX_INTEGRATION_CLIENT_SECRET", ""), help=argparse.SUPPRESS)
    deploy.set_defaults(handler=handle_deploy)

    pool_fill = crm_sub.add_parser("pool-fill", help="Llena un slot de reserva: tenant virgen, migrado y sin dominio publico.")
    pool_fill.add_argument("--base-dir")
    pool_fill.add_argument("--resource-key", default="", help="Clave de recurso. Si se omite, se genera una libre.")
    pool_fill.add_argument("--tenant-port", default="8180")
    pool_fill.add_argument("--modules-allowed", default="", help="Slugs autorizados que el slot lleva preactivados.")
    pool_fill.add_argument("--mariadb-container", default="nexgestion_mariadb")
    pool_fill.add_argument("--mariadb-root-password")
    pool_fill.add_argument("--reset-existing", action="store_true")
    pool_fill.set_defaults(handler=handle_pool_fill)

    pool_claim = crm_sub.add_parser("pool-claim", help="Asigna un slot de reserva a un cliente: dominio, credenciales y publicacion.")
    pool_claim.add_argument("--base-dir")
    pool_claim.add_argument("--resource-key", required=True)
    pool_claim.add_argument("--tenant-slug", required=True)
    pool_claim.add_argument("--domain", default="")
    pool_claim.add_argument("--admin-name", default="Administrador")
    pool_claim.add_argument("--admin-email", required=True)
    pool_claim.add_argument("--admin-password", required=True)
    pool_claim.add_argument("--official-contact-name", default="")
    pool_claim.add_argument("--official-contact-email", default="")
    pool_claim.add_argument("--official-contact-phone", default="")
    pool_claim.add_argument("--modules-allowed", default="")
    pool_claim.add_argument("--send-email", action="store_true")
    pool_claim.add_argument("--mail-to")
    pool_claim.add_argument("--integration-client-id", default=os.environ.get("NEX_INTEGRATION_CLIENT_ID", ""), help=argparse.SUPPRESS)
    pool_claim.add_argument("--integration-client-secret", default=os.environ.get("NEX_INTEGRATION_CLIENT_SECRET", ""), help=argparse.SUPPRESS)
    pool_claim.set_defaults(handler=handle_pool_claim)

    pool_retire = crm_sub.add_parser("pool-retire", help="Destruye un slot de reserva SIN reclamar (caducado o roto).")
    pool_retire.add_argument("--base-dir")
    pool_retire.add_argument("--resource-key", required=True)
    pool_retire.add_argument("--mariadb-container", default="nexgestion_mariadb")
    pool_retire.add_argument("--mariadb-root-password")
    pool_retire.add_argument("--force", action="store_true", help="Solo para un slot roto que perdio sus marcas. No salta la comprobacion de cliente.")
    pool_retire.set_defaults(handler=handle_pool_retire)

    publish_edge = crm_sub.add_parser("publish-edge", help="Repara DNS y proxy de tenants existentes sin recrearlos.")
    publish_edge.add_argument("--base-dir")
    publish_edge_scope = publish_edge.add_mutually_exclusive_group(required=True)
    publish_edge_scope.add_argument("--tenant")
    publish_edge_scope.add_argument("--all", action="store_true", help="Reconciliar el edge de todos los tenants existentes.")
    publish_edge.set_defaults(handler=handle_publish_edge)

    update = crm_sub.add_parser("update", help="Actualiza tenants CRM.")
    update.add_argument("--base-dir")
    update.add_argument("--tenant", help="Filtra un slug concreto.")
    update.add_argument("--all", action="store_true", help="Confirma explícitamente actualización masiva.")
    update.add_argument("--tag", default="latest")
    update.add_argument("--yes", action="store_true")
    update.add_argument("--no-report", action="store_true")
    update.add_argument("--strict-ready", action="store_true")
    update.add_argument("--ready-timeout", type=int, default=25)
    update.add_argument("--email", action="store_true")
    update.add_argument("--no-email", action="store_true")
    update.set_defaults(handler=handle_update)

    backup = crm_sub.add_parser("backup", help="Backup de un tenant.")
    backup.add_argument("--base-dir")
    backup.add_argument("--tenant", required=True)
    backup.add_argument("--output-dir")
    backup.add_argument("--mariadb-container", default="nexgestion_mariadb")
    backup.add_argument("--mariadb-root-password")
    backup.add_argument("--yes", action="store_true")
    backup.set_defaults(handler=handle_backup)

    restore = crm_sub.add_parser("restore", help="Restaura un tenant desde backup.")
    restore.add_argument("--backup", required=True)
    restore.add_argument("--base-dir")
    restore.add_argument("--tenant")
    restore.add_argument("--tenant-port")
    restore.add_argument("--image-tag")
    restore.add_argument("--mariadb-container", default="nexgestion_mariadb")
    restore.add_argument("--mariadb-root-password")
    restore.add_argument("--yes", action="store_true")
    restore.set_defaults(handler=handle_restore)

    verify = crm_sub.add_parser("verify", help="Verifica bridges CRM <-> Labs.")
    verify.add_argument("--tenant-dir")
    verify.add_argument("--tenants-base-dir")
    verify.add_argument("--tenant-slug")
    verify.add_argument("--json", action="store_true")
    verify.set_defaults(handler=handle_verify)

    grant_modules = crm_sub.add_parser("grant-modules", help="Concede módulos comerciales a un tenant ya desplegado.")
    grant_modules.add_argument("--base-dir")
    grant_modules.add_argument("--tenant-slug", required=True)
    grant_modules.add_argument("--modules", required=True, help="Slugs separados por comas.")
    grant_modules.set_defaults(handler=handle_grant_modules)

    replace_modules = crm_sub.add_parser("replace-modules", help="Sincroniza exactamente los módulos comerciales permitidos de un tenant.")
    replace_modules.add_argument("--base-dir")
    replace_modules.add_argument("--tenant-slug", required=True)
    replace_modules.add_argument("--modules", default="", help="Slugs separados por comas.")
    replace_modules.set_defaults(handler=handle_replace_modules)

    partner_delegate = crm_sub.add_parser('sync-partner-delegate', help='Crea, actualiza o revoca el administrador delegado de un Partner.')
    partner_delegate.add_argument('--base-dir')
    partner_delegate.add_argument('--tenant-slug', required=True)
    partner_delegate.add_argument('--mode', choices=['upsert', 'revoke'], required=True)
    partner_delegate.add_argument('--partner-id', required=True, type=int)
    partner_delegate.add_argument('--user-id', required=True, type=int)
    partner_delegate.add_argument('--email', required=True)
    partner_delegate.add_argument('--name', default='')
    partner_delegate.set_defaults(handler=handle_sync_partner_delegate)


def _append_if_present(cmd: list[str], flag: str, value: object) -> None:
    if value is None:
        return
    if isinstance(value, str) and value.strip() == "":
        return
    cmd.extend([flag, str(value)])


def handle_deploy(args: argparse.Namespace, context: StackContext) -> int:
    if not args.tenant_slug or not args.admin_email or not args.admin_password:
        raise SystemExit("Faltan parámetros obligatorios: --tenant-slug --admin-email --admin-password")
    try:
        admin_password = validate_admin_password(args.admin_password)
    except ValueError as exc:
        raise SystemExit(str(exc)) from exc
    infra_cfg = resolve_infra_config(context)
    normalized_slug = args.tenant_slug
    domain = resolve_tenant_domain(context, normalized_slug, args.domain)
    return deploy_tenant(
        context,
        base_dir=Path(args.base_dir) if args.base_dir else tenants_base_dir(context),
        tenant_slug=normalized_slug,
        domain=domain,
        tenant_port=str(args.tenant_port or "8180").strip(),
        admin_name=(args.admin_name or "Administrador").strip() or "Administrador",
        admin_email=args.admin_email.strip(),
        admin_password=admin_password,
        official_contact_name=(args.official_contact_name or "").strip() or "ForgeNEX",
        official_contact_email=(args.official_contact_email or "").strip() or "info@forgenex.com",
        official_contact_phone=(args.official_contact_phone or "").strip() or "+34 624 816 969",
        modules_allowed=(args.modules_allowed or "").strip(),
        mariadb_container=(args.mariadb_container or infra_cfg.get("MARIADB_CONTAINER", "nexgestion_mariadb")).strip() or "nexgestion_mariadb",
        mariadb_root_password=args.mariadb_root_password or infra_cfg.get("MARIADB_ROOT_PASSWORD", ""),
        db_name=(args.db_name or f"crm_{normalized_slug}").strip(),
        db_user=(args.db_user or f"crm_{normalized_slug}").strip(),
        db_pass=(args.db_pass or "").strip() or _legacy_db_password(),
        reset_existing=bool(args.reset_existing),
        send_email_enabled=bool(args.send_email),
        mail_to=args.mail_to,
        integration_client_id=(args.integration_client_id or "").strip(),
        integration_client_secret=(args.integration_client_secret or "").strip(),
    )


def handle_pool_fill(args: argparse.Namespace, context: StackContext) -> int:
    infra_cfg = resolve_infra_config(context)
    code, key = pool_fill_slot(
        context,
        base_dir=Path(args.base_dir) if args.base_dir else tenants_base_dir(context),
        resource_key=(args.resource_key or "").strip(),
        tenant_port=str(args.tenant_port or "8180").strip(),
        modules_allowed=(args.modules_allowed or "").strip(),
        mariadb_container=(args.mariadb_container or infra_cfg.get("MARIADB_CONTAINER", "nexgestion_mariadb")).strip() or "nexgestion_mariadb",
        mariadb_root_password=args.mariadb_root_password or infra_cfg.get("MARIADB_ROOT_PASSWORD", ""),
        reset_existing=bool(args.reset_existing),
    )
    # Ultima linea en formato estable: el control plane la parsea para saber
    # que clave se genero cuando no la fija el mismo.
    print(f"POOL_RESOURCE_KEY={key}")
    return code


def handle_pool_claim(args: argparse.Namespace, context: StackContext) -> int:
    try:
        admin_password = validate_admin_password(args.admin_password)
    except ValueError as exc:
        raise SystemExit(str(exc)) from exc
    slug = args.tenant_slug.strip()
    return pool_claim_slot(
        context,
        base_dir=Path(args.base_dir) if args.base_dir else tenants_base_dir(context),
        resource_key=args.resource_key.strip(),
        tenant_slug=slug,
        domain=resolve_tenant_domain(context, slug, args.domain),
        admin_name=(args.admin_name or "Administrador").strip() or "Administrador",
        admin_email=args.admin_email.strip(),
        admin_password=admin_password,
        official_contact_name=(args.official_contact_name or "").strip(),
        official_contact_email=(args.official_contact_email or "").strip(),
        official_contact_phone=(args.official_contact_phone or "").strip(),
        modules_allowed=(args.modules_allowed or "").strip(),
        integration_client_id=(args.integration_client_id or "").strip(),
        integration_client_secret=(args.integration_client_secret or "").strip(),
        send_email_enabled=bool(args.send_email),
        mail_to=args.mail_to,
    )


def handle_pool_retire(args: argparse.Namespace, context: StackContext) -> int:
    infra_cfg = resolve_infra_config(context)
    return pool_retire_slot(
        context,
        base_dir=Path(args.base_dir) if args.base_dir else tenants_base_dir(context),
        resource_key=args.resource_key.strip(),
        mariadb_container=(args.mariadb_container or infra_cfg.get("MARIADB_CONTAINER", "nexgestion_mariadb")).strip() or "nexgestion_mariadb",
        mariadb_root_password=args.mariadb_root_password or infra_cfg.get("MARIADB_ROOT_PASSWORD", ""),
        force=bool(args.force),
    )


def _legacy_db_password() -> str:
    alphabet = string.ascii_letters + string.digits
    return "".join(secrets.choice(alphabet) for _ in range(24))


def handle_update(args: argparse.Namespace, context: StackContext) -> int:
    if not args.tenant and not args.all:
        raise SystemExit("Usa `--tenant <slug>` o `--all` para evitar updates ambiguos.")
    if args.email and args.no_email:
        raise SystemExit("No puedes usar --email y --no-email al mismo tiempo.")
    send_email_override = True if args.email else False if args.no_email else None
    return update_tenants(
        context,
        base_dir=Path(args.base_dir) if args.base_dir else tenants_base_dir(context),
        tag=args.tag,
        tenant_slug=args.tenant,
        strict_ready=bool(args.strict_ready),
        ready_timeout=max(10, int(args.ready_timeout or 25)),
        send_email_override=send_email_override,
        write_report=not bool(args.no_report),
        yes=bool(args.yes),
    )


def handle_publish_edge(args: argparse.Namespace, context: StackContext) -> int:
    base_dir = Path(args.base_dir) if args.base_dir else tenants_base_dir(context)
    if args.all:
        return republish_all_tenant_edges(context, base_dir=base_dir)
    return republish_tenant_edge(
        context,
        base_dir=base_dir,
        tenant_slug=str(args.tenant),
    )


def handle_backup(args: argparse.Namespace, context: StackContext) -> int:
    infra_cfg = resolve_infra_config(context)
    return backup_tenant(
        context,
        base_dir=Path(args.base_dir) if args.base_dir else tenants_base_dir(context),
        slug=args.tenant,
        output_dir=Path(args.output_dir) if args.output_dir else backups_base_dir(context),
        mariadb_container=args.mariadb_container or infra_cfg.get("MARIADB_CONTAINER", "nexgestion_mariadb"),
        mariadb_root_password=args.mariadb_root_password or infra_cfg.get("MARIADB_ROOT_PASSWORD", ""),
        yes=bool(args.yes),
    )


def handle_restore(args: argparse.Namespace, context: StackContext) -> int:
    infra_cfg = resolve_infra_config(context)
    return restore_tenant(
        context,
        backup=Path(args.backup),
        base_dir=Path(args.base_dir) if args.base_dir else tenants_base_dir(context),
        tenant_slug=args.tenant,
        tenant_port=args.tenant_port,
        image_tag=args.image_tag,
        mariadb_container=args.mariadb_container or infra_cfg.get("MARIADB_CONTAINER", "nexgestion_mariadb"),
        mariadb_root_password=args.mariadb_root_password or infra_cfg.get("MARIADB_ROOT_PASSWORD", ""),
        yes=bool(args.yes),
    )


def handle_verify(args: argparse.Namespace, context: StackContext) -> int:
    tenant_dir = Path(args.tenant_dir) if args.tenant_dir else None
    tenants_base_dir = Path(args.tenants_base_dir) if args.tenants_base_dir else None
    return run_verify(context, tenant_dir, tenants_base_dir, args.tenant_slug, bool(args.json))


def handle_grant_modules(args: argparse.Namespace, context: StackContext) -> int:
    return grant_tenant_modules(
        context,
        base_dir=Path(args.base_dir) if args.base_dir else tenants_base_dir(context),
        tenant_slug=str(args.tenant_slug),
        modules=str(args.modules),
    )


def handle_replace_modules(args: argparse.Namespace, context: StackContext) -> int:
    return replace_tenant_modules(
        context,
        base_dir=Path(args.base_dir) if args.base_dir else tenants_base_dir(context),
        tenant_slug=str(args.tenant_slug),
        modules=str(args.modules),
    )


def handle_sync_partner_delegate(args: argparse.Namespace, context: StackContext) -> int:
    return sync_partner_delegate(
        context,
        base_dir=Path(args.base_dir) if args.base_dir else tenants_base_dir(context),
        tenant_slug=str(args.tenant_slug),
        mode=str(args.mode),
        partner_id=int(args.partner_id),
        user_id=int(args.user_id),
        email=str(args.email),
        name=str(args.name),
    )
