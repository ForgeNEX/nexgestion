from __future__ import annotations

import argparse
import sys

from .commands import control, crm, doctor, global_update, infra, labs, maintenance, store
from .context import discover_context
from .paths import tenants_base_dir
from .services.crm import resolve_tenant_domain, slugify, validate_admin_password


def build_parser() -> argparse.ArgumentParser:
    parser = argparse.ArgumentParser(description="CLI unificado de operaciones para el stack docker CRM.")
    subparsers = parser.add_subparsers(dest="area")
    infra.register(subparsers)
    crm.register(subparsers)
    control.register(subparsers)
    labs.register(subparsers)
    store.register(subparsers)
    maintenance.register(subparsers)
    global_update.register(subparsers)
    doctor.register(subparsers)
    return parser


def interactive_menu(context=None) -> list[str]:
    context = context or discover_context()
    print("\n" + "=" * 56)
    print(" NEX OPS - MENÚ UNIFICADO")
    print("=" * 56)
    print("1) Infra instalar/arrancar inicial")
    print("2) CRM desplegar tenant")
    print("3) CRM actualizar un tenant")
    print("4) CRM actualizar todos los tenants")
    print("5) Control plane instalar inicial")
    print("6) Labs desplegar")
    print("7) Store desplegar")
    print("8) Mantenimiento: actualizar infra compartida")
    print("9) Mantenimiento: refrescar control plane (SQL + restart servicio)")
    print("10) Mantenimiento: actualizar labs + store")
    print("11) Mantenimiento: refrescar control plane + actualizar labs + store")
    print("12) Mantenimiento: actualizar stack completo (infra + control + labs + store)")
    print("13) Doctor")
    print("0) Salir")
    print("=" * 56)
    option = input("\nElige una opción: ").strip()
    if option == "0":
        raise SystemExit(0)
    if option == "1":
        return ["infra", "install"]
    if option == "2":
        tenant_slug = input("Tenant slug: ").strip()
        default_domain = resolve_tenant_domain(context, tenant_slug, None) if tenant_slug else ""
        domain = input(f"Dominio [{default_domain}]: ").strip() or default_domain
        admin_email = input("Admin email: ").strip()
        while True:
            try:
                admin_password = validate_admin_password(input("Admin password: "))
                break
            except ValueError as exc:
                print(str(exc))
        command = [
            "crm",
            "deploy",
            "--tenant-slug",
            tenant_slug,
            "--domain",
            domain,
            "--admin-email",
            admin_email,
            "--admin-password",
            admin_password,
        ]
        tenant_dir = tenants_base_dir(context) / slugify(tenant_slug)
        if tenant_slug and tenant_dir.exists():
            replace = input(f"El tenant ya existe en {tenant_dir}. ¿Deseas reemplazarlo? [s/N]: ").strip().lower()
            if replace not in {"s", "si", "sí", "y", "yes"}:
                raise SystemExit("Despliegue cancelado: el tenant existente no se ha modificado.")
            command.append("--reset-existing")
        return command
    if option == "3":
        tag = input("Tag a aplicar [latest]: ").strip() or "latest"
        tenant_slug = input("Tenant slug: ").strip()
        return ["crm", "update", "--tenant", tenant_slug, "--tag", tag]
    if option == "4":
        tag = input("Tag a aplicar [latest]: ").strip() or "latest"
        return ["crm", "update", "--all", "--tag", tag]
    if option == "5":
        return ["control", "install"]
    if option == "6":
        return ["labs", "deploy"]
    if option == "7":
        return ["store", "deploy"]
    if option == "8":
        return ["infra", "update"]
    if option == "9":
        return ["control", "refresh"]
    if option == "10":
        area = input("Que deseas actualizar? [labs/store]: ").strip().lower() or "labs"
        if area == "store":
            return ["store", "deploy"]
        return ["labs", "deploy"]
    if option == "11":
        return ["global", "services"]
    if option == "12":
        return ["global", "update"]
    return ["doctor"]


def main(argv: list[str] | None = None) -> int:
    parser = build_parser()
    context = discover_context()
    raw_args = list(argv) if argv is not None else sys.argv[1:]
    if not raw_args:
        raw_args = interactive_menu(context)
    args = parser.parse_args(raw_args)
    handler = getattr(args, "handler", None)
    if handler is None:
        parser.print_help()
        return 1
    return int(handler(args, context))
