from __future__ import annotations

import os
import re
import secrets
import base64
import hmac
import smtplib
import ssl
import threading
import time
import json
import hashlib
import shutil
import subprocess
import tempfile
from io import BytesIO
from html import escape as html_escape
from urllib.parse import urlencode
from urllib.request import Request, urlopen
from urllib.parse import urlparse, parse_qs
from datetime import datetime, timedelta, timezone
from pathlib import Path
from typing import Any

from flask import Flask, Response, abort, g, jsonify, redirect, render_template, request, session, url_for
from werkzeug.security import check_password_hash, generate_password_hash

from billing import (
    StripeBillingError,
    cancel_subscription_at_period_end,
    cancel_subscription_now,
    create_customer_portal_session,
    construct_webhook_event,
    create_monthly_stripe_price,
    create_one_time_stripe_price,
    create_one_time_checkout,
    add_invoice_discount_item,
    add_invoice_item_from_price,
    create_stripe_product,
    create_subscription_checkout,
    create_private_contract_checkout,
    expire_checkout_session,
    load_stripe_billing_config,
    stripe_client,
)
from db import connect, load_config
from orchestrator import (
    archive_fichador_legal_records,
    create_tenant_backup,
    deploy_partner_custom_module_zip,
    discover_tenants,
    destroy_tenant_completely,
    list_tenant_backups,
    pool_claim_via_deployer,
    pool_fill_via_deployer,
    pool_retire_via_deployer,
    provision_tenant_via_deployer,
    provision_tenant_integration_client,
    grant_tenant_modules_via_deployer,
    replace_tenant_modules_via_deployer,
    reset_tenant_admin_password,
    restore_tenant_backup,
    rotate_tenant_db_password,
    sync_partner_delegate_via_deployer,
    tenant_activity_snapshot,
    tenant_action,
    tenant_fiscal_activity_state,
    tenant_support_summary,
    update_tenant_domain_settings,
    update_tenants_via_script,
)


CP_DIR = Path(__file__).resolve().parent
ENV_FILE = CP_DIR / ".env"
ROOT_ENV_FILE = CP_DIR.parents[1] / ".env"
MODULE_CATALOG_FILE = CP_DIR / "module_catalog.json"
CONTROL_PLANE_ASSET_VERSION = "20260812.4"
MOBILE_APP_PLAY_STORE_URL = "https://play.google.com/store/apps/details?id=com.forgenex.website&hl=es"


def qr_svg_data_uri(payload: str) -> str:
    """Return a local SVG QR payload, without a third-party QR URL."""
    try:
        import qrcode
        import qrcode.image.svg
    except ImportError:
        return ""

    output = BytesIO()
    image = qrcode.make(payload, image_factory=qrcode.image.svg.SvgPathImage, border=2)
    image.save(output)
    encoded = base64.b64encode(output.getvalue()).decode("ascii")
    return f"data:image/svg+xml;base64,{encoded}"


def mobile_app_qr_svg_data_uri() -> str:
    return qr_svg_data_uri(MOBILE_APP_PLAY_STORE_URL)


def customer_tenant_qr_payload(item: dict[str, Any]) -> str:
    domain = str(item.get("domain") or "").strip().lower()
    if not domain or not bool(item.get("ready")):
        return ""
    return json.dumps(
        {
            "type": "nexgestion.tenant-config",
            "version": 1,
            "tenant_url": f"https://{domain}",
            "tenant_name": str(item.get("business_name") or item.get("slug") or "NEXGestion CRM").strip(),
        },
        separators=(",", ":"),
    )


def customer_tenant_qr_svg_data_uri(item: dict[str, Any]) -> str:
    payload = customer_tenant_qr_payload(item)
    if not payload:
        return ""
    return qr_svg_data_uri(payload)

# Capacidades base que se muestran en la cuenta comercial. No representan el
# catálogo de módulos opcionales ni su disponibilidad contractual.
CUSTOMER_CRM_CORE_PREVIEW = (
    {
        "icon": "fa-solid fa-address-book",
        "label": "Clientes",
        "description": "Fichas, contactos e historial centralizado.",
    },
    {
        "icon": "fa-solid fa-chart-line",
        "label": "Ventas",
        "description": "Oportunidades, seguimiento y actividad comercial.",
    },
    {
        "icon": "fa-solid fa-calendar-check",
        "label": "Agenda",
        "description": "Tareas, reuniones y calendario de equipo.",
    },
    {
        "icon": "fa-solid fa-file-invoice-dollar",
        "label": "Facturación",
        "description": "Documentos comerciales y control de cobros.",
    },
    {
        "icon": "fa-solid fa-folder-open",
        "label": "Documentos",
        "description": "Archivos y documentación conectados al trabajo.",
    },
    {
        "icon": "fa-solid fa-headset",
        "label": "Soporte",
        "description": "Tickets y comunicación con clientes.",
    },
    {
        "icon": "fa-solid fa-chart-pie",
        "label": "Informes",
        "description": "Indicadores para seguir la actividad del negocio.",
    },
)


def load_env_file(path: Path) -> None:
    if not path.exists():
        return
    for raw in path.read_text(encoding="utf-8").splitlines():
        line = raw.strip()
        if not line or line.startswith("#") or "=" not in line:
            continue
        k, v = line.split("=", 1)
        if k not in os.environ:
            os.environ[k] = v.strip().strip('"').strip("'")


load_env_file(ENV_FILE)
load_env_file(ROOT_ENV_FILE)


def read_build_module_catalog() -> list[dict[str, Any]]:
    if not MODULE_CATALOG_FILE.exists():
        return []
    try:
        raw = json.loads(MODULE_CATALOG_FILE.read_text(encoding="utf-8"))
    except (OSError, json.JSONDecodeError):
        return []
    items = raw.get("modules", []) if isinstance(raw, dict) else []
    if not isinstance(items, list):
        return []
    result: list[dict[str, Any]] = []
    for item in items:
        if not isinstance(item, dict):
            continue
        slug = str(item.get("slug") or "").strip().lower()
        if not slug:
            continue
        result.append({**item, "slug": slug})
    return sorted(result, key=lambda item: (str(item.get("name") or "").lower(), str(item.get("slug") or "")))


def normalize_catalog_billing_type(raw: Any) -> str:
    value = str(raw or "one_time").strip().lower()
    return value if value in {"one_time", "monthly"} else "one_time"


def normalize_catalog_channels(raw: Any) -> list[str]:
    if isinstance(raw, str):
        values = [item.strip().lower() for item in raw.split(",")]
    elif isinstance(raw, list):
        values = [str(item).strip().lower() for item in raw]
    else:
        values = []
    allowed = [item for item in values if item in {"direct", "partner"}]
    unique = sorted(set(allowed))
    return unique or ["direct", "partner"]


def sync_official_module_catalog(conn: Any) -> None:
    modules = read_build_module_catalog()
    conn.execute("UPDATE official_module_catalog SET build_visible = 0")
    for module in modules:
        author = module.get("author") if isinstance(module.get("author"), dict) else {}
        legacy_billing = module.get("billing") if isinstance(module.get("billing"), dict) else {}
        legacy_channels = ",".join(normalize_catalog_channels(legacy_billing.get("channels")))
        conn.execute(
            """
            INSERT INTO official_module_catalog (
                module_slug, name, description, module_version, icon, author_name, author_email,
                sale_enabled, billing_type, amount_cents, currency, sales_channels, build_visible
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1)
            ON DUPLICATE KEY UPDATE
                name = VALUES(name),
                description = VALUES(description),
                module_version = VALUES(module_version),
                icon = VALUES(icon),
                author_name = VALUES(author_name),
                author_email = VALUES(author_email),
                build_visible = 1
            """,
            (
                str(module["slug"]),
                str(module.get("name") or module["slug"]),
                str(module.get("description") or ""),
                str(module.get("version") or "0.0.0"),
                str(module.get("icon") or "fa-cube"),
                str(author.get("name") or "").strip() or None,
                str(author.get("email") or "").strip().lower() or None,
                1 if bool(legacy_billing.get("sale_enabled")) else 0,
                normalize_catalog_billing_type(legacy_billing.get("billing_type") or legacy_billing.get("type")),
                max(0, int(legacy_billing.get("amount_cents") or 0)) if str(legacy_billing.get("amount_cents") or "").strip() != "" else 0,
                str(legacy_billing.get("currency") or "EUR").strip().upper() or "EUR",
                legacy_channels or "direct,partner",
            ),
        )
def load_module_catalog(conn: Any | None = None, *, include_unpublished: bool = False) -> list[dict[str, Any]]:
    owns_conn = conn is None
    if owns_conn:
        conn = db()
    assert conn is not None
    try:
        sync_official_module_catalog(conn)
        if owns_conn:
            conn.commit()
        sql = """
            SELECT *
            FROM official_module_catalog
            WHERE build_visible = 1
        """
        if not include_unpublished:
            sql += " AND sale_enabled = 1"
        sql += " ORDER BY name ASC, module_slug ASC"
        rows = conn.execute(sql).fetchall()
        result: list[dict[str, Any]] = []
        for row in rows:
            item = row_to_dict(row)
            result.append(
                {
                    "slug": str(item.get("module_slug") or "").strip().lower(),
                    "name": str(item.get("name") or item.get("module_slug") or "").strip(),
                    "description": str(item.get("description") or "").strip(),
                    "version": str(item.get("module_version") or "0.0.0").strip(),
                    "icon": str(item.get("icon") or "fa-cube").strip() or "fa-cube",
                    "author": {
                        "name": str(item.get("author_name") or "").strip(),
                        "email": str(item.get("author_email") or "").strip().lower(),
                    },
                    "billing": {
                        "sale_enabled": bool(item.get("sale_enabled")),
                        "billing_type": normalize_catalog_billing_type(item.get("billing_type")),
                        "amount_cents": max(0, int(item.get("amount_cents") or 0)),
                        "currency": str(item.get("currency") or "EUR").strip().upper() or "EUR",
                        "channels": normalize_catalog_channels(item.get("sales_channels")),
                    },
                }
            )
        return result
    finally:
        if owns_conn:
            conn.close()


def selected_catalog_modules(raw_values: list[str], *, channel: str, conn: Any | None = None) -> list[dict[str, Any]]:
    requested = {str(value).strip().lower() for value in raw_values if str(value).strip()}
    available = {str(item.get("slug") or "").lower(): item for item in load_module_catalog(conn)}
    selected: list[dict[str, Any]] = []
    for slug in requested:
        item = available.get(slug)
        billing = item.get("billing", {}) if item else {}
        if not item or channel not in billing.get("channels", []):
            raise ValueError(f"Módulo no disponible para este canal: {slug}")
        selected.append(item)
    return selected


def ensure_direct_billing_account(
    conn: Any,
    stripe: Any,
    *,
    contact_email: str,
    customer_name: str,
    customer_metadata: dict[str, str],
) -> tuple[int, str]:
    email = str(contact_email or "").strip().lower()
    if email == "":
        raise StripeBillingError("Falta el email del comprador.")
    account = conn.execute(
        """
        SELECT * FROM billing_accounts
        WHERE account_type = 'direct' AND contact_email = ?
        ORDER BY id DESC
        LIMIT 1
        """,
        (email,),
    ).fetchone()
    account_data = row_to_dict(account) if account else {}
    customer_id = str(account_data.get("stripe_customer_id") or "").strip()
    if customer_id:
        return int(account_data.get("id") or 0), customer_id
    customer = stripe.Customer.create(email=email, name=customer_name, metadata=customer_metadata)
    customer_id = str(stripe_object_value(customer, "id", "") or "").strip()
    if customer_id == "":
        raise StripeBillingError("Stripe no devolvió identificador de cliente.")
    if account:
        conn.execute(
            "UPDATE billing_accounts SET stripe_customer_id = ?, contact_email = ?, status = 'active' WHERE id = ?",
            (customer_id, email, int(account_data["id"])),
        )
        return int(account_data["id"]), customer_id
    cursor = conn.execute(
        "INSERT INTO billing_accounts (account_type, contact_email, stripe_customer_id) VALUES ('direct', ?, ?)",
        (email, customer_id),
    )
    return int(cursor.lastrowid or 0), customer_id


def module_catalog_index(conn: Any | None = None, *, include_unpublished: bool = False) -> dict[str, dict[str, Any]]:
    return {str(item.get("slug") or "").strip().lower(): item for item in load_module_catalog(conn, include_unpublished=include_unpublished)}


def grantable_modules_for_channel(channel: str, conn: Any | None = None, *, include_unpublished: bool = False) -> list[dict[str, Any]]:
    return [
        item
        for item in load_module_catalog(conn, include_unpublished=include_unpublished)
        if channel in (item.get("billing", {}) or {}).get("channels", [])
    ]


def list_official_module_catalog(conn: Any) -> list[dict[str, Any]]:
    sync_official_module_catalog(conn)
    rows = conn.execute(
        """
        SELECT *
        FROM official_module_catalog
        WHERE build_visible = 1
        ORDER BY name ASC, module_slug ASC
        """
    ).fetchall()
    out: list[dict[str, Any]] = []
    for row in rows:
        item = row_to_dict(row)
        item["sales_channels_list"] = normalize_catalog_channels(item.get("sales_channels"))
        item["sale_enabled"] = bool(item.get("sale_enabled"))
        item["billing_type"] = normalize_catalog_billing_type(item.get("billing_type"))
        item["currency"] = str(item.get("currency") or "EUR").strip().upper() or "EUR"
        item["amount_cents"] = max(0, int(item.get("amount_cents") or 0))
        out.append(item)
    return out


def list_partner_module_grants(conn: Any, partner_id: int = 0) -> list[dict[str, Any]]:
    sql = """
        SELECT pmg.*, p.name AS partner_name
        FROM partner_module_grants pmg
        INNER JOIN partners p ON p.id = pmg.partner_id
    """
    params: list[Any] = []
    if partner_id > 0:
        sql += " WHERE pmg.partner_id = ?"
        params.append(partner_id)
    sql += " ORDER BY p.name ASC, pmg.module_slug ASC"
    rows = conn.execute(sql, tuple(params)).fetchall()
    catalog = module_catalog_index(conn, include_unpublished=True)
    out: list[dict[str, Any]] = []
    for row in rows:
        item = row_to_dict(row)
        module = catalog.get(str(item.get("module_slug") or "").strip().lower(), {})
        item["module_name"] = str(module.get("name") or item.get("module_slug") or "").strip()
        item["module_icon"] = str(module.get("icon") or "fa-cube").strip() or "fa-cube"
        out.append(item)
    return out


def partner_granted_module_slugs(conn: Any, partner_id: int) -> set[str]:
    if partner_id <= 0:
        return set()
    rows = conn.execute(
        "SELECT module_slug FROM partner_module_grants WHERE partner_id = ?",
        (partner_id,),
    ).fetchall()
    return {
        str(row["module_slug"] or "").strip().lower()
        for row in rows
        if str(row["module_slug"] or "").strip()
    }


def partner_grantable_modules(conn: Any, partner_id: int) -> list[dict[str, Any]]:
    granted = partner_granted_module_slugs(conn, partner_id)
    if not granted:
        return []
    available = module_catalog_index(conn)
    selected: list[dict[str, Any]] = []
    for slug in sorted(granted):
        item = available.get(slug)
        if item and "partner" in (item.get("billing", {}) or {}).get("channels", []):
            selected.append(item)
    return selected


def partner_custom_module_activity_map(conn: Any, partner_id: int, limit_per_tenant: int = 3) -> dict[str, list[dict[str, Any]]]:
    rows = conn.execute(
        """
        SELECT al.target_id, al.target_label, al.detail, al.created_at
        FROM audit_log al
        INNER JOIN tenants t ON t.slug = al.target_id
        WHERE al.action = 'partner.custom_module.deploy'
          AND al.target_type = 'tenant'
          AND t.partner_id = ?
        ORDER BY al.created_at DESC, al.id DESC
        """,
        (partner_id,),
    ).fetchall()
    out: dict[str, list[dict[str, Any]]] = {}
    for row in rows:
        tenant_slug = sanitize_slug(str(row["target_id"] or ""))
        if tenant_slug == "":
            continue
        detail = str(row["detail"] or "")
        operation = ""
        path = ""
        for part in detail.split():
            if part.startswith("operation="):
                operation = part.split("=", 1)[1].strip().lower()
            elif part.startswith("path="):
                path = part.split("=", 1)[1].strip()
        bucket = out.setdefault(tenant_slug, [])
        if len(bucket) >= max(1, int(limit_per_tenant or 3)):
            continue
        bucket.append({
            "slug": str(row["target_label"] or "").strip().lower(),
            "operation": operation or "unknown",
            "path": path,
            "created_at": str(row["created_at"] or "").strip(),
        })
    return out


def tenant_entitlement_rows(
    conn: Any,
    *,
    tenant_id: int | None = None,
    partner_id: int | None = None,
) -> list[dict[str, Any]]:
    sql = """
        SELECT
            tme.*,
            t.slug AS tenant_slug,
            t.domain AS tenant_domain,
            t.partner_id AS tenant_partner_id,
            ba.contact_email AS billing_contact_email
        FROM tenant_module_entitlements tme
        INNER JOIN tenants t ON t.id = tme.tenant_id
        LEFT JOIN billing_accounts ba ON ba.id = tme.billing_account_id
    """
    params: list[Any] = []
    filters: list[str] = []
    if tenant_id is not None:
        filters.append("tme.tenant_id = ?")
        params.append(int(tenant_id))
    if partner_id is not None:
        filters.append("t.partner_id = ?")
        params.append(int(partner_id))
    if filters:
        sql += " WHERE " + " AND ".join(filters)
    sql += " ORDER BY t.slug ASC, tme.module_slug ASC"
    rows = conn.execute(sql, tuple(params)).fetchall()
    catalog = module_catalog_index(conn, include_unpublished=True)
    out: list[dict[str, Any]] = []
    for row in rows:
        item = row_to_dict(row)
        module = catalog.get(str(item.get("module_slug") or "").strip().lower(), {})
        item["module_name"] = str(module.get("name") or item.get("module_name") or item.get("module_slug") or "").strip()
        item["module_icon"] = str(module.get("icon") or "fa-cube").strip() or "fa-cube"
        out.append(item)
    return out


def tenant_entitlement_summary_map(conn: Any, partner_id: int | None = None) -> dict[str, list[dict[str, Any]]]:
    rows = tenant_entitlement_rows(conn, partner_id=partner_id)
    grouped: dict[str, list[dict[str, Any]]] = {}
    for row in rows:
        slug = sanitize_slug(str(row.get("tenant_slug") or ""))
        if slug == "":
            continue
        grouped.setdefault(slug, []).append(row)
    return grouped


def partner_billing_snapshot(conn: Any, partner_id: int) -> dict[str, Any]:
    request_rows = conn.execute(
        """
        SELECT
            tr.id AS request_id,
            tr.slug,
            tr.domain,
            tr.admin_email,
            tr.billing_status,
            tr.next_payment_due_at,
            t.status AS tenant_status,
            ba.contact_email AS billing_contact_email,
            bs.stripe_subscription_id
        FROM tenant_requests tr
        LEFT JOIN tenants t ON t.request_id = tr.id
        LEFT JOIN billing_accounts ba ON ba.id = tr.billing_account_id
        LEFT JOIN billing_subscriptions bs ON bs.id = tr.billing_subscription_id
        WHERE tr.partner_id = ?
          AND COALESCE(tr.billing_status, '') NOT IN ('pending', 'checkout_pending', 'admin_courtesy')
        ORDER BY tr.id DESC
        """,
        (partner_id,),
    ).fetchall()
    request_ids = [int(row["request_id"] or 0) for row in request_rows if int(row["request_id"] or 0) > 0]
    line_rows = conn.execute(
        f"""
        SELECT *
        FROM tenant_request_billing_lines
        WHERE tenant_request_id IN ({",".join("?" for _ in request_ids)})
        ORDER BY tenant_request_id ASC, id ASC
        """,
        tuple(request_ids),
    ).fetchall() if request_ids else []
    lines_by_request: dict[int, list[dict[str, Any]]] = {}
    for row in line_rows:
        item = row_to_dict(row)
        lines_by_request.setdefault(int(item.get("tenant_request_id") or 0), []).append(item)

    tenant_rows: list[dict[str, Any]] = []
    total_monthly_cents = 0
    total_one_time_charged_cents = 0
    live_tenants = 0
    past_due_tenants = 0
    for raw in request_rows:
        item = row_to_dict(raw)
        request_id = int(item.get("request_id") or 0)
        line_items = lines_by_request.get(request_id, [])
        recurring_lines = [
            line for line in line_items
            if str(line.get("billing_type") or "").strip().lower() == "monthly"
            and str(line.get("status") or "").strip().lower() in {"trial", "invoice_pending", "active"}
        ]
        one_time_lines = [
            line for line in line_items
            if str(line.get("billing_type") or "").strip().lower() == "one_time"
            and str(line.get("status") or "").strip().lower() == "active"
        ]
        monthly_cents = sum(int(line.get("net_amount_cents") or 0) for line in recurring_lines)
        one_time_charged_cents = sum(int(line.get("net_amount_cents") or 0) for line in one_time_lines)
        total_monthly_cents += monthly_cents
        total_one_time_charged_cents += one_time_charged_cents
        billing_status = str(item.get("billing_status") or "").strip().lower()
        if billing_status in {"trialing", "active", "past_due", "cancelling"}:
            live_tenants += 1
        if billing_status == "past_due":
            past_due_tenants += 1
        tenant_rows.append(
            {
                **item,
                "billing_status_label": customer_billing_status_label(billing_status),
                "monthly_total_cents": monthly_cents,
                "monthly_total_label": format_cents(monthly_cents),
                "one_time_charged_cents": one_time_charged_cents,
                "one_time_charged_label": format_cents(one_time_charged_cents),
                "billing_line_count": len(line_items),
                "module_count": sum(1 for line in line_items if str(line.get("line_kind") or "") == "module"),
            }
        )
    return {
        "tenants": tenant_rows,
        "total_monthly_cents": total_monthly_cents,
        "total_monthly_label": format_cents(total_monthly_cents),
        "total_one_time_charged_cents": total_one_time_charged_cents,
        "total_one_time_charged_label": format_cents(total_one_time_charged_cents),
        "tenant_count": len(tenant_rows),
        "live_tenants": live_tenants,
        "past_due_tenants": past_due_tenants,
    }


def sync_tenant_module_entitlements(
    conn: Any,
    *,
    tenant_slug: str,
    tenant_id: int,
    actor: dict[str, Any],
    reason: str,
) -> tuple[bool, str]:
    rows = conn.execute(
        "SELECT module_slug FROM tenant_module_entitlements WHERE tenant_id = ? AND status = 'active' ORDER BY module_slug",
        (tenant_id,),
    ).fetchall()
    active_modules = [
        str(row["module_slug"] or "").strip().lower()
        for row in rows
        if str(row["module_slug"] or "").strip()
    ]
    ok, detail = replace_tenant_modules_via_deployer(STACK_ROOT, tenant_slug, active_modules)
    if ok:
        invalidate_runtime_caches("discovered_tenants", "tenant_activity")
        audit_log(
            "tenant.modules.sync",
            "tenant",
            tenant_slug,
            ",".join(active_modules),
            reason,
            actor=actor,
        )
    return ok, detail


def tenant_module_sync_unavailable_response():
    """Respuesta pública para el CRM; el diagnóstico Docker queda en Control Plane."""
    return jsonify({
        "ok": False,
        "retryable": True,
        "error": "No se ha podido activar el módulo ahora. Tu CRM sigue disponible; inténtalo de nuevo en unos minutos.",
    }), 409


def save_request_module_selection(conn: Any, request_id: int, modules: list[dict[str, Any]], role: str) -> None:
    for module in modules:
        billing = module["billing"]
        conn.execute(
            """
            INSERT INTO tenant_request_modules (
                tenant_request_id, module_slug, module_name, module_version, billing_type,
                amount_cents, currency, sales_channels, selected_by_role
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
            """,
            (
                request_id, str(module["slug"]), str(module.get("name") or module["slug"]),
                str(module.get("version") or "0.0.0"), str(billing.get("billing_type") or "one_time"),
                int(billing.get("amount_cents") or 0), str(billing.get("currency") or "EUR"),
                ",".join(billing.get("channels") or []), role,
            ),
        )


def format_cents(amount_cents: int, currency: str = "EUR") -> str:
    return f"{int(amount_cents or 0) / 100:.2f} {str(currency or 'EUR').upper()}"


def customer_billing_status_label(raw_status: Any) -> str:
    mapping = {
        "trialing": "En prueba",
        "active": "Activa",
        "past_due": "Pago pendiente",
        "cancelling": "Cancelación programada",
        "cancelled": "Cancelada",
        "admin_courtesy": "Cortesía",
        "purged": "Purgada",
    }
    return mapping.get(str(raw_status or "").strip().lower(), str(raw_status or "-").strip() or "-")


def customer_billing_type_label(raw_type: Any) -> str:
    mapping = {
        "monthly": "Mensual",
        "one_time": "Pago único",
    }
    return mapping.get(str(raw_type or "").strip().lower(), str(raw_type or "-").strip() or "-")


def billing_offer_interval_label(raw_interval: Any) -> str:
    mapping = {
        "month": "al mes",
        "monthly": "al mes",
        "year": "al año",
        "yearly": "al año",
        "one_time": "pago único",
    }
    return mapping.get(str(raw_interval or "").strip().lower(), "")


def customer_line_status_label(raw_status: Any) -> str:
    mapping = {
        "selected": "Pendiente de alta",
        "trial": "En prueba",
        "invoice_pending": "Pendiente de cobro",
        "active": "Activa",
        "cancelled": "Cancelada",
    }
    return mapping.get(str(raw_status or "").strip().lower(), str(raw_status or "-").strip() or "-")


def customer_invoice_event_label(raw_type: Any) -> str:
    mapping = {
        "invoice.paid": "Cobro realizado",
        "invoice.payment_failed": "Cobro fallido",
    }
    return mapping.get(str(raw_type or "").strip().lower(), str(raw_type or "-").strip() or "-")


def active_partner_discount_rules(conn: Any, tier: str) -> list[dict[str, Any]]:
    rows = conn.execute(
        """
        SELECT * FROM partner_discount_rules
        WHERE partner_tier = ? AND status = 'active'
        ORDER BY applies_to ASC, min_amount_cents ASC, id DESC
        """,
        (normalize_partner_tier(tier),),
    ).fetchall()
    return [row_to_dict(row) for row in rows]


def discount_for_partner_line(rules: list[dict[str, Any]], *, applies_to: str, amount_cents: int) -> tuple[dict[str, Any] | None, int]:
    """Resuelve una regla de tramo sin dejar que el descuento supere la línea."""
    for rule in rules:
        if str(rule.get("applies_to") or "") != applies_to:
            continue
        lower = rule.get("min_amount_cents")
        upper = rule.get("max_amount_cents")
        if lower is not None and amount_cents < int(lower):
            continue
        if upper is not None and amount_cents > int(upper):
            continue
        kind = str(rule.get("discount_type") or "percent")
        value = float(rule.get("discount_value") or 0)
        if kind == "fixed_cents":
            discount = int(round(value))
        else:
            discount = int(round(amount_cents * value / 100))
        return rule, max(0, min(amount_cents, discount))
    return None, 0


def partner_checkout_catalog(conn: Any, partner_id: int) -> dict[str, Any]:
    profile = get_partner_channel_profile(conn, partner_id) or {"tier": "bronze"}
    tier = normalize_partner_tier(profile.get("tier"))
    rules = active_partner_discount_rules(conn, tier)
    base_rows = conn.execute(
        """
        SELECT bo.*, bs.service_code
        FROM billing_offers bo
        INNER JOIN billing_services bs ON bs.id = bo.billing_service_id
        WHERE bo.status = 'published' AND bo.sales_channel IN ('partner', 'direct') AND bs.service_kind = 'crm_base'
        ORDER BY CASE bo.sales_channel WHEN 'partner' THEN 0 ELSE 1 END, bo.amount_cents ASC, bo.id DESC
        """
    ).fetchall()
    partner_base_rows = [row for row in base_rows if str(row_to_dict(row).get("sales_channel") or "") == "partner"]
    # Las ofertas directas ya existentes sirven de transición hasta que se publique
    # una tarifa específica para partners. Nunca se mezclan con esa tarifa específica.
    selected_base_rows = partner_base_rows or base_rows
    offers: list[dict[str, Any]] = []
    for raw in selected_base_rows:
        offer = row_to_dict(raw)
        rule, discount = discount_for_partner_line(rules, applies_to="crm_base", amount_cents=int(offer["amount_cents"]))
        offer.update({
            "discount_cents": discount,
            "net_amount_cents": int(offer["amount_cents"]) - discount,
            "discount_label": format_cents(discount, str(offer["currency"])) if discount else "Sin descuento",
            "rule_label": (f"{rule['discount_value']}% partner" if rule and rule.get("discount_type") == "percent" else (f"{format_cents(int(float(rule['discount_value'])), str(offer['currency']))} partner" if rule else "")),
        })
        offers.append(offer)
    module_offer_rows = conn.execute(
        """
        SELECT bo.*, bs.service_code
        FROM billing_offers bo
        INNER JOIN billing_services bs ON bs.id = bo.billing_service_id
        WHERE bo.status = 'published' AND bo.sales_channel = 'partner' AND bs.service_kind = 'module'
        ORDER BY bo.id DESC
        """
    ).fetchall()
    module_offers: dict[str, dict[str, Any]] = {}
    for raw in module_offer_rows:
        offer = row_to_dict(raw)
        slug = str(offer.get("service_code") or "").removeprefix("module_")
        module_offers.setdefault(slug, offer)
    modules: list[dict[str, Any]] = []
    for module in load_module_catalog(conn):
        billing = module["billing"]
        if "partner" not in billing.get("channels", []):
            continue
        slug = str(module["slug"])
        catalog_amount = int(billing.get("amount_cents") or 0)
        offer = module_offers.get(slug)
        amount = int(offer.get("amount_cents") if offer else catalog_amount)
        currency = str((offer or {}).get("currency") or billing.get("currency") or "EUR")
        rule, discount = discount_for_partner_line(rules, applies_to="module", amount_cents=amount)
        modules.append({
            "slug": slug,
            "name": str(module.get("name") or slug),
            "version": str(module.get("version") or "0.0.0"),
            "description": str(module.get("description") or ""),
            "icon": str(module.get("icon") or "fa-cube"),
            "amount_cents": amount,
            "currency": currency,
            "billing_type": str(billing.get("billing_type") or "one_time"),
            "billing_offer_id": int(offer["id"]) if offer else None,
            "stripe_price_id": str((offer or {}).get("stripe_price_id") or ""),
            "available": catalog_amount == 0 or offer is not None,
            "discount_cents": discount,
            "net_amount_cents": amount - discount,
            "discount_label": format_cents(discount, currency) if discount else "Sin descuento",
            "rule_label": (f"{rule['discount_value']}% partner" if rule and rule.get("discount_type") == "percent" else (f"{format_cents(int(float(rule['discount_value'])), currency)} partner" if rule else "")),
        })
    return {
        "tier": tier,
        "offers": offers,
        "modules": modules,
        "rules": rules,
        "base_offer_source": "partner" if partner_base_rows else ("direct_fallback" if offers else "none"),
    }


def contract_lines_for_partner_checkout(conn: Any, *, partner_id: int, offer_id: int, selected_slugs: list[str]) -> tuple[dict[str, Any], list[dict[str, Any]], str]:
    catalog = partner_checkout_catalog(conn, partner_id)
    offer = next((item for item in catalog["offers"] if int(item["id"]) == offer_id), None)
    if not offer:
        raise ValueError("La oferta CRM elegida ya no está publicada para partners.")
    modules_by_slug = {str(item["slug"]): item for item in catalog["modules"]}
    requested = {str(item).strip().lower() for item in selected_slugs if str(item).strip()}
    modules: list[dict[str, Any]] = []
    for slug in requested:
        module = modules_by_slug.get(slug)
        if not module or not module["available"]:
            raise ValueError(f"El módulo {slug} ya no está disponible para partners.")
        modules.append(module)
    return offer, modules, str(catalog["tier"])


def direct_checkout_catalog(conn: Any) -> dict[str, Any]:
    offers = [
        offer
        for offer in (
            row_to_dict(row)
            for row in conn.execute(
            """
            SELECT bo.*, bs.service_code
            FROM billing_offers bo
            INNER JOIN billing_services bs ON bs.id = bo.billing_service_id
            WHERE bo.status = 'published' AND bo.sales_channel = 'direct' AND bs.service_kind = 'crm_base'
            ORDER BY bo.amount_cents ASC, bo.id DESC
            """
        ).fetchall()
            )
        if str(offer.get("stripe_price_id") or "").strip()
    ]
    module_offers = {
        str(offer.get("service_code") or "").removeprefix("module_"): offer
        for offer in (
            row_to_dict(row)
            for row in conn.execute(
                """
                SELECT bo.*, bs.service_code
                FROM billing_offers bo
                INNER JOIN billing_services bs ON bs.id = bo.billing_service_id
                WHERE bo.status = 'published' AND bo.sales_channel = 'direct' AND bs.service_kind = 'module'
                ORDER BY bo.id DESC
                """
            ).fetchall()
        )
    }
    modules: list[dict[str, Any]] = []
    for module in load_module_catalog(conn):
        billing = module["billing"]
        if "direct" not in billing.get("channels", []):
            continue
        slug = str(module["slug"])
        catalog_amount = int(billing.get("amount_cents") or 0)
        offer = module_offers.get(slug)
        amount = int(offer.get("amount_cents") if offer else catalog_amount)
        modules.append({
            "slug": slug,
            "name": str(module.get("name") or slug),
            "version": str(module.get("version") or "0.0.0"),
            "description": str(module.get("description") or ""),
            "icon": str(module.get("icon") or "fa-cube"),
            "amount_cents": amount,
            "currency": str((offer or {}).get("currency") or billing.get("currency") or "EUR"),
            "billing_type": str(billing.get("billing_type") or "one_time"),
            "billing_offer_id": int(offer["id"]) if offer else None,
            "stripe_price_id": str((offer or {}).get("stripe_price_id") or ""),
            "available": catalog_amount == 0 or offer is not None,
        })
    return {"offers": offers, "modules": modules}


def contract_lines_for_direct_checkout(conn: Any, *, offer_id: int, selected_slugs: list[str]) -> tuple[dict[str, Any], list[dict[str, Any]]]:
    catalog = direct_checkout_catalog(conn)
    offer = next((item for item in catalog["offers"] if int(item["id"]) == offer_id), None)
    if not offer:
        raise ValueError("La oferta CRM elegida ya no está publicada.")
    modules_by_slug = {str(item["slug"]): item for item in catalog["modules"]}
    modules: list[dict[str, Any]] = []
    for slug in {str(item).strip().lower() for item in selected_slugs if str(item).strip()}:
        module = modules_by_slug.get(slug)
        if not module or not module["available"]:
            raise ValueError(f"El módulo {slug} ya no está disponible.")
        modules.append(module)
    return offer, modules


def persist_direct_contract_lines(conn: Any, request_id: int, offer: dict[str, Any], modules: list[dict[str, Any]]) -> None:
    lines = [{
        "line_kind": "crm_base", "module_slug": None, "label": offer["name"], "billing_offer_id": offer["id"],
        "stripe_price_id": offer["stripe_price_id"], "billing_type": "monthly", "currency": offer["currency"],
        "amount_cents": offer["amount_cents"],
    }]
    lines.extend({
        "line_kind": "module", "module_slug": module["slug"], "label": module["name"], "billing_offer_id": module.get("billing_offer_id"),
        "stripe_price_id": module.get("stripe_price_id") or None, "billing_type": module["billing_type"], "currency": module["currency"],
        "amount_cents": module["amount_cents"],
    } for module in modules)
    for line in lines:
        conn.execute(
            """
            INSERT INTO tenant_request_billing_lines (
                tenant_request_id, line_kind, module_slug, label, billing_offer_id, stripe_price_id, billing_type,
                currency, list_amount_cents, discount_amount_cents, net_amount_cents, status
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 0, ?, 'selected')
            """,
            (request_id, line["line_kind"], line["module_slug"], line["label"], line["billing_offer_id"], line["stripe_price_id"], line["billing_type"], line["currency"], line["amount_cents"], line["amount_cents"]),
        )


def persist_partner_contract_lines(conn: Any, request_id: int, offer: dict[str, Any], modules: list[dict[str, Any]], tier: str) -> None:
    line_specs = [
        {
            "line_kind": "crm_base", "module_slug": None, "label": offer["name"], "billing_offer_id": offer["id"],
            "stripe_price_id": offer["stripe_price_id"], "billing_type": "monthly", "currency": offer["currency"],
            "list_amount_cents": offer["amount_cents"], "discount_cents": offer["discount_cents"], "net_amount_cents": offer["net_amount_cents"],
            "rule_label": offer.get("rule_label") or "", "status": "selected",
        },
    ]
    for module in modules:
        line_specs.append({
            "line_kind": "module", "module_slug": module["slug"], "label": module["name"], "billing_offer_id": module.get("billing_offer_id"),
            "stripe_price_id": module.get("stripe_price_id") or None, "billing_type": module["billing_type"], "currency": module["currency"],
            "list_amount_cents": module["amount_cents"], "discount_cents": module["discount_cents"], "net_amount_cents": module["net_amount_cents"],
            "rule_label": module.get("rule_label") or "", "status": "selected",
        })
    rules = active_partner_discount_rules(conn, tier)
    for line in line_specs:
        applies_to = "crm_base" if line["line_kind"] == "crm_base" else "module"
        rule, _ = discount_for_partner_line(rules, applies_to=applies_to, amount_cents=int(line["list_amount_cents"]))
        conn.execute(
            """
            INSERT INTO tenant_request_billing_lines (
                tenant_request_id, line_kind, module_slug, label, billing_offer_id, stripe_price_id, billing_type,
                currency, list_amount_cents, discount_rule_id, discount_type, discount_value,
                discount_amount_cents, net_amount_cents, status
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            """,
            (
                request_id, line["line_kind"], line["module_slug"], line["label"], line["billing_offer_id"], line["stripe_price_id"], line["billing_type"],
                line["currency"], line["list_amount_cents"], int(rule["id"]) if rule else None,
                str(rule["discount_type"]) if rule else None, rule["discount_value"] if rule else None,
                line["discount_cents"], line["net_amount_cents"], line["status"],
            ),
        )


def resolve_stripe_discount_coupon(conn: Any, stripe: Any, *, discount_type: str, discount_value: float, currency: str) -> str:
    if discount_value <= 0:
        return ""
    row = conn.execute(
        "SELECT stripe_coupon_id FROM stripe_discount_coupons WHERE discount_type = ? AND discount_value = ? AND currency = ? LIMIT 1",
        (discount_type, discount_value, currency.lower()),
    ).fetchone()
    if row and str(row["stripe_coupon_id"] or "").strip():
        return str(row["stripe_coupon_id"])
    payload: dict[str, Any] = {"duration": "forever", "name": "Partner contract discount"}
    if discount_type == "fixed_cents":
        payload.update({"amount_off": int(round(discount_value)), "currency": currency.lower()})
    else:
        payload["percent_off"] = float(discount_value)
    coupon = stripe.Coupon.create(**payload)
    coupon_id = str(stripe_object_value(coupon, "id", "") or "").strip()
    if not coupon_id:
        raise StripeBillingError("Stripe no devolvió el cupón del descuento partner.")
    conn.execute(
        "INSERT INTO stripe_discount_coupons (discount_type, discount_value, currency, stripe_coupon_id) VALUES (?, ?, ?, ?)",
        (discount_type, discount_value, currency.lower(), coupon_id),
    )
    return coupon_id


def module_offer_code(module: dict[str, Any], channel: str) -> str:
    billing = module["billing"]
    version = re.sub(r"[^a-z0-9]+", "_", str(module.get("version") or "0").lower()).strip("_")
    return f"module_{module['slug']}_{channel}_{version}_{int(billing['amount_cents'])}"


def module_entitlement_code(slug: str) -> str:
    return f"module:{slug}"


def tenant_api_secret() -> str:
    configured = (os.environ.get("CP_TENANT_API_SECRET", "") or "").strip()
    if configured:
        return configured
    for candidate in (CP_DIR.parent / ".env.tools", CP_DIR.parent.parent / ".env.tools"):
        if not candidate.exists():
            continue
        for raw in candidate.read_text(encoding="utf-8").splitlines():
            if raw.strip().startswith("MODULE_STORE_SHARED_SECRET="):
                return raw.split("=", 1)[1].strip().strip('"').strip("'")
    return ""


def verify_tenant_api_signature(body_raw: bytes) -> bool:
    secret = tenant_api_secret()
    tenant_id = request.headers.get("X-CRM-ID", "").strip()
    timestamp = request.headers.get("X-CRM-TS", "").strip()
    signature = request.headers.get("X-CRM-SIGN", "").strip().lower()
    if not secret or not tenant_id or not timestamp or not signature:
        return False
    try:
        timestamp_int = int(timestamp)
    except ValueError:
        return False
    if abs(int(time.time()) - timestamp_int) > 300:
        return False
    canonical = f"{request.method}\n{request.path}\n{timestamp}\n{body_raw.decode('utf-8')}"
    expected = hmac.new(secret.encode("utf-8"), canonical.encode("utf-8"), hashlib.sha256).hexdigest()
    return hmac.compare_digest(expected, signature)


def _integration_client_key() -> bytes:
    secret = str(os.environ.get("CP_SECRET_KEY") or app.secret_key or "").strip()
    if secret == "":
        raise RuntimeError("CP_SECRET_KEY es obligatorio para proteger credenciales de integración.")
    return hashlib.sha256(b"nexgestion:tenant-integration-client:v1:" + secret.encode("utf-8")).digest()


def _encrypt_integration_client_secret(secret: str, tenant_slug: str, client_id: str) -> str:
    from cryptography.hazmat.primitives.ciphers.aead import AESGCM

    nonce = os.urandom(12)
    associated_data = f"{tenant_slug}:{client_id}".encode("utf-8")
    payload = AESGCM(_integration_client_key()).encrypt(nonce, secret.encode("utf-8"), associated_data)
    return "v1:" + base64.urlsafe_b64encode(nonce + payload).decode("ascii")


def _decrypt_integration_client_secret(ciphertext: str, tenant_slug: str, client_id: str) -> str:
    from cryptography.hazmat.primitives.ciphers.aead import AESGCM

    if not ciphertext.startswith("v1:"):
        raise RuntimeError("Formato de credencial de integración no válido.")
    raw = base64.urlsafe_b64decode(ciphertext[3:].encode("ascii"))
    if len(raw) <= 12:
        raise RuntimeError("Credencial de integración incompleta.")
    associated_data = f"{tenant_slug}:{client_id}".encode("utf-8")
    return AESGCM(_integration_client_key()).decrypt(raw[:12], raw[12:], associated_data).decode("utf-8")


def _encrypt_integration_grant_secret(secret: str, tenant_slug: str, actor_ref: str, capability: str, completion_ref: str) -> str:
    from cryptography.hazmat.primitives.ciphers.aead import AESGCM

    nonce = os.urandom(12)
    associated_data = f"grant:{tenant_slug}:{actor_ref}:{capability}:{completion_ref}".encode("utf-8")
    payload = AESGCM(_integration_client_key()).encrypt(nonce, secret.encode("utf-8"), associated_data)
    return "v1:" + base64.urlsafe_b64encode(nonce + payload).decode("ascii")


def _decrypt_integration_grant_secret(ciphertext: str, tenant_slug: str, actor_ref: str, capability: str, completion_ref: str) -> str:
    from cryptography.hazmat.primitives.ciphers.aead import AESGCM

    if not ciphertext.startswith("v1:"):
        raise RuntimeError("Formato de grant de integración no válido.")
    raw = base64.urlsafe_b64decode(ciphertext[3:].encode("ascii"))
    if len(raw) <= 12:
        raise RuntimeError("Grant de integración incompleto.")
    associated_data = f"grant:{tenant_slug}:{actor_ref}:{capability}:{completion_ref}".encode("utf-8")
    return AESGCM(_integration_client_key()).decrypt(raw[:12], raw[12:], associated_data).decode("utf-8")


def ensure_tenant_integration_client(conn: Any, tenant_slug: str) -> dict[str, str]:
    slug = sanitize_slug(tenant_slug)
    if slug == "":
        raise RuntimeError("Tenant inválido para credencial de integración.")
    row = conn.execute(
        "SELECT client_id,secret_encrypted,status FROM tenant_integration_clients WHERE tenant_slug=? LIMIT 1",
        (slug,),
    ).fetchone()
    if row and str(row["status"] or "").lower() == "active":
        client_id = str(row["client_id"] or "").strip()
        return {"client_id": client_id, "secret": _decrypt_integration_client_secret(str(row["secret_encrypted"] or ""), slug, client_id)}
    if row:
        raise RuntimeError("La credencial de integración del tenant no está activa.")
    client_id = "tic_" + secrets.token_urlsafe(24)
    secret = secrets.token_urlsafe(48)
    encrypted = _encrypt_integration_client_secret(secret, slug, client_id)
    conn.execute(
        "INSERT INTO tenant_integration_clients (tenant_slug,client_id,secret_encrypted,status) VALUES (?,?,?,'active')",
        (slug, client_id, encrypted),
    )
    conn.commit()
    return {"client_id": client_id, "secret": secret}


def verify_tenant_integration_signature(conn: Any, body_raw: bytes, tenant_slug: str) -> bool:
    client_id = request.headers.get("X-CRM-ID", "").strip()
    timestamp = request.headers.get("X-CRM-TS", "").strip()
    nonce = request.headers.get("X-CRM-NONCE", "").strip()
    signature = request.headers.get("X-CRM-SIGN", "").strip().lower()
    slug = sanitize_slug(tenant_slug)
    if not client_id or not timestamp or not nonce or not signature or not slug:
        return False
    if not re.fullmatch(r"tic_[A-Za-z0-9_-]{16,128}", client_id):
        return False
    if not re.fullmatch(r"[A-Za-z0-9_-]{16,128}", nonce):
        return False
    try:
        timestamp_int = int(timestamp)
    except ValueError:
        return False
    if abs(int(time.time()) - timestamp_int) > 300:
        return False
    row = conn.execute(
        """SELECT c.tenant_slug,c.client_id,c.secret_encrypted,c.status,t.status AS tenant_status
           FROM tenant_integration_clients c
           INNER JOIN tenants t ON t.slug=c.tenant_slug
           WHERE c.client_id=? AND c.tenant_slug=? LIMIT 1""",
        (client_id, slug),
    ).fetchone()
    if not row or str(row["status"] or "").lower() != "active" or str(row["tenant_status"] or "").lower() not in {"active", "running"}:
        return False
    try:
        secret = _decrypt_integration_client_secret(str(row["secret_encrypted"] or ""), slug, client_id)
    except Exception:
        return False
    try:
        body_text = body_raw.decode("utf-8")
    except UnicodeDecodeError:
        return False
    canonical = f"{request.method}\n{request.path}\n{timestamp}\n{nonce}\n{body_text}"
    expected = hmac.new(secret.encode("utf-8"), canonical.encode("utf-8"), hashlib.sha256).hexdigest()
    if not hmac.compare_digest(expected, signature):
        return False
    conn.execute("DELETE FROM tenant_integration_request_nonces WHERE expires_at < UTC_TIMESTAMP()")
    inserted = conn.execute(
        "INSERT IGNORE INTO tenant_integration_request_nonces (client_id,nonce,expires_at) VALUES (?,?,DATE_ADD(UTC_TIMESTAMP(), INTERVAL 5 MINUTE))",
        (client_id, nonce),
    ).rowcount
    conn.commit()
    return inserted == 1

app = Flask(__name__)
app.secret_key = os.environ.get("CP_SECRET_KEY", "dev-secret-change-me")
app.config.update(
    SESSION_COOKIE_HTTPONLY=(os.environ.get("CP_SESSION_COOKIE_HTTPONLY", "1") or "1").strip().lower() in {"1", "true", "yes", "on"},
    SESSION_COOKIE_SECURE=(os.environ.get("CP_SESSION_COOKIE_SECURE", "1") or "1").strip().lower() in {"1", "true", "yes", "on"},
    SESSION_COOKIE_SAMESITE=(os.environ.get("CP_SESSION_COOKIE_SAMESITE", "Lax") or "Lax").strip().title(),
)
DB_CONFIG = load_config()
STACK_ROOT = Path(os.environ.get("CP_STACK_ROOT", os.environ.get("CP_ROOT_DIR", str(CP_DIR.parents[0]))))
TENANT_DOMAIN_SUFFIX = (os.environ.get("CP_TENANT_DOMAIN_SUFFIX", "nexgestion.es") or "nexgestion.es").strip(". ")
RUNTIME_CACHE_LOCK = threading.Lock()
RUNTIME_CACHE: dict[str, dict[str, Any]] = {}
TENANTS_CACHE_TTL = 8.0
ACTIVITY_CACHE_TTL = 20.0
BACKGROUND_JOB_WORKER_POLL_SECONDS = 2.0
BACKGROUND_JOB_PAGE_SIZE = 15
CP_INVITATION_TTL_HOURS = max(1, int((os.environ.get("CP_INVITATION_TTL_HOURS", "72") or "72").strip() or "72"))
CP_TENANT_PROVISION_AUTO_RETRIES = max(1, int((os.environ.get("CP_TENANT_PROVISION_AUTO_RETRIES", "3") or "3").strip() or "3"))

# --- Pool de tenants en caliente -------------------------------------------
# Apagado por defecto: encenderlo es una decision explicita, no un efecto de
# actualizar el codigo. Con 0, el alta se comporta exactamente como siempre.
CP_TENANT_POOL_ENABLED = (os.environ.get("CP_TENANT_POOL_ENABLED", "0") or "0").strip().lower() in {"1", "true", "yes", "on"}
CP_TENANT_POOL_TARGET_SIZE = max(0, int((os.environ.get("CP_TENANT_POOL_TARGET_SIZE", "2") or "2").strip() or "2"))
CP_TENANT_POOL_MAX_AGE_DAYS = max(0, int((os.environ.get("CP_TENANT_POOL_MAX_AGE_DAYS", "14") or "14").strip() or "14"))
CP_TENANT_POOL_PRELOADED_MODULES = (os.environ.get("CP_TENANT_POOL_PRELOADED_MODULES", "") or "").strip()
# Un dominio de partner no se puede pre-pagar en DNS ni en certificado sin
# conocerlo de antemano, asi que por defecto solo la zona propia usa el pool.
CP_TENANT_POOL_ONLY_OWN_ZONE = (os.environ.get("CP_TENANT_POOL_ONLY_OWN_ZONE", "1") or "1").strip().lower() in {"1", "true", "yes", "on"}
# Cuantos llenados fallidos en la ultima hora bastan para parar el pool y
# esperar a que alguien lo mire, en vez de reintentar cada diez minutos.
CP_TENANT_POOL_FAILURE_BRAKE = max(1, int((os.environ.get("CP_TENANT_POOL_FAILURE_BRAKE", "3") or "3").strip() or "3"))
CP_PUBLIC_ORDER_FRAME_ANCESTORS = " ".join(
    item for item in (os.environ.get("CP_PUBLIC_ORDER_FRAME_ANCESTORS", "https://nexgestion.es https://*.nexgestion.es https://forgenex.com https://*.forgenex.com") or "").split()
    if item.startswith("https://")
)
CP_PUBLIC_ORDER_TRIAL_DAYS = max(1, int((os.environ.get("CP_PUBLIC_ORDER_TRIAL_DAYS", "14") or "14").strip() or "14"))
CP_PUBLIC_TRIAL_BLOCK_DELAY_DAYS = max(1, int((os.environ.get("CP_PUBLIC_TRIAL_BLOCK_DELAY_DAYS", "1") or "1").strip() or "1"))
CP_PUBLIC_DEMO_RETENTION_DAYS = max(1, int((os.environ.get("CP_PUBLIC_DEMO_RETENTION_DAYS", "15") or "15").strip() or "15"))
CP_PUBLIC_TRIAL_REMINDER_DAYS = max(1, int((os.environ.get("CP_PUBLIC_TRIAL_REMINDER_DAYS", "3") or "3").strip() or "3"))
CP_PUBLIC_ORDER_TURNSTILE_ENABLED = (
    os.environ.get("CP_PUBLIC_ORDER_TURNSTILE_ENABLED", "1")
    or "1"
).strip().lower() in {"1", "true", "yes", "on", "si", "sí"}
CP_PUBLIC_ORDER_HONEYPOT_FIELD = (os.environ.get("CP_PUBLIC_ORDER_HONEYPOT_FIELD", "company_website") or "company_website").strip() or "company_website"
CP_PUBLIC_ORDER_RATE_LIMIT_WINDOW_SECONDS = max(
    60,
    int((os.environ.get("CP_PUBLIC_ORDER_RATE_LIMIT_WINDOW_SECONDS", "3600") or "3600").strip() or "3600"),
)
CP_PUBLIC_ORDER_RATE_LIMIT_MAX_ATTEMPTS = max(
    1,
    int((os.environ.get("CP_PUBLIC_ORDER_RATE_LIMIT_MAX_ATTEMPTS", "5") or "5").strip() or "5"),
)
CP_CUSTOMER_ACCESS_TTL_HOURS = max(1, int((os.environ.get("CP_CUSTOMER_ACCESS_TTL_HOURS", "12") or "12").strip() or "12"))
BACKGROUND_JOB_STATUS_LABELS = {
    "queued": "creando",
    "running": "creando",
    "succeeded": "finalizado",
    "failed": "error",
}
COMMISSION_BASE_MONTHLY = float(os.environ.get("CONTROL_PLANE_TENANT_MONTHLY_VALUE", "59") or "59")
COMMISSION_RULES = {
    "gold": {"direct": 0.20, "indirect": 0.05},
    "silver": {"direct": 0.15, "indirect": 0.03},
    "bronze": {"direct": 0.10, "indirect": 0.00},
}
DEFAULT_OFFICIAL_SUPPORT_NAME = (os.environ.get("OFFICIAL_SUPERADMIN_NAME", "") or "ForgeNEX").strip()
DEFAULT_OFFICIAL_SUPPORT_EMAIL = (os.environ.get("OFFICIAL_SUPERADMIN_EMAIL", "") or "info@forgenex.com").strip()
DEFAULT_OFFICIAL_SUPPORT_PHONE = (os.environ.get("OFFICIAL_SUPERADMIN_PHONE", "") or "+34 624 816 969").strip()
CP_TURNSTILE_SITE_KEY = (
    os.environ.get("CP_TURNSTILE_SITE_KEY", "")
    or os.environ.get("CAPTCHA_SITE_KEY", "")
    or ""
).strip()
CP_TURNSTILE_SECRET_KEY = (
    os.environ.get("CP_TURNSTILE_SECRET_KEY", "")
    or os.environ.get("CAPTCHA_SECRET_KEY", "")
    or ""
).strip()
CP_LOGIN_HONEYPOT_FIELD = (os.environ.get("CP_LOGIN_HONEYPOT_FIELD", "company_website") or "company_website").strip()
CP_LOGIN_TURNSTILE_ENABLED = (
    os.environ.get("CP_LOGIN_TURNSTILE_ENABLED", "1" if CP_TURNSTILE_SITE_KEY and CP_TURNSTILE_SECRET_KEY else "0")
    or "0"
).strip().lower() in {"1", "true", "yes", "on", "si", "sí"}
CP_CUSTOMER_TURNSTILE_ENABLED = (
    os.environ.get("CP_CUSTOMER_TURNSTILE_ENABLED", "0")
    or "0"
).strip().lower() in {"1", "true", "yes", "on", "si", "sí"}
CP_PASSWORD_RESET_TTL_MINUTES = max(
    15,
    int((os.environ.get("CP_PASSWORD_RESET_TTL_MINUTES", "60") or "60").strip() or "60"),
)
BILLING_SERVICE_CODE_RE = re.compile(r"^[a-z0-9][a-z0-9_-]{1,78}$")
CP_STRIPE_PAST_DUE_GRACE_DAYS = max(1, int((os.environ.get("CP_STRIPE_PAST_DUE_GRACE_DAYS", "7") or "7").strip() or "7"))
CP_STRIPE_RETENTION_DAYS_STANDARD = max(1, int((os.environ.get("CP_STRIPE_RETENTION_DAYS_STANDARD", "30") or "30").strip() or "30"))
CP_STRIPE_RETENTION_DAYS_FISCAL = max(1, int((os.environ.get("CP_STRIPE_RETENTION_DAYS_FISCAL", "90") or "90").strip() or "90"))
CP_STRIPE_RETENTION_SWEEP_SECONDS = max(60, int((os.environ.get("CP_STRIPE_RETENTION_SWEEP_SECONDS", "3600") or "3600").strip() or "3600"))
CP_PRIVATE_BILLING_GRACE_DAYS = max(1, int((os.environ.get("CP_PRIVATE_BILLING_GRACE_DAYS", "15") or "15").strip() or "15"))
CP_PRIVATE_BILLING_REMINDER_HOURS = max(1, int((os.environ.get("CP_PRIVATE_BILLING_REMINDER_HOURS", "6") or "6").strip() or "6"))
CP_PRIVATE_BILLING_LINK_TTL_HOURS = max(1, min(23, int((os.environ.get("CP_PRIVATE_BILLING_LINK_TTL_HOURS", "23") or "23").strip() or "23")))
RETENTION_SWEEP_LOCK = threading.Lock()
RETENTION_LAST_SWEEP_AT = 0.0
DEMO_MAINTENANCE_LOCK = threading.Lock()
DEMO_MAINTENANCE_LAST_SWEEP_AT = 0.0
DEMO_MAINTENANCE_INTERVAL_SECONDS = 300

TENANT_POOL_SWEEP_LOCK = threading.Lock()
TENANT_POOL_LAST_SWEEP_AT = 0.0
TENANT_POOL_SWEEP_INTERVAL_SECONDS = 600


def db():
    return connect(DB_CONFIG)


@app.before_request
def start_request_timing() -> None:
    g.control_plane_started_at = time.perf_counter()


@app.after_request
def protect_public_order_embedding(response: Response) -> Response:
    if request.path.startswith("/order"):
        response.headers["Content-Security-Policy"] = f"frame-ancestors 'self' {CP_PUBLIC_ORDER_FRAME_ANCESTORS}".strip()
        response.headers.pop("X-Frame-Options", None)
    started_at = getattr(g, "control_plane_started_at", None)
    if started_at is not None:
        elapsed_ms = max(0.0, (time.perf_counter() - float(started_at)) * 1000.0)
        response.headers["Server-Timing"] = f"app;dur={elapsed_ms:.1f}"
    if request.endpoint == "static":
        response.headers["Cache-Control"] = "public, max-age=31536000, immutable"
    return response


def normalize_billing_channel(raw: str) -> str:
    value = str(raw or "").strip().lower()
    if value not in {"partner", "direct"}:
        raise ValueError("Canal comercial inválido.")
    return value


def normalize_billing_service_kind(raw: str) -> str:
    value = str(raw or "").strip().lower()
    if value not in {"crm_base", "module"}:
        raise ValueError("Tipo de servicio inválido.")
    return value


def normalize_billing_code(raw: str, label: str) -> str:
    value = str(raw or "").strip().lower()
    if not BILLING_SERVICE_CODE_RE.fullmatch(value):
        raise ValueError(f"{label} debe usar minúsculas, números, guiones o guiones bajos.")
    return value


def list_billing_offers(conn: Any) -> list[dict[str, Any]]:
    rows = conn.execute(
        """
        SELECT bo.*, bs.service_code, bs.service_kind, bs.stripe_product_id
        FROM billing_offers bo
        INNER JOIN billing_services bs ON bs.id = bo.billing_service_id
        ORDER BY bo.created_at DESC, bo.id DESC
        """
    ).fetchall()
    return [row_to_dict(row) for row in rows]


def _cache_get(key: str, ttl_seconds: float) -> Any | None:
    now = time.time()
    with RUNTIME_CACHE_LOCK:
        entry = RUNTIME_CACHE.get(key)
        if not entry:
            return None
        if now - float(entry.get("ts", 0.0) or 0.0) > ttl_seconds:
            RUNTIME_CACHE.pop(key, None)
            return None
        return entry.get("value")


def _cache_set(key: str, value: Any) -> Any:
    with RUNTIME_CACHE_LOCK:
        RUNTIME_CACHE[key] = {"ts": time.time(), "value": value}
    return value


def invalidate_runtime_caches(*keys: str) -> None:
    targets = list(keys) if keys else list(RUNTIME_CACHE.keys())
    with RUNTIME_CACHE_LOCK:
        for key in targets:
            RUNTIME_CACHE.pop(key, None)


def get_cached_discovered_tenants() -> list[dict[str, Any]]:
    cached = _cache_get("discovered_tenants", TENANTS_CACHE_TTL)
    if cached is not None:
        return cached
    return _cache_set("discovered_tenants", discover_tenants(STACK_ROOT))


def get_cached_tenant_activity(tenants: list[dict[str, Any]] | None = None) -> list[dict[str, Any]]:
    # `tenants` solo evita redescubrirlos si el caller ya los tiene a mano
    # (ver admin_dashboard); la cache de ACTIVITY_CACHE_TTL debe consultarse
    # siempre primero, si no cada visita a la pestaña Actividad recalcula
    # todo desde cero pese a tener una TTL definida para evitarlo.
    cached = _cache_get("tenant_activity", ACTIVITY_CACHE_TTL)
    if cached is not None:
        return cached
    if tenants is None:
        tenants = get_cached_discovered_tenants()
    return _cache_set("tenant_activity", tenant_activity_snapshot(STACK_ROOT, tenants))


def normalize_role(raw_role: Any) -> str:
    role = str(raw_role or "").strip().lower()
    if role == "admin":
        return "superadmin"
    if role in {"superadmin", "admin_global", "partner"}:
        return role
    return role or "partner"


def normalize_admin_account_type(raw_type: Any) -> str:
    account_type = str(raw_type or "").strip().lower()
    if account_type in {"customer", "partner", "admin"}:
        return account_type
    return "all"


def admin_account_capability(role: Any) -> str:
    normalized = normalize_role(role)
    if normalized in {"superadmin", "admin_global"}:
        return "admin"
    if normalized == "customer":
        return "customer"
    return "partner"


def normalize_partner_tier(raw_tier: Any) -> str:
    tier = str(raw_tier or "").strip().lower()
    if tier in {"gold", "silver", "bronze"}:
        return tier
    return "bronze"


def partner_tier_rank(raw_tier: Any) -> int:
    tier = normalize_partner_tier(raw_tier)
    return {"gold": 3, "silver": 2, "bronze": 1}[tier]


def can_parent_tier_manage(parent_tier: Any, child_tier: Any) -> bool:
    return partner_tier_rank(parent_tier) > partner_tier_rank(child_tier)


def normalize_phone(raw_phone: Any) -> str:
    return str(raw_phone or "").strip()[:60]


def commission_policy_for_tier(raw_tier: Any) -> dict[str, float]:
    tier = normalize_partner_tier(raw_tier)
    return COMMISSION_RULES.get(tier, COMMISSION_RULES["bronze"])


def format_money(value: float) -> str:
    return f"{value:.2f} EUR"


def normalize_period_month(raw: Any) -> str:
    value = str(raw or "").strip()
    if len(value) == 7 and value[4] == "-" and value[:4].isdigit() and value[5:7].isdigit():
        month = int(value[5:7])
        if 1 <= month <= 12:
            return value
    return datetime.now(timezone.utc).strftime("%Y-%m")


def previous_period_month() -> str:
    now = datetime.now(timezone.utc)
    first_of_month = datetime(now.year, now.month, 1)
    previous = first_of_month - timedelta(days=1)
    return previous.strftime("%Y-%m")


def has_admin_access(user: dict[str, Any] | None) -> bool:
    return normalize_role((user or {}).get("role")) in {"superadmin", "admin_global"}


def user_has_role(conn: Any, user: dict[str, Any], role: str) -> bool:
    normalized = str(role or "").strip().lower()
    if normalize_role(user.get("role")) == normalized:
        return True
    try:
        row = conn.execute(
            "SELECT 1 FROM control_plane_user_roles WHERE user_id = ? AND role = ? LIMIT 1",
            (int(user.get("id") or 0), normalized),
        ).fetchone()
        return row is not None
    except Exception:
        return False


def user_can_use_customer_account(conn: Any, user: dict[str, Any]) -> bool:
    """Allow an active panel identity to buy and own direct CRM tenants itself."""
    if normalize_role(user.get("role")) in {"customer", "partner", "admin_global", "superadmin"}:
        return True
    return user_has_role(conn, user, "customer")


def is_superadmin(user: dict[str, Any] | None) -> bool:
    return normalize_role((user or {}).get("role")) == "superadmin"


def control_plane_public_url() -> str:
    domain = (os.environ.get("CP_DOMAIN", "") or os.environ.get("CP_DEFAULT_DOMAIN", "") or "").strip()
    if domain:
        return f"https://{domain}"
    host = (os.environ.get("CP_HOST", "127.0.0.1") or "127.0.0.1").strip()
    port = (os.environ.get("CP_PORT", "5099") or "5099").strip()
    return f"http://{host}:{port}"


def google_login_config() -> dict[str, str]:
    client_id = (os.environ.get("CP_GOOGLE_CLIENT_ID", "") or "").strip()
    client_secret = (os.environ.get("CP_GOOGLE_CLIENT_SECRET", "") or "").strip()
    redirect_uri = (os.environ.get("CP_GOOGLE_REDIRECT_URI", "") or f"{control_plane_public_url()}/auth/google/callback").strip()
    return {"client_id": client_id, "client_secret": client_secret, "redirect_uri": redirect_uri}


GOOGLE_CALENDAR_APP_CREATED_SCOPE = "https://www.googleapis.com/auth/calendar.app.created"


def google_integration_config() -> dict[str, str]:
    client_id = (os.environ.get("CP_GOOGLE_INTEGRATION_CLIENT_ID", "") or "").strip()
    client_secret = (os.environ.get("CP_GOOGLE_INTEGRATION_CLIENT_SECRET", "") or "").strip()
    redirect_uri = (
        os.environ.get("CP_GOOGLE_INTEGRATION_REDIRECT_URI", "")
        or f"{control_plane_public_url()}/auth/google/integrations/callback"
    ).strip()
    return {"client_id": client_id, "client_secret": client_secret, "redirect_uri": redirect_uri}


def google_integration_return_url(conn: Any, tenant_slug: str, completion_ref: str) -> str:
    slug = sanitize_slug(tenant_slug)
    if not re.fullmatch(r"[A-Za-z0-9_-]{32,128}", completion_ref):
        return ""
    tenant = conn.execute("SELECT domain,status FROM tenants WHERE slug=? LIMIT 1", (slug,)).fetchone()
    if not tenant or str(tenant["status"] or "").lower() not in {"active", "running"}:
        return ""
    domain = str(tenant["domain"] or "").strip().lower()
    if not re.fullmatch(r"[a-z0-9](?:[a-z0-9.-]{0,251}[a-z0-9])?", domain):
        return ""
    return f"https://{domain}/google_auth.php?{urlencode({'action': 'integration_complete', 'completion': completion_ref})}"


def valid_google_login_return_url(conn: Any, tenant_slug: str, audience: str, raw_url: str) -> bool:
    if audience not in {"staff", "client", "staff_link"}:
        return False
    tenant = conn.execute("SELECT domain, status FROM tenants WHERE slug = ? LIMIT 1", (tenant_slug,)).fetchone()
    if not tenant or str(tenant["status"] or "").lower() not in {"active", "running"}:
        return False
    parsed = urlparse(raw_url)
    if parsed.scheme != "https" or parsed.hostname != str(tenant["domain"] or "").lower() or not parsed.path.endswith("/google_auth.php"):
        return False
    query = parse_qs(parsed.query)
    return query.get("action") == ["complete"] and query.get("audience") == [audience] and bool(query.get("intent", [""])[0])


def google_oauth_flow(state: str, code_verifier: str = ""):
    config = google_login_config()
    if not config["client_id"] or not config["client_secret"] or not config["redirect_uri"]:
        raise RuntimeError("Google OAuth no está configurado en el Panel.")
    try:
        from google_auth_oauthlib.flow import Flow
    except ImportError as exc:
        raise RuntimeError("Faltan dependencias Google OAuth en el Panel.") from exc
    flow = Flow.from_client_config({"web": {"client_id": config["client_id"], "client_secret": config["client_secret"], "auth_uri": "https://accounts.google.com/o/oauth2/auth", "token_uri": "https://oauth2.googleapis.com/token", "redirect_uris": [config["redirect_uri"]]}}, scopes=["openid", "email", "profile"], state=state)
    flow.redirect_uri = config["redirect_uri"]
    if code_verifier:
        flow.code_verifier = code_verifier
    return flow


def google_integration_oauth_flow(state: str, code_verifier: str = ""):
    config = google_integration_config()
    if not config["client_id"] or not config["client_secret"] or not config["redirect_uri"]:
        raise RuntimeError("Google OAuth de integraciones no está configurado en el Panel.")
    try:
        from google_auth_oauthlib.flow import Flow
    except ImportError as exc:
        raise RuntimeError("Faltan dependencias Google OAuth en el Panel.") from exc
    flow = Flow.from_client_config(
        {"web": {"client_id": config["client_id"], "client_secret": config["client_secret"], "auth_uri": "https://accounts.google.com/o/oauth2/auth", "token_uri": "https://oauth2.googleapis.com/token", "redirect_uris": [config["redirect_uri"]]}},
        scopes=["openid", GOOGLE_CALENDAR_APP_CREATED_SCOPE],
        state=state,
    )
    flow.redirect_uri = config["redirect_uri"]
    if code_verifier:
        flow.code_verifier = code_verifier
    return flow


def verified_google_identity(flow: Any, code: str) -> dict[str, str] | None:
    # Google may return the OIDC profile/email scopes as their equivalent
    # userinfo URLs. We verify the ID token itself below and do not derive any
    # authorization from these aliases, so avoid an equality-only rejection.
    flow.oauth2session.scope = None
    flow.fetch_token(code=code)
    token = str((flow.credentials.id_token or "")).strip()
    if token == "":
        return None
    try:
        from google.oauth2 import id_token
        from google.auth.transport.requests import Request as GoogleRequest
        claims = id_token.verify_oauth2_token(token, GoogleRequest(), google_login_config()["client_id"])
    except Exception:
        return None
    subject = str(claims.get("sub") or "").strip()
    email = str(claims.get("email") or "").strip().lower()
    if subject == "" or not bool(claims.get("email_verified")) or "@" not in email:
        return None
    return {"sub": subject, "email": email, "name": str(claims.get("name") or "").strip()[:255]}


def verified_google_integration_grant(flow: Any, code: str) -> dict[str, str] | None:
    try:
        flow.oauth2session.scope = None
        flow.fetch_token(code=code)
        credentials = flow.credentials
        refresh_token = str(credentials.refresh_token or "").strip()
        id_token_value = str(credentials.id_token or "").strip()
        if refresh_token == "" or id_token_value == "":
            return None
        from google.oauth2 import id_token
        from google.auth.transport.requests import Request as GoogleRequest

        claims = id_token.verify_oauth2_token(id_token_value, GoogleRequest(), google_integration_config()["client_id"])
    except Exception:
        return None
    subject = str(claims.get("sub") or "").strip()
    granted_scopes = {str(scope).strip() for scope in (credentials.scopes or []) if str(scope).strip()}
    if subject == "" or GOOGLE_CALENDAR_APP_CREATED_SCOPE not in granted_scopes:
        return None
    return {"subject": subject, "refresh_token": refresh_token, "scopes": " ".join(sorted(granted_scopes))}


def official_contact_for_actor(user: dict[str, Any], conn: Any | None = None) -> dict[str, str]:
    role = normalize_role(user.get("role"))
    if role == "partner":
        partner_id = int(user.get("partner_id") or 0)
        partner = None
        if conn is not None and partner_id > 0:
            partner = conn.execute(
                "SELECT name, contact_name, contact_email, mobile_phone FROM partners WHERE id = ? LIMIT 1",
                (partner_id,),
            ).fetchone()
        partner_row = row_to_dict(partner) if partner else {}
        partner_name = str(partner_row.get("contact_name") or partner_row.get("name") or user.get("email") or "Partner oficial").strip()
        partner_email = str(partner_row.get("contact_email") or user.get("email") or "").strip().lower()
        partner_phone = normalize_phone(partner_row.get("mobile_phone") or "")
        return {
            "name": partner_name,
            "email": partner_email,
            "phone": partner_phone,
            "label": "Partner oficial",
        }
    return {
        "name": DEFAULT_OFFICIAL_SUPPORT_NAME,
        "email": DEFAULT_OFFICIAL_SUPPORT_EMAIL,
        "phone": DEFAULT_OFFICIAL_SUPPORT_PHONE,
        "label": "Equipo oficial",
    }


def control_plane_client_ip() -> str:
    remote_addr = (request.remote_addr or "").strip()
    trusted_raw = os.environ.get("CP_TRUSTED_PROXY_IPS", "127.0.0.1,::1") or "127.0.0.1,::1"
    trusted_proxies = {value.strip() for value in trusted_raw.split(",") if value.strip()}
    if remote_addr in trusted_proxies:
        forwarded = (request.headers.get("CF-Connecting-IP") or request.headers.get("X-Forwarded-For") or "").strip()
        if forwarded:
            return forwarded.split(",", 1)[0].strip()[:64]
    return remote_addr[:64]


def control_plane_turnstile_enabled() -> bool:
    return CP_LOGIN_TURNSTILE_ENABLED and CP_TURNSTILE_SITE_KEY != "" and CP_TURNSTILE_SECRET_KEY != ""


def customer_turnstile_enabled() -> bool:
    return CP_CUSTOMER_TURNSTILE_ENABLED and CP_TURNSTILE_SITE_KEY != "" and CP_TURNSTILE_SECRET_KEY != ""


def public_order_turnstile_enabled() -> bool:
    return CP_PUBLIC_ORDER_TURNSTILE_ENABLED and CP_TURNSTILE_SITE_KEY != "" and CP_TURNSTILE_SECRET_KEY != ""


def verify_control_plane_turnstile(token: str, remote_ip: str = "", *, required: bool = False) -> tuple[bool, str]:
    if not required and not (control_plane_turnstile_enabled() or customer_turnstile_enabled()):
        return True, "disabled"
    if CP_TURNSTILE_SECRET_KEY == "":
        return False, "La verificación de seguridad no está configurada."
    token = str(token or "").strip()
    if token == "":
        return False, "Completa la verificación de seguridad."
    payload = urlencode(
        {
            "secret": CP_TURNSTILE_SECRET_KEY,
            "response": token,
            "remoteip": str(remote_ip or "").strip(),
        }
    ).encode("utf-8")
    req = Request(
        "https://challenges.cloudflare.com/turnstile/v0/siteverify",
        data=payload,
        headers={"Content-Type": "application/x-www-form-urlencoded"},
        method="POST",
    )
    try:
        with urlopen(req, timeout=15) as resp:
            raw = resp.read().decode("utf-8")
        parsed = json.loads(raw)
    except Exception:
        return False, "No se pudo validar la verificación de seguridad."
    if bool(parsed.get("success")):
        return True, "ok"
    errors = parsed.get("error-codes", [])
    if isinstance(errors, list) and errors:
        return False, "Verificación de seguridad rechazada."
    return False, "No se pudo validar la verificación de seguridad."


def consume_public_order_rate_limit(conn: Any, remote_ip: str = "") -> tuple[bool, int]:
    now = now_utc_iso()
    cutoff = (utc_now() - timedelta(seconds=CP_PUBLIC_ORDER_RATE_LIMIT_WINDOW_SECONDS)).strftime("%Y-%m-%d %H:%M:%S")
    source = str(remote_ip or "unknown").strip().lower() or "unknown"
    rate_key = hashlib.sha256(f"public-order:{source}".encode("utf-8")).hexdigest()
    conn.execute(
        """
        INSERT INTO public_order_rate_limits (rate_key, window_started_at, attempts, updated_at)
        VALUES (?, ?, 1, ?)
        ON DUPLICATE KEY UPDATE
            attempts = IF(window_started_at < ?, 1, attempts + 1),
            window_started_at = IF(window_started_at < ?, ?, window_started_at),
            updated_at = ?
        """,
        (rate_key, now, now, cutoff, cutoff, now, now),
    )
    row = conn.execute(
        "SELECT attempts FROM public_order_rate_limits WHERE rate_key = ? LIMIT 1",
        (rate_key,),
    ).fetchone()
    conn.commit()
    attempts = int((row["attempts"] if row and "attempts" in row.keys() else 0) or 0)
    if attempts == 1:
        conn.execute("DELETE FROM public_order_rate_limits WHERE updated_at < ?", (cutoff,))
        conn.commit()
    return attempts <= CP_PUBLIC_ORDER_RATE_LIMIT_MAX_ATTEMPTS, attempts


def control_plane_csrf_token() -> str:
    current = str(session.get("cp_csrf_token") or "").strip()
    if current == "":
        current = secrets.token_urlsafe(32)
        session["cp_csrf_token"] = current
    return current


def control_plane_csrf_valid(raw_token: str) -> bool:
    expected = str(session.get("cp_csrf_token") or "").strip()
    provided = str(raw_token or "").strip()
    return expected != "" and provided != "" and hmac.compare_digest(expected, provided)


@app.context_processor
def inject_control_plane_template_globals() -> dict[str, Any]:
    user_id = int(session.get("uid") or 0)
    if user_id > 0 and "google_linked_email" not in session:
        session["google_linked_email"] = control_plane_google_linked_email(user_id)
    return {
        "csrf_token": control_plane_csrf_token(),
        "google_linked_email": str(session.get("google_linked_email") or "") if user_id > 0 else "",
        "control_plane_asset_version": CONTROL_PLANE_ASSET_VERSION,
    }


CSRF_PROTECTED_MUTATION_ENDPOINTS = {
    "logout",
    "delete_partner",
    "reset_partner_password",
    "delete_request",
    "delete_all_requests",
    "approve_request",
    "reject_request",
    "tenant_admin_action",
    "tenant_admin_approval",
    "tenant_admin_purge",
    "admin_purge_demo",
    "admin_retry_demo_cleanup",
    "admin_mark_commission_paid",
    "toggle_user_status",
    "reset_user_password",
    "sync_module_billing_catalog",
    "update_official_module_catalog_entry",
    "create_billing_offer",
    "create_partner_discount_rule",
    "archive_partner_discount_rule",
    "archive_billing_offer",
    "admin_create_private_billing_offer",
    "admin_resend_private_billing_offer",
    "admin_cancel_tenant_billing",
    "admin_update_tenants",
    "admin_support_update_domain",
    "admin_support_rotate_db_password",
    "admin_support_backup",
    "admin_support_restore",
    "admin_create_user_account",
    "create_global_admin",
    "admin_retry_request_provision",
    "admin_release_request_slug",
    "admin_create_direct_invitation",
    "admin_regenerate_invitation_link",
    "admin_partner_module_grant_upsert",
    "admin_partner_module_grant_delete",
    "create_partner",
    "admin_assign_tenant_partner",
    "admin_grant_tenant_module",
    "admin_revoke_tenant_module",
    "admin_generate_commissions",
    "admin_create_demo",
    "admin_create_tenant",
    "partner_revoke_invitation",
    "partner_resend_invitation",
    "partner_create_invitation",
    "partner_create_demo",
    "partner_purge_demo",
    "partner_retry_demo_cleanup",
    "partner_regenerate_demo_password",
    "partner_request_tenant_password_reset",
    "partner_request_cancel",
    "partner_grant_tenant_module",
    "partner_revoke_tenant_module",
    "partner_upload_custom_module",
    "partner_tenant_order_checkout",
    "partner_request_checkout",
    "customer_request_checkout",
    "customer_retry_request_provision",
    "customer_update_profile",
    "new_request",
}


@app.before_request
def protect_control_plane_mutations_from_csrf() -> None:
    if request.endpoint not in CSRF_PROTECTED_MUTATION_ENDPOINTS:
        return
    if not control_plane_csrf_valid(request.form.get("_csrf", "")):
        abort(400, "Token de seguridad inválido.")


def audit_log(
    action: str,
    target_type: str,
    target_id: str = "",
    target_label: str = "",
    detail: str = "",
    actor: dict[str, Any] | None = None,
) -> None:
    conn = db()
    try:
        conn.execute(
            """
            INSERT INTO audit_log (actor_user_id, actor_email, action, target_type, target_id, target_label, detail)
            VALUES (?, ?, ?, ?, ?, ?, ?)
            """,
            (
                (actor or {}).get("id"),
                str((actor or {}).get("email") or "") or None,
                action[:120],
                target_type[:80],
                (target_id or "")[:190] or None,
                (target_label or "")[:255] or None,
                (detail or "")[:2000] or None,
            ),
        )
        conn.commit()
    finally:
        conn.close()


def me() -> dict[str, Any] | None:
    uid = session.get("uid")
    if not uid:
        return None
    conn = db()
    row = conn.execute("SELECT * FROM users WHERE id = ?", (uid,)).fetchone()
    conn.close()
    if not row:
        return None
    user = dict(row)
    user["role"] = normalize_role(user.get("role"))
    return user


def control_plane_google_linked_email(user_id: int) -> str:
    if user_id <= 0:
        return ""
    conn = db()
    try:
        row = conn.execute(
            "SELECT email_snapshot FROM control_plane_external_identities WHERE provider='google' AND user_id=? LIMIT 1",
            (user_id,),
        ).fetchone()
        return str(row["email_snapshot"] or "").strip().lower() if row else ""
    except Exception:
        # Mantiene el panel disponible durante un despliegue aún sin migración.
        return ""
    finally:
        conn.close()


def customer_me() -> dict[str, Any] | None:
    raw = session.get("customer_access")
    if not isinstance(raw, dict):
        return None
    expires_at = parse_utc_iso(str(raw.get("expires_at") or ""))
    if expires_at is None or expires_at <= utc_now():
        session.pop("customer_access", None)
        return None
    return {
        "tenant_id": int(raw.get("tenant_id") or 0),
        "tenant_request_id": int(raw.get("tenant_request_id") or 0),
        "tenant_slug": sanitize_slug(str(raw.get("tenant_slug") or "")),
        "access_email": str(raw.get("access_email") or "").strip().lower(),
        "expires_at": str(raw.get("expires_at") or "").strip(),
    }


def require_auth() -> dict[str, Any]:
    user = me()
    if not user:
        abort(401)
    if not bool(int(user.get("is_active", 1) or 0)):
        session.clear()
        abort(403)
    return user


def customer_account_user_or_login() -> dict[str, Any] | None:
    """Return the authenticated panel user or retain the customer account return."""
    user = me()
    if not user:
        # The mobile app deliberately opens /account in the system browser.  A
        # missing browser session is normal there, not an API authentication
        # failure, so retain only this fixed internal return path.
        session["cp_login_return_path"] = "/account"
        return None
    if not bool(int(user.get("is_active", 1) or 0)):
        session.clear()
        abort(403)
    return user


def control_plane_login_return_url() -> str:
    """Consume the only customer-facing post-login return allowed by the panel."""
    return_path = session.pop("cp_login_return_path", "")
    if return_path == "/account/assisted-claim":
        return url_for("customer_assisted_claim")
    if return_path == "/account/onboarding":
        return url_for("customer_onboarding")
    if return_path == "/account":
        return url_for("customer_account")
    return url_for("home")


def require_customer_access() -> dict[str, Any]:
    customer = customer_me()
    if not customer:
        abort(401)
    return customer


def require_admin_access() -> dict[str, Any]:
    user = require_auth()
    if not has_admin_access(user):
        abort(403)
    return user


def require_superadmin() -> dict[str, Any]:
    user = require_auth()
    if not is_superadmin(user):
        abort(403)
    return user


def parse_env_file(path: Path) -> dict[str, str]:
    out: dict[str, str] = {}
    if not path.exists():
        return out
    for raw in path.read_text(encoding="utf-8").splitlines():
        line = raw.strip()
        if line == "" or line.startswith("#") or "=" not in line:
            continue
        k, v = line.split("=", 1)
        out[k.strip()] = v.strip().strip('"').strip("'")
    return out


def now_utc_iso() -> str:
    return datetime.now(timezone.utc).strftime("%Y-%m-%d %H:%M:%S")


def utc_now() -> datetime:
    return datetime.now(timezone.utc).replace(tzinfo=None)


def next_payment_iso(days: int = 30) -> str:
    return (datetime.now(timezone.utc) + timedelta(days=days)).strftime("%Y-%m-%d %H:%M:%S")


def future_utc_iso(hours: int = 48) -> str:
    return (utc_now() + timedelta(hours=hours)).strftime("%Y-%m-%d %H:%M:%S")


def customer_access_expires_at_iso() -> str:
    return future_utc_iso(CP_CUSTOMER_ACCESS_TTL_HOURS)


def invitation_expires_at_iso() -> str:
    return future_utc_iso(CP_INVITATION_TTL_HOURS)


def parse_utc_iso(raw: str) -> datetime | None:
    value = (raw or "").strip()
    if value == "":
        return None
    for fmt in ("%Y-%m-%d %H:%M:%S", "%Y-%m-%d %H:%M:%S.%f"):
        try:
            return datetime.strptime(value, fmt)
        except ValueError:
            continue
    return None


def stripe_timestamp_to_iso(raw: Any) -> str:
    try:
        timestamp = int(raw)
    except (TypeError, ValueError):
        return ""
    if timestamp <= 0:
        return ""
    return datetime.fromtimestamp(timestamp, timezone.utc).strftime("%Y-%m-%d %H:%M:%S")


def billing_cycle_end_iso_from_event(event_data: Any) -> str:
    lines = stripe_object_value(event_data, "lines", {}) or {}
    line_items = stripe_object_value(lines, "data", []) or []
    period_ends: list[int] = []
    for line in line_items:
        period = stripe_object_value(line, "period", {}) or {}
        try:
            period_end = int(stripe_object_value(period, "end", 0) or 0)
        except (TypeError, ValueError):
            period_end = 0
        if period_end > 0:
            period_ends.append(period_end)
    if period_ends:
        return stripe_timestamp_to_iso(max(period_ends))
    for key in ("current_period_end", "period_end"):
        resolved = stripe_timestamp_to_iso(stripe_object_value(event_data, key, 0))
        if resolved:
            return resolved
    return ""


def should_attach_trial_module_items(invoice_status: str, billing_reason: str) -> bool:
    return invoice_status == "draft" and billing_reason == "subscription_cycle"


def internal_billing_status_from_subscription_update(event_data: Any) -> str:
    if bool(stripe_object_value(event_data, "cancel_at_period_end", False)):
        return "cancelling"
    stripe_status = str(stripe_object_value(event_data, "status", "") or "").strip().lower()
    if stripe_status in {"trialing", "active", "past_due", "cancelled"}:
        return stripe_status
    if stripe_status in {"unpaid", "incomplete", "incomplete_expired"}:
        return "past_due"
    return "active"


def sha256_hex(raw: str) -> str:
    return hashlib.sha256((raw or "").encode("utf-8")).hexdigest()


def remaining_label(expires_at: str) -> str:
    dt = parse_utc_iso(expires_at)
    if dt is None:
        return "-"
    seconds = int((dt - utc_now()).total_seconds())
    if seconds <= 0:
        return "expirada"
    hours = seconds // 3600
    minutes = (seconds % 3600) // 60
    if hours >= 24:
        days = hours // 24
        rem_hours = hours % 24
        return f"{days}d {rem_hours}h"
    return f"{hours}h {minutes}m"


def set_notice(message: str, meta: dict[str, Any] | None = None) -> None:
    session["_cp_notice"] = {
        "message": (message or "").strip()[:2000],
        "meta": meta or {},
    }


def pop_notice_payload() -> dict[str, Any]:
    raw = session.pop("_cp_notice", None)
    if isinstance(raw, dict):
        return {
            "message": str(raw.get("message") or "").strip(),
            "meta": raw.get("meta") if isinstance(raw.get("meta"), dict) else {},
        }
    return {"message": str(raw or "").strip(), "meta": {}}


def pop_notice() -> str:
    return str(pop_notice_payload().get("message") or "").strip()


def row_to_dict(row: Any) -> dict[str, Any]:
    if row is None:
        return {}
    if isinstance(row, dict):
        return row
    try:
        return dict(row)
    except Exception:
        return {}


def safe_int(value: Any, default: int = 0) -> int:
    try:
        return int(str(value or default).strip() or default)
    except (TypeError, ValueError):
        return default


def parse_percent_value(value: Any) -> float | None:
    raw = str(value or "").strip().replace("%", "").replace(",", ".")
    if raw == "":
        return None
    try:
        return round(float(raw), 2)
    except ValueError:
        return None


def bytes_label(total: int | float | None) -> str:
    if total is None:
        return "-"
    value = float(total)
    for unit in ["B", "KB", "MB", "GB", "TB"]:
        if abs(value) < 1024 or unit == "TB":
            return f"{value:.1f} {unit}" if unit != "B" else f"{int(value)} B"
        value /= 1024
    return "-"


def parse_proc_meminfo() -> dict[str, Any]:
    path = Path("/proc/meminfo")
    if not path.exists():
        return {"available": False, "total_bytes": None, "available_bytes": None, "used_percent": None}
    values: dict[str, int] = {}
    for raw in path.read_text(encoding="utf-8", errors="ignore").splitlines():
        if ":" not in raw:
            continue
        key, rest = raw.split(":", 1)
        parts = rest.strip().split()
        if not parts:
            continue
        try:
            values[key] = int(parts[0]) * 1024
        except ValueError:
            continue
    total = values.get("MemTotal")
    available = values.get("MemAvailable")
    used_percent = round(((total - available) / total) * 100, 1) if total and available is not None else None
    return {
        "available": total is not None,
        "total_bytes": total,
        "available_bytes": available,
        "used_bytes": (total - available) if total and available is not None else None,
        "used_percent": used_percent,
        "total_label": bytes_label(total),
        "available_label": bytes_label(available),
    }


def run_readonly_command(args: list[str], timeout: int = 6) -> tuple[bool, str]:
    try:
        res = subprocess.run(args, text=True, capture_output=True, check=False, timeout=timeout)
    except Exception as exc:
        return False, str(exc)
    output = ((res.stdout or "") + ("\n" + res.stderr if res.stderr else "")).strip()
    return res.returncode == 0, output


def parse_json_lines(raw: str) -> list[dict[str, Any]]:
    rows: list[dict[str, Any]] = []
    for line in str(raw or "").splitlines():
        line = line.strip()
        if not line:
            continue
        try:
            parsed = json.loads(line)
        except json.JSONDecodeError:
            continue
        if isinstance(parsed, dict):
            rows.append(parsed)
    return rows


def docker_json_lines(args: list[str], timeout: int = 8) -> tuple[list[dict[str, Any]], str]:
    ok, output = run_readonly_command(args, timeout=timeout)
    if not ok:
        return [], output
    return parse_json_lines(output), ""


def collect_disk_health(paths: list[Path]) -> list[dict[str, Any]]:
    seen: set[str] = set()
    disks: list[dict[str, Any]] = []
    for raw_path in paths:
        try:
            path = raw_path.resolve()
            key = str(path)
            if key in seen:
                continue
            seen.add(key)
            usage = shutil.disk_usage(path)
            used = usage.total - usage.free
            disks.append(
                {
                    "path": str(path),
                    "total_label": bytes_label(usage.total),
                    "used_label": bytes_label(used),
                    "free_label": bytes_label(usage.free),
                    "used_percent": round((used / usage.total) * 100, 1) if usage.total else None,
                }
            )
        except Exception as exc:
            disks.append({"path": str(raw_path), "error": str(exc)})
    return disks


def collect_docker_health() -> dict[str, Any]:
    containers, containers_error = docker_json_lines(["docker", "ps", "-a", "--size", "--format", "{{json .}}"])
    stats, stats_error = docker_json_lines(["docker", "stats", "--no-stream", "--format", "{{json .}}"], timeout=12)
    images, images_error = docker_json_lines(["docker", "images", "--format", "{{json .}}"])
    ok_volumes, volumes_raw = run_readonly_command(["docker", "volume", "ls", "-qf", "dangling=true"])
    dangling_volumes = [line.strip() for line in volumes_raw.splitlines() if line.strip()] if ok_volumes else []
    ok_df, df_raw = run_readonly_command(["docker", "system", "df"], timeout=10)

    running = [row for row in containers if str(row.get("State") or "").lower() == "running"]
    stopped = [row for row in containers if str(row.get("State") or "").lower() != "running"]
    tenant_containers = [row for row in containers if "nexgestion_tenant_" in str(row.get("Names") or row.get("Name") or "")]
    dangling_images = [row for row in images if str(row.get("Repository") or "") == "<none>" or str(row.get("Tag") or "") == "<none>"]
    nexgestion_images = [row for row in images if "nexgestion" in str(row.get("Repository") or "").lower()]
    top_stats = []
    for row in stats:
        top_stats.append(
            {
                "name": row.get("Name") or row.get("Container") or "-",
                "cpu_percent": parse_percent_value(row.get("CPUPerc")),
                "mem": row.get("MemUsage") or "-",
                "mem_percent": parse_percent_value(row.get("MemPerc")),
                "net": row.get("NetIO") or "-",
                "block": row.get("BlockIO") or "-",
                "pids": row.get("PIDs") or "-",
            }
        )
    top_stats.sort(key=lambda item: float(item.get("cpu_percent") or 0), reverse=True)
    return {
        "available": not containers_error,
        "errors": [item for item in [containers_error, stats_error, images_error, "" if ok_volumes else volumes_raw, "" if ok_df else df_raw] if item],
        "containers_total": len(containers),
        "containers_running": len(running),
        "containers_stopped": len(stopped),
        "tenant_containers": len(tenant_containers),
        "stopped": stopped[:12],
        "top_stats": top_stats[:12],
        "images_total": len(images),
        "nexgestion_images": len(nexgestion_images),
        "dangling_images": len(dangling_images),
        "old_images": [row for row in nexgestion_images if str(row.get("Tag") or "") not in {"latest", "<none>"}][:12],
        "dangling_volumes": dangling_volumes[:20],
        "dangling_volumes_total": len(dangling_volumes),
        "system_df": df_raw if ok_df else "",
    }


def collect_system_health() -> dict[str, Any]:
    try:
        loadavg = [round(item, 2) for item in os.getloadavg()]
    except Exception:
        loadavg = None
    disks = collect_disk_health([STACK_ROOT, STACK_ROOT / "tenants", Path("/")])
    docker_health = collect_docker_health()
    memory = parse_proc_meminfo()
    warnings: list[str] = []
    for disk in disks:
        used_percent = disk.get("used_percent")
        if isinstance(used_percent, (int, float)) and used_percent >= 85:
            warnings.append(f"Disco alto en {disk.get('path')}: {used_percent}% usado")
    if isinstance(memory.get("used_percent"), (int, float)) and float(memory["used_percent"]) >= 85:
        warnings.append(f"RAM alta: {memory['used_percent']}% usado")
    if docker_health.get("containers_stopped"):
        warnings.append(f"{docker_health['containers_stopped']} contenedores parados detectados")
    if docker_health.get("dangling_volumes_total"):
        warnings.append(f"{docker_health['dangling_volumes_total']} volúmenes Docker huérfanos")
    if docker_health.get("dangling_images"):
        warnings.append(f"{docker_health['dangling_images']} imágenes Docker dangling")
    return {
        "generated_at": now_utc_iso(),
        "hostname": os.environ.get("HOSTNAME", ""),
        "cpu_count": os.cpu_count() or 0,
        "loadavg": loadavg,
        "memory": memory,
        "disks": disks,
        "docker": docker_health,
        "warnings": warnings,
    }


def normalize_background_job_status(raw_status: Any) -> str:
    status = str(raw_status or "").strip().lower()
    if status in {"queued", "running", "succeeded", "failed"}:
        return status
    return "queued"


def background_job_status_label(raw_status: Any) -> str:
    return BACKGROUND_JOB_STATUS_LABELS.get(normalize_background_job_status(raw_status), "creando")


def paginate(page_raw: Any, total_items: int, per_page: int = BACKGROUND_JOB_PAGE_SIZE) -> dict[str, int]:
    try:
        page = int(str(page_raw or "1").strip() or "1")
    except ValueError:
        page = 1
    page = max(1, page)
    total_pages = max(1, (max(0, total_items) + per_page - 1) // per_page)
    if page > total_pages:
        page = total_pages
    offset = (page - 1) * per_page
    return {
        "page": page,
        "per_page": per_page,
        "total_items": max(0, total_items),
        "total_pages": total_pages,
        "offset": offset,
        "has_prev": 1 if page > 1 else 0,
        "has_next": 1 if page < total_pages else 0,
    }


def serialize_job_payload(payload: dict[str, Any]) -> str:
    return json.dumps(payload, ensure_ascii=True, separators=(",", ":"))


def redact_provision_payload(payload: dict[str, Any]) -> dict[str, Any]:
    """Elimina credenciales de payloads que ya no necesitan reintento."""
    redacted = dict(payload)
    for key in ("admin_password", "db_pass", "mariadb_root_password"):
        redacted.pop(key, None)
    return redacted


def redact_background_job_detail(detail: Any) -> str:
    """Elimina secretos de resultados de procesos externos antes de persistirlos."""
    value = str(detail or "")
    secret_option = r"(?i)(--(?:admin-password|db-pass|mariadb-root-password)\s*(?:=|\s+))([^\s'\"]+)"
    value = re.sub(secret_option, r"\1[REDACTED]", value)
    secret_env = r"(?im)\b(ADMIN_PASSWORD|DB_PASS|MARIADB_ROOT_PASSWORD|MYSQL_PASSWORD|MYSQL_ROOT_PASSWORD)\s*=\s*([^\s'\"]+)"
    value = re.sub(secret_env, r"\1=[REDACTED]", value)
    return value.strip()


def public_background_job_detail(job: dict[str, Any]) -> str:
    """Resumen comercial para clientes y partners; nunca salida de Docker."""
    job_type = str(job.get("job_type") or "").strip().lower()
    status = normalize_background_job_status(job.get("status"))
    if job_type == "tenant_provision":
        if status == "succeeded":
            return "El CRM está disponible. Te hemos enviado las indicaciones de acceso al correo de la cuenta."
        if status == "failed":
            return "No se pudo completar la creación. Puedes reintentarlo o contactar con soporte."
        if status == "running":
            return "Estamos preparando tu CRM. Puedes cerrar esta página y volver cuando quieras."
        return "Tu CRM está en cola de creación."
    if status == "failed":
        return "El proceso no pudo completarse. Contacta con soporte si necesitas ayuda."
    if status == "succeeded":
        return "Proceso completado."
    return "Proceso en curso."


def deserialize_job_payload(raw_payload: Any) -> dict[str, Any]:
    if isinstance(raw_payload, dict):
        return raw_payload
    payload = str(raw_payload or "").strip()
    if payload == "":
        return {}
    try:
        parsed = json.loads(payload)
    except Exception:
        return {}
    return parsed if isinstance(parsed, dict) else {}


def hydrate_background_job(row: Any, *, redact_payload: bool = True, public_detail: bool = False) -> dict[str, Any]:
    """Normaliza un job para lectura o para su ejecución interna.

    Las pantallas nunca reciben secretos de provisioning. El worker, en cambio,
    necesita la contraseña generada durante el alta hasta que el tenant se haya
    creado y el correo de bienvenida se haya entregado.
    """
    item = row_to_dict(row)
    item["status"] = normalize_background_job_status(item.get("status"))
    item["status_label"] = background_job_status_label(item.get("status"))
    item["detail"] = redact_background_job_detail(item.get("result_detail") or item.get("error_detail") or "")
    payload = deserialize_job_payload(item.get("payload_json"))
    item["payload"] = redact_provision_payload(payload) if redact_payload else payload
    if public_detail:
        item["detail"] = public_background_job_detail(item)
    return item


def queue_background_job(
    conn: Any,
    *,
    owner_user_id: int,
    owner_role: str,
    partner_id: int,
    request_id: int,
    job_type: str,
    target_slug: str,
    target_label: str,
    payload: dict[str, Any],
) -> int:
    created_at = now_utc_iso()
    cursor = conn.execute(
        """
        INSERT INTO background_jobs (
            owner_user_id, owner_role, partner_id, request_id, job_type, target_slug, target_label,
            status, progress_label, payload_json, created_at, updated_at
        )
        VALUES (?, ?, ?, ?, ?, ?, ?, 'queued', 'Esperando turno', ?, ?, ?)
        """,
        (
            owner_user_id,
            owner_role[:40],
            partner_id,
            request_id or None,
            job_type[:80],
            target_slug[:190] or None,
            target_label[:255] or None,
            serialize_job_payload(payload),
            created_at,
            created_at,
        ),
    )
    return int(cursor.lastrowid or 0)


def list_background_jobs(
    conn: Any,
    *,
    page_raw: Any,
    owner_user_id: int | None = None,
    partner_id: int | None = None,
    public_details: bool = False,
) -> tuple[list[dict[str, Any]], dict[str, int]]:
    filters: list[str] = []
    params: list[Any] = []
    if owner_user_id is not None:
        filters.append("owner_user_id = ?")
        params.append(owner_user_id)
    if partner_id is not None:
        filters.append("partner_id = ?")
        params.append(partner_id)
    where_sql = f"WHERE {' AND '.join(filters)}" if filters else ""
    total_row = conn.execute(f"SELECT COUNT(1) AS total FROM background_jobs {where_sql}", tuple(params)).fetchone()
    total = int((total_row["total"] if total_row and "total" in total_row else 0) or 0)
    pagination = paginate(page_raw, total)
    query = f"""
        SELECT *
        FROM background_jobs
        {where_sql}
        ORDER BY id DESC
        LIMIT ? OFFSET ?
    """
    rows = conn.execute(query, tuple([*params, pagination["per_page"], pagination["offset"]])).fetchall()
    return [hydrate_background_job(row, public_detail=public_details) for row in rows], pagination


def latest_background_jobs_for_requests(conn: Any, request_rows: list[dict[str, Any]]) -> dict[str, dict[str, Any]]:
    request_ids = sorted({int(row.get("id") or 0) for row in request_rows if int(row.get("id") or 0) > 0})
    target_slugs = sorted({sanitize_slug(str(row.get("slug") or "")) for row in request_rows if sanitize_slug(str(row.get("slug") or ""))})
    if not request_ids and not target_slugs:
        return {}
    filters: list[str] = []
    params: list[Any] = []
    if request_ids:
        placeholders = ",".join(["?"] * len(request_ids))
        filters.append(f"request_id IN ({placeholders})")
        params.extend(request_ids)
    if target_slugs:
        placeholders = ",".join(["?"] * len(target_slugs))
        filters.append(f"LOWER(target_slug) IN ({placeholders})")
        params.extend([slug.lower() for slug in target_slugs])
    where_sql = " OR ".join(filters)
    rows = conn.execute(
        f"""
        SELECT *
        FROM background_jobs
        WHERE {where_sql}
        ORDER BY id DESC
        """,
        tuple(params),
    ).fetchall()
    indexed: dict[str, dict[str, Any]] = {}
    for row in rows:
        item = hydrate_background_job(row, public_detail=True)
        request_id = int(item.get("request_id") or 0)
        target_slug = sanitize_slug(str(item.get("target_slug") or ""))
        keys = []
        if request_id > 0:
            keys.append(f"request:{request_id}")
        if target_slug:
            keys.append(f"slug:{target_slug}")
        for key in keys:
            if key not in indexed:
                indexed[key] = item
    return indexed


def classify_request_operation(item: dict[str, Any]) -> str:
    billing_status = str(item.get("billing_status") or "pending").strip().lower()
    provision_status = str(item.get("provision_status") or "pending").strip().lower()
    queue_status = str(item.get("queue_status") or "").strip().lower()
    if provision_status == "failed" or queue_status == "failed":
        return "failed"
    if billing_status == "checkout_pending":
        return "checkout"
    if provision_status in {"queued", "running"} or queue_status in {"queued", "running"}:
        return "provision"
    if billing_status in {"trialing", "active", "past_due", "admin_courtesy"} or provision_status == "provisioned":
        return "live"
    if billing_status in {"cancelled", "cancelling", "purged"} or provision_status in {"purged", "rejected"}:
        return "closed"
    return "pending"


def operation_segment_matches(item: dict[str, Any], segment: str) -> bool:
    operation_state = str(item.get("operation_state") or "pending")
    if segment == "all":
        return True
    if segment == "open":
        return operation_state in {"pending", "checkout", "provision", "failed"}
    return operation_state == segment


def build_request_operations(req_rows: list[dict[str, Any]], latest_jobs: dict[str, dict[str, Any]]) -> list[dict[str, Any]]:
    operations: list[dict[str, Any]] = []
    for source in req_rows:
        item = dict(source)
        request_id = int(item.get("id") or 0)
        slug = sanitize_slug(str(item.get("slug") or ""))
        queue_job = latest_jobs.get(f"request:{request_id}") or latest_jobs.get(f"slug:{slug}")
        queue_payload = dict((queue_job or {}).get("payload") or {})
        item["queue_job"] = queue_job
        item["queue_payload"] = queue_payload
        item["queue_job_id"] = int((queue_job or {}).get("id") or 0)
        item["queue_status"] = str((queue_job or {}).get("status") or "").strip().lower()
        item["queue_status_label"] = str((queue_job or {}).get("status_label") or "").strip()
        item["queue_progress_label"] = str((queue_job or {}).get("progress_label") or "").strip()
        item["queue_detail"] = str((queue_job or {}).get("detail") or "").strip()
        item["queue_finished_at"] = str((queue_job or {}).get("finished_at") or "").strip()
        item["queue_attempt_no"] = max(1, int(queue_payload.get("attempt_no") or 1))
        item["queue_auto_retry_limit"] = max(1, int(queue_payload.get("auto_retry_limit") or CP_TENANT_PROVISION_AUTO_RETRIES))
        item["operation_state"] = classify_request_operation(item)
        operations.append(item)
    return operations


def customer_request_presentation(item: dict[str, Any]) -> dict[str, Any]:
    presented = dict(item)
    provision_status = str(presented.get("provision_status") or "pending").strip().lower()
    queue_status = str(presented.get("queue_status") or "").strip().lower()
    billing_status = str(presented.get("billing_status") or "pending").strip().lower()
    if provision_status == "provisioned" or queue_status == "succeeded":
        progress_percent = 100
    elif provision_status == "failed" or queue_status == "failed":
        progress_percent = 96
    elif queue_status == "running" or provision_status == "running":
        progress_percent = 68
    elif queue_status == "queued" or provision_status == "queued":
        progress_percent = 24
    else:
        progress_percent = 10

    trial_end = parse_utc_iso(str(presented.get("trial_ends_at") or ""))
    remaining_seconds = max(0, int((trial_end - utc_now()).total_seconds())) if trial_end else 0
    trial_expired = bool(trial_end and remaining_seconds == 0)
    scheduled_billing_start = parse_utc_iso(str(presented.get("legacy_billing_starts_at") or ""))
    closed_billing_states = {"active", "cancelling", "cancelled", "purged"}
    payment_due = billing_status in {"payment_required", "past_due", "checkout_pending"} or (
        trial_expired and billing_status not in closed_billing_states
    )
    # La contratación voluntaria también está disponible durante una prueba:
    # Stripe convierte el mismo CRM, slug y datos en una suscripción activa.
    payment_available = billing_status in {"trialing", "payment_required", "past_due", "checkout_pending"}
    presented.update(
        {
            "progress_percent": progress_percent,
            "trial_ends_at_iso": trial_end.strftime("%Y-%m-%dT%H:%M:%SZ") if trial_end else "",
            "trial_remaining_seconds": remaining_seconds,
            "trial_expired": trial_expired,
            "scheduled_billing_starts_at": scheduled_billing_start.strftime("%Y-%m-%d") if scheduled_billing_start else "",
            "payment_due": payment_due,
            "payment_available": payment_available,
            "ready": provision_status == "provisioned",
            "failed": provision_status == "failed" or queue_status == "failed",
        }
    )
    return presented


def customer_new_crm_availability(conn: Any, user_id: int) -> dict[str, Any]:
    """Centraliza el límite comercial de pruebas para una cuenta cliente."""
    active_trial = conn.execute(
        """
        SELECT id,slug,trial_ends_at
        FROM tenant_requests
        WHERE requester_user_id=? AND billing_status='trialing'
          AND trial_ends_at > UTC_TIMESTAMP() AND status NOT IN ('purged','cancelled')
        ORDER BY id DESC LIMIT 1
        """,
        (user_id,),
    ).fetchone()
    if active_trial:
        trial = row_to_dict(active_trial)
        return {
            "allowed": False,
            "paid": False,
            "trial_hours": 0,
            "reason": f"Ya tienes una prueba activa para {trial.get('slug')}. Puedes contratar ese CRM cuando termine la prueba.",
        }

    paid = conn.execute(
        """
        SELECT 1
        FROM tenant_account_memberships m
        INNER JOIN tenants t ON t.id=m.tenant_id
        INNER JOIN tenant_requests tr ON tr.id=t.request_id
        WHERE m.user_id=? AND t.billing_status='active'
          AND COALESCE(tr.commercial_regime, 'legacy_direct') <> 'partner_courtesy'
        LIMIT 1
        """,
        (user_id,),
    ).fetchone()
    previous = conn.execute(
        "SELECT COUNT(1) AS total FROM tenant_requests WHERE requester_user_id=? AND COALESCE(commercial_regime, 'legacy_direct') <> 'partner_courtesy'",
        (user_id,),
    ).fetchone()
    if not paid and int((previous or {}).get("total") or 0) > 0:
        return {
            "allowed": False,
            "paid": False,
            "trial_hours": 0,
            "reason": "Ya utilizaste una prueba sin contratarla. Puedes contratar ese CRM para conservar sus datos o contactar con nuestro equipo.",
        }
    return {"allowed": True, "paid": bool(paid), "trial_hours": 24 if paid else 14 * 24, "reason": ""}


def partner_courtesy_record(conn: Any, partner_id: int) -> dict[str, Any] | None:
    if partner_id <= 0:
        return None
    row = conn.execute(
        """
        SELECT pct.*, tr.slug, tr.domain, tr.provision_status, tr.billing_status
        FROM partner_courtesy_tenants pct
        LEFT JOIN tenant_requests tr ON tr.id=pct.tenant_request_id
        WHERE pct.partner_id=?
        LIMIT 1
        """,
        (partner_id,),
    ).fetchone()
    return row_to_dict(row) if row else None


def create_partner_courtesy_request(conn: Any, user: dict[str, Any], form_data: dict[str, str]) -> dict[str, Any]:
    """Create the single CRM-base courtesy reserved for an active partner."""
    partner_id = int(user.get("partner_id") or 0)
    user_id = int(user.get("id") or 0)
    if partner_id <= 0 or user_id <= 0:
        raise ValueError("No se encontró un perfil Partner válido.")
    partner = conn.execute(
        "SELECT id,status,is_channel_active FROM partners WHERE id=? FOR UPDATE",
        (partner_id,),
    ).fetchone()
    if not partner or str(partner["status"] or "").strip().lower() != "active" or not bool(int(partner["is_channel_active"] or 0)):
        raise ValueError("Tu canal Partner no está activo para usar la cortesía.")
    existing = conn.execute(
        "SELECT id,tenant_request_id,status FROM partner_courtesy_tenants WHERE partner_id=? FOR UPDATE",
        (partner_id,),
    ).fetchone()
    if existing:
        raise ValueError("La cortesía CRM de este Partner ya fue asignada y no puede duplicarse.")

    business_name = str(form_data.get("business_name") or "").strip()[:190]
    slug = sanitize_slug(str(form_data.get("slug") or ""))
    contact_phone = normalize_phone(form_data.get("contact_phone") or "")
    if not business_name or not slug or not contact_phone:
        raise ValueError("Completa el nombre del CRM, la dirección y tu móvil de contacto.")
    if slug_has_conflict(conn, slug):
        raise ValueError("Ese subdominio ya está ocupado o reservado.")

    profile = conn.execute(
        "SELECT display_name FROM control_plane_customer_profiles WHERE user_id=? LIMIT 1",
        (user_id,),
    ).fetchone()
    conn.execute(
        """
        INSERT INTO control_plane_customer_profiles (user_id,display_name,company_name,phone)
        VALUES (?,?,?,?)
        ON DUPLICATE KEY UPDATE company_name=VALUES(company_name),phone=VALUES(phone)
        """,
        (user_id, str(profile["display_name"] if profile else user.get("email") or ""), business_name, contact_phone),
    )
    courtesy_cursor = conn.execute(
        "INSERT INTO partner_courtesy_tenants (partner_id,owner_user_id,status) VALUES (?,?,'provisioning')",
        (partner_id, user_id),
    )
    request_id = int(conn.execute(
        """
        INSERT INTO tenant_requests (
            partner_id,requester_user_id,slug,domain,tenant_port,admin_name,admin_email,admin_password,
            mariadb_container,mariadb_root_password,db_name,db_user,db_pass,notify_email_to,
            signup_mode,business_name,contact_phone,status,provision_status,approval_status,
            source_type,commercial_regime,notes,billing_status,requested_trial_hours
        ) VALUES (0,?,?,?,?,?,?,?,'nexgestion_mariadb','',?,?,?,?,?,?,?,'pending','pending','accepted',
                  'partner_courtesy','partner_courtesy','CRM base de cortesía para Partner activo.','active',NULL)
        """,
        (
            user_id, slug, f"{slug}.{TENANT_DOMAIN_SUFFIX}", "8180", business_name,
            str(user.get("email") or "").strip().lower(), secrets.token_urlsafe(32),
            f"crm_{slug}", f"crm_{slug}", secrets.token_urlsafe(18),
            str(user.get("email") or "").strip().lower(), "partner_courtesy", business_name, contact_phone,
        ),
    ).lastrowid)
    request_row = conn.execute("SELECT * FROM tenant_requests WHERE id=?", (request_id,)).fetchone()
    conn.execute(
        "UPDATE partner_courtesy_tenants SET tenant_request_id=?,activated_at=UTC_TIMESTAMP() WHERE id=?",
        (request_id, int(courtesy_cursor.lastrowid or 0)),
    )
    queue_tenant_provision_job(
        conn,
        request_row,
        billing_status="active",
        next_payment_due_at="",
        owner_user_id=user_id,
        owner_role="partner",
    )
    return row_to_dict(request_row)


def assign_existing_tenant_as_partner_courtesy(conn: Any, *, user: dict[str, Any], tenant_slug: str) -> dict[str, Any]:
    """Bind one manually-created administrative courtesy to an active Partner."""
    partner_id = int(user.get("partner_id") or 0)
    user_id = int(user.get("id") or 0)
    slug = sanitize_slug(tenant_slug)
    if partner_id <= 0 or user_id <= 0 or slug == "":
        raise ValueError("Selecciona un CRM administrativo válido.")
    partner = conn.execute(
        "SELECT id,status,is_channel_active FROM partners WHERE id=? FOR UPDATE",
        (partner_id,),
    ).fetchone()
    if not partner or str(partner["status"] or "").strip().lower() != "active" or not bool(int(partner["is_channel_active"] or 0)):
        raise ValueError("El canal Partner no está activo para recibir una cortesía.")
    if conn.execute("SELECT id FROM partner_courtesy_tenants WHERE partner_id=? FOR UPDATE", (partner_id,)).fetchone():
        raise ValueError("La cortesía CRM de este Partner ya fue asignada y no puede duplicarse.")

    tenant = conn.execute(
        """
        SELECT t.id AS tenant_id,t.slug,t.domain,t.status,tr.id AS request_id,tr.business_name,tr.contact_phone
        FROM tenants t
        INNER JOIN tenant_requests tr ON tr.id=t.request_id
        LEFT JOIN partner_courtesy_tenants pct ON pct.tenant_request_id=tr.id
        WHERE t.slug=?
          AND COALESCE(t.partner_id,0)=0
          AND COALESCE(t.status,'') != 'deleted'
          AND tr.requester_user_id IS NULL
          AND tr.source_type='admin_courtesy'
          AND tr.billing_status='admin_courtesy'
          AND pct.id IS NULL
        FOR UPDATE
        """,
        (slug,),
    ).fetchone()
    if not tenant:
        raise ValueError("El CRM seleccionado no es una cortesía administrativa disponible.")

    request_id = int(tenant["request_id"] or 0)
    conn.execute(
        """
        UPDATE tenant_requests
        SET requester_user_id=?, signup_mode='partner_courtesy', source_type='partner_courtesy',
            commercial_regime='partner_courtesy'
        WHERE id=?
        """,
        (user_id, request_id),
    )
    conn.execute(
        "INSERT IGNORE INTO tenant_account_memberships (tenant_id,user_id,membership_role) VALUES (?,?,'owner')",
        (int(tenant["tenant_id"]), user_id),
    )
    conn.execute(
        """
        INSERT INTO partner_courtesy_tenants (partner_id,owner_user_id,tenant_request_id,status,activated_at)
        VALUES (?,?,?,'active',UTC_TIMESTAMP())
        """,
        (partner_id, user_id, request_id),
    )
    return row_to_dict(tenant)


def convert_partner_courtesy_to_direct_trial(conn: Any, *, partner_id: int, owner_user_id: int) -> dict[str, Any]:
    """Convert the one courtesy tenant to a normal 14-day direct trial once."""
    courtesy = conn.execute(
        "SELECT * FROM partner_courtesy_tenants WHERE partner_id=? FOR UPDATE",
        (partner_id,),
    ).fetchone()
    if not courtesy:
        return {"converted": False, "reason": "no_courtesy"}
    courtesy_data = row_to_dict(courtesy)
    if courtesy_data.get("direct_trial_started_at"):
        return {"converted": False, "reason": "already_converted", "request_id": int(courtesy_data.get("tenant_request_id") or 0)}
    request_id = int(courtesy_data.get("tenant_request_id") or 0)
    if request_id <= 0:
        conn.execute("UPDATE partner_courtesy_tenants SET status='cancelled',converted_at=UTC_TIMESTAMP() WHERE id=?", (int(courtesy_data["id"]),))
        return {"converted": False, "reason": "unprovisioned"}
    request_row = conn.execute(
        "SELECT id,slug,requester_user_id FROM tenant_requests WHERE id=? FOR UPDATE",
        (request_id,),
    ).fetchone()
    if not request_row or int(request_row["requester_user_id"] or 0) != owner_user_id:
        raise ValueError("La cortesía Partner no tiene una solicitud propietaria válida.")

    now = utc_now()
    trial_end = now + timedelta(days=14)
    block_at = trial_end + timedelta(days=1)
    purge_at = block_at + timedelta(days=15)
    trial_end_iso = trial_end.strftime("%Y-%m-%d %H:%M:%S")
    conn.execute(
        """
        UPDATE tenant_requests
        SET partner_id=0, signup_mode='customer_trial_14d', source_type='partner_courtesy_converted',
            commercial_regime='direct_self_service', billing_status='trialing',
            trial_ends_at=?,trial_block_at=?,trial_purge_at=?,next_payment_due_at=?,
            requested_trial_hours=336,
            notes=CONCAT(COALESCE(notes,''), '\\nCortesía Partner convertida a prueba directa de 14 días.')
        WHERE id=?
        """,
        (trial_end_iso, block_at.strftime("%Y-%m-%d %H:%M:%S"), purge_at.strftime("%Y-%m-%d %H:%M:%S"), trial_end_iso, request_id),
    )
    conn.execute(
        "UPDATE tenants SET partner_id=0,billing_status='trialing',next_payment_due_at=? WHERE request_id=?",
        (trial_end_iso, request_id),
    )
    conn.execute(
        """
        UPDATE partner_courtesy_tenants
        SET status='direct_trial',direct_trial_started_at=UTC_TIMESTAMP(),converted_at=UTC_TIMESTAMP()
        WHERE id=?
        """,
        (int(courtesy_data["id"]),),
    )
    return {"converted": True, "request_id": request_id, "slug": str(request_row["slug"] or ""), "trial_ends_at": trial_end_iso}


def operation_segment_counts(operations: list[dict[str, Any]]) -> dict[str, int]:
    counts = {"all": len(operations), "open": 0, "checkout": 0, "provision": 0, "failed": 0, "live": 0, "closed": 0}
    for item in operations:
        state = str(item.get("operation_state") or "pending")
        if state in counts:
            counts[state] += 1
        if state in {"pending", "checkout", "provision", "failed"}:
            counts["open"] += 1
    return counts


def claim_next_background_job(worker_id: str) -> dict[str, Any] | None:
    conn = db()
    try:
        row = conn.execute(
            """
            SELECT *
            FROM background_jobs
            WHERE status = 'queued'
            ORDER BY id ASC
            LIMIT 1
            """
        ).fetchone()
        if not row:
            return None
        job_id = int(row["id"] or 0)
        job_type = str(row["job_type"] or "").strip().lower()
        progress_label = {
            "demo_provision": "Creando demo",
            "stripe_webhook": "Procesando evento Stripe",
        }.get(job_type, "Provisionando tenant")
        claimed_at = now_utc_iso()
        updated = conn.execute(
            """
            UPDATE background_jobs
            SET status = 'running',
                progress_label = ?,
                worker_id = ?,
                started_at = ?,
                updated_at = ?
            WHERE id = ? AND status = 'queued'
            """,
            (progress_label, worker_id, claimed_at, claimed_at, job_id),
        )
        if int(updated.rowcount or 0) != 1:
            conn.rollback()
            return None
        if int(row["request_id"] or 0) > 0 and job_type == "tenant_provision":
            conn.execute(
                "UPDATE tenant_requests SET provision_status = 'running', notes = ? WHERE id = ?",
                ("Provision en curso desde cola de background.", int(row["request_id"] or 0)),
            )
        if job_type == "demo_provision":
            payload = json.loads(str(row["payload_json"] or "{}"))
            demo_id = int(payload.get("demo_id") or 0)
            if demo_id > 0:
                conn.execute("UPDATE demo_tenants SET status = 'running' WHERE id = ?", (demo_id,))
        conn.commit()
        claimed = conn.execute("SELECT * FROM background_jobs WHERE id = ? LIMIT 1", (job_id,)).fetchone()
        # El job se ejecuta dentro del worker, no se muestra en una vista: debe
        # conservar las credenciales efímeras para desplegar y enviar el acceso.
        return hydrate_background_job(claimed, redact_payload=False)
    finally:
        conn.close()


def finalize_background_job_success(job_id: int, detail: str) -> None:
    conn = db()
    try:
        finished_at = now_utc_iso()
        conn.execute(
            """
            UPDATE background_jobs
            SET status = 'succeeded',
                progress_label = 'Trabajo completado',
                result_detail = ?,
                error_detail = NULL,
                finished_at = ?,
                updated_at = ?
            WHERE id = ?
            """,
            (redact_background_job_detail(detail)[:8000], finished_at, finished_at, job_id),
        )
        conn.commit()
    finally:
        conn.close()


def finalize_background_job_failure(job_id: int, detail: str) -> None:
    conn = db()
    try:
        finished_at = now_utc_iso()
        conn.execute(
            """
            UPDATE background_jobs
            SET status = 'failed',
                progress_label = 'Trabajo fallido',
                error_detail = ?,
                finished_at = ?,
                updated_at = ?
            WHERE id = ?
            """,
            (redact_background_job_detail(detail)[:8000], finished_at, finished_at, job_id),
        )
        conn.commit()
    finally:
        conn.close()


def provision_retry_plan_from_job(job: dict[str, Any]) -> dict[str, int | bool]:
    payload = dict(job.get("payload") or {})
    attempt_no = max(1, int(payload.get("attempt_no") or 1))
    auto_retry_limit = max(1, int(payload.get("auto_retry_limit") or CP_TENANT_PROVISION_AUTO_RETRIES))
    return {
        "attempt_no": attempt_no,
        "auto_retry_limit": auto_retry_limit,
        "next_attempt_no": attempt_no + 1,
        "should_auto_retry": attempt_no < auto_retry_limit,
    }


def cleanup_failed_tenant_artifacts(conn: Any, slug: str, request_id: int) -> tuple[bool, str]:
    notes: list[str] = []
    ok = True
    tenant_dir = STACK_ROOT / "tenants" / slug
    if slug and tenant_dir.exists():
        destroyed, detail = destroy_tenant_completely(STACK_ROOT, slug)
        ok = ok and destroyed
        if detail:
            notes.append(detail[:250])
    if request_id > 0:
        conn.execute("DELETE FROM tenants WHERE request_id = ? OR slug = ?", (request_id, slug))
    elif slug:
        conn.execute("DELETE FROM tenants WHERE slug = ?", (slug,))
    return ok, " | ".join(item for item in notes if item).strip() or "Sin restos locales detectados."


# --- Inventario del pool -----------------------------------------------
#
# El pool nunca bloquea un alta. Si no hay slot listo, o el dominio no es de
# la zona propia, o el pool esta apagado, el alta cae al despliegue completo
# de siempre. Es una optimizacion, no una dependencia.


def pool_domain_is_eligible(domain: str) -> bool:
    """Si ese dominio puede servirse desde un slot ya caliente.

    Un slot solo pre-paga el DNS y el certificado de la zona que el control
    plane posee. Un dominio propio de partner no se puede anticipar sin
    conocerlo, asi que va por el camino completo.
    """
    if not CP_TENANT_POOL_ONLY_OWN_ZONE:
        return True
    clean = (domain or "").strip().lower()
    return clean.endswith(f".{TENANT_DOMAIN_SUFFIX}".lower())


def count_pool_slots(conn: Any, status: str) -> int:
    row = conn.execute(
        "SELECT COUNT(1) AS total FROM tenant_pool_slots WHERE status = ?",
        (status,),
    ).fetchone()
    return int(row["total"] or 0) if row else 0


def reserve_ready_pool_slot(conn: Any, tenant_slug: str) -> dict[str, Any] | None:
    """Toma un slot listo y lo marca como reservado, en el mismo paso.

    El UPDATE condicionado por `status = 'ready'` es lo que evita que dos
    altas simultaneas se lleven el mismo slot: la segunda actualiza cero filas
    y devuelve None, con lo que cae al despliegue completo en vez de pisar al
    primero. Hoy el worker es secuencial y no podria pasar, pero esto tiene
    que seguir siendo cierto el dia que haya dos.
    """
    if not CP_TENANT_POOL_ENABLED:
        return None
    row = conn.execute(
        "SELECT * FROM tenant_pool_slots WHERE status = 'ready' ORDER BY filled_at ASC, id ASC LIMIT 1"
    ).fetchone()
    if not row:
        return None
    slot = row_to_dict(row)
    cursor = conn.execute(
        "UPDATE tenant_pool_slots SET status = 'reserved', updated_at = ? WHERE id = ? AND status = 'ready'",
        (now_utc_iso(), int(slot.get("id") or 0)),
    )
    if int(getattr(cursor, "rowcount", 0) or 0) != 1:
        return None
    conn.commit()
    return slot


def release_pool_slot(conn: Any, slot_id: int, *, status: str, error: str = "") -> None:
    """Devuelve un slot reservado a 'ready', o lo marca fallido/asignado."""
    conn.execute(
        "UPDATE tenant_pool_slots SET status = ?, last_error = ?, updated_at = ? WHERE id = ?",
        (status[:20], (error or "")[:2000] or None, now_utc_iso(), int(slot_id)),
    )
    conn.commit()


def queue_pool_fill_jobs(conn: Any, *, reason: str = "reposicion") -> list[int]:
    """Encola el llenado de los slots que falten hasta el objetivo.

    Cuenta los que ya estan en vuelo (`filling`) ademas de los listos, para no
    encolar de mas cuando llegan varias altas seguidas.
    """
    if not CP_TENANT_POOL_ENABLED or CP_TENANT_POOL_TARGET_SIZE <= 0:
        return []

    # Freno ante un pool mal configurado. Sin esto, un llenado que falla
    # siempre -credenciales de MariaDB mal puestas, registro Docker
    # inalcanzable- haria que el barrido pidiera dos despliegues completos
    # cada diez minutos, para siempre. Con varios fallos recientes se para y
    # se espera a que alguien lo mire; el contador se limpia solo en cuanto un
    # llenado sale bien, porque deja de haber filas fallidas recientes.
    recent_cutoff = (datetime.now(timezone.utc) - timedelta(hours=1)).strftime("%Y-%m-%d %H:%M:%S")
    recent_failures_row = conn.execute(
        "SELECT COUNT(1) AS total FROM tenant_pool_slots WHERE status = 'failed' AND updated_at >= ?",
        (recent_cutoff,),
    ).fetchone()
    # Una fila no es un dict: se indexa por clave, como en count_pool_slots().
    recent_failures = int(recent_failures_row["total"] or 0) if recent_failures_row else 0
    if recent_failures >= CP_TENANT_POOL_FAILURE_BRAKE:
        app.logger.warning(
            "Pool de tenants en pausa: %s llenados fallidos en la ultima hora (freno en %s).",
            recent_failures,
            CP_TENANT_POOL_FAILURE_BRAKE,
        )
        return []

    available = count_pool_slots(conn, "ready") + count_pool_slots(conn, "filling")
    missing = CP_TENANT_POOL_TARGET_SIZE - available
    queued: list[int] = []
    for _ in range(max(0, missing)):
        cursor = conn.execute(
            "INSERT INTO tenant_pool_slots (resource_key, status, modules_preloaded, created_at, updated_at)"
            " VALUES (?, 'filling', ?, ?, ?)",
            (f"pending-{secrets.token_hex(8)}", CP_TENANT_POOL_PRELOADED_MODULES or None, now_utc_iso(), now_utc_iso()),
        )
        slot_id = int(getattr(cursor, "lastrowid", 0) or 0)
        job_id = queue_background_job(
            conn,
            owner_user_id=0,
            owner_role="system",
            partner_id=0,
            request_id=0,
            job_type="tenant_pool_fill",
            target_slug="",
            target_label=f"Slot de reserva ({reason})",
            payload={
                "pool_slot_id": slot_id,
                "modules_allowed": CP_TENANT_POOL_PRELOADED_MODULES,
            },
        )
        conn.execute(
            "UPDATE tenant_pool_slots SET fill_job_id = ? WHERE id = ?",
            (job_id, slot_id),
        )
        conn.commit()
        queued.append(job_id)
    return queued


def queue_tenant_provision_job(
    conn: Any,
    request_row: Any,
    *,
    billing_status: str,
    next_payment_due_at: str,
    owner_user_id: int = 0,
    owner_role: str = "system",
    attempt_no: int = 1,
    auto_retry_limit: int = CP_TENANT_PROVISION_AUTO_RETRIES,
    force: bool = False,
    progress_note: str = "",
) -> int:
    request_data = row_to_dict(request_row)
    request_id = int(request_data.get("id") or 0)
    if not force:
        existing = conn.execute(
            "SELECT id FROM background_jobs WHERE request_id = ? AND job_type = 'tenant_provision' AND status IN ('queued', 'running', 'succeeded') LIMIT 1",
            (request_id,),
        ).fetchone()
        if existing:
            return int(existing["id"])
    request_data["approval_status"] = "accepted"
    request_data["billing_status"] = billing_status
    request_data["next_payment_due_at"] = next_payment_due_at
    payload = build_request_provision_payload(conn, request_data)
    payload.update(
        {
            "approval_status": "accepted",
            "billing_status": billing_status,
            "next_payment_due_at": next_payment_due_at,
            "attempt_no": max(1, int(attempt_no or 1)),
            "auto_retry_limit": max(1, int(auto_retry_limit or CP_TENANT_PROVISION_AUTO_RETRIES)),
        }
    )
    job_id = queue_background_job(
        conn,
        owner_user_id=owner_user_id,
        owner_role=owner_role,
        partner_id=int(request_data.get("partner_id") or 0),
        request_id=request_id,
        job_type="tenant_provision",
        target_slug=str(request_data.get("slug") or ""),
        target_label=str(request_data.get("domain") or request_data.get("slug") or ""),
        payload=payload,
    )
    note = progress_note.strip() or "Provision en cola."
    conn.execute(
        "UPDATE tenant_requests SET status = 'approved', approval_status = 'accepted', provision_status = 'queued', billing_status = ?, notes = ? WHERE id = ?",
        (billing_status, note[:2000], request_id),
    )
    return job_id


def retry_failed_tenant_provision(
    conn: Any,
    request_row: Any,
    *,
    owner_user_id: int,
    owner_role: str,
    progress_note: str,
) -> tuple[int, bool, str]:
    """Requeue a failed tenant request after removing only its partial runtime artifacts."""
    item = row_to_dict(request_row)
    request_id = int(item.get("id") or 0)
    if str(item.get("provision_status") or "").strip().lower() != "failed":
        raise ValueError("Solo se puede reintentar una solicitud fallida.")

    latest_job = conn.execute(
        """
        SELECT *
        FROM background_jobs
        WHERE request_id = ? AND job_type = 'tenant_provision'
        ORDER BY id DESC
        LIMIT 1
        """,
        (request_id,),
    ).fetchone()
    if latest_job and str(latest_job["status"] or "").strip().lower() in {"queued", "running"}:
        raise ValueError("Ya existe un provisioning en curso para esta solicitud.")

    latest_job_data = hydrate_background_job(latest_job) if latest_job else {"payload": {}}
    retry_plan = provision_retry_plan_from_job(latest_job_data)
    cleanup_ok, cleanup_detail = cleanup_failed_tenant_artifacts(conn, sanitize_slug(str(item.get("slug") or "")), request_id)
    attempt_no = int(retry_plan["next_attempt_no"]) if latest_job else 1
    auto_retry_limit = max(int(retry_plan["auto_retry_limit"]), attempt_no)
    note = progress_note.strip() or f"Reintento manual programado ({attempt_no})."
    if cleanup_detail:
        note = f"{note}\n[Limpieza] {cleanup_detail}".strip()
    job_id = queue_tenant_provision_job(
        conn,
        request_row,
        billing_status=str(item.get("billing_status") or "pending").strip().lower() or "pending",
        next_payment_due_at=str(item.get("next_payment_due_at") or "").strip(),
        owner_user_id=owner_user_id,
        owner_role=owner_role,
        attempt_no=attempt_no,
        auto_retry_limit=auto_retry_limit,
        force=True,
        progress_note=note,
    )
    return job_id, cleanup_ok, cleanup_detail


def sync_partner_delegate_after_provisioning(
    conn: Any,
    *,
    tenant_id: int,
    tenant_slug: str,
    partner_id: int,
    partner_user_id: int,
    partner_email: str,
    partner_name: str,
    actor: dict[str, Any],
) -> None:
    """Project an assisted-sale Partner into an already provisioned tenant.

    The Control Plane remains the source of the commercial delegation.  The
    local tenant projection is deliberately an ordinary Administrator: the
    customer can later remove that user through the CRM itself.  A projection
    failure must not make the customer's successfully deployed CRM fail.
    """
    conn.execute(
        """
        INSERT INTO partner_tenant_delegations
            (tenant_id,partner_id,partner_user_id,status,granted_by_user_id)
        VALUES (?,?,?,'sync_pending',?)
        ON DUPLICATE KEY UPDATE
            partner_id=VALUES(partner_id), status='sync_pending',
            revoked_by_user_id=NULL, revoked_at=NULL, last_sync_error=NULL
        """,
        (tenant_id, partner_id, partner_user_id, int(actor.get("id") or 0) or None),
    )
    conn.commit()

    ok, detail = sync_partner_delegate_via_deployer(
        STACK_ROOT,
        tenant_slug,
        mode="upsert",
        partner_id=partner_id,
        user_id=partner_user_id,
        email=partner_email,
        name=partner_name,
    )
    if not ok:
        conn.execute(
            """UPDATE partner_tenant_delegations
               SET status='sync_failed', last_sync_error=?
               WHERE tenant_id=? AND partner_user_id=?""",
            (str(detail)[:2000], tenant_id, partner_user_id),
        )
        conn.commit()
        audit_log(
            "partner.tenant_delegate_sync_failed",
            "tenant",
            tenant_slug,
            str(partner_id),
            str(detail)[:500],
            actor=actor,
        )
        app.logger.error("No se pudo sincronizar el Partner %s en %s: %s", partner_id, tenant_slug, detail)
        return

    conn.execute(
        """UPDATE partner_tenant_delegations
           SET status='active', last_synced_at=UTC_TIMESTAMP(), last_sync_error=NULL
           WHERE tenant_id=? AND partner_user_id=?""",
        (tenant_id, partner_user_id),
    )
    conn.execute(
        """INSERT INTO tenant_account_memberships (tenant_id,user_id,membership_role)
           VALUES (?,?,'partner_delegate')
           ON DUPLICATE KEY UPDATE membership_role=VALUES(membership_role)""",
        (tenant_id, partner_user_id),
    )
    conn.commit()
    audit_log(
        "partner.tenant_delegate_synced",
        "tenant",
        tenant_slug,
        str(partner_id),
        "Partner proyectado como Administrador local del CRM.",
        actor=actor,
    )


def revoke_partner_delegate_for_owner(
    conn: Any,
    *,
    tenant_id: int,
    tenant_slug: str,
    delegation: dict[str, Any],
    actor: dict[str, Any],
) -> tuple[bool, str]:
    """Remove a customer's Partner delegation from the panel and local CRM."""
    partner_user_id = int(delegation.get("partner_user_id") or 0)
    partner_id = int(delegation.get("partner_id") or 0)
    partner_email = str(delegation.get("partner_email") or "").strip().lower()
    partner_name = str(delegation.get("partner_name") or "").strip()
    if tenant_id <= 0 or partner_user_id <= 0 or partner_id <= 0 or not partner_email:
        return False, "La delegación no contiene los datos necesarios para retirarla."

    conn.execute(
        """UPDATE partner_tenant_delegations
           SET status='revoking', revoked_by_user_id=?, revoked_at=UTC_TIMESTAMP(), last_sync_error=NULL
           WHERE tenant_id=? AND partner_user_id=? AND status <> 'revoked'""",
        (int(actor["id"]), tenant_id, partner_user_id),
    )
    conn.execute(
        """DELETE FROM tenant_account_memberships
           WHERE tenant_id=? AND user_id=? AND membership_role='partner_delegate'""",
        (tenant_id, partner_user_id),
    )
    conn.commit()

    ok, detail = sync_partner_delegate_via_deployer(
        STACK_ROOT,
        tenant_slug,
        mode="revoke",
        partner_id=partner_id,
        user_id=partner_user_id,
        email=partner_email,
        name=partner_name,
    )
    if not ok:
        conn.execute(
            """UPDATE partner_tenant_delegations
               SET status='revoke_failed', last_sync_error=?
               WHERE tenant_id=? AND partner_user_id=?""",
            (str(detail)[:2000], tenant_id, partner_user_id),
        )
        conn.commit()
        audit_log(
            "customer.partner_delegate_revoke_sync_failed",
            "tenant",
            tenant_slug,
            str(partner_id),
            str(detail)[:500],
            actor=actor,
        )
        return False, "El acceso de Google ya quedó retirado. No se pudo desactivar todavía el usuario local; reinténtalo en unos minutos."

    conn.execute(
        """UPDATE partner_tenant_delegations
           SET status='revoked', last_synced_at=UTC_TIMESTAMP(), last_sync_error=NULL
           WHERE tenant_id=? AND partner_user_id=?""",
        (tenant_id, partner_user_id),
    )
    conn.commit()
    audit_log(
        "customer.partner_delegate_revoked",
        "tenant",
        tenant_slug,
        str(partner_id),
        "El titular retiró la delegación Partner y se desactivó el usuario local.",
        actor=actor,
    )
    return True, "El acceso del Partner se ha retirado del CRM."


def process_tenant_provision_job(job: dict[str, Any]) -> None:
    payload = dict(job.get("payload") or {})
    mode = str(payload.get("mode") or "partner_request").strip().lower()
    request_id = int(payload.get("request_id") or 0)
    slug = sanitize_slug(payload.get("slug", ""))
    domain = str(payload.get("domain") or "").strip().lower()
    actor = {
        "id": int(job.get("owner_user_id") or 0),
        "role": str(job.get("owner_role") or "partner"),
        "partner_id": int(job.get("partner_id") or 0),
    }

    if mode not in {"demo", "admin_courtesy", "partner_assisted_setup"} and str(payload.get("billing_status") or "").strip().lower() not in {"trialing", "active"}:
        detail = "Provisioning bloqueado: falta una suscripción Stripe en prueba o activa."
        finalize_background_job_failure(int(job.get("id") or 0), detail)
        audit_log("background_job.billing_blocked", "background_job", str(job.get("id") or 0), slug, detail, actor=actor)
        return

    if mode == "partner_assisted_setup":
        setup_conn = db()
        try:
            claim = setup_conn.execute(
                """SELECT id FROM tenant_invitations
                   WHERE request_id=? AND invitation_kind='partner_assisted_claim'
                     AND status='pending' AND expires_at > UTC_TIMESTAMP()
                   LIMIT 1""",
                (request_id,),
            ).fetchone()
        finally:
            setup_conn.close()
        if not claim:
            detail = "Provisioning cancelado: la invitación de reclamación Partner ya no está vigente."
            finalize_background_job_failure(int(job.get("id") or 0), detail)
            audit_log("partner.assisted_setup_cancelled", "tenant_request", str(request_id), slug, detail, actor=actor)
            return

    credential_conn = db()
    try:
        integration_client = ensure_tenant_integration_client(credential_conn, slug)
    finally:
        credential_conn.close()

    # Vía rápida: si hay un slot de reserva listo y el dominio es de la zona
    # propia, asignarlo en vez de construir un stack entero. El pool NUNCA
    # bloquea un alta: si no hay slot, o el dominio es de partner, o el pool
    # está apagado, esto cae solo al despliegue completo de siempre.
    pool_slot: dict[str, Any] | None = None
    if CP_TENANT_POOL_ENABLED and pool_domain_is_eligible(domain):
        reserve_conn = db()
        try:
            pool_slot = reserve_ready_pool_slot(reserve_conn, slug)
        except Exception as exc:
            app.logger.exception("No se pudo reservar slot del pool para %s: %s", slug, exc)
            pool_slot = None
        finally:
            reserve_conn.close()

    if pool_slot:
        resource_key = str(pool_slot.get("resource_key") or "")
        ok, detail = pool_claim_via_deployer(
            STACK_ROOT,
            resource_key=resource_key,
            payload=payload,
            integration_client=integration_client,
        )
        slot_conn = db()
        try:
            if ok:
                slot_conn.execute(
                    "UPDATE tenant_pool_slots SET status='claimed', claimed_at=?, updated_at=? WHERE id=?",
                    (now_utc_iso(), now_utc_iso(), int(pool_slot.get("id") or 0)),
                )
                slot_conn.commit()
            else:
                # Un reclamo a medias deja el slot con el entorno ya reescrito:
                # devolverlo a 'ready' se lo daria al siguiente cliente en ese
                # estado sucio. Se marca fallido y lo retira el barrido.
                release_pool_slot(
                    slot_conn,
                    int(pool_slot.get("id") or 0),
                    status="failed",
                    error=detail,
                )
            # Repone el relevo pase lo que pase: si se asignó, porque falta uno;
            # si falló, porque ese slot ya no cuenta como inventario.
            queue_pool_fill_jobs(slot_conn, reason="tras asignar a " + slug)
        finally:
            slot_conn.close()
    else:
        resource_key = ""
        ok, detail = provision_tenant_via_deployer(STACK_ROOT, payload, integration_client=integration_client)
    detail_full = detail
    conn = db()
    try:
        if ok:
            request_approval_status = str(payload.get("approval_status") or "pending").strip().lower() or "pending"
            request_billing_status = str(payload.get("billing_status") or ("active" if mode == "admin_direct" else "pending")).strip().lower() or "pending"
            request_next_payment_due_at = str(payload.get("next_payment_due_at") or next_payment_iso(30)).strip()
            if request_id > 0:
                # A Partner can be deactivated while this job is deploying its
                # courtesy CRM.  The request is the authoritative commercial
                # state, not the queued payload captured before that change.
                current_request = conn.execute(
                    "SELECT billing_status,next_payment_due_at FROM tenant_requests WHERE id=? LIMIT 1",
                    (request_id,),
                ).fetchone()
                if current_request:
                    request_billing_status = str(current_request["billing_status"] or request_billing_status).strip().lower() or request_billing_status
                    request_next_payment_due_at = str(current_request["next_payment_due_at"] or request_next_payment_due_at).strip()
                if mode in {"admin_direct", "admin_courtesy"}:
                    conn.execute(
                        """
                        UPDATE tenant_requests
                        SET status = 'approved',
                            provision_status = 'provisioned',
                            approval_status = 'accepted',
                            billing_status = ?,
                            notes = ?
                        WHERE id = ?
                        """,
                        (request_billing_status, detail[:2000], request_id),
                    )
                else:
                    conn.execute(
                        """
                        UPDATE tenant_requests
                        SET provision_status = 'provisioned',
                            billing_status = ?,
                            notes = ?
                        WHERE id = ?
                        """,
                        (request_billing_status, detail[:2000], request_id),
                    )

            # El mapa que el panel ensena: que clave de recurso lleva este
            # cliente. Se escribe despues del upsert del registro, que es
            # quien crea o actualiza la fila.
            def _record_resource_key() -> None:
                if not resource_key:
                    return
                conn.execute(
                    "UPDATE tenants SET resource_key = ?, pool_slot_id = ? WHERE LOWER(slug) = ?",
                    (resource_key, int((pool_slot or {}).get("id") or 0) or None, slug.lower()),
                )

            if mode in {"admin_direct", "admin_courtesy"}:
                upsert_tenant_registry(
                    conn,
                    partner_id=0,
                    slug=slug,
                    domain=domain,
                    status="active",
                    request_id=request_id or None,
                    approval_status="accepted",
                    billing_status=request_billing_status,
                    billing_started_at=now_utc_iso() if mode == "admin_direct" else None,
                    next_payment_due_at=request_next_payment_due_at if mode == "admin_direct" else None,
                    notes=detail[:500],
                    overwrite_domain=True,
                    overwrite_notes=True,
                )
            else:
                if request_approval_status == "accepted":
                    upsert_tenant_registry(
                        conn,
                        partner_id=int(payload.get("partner_id") or 0),
                        slug=slug,
                        domain=domain,
                        status="active",
                        request_id=request_id or None,
                        approval_status="accepted",
                        billing_status=request_billing_status,
                        billing_started_at=now_utc_iso() if mode != "partner_assisted_setup" else None,
                        next_payment_due_at=request_next_payment_due_at,
                        notes=detail[:500],
                        overwrite_domain=True,
                        overwrite_notes=True,
                    )
                else:
                    tenant_exists = conn.execute("SELECT id FROM tenants WHERE slug = ? LIMIT 1", (slug,)).fetchone()
                    if not tenant_exists:
                        conn.execute(
                            """
                            INSERT INTO tenants (partner_id, slug, domain, status, request_id, approval_status, billing_status, notes)
                            VALUES (?, ?, ?, 'active', ?, 'pending', 'pending', ?)
                            """,
                            (int(payload.get("partner_id") or 0), slug, domain, request_id or None, "Pendiente de aprobación administrativa y no facturable."),
                        )
            _record_resource_key()
            conn.commit()
            if request_id > 0:
                owner_row = conn.execute(
                    """SELECT requester_user_id,partner_id,source_type
                       FROM tenant_requests WHERE id = ? LIMIT 1""",
                    (request_id,),
                ).fetchone()
                tenant_row = conn.execute("SELECT id FROM tenants WHERE request_id = ? LIMIT 1", (request_id,)).fetchone()
                owner_user_id = int((owner_row or {}).get("requester_user_id") or 0)
                if owner_user_id > 0 and tenant_row:
                    conn.execute(
                        "INSERT IGNORE INTO tenant_account_memberships (tenant_id,user_id,membership_role) VALUES (?,?,'owner')",
                        (int(tenant_row["id"]), owner_user_id),
                    )
                    conn.commit()
                # Only new assisted sales receive this operational delegation.
                # Historical commercial attribution never grants CRM access.
                partner_id = int((owner_row or {}).get("partner_id") or 0)
                source_type = str((owner_row or {}).get("source_type") or "").strip().lower()
                if tenant_row and partner_id > 0 and source_type in {"partner_referral_onboarding", "partner_assisted_setup"}:
                    delegate = conn.execute(
                        """SELECT u.id,u.email,p.name AS partner_name
                           FROM users u
                           INNER JOIN partners p ON p.id=u.partner_id
                           WHERE u.partner_id=? AND u.role='partner' AND u.is_active=1
                           ORDER BY u.id ASC LIMIT 1""",
                        (partner_id,),
                    ).fetchone()
                    delegate_user_id = int((delegate or {}).get("id") or 0)
                    delegate_email = str((delegate or {}).get("email") or "").strip().lower()
                    if delegate_user_id > 0 and delegate_user_id != owner_user_id and delegate_email:
                        try:
                            sync_partner_delegate_after_provisioning(
                                conn,
                                tenant_id=int(tenant_row["id"]),
                                tenant_slug=slug,
                                partner_id=partner_id,
                                partner_user_id=delegate_user_id,
                                partner_email=delegate_email,
                                partner_name=str((delegate or {}).get("partner_name") or delegate_email),
                                actor=actor,
                            )
                        except Exception:
                            # The CRM is already deployed and owned by the
                            # customer; a secondary Partner projection must
                            # never convert that provisioning into a failure.
                            conn.rollback()
                            app.logger.exception("Error registrando la delegación Partner para %s", slug)
                    elif delegate_user_id <= 0:
                        app.logger.warning("La venta asistida %s no tiene un Partner activo para proyectar.", request_id)
            public_signup_mode = str(payload.get("signup_mode") or "").strip().lower()
            if request_id > 0 and public_signup_mode in {"public_demo", "public_tenant", "public_pay_now", "customer_trial_14d", "customer_trial_24h"}:
                welcome_row = conn.execute("SELECT trial_welcome_sent_at FROM tenant_requests WHERE id = ? LIMIT 1", (request_id,)).fetchone()
                if welcome_row and not welcome_row["trial_welcome_sent_at"]:
                    welcome_ok, welcome_detail = send_public_onboarding_welcome_email(payload=payload)
                    if welcome_ok:
                        conn.execute(
                            "UPDATE tenant_requests SET trial_welcome_sent_at = ?, admin_password = NULL WHERE id = ?",
                            (now_utc_iso(), request_id),
                        )
                        sanitized_payload = dict(payload)
                        sanitized_payload.pop("admin_password", None)
                        conn.execute(
                            "UPDATE background_jobs SET payload_json = ? WHERE id = ?",
                            (json.dumps(sanitized_payload, ensure_ascii=False), int(job.get("id") or 0)),
                        )
                        conn.commit()
                    else:
                        app.logger.error("No se pudo enviar el acceso inicial del alta pública %s: %s", request_id, welcome_detail)
        else:
            retry_plan = provision_retry_plan_from_job(job)
            cleanup_ok, cleanup_detail = cleanup_failed_tenant_artifacts(conn, slug, request_id)
            if cleanup_detail:
                detail_full = f"{detail}\n[Limpieza] {cleanup_detail}".strip()
            if request_id > 0 and bool(retry_plan["should_auto_retry"]):
                request_row = conn.execute("SELECT * FROM tenant_requests WHERE id = ? LIMIT 1", (request_id,)).fetchone()
                if request_row:
                    next_attempt_no = int(retry_plan["next_attempt_no"])
                    auto_retry_limit = int(retry_plan["auto_retry_limit"])
                    billing_status = str(payload.get("billing_status") or "pending").strip().lower() or "pending"
                    next_payment_due_at = str(payload.get("next_payment_due_at") or "").strip()
                    retry_note = f"{detail_full}\nReintento automático {next_attempt_no}/{auto_retry_limit} programado.".strip()
                    finalize_background_job_failure(int(job.get("id") or 0), retry_note)
                    queue_tenant_provision_job(
                        conn,
                        request_row,
                        billing_status=billing_status,
                        next_payment_due_at=next_payment_due_at,
                        owner_user_id=0,
                        owner_role="system",
                        attempt_no=next_attempt_no,
                        auto_retry_limit=auto_retry_limit,
                        force=True,
                        progress_note=retry_note,
                    )
                    conn.commit()
                    invalidate_runtime_caches("discovered_tenants", "tenant_activity")
                    audit_log("background_job.retry_scheduled", "background_job", str(job.get("id") or 0), slug, retry_note[:500], actor=actor)
                    return
            if request_id > 0:
                failed_note = f"{detail_full}\nReintentos automáticos agotados. Usa reintento manual o libera el slug.".strip()
                if not cleanup_ok:
                    failed_note = f"{failed_note}\nLa limpieza automática dejó restos parciales; usa 'Liberar slug'.".strip()
                conn.execute(
                    """
                    UPDATE tenant_requests
                    SET status = 'failed',
                        provision_status = 'failed',
                        notes = ?
                    WHERE id = ?
                    """,
                    (failed_note[:2000], request_id),
                )
                conn.commit()
    finally:
        conn.close()

    invalidate_runtime_caches("discovered_tenants", "tenant_activity")
    if ok:
        finalize_background_job_success(int(job.get("id") or 0), detail)
        audit_log("background_job.succeeded", "background_job", str(job.get("id") or 0), slug, detail[:500], actor=actor)
        try:
            notify_tenant_provisioned(payload=payload, actor=actor)
        except Exception:
            app.logger.exception("No se pudo emitir el aviso administrativo del CRM %s", slug)
    else:
        finalize_background_job_failure(int(job.get("id") or 0), detail_full)
        audit_log("background_job.failed", "background_job", str(job.get("id") or 0), slug, detail_full[:500], actor=actor)


def process_tenant_retention_purge_job(job: dict[str, Any]) -> None:
    payload = dict(job.get("payload") or {})
    subscription_id = int(payload.get("billing_subscription_id") or 0)
    slug = sanitize_slug(str(payload.get("slug") or ""))
    actor = {"id": 0, "role": "system", "partner_id": int(job.get("partner_id") or 0)}
    conn = db()
    try:
        row = conn.execute(
            """
            SELECT bs.*, tr.id AS request_id, tr.billing_subscription_id, tr.billing_account_id, tr.slug, tr.domain, tr.partner_id, tr.admin_email
            FROM billing_subscriptions bs
            INNER JOIN tenant_requests tr ON tr.billing_subscription_id = bs.id
            WHERE bs.id = ?
            LIMIT 1
            """,
            (subscription_id,),
        ).fetchone()
        if not row:
            finalize_background_job_failure(int(job.get("id") or 0), "No existe la suscripción asociada a la purga.")
            return
        retention_end = parse_utc_iso(str(row["retention_ends_at"] or ""))
        if str(row["status"] or "") != "cancelled" or retention_end is None or retention_end > utc_now():
            finalize_background_job_failure(int(job.get("id") or 0), "La retención todavía no ha vencido o el tenant ya no está cancelado.")
            return
        slug = sanitize_slug(str(row["slug"] or slug))
    finally:
        conn.close()

    stopped, stop_detail = tenant_action(STACK_ROOT, slug, "stop")
    if not stopped and "no encontrado" not in stop_detail.lower():
        detail = f"No se pudo suspender antes de purgar: {stop_detail}"
        finalize_background_job_failure(int(job.get("id") or 0), detail)
        audit_log("billing.retention_purge_failed", "tenant", slug, "", detail, actor=actor)
        return
    archived, archive_detail = archive_fichador_legal_records(STACK_ROOT, slug)
    if not archived:
        detail = f"No se pudo custodiar Fichador antes de purgar: {archive_detail}"
        finalize_background_job_failure(int(job.get("id") or 0), detail)
        audit_log("billing.retention_purge_failed", "tenant", slug, "", detail, actor=actor)
        return
    deleted, delete_detail = destroy_tenant_completely(STACK_ROOT, slug)
    if not deleted:
        detail = f"No se pudo purgar el tenant vencido: {delete_detail}"
        finalize_background_job_failure(int(job.get("id") or 0), detail)
        audit_log("billing.retention_purge_failed", "tenant", slug, "", detail, actor=actor)
        return

    conn = db()
    try:
        conn.execute("UPDATE billing_subscriptions SET status = 'purged', purged_at = CURRENT_TIMESTAMP WHERE id = ?", (subscription_id,))
        conn.execute("UPDATE tenant_requests SET billing_status = 'purged', provision_status = 'purged' WHERE billing_subscription_id = ?", (subscription_id,))
        conn.execute("UPDATE tenants SET billing_status = 'purged', status = 'deleted' WHERE request_id = ?", (int(row["request_id"] or 0),))
        send_billing_notification(
            conn,
            row,
            "retention_purged",
            f"Tenant {slug} eliminado tras el periodo de retención",
            f"El periodo de retención del tenant {slug} ha vencido y los datos operativos se han purgado. El servicio ya no puede recuperarse desde el panel.",
        )
        conn.commit()
    finally:
        conn.close()
    invalidate_runtime_caches("discovered_tenants", "tenant_activity")
    detail = f"Tenant purgado tras retención vencida. {archive_detail}. {delete_detail}"[:8000]
    finalize_background_job_success(int(job.get("id") or 0), detail)
    audit_log("billing.retention_purged", "tenant", slug, "", detail[:500], actor=actor)


def process_demo_provision_job(job: dict[str, Any]) -> None:
    payload = dict(job.get("payload") or {})
    demo_id = int(payload.get("demo_id") or 0)
    slug = sanitize_slug(payload.get("slug", ""))
    domain = str(payload.get("domain") or "").strip().lower()
    actor = {
        "id": int(job.get("owner_user_id") or 0),
        "email": str(payload.get("actor_email") or ""),
        "role": str(job.get("owner_role") or "partner"),
        "partner_id": int(job.get("partner_id") or 0),
    }
    if demo_id <= 0 or slug == "":
        detail = "Job demo inválido: falta demo_id o slug."
        finalize_background_job_failure(int(job.get("id") or 0), detail)
        audit_log("demo.job_failed", "demo", str(demo_id or ""), slug, detail, actor=actor)
        return

    credential_conn = db()
    try:
        integration_client = ensure_tenant_integration_client(credential_conn, slug)
    finally:
        credential_conn.close()
    ok, detail = provision_tenant_via_deployer(STACK_ROOT, payload, integration_client=integration_client)
    conn = db()
    try:
        if ok:
            expires_at = future_utc_iso(48)
            conn.execute(
                "UPDATE demo_tenants SET status = 'active', expires_at = ?, admin_password = NULL, last_error = NULL WHERE id = ?",
                (expires_at, demo_id),
            )
            upsert_tenant_registry(
                conn,
                partner_id=int(payload.get("partner_id") or 0),
                slug=slug,
                domain=domain,
                status="active",
                request_id=None,
                approval_status="accepted",
                billing_status="demo",
                billing_started_at=now_utc_iso(),
                next_payment_due_at=expires_at,
                notes="Tenant demo efímero (48h)",
                overwrite_domain=True,
                overwrite_notes=True,
            )
            conn.commit()
        else:
            cleanup_ok, cleanup_detail = cleanup_failed_tenant_artifacts(conn, slug, 0)
            detail_full = f"{detail}\n[Limpieza] {cleanup_detail}".strip()
            if not cleanup_ok:
                detail_full = f"{detail_full}\nLa limpieza automática dejó restos parciales.".strip()
            conn.execute(
                "UPDATE demo_tenants SET status = 'failed', admin_password = NULL, admin_password_encrypted = NULL, last_error = ? WHERE id = ?",
                (detail_full[:1500], demo_id),
            )
            conn.execute(
                "UPDATE background_jobs SET payload_json = ? WHERE id = ?",
                (serialize_job_payload(redact_provision_payload(payload)), int(job.get("id") or 0)),
            )
            conn.commit()
            detail = detail_full
    finally:
        conn.close()

    invalidate_runtime_caches("discovered_tenants", "tenant_activity")
    if ok:
        try:
            mail_ok, mail_detail = notify_demo_created(
                actor,
                slug,
                domain,
                str(payload.get("admin_email") or ""),
                str(payload.get("admin_password") or ""),
                expires_at,
            )
        except Exception as exc:
            mail_ok, mail_detail = False, str(exc)
        if not mail_ok:
            app.logger.error("Demo %s activo, pero no se pudo enviar el acceso: %s", slug, mail_detail)
        conn = db()
        try:
            conn.execute(
                "UPDATE background_jobs SET payload_json = ? WHERE id = ?",
                (serialize_job_payload(redact_provision_payload(payload)), int(job.get("id") or 0)),
            )
            conn.commit()
        finally:
            conn.close()
        result_detail = detail if mail_ok else f"{detail}\nAviso de acceso no enviado: {mail_detail[:500]}"
        finalize_background_job_success(int(job.get("id") or 0), result_detail)
        audit_log("demo.job_succeeded", "demo", str(demo_id), domain, "Demo creada en background", actor=actor)
    else:
        finalize_background_job_failure(int(job.get("id") or 0), detail)
        audit_log("demo.job_failed", "demo", str(demo_id), slug, detail[:500], actor=actor)


def process_stripe_webhook_job(job: dict[str, Any]) -> None:
    payload = dict(job.get("payload") or {})
    event_id = str(payload.get("stripe_event_id") or "").strip()
    attempt_no = max(1, int(payload.get("attempt_no") or 1))
    if not event_id:
        finalize_background_job_failure(int(job.get("id") or 0), "Job Stripe sin stripe_event_id")
        return
    conn = db()
    try:
        event_row = conn.execute(
            "SELECT stripe_event_id, event_type, payload_json, processing_status FROM billing_webhook_events WHERE stripe_event_id = ? LIMIT 1",
            (event_id,),
        ).fetchone()
        if not event_row:
            finalize_background_job_failure(int(job.get("id") or 0), f"Evento Stripe no encontrado: {event_id}")
            return
        if str(event_row["processing_status"] or "").lower() == "processed":
            finalize_background_job_success(int(job.get("id") or 0), "Evento Stripe ya procesado de forma idempotente")
            return
        conn.execute(
            "UPDATE billing_webhook_events SET processing_status = 'processing', error_detail = NULL WHERE stripe_event_id = ?",
            (event_id,),
        )
        conn.commit()
        event_payload = json.loads(str(event_row["payload_json"] or "{}"))
        event_data = stripe_object_value(stripe_object_value(event_payload, "data", {}), "object", {})
        process_stripe_webhook_event(event_id, str(event_row["event_type"] or ""), event_data, load_stripe_billing_config())
    except Exception as exc:
        detail = f"Intento {attempt_no}: {exc}"
        conn.rollback()
        try:
            conn.execute(
                "UPDATE billing_webhook_events SET processing_status = 'failed', error_detail = ? WHERE stripe_event_id = ?",
                (detail[:4000], event_id),
            )
            conn.commit()
        finally:
            conn.close()
        finalize_background_job_failure(int(job.get("id") or 0), detail)
        audit_log("stripe.webhook_failed", "billing_webhook_event", event_id, str(payload.get("event_type") or ""), detail, actor={"id": 0, "role": "system", "partner_id": 0})
        return
    finally:
        try:
            conn.close()
        except Exception:
            pass
    finalize_background_job_success(int(job.get("id") or 0), f"Evento Stripe procesado: {event_id}")
    audit_log("stripe.webhook_processed", "billing_webhook_event", event_id, str(payload.get("event_type") or ""), f"attempt={attempt_no}", actor={"id": 0, "role": "system", "partner_id": 0})


def process_tenant_pool_fill_job(job: dict[str, Any]) -> None:
    """Llena un slot de reserva. No hay cliente ni plazo: puede fallar sin
    afectar a nadie, y por eso no arrastra la maquinaria de reintentos ni de
    facturacion de un alta real."""
    payload = deserialize_job_payload(job.get("payload_json"))
    job_id = int(job.get("id") or 0)
    slot_id = int(payload.get("pool_slot_id") or 0)
    if slot_id <= 0:
        finalize_background_job_failure(job_id, "Job de pool invalido: falta pool_slot_id.")
        return

    ok, detail, resource_key = pool_fill_via_deployer(
        STACK_ROOT,
        modules_allowed=str(payload.get("modules_allowed") or ""),
    )
    conn = db()
    try:
        if ok and resource_key:
            conn.execute(
                "UPDATE tenant_pool_slots SET resource_key = ?, status = 'ready', filled_at = ?,"
                " crm_image = ?, last_error = NULL, updated_at = ? WHERE id = ?",
                (resource_key, now_utc_iso(), str(payload.get("crm_image") or ""), now_utc_iso(), slot_id),
            )
            conn.commit()
            finalize_background_job_success(job_id, f"Slot {resource_key} listo.")
            audit_log("tenant_pool.slot_ready", "tenant_pool_slot", str(slot_id), resource_key, "Slot de reserva disponible.")
        else:
            reason = detail if not ok else "El deploy no devolvio clave de recurso."
            conn.execute(
                "UPDATE tenant_pool_slots SET status = 'failed', last_error = ?, updated_at = ? WHERE id = ?",
                (reason[:2000], now_utc_iso(), slot_id),
            )
            conn.commit()
            finalize_background_job_failure(job_id, reason)
            audit_log("tenant_pool.slot_failed", "tenant_pool_slot", str(slot_id), resource_key or "", reason[:500])
    finally:
        conn.close()


def process_background_job(job: dict[str, Any]) -> None:
    job_type = str(job.get("job_type") or "").strip().lower()
    if job_type == "tenant_provision":
        process_tenant_provision_job(job)
        return
    if job_type == "tenant_pool_fill":
        process_tenant_pool_fill_job(job)
        return
    if job_type == "tenant_retention_purge":
        process_tenant_retention_purge_job(job)
        return
    if job_type == "demo_provision":
        process_demo_provision_job(job)
        return
    if job_type == "stripe_webhook":
        process_stripe_webhook_job(job)
        return
    finalize_background_job_failure(int(job.get("id") or 0), f"Tipo de job no soportado: {job_type}")


def background_job_worker_loop(stop_event: threading.Event | None = None) -> None:
    worker_id = f"cp-worker-{os.getpid()}-{threading.get_ident()}"
    while not (stop_event and stop_event.is_set()):
        try:
            process_billing_retention_cycle()
            process_demo_maintenance_cycle()
            process_tenant_pool_cycle()
            if stop_event and stop_event.is_set():
                break
            job = claim_next_background_job(worker_id)
            if not job:
                if stop_event:
                    stop_event.wait(BACKGROUND_JOB_WORKER_POLL_SECONDS)
                else:
                    time.sleep(BACKGROUND_JOB_WORKER_POLL_SECONDS)
                continue
            process_background_job(job)
        except Exception as exc:
            print(f"[control-plane] background worker error: {exc}")
            if stop_event:
                stop_event.wait(BACKGROUND_JOB_WORKER_POLL_SECONDS)
            else:
                time.sleep(BACKGROUND_JOB_WORKER_POLL_SECONDS)


def partner_parent_options(conn: Any, exclude_partner_id: int = 0, child_tier: Any = "bronze") -> list[dict[str, Any]]:
    if normalize_partner_tier(child_tier) == "gold":
        return []
    rows = conn.execute(
        """
        SELECT id, name, contact_email, tier
        FROM partners
        WHERE status = 'active'
          AND is_channel_active = 1
        ORDER BY name ASC, id ASC
        """
    ).fetchall()
    options: list[dict[str, Any]] = []
    child_rank = partner_tier_rank(child_tier)
    for row in rows:
        item = row_to_dict(row)
        item["tier"] = normalize_partner_tier(item.get("tier"))
        if int(item.get("id") or 0) == int(exclude_partner_id or 0):
            continue
        if partner_tier_rank(item["tier"]) <= child_rank:
            continue
        options.append(item)
    return options


def partner_creates_cycle(conn: Any, partner_id: int, parent_partner_id: int) -> bool:
    if partner_id <= 0 or parent_partner_id <= 0:
        return False
    current = parent_partner_id
    seen: set[int] = set()
    while current > 0 and current not in seen:
        if current == partner_id:
            return True
        seen.add(current)
        row = conn.execute("SELECT parent_partner_id FROM partners WHERE id = ? LIMIT 1", (current,)).fetchone()
        if not row:
            return False
        current = int(row["parent_partner_id"] or 0)
    return False


def validate_partner_parent_assignment(
    conn: Any,
    partner_id: int,
    tier: str,
    parent_partner_id: int,
) -> tuple[bool, str]:
    if normalize_partner_tier(tier) == "gold":
        if parent_partner_id > 0:
            return False, "Los partners Gold dependen de administración, no de otro partner"
        return True, ""
    if parent_partner_id <= 0:
        return True, ""
    parent = conn.execute("SELECT id, tier, status, is_channel_active FROM partners WHERE id = ? LIMIT 1", (parent_partner_id,)).fetchone()
    if not parent:
        return False, "Partner jefe no encontrado"
    parent_row = row_to_dict(parent)
    if str(parent_row.get("status") or "").strip().lower() != "active" or not bool(int(parent_row.get("is_channel_active") or 0)):
        return False, "El partner jefe no está activo en canal"
    if not can_parent_tier_manage(parent_row.get("tier"), tier):
        return False, "El tier del partner jefe debe ser superior"
    if partner_id > 0 and partner_creates_cycle(conn, partner_id, parent_partner_id):
        return False, "La jerarquía generaría un ciclo"
    return True, ""


def active_admin_contacts(conn: Any) -> list[dict[str, Any]]:
    rows = conn.execute(
        """
        SELECT id, email, role
        FROM users
        WHERE is_active = 1
          AND role IN ('superadmin', 'admin_global', 'admin')
        ORDER BY role ASC, id ASC
        """
    ).fetchall()
    return [row_to_dict(row) for row in rows]


def partner_billable_counts(conn: Any, partner_id: int) -> dict[str, int]:
    row = conn.execute(
        """
        SELECT
            SUM(CASE WHEN COALESCE(status, '') IN ('active', 'running') AND COALESCE(billing_status, '') = 'active' THEN 1 ELSE 0 END) AS billable_active,
            SUM(CASE WHEN COALESCE(status, '') != 'deleted' THEN 1 ELSE 0 END) AS total
        FROM tenants
        WHERE partner_id = ?
        """,
        (partner_id,),
    ).fetchone()
    return {
        "billable_active": int((row["billable_active"] if row and "billable_active" in row.keys() else 0) or 0),
        "total": int((row["total"] if row and "total" in row.keys() else 0) or 0),
    }


def partner_commission_snapshot(conn: Any, partner_id: int, tier: Any) -> dict[str, Any]:
    policy = commission_policy_for_tier(tier)
    direct_counts = partner_billable_counts(conn, partner_id)
    # The hierarchy remains readable for historical auditing, but new
    # liquidations only remunerate directly attributed customer tenants.
    indirect_billable = 0
    direct_estimated = float(direct_counts["billable_active"]) * COMMISSION_BASE_MONTHLY * float(policy["direct"])
    indirect_estimated = 0.0
    total_estimated = direct_estimated + indirect_estimated
    return {
        "direct_rate": float(policy["direct"]),
        "indirect_rate": 0.0,
        "direct_billable_active": direct_counts["billable_active"],
        "indirect_billable_active": indirect_billable,
        "base_monthly": COMMISSION_BASE_MONTHLY,
        "estimated_direct": direct_estimated,
        "estimated_indirect": indirect_estimated,
        "estimated_total": total_estimated,
        "estimated_direct_label": format_money(direct_estimated),
        "estimated_indirect_label": format_money(indirect_estimated),
        "estimated_total_label": format_money(total_estimated),
    }


def generate_commission_ledger_for_period(conn: Any, period_month: str) -> dict[str, int]:
    target_period = normalize_period_month(period_month)
    partners = conn.execute(
        """
        SELECT id, tier, status, is_channel_active
        FROM partners
        WHERE status = 'active'
          AND is_channel_active = 1
        ORDER BY id ASC
        """
    ).fetchall()
    created = 0
    updated = 0
    for row in partners:
        partner_id = int(row["id"] or 0)
        tier = normalize_partner_tier(row["tier"])
        snapshot = partner_commission_snapshot(conn, partner_id, tier)
        existing = conn.execute(
            "SELECT id, status FROM partner_commission_ledger WHERE period_month = ? AND partner_id = ? LIMIT 1",
            (target_period, partner_id),
        ).fetchone()
        payload = (
            target_period,
            partner_id,
            tier,
            snapshot["direct_billable_active"],
            snapshot["indirect_billable_active"],
            COMMISSION_BASE_MONTHLY,
            snapshot["direct_rate"],
            snapshot["indirect_rate"],
            snapshot["estimated_direct"],
            snapshot["estimated_indirect"],
            snapshot["estimated_total"],
        )
        if existing:
            # Historical periods are immutable, including unpaid ledgers that
            # may contain a former indirect commission.
            continue
        else:
            conn.execute(
                """
                INSERT INTO partner_commission_ledger (
                    period_month, partner_id, tier,
                    direct_billable_active, indirect_billable_active,
                    base_monthly_value, direct_rate, indirect_rate,
                    amount_direct, amount_indirect, amount_total, status
                )
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending')
                """,
                payload,
            )
            created += 1
    conn.commit()
    return {"created": created, "updated": updated, "period_month": target_period}


def list_commission_ledger_rows(conn: Any, where_sql: str = "", params: tuple[Any, ...] = ()) -> list[dict[str, Any]]:
    query = """
        SELECT
            l.*,
            p.name AS partner_name,
            p.contact_email AS partner_email
        FROM partner_commission_ledger l
        LEFT JOIN partners p ON p.id = l.partner_id
    """
    if where_sql:
        query += f" {where_sql}"
    query += " ORDER BY l.period_month DESC, l.amount_total DESC, l.id DESC"
    rows = conn.execute(query, params).fetchall()
    out = [row_to_dict(row) for row in rows]
    for item in out:
        item["amount_direct_label"] = format_money(float(item.get("amount_direct") or 0))
        item["amount_indirect_label"] = format_money(float(item.get("amount_indirect") or 0))
        item["amount_total_label"] = format_money(float(item.get("amount_total") or 0))
    return out


def commission_ledger_totals(rows: list[dict[str, Any]]) -> dict[str, str]:
    pending = 0.0
    paid = 0.0
    total = 0.0
    for item in rows:
        amount = float(item.get("amount_total") or 0)
        total += amount
        if str(item.get("status") or "").strip().lower() == "paid":
            paid += amount
        else:
            pending += amount
    return {
        "pending_label": format_money(pending),
        "paid_label": format_money(paid),
        "total_label": format_money(total),
    }


def tenant_commercial_stage(tenant: dict[str, Any]) -> str:
    billing_status = str(tenant.get("billing_status") or "").strip().lower()
    approval_status = str(tenant.get("approval_status") or "").strip().lower()
    status = str(tenant.get("status") or "").strip().lower()
    if billing_status == "demo":
        return "demo"
    if approval_status == "accepted" and billing_status == "active" and status in {"active", "running"}:
        return "production"
    return "trial"


def tenant_stage_counts(tenants: list[dict[str, Any]]) -> dict[str, int]:
    counts = {"trial": 0, "demo": 0, "production": 0}
    for tenant in tenants:
        stage = tenant_commercial_stage(tenant)
        counts[stage] = counts.get(stage, 0) + 1
    return counts


def enrich_partner_direct_tenants(conn: Any, tenants: list[dict[str, Any]], partner_id: int) -> list[dict[str, Any]]:
    tenant_slugs = [sanitize_slug(str(tenant.get("slug") or "")) for tenant in tenants]
    tenant_slugs = [slug for slug in tenant_slugs if slug]
    if not tenant_slugs:
        return tenants
    requests = conn.execute(
        f"""
        SELECT slug, admin_name, admin_email, billing_status, trial_ends_at,
               legacy_billing_starts_at, next_payment_due_at
        FROM tenant_requests
        WHERE slug IN ({','.join('?' for _ in tenant_slugs)})
        ORDER BY id DESC
        """,
        tuple(tenant_slugs),
    ).fetchall()
    latest_request_by_slug: dict[str, dict[str, Any]] = {}
    for row in requests:
        slug = str(row["slug"] or "")
        if slug and slug not in latest_request_by_slug:
            latest_request_by_slug[slug] = row_to_dict(row)

    enriched: list[dict[str, Any]] = []
    now = utc_now()
    for tenant in tenants:
        item = dict(tenant)
        slug = str(item.get("slug") or "")
        summary = tenant_support_summary(STACK_ROOT, slug) if slug else None
        req = latest_request_by_slug.get(slug, {})
        item["commercial_stage"] = tenant_commercial_stage(item)
        item["app_url"] = str((summary or {}).get("app_url") or (f"https://{item.get('domain')}" if item.get("domain") else "")).strip()
        item["admin_name"] = str((summary or {}).get("admin_name") or req.get("admin_name") or "").strip()
        item["admin_email"] = str((summary or {}).get("admin_email") or req.get("admin_email") or "").strip()
        item["admin_mobile"] = str((summary or {}).get("admin_mobile") or "").strip()
        item["client_billing_status"] = str(item.get("billing_status") or req.get("billing_status") or "pending").strip().lower()
        trial_end = parse_utc_iso(str(req.get("trial_ends_at") or ""))
        scheduled_start = parse_utc_iso(str(req.get("legacy_billing_starts_at") or ""))
        item["client_next_milestone"] = str(req.get("next_payment_due_at") or item.get("next_payment_due_at") or "").strip()
        item["client_deadline_label"] = ""
        item["client_deadline_tone"] = "unknown"
        if item["client_billing_status"] == "trialing" and trial_end:
            seconds = max(0, int((trial_end - now).total_seconds()))
            days = (seconds + 86399) // 86400
            item["client_deadline_label"] = "Prueba finalizada" if days == 0 else f"{days} día{'s' if days != 1 else ''} de prueba"
            item["client_deadline_tone"] = "failed" if days == 0 else "pending" if days <= 3 else "active"
            item["client_next_milestone"] = trial_end.strftime("%Y-%m-%d %H:%M:%S")
        elif item["client_billing_status"] == "billing_scheduled" and scheduled_start:
            item["client_deadline_label"] = f"Pago disponible {scheduled_start.strftime('%d/%m/%Y')}"
            item["client_deadline_tone"] = "pending"
            item["client_next_milestone"] = scheduled_start.strftime("%Y-%m-%d %H:%M:%S")
        enriched.append(item)
    return enriched


def list_partner_rows(conn: Any) -> list[dict[str, Any]]:
    admin_contacts = active_admin_contacts(conn)
    rows = conn.execute(
        """
        SELECT
            p.*,
            u.id AS user_id,
            u.email AS user_email,
            u.is_active AS user_is_active,
            pp.name AS parent_partner_name,
            pp.contact_email AS parent_partner_email,
            pp.mobile_phone AS parent_partner_phone,
            pp.tier AS parent_partner_tier,
            (
                SELECT COUNT(1)
                FROM partners c
                WHERE c.parent_partner_id = p.id
            ) AS child_partners_count,
            (
                SELECT COUNT(1)
                FROM tenants t
                WHERE t.partner_id = p.id
                  AND COALESCE(t.status, '') != 'deleted'
            ) AS direct_tenants_count
        FROM partners p
        LEFT JOIN users u
            ON u.id = (
                SELECT MIN(linked_user.id)
                FROM users linked_user
                WHERE linked_user.partner_id = p.id
            )
        LEFT JOIN partners pp
            ON pp.id = p.parent_partner_id
        ORDER BY p.id DESC
        """
    ).fetchall()
    out = [row_to_dict(row) for row in rows]
    for item in out:
        item["tier"] = normalize_partner_tier(item.get("tier"))
        item["parent_partner_tier"] = normalize_partner_tier(item.get("parent_partner_tier"))
        if item["tier"] == "gold":
            item["boss_scope"] = "admins"
            item["parent_partner_name"] = "Administración central"
            item["parent_partner_email"] = ", ".join(str(admin.get("email") or "") for admin in admin_contacts[:3] if str(admin.get("email") or ""))
            item["parent_partner_phone"] = ""
            item["parent_partner_tier"] = "gold"
        else:
            item["boss_scope"] = "partner"
        item["commission"] = partner_commission_snapshot(conn, int(item.get("id") or 0), item["tier"])
    return out


def list_admin_account_rows(conn: Any) -> list[dict[str, Any]]:
    rows = conn.execute(
        """
        SELECT
            u.*,
            p.name AS partner_name,
            p.tier AS partner_tier,
            p.status AS partner_status,
            p.is_channel_active,
            p.parent_partner_id,
            pp.name AS parent_partner_name,
            (
                SELECT COUNT(1)
                FROM tenants t
                WHERE t.partner_id = p.id
                  AND COALESCE(t.status, '') != 'deleted'
            ) AS attributed_tenants_count
        FROM users u
        LEFT JOIN partners p ON p.id = u.partner_id
        LEFT JOIN partners pp ON pp.id = p.parent_partner_id
        ORDER BY u.id DESC
        """
    ).fetchall()
    accounts = [row_to_dict(row) for row in rows]
    roles_by_user: dict[int, set[str]] = {}
    try:
        for role_row in conn.execute("SELECT user_id, role FROM control_plane_user_roles ORDER BY user_id, role").fetchall():
            roles_by_user.setdefault(int(role_row["user_id"]), set()).add(str(role_row["role"] or "").strip().lower())
    except Exception:
        roles_by_user = {}

    customer_names: dict[int, str] = {}
    owned_tenant_counts: dict[int, int] = {}
    try:
        customer_names = {
            int(row["user_id"]): str(row["display_name"] or "").strip()
            for row in conn.execute("SELECT user_id, display_name FROM control_plane_customer_profiles").fetchall()
        }
        owned_tenant_counts = {
            int(row["user_id"]): int(row["total"] or 0)
            for row in conn.execute(
                "SELECT user_id, COUNT(1) AS total FROM tenant_account_memberships GROUP BY user_id"
            ).fetchall()
        }
    except Exception:
        # Compatibilidad durante el despliegue ordenado de la migración 0026.
        customer_names = {}
        owned_tenant_counts = {}

    for account in accounts:
        user_id = int(account.get("id") or 0)
        roles = roles_by_user.get(user_id, set())
        roles.add(normalize_role(account.get("role")))
        capabilities = {admin_account_capability(role) for role in roles if role}
        account["roles"] = sorted(role for role in roles if role)
        account["capabilities"] = sorted(capabilities, key=lambda item: {"admin": 0, "partner": 1, "customer": 2}.get(item, 9))
        account["account_type"] = admin_account_capability(account.get("role"))
        account["partner_tier"] = normalize_partner_tier(account.get("partner_tier")) if int(account.get("partner_id") or 0) > 0 else ""
        account["customer_name"] = customer_names.get(user_id, "")
        account["owned_tenants_count"] = owned_tenant_counts.get(user_id, 0)
        account["attributed_tenants_count"] = int(account.get("attributed_tenants_count") or 0)
    return accounts


def get_partner_channel_profile(conn: Any, partner_id: int) -> dict[str, Any] | None:
    admin_contacts = active_admin_contacts(conn)
    row = conn.execute(
        """
        SELECT
            p.*,
            pp.name AS parent_partner_name,
            pp.contact_email AS parent_partner_email,
            pp.mobile_phone AS parent_partner_phone,
            pp.tier AS parent_partner_tier
        FROM partners p
        LEFT JOIN partners pp ON pp.id = p.parent_partner_id
        WHERE p.id = ?
        LIMIT 1
        """,
        (partner_id,),
    ).fetchone()
    if not row:
        return None
    item = row_to_dict(row)
    item["tier"] = normalize_partner_tier(item.get("tier"))
    item["parent_partner_tier"] = normalize_partner_tier(item.get("parent_partner_tier"))
    if item["tier"] == "gold":
        item["boss_scope"] = "admins"
        item["parent_partner_name"] = "Administración central"
        item["parent_partner_email"] = ", ".join(str(admin.get("email") or "") for admin in admin_contacts[:3] if str(admin.get("email") or ""))
        item["parent_partner_phone"] = ""
        item["parent_partner_tier"] = "gold"
    else:
        item["boss_scope"] = "partner"
    item["admin_contacts"] = admin_contacts
    item["commission"] = partner_commission_snapshot(conn, partner_id, item["tier"])
    return item


def get_partner_children_summary(conn: Any, partner_id: int, parent_tier: Any = "bronze") -> list[dict[str, Any]]:
    rows = conn.execute(
        """
        SELECT
            c.id,
            c.name,
            c.contact_email,
            c.mobile_phone,
            c.tier,
            c.status,
            c.is_channel_active,
            (
                SELECT MIN(linked_user.id)
                FROM users linked_user
                WHERE linked_user.partner_id = c.id
            ) AS user_id,
            (
                SELECT COUNT(1)
                FROM tenants t
                WHERE t.partner_id = c.id
                  AND COALESCE(t.status, '') != 'deleted'
                  AND COALESCE(t.billing_status, '') = 'demo'
            ) AS tenants_demo,
            (
                SELECT COUNT(1)
                FROM tenants t
                WHERE t.partner_id = c.id
                  AND NOT (
                    COALESCE(t.approval_status, '') = 'accepted'
                    AND COALESCE(t.billing_status, '') = 'active'
                    AND COALESCE(t.status, '') IN ('active', 'running')
                  )
                  AND COALESCE(t.billing_status, '') != 'demo'
                  AND COALESCE(t.status, '') != 'deleted'
            ) AS tenants_trial,
            (
                SELECT COUNT(1)
                FROM tenants t
                WHERE t.partner_id = c.id
                  AND COALESCE(t.approval_status, '') = 'accepted'
                  AND COALESCE(t.billing_status, '') = 'active'
                  AND COALESCE(t.status, '') IN ('active', 'running')
            ) AS tenants_production,
            (
                SELECT COUNT(1)
                FROM tenants t
                WHERE t.partner_id = c.id
                  AND COALESCE(t.status, '') != 'deleted'
            ) AS tenants_total,
            (
                SELECT COUNT(1)
                FROM tenants t
                WHERE t.partner_id = c.id
                  AND COALESCE(t.status, '') IN ('active', 'running')
                  AND COALESCE(t.billing_status, '') = 'active'
            ) AS billable_active,
            (
                SELECT COUNT(1)
                FROM tenants t
                WHERE t.partner_id = c.id
                  AND COALESCE(t.status, '') IN ('active', 'running')
            ) AS tenants_active,
            (
                SELECT COUNT(1)
                FROM demo_tenants d
                WHERE d.partner_id = c.id
                  AND d.status = 'active'
                  AND d.expires_at > ?
            ) AS demos_active
        FROM partners c
        WHERE c.parent_partner_id = ?
        ORDER BY c.name ASC, c.id ASC
        """,
        (now_utc_iso(), partner_id),
    ).fetchall()
    out = [row_to_dict(row) for row in rows]
    parent_policy = commission_policy_for_tier(parent_tier)
    for item in out:
        item["tier"] = normalize_partner_tier(item.get("tier"))
        commission_estimated = float(int(item.get("billable_active") or 0)) * COMMISSION_BASE_MONTHLY * float(parent_policy["indirect"])
        item["commission_estimated"] = commission_estimated
        item["commission_estimated_label"] = format_money(commission_estimated)
    return out


def summarize_rows_by_month(rows: list[dict[str, Any]], field: str) -> dict[str, int]:
    counts: dict[str, int] = {}
    for item in rows:
        raw = str(item.get(field) or "").strip()
        if len(raw) < 7:
            continue
        month = raw[:7]
        counts[month] = counts.get(month, 0) + 1
    return dict(sorted(counts.items()))


def build_admin_channel_charts(conn: Any) -> dict[str, Any]:
    partners = [
        row_to_dict(row)
        for row in conn.execute("SELECT id, tier, created_at FROM partners ORDER BY id ASC").fetchall()
    ]
    tenants = [row_to_dict(row) for row in conn.execute("SELECT partner_id, status, created_at FROM tenants ORDER BY id ASC").fetchall()]

    tier_counts = {"gold": 0, "silver": 0, "bronze": 0}
    tenants_by_tier = {"gold": 0, "silver": 0, "bronze": 0}
    active_tenants_by_tier = {"gold": 0, "silver": 0, "bronze": 0}
    partner_by_id = {int(item["id"]): item for item in partners}

    for item in partners:
        tier = normalize_partner_tier(item.get("tier"))
        tier_counts[tier] += 1

    for tenant in tenants:
        partner_id = int(tenant.get("partner_id") or 0)
        partner = partner_by_id.get(partner_id)
        if not partner:
            continue
        tier = normalize_partner_tier(partner.get("tier"))
        tenants_by_tier[tier] += 1
        if str(tenant.get("status") or "").strip().lower() in {"active", "running"}:
            active_tenants_by_tier[tier] += 1

    partner_monthly = summarize_rows_by_month(partners, "created_at")
    tenant_monthly = summarize_rows_by_month(tenants, "created_at")
    growth_labels = list(dict.fromkeys(list(partner_monthly.keys()) + list(tenant_monthly.keys())))
    return {
        "partner_tiers": {
            "labels": ["Gold", "Silver", "Bronze"],
            "values": [tier_counts["gold"], tier_counts["silver"], tier_counts["bronze"]],
        },
        "tenant_ownership": {
            "labels": ["Gold", "Silver", "Bronze"],
            "totals": [tenants_by_tier["gold"], tenants_by_tier["silver"], tenants_by_tier["bronze"]],
            "active": [active_tenants_by_tier["gold"], active_tenants_by_tier["silver"], active_tenants_by_tier["bronze"]],
        },
        "growth": {
            "labels": growth_labels,
            "partners": [partner_monthly.get(label, 0) for label in growth_labels],
            "tenants": [tenant_monthly.get(label, 0) for label in growth_labels],
        },
    }


def admin_overview_stats(conn: Any) -> dict[str, Any]:
    try:
        row = conn.execute(
            """
            SELECT
                (SELECT COUNT(1) FROM partners) AS partners,
                (
                    SELECT COUNT(DISTINCT u.id)
                    FROM users u
                    LEFT JOIN control_plane_user_roles ur ON ur.user_id = u.id
                    WHERE LOWER(COALESCE(u.role, '')) IN ('superadmin', 'admin_global', 'admin')
                       OR LOWER(COALESCE(ur.role, '')) IN ('superadmin', 'admin_global', 'admin')
                ) AS admins,
                (
                    SELECT COUNT(1)
                    FROM demo_tenants
                    WHERE status = 'active' AND expires_at > UTC_TIMESTAMP()
                ) AS demos_active,
                (
                    SELECT COUNT(1)
                    FROM tenant_requests
                    WHERE LOWER(COALESCE(status, '')) = 'pending'
                ) AS requests_pending,
                (SELECT COUNT(1) FROM tenants) AS tenants,
                (
                    SELECT COUNT(1)
                    FROM tenants
                    WHERE LOWER(COALESCE(status, '')) IN ('running', 'active')
                ) AS tenants_active
            """
        ).fetchone()
        values = row_to_dict(row) if row else {}
    except Exception:
        values = {
            "partners": int(conn.execute("SELECT COUNT(1) AS total FROM partners").fetchone()["total"] or 0),
            "admins": int(conn.execute("SELECT COUNT(1) AS total FROM users WHERE role IN ('superadmin', 'admin_global', 'admin')").fetchone()["total"] or 0),
            "demos_active": int(conn.execute("SELECT COUNT(1) AS total FROM demo_tenants WHERE status = 'active' AND expires_at > ?", (now_utc_iso(),)).fetchone()["total"] or 0),
            "requests_pending": int(conn.execute("SELECT COUNT(1) AS total FROM tenant_requests WHERE status = 'pending'").fetchone()["total"] or 0),
            "tenants": int(conn.execute("SELECT COUNT(1) AS total FROM tenants").fetchone()["total"] or 0),
            "tenants_active": int(conn.execute("SELECT COUNT(1) AS total FROM tenants WHERE status IN ('running', 'active')").fetchone()["total"] or 0),
        }
    return {
        "partners": int(values.get("partners") or 0),
        "admins": int(values.get("admins") or 0),
        "demos_active": int(values.get("demos_active") or 0),
        "requests_pending": int(values.get("requests_pending") or 0),
        "tenants": int(values.get("tenants") or 0),
        "tenants_active": int(values.get("tenants_active") or 0),
        "activity_risk": None,
    }


def list_admin_partner_options(conn: Any) -> list[dict[str, Any]]:
    rows = conn.execute(
        "SELECT id, name, contact_email, tier FROM partners ORDER BY name ASC, id ASC"
    ).fetchall()
    return [row_to_dict(row) for row in rows]


def build_partner_channel_charts(
    partner_profile: dict[str, Any] | None,
    child_partners: list[dict[str, Any]],
    tenants: list[dict[str, Any]],
    demos: list[dict[str, Any]],
) -> dict[str, Any]:
    child_tier_counts = {"gold": 0, "silver": 0, "bronze": 0}
    child_tenants_total = 0
    child_tenants_active = 0
    child_demos_active = 0
    for child in child_partners:
        tier = normalize_partner_tier(child.get("tier"))
        child_tier_counts[tier] += 1
        child_tenants_total += int(child.get("tenants_total") or 0)
        child_tenants_active += int(child.get("tenants_active") or 0)
        child_demos_active += int(child.get("demos_active") or 0)

    direct_active = sum(1 for item in tenants if str(item.get("status") or "").strip().lower() in {"active", "running"})
    direct_stopped = sum(1 for item in tenants if str(item.get("status") or "").strip().lower() in {"stopped", "failed", "deleted"})
    demo_active = sum(1 for item in demos if str(item.get("display_status") or "") == "active")
    demo_expired = sum(1 for item in demos if str(item.get("display_status") or "") == "expired")
    demo_failed = sum(1 for item in demos if str(item.get("display_status") or "") == "failed")
    direct_stage_counts = tenant_stage_counts(tenants)
    child_trial = sum(int(item.get("tenants_trial") or 0) for item in child_partners)
    child_demo = sum(int(item.get("tenants_demo") or 0) for item in child_partners)
    child_production = sum(int(item.get("tenants_production") or 0) for item in child_partners)

    direct_monthly = summarize_rows_by_month(tenants, "created_at")
    return {
        "child_tiers": {
            "labels": ["Gold", "Silver", "Bronze"],
            "values": [child_tier_counts["gold"], child_tier_counts["silver"], child_tier_counts["bronze"]],
        },
        "network_mix": {
            "labels": ["Directos", "Red"],
            "tenants_total": [len(tenants), child_tenants_total],
            "tenants_active": [direct_active, child_tenants_active],
            "demos_active": [demo_active, child_demos_active],
        },
        "commercial_funnel": {
            "labels": ["Prueba", "Demo", "Producción"],
            "direct": [direct_stage_counts["trial"], direct_stage_counts["demo"], direct_stage_counts["production"]],
            "network": [child_trial, child_demo, child_production],
        },
        "demo_status": {
            "labels": ["Activas", "Expiradas", "Fallidas"],
            "values": [demo_active, demo_expired, demo_failed],
        },
        "direct_growth": {
            "labels": list(direct_monthly.keys()),
            "values": [direct_monthly[key] for key in direct_monthly.keys()],
        },
        "profile": {
            "tier": normalize_partner_tier((partner_profile or {}).get("tier")),
        },
    }


def demo_public_domain(slot_slug: str) -> str:
    return f"{slot_slug}.{TENANT_DOMAIN_SUFFIX}"


def demo_admin_email(slot_slug: str) -> str:
    return f"{slot_slug}@{TENANT_DOMAIN_SUFFIX}"


def all_demo_module_slugs() -> list[str]:
    return sorted({str(item.get("slug") or "").strip().lower() for item in load_module_catalog() if str(item.get("slug") or "").strip()})


def _demo_credentials_key() -> bytes:
    secret = str(os.environ.get("CP_SECRET_KEY") or app.secret_key or "").strip()
    if secret == "":
        raise RuntimeError("CP_SECRET_KEY es obligatorio para proteger las credenciales demo.")
    return hashlib.sha256(b"nexgestion:demo-credentials:v1:" + secret.encode("utf-8")).digest()


def encrypt_demo_password(password: str, slot_slug: str) -> str:
    password = str(password or "")
    slot_slug = sanitize_slug(str(slot_slug or ""))
    if password == "" or slot_slug == "":
        return ""
    try:
        from cryptography.hazmat.primitives.ciphers.aead import AESGCM
    except ImportError as exc:
        raise RuntimeError("Falta la dependencia cryptography para proteger las credenciales demo.") from exc
    nonce = os.urandom(12)
    ciphertext = AESGCM(_demo_credentials_key()).encrypt(nonce, password.encode("utf-8"), slot_slug.encode("utf-8"))
    encoded = base64.urlsafe_b64encode(nonce + ciphertext).decode("ascii")
    return f"v1:{encoded}"


def decrypt_demo_password(ciphertext: str, slot_slug: str) -> str:
    ciphertext = str(ciphertext or "").strip()
    slot_slug = sanitize_slug(str(slot_slug or ""))
    if not ciphertext.startswith("v1:") or slot_slug == "":
        return ""
    try:
        from cryptography.hazmat.primitives.ciphers.aead import AESGCM

        raw = base64.urlsafe_b64decode(ciphertext[3:].encode("ascii"))
        if len(raw) <= 12:
            return ""
        password = AESGCM(_demo_credentials_key()).decrypt(raw[:12], raw[12:], slot_slug.encode("utf-8"))
        return password.decode("utf-8")
    except Exception:
        app.logger.warning("No se pudo descifrar la credencial del demo %s.", slot_slug)
        return ""


def list_demo_rows(
    conn: Any,
    where_sql: str = "",
    params: tuple[Any, ...] = (),
    *,
    include_credentials: bool = False,
) -> list[dict[str, Any]]:
    query = """
        SELECT
            d.*,
            u.email AS owner_email,
            p.name AS partner_name
        FROM demo_tenants d
        LEFT JOIN users u ON u.id = d.owner_user_id
        LEFT JOIN partners p ON p.id = d.partner_id
    """
    if where_sql:
        query += f" {where_sql}"
    query += " ORDER BY d.id DESC"
    rows = conn.execute(query, params).fetchall()
    out = [row_to_dict(row) for row in rows]
    for item in out:
        expires_at = str(item.get("expires_at") or "")
        raw_status = str(item.get("status") or "").strip().lower() or "active"
        computed_status = raw_status
        if raw_status in {"queued", "running"}:
            computed_status = "creating"
        expires_dt = parse_utc_iso(expires_at)
        if raw_status == "active" and expires_dt and expires_dt <= utc_now():
            computed_status = "expired"
        item["display_status"] = computed_status
        item["remaining_label"] = remaining_label(expires_at)
        if include_credentials and computed_status in {"creating", "active"}:
            password = decrypt_demo_password(item.get("admin_password_encrypted", ""), item.get("slot_slug", ""))
            if password == "" and raw_status in {"queued", "running"}:
                password = str(item.get("admin_password") or "").strip()
            if password:
                item["credential_password"] = password
        # Las credenciales sólo se exponen mediante la lectura explícita del panel
        # Partner propietario; nunca forman parte de la fila genérica ni del admin.
        item.pop("admin_password", None)
        item.pop("admin_password_encrypted", None)
    return out


def filter_demo_rows_by_status(rows: list[dict[str, Any]], status_filter: str) -> list[dict[str, Any]]:
    normalized = (status_filter or "all").strip().lower()
    if normalized in {"", "all"}:
        return rows
    return [item for item in rows if str(item.get("display_status") or "").strip().lower() == normalized]


def demo_status_counts(rows: list[dict[str, Any]]) -> dict[str, int]:
    counts = {"all": len(rows), "creating": 0, "active": 0, "expired": 0, "failed": 0, "purged": 0}
    for item in rows:
        status = str(item.get("display_status") or "").strip().lower()
        if status in counts:
            counts[status] += 1
    return counts


def active_partner_demo_count(conn: Any, partner_id: int) -> int:
    cleanup_expired_demos_inline()
    sync_missing_demo_artifacts_inline()
    row = conn.execute(
        """
        SELECT COUNT(1) AS total
        FROM demo_tenants
        WHERE partner_id = ?
          AND status IN ('queued', 'running', 'active')
          AND expires_at > ?
        """,
        (partner_id, now_utc_iso()),
    ).fetchone()
    return int((row["total"] if row and "total" in row.keys() else 0) or 0)


def next_demo_slot(conn: Any) -> str:
    cleanup_expired_demos_inline()
    sync_missing_demo_artifacts_inline()
    for idx in range(0, 50):
        slot = "demo" if idx == 0 else f"demo{idx}"
        active = conn.execute(
            """
            SELECT id
            FROM demo_tenants
            WHERE slot_slug = ?
              AND status IN ('queued', 'running', 'active')
              AND expires_at > ?
            LIMIT 1
            """,
            (slot, now_utc_iso()),
        ).fetchone()
        tenant_dir = STACK_ROOT / "tenants" / slot
        if active is None and not tenant_dir.exists():
            return slot
    raise RuntimeError("No hay slots demo libres entre demo y demo49")


def notify_demo_created(
    actor: dict[str, Any],
    slot_slug: str,
    domain: str,
    login_email: str,
    password: str,
    expires_at: str,
) -> tuple[bool, str]:
    conn = db()
    try:
        admins = conn.execute(
            """
            SELECT email
            FROM users
            WHERE is_active = 1
              AND role IN ('superadmin', 'admin_global', 'admin')
            ORDER BY id ASC
            """
        ).fetchall()
    finally:
        conn.close()

    sent_to: list[str] = []
    actor_email = str(actor.get("email") or "").strip().lower()
    if actor_email:
        sent_to.append(actor_email)
    for row in admins:
        email = str(row["email"] or "").strip().lower()
        if email == "":
            continue
        if email in sent_to:
            continue
        sent_to.append(email)
    if not sent_to:
        return False, "No hay destinatarios de acceso configurados."

    failures: list[str] = []
    for email in sent_to:
        sent_ok, detail = smtp_send_from_tools(
            email,
            "Nuevo demo NEXGestion desplegado",
            "\n".join(
                [
                    f"Actor: {actor.get('email', '-')}",
                    f"Slot: {slot_slug}",
                    f"URL: https://{domain}",
                    f"Login: {login_email}",
                    f"Password: {password}",
                    f"Expira: {expires_at} UTC",
                ]
            ),
        )
        if not sent_ok:
            failures.append(f"{email}: {detail}")
    if failures:
        return False, "; ".join(failures)
    return True, "ok"


def notify_tenant_provisioned(*, payload: dict[str, Any], actor: dict[str, Any]) -> None:
    """Avisa a administración de un CRM creado desde cualquier flujo comercial.

    El aviso no contiene contraseñas ni secretos: las credenciales sólo se
    entregan al propietario por el canal de bienvenida correspondiente.
    """
    conn = db()
    try:
        rows = conn.execute(
            """
            SELECT email
            FROM users
            WHERE is_active = 1
              AND role IN ('superadmin', 'admin_global', 'admin')
            ORDER BY id ASC
            """
        ).fetchall()
    finally:
        conn.close()

    recipients = sorted(
        {
            str(row["email"] or "").strip().lower()
            for row in rows
            if str(row["email"] or "").strip()
        }
    )
    if not recipients:
        app.logger.warning("CRM %s creado sin destinatarios administrativos activos.", payload.get("slug", ""))
        return

    slug = sanitize_slug(str(payload.get("slug") or ""))
    domain = str(payload.get("domain") or "").strip().lower()
    owner_email = str(payload.get("admin_email") or payload.get("notify_email_to") or "").strip().lower()
    request_id = int(payload.get("request_id") or 0)
    actor_role = str(actor.get("role") or "system").strip().lower() or "system"
    body = "\n".join(
        [
            "Se ha desplegado un nuevo CRM desde Control Plane.",
            f"Tenant: {slug or '-'}",
            f"URL: https://{domain}" if domain else "URL: -",
            f"Propietario: {owner_email or '-'}",
            f"Solicitud: {request_id or '-'}",
            f"Origen: {actor_role}",
            "Las credenciales no se incluyen en este aviso.",
        ]
    )
    for email in recipients:
        sent_ok, detail = smtp_send_from_tools(email, "Nuevo CRM NEXGestion desplegado", body)
        if not sent_ok:
            app.logger.error("No se pudo avisar a administración del CRM %s (%s): %s", slug, email, detail)


def cleanup_expired_demos_inline() -> int:
    conn = db()
    expired = conn.execute(
        """
        SELECT id, tenant_slug, slot_slug
        FROM demo_tenants
        WHERE status = 'active'
          AND expires_at <= ?
        ORDER BY id ASC
        """,
        (now_utc_iso(),),
    ).fetchall()
    conn.close()
    if not expired:
        return 0
    purged = 0
    for row in expired:
        slug = str(row["tenant_slug"] or row["slot_slug"] or "").strip()
        ok, detail = destroy_tenant_completely(STACK_ROOT, slug)
        conn = db()
        try:
            conn.execute(
                "UPDATE demo_tenants SET status = ?, purged_at = ?, admin_password = NULL, admin_password_encrypted = NULL, last_error = ? WHERE id = ?",
                ("purged" if ok else "failed", now_utc_iso(), None if ok else detail[:1500], row["id"]),
            )
            if ok:
                conn.execute("DELETE FROM tenant_requests WHERE slug = ?", (slug,))
                conn.execute("DELETE FROM tenants WHERE slug = ?", (slug,))
                purged += 1
            conn.commit()
        finally:
            conn.close()
    invalidate_runtime_caches("discovered_tenants", "tenant_activity")
    return purged


def sync_missing_demo_artifacts_inline() -> int:
    conn = db()
    rows = conn.execute(
        """
        SELECT id, tenant_slug, slot_slug
        FROM demo_tenants
        WHERE status = 'active'
        ORDER BY id ASC
        """
    ).fetchall()
    missing: list[tuple[int, str]] = []
    for row in rows:
        slug = str(row["tenant_slug"] or row["slot_slug"] or "").strip()
        if slug and not (STACK_ROOT / "tenants" / slug).exists():
            missing.append((int(row["id"] or 0), slug))
    if not missing:
        conn.close()
        return 0
    try:
        for demo_id, slug in missing:
            conn.execute(
                "UPDATE demo_tenants SET status = 'purged', purged_at = ?, admin_password = NULL, admin_password_encrypted = NULL, last_error = ? WHERE id = ?",
                (now_utc_iso(), "Purga detectada automáticamente: falta el directorio local del demo.", demo_id),
            )
            conn.execute("DELETE FROM tenant_requests WHERE slug = ?", (slug,))
            conn.execute("DELETE FROM tenants WHERE slug = ?", (slug,))
        conn.commit()
    finally:
        conn.close()
    invalidate_runtime_caches("discovered_tenants", "tenant_activity")
    return len(missing)


def sweep_tenant_pool_inline() -> tuple[int, int]:
    """Retira los slots caducados o fallidos y repone el inventario.

    Devuelve (retirados, repuestos). Un slot que nadie reclama acumula desfase
    de esquema con cada semana que pasa; uno fallido ocupa sitio y no sirve.
    Los dos se destruyen y se reponen con uno recien migrado.

    La retirada la hace `ops.py crm pool-retire`, que se niega en redondo a
    tocar un directorio que tenga un cliente dentro. Aqui se decide QUE
    retirar; el derecho a hacerlo se comprueba alli.
    """
    if not CP_TENANT_POOL_ENABLED:
        return 0, 0
    retired = 0
    conn = db()
    try:
        candidates: list[dict[str, Any]] = []
        # Fallidos: siempre, no tienen arreglo ni caducidad que esperar.
        for row in conn.execute(
            "SELECT * FROM tenant_pool_slots WHERE status = 'failed' AND resource_key NOT LIKE 'pending-%'"
        ).fetchall():
            candidates.append(row_to_dict(row))
        # Caducados: solo si hay un umbral configurado. Con 0 dias, nunca
        # caducan -es una forma valida de decir "no los retires solo"-.
        if CP_TENANT_POOL_MAX_AGE_DAYS > 0:
            cutoff = (datetime.now(timezone.utc) - timedelta(days=CP_TENANT_POOL_MAX_AGE_DAYS)).strftime("%Y-%m-%d %H:%M:%S")
            for row in conn.execute(
                "SELECT * FROM tenant_pool_slots WHERE status = 'ready' AND filled_at IS NOT NULL AND filled_at < ?",
                (cutoff,),
            ).fetchall():
                candidates.append(row_to_dict(row))

        for slot in candidates:
            slot_id = int(slot.get("id") or 0)
            resource_key = str(slot.get("resource_key") or "").strip()
            if not resource_key:
                continue
            # Se marca antes de destruir: si el proceso muere a mitad, el slot
            # no vuelve a ofrecerse a un cliente.
            conn.execute(
                "UPDATE tenant_pool_slots SET status = 'retiring', updated_at = ? WHERE id = ? AND status IN ('ready','failed')",
                (now_utc_iso(), slot_id),
            )
            conn.commit()
            ok, detail = pool_retire_via_deployer(STACK_ROOT, resource_key=resource_key)
            if ok:
                conn.execute(
                    "UPDATE tenant_pool_slots SET status='retired', retired_at=?, updated_at=? WHERE id=?",
                    (now_utc_iso(), now_utc_iso(), slot_id),
                )
                retired += 1
                audit_log("tenant_pool.slot_retired", "tenant_pool_slot", str(slot_id), resource_key, detail[:500])
            else:
                conn.execute(
                    "UPDATE tenant_pool_slots SET status='failed', last_error=?, updated_at=? WHERE id=?",
                    (detail[:2000], now_utc_iso(), slot_id),
                )
                audit_log("tenant_pool.retire_failed", "tenant_pool_slot", str(slot_id), resource_key, detail[:500])
            conn.commit()

        # Un llenado que murio antes de recibir clave deja una fila
        # 'pending-…' sin nada en disco: no se retira -no hay que borrar- pero
        # tampoco puede quedarse. Sin esto, un pool mal configurado acumula una
        # fila por intento fallido, cada diez minutos, indefinidamente.
        conn.execute("DELETE FROM tenant_pool_slots WHERE status = 'failed' AND resource_key LIKE 'pending-%'")
        conn.commit()

        refilled = len(queue_pool_fill_jobs(conn, reason="barrido del pool"))
    finally:
        conn.close()
    return retired, refilled


def process_tenant_pool_cycle() -> tuple[int, int]:
    global TENANT_POOL_LAST_SWEEP_AT
    if not CP_TENANT_POOL_ENABLED:
        return 0, 0
    now_monotonic = time.monotonic()
    if now_monotonic - TENANT_POOL_LAST_SWEEP_AT < TENANT_POOL_SWEEP_INTERVAL_SECONDS:
        return 0, 0
    if not TENANT_POOL_SWEEP_LOCK.acquire(blocking=False):
        return 0, 0
    try:
        now_monotonic = time.monotonic()
        if now_monotonic - TENANT_POOL_LAST_SWEEP_AT < TENANT_POOL_SWEEP_INTERVAL_SECONDS:
            return 0, 0
        TENANT_POOL_LAST_SWEEP_AT = now_monotonic
        return sweep_tenant_pool_inline()
    except Exception as exc:
        app.logger.exception("Barrido del pool de tenants fallido: %s", exc)
        return 0, 0
    finally:
        TENANT_POOL_SWEEP_LOCK.release()


def process_demo_maintenance_cycle() -> tuple[int, int]:
    global DEMO_MAINTENANCE_LAST_SWEEP_AT
    now_monotonic = time.monotonic()
    if now_monotonic - DEMO_MAINTENANCE_LAST_SWEEP_AT < DEMO_MAINTENANCE_INTERVAL_SECONDS:
        return 0, 0
    if not DEMO_MAINTENANCE_LOCK.acquire(blocking=False):
        return 0, 0
    try:
        now_monotonic = time.monotonic()
        if now_monotonic - DEMO_MAINTENANCE_LAST_SWEEP_AT < DEMO_MAINTENANCE_INTERVAL_SECONDS:
            return 0, 0
        DEMO_MAINTENANCE_LAST_SWEEP_AT = now_monotonic
        purged = cleanup_expired_demos_inline()
        reconciled = sync_missing_demo_artifacts_inline()
        return purged, reconciled
    finally:
        DEMO_MAINTENANCE_LOCK.release()


def create_demo_for_actor(actor: dict[str, Any]) -> tuple[bool, str, dict[str, Any] | None]:
    cleanup_expired_demos_inline()
    conn = db()
    try:
        role = normalize_role(actor.get("role"))
        partner_id = int(actor.get("partner_id") or 0)
        official_contact = official_contact_for_actor(actor, conn)
        if role == "partner":
            active_count = active_partner_demo_count(conn, partner_id)
            if active_count >= 3:
                return False, "Límite alcanzado: solo 3 demos vigentes por partner.", None

        slot = next_demo_slot(conn)
    finally:
        conn.close()

    domain = demo_public_domain(slot)
    admin_email = demo_admin_email(slot)
    admin_password = secrets.token_urlsafe(12)
    payload = {
        "slug": slot,
        "domain": domain,
        "tenant_port": "8180",
        "admin_name": "Demo",
        "admin_email": admin_email,
        "admin_password": admin_password,
        "mariadb_container": "nexgestion_mariadb",
        "mariadb_root_password": "",
        "db_name": f"crm_{slot}",
        "db_user": f"crm_{slot}",
        "db_pass": secrets.token_urlsafe(18),
        "notify_email_to": "",
        "send_email": "0",
        "official_contact_name": official_contact["name"],
        "official_contact_email": official_contact["email"],
        "official_contact_phone": official_contact["phone"],
        "modules_allowed": ",".join(all_demo_module_slugs()),
    }
    expires_at = future_utc_iso(48)
    admin_password_encrypted = encrypt_demo_password(admin_password, slot)
    conn = db()
    try:
        demo_cur = conn.execute(
            """
            INSERT INTO demo_tenants (
                slot_slug, tenant_slug, tenant_domain, tenant_port,
                owner_user_id, owner_role, partner_id,
                admin_email, admin_password, admin_password_encrypted, status, expires_at
            )
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'queued', ?)
            """,
            (
                slot,
                slot,
                domain,
                payload["tenant_port"],
                actor["id"],
                role,
                partner_id if role == "partner" else None,
                admin_email,
                None,
                admin_password_encrypted,
                expires_at,
            ),
        )
        demo_id = int(demo_cur.lastrowid or 0)
        payload.update(
            {
                "mode": "demo",
                "demo_id": demo_id,
                "partner_id": partner_id if role == "partner" else 0,
                "actor_email": str(actor.get("email") or ""),
            }
        )
        job_id = queue_background_job(
            conn,
            partner_id=partner_id if role == "partner" else 0,
            owner_user_id=int(actor.get("id") or 0),
            owner_role=role,
            request_id=0,
            job_type="demo_provision",
            target_slug=slot,
            target_label=domain,
            payload=payload,
        )
        conn.commit()
    finally:
        conn.close()

    invalidate_runtime_caches("discovered_tenants", "tenant_activity")
    return True, "Demo en cola de creación. Recibirás las credenciales por correo cuando esté lista.", {"slot": slot, "domain": domain, "admin_email": admin_email, "expires_at": expires_at, "job_id": job_id}


def purge_demo_record(actor: dict[str, Any], demo_id: int) -> tuple[bool, str]:
    conn = db()
    demo = conn.execute("SELECT * FROM demo_tenants WHERE id = ? LIMIT 1", (demo_id,)).fetchone()
    if not demo:
        conn.close()
        return False, "Demo no encontrada"
    demo_row = row_to_dict(demo)
    role = normalize_role(actor.get("role"))
    if role == "partner" and int(demo_row.get("partner_id") or 0) != int(actor.get("partner_id") or 0):
        conn.close()
        return False, "No puedes purgar demos de otro partner"
    tenant_slug = str(demo_row.get("tenant_slug") or demo_row.get("slot_slug") or "")
    conn.close()

    ok, detail = destroy_tenant_completely(STACK_ROOT, tenant_slug)
    conn = db()
    try:
        conn.execute(
            "UPDATE demo_tenants SET status = ?, purged_at = ?, admin_password = NULL, admin_password_encrypted = NULL, last_error = ? WHERE id = ?",
            ("purged" if ok else "failed", now_utc_iso(), None if ok else detail[:1500], demo_id),
        )
        if ok:
            conn.execute("DELETE FROM tenant_requests WHERE slug = ?", (tenant_slug,))
            conn.execute("DELETE FROM tenants WHERE slug = ?", (tenant_slug,))
        conn.commit()
    finally:
        conn.close()
    invalidate_runtime_caches("discovered_tenants", "tenant_activity")
    return ok, detail


def retry_demo_cleanup(actor: dict[str, Any], demo_id: int) -> tuple[bool, str]:
    return purge_demo_record(actor, demo_id)


def upsert_tenant_registry(
    conn: Any,
    partner_id: int,
    slug: str,
    domain: str,
    status: str,
    request_id: int | None,
    approval_status: str,
    billing_status: str,
    notes: str,
    billing_started_at: str | None = None,
    next_payment_due_at: str | None = None,
    overwrite_domain: bool = False,
    overwrite_notes: bool = False,
) -> None:
    existing = conn.execute("SELECT id FROM tenants WHERE slug = ? LIMIT 1", (slug,)).fetchone()
    if existing:
        conn.execute(
            """
            UPDATE tenants
            SET partner_id = CASE WHEN COALESCE(partner_id, 0) = 0 THEN ? ELSE partner_id END,
                domain = CASE WHEN ? = 1 OR COALESCE(domain, '') = '' THEN ? ELSE domain END,
                status = ?,
                request_id = COALESCE(request_id, ?),
                approval_status = CASE WHEN COALESCE(approval_status, '') = '' THEN ? ELSE approval_status END,
                billing_status = CASE WHEN COALESCE(billing_status, '') = '' THEN ? ELSE billing_status END,
                notes = CASE WHEN ? = 1 OR COALESCE(notes, '') = '' THEN ? ELSE notes END,
                billing_started_at = COALESCE(billing_started_at, ?),
                next_payment_due_at = COALESCE(next_payment_due_at, ?)
            WHERE slug = ?
            """,
            (
                partner_id,
                1 if overwrite_domain else 0,
                domain,
                status,
                request_id,
                approval_status,
                billing_status,
                1 if overwrite_notes else 0,
                notes,
                billing_started_at,
                next_payment_due_at,
                slug,
            ),
        )
        return
    conn.execute(
        """
        INSERT INTO tenants (
            partner_id, slug, domain, status, request_id, approval_status, billing_status,
            billing_started_at, next_payment_due_at, notes
        )
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        """,
        (
            partner_id,
            slug,
            domain,
            status,
            request_id,
            approval_status,
            billing_status,
            billing_started_at,
            next_payment_due_at,
            notes,
        ),
    )


def sanitize_slug(raw: str) -> str:
    value = (raw or "").strip().lower()
    if value.startswith("http://"):
        value = value[7:]
    elif value.startswith("https://"):
        value = value[8:]
    value = value.split("/", 1)[0].strip(". ")
    if "." in value:
        suffix = f".{TENANT_DOMAIN_SUFFIX}".lower()
        if value.endswith(suffix):
            value = value[: -len(suffix)]
        else:
            value = value.split(".", 1)[0]
    allowed = []
    for ch in value:
        if ch.isalnum() or ch in {"-", "_"}:
            allowed.append(ch)
    return "".join(allowed).strip("-_")


def is_reserved_partner_demo_slot(slug: str) -> bool:
    resolved = sanitize_slug(slug)
    return bool(re.fullmatch(r"demo(?:[1-9]|[1-4][0-9])?", resolved))


def build_request_provision_payload(conn: Any, req: Any) -> dict[str, Any]:
    row = row_to_dict(req)
    slug = sanitize_slug(str(row.get("slug") or ""))
    partner_id = int(row.get("partner_id") or 0)
    actor_for_contact = {"role": "partner" if partner_id > 0 else "superadmin", "partner_id": partner_id}
    official_contact = official_contact_for_actor(actor_for_contact, conn)
    domain = str(row.get("domain") or "").strip().lower()
    if domain == "":
        domain = f"{slug}.{TENANT_DOMAIN_SUFFIX}"
    db_name = str(row.get("db_name") or "").strip() or f"crm_{slug}"
    db_user = str(row.get("db_user") or "").strip() or f"crm_{slug}"
    db_pass = str(row.get("db_pass") or "").strip() or secrets.token_urlsafe(18)
    notify_email_to = str(row.get("notify_email_to") or row.get("admin_email") or "").strip().lower()
    request_id = int(row.get("id") or 0)
    selected_rows = conn.execute(
        "SELECT module_slug FROM tenant_request_modules WHERE tenant_request_id = ? ORDER BY module_slug",
        (request_id,),
    ).fetchall() if request_id > 0 else []
    selected_modules = [
        str(item["module_slug"] or "").strip().lower()
        for item in selected_rows
        if str(item["module_slug"] or "").strip()
    ]
    return {
        "slug": slug,
        "domain": domain,
        "tenant_port": str(row.get("tenant_port") or "8180").strip() or "8180",
        "admin_name": str(row.get("admin_name") or "Administrador").strip(),
        "admin_email": str(row.get("admin_email") or "").strip().lower(),
        "admin_password": str(row.get("admin_password") or "").strip(),
        "business_name": str(row.get("business_name") or row.get("admin_name") or "").strip(),
        "contact_phone": str(row.get("contact_phone") or "").strip(),
        "signup_mode": str(row.get("signup_mode") or "manual").strip().lower() or "manual",
        "mariadb_container": str(row.get("mariadb_container") or "nexgestion_mariadb").strip() or "nexgestion_mariadb",
        "mariadb_root_password": str(row.get("mariadb_root_password") or "").strip(),
        "db_name": db_name,
        "db_user": db_user,
        "db_pass": db_pass,
        "notify_email_to": notify_email_to,
        "official_contact_name": official_contact["name"],
        "official_contact_email": official_contact["email"],
        "official_contact_phone": official_contact["phone"],
        "request_id": request_id,
        "modules_allowed": ",".join(sorted(set(selected_modules))),
        "partner_id": partner_id,
        "approval_status": str(row.get("approval_status") or "pending").strip().lower() or "pending",
        "billing_status": str(row.get("billing_status") or "pending").strip().lower() or "pending",
        "next_payment_due_at": str(row.get("next_payment_due_at") or "").strip(),
        "mode": str(row.get("source_type") or "partner_request").strip().lower() or "partner_request",
    }


# --- Pool de tenants: clave de recurso vs. identidad de cliente ----------
#
# Un tenant nacido del pool vive en disco bajo una clave de recurso aleatoria
# y permanente (`tenants/nxs…/`), no bajo su slug: el slug y el dominio son
# datos de negocio que el cliente puede cambiar, y renombrar recursos para
# seguirlos costaria renombrar una base MariaDB, que ni siquiera lo admite.
#
# Toda la capa de infraestructura -orchestrator.py y ops.py- sigue recibiendo
# "el identificador del tenant" y resolviendo `tenants/<identificador>/`
# exactamente como antes. La unica traduccion vive aqui, en la frontera.
#
# Ver PROMPTS/planes/plan-pool-tenants-onboarding-instantaneo.md.


def tenant_resource_key(row: Any) -> str:
    """Clave con la que la infraestructura conoce a este tenant.

    `COALESCE(resource_key, slug)`: un tenant anterior al pool no tiene clave
    y su directorio sigue llamandose como su slug, asi que resuelve solo. Esto
    es lo que hace el cambio retrocompatible sin migrar ni renombrar nada.
    """
    data = row_to_dict(row) if row is not None and not isinstance(row, dict) else (row or {})
    key = str(data.get("resource_key") or "").strip()
    return key or str(data.get("slug") or "").strip()


def resource_key_for_slug(conn: Any, slug: str) -> str:
    """Traduce un slug de cliente a la clave que entiende la infraestructura.

    Si el tenant no esta registrado todavia, devuelve el propio slug: es el
    comportamiento de siempre y el correcto para un alta que aun no ha pasado
    por el pool.
    """
    clean = (slug or "").strip().lower()
    if clean == "":
        return ""
    row = conn.execute(
        "SELECT slug, resource_key FROM tenants WHERE LOWER(slug) = ? LIMIT 1",
        (clean,),
    ).fetchone()
    return tenant_resource_key(row) if row else clean


def resolve_tenant_slug(identifier: str) -> str:
    raw = (identifier or "").strip().lower()
    if raw == "":
        return ""

    direct = sanitize_slug(raw)
    if direct and (STACK_ROOT / "tenants" / direct).exists():
        return direct

    conn = db()
    try:
        row = conn.execute(
            "SELECT slug FROM tenants WHERE LOWER(slug) = ? OR LOWER(domain) = ? LIMIT 1",
            (raw, raw),
        ).fetchone()
        if row and row["slug"]:
            return sanitize_slug(str(row["slug"]))
    finally:
        conn.close()

    if raw.endswith(f".{TENANT_DOMAIN_SUFFIX}".lower()):
        candidate = sanitize_slug(raw)
        if candidate:
            return candidate
    return direct or raw


def find_tenant_record(conn: Any, identifier: str) -> Any | None:
    raw = (identifier or "").strip().lower()
    direct = sanitize_slug(raw)
    candidates = []
    for value in [raw, direct]:
        value = (value or "").strip().lower()
        if value and value not in candidates:
            candidates.append(value)
    if direct:
        domain_candidate = f"{direct}.{TENANT_DOMAIN_SUFFIX}".lower()
        if domain_candidate not in candidates:
            candidates.append(domain_candidate)

    for candidate in candidates:
        row = conn.execute(
            "SELECT * FROM tenants WHERE LOWER(slug) = ? OR LOWER(domain) = ? LIMIT 1",
            (candidate, candidate),
        ).fetchone()
        if row:
            return row
    return None


def enrich_tenants_with_registry(discovered: list[dict[str, Any]], registry_rows: list[Any]) -> list[dict[str, Any]]:
    archived_statuses = {"deleted", "purged"}
    normalized_rows = [row_to_dict(row) for row in registry_rows]
    normalized_rows = [
        row for row in normalized_rows
        if str(row.get("status") or "").strip().lower() not in archived_statuses
    ]
    registry_by_slug = {str(row.get("slug", "")): row for row in normalized_rows if row.get("slug")}
    merged: list[dict[str, Any]] = []
    seen: set[str] = set()
    for tenant in discovered:
        slug = str(tenant.get("slug", ""))
        row = registry_by_slug.get(slug, {})
        merged.append(
            {
                **tenant,
                "runtime_status": str(tenant.get("status") or "unknown").strip().lower() or "unknown",
                "runtime_missing": False,
                "id": row.get("id"),
                "partner_id": row.get("partner_id"),
                "domain": row.get("domain") or f"{slug}.{TENANT_DOMAIN_SUFFIX}",
                "approval_status": row.get("approval_status") or "pending",
                "billing_status": row.get("billing_status") or "pending",
                "billing_started_at": row.get("billing_started_at") or "",
                "next_payment_due_at": row.get("next_payment_due_at") or "",
                "notes": row.get("notes") or "",
                "request_id": row.get("request_id"),
            }
        )
        seen.add(slug)
    for row in normalized_rows:
        slug = str(row.get("slug", ""))
        if slug == "":
            continue
        if slug in seen:
            continue
        merged.append(
            {
                "slug": slug,
                "path": str(STACK_ROOT / "tenants" / slug),
                "status": row.get("status", "unknown"),
                "runtime_status": "missing",
                "runtime_missing": True,
                "detail": "No existe runtime físico: falta la carpeta del tenant o su docker-compose.yml/.env.crm.",
                "id": row.get("id"),
                "partner_id": row.get("partner_id"),
                "domain": row.get("domain") or f"{slug}.{TENANT_DOMAIN_SUFFIX}",
                "approval_status": row.get("approval_status") or "pending",
                "billing_status": row.get("billing_status") or "pending",
                "billing_started_at": row.get("billing_started_at") or "",
                "next_payment_due_at": row.get("next_payment_due_at") or "",
                "notes": row.get("notes") or "",
                "request_id": row.get("request_id"),
            }
        )
    return merged


def enrich_admin_tenant_directory(conn: Any, tenants: list[dict[str, Any]]) -> list[dict[str, Any]]:
    """Add administrative relationships and commercial deadlines to the tenant index."""
    if not tenants:
        return tenants
    tenant_ids = [int(item.get("id") or 0) for item in tenants if int(item.get("id") or 0) > 0]
    if not tenant_ids:
        return tenants
    placeholders = ",".join("?" for _ in tenant_ids)
    rows = conn.execute(
        f"""
        SELECT t.id AS tenant_id, t.slug,
               tr.requester_user_id, tr.trial_ends_at, tr.legacy_billing_starts_at,
               COALESCE(NULLIF(t.next_payment_due_at,''), tr.next_payment_due_at) AS payment_due_at,
               owner_user.id AS owner_user_id, owner_user.email AS owner_email,
               owner_profile.display_name AS owner_display_name,
               request_user.id AS requester_user_id_resolved, request_user.email AS requester_email,
               request_profile.display_name AS requester_display_name,
               p.id AS partner_id_resolved, p.name AS partner_name,
               partner_user.id AS partner_user_id
        FROM tenants t
        LEFT JOIN tenant_requests tr ON tr.id=t.request_id
        LEFT JOIN users owner_user ON owner_user.id=(
            SELECT m.user_id FROM tenant_account_memberships m
            WHERE m.tenant_id=t.id AND m.membership_role='owner'
            ORDER BY m.created_at ASC, m.user_id ASC LIMIT 1
        )
        LEFT JOIN control_plane_customer_profiles owner_profile ON owner_profile.user_id=owner_user.id
        LEFT JOIN users request_user ON request_user.id=tr.requester_user_id
        LEFT JOIN control_plane_customer_profiles request_profile ON request_profile.user_id=request_user.id
        LEFT JOIN partners p ON p.id=t.partner_id
        LEFT JOIN users partner_user ON partner_user.id=(
            SELECT linked_user.id FROM users linked_user
            WHERE linked_user.partner_id=p.id ORDER BY linked_user.id ASC LIMIT 1
        )
        WHERE t.id IN ({placeholders})
        """,
        tuple(tenant_ids),
    ).fetchall()
    by_id = {int(row["tenant_id"]): row_to_dict(row) for row in rows}
    now = utc_now()
    for item in tenants:
        related = by_id.get(int(item.get("id") or 0), {})
        owner_user_id = int(related.get("owner_user_id") or related.get("requester_user_id_resolved") or 0)
        owner_email = str(related.get("owner_email") or related.get("requester_email") or "").strip()
        owner_name = str(related.get("owner_display_name") or related.get("requester_display_name") or owner_email or "").strip()
        trial_end = parse_utc_iso(str(related.get("trial_ends_at") or ""))
        scheduled_start = parse_utc_iso(str(related.get("legacy_billing_starts_at") or ""))
        payment_due = str(related.get("payment_due_at") or item.get("next_payment_due_at") or "").strip()
        billing_status = str(item.get("billing_status") or "pending").strip().lower()
        deadline_label = ""
        deadline_tone = "unknown"
        if billing_status == "trialing" and trial_end:
            seconds = max(0, int((trial_end - now).total_seconds()))
            days = (seconds + 86399) // 86400
            deadline_label = "Último día de prueba" if days == 0 else f"{days} día{'s' if days != 1 else ''} de prueba"
            deadline_tone = "failed" if days == 0 else "pending" if days <= 3 else "active"
        elif billing_status == "billing_scheduled" and scheduled_start:
            deadline_label = f"Pago habilitado {scheduled_start.strftime('%d/%m/%Y')}"
            deadline_tone = "pending"
        item.update(
            {
                "owner_user_id": owner_user_id,
                "owner_name": owner_name,
                "owner_email": owner_email,
                "partner_name": str(related.get("partner_name") or "").strip(),
                "partner_user_id": int(related.get("partner_user_id") or 0),
                "payment_due_at": payment_due,
                "deadline_label": deadline_label,
                "deadline_tone": deadline_tone,
            }
        )
    return tenants


def ensure_registry_tenant(conn, slug: str) -> Any | None:
    tenant = conn.execute("SELECT * FROM tenants WHERE slug = ? LIMIT 1", (slug,)).fetchone()
    if tenant:
        return tenant

    discovered = next((item for item in get_cached_discovered_tenants() if str(item.get("slug", "")) == slug), None)
    req = conn.execute("SELECT * FROM tenant_requests WHERE slug = ? ORDER BY id DESC LIMIT 1", (slug,)).fetchone()
    if not discovered and not req:
        return None

    tenant_status = "active"
    tenant_notes = ""
    if discovered:
        discovered_status = str(discovered.get("status") or "active").strip().lower()
        if discovered_status == "running":
            tenant_status = "active"
        elif discovered_status == "stopped":
            tenant_status = "stopped"
        elif discovered_status == "error":
            tenant_status = "failed"
        else:
            tenant_status = "stopped"
        tenant_notes = str(discovered.get("detail") or "")
    elif req and req["notes"]:
        tenant_notes = str(req["notes"])

    domain = ""
    partner_id = 0
    request_id = None
    approval_status = "pending"
    billing_status = "pending"
    if req:
        domain = str(req["domain"] or "")
        partner_id = int(req["partner_id"] or 0)
        request_id = int(req["id"])
        approval_status = str(req["approval_status"] or "pending")
        if approval_status == "accepted":
            billing_status = "active"
    if not domain:
        domain = f"{slug}.{TENANT_DOMAIN_SUFFIX}"

    upsert_tenant_registry(
        conn,
        partner_id=partner_id,
        slug=slug,
        domain=domain,
        status=tenant_status,
        request_id=request_id,
        approval_status=approval_status,
        billing_status=billing_status,
        notes=tenant_notes[:500],
    )
    conn.commit()
    return conn.execute("SELECT * FROM tenants WHERE slug = ? LIMIT 1", (slug,)).fetchone()


def discover_tenant_by_slug(slug: str) -> dict[str, Any] | None:
    resolved = sanitize_slug(slug)
    if resolved == "":
        return None
    return next((item for item in get_cached_discovered_tenants() if str(item.get("slug", "")) == resolved), None)


def resolve_tools_env_path() -> Path:
    candidates = [
        STACK_ROOT / "docker" / ".env.tools",
        STACK_ROOT / ".env.tools",
        CP_DIR.parent / ".env.tools",
        CP_DIR.parent / "docker" / ".env.tools",
    ]
    for path in candidates:
        if path.exists():
            return path
    return candidates[0]


def smtp_send_from_tools(to_email: str, subject: str, body: str, html_body: str = "") -> tuple[bool, str]:
    tools_path = resolve_tools_env_path()
    tools = parse_env_file(tools_path)
    host = tools.get("SMTP_HOST", "").strip()
    port = int((tools.get("SMTP_PORT", "") or "587").strip())
    enc = (tools.get("SMTP_ENCRYPTION", "tls") or "tls").strip().lower()
    user = tools.get("SMTP_USER", "").strip()
    pwd = tools.get("SMTP_PASS", "").strip()
    from_email = tools.get("SMTP_FROM_EMAIL", "").strip()
    from_name = (tools.get("SMTP_FROM_NAME", "NEXGestion") or "NEXGestion").strip()
    if not host or not from_email or not to_email:
        return (
            False,
            f"SMTP incompleto en {tools_path} "
            f"(SMTP_HOST={'ok' if bool(host) else 'missing'}, SMTP_FROM_EMAIL={'ok' if bool(from_email) else 'missing'})",
        )

    from email.message import EmailMessage

    msg = EmailMessage()
    msg["Subject"] = subject
    msg["From"] = f"{from_name} <{from_email}>" if from_name else from_email
    msg["To"] = to_email
    msg.set_content(body)
    if str(html_body or "").strip():
        msg.add_alternative(str(html_body), subtype="html")
    try:
        if enc == "ssl":
            ctx = ssl.create_default_context()
            with smtplib.SMTP_SSL(host, port, timeout=20, context=ctx) as s:
                if user:
                    s.login(user, pwd)
                s.send_message(msg)
            return True, "ok"
        with smtplib.SMTP(host, port, timeout=20) as s:
            s.ehlo()
            if enc == "tls":
                ctx = ssl.create_default_context()
                s.starttls(context=ctx)
                s.ehlo()
            if user:
                s.login(user, pwd)
            s.send_message(msg)
        return True, "ok"
    except Exception as exc:
        return False, str(exc)


def control_plane_invitation_url(token: str) -> str:
    base = control_plane_public_url().rstrip("/")
    return f"{base}/invite/{token}"


def control_plane_direct_order_url(token: str = "") -> str:
    base = f"{control_plane_public_url().rstrip('/')}/order"
    return f"{base}?{urlencode({'token': token})}" if token else base


def control_plane_partner_referral_url(token: str) -> str:
    return f"{control_plane_public_url().rstrip('/')}/refer/{token}"


def control_plane_customer_access_url(token: str) -> str:
    return f"{control_plane_public_url().rstrip('/')}/customer/access/{token}"


def control_plane_password_reset_url(token: str) -> str:
    query = urlencode({"token": token})
    return f"{control_plane_public_url().rstrip('/')}/reset-password?{query}"


def invitation_public_url_for_row(invitation: dict[str, Any]) -> str:
    token = str(invitation.get("public_token") or "").strip()
    if token == "":
        return ""
    kind = str(invitation.get("invitation_kind") or "partner").strip().lower()
    if kind == "direct_public":
        return control_plane_partner_referral_url(token)
    if kind in {"partner_referral", "partner_assisted_claim"}:
        return control_plane_partner_referral_url(token)
    return control_plane_invitation_url(token)


def invitation_email_html(
    *,
    title: str,
    intro: str,
    cta_url: str,
    cta_label: str,
    footer_note: str,
    sender_label: str = "Equipo NEXGestion",
) -> str:
    base_url = control_plane_public_url().rstrip("/")
    logo_url = f"{base_url}/static/logo.png"
    safe_title = html_escape(title)
    safe_intro = html_escape(intro)
    safe_cta_url = html_escape(cta_url, quote=True)
    safe_cta_label = html_escape(cta_label)
    safe_footer = html_escape(footer_note)
    safe_sender = html_escape(sender_label)
    tips = [
        "Centraliza clientes, oportunidades, tareas y seguimiento comercial en un único sitio.",
        "Empieza con 14 días de prueba y valida el pago sin cargo inicial.",
        "Activa solo los módulos que necesitas ahora; el contrato queda claro antes de Stripe.",
    ]
    tips_html = "".join(f"<li>{html_escape(tip)}</li>" for tip in tips)
    return f"""<!doctype html>
<html lang="es"><body style="margin:0;background:#f4f7fb;padding:24px;font-family:Arial,sans-serif;color:#061832">
  <div style="max-width:640px;margin:0 auto;background:#ffffff;border:2px solid #061832;box-shadow:8px 8px 0 #061832">
    <div style="background:#061832;padding:28px 28px 24px;color:#fff">
      <img src="{html_escape(logo_url, quote=True)}" alt="NEXGestion" style="max-width:180px;height:auto;display:block;margin-bottom:20px">
      <div style="font-size:11px;font-weight:900;letter-spacing:.16em;text-transform:uppercase;color:#ffddd9">Bienvenido a bordo</div>
      <h1 style="font-size:34px;line-height:1.05;margin:8px 0 0;font-weight:900">{safe_title}</h1>
    </div>
    <div style="padding:28px">
      <p style="font-size:17px;line-height:1.55;margin:0 0 18px;font-weight:700">{safe_intro}</p>
      <p style="font-size:14px;line-height:1.55;color:#52637b;margin:0 0 18px">Tu CRM se prepara para que el equipo trabaje con más foco: menos hojas sueltas, menos mensajes perdidos y más trazabilidad desde el primer contacto.</p>
      <ul style="padding-left:20px;margin:0 0 26px;color:#061832;font-size:14px;line-height:1.55;font-weight:700">{tips_html}</ul>
      <a href="{safe_cta_url}" style="display:block;text-align:center;background:#c43830;color:#fff;text-decoration:none;border:2px solid #061832;box-shadow:5px 5px 0 #061832;padding:15px 18px;font-size:16px;font-weight:900;text-transform:uppercase">{safe_cta_label}</a>
      <p style="margin:24px 0 0;font-size:12px;line-height:1.45;color:#64748b;font-weight:700">Si el botón no abre, copia este enlace en el navegador:<br><a href="{safe_cta_url}" style="color:#c43830;word-break:break-all">{safe_cta_url}</a></p>
      <p style="margin:18px 0 0;font-size:12px;line-height:1.45;color:#64748b;font-weight:700">{safe_footer}</p>
    </div>
    <div style="border-top:2px solid #061832;padding:16px 28px;font-size:12px;color:#64748b;font-weight:700">Enviado por {safe_sender} · NEXGestion</div>
  </div>
</body></html>"""


def password_reset_email_html(*, reset_url: str, email: str) -> str:
    safe_url = html_escape(reset_url, quote=True)
    safe_email = html_escape(email)
    return f"""<!doctype html>
<html lang="es"><body style="margin:0;background:#f4f7fb;padding:24px;font-family:Arial,sans-serif;color:#061832">
  <div style="max-width:620px;margin:0 auto;background:#fff;border:2px solid #061832;box-shadow:8px 8px 0 #061832">
    <div style="background:#061832;padding:28px;color:#fff">
      <div style="font-size:11px;font-weight:900;letter-spacing:.16em;text-transform:uppercase;color:#ffddd9">Acceso seguro</div>
      <h1 style="font-size:32px;line-height:1.05;margin:8px 0 0;font-weight:900">Restablece tu contraseña</h1>
    </div>
    <div style="padding:28px">
      <p style="font-size:16px;line-height:1.55;margin:0 0 16px;font-weight:700">Hemos recibido una solicitud para cambiar la contraseña de {safe_email}.</p>
      <p style="font-size:14px;line-height:1.55;color:#52637b;margin:0 0 24px">El enlace es de un solo uso y caduca en {CP_PASSWORD_RESET_TTL_MINUTES} minutos. Si no solicitaste este cambio, ignora este correo.</p>
      <a href="{safe_url}" style="display:block;text-align:center;background:#c43830;color:#fff;text-decoration:none;border:2px solid #061832;box-shadow:5px 5px 0 #061832;padding:15px 18px;font-size:16px;font-weight:900;text-transform:uppercase">Restablecer contraseña</a>
      <p style="margin:24px 0 0;font-size:12px;line-height:1.45;color:#64748b;word-break:break-all">Si el botón no abre, copia este enlace:<br><a href="{safe_url}" style="color:#c43830">{safe_url}</a></p>
    </div>
    <div style="border-top:2px solid #061832;padding:16px 28px;font-size:12px;color:#64748b;font-weight:700">NEXGestion Control Plane</div>
  </div>
</body></html>"""


def control_plane_password_reset_request(email: str) -> dict[str, Any]:
    normalized_email = str(email or "").strip().lower()[:190]
    conn = db()
    try:
        row = conn.execute(
            "SELECT id, email FROM users WHERE email = ? AND is_active = 1 LIMIT 1",
            (normalized_email,),
        ).fetchone()
    except Exception as exc:
        app.logger.exception("No se pudo consultar la cuenta para recuperación del Control Plane: %s", exc)
        return {"ok": False, "sent": False, "error": "No se pudo procesar la recuperación."}
    finally:
        conn.close()

    if not row:
        app.logger.info("Password reset solicitado para cuenta inexistente o inactiva")
        return {"ok": True, "sent": False}

    user_id = int(row["id"])
    recipient = str(row["email"] or normalized_email).strip().lower()
    token = secrets.token_urlsafe(32)
    token_hash = sha256_hex(token)
    expires_at = (utc_now() + timedelta(minutes=CP_PASSWORD_RESET_TTL_MINUTES)).strftime("%Y-%m-%d %H:%M:%S")
    conn = db()
    try:
        conn.begin()
        conn.execute(
            "UPDATE password_reset_tokens SET used_at = CURRENT_TIMESTAMP WHERE user_id = ? AND used_at IS NULL",
            (user_id,),
        )
        conn.execute(
            "INSERT INTO password_reset_tokens (user_id, email, token_hash, expires_at) VALUES (?, ?, ?, ?)",
            (user_id, recipient, token_hash, expires_at),
        )
        conn.commit()
    except Exception as exc:
        conn.rollback()
        app.logger.exception("No se pudo generar el token de recuperación del Control Plane: %s", exc)
        return {"ok": False, "sent": False, "error": "No se pudo generar el enlace de recuperación."}
    finally:
        conn.close()

    reset_url = control_plane_password_reset_url(token)
    text_body = "\n".join(
        [
            "Hemos recibido una solicitud para cambiar tu contraseña del Control Plane.",
            "",
            f"Enlace de un solo uso (válido {CP_PASSWORD_RESET_TTL_MINUTES} minutos):",
            reset_url,
            "",
            "Si no solicitaste este cambio, ignora este correo.",
        ]
    )
    sent_ok, sent_msg = smtp_send_from_tools(
        recipient,
        "Restablecimiento de contraseña - NEXGestion Control Plane",
        text_body,
        password_reset_email_html(reset_url=reset_url, email=recipient),
    )
    if not sent_ok:
        cleanup = db()
        try:
            cleanup.execute(
                "UPDATE password_reset_tokens SET used_at = CURRENT_TIMESTAMP WHERE token_hash = ? AND used_at IS NULL",
                (token_hash,),
            )
            cleanup.commit()
        finally:
            cleanup.close()
        app.logger.error("No se pudo enviar el correo de recuperación del Control Plane: %s", sent_msg)
        return {"ok": False, "sent": False, "error": "No se pudo enviar el correo de recuperación."}

    app.logger.info("Correo de recuperación del Control Plane enviado")
    return {"ok": True, "sent": True}


def control_plane_password_reset_token(token: str) -> dict[str, Any] | None:
    raw_token = str(token or "").strip()
    if raw_token == "" or len(raw_token) > 128:
        return None
    conn = db()
    try:
        row = conn.execute(
            """
            SELECT id, user_id, email, expires_at, used_at
            FROM password_reset_tokens
            WHERE token_hash = ?
            LIMIT 1
            """,
            (sha256_hex(raw_token),),
        ).fetchone()
    except Exception as exc:
        app.logger.exception("No se pudo consultar el token de recuperación del Control Plane: %s", exc)
        return None
    finally:
        conn.close()
    if not row or row["used_at"] is not None:
        return None
    expires_at = str(row["expires_at"] or "").strip()
    expires_dt = parse_utc_iso(expires_at)
    if expires_dt is None or expires_dt <= utc_now():
        return None
    return {
        "id": int(row["id"]),
        "user_id": int(row["user_id"]),
        "email": str(row["email"] or "").strip().lower(),
        "expires_at": expires_at,
    }


def control_plane_password_reset_consume(token: str, new_password: str) -> dict[str, Any]:
    if len(str(new_password or "")) < 8:
        return {"ok": False, "error": "La contraseña debe tener al menos 8 caracteres."}
    token_data = control_plane_password_reset_token(token)
    if token_data is None:
        return {"ok": False, "error": "El enlace no es válido o ha caducado."}

    token_hash = sha256_hex(str(token or "").strip())
    conn = db()
    try:
        conn.begin()
        claimed = conn.execute(
            """
            UPDATE password_reset_tokens
            SET used_at = CURRENT_TIMESTAMP
            WHERE token_hash = ? AND used_at IS NULL AND expires_at > ?
            """,
            (token_hash, now_utc_iso()),
        )
        if claimed.rowcount != 1:
            conn.rollback()
            return {"ok": False, "error": "El enlace no es válido o ha caducado."}
        updated = conn.execute(
            "UPDATE users SET password_hash = ? WHERE id = ? AND is_active = 1",
            (generate_password_hash(new_password), int(token_data["user_id"])),
        )
        if updated.rowcount != 1:
            conn.rollback()
            return {"ok": False, "error": "No se encontró una cuenta activa para restablecer."}
        conn.commit()
    except Exception as exc:
        conn.rollback()
        app.logger.exception("No se pudo aplicar la recuperación de contraseña del Control Plane: %s", exc)
        return {"ok": False, "error": "No se pudo restablecer la contraseña."}
    finally:
        conn.close()
    app.logger.info("Contraseña del Control Plane restablecida")
    return {"ok": True}


def expire_pending_invitations(conn: Any) -> int:
    updated = conn.execute(
        """
        UPDATE tenant_invitations
        SET status = 'expired',
            updated_at = CURRENT_TIMESTAMP
        WHERE status = 'pending'
          AND expires_at <= ?
        """,
        (now_utc_iso(),),
    )
    return int(updated.rowcount or 0)


def hydrate_invitation_row(row: Any) -> dict[str, Any]:
    item = row_to_dict(row)
    status = str(item.get("status") or "pending").strip().lower() or "pending"
    expires_at = str(item.get("expires_at") or "").strip()
    if status == "pending":
        dt = parse_utc_iso(expires_at)
        if dt is not None and dt <= utc_now():
            status = "expired"
    item["status"] = status
    item["remaining_label"] = remaining_label(expires_at) if expires_at else "-"
    item["is_open"] = status == "pending"
    item["accepted_slug"] = str(item.get("accepted_slug") or "").strip()
    item["public_url"] = invitation_public_url_for_row(item)
    return item


def request_source_label(raw_source: Any) -> str:
    source = str(raw_source or "").strip().lower()
    if source == "partner_checkout":
        return "checkout partner"
    if source == "partner_invitation":
        return "invitación"
    if source == "partner_referral_onboarding":
        return "referido Partner"
    if source == "direct_invitation_checkout":
        return "invitación directa"
    if source == "direct_public_checkout":
        return "alta pública"
    if source == "admin_direct":
        return "admin"
    return "manual"


def slug_has_conflict(conn: Any, slug: str, *, ignore_invitation_id: int | None = None) -> bool:
    resolved = sanitize_slug(slug)
    if resolved == "":
        return True
    if is_reserved_partner_demo_slot(resolved):
        return True
    tenant_row = conn.execute(
        "SELECT COUNT(1) AS total FROM tenants WHERE slug = ? AND status != 'deleted'",
        (resolved,),
    ).fetchone()
    if int((tenant_row["total"] if tenant_row and "total" in tenant_row else 0) or 0) > 0:
        return True
    request_row = conn.execute(
        """
        SELECT COUNT(1) AS total
        FROM tenant_requests
        WHERE slug = ?
          AND (
              COALESCE(status, '') IN ('pending', 'approved')
              OR COALESCE(provision_status, '') IN ('queued', 'running', 'provisioned')
          )
        """,
        (resolved,),
    ).fetchone()
    if int((request_row["total"] if request_row and "total" in request_row else 0) or 0) > 0:
        return True
    invitation_sql = """
        SELECT COUNT(1) AS total
        FROM tenant_invitations
        WHERE accepted_slug = ?
          AND status = 'accepted'
    """
    invitation_params: list[Any] = [resolved]
    if ignore_invitation_id:
        invitation_sql += " AND id != ?"
        invitation_params.append(ignore_invitation_id)
    invitation_row = conn.execute(invitation_sql, invitation_params).fetchone()
    return int((invitation_row["total"] if invitation_row and "total" in invitation_row else 0) or 0) > 0


def list_partner_invitations(conn: Any, partner_id: int) -> list[dict[str, Any]]:
    expire_pending_invitations(conn)
    rows = conn.execute(
        """
        SELECT ti.*,
               tr.slug AS request_slug,
               tr.provision_status AS request_provision_status,
               tr.approval_status AS request_approval_status
        FROM tenant_invitations ti
        LEFT JOIN tenant_requests tr ON tr.id = ti.request_id
        WHERE ti.partner_id = ?
        ORDER BY ti.id DESC
        """,
        (partner_id,),
    ).fetchall()
    return [hydrate_invitation_row(row) for row in rows]


def create_partner_invitation(
    conn: Any,
    *,
    actor: dict[str, Any],
    recipient_email: str,
    recipient_name: str,
    notes: str,
) -> tuple[bool, str, dict[str, Any] | None]:
    email = recipient_email.strip().lower()
    if email == "" or "@" not in email:
        return False, "Correo de invitación inválido.", None
    if email == str(actor.get("email") or "").strip().lower():
        return False, "Usa Cuenta para tus propios CRM; un referido no puede ser el mismo Partner.", None
    token = secrets.token_urlsafe(32)
    expires_at = invitation_expires_at_iso()
    cursor = conn.execute(
        """
        INSERT INTO tenant_invitations (
            invited_by_user_id, invited_by_role, partner_id, invitation_kind,
            recipient_email, recipient_name, token_hash, public_token, status,
            expires_at, notes, created_at, updated_at
        )
        VALUES (?, ?, ?, 'partner_referral', ?, ?, ?, ?, 'pending', ?, ?, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
        """,
        (
            int(actor.get("id") or 0),
            normalize_role(actor.get("role"))[:40],
            int(actor.get("partner_id") or 0),
            email,
            recipient_name.strip()[:190] or None,
            sha256_hex(token),
            token,
            expires_at,
            notes.strip()[:1000] or None,
        ),
    )
    invitation_id = int(cursor.lastrowid or 0)
    invitation = {
        "id": invitation_id,
        "partner_id": int(actor.get("partner_id") or 0),
        "invitation_kind": "partner_referral",
        "recipient_email": email,
        "recipient_name": recipient_name.strip(),
        "status": "pending",
        "expires_at": expires_at,
        "notes": notes.strip(),
        "token": token,
        "public_url": control_plane_partner_referral_url(token),
    }
    return True, "ok", invitation


def create_partner_assisted_setup(
    conn: Any,
    *,
    actor: dict[str, Any],
    recipient_email: str,
    recipient_name: str,
    business_name: str,
    slug: str,
    contact_phone: str,
    notes: str,
) -> tuple[bool, str, dict[str, Any] | None]:
    """Prepare a CRM for a customer claim without starting its trial.

    The initial local administrator is the future customer, while the Partner
    is projected separately after provisioning.  Therefore the customer never
    inherits the Partner account and the Partner never becomes the payer.
    """
    partner_id = int(actor.get("partner_id") or 0)
    email = str(recipient_email or "").strip().lower()
    resolved_slug = sanitize_slug(slug)
    company = str(business_name or "").strip()[:190]
    name = str(recipient_name or "").strip()[:190] or company
    phone = normalize_phone(contact_phone)
    if partner_id <= 0 or not email or "@" not in email:
        return False, "Introduce el correo del titular del CRM.", None
    if email == str(actor.get("email") or "").strip().lower():
        return False, "Usa Cuenta para tus propios CRM; este alta debe tener un titular cliente distinto.", None
    if not company or not resolved_slug or not phone:
        return False, "Completa empresa, subdominio y móvil del cliente.", None
    profile = get_partner_channel_profile(conn, partner_id)
    if not profile or not bool(profile.get("is_channel_active")):
        return False, "Tu canal Partner no está activo para preparar CRM de clientes.", None
    if slug_has_conflict(conn, resolved_slug):
        return False, "Ese subdominio ya está ocupado o reservado.", None

    token = secrets.token_urlsafe(32)
    expires_at = invitation_expires_at_iso()
    request_id = int(conn.execute(
        """INSERT INTO tenant_requests (
               partner_id,slug,domain,tenant_port,admin_name,admin_email,admin_password,
               mariadb_container,mariadb_root_password,db_name,db_user,db_pass,notify_email_to,
               signup_mode,business_name,contact_phone,status,provision_status,approval_status,
               source_type,commercial_regime,notes,billing_status
           ) VALUES (?,?,?,?,?,?,?,'nexgestion_mariadb','',?,?,?,?,?,?,?,'pending','pending','accepted',
                     'partner_assisted_setup','direct_self_service',?,'setup_pending')""",
        (
            partner_id,
            resolved_slug,
            f"{resolved_slug}.{TENANT_DOMAIN_SUFFIX}",
            "8180",
            name,
            email,
            secrets.token_urlsafe(32),
            f"crm_{resolved_slug}",
            f"crm_{resolved_slug}",
            secrets.token_urlsafe(18),
            email,
            "partner_assisted_claim",
            company,
            phone,
            "CRM preparado por Partner; la prueba comienza sólo cuando el titular lo reclame.",
        ),
    ).lastrowid)
    invitation_id = int(conn.execute(
        """INSERT INTO tenant_invitations (
               invited_by_user_id,invited_by_role,partner_id,invitation_kind,
               recipient_email,recipient_name,token_hash,public_token,status,expires_at,
               request_id,accepted_slug,notes,created_at,updated_at
           ) VALUES (?,?,?,'partner_assisted_claim',?,?,?,?,'pending',?,?,?,?,CURRENT_TIMESTAMP,CURRENT_TIMESTAMP)""",
        (
            int(actor.get("id") or 0), normalize_role(actor.get("role"))[:40], partner_id,
            email, name or None, sha256_hex(token), token, expires_at,
            request_id, resolved_slug, str(notes or "").strip()[:1000] or None,
        ),
    ).lastrowid)
    request_row = conn.execute("SELECT * FROM tenant_requests WHERE id=?", (request_id,)).fetchone()
    job_id = queue_tenant_provision_job(
        conn,
        request_row,
        billing_status="setup_pending",
        next_payment_due_at=expires_at,
        owner_user_id=int(actor.get("id") or 0),
        owner_role="partner",
        progress_note="CRM de cliente preparado por Partner; pendiente de reclamación del titular.",
    )
    return True, "ok", {
        "id": invitation_id, "request_id": request_id, "job_id": job_id,
        "partner_id": partner_id, "invitation_kind": "partner_assisted_claim",
        "recipient_email": email, "recipient_name": name, "status": "pending",
        "expires_at": expires_at, "public_token": token,
        "public_url": control_plane_partner_referral_url(token),
    }


def create_direct_invitation(
    conn: Any,
    *,
    actor: dict[str, Any],
    recipient_email: str,
    recipient_name: str,
    notes: str,
) -> tuple[bool, str, dict[str, Any] | None]:
    email = recipient_email.strip().lower()
    if email == "" or "@" not in email:
        return False, "Correo de invitación inválido.", None
    token = secrets.token_urlsafe(32)
    expires_at = invitation_expires_at_iso()
    cursor = conn.execute(
        """
        INSERT INTO tenant_invitations (
            invited_by_user_id, invited_by_role, partner_id, invitation_kind,
            recipient_email, recipient_name, token_hash, public_token, status,
            expires_at, notes, created_at, updated_at
        ) VALUES (?, ?, 0, 'direct_public', ?, ?, ?, ?, 'pending', ?, ?, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
        """,
        (int(actor.get("id") or 0), normalize_role(actor.get("role"))[:40], email, recipient_name.strip()[:190] or None, sha256_hex(token), token, expires_at, notes.strip()[:1000] or None),
    )
    return True, "ok", {
        "id": int(cursor.lastrowid or 0), "partner_id": 0, "invitation_kind": "direct_public", "recipient_email": email, "recipient_name": recipient_name.strip(),
        "status": "pending", "expires_at": expires_at, "notes": notes.strip(), "token": token, "public_url": control_plane_partner_referral_url(token),
    }


def send_direct_invitation_email(invitation: dict[str, Any]) -> tuple[bool, str]:
    recipient_name = str(invitation.get("recipient_name") or "").strip()
    greeting = f"Hola {recipient_name}," if recipient_name else "Hola,"
    public_url = str(invitation.get("public_url") or "").strip()
    subject = "Bienvenido a bordo: activa tu CRM NEXGestion"
    text_body = "\n".join(
        [
            greeting,
            "",
            "Bienvenido a bordo. Inicia sesión o crea tu cuenta, configura tu CRM y comienza tu prueba de 14 días desde:",
            public_url,
            "",
            "Por qué te interesa entrar ahora:",
            "- Centraliza clientes, oportunidades, tareas y seguimiento comercial.",
            "- Tu cuenta será la propietaria del CRM y continuará el pago desde su perfil.",
            "- Durante la prueba puedes configurar los módulos gratuitos que necesites.",
            "- Verás el estado de creación y facturación desde tu cuenta.",
            "",
            f"El enlace caduca en {CP_INVITATION_TTL_HOURS} horas y solo puede usarse con este correo.",
        ]
    )
    html_body = invitation_email_html(
        title="Crea tu CRM NEXGestion",
        intro=f"{greeting} te hemos preparado una invitación para crear tu CRM. Tras identificarte, comenzará una prueba de 14 días y gestionarás el pago desde tu cuenta.",
        cta_url=public_url,
        cta_label="Crear mi CRM",
        footer_note=f"El enlace caduca en {CP_INVITATION_TTL_HOURS} horas y solo puede usarse con el correo invitado.",
    )
    return smtp_send_from_tools(
        str(invitation.get("recipient_email") or "").strip().lower(),
        subject,
        text_body,
        html_body,
    )


def send_partner_invitation_email(actor: dict[str, Any], invitation: dict[str, Any]) -> tuple[bool, str]:
    public_url = str(invitation.get("public_url") or "").strip()
    if public_url == "":
        return False, "No se pudo generar la URL pública de invitación."
    recipient_name = str(invitation.get("recipient_name") or "").strip()
    greeting = f"Hola {recipient_name}," if recipient_name else "Hola,"
    sender_email = str(actor.get("email") or "").strip().lower()
    assisted = str(invitation.get("invitation_kind") or "").strip().lower() == "partner_assisted_claim"
    subject = "Reclama tu CRM NEXGestion" if assisted else "Tu invitación a NEXGestion"
    action_line = (
        "Tu Partner ya está preparando el CRM. Inicia sesión o crea tu cuenta con este correo para reclamarlo e iniciar tu prueba de 14 días:"
        if assisted else "Inicia sesión o crea tu cuenta con este correo para configurar tu CRM:"
    )
    body = "\n".join(
        [
            greeting,
            "",
            "Tu partner te ha recomendado NEXGestion.",
            action_line,
            public_url,
            "",
            "Por qué usar NEXGestion:",
            "- Centraliza clientes, tareas y oportunidades sin depender de hojas sueltas.",
            "- Tu cuenta será la propietaria del CRM y gestionará su pago directamente.",
            "- El partner puede administrar el CRM para completar su configuración; puedes retirarlo cuando quieras.",
            "",
            f"El enlace caduca en {CP_INVITATION_TTL_HOURS} horas y solo puede usarse una vez.",
            "",
            f"Partner remitente: {sender_email or 'partner'}",
        ]
    )
    html_body = invitation_email_html(
        title="Reclama tu CRM NEXGestion" if assisted else "Activa tu CRM con NEXGestion",
        intro=(f"{greeting} tu Partner ya ha preparado el CRM. Al reclamarlo, tu cuenta será la titular y comenzará tu prueba directa de 14 días." if assisted else f"{greeting} tu partner te ha recomendado NEXGestion. Tu cuenta será la titular del CRM y de su facturación."),
        cta_url=public_url,
        cta_label="Reclamar mi CRM" if assisted else "Crear mi CRM",
        footer_note=f"El enlace caduca en {CP_INVITATION_TTL_HOURS} horas y solo puede usarse una vez. El Checkout se realiza siempre desde tu propia cuenta.",
        sender_label=sender_email or "Partner oficial",
    )
    return smtp_send_from_tools(str(invitation.get("recipient_email") or "").strip().lower(), subject, body, html_body)


def customer_access_target_row(conn: Any, *, slug: str, email: str) -> dict[str, Any] | None:
    row = conn.execute(
        """
        SELECT
            t.id AS tenant_id,
            t.slug AS tenant_slug,
            t.domain AS tenant_domain,
            t.status AS tenant_status,
            t.billing_status AS tenant_billing_status,
            tr.id AS tenant_request_id,
            tr.admin_name,
            tr.admin_email,
            tr.notify_email_to,
            tr.partner_id,
            tr.next_payment_due_at,
            tr.billing_status AS request_billing_status,
            p.name AS partner_name
        FROM tenants t
        INNER JOIN tenant_requests tr ON tr.id = t.request_id
        LEFT JOIN partners p ON p.id = tr.partner_id
        WHERE t.slug = ?
          AND ? IN (LOWER(COALESCE(tr.admin_email, '')), LOWER(COALESCE(tr.notify_email_to, '')))
        ORDER BY tr.id DESC
        LIMIT 1
        """,
        (sanitize_slug(slug), str(email or "").strip().lower()),
    ).fetchone()
    return row_to_dict(row) if row else None


def customer_access_target_for_request_id(conn: Any, request_id: int) -> dict[str, Any] | None:
    row = conn.execute(
        """
        SELECT
            t.id AS tenant_id,
            t.slug AS tenant_slug,
            t.domain AS tenant_domain,
            t.status AS tenant_status,
            t.billing_status AS tenant_billing_status,
            tr.id AS tenant_request_id,
            tr.admin_name,
            tr.admin_email,
            tr.notify_email_to,
            tr.partner_id,
            tr.next_payment_due_at,
            tr.billing_status AS request_billing_status,
            p.name AS partner_name
        FROM tenant_requests tr
        LEFT JOIN tenants t ON t.request_id = tr.id
        LEFT JOIN partners p ON p.id = tr.partner_id
        WHERE tr.id = ?
        LIMIT 1
        """,
        (int(request_id or 0),),
    ).fetchone()
    return row_to_dict(row) if row else None


def customer_access_target_for_tenant_id(conn: Any, tenant_id: int, access_email: str = "") -> dict[str, Any] | None:
    row = conn.execute(
        """
        SELECT
            t.id AS tenant_id,
            t.slug AS tenant_slug,
            t.domain AS tenant_domain,
            t.status AS tenant_status,
            t.billing_status AS tenant_billing_status,
            tr.id AS tenant_request_id,
            tr.admin_name,
            tr.admin_email,
            tr.notify_email_to,
            tr.partner_id,
            tr.next_payment_due_at,
            tr.billing_status AS request_billing_status,
            p.name AS partner_name
        FROM tenants t
        INNER JOIN tenant_requests tr ON tr.id = t.request_id
        LEFT JOIN partners p ON p.id = tr.partner_id
        WHERE t.id = ?
        LIMIT 1
        """,
        (int(tenant_id or 0),),
    ).fetchone()
    item = row_to_dict(row) if row else None
    if item and access_email.strip():
        preferred = access_email.strip().lower()
        item["notify_email_to"] = preferred
        if str(item.get("admin_email") or "").strip().lower() != preferred:
            item["admin_email"] = preferred
    return item


def issue_customer_access_token(conn: Any, target: dict[str, Any]) -> dict[str, Any]:
    token = secrets.token_urlsafe(32)
    expires_at = customer_access_expires_at_iso()
    conn.execute(
        """
        INSERT INTO customer_access_tokens (
            tenant_id, tenant_request_id, access_email, token_hash, expires_at
        ) VALUES (?, ?, ?, ?, ?)
        """,
        (
            int(target["tenant_id"]),
            int(target["tenant_request_id"]),
            str(target["admin_email"] or target["notify_email_to"] or "").strip().lower(),
            sha256_hex(token),
            expires_at,
        ),
    )
    return {
        "token": token,
        "expires_at": expires_at,
        "access_email": str(target["admin_email"] or target["notify_email_to"] or "").strip().lower(),
        "tenant_slug": str(target["tenant_slug"] or "").strip().lower(),
        "tenant_domain": str(target["tenant_domain"] or "").strip().lower(),
    }


def public_onboarding_welcome_email(*, payload: dict[str, Any], trial_days: int) -> tuple[str, str, str]:
    recipient = str(payload.get("admin_email") or payload.get("notify_email_to") or "").strip().lower()
    name = str(payload.get("admin_name") or "").strip()
    greeting = f"Hola {name}," if name else "Hola,"
    domain = str(payload.get("domain") or "").strip().lower()
    tenant_url = f"https://{domain}" if domain else ""
    password = str(payload.get("admin_password") or "").strip()
    signup_mode = str(payload.get("signup_mode") or "public_demo").strip().lower()
    is_trial = signup_mode in {"public_demo", "public_tenant"}
    trial_note = f"Tu prueba dura {trial_days} días y no requiere tarjeta." if is_trial else "Tu tenant ha quedado creado con el plan contratado."
    body = "\n".join(
        [
            greeting,
            "",
            "Tu CRM de NEXGestion ya está listo.",
            f"Empresa/CRM: {payload.get('business_name') or '-'}",
            f"Acceso: {tenant_url}",
            f"Usuario: {recipient}",
            f"Contraseña inicial: {password}",
            "",
            trial_note,
            "Conserva este correo en un lugar seguro y cambia la contraseña después del primer acceso.",
        ]
    )
    safe_domain = html_escape(domain)
    safe_url = html_escape(tenant_url, quote=True)
    safe_recipient = html_escape(recipient)
    safe_password = html_escape(password)
    safe_business = html_escape(str(payload.get("business_name") or "-"))
    safe_trial_note = html_escape(trial_note)
    html_body = f"""<!doctype html>
<html lang="es"><body style="margin:0;background:#f4f7fb;padding:24px;font-family:Arial,sans-serif;color:#061832">
  <div style="max-width:640px;margin:0 auto;background:#fff;border:2px solid #061832;box-shadow:8px 8px 0 #061832">
    <div style="background:#061832;padding:28px;color:#fff"><div style="font-size:11px;font-weight:900;letter-spacing:.16em;text-transform:uppercase;color:#ffddd9">NEXGestion · acceso listo</div><h1 style="font-size:34px;margin:8px 0 0">Tu CRM ya está preparado</h1></div>
    <div style="padding:28px"><p style="font-size:17px;font-weight:700">{html_escape(greeting)}</p><p>Ya puedes entrar en <a href="{safe_url}" style="color:#c43830;font-weight:900">{safe_domain}</a>.</p><table style="width:100%;border-collapse:collapse;font-size:14px"><tr><td style="padding:10px 0;font-weight:700">Empresa/CRM</td><td style="padding:10px 0">{safe_business}</td></tr><tr><td style="padding:10px 0;font-weight:700">Usuario</td><td style="padding:10px 0">{safe_recipient}</td></tr><tr><td style="padding:10px 0;font-weight:700">Contraseña inicial</td><td style="padding:10px 0;font-family:monospace;font-size:16px">{safe_password}</td></tr></table><p style="margin-top:22px;font-weight:700">{safe_trial_note}</p><a href="{safe_url}" style="display:block;text-align:center;background:#c43830;color:#fff;text-decoration:none;border:2px solid #061832;box-shadow:5px 5px 0 #061832;padding:15px;font-weight:900;text-transform:uppercase">Entrar en mi CRM</a><p style="font-size:12px;color:#64748b;margin-top:24px">Cambia la contraseña al entrar y no reenvíes este correo.</p></div>
  </div>
</body></html>"""
    return recipient, body, html_body


def send_public_onboarding_welcome_email(*, payload: dict[str, Any]) -> tuple[bool, str]:
    recipient, body, html_body = public_onboarding_welcome_email(payload=payload, trial_days=CP_PUBLIC_ORDER_TRIAL_DAYS)
    if not recipient or not str(payload.get("admin_password") or "").strip():
        return False, "Faltan el destinatario o las credenciales del alta pública."
    return smtp_send_from_tools(recipient, "Tu acceso a NEXGestion ya está listo", body, html_body)


def send_public_trial_payment_link_email(request_row: Any, payment_url: str, *, reminder: bool = False) -> tuple[bool, str]:
    recipient = str(request_row["admin_email"] or request_row["notify_email_to"] or "").strip().lower()
    if not recipient or not payment_url:
        return False, "Faltan destinatario o enlace de pago."
    slug = str(request_row["slug"] or "").strip().lower()
    subject = "Recordatorio: completa el pago de tu CRM NEXGestion" if reminder else "Tu enlace de pago de NEXGestion ya está disponible"
    body = "\n".join(
        [
            f"Hola {request_row['admin_name'] or ''},".strip(),
            "",
            f"La prueba del tenant {slug} ha terminado.",
            "Puedes pagar para conservar el mismo subdominio, los datos y la configuración del CRM:",
            payment_url,
            "",
            "Si no se completa el pago, el acceso se bloqueará al día siguiente.",
        ]
    )
    safe_url = html_escape(payment_url, quote=True)
    safe_slug = html_escape(slug)
    html_body = f"""<!doctype html><html lang="es"><body style="margin:0;background:#f4f7fb;padding:24px;font-family:Arial,sans-serif;color:#061832"><div style="max-width:620px;margin:0 auto;background:#fff;border:2px solid #061832;box-shadow:8px 8px 0 #061832;padding:28px"><div style="font-size:11px;font-weight:900;letter-spacing:.16em;text-transform:uppercase;color:#c43830">NEXGestion · facturación</div><h1 style="font-size:30px;margin:8px 0 18px">Conserva tu CRM</h1><p>La prueba de <strong>{safe_slug}</strong> ha terminado. Completa el pago para mantener el mismo tenant y sus datos.</p><a href="{safe_url}" style="display:block;text-align:center;background:#c43830;color:#fff;text-decoration:none;border:2px solid #061832;box-shadow:5px 5px 0 #061832;padding:15px;font-weight:900;text-transform:uppercase">Abrir enlace de pago</a><p style="font-size:12px;color:#64748b;margin-top:24px;word-break:break-all">{safe_url}</p></div></body></html>"""
    return smtp_send_from_tools(recipient, subject, body, html_body)


def send_customer_access_email(target: dict[str, Any], token_data: dict[str, Any]) -> tuple[bool, str]:
    public_url = control_plane_customer_access_url(str(token_data.get("token") or ""))
    recipient_name = str(target.get("admin_name") or "").strip()
    greeting = f"Hola {recipient_name}," if recipient_name else "Hola,"
    body = "\n".join(
        [
            greeting,
            "",
            "Tu área de historial y facturación de NEXGestion ya está disponible desde este enlace seguro:",
            public_url,
            "",
            f"Tenant: {target.get('tenant_slug')}.{TENANT_DOMAIN_SUFFIX}",
            f"Caduca en {CP_CUSTOMER_ACCESS_TTL_HOURS} horas.",
            "",
            "Desde ahí podrás revisar el plan CRM, módulos adquiridos y eventos de cobro del tenant.",
        ]
    )
    html_body = invitation_email_html(
        title="Consulta tu historial y facturación",
        intro=f"{greeting} ya puedes entrar al área privada de facturación de tu tenant en NEXGestion.",
        cta_url=public_url,
        cta_label="Abrir mi historial",
        footer_note=f"El enlace caduca en {CP_CUSTOMER_ACCESS_TTL_HOURS} horas y sirve solo para consultar facturación e historial del tenant.",
    )
    return smtp_send_from_tools(str(token_data.get("access_email") or "").strip().lower(), "Tu historial de NEXGestion", body, html_body)


def send_tenant_admin_password_reset_email(target: dict[str, Any], new_password: str) -> tuple[bool, str]:
    recipient = str(target.get("admin_email") or target.get("notify_email_to") or "").strip().lower()
    if not recipient or not str(new_password or "").strip():
        return False, "Faltan destinatario o nueva contraseña."
    name = str(target.get("admin_name") or "").strip()
    greeting = f"Hola {name}," if name else "Hola,"
    slug = str(target.get("tenant_slug") or "").strip().lower()
    domain = str(target.get("tenant_domain") or "").strip()
    tenant_url = domain if domain.startswith(("http://", "https://")) else f"https://{domain}" if domain else ""
    body = "\n".join(
        [
            greeting,
            "",
            "Se ha solicitado un restablecimiento de la contraseña de administrador de tu CRM NEXGestion.",
            f"CRM: {slug or '-'}",
            f"Acceso: {tenant_url or '-'}",
            f"Usuario: {recipient}",
            f"Nueva contraseña: {new_password}",
            "",
            "Cambia esta contraseña después de iniciar sesión y no reenvíes este correo.",
        ]
    )
    safe_url = html_escape(tenant_url, quote=True)
    safe_domain = html_escape(domain or tenant_url)
    safe_slug = html_escape(slug or "-")
    safe_recipient = html_escape(recipient)
    safe_password = html_escape(new_password)
    html_body = f"""<!doctype html><html lang="es"><body style="margin:0;background:#f4f7fb;padding:24px;font-family:Arial,sans-serif;color:#061832"><div style="max-width:640px;margin:0 auto;background:#fff;border:2px solid #061832;box-shadow:8px 8px 0 #061832"><div style="background:#061832;padding:28px;color:#fff"><div style="font-size:11px;font-weight:900;letter-spacing:.16em;text-transform:uppercase;color:#ffddd9">NEXGestion · seguridad</div><h1 style="font-size:30px;margin:8px 0 0">Contraseña restablecida</h1></div><div style="padding:28px"><p style="font-size:17px;font-weight:700">{html_escape(greeting)}</p><p>La contraseña de administrador de tu CRM ha sido restablecida.</p><table style="width:100%;border-collapse:collapse;font-size:14px"><tr><td style="padding:10px 0;font-weight:700">CRM</td><td style="padding:10px 0">{safe_slug}</td></tr><tr><td style="padding:10px 0;font-weight:700">Acceso</td><td style="padding:10px 0"><a href="{safe_url}" style="color:#c43830">{safe_domain}</a></td></tr><tr><td style="padding:10px 0;font-weight:700">Usuario</td><td style="padding:10px 0">{safe_recipient}</td></tr><tr><td style="padding:10px 0;font-weight:700">Nueva contraseña</td><td style="padding:10px 0;font-family:monospace;font-size:16px">{safe_password}</td></tr></table><p style="font-size:12px;color:#64748b;margin-top:24px">Cámbiala después de entrar y no reenvíes este correo.</p></div></div></body></html>"""
    return smtp_send_from_tools(recipient, "Restablecimiento de acceso de tu CRM NEXGestion", body, html_body)


def try_send_customer_access_email(*, request_id: int = 0, tenant_id: int = 0, access_email: str = "") -> tuple[bool, str]:
    conn = db()
    try:
        target = None
        if request_id > 0:
            target = customer_access_target_for_request_id(conn, request_id)
        elif tenant_id > 0:
            target = customer_access_target_for_tenant_id(conn, tenant_id, access_email=access_email)
        if not target:
            return False, "tenant no encontrado para acceso cliente"
        token_data = issue_customer_access_token(conn, target)
        sent_ok, sent_msg = send_customer_access_email(target, token_data)
        if not sent_ok:
            conn.rollback()
            return False, sent_msg
        conn.commit()
        audit_log(
            "customer_access.token_issued",
            "tenant",
            str(target.get("tenant_slug") or ""),
            str(token_data.get("access_email") or ""),
            "Magic link de facturación enviado automáticamente",
            actor={"id": 0, "email": str(token_data.get("access_email") or ""), "role": "system"},
        )
        return True, "ok"
    finally:
        conn.close()


def list_customer_invoice_events(conn: Any, subscription_id: str) -> list[dict[str, Any]]:
    if subscription_id.strip() == "":
        return []
    rows = conn.execute(
        """
        SELECT event_type, payload_json, processed_at, created_at
        FROM billing_webhook_events
        WHERE event_type IN ('invoice.paid', 'invoice.payment_failed')
        ORDER BY id DESC
        """
    ).fetchall()
    out: list[dict[str, Any]] = []
    for row in rows:
        payload_raw = str(row["payload_json"] or "").strip()
        if payload_raw == "":
            continue
        try:
            payload = json.loads(payload_raw)
        except json.JSONDecodeError:
            continue
        event_data = stripe_object_value(stripe_object_value(payload, "data", {}), "object", {})
        if str(stripe_object_value(event_data, "subscription", "") or "").strip() != subscription_id:
            continue
        amount_paid_cents = int(stripe_object_value(event_data, "amount_paid", 0) or 0)
        amount_due_cents = int(stripe_object_value(event_data, "amount_due", 0) or 0)
        out.append(
            {
                "event_type": str(row["event_type"] or "").strip(),
                "stripe_invoice_id": str(stripe_object_value(event_data, "id", "") or "").strip(),
                "currency": str(stripe_object_value(event_data, "currency", "eur") or "eur").strip().upper(),
                "amount_cents": amount_paid_cents or amount_due_cents,
                "status": str(stripe_object_value(event_data, "status", "") or "").strip().lower(),
                "created_at": str(row["processed_at"] or row["created_at"] or "").strip(),
            }
        )
    return out


def customer_account_payment_history(conn: Any, customer_user_id: int, *, limit: int = 12) -> tuple[list[dict[str, Any]], bool]:
    """Return processed Stripe payments for subscriptions explicitly owned by a customer."""
    subscription_rows = conn.execute(
        """
        SELECT tr.id AS tenant_request_id, tr.slug, tr.business_name,
               bs.stripe_subscription_id, ba.stripe_customer_id
        FROM tenant_requests tr
        INNER JOIN billing_subscriptions bs ON bs.id = tr.billing_subscription_id
        INNER JOIN billing_accounts ba ON ba.id = bs.billing_account_id
        WHERE tr.requester_user_id = ?
          AND ba.account_type = 'direct'
          AND bs.stripe_subscription_id IS NOT NULL
          AND bs.stripe_subscription_id <> ''
        ORDER BY tr.id DESC
        """,
        (int(customer_user_id),),
    ).fetchall()
    subscriptions = {
        str(row["stripe_subscription_id"] or "").strip(): row_to_dict(row)
        for row in subscription_rows
        if str(row["stripe_subscription_id"] or "").strip()
    }
    has_billing_portal = any(str(row["stripe_customer_id"] or "").strip() for row in subscription_rows)
    if not subscriptions:
        return [], has_billing_portal

    rows = conn.execute(
        """
        SELECT event_type, payload_json, processed_at, created_at
        FROM billing_webhook_events
        WHERE event_type = 'invoice.paid'
        ORDER BY id DESC
        """
    ).fetchall()
    payments: list[dict[str, Any]] = []
    for row in rows:
        try:
            payload = json.loads(str(row["payload_json"] or ""))
        except json.JSONDecodeError:
            continue
        event_data = stripe_object_value(stripe_object_value(payload, "data", {}), "object", {})
        subscription_id = str(stripe_object_value(event_data, "subscription", "") or "").strip()
        owner = subscriptions.get(subscription_id)
        if not owner:
            continue
        amount_cents = int(stripe_object_value(event_data, "amount_paid", 0) or 0)
        if amount_cents <= 0:
            continue
        payments.append(
            {
                "tenant_request_id": int(owner.get("tenant_request_id") or 0),
                "tenant_label": str(owner.get("business_name") or owner.get("slug") or "CRM").strip(),
                "stripe_invoice_id": str(stripe_object_value(event_data, "id", "") or "").strip(),
                "amount_cents": amount_cents,
                "currency": str(stripe_object_value(event_data, "currency", "eur") or "eur").strip().upper(),
                "paid_at": str(row["processed_at"] or row["created_at"] or "").strip(),
            }
        )
        if len(payments) >= max(1, min(int(limit), 50)):
            break
    return payments, has_billing_portal


def customer_billing_snapshot(conn: Any, customer: dict[str, Any]) -> dict[str, Any]:
    request_row = conn.execute(
        "SELECT * FROM tenant_requests WHERE id = ? LIMIT 1",
        (int(customer["tenant_request_id"]),),
    ).fetchone()
    tenant_row = conn.execute(
        "SELECT * FROM tenants WHERE id = ? LIMIT 1",
        (int(customer["tenant_id"]),),
    ).fetchone()
    request_data = row_to_dict(request_row) if request_row else {}
    tenant_data = row_to_dict(tenant_row) if tenant_row else {}
    lines = [
        row_to_dict(row)
        for row in conn.execute(
            "SELECT * FROM tenant_request_billing_lines WHERE tenant_request_id = ? ORDER BY CASE line_kind WHEN 'crm_base' THEN 0 ELSE 1 END, id ASC",
            (int(customer["tenant_request_id"]),),
        ).fetchall()
    ]
    entitlements = tenant_entitlement_rows(conn, tenant_id=int(customer["tenant_id"]))
    subscription = conn.execute(
        """
        SELECT bs.*, ba.contact_email
        FROM billing_subscriptions bs
        LEFT JOIN billing_accounts ba ON ba.id = bs.billing_account_id
        WHERE bs.id = ? LIMIT 1
        """,
        (request_data.get("billing_subscription_id"),),
    ).fetchone() if request_data.get("billing_subscription_id") else None
    subscription_data = row_to_dict(subscription) if subscription else {}
    monthly_total_cents = sum(
        int(item.get("net_amount_cents") or 0)
        for item in lines
        if str(item.get("billing_type") or "").strip().lower() == "monthly"
           and str(item.get("status") or "").strip().lower() in {"trial", "invoice_pending", "active"}
    )
    direct_purchases = [
        item for item in entitlements
        if str(item.get("acquisition_channel") or "").strip().lower() == "direct"
    ]
    for line in lines:
        line["billing_type_label"] = customer_billing_type_label(line.get("billing_type"))
        line["status_label"] = customer_line_status_label(line.get("status"))
    for item in direct_purchases:
        item["status_label"] = customer_line_status_label(item.get("status"))
        item["has_portal"] = bool(item.get("billing_account_id"))
    invoice_events = list_customer_invoice_events(conn, str(subscription_data.get("stripe_subscription_id") or ""))
    for item in invoice_events:
        item["event_type_label"] = customer_invoice_event_label(item.get("event_type"))
    source_label = request_source_label(request_data.get("source_type")) if request_data else "tenant"
    return {
        "tenant": tenant_data,
        "request": request_data,
        "subscription": subscription_data,
        "billing_lines": lines,
        "monthly_total_cents": monthly_total_cents,
        "invoice_events": invoice_events,
        "direct_purchases": direct_purchases,
        "source_label": source_label,
        "billing_status_label": customer_billing_status_label(tenant_data.get("billing_status") or request_data.get("billing_status")),
        "has_billing_portal": bool(subscription_data.get("stripe_customer_id")),
    }


def direct_module_offer_map(conn: Any, module_slugs: list[str]) -> dict[str, dict[str, Any]]:
    normalized = [sanitize_slug(slug) for slug in module_slugs if sanitize_slug(slug) != ""]
    if not normalized:
        return {}
    rows = conn.execute(
        f"""
        SELECT bo.*, bs.service_code
        FROM billing_offers bo
        INNER JOIN billing_services bs ON bs.id = bo.billing_service_id
        WHERE bo.status = 'published'
          AND bo.sales_channel = 'direct'
          AND bs.service_kind = 'module'
          AND bs.service_code IN ({",".join("?" for _ in normalized)})
        ORDER BY bo.id DESC
        """,
        tuple(f"module_{slug}" for slug in normalized),
    ).fetchall()
    out: dict[str, dict[str, Any]] = {}
    for row in rows:
        item = row_to_dict(row)
        slug = str(item.get("service_code") or "").removeprefix("module_").strip().lower()
        if slug == "" or slug in out:
            continue
        out[slug] = item
    return out


def tenant_billing_snapshot(conn: Any, tenant_slug: str) -> dict[str, Any]:
    resolved_slug = sanitize_slug(tenant_slug)
    if resolved_slug == "":
        return {
            "tenant": {},
            "request": {},
            "subscription": {},
            "billing_lines": [],
            "direct_purchases": [],
            "invoice_events": [],
            "monthly_total_cents": 0,
            "monthly_total_label": format_cents(0),
            "contract_monthly_cents": 0,
            "contract_monthly_label": format_cents(0),
            "direct_monthly_cents": 0,
            "direct_monthly_label": format_cents(0),
            "one_time_total_cents": 0,
            "one_time_total_label": format_cents(0),
            "billing_status_label": customer_billing_status_label(""),
            "has_billing_portal": False,
        }

    tenant_row = conn.execute("SELECT * FROM tenants WHERE slug = ? LIMIT 1", (resolved_slug,)).fetchone()
    tenant_data = row_to_dict(tenant_row) if tenant_row else {}

    request_row = None
    if tenant_data.get("request_id"):
        request_row = conn.execute(
            "SELECT * FROM tenant_requests WHERE id = ? LIMIT 1",
            (int(tenant_data["request_id"]),),
        ).fetchone()
    if not request_row:
        request_row = conn.execute(
            "SELECT * FROM tenant_requests WHERE slug = ? ORDER BY id DESC LIMIT 1",
            (resolved_slug,),
        ).fetchone()
    request_data = row_to_dict(request_row) if request_row else {}

    lines: list[dict[str, Any]] = []
    if request_data.get("id"):
        lines = [
            row_to_dict(row)
            for row in conn.execute(
                "SELECT * FROM tenant_request_billing_lines WHERE tenant_request_id = ? ORDER BY CASE line_kind WHEN 'crm_base' THEN 0 ELSE 1 END, id ASC",
                (int(request_data["id"]),),
            ).fetchall()
        ]

    tenant_id = int(tenant_data.get("id") or 0)
    entitlements = tenant_entitlement_rows(conn, tenant_id=tenant_id) if tenant_id > 0 else []
    direct_purchases = [
        item for item in entitlements
        if str(item.get("acquisition_channel") or "").strip().lower() == "direct"
    ]
    direct_offer_index = direct_module_offer_map(
        conn,
        [str(item.get("module_slug") or "").strip().lower() for item in direct_purchases],
    )

    subscription = conn.execute(
        """
        SELECT bs.*, ba.contact_email
        FROM billing_subscriptions bs
        LEFT JOIN billing_accounts ba ON ba.id = bs.billing_account_id
        WHERE bs.id = ? LIMIT 1
        """,
        (request_data.get("billing_subscription_id"),),
    ).fetchone() if request_data.get("billing_subscription_id") else None
    subscription_data = row_to_dict(subscription) if subscription else {}

    contract_monthly_cents = sum(
        int(item.get("net_amount_cents") or 0)
        for item in lines
        if str(item.get("billing_type") or "").strip().lower() == "monthly"
        and str(item.get("status") or "").strip().lower() in {"trial", "invoice_pending", "active"}
    )
    one_time_total_cents = sum(
        int(item.get("net_amount_cents") or 0)
        for item in lines
        if str(item.get("billing_type") or "").strip().lower() == "one_time"
        and str(item.get("status") or "").strip().lower() == "active"
    )
    direct_monthly_cents = 0

    for line in lines:
        line["billing_type_label"] = customer_billing_type_label(line.get("billing_type"))
        line["status_label"] = customer_line_status_label(line.get("status"))

    for item in direct_purchases:
        module_slug = str(item.get("module_slug") or "").strip().lower()
        offer = direct_offer_index.get(module_slug, {})
        billing_type = str(offer.get("billing_type") or "one_time").strip().lower() or "one_time"
        amount_cents = int(item.get("amount_cents") or offer.get("amount_cents") or 0)
        item["billing_type"] = billing_type
        item["billing_type_label"] = customer_billing_type_label(billing_type)
        item["status_label"] = customer_line_status_label(item.get("status"))
        item["amount_cents"] = amount_cents
        item["amount_label"] = format_cents(amount_cents)
        item["has_portal"] = bool(item.get("billing_account_id"))
        if billing_type == "monthly" and str(item.get("status") or "").strip().lower() == "active":
            direct_monthly_cents += amount_cents
        if billing_type == "one_time" and str(item.get("status") or "").strip().lower() == "active":
            one_time_total_cents += amount_cents

    invoice_events = list_customer_invoice_events(conn, str(subscription_data.get("stripe_subscription_id") or ""))
    for item in invoice_events:
        item["event_type_label"] = customer_invoice_event_label(item.get("event_type"))

    monthly_total_cents = contract_monthly_cents + direct_monthly_cents
    return {
        "tenant": tenant_data,
        "request": request_data,
        "subscription": subscription_data,
        "billing_lines": lines,
        "direct_purchases": direct_purchases,
        "invoice_events": invoice_events,
        "monthly_total_cents": monthly_total_cents,
        "monthly_total_label": format_cents(monthly_total_cents),
        "contract_monthly_cents": contract_monthly_cents,
        "contract_monthly_label": format_cents(contract_monthly_cents),
        "direct_monthly_cents": direct_monthly_cents,
        "direct_monthly_label": format_cents(direct_monthly_cents),
        "one_time_total_cents": one_time_total_cents,
        "one_time_total_label": format_cents(one_time_total_cents),
        "billing_status_label": customer_billing_status_label(tenant_data.get("billing_status") or request_data.get("billing_status")),
        "has_billing_portal": bool(subscription_data.get("stripe_customer_id")),
    }


def resolve_tenant_billing_account(conn: Any, tenant_slug: str) -> tuple[dict[str, Any] | None, dict[str, Any] | None]:
    request_row = conn.execute(
        "SELECT * FROM tenant_requests WHERE slug = ? ORDER BY id DESC LIMIT 1",
        (sanitize_slug(tenant_slug),),
    ).fetchone()
    if not request_row:
        return None, None
    request_data = row_to_dict(request_row)

    candidates: list[Any] = []
    if request_data.get("billing_account_id"):
        account = conn.execute(
            "SELECT * FROM billing_accounts WHERE id = ? LIMIT 1",
            (int(request_data["billing_account_id"]),),
        ).fetchone()
        if account and str(account["stripe_customer_id"] or "").strip():
            return request_data, row_to_dict(account)

    if request_data.get("billing_subscription_id"):
        account = conn.execute(
            """
            SELECT ba.*
            FROM billing_subscriptions bs
            INNER JOIN billing_accounts ba ON ba.id = bs.billing_account_id
            WHERE bs.id = ? LIMIT 1
            """,
            (int(request_data["billing_subscription_id"]),),
        ).fetchone()
        if account and str(account["stripe_customer_id"] or "").strip():
            return request_data, row_to_dict(account)

    tenant = conn.execute("SELECT id, partner_id FROM tenants WHERE slug = ? LIMIT 1", (sanitize_slug(tenant_slug),)).fetchone()
    if tenant:
        entitlement_account = conn.execute(
            """
            SELECT ba.*
            FROM tenant_module_entitlements tme
            INNER JOIN billing_accounts ba ON ba.id = tme.billing_account_id
            WHERE tme.tenant_id = ?
              AND tme.billing_account_id IS NOT NULL
              AND ba.stripe_customer_id IS NOT NULL
              AND ba.stripe_customer_id <> ''
            ORDER BY tme.id DESC
            LIMIT 1
            """,
            (int(tenant["id"] or 0),),
        ).fetchone()
        if entitlement_account:
            return request_data, row_to_dict(entitlement_account)
        if int(tenant["partner_id"] or 0) > 0:
            partner_account = conn.execute(
                """
                SELECT *
                FROM billing_accounts
                WHERE partner_id = ?
                  AND stripe_customer_id IS NOT NULL
                  AND stripe_customer_id <> ''
                ORDER BY id DESC
                LIMIT 1
                """,
                (int(tenant["partner_id"] or 0),),
            ).fetchone()
            if partner_account:
                return request_data, row_to_dict(partner_account)

    return request_data, None


def find_open_invitation_by_token(conn: Any, token: str) -> dict[str, Any] | None:
    token_hash = sha256_hex(token.strip())
    row = conn.execute(
        """
        SELECT *
        FROM tenant_invitations
        WHERE token_hash = ?
        ORDER BY id DESC
        LIMIT 1
        """,
        (token_hash,),
    ).fetchone()
    if not row:
        return None
    expire_pending_invitations(conn)
    refreshed = conn.execute("SELECT * FROM tenant_invitations WHERE id = ? LIMIT 1", (int(row["id"] or 0),)).fetchone()
    if not refreshed:
        return None
    return hydrate_invitation_row(refreshed)


@app.route("/order", methods=["GET", "POST"])
def public_direct_order():
    """Temporary compatibility for legacy direct-invitation links.

    Public checkout was retired: no unauthenticated request may create a
    tenant request, Stripe customer, Checkout, or provisioning job here.
    """
    token = str(request.values.get("token") or "").strip()
    if token == "":
        return redirect(url_for("customer_account"))
    conn = db()
    try:
        invitation = find_open_invitation_by_token(conn, token)
        if not invitation or str(invitation.get("invitation_kind") or "").strip().lower() != "direct_public":
            abort(404)
        session["cp_partner_referral_token"] = token
        session["cp_login_return_path"] = "/account/onboarding"
    finally:
        conn.close()
    return redirect(url_for("customer_onboarding") if me() else url_for("login"))

    # Kept below only until the legacy public-checkout implementation can be
    # physically removed alongside its historical Stripe cleanup tooling.
    embedded = str(request.values.get("embed") or "").strip() == "1"
    checkout_mode = str(request.values.get("mode") or "trial").strip().lower()
    if checkout_mode not in {"trial", "pay_now"}:
        checkout_mode = "trial"
    profile = str(request.values.get("profile") or "demo").strip().lower()
    if profile not in {"demo", "tenant"}:
        profile = "demo"
    error = ""
    rate_limited = False
    form_data = {"slug": "", "business_name": "", "admin_name": "", "admin_email": "", "contact_phone": ""}
    if request.method == "POST":
        form_data = {key: str(request.form.get(key) or "").strip() for key in form_data}
        form_data["slug"] = sanitize_slug(form_data["slug"])
        form_data["admin_email"] = form_data["admin_email"].lower()
        checkout_mode = str(request.form.get("checkout_mode") or checkout_mode).strip().lower()
        profile = str(request.form.get("profile") or profile).strip().lower()
    conn = db()
    try:
        invitation = find_open_invitation_by_token(conn, token) if token else None
        if token and (not invitation or str(invitation.get("invitation_kind") or "partner") != "direct_public"):
            abort(404)
        if invitation:
            checkout_mode = "pay_now"
            profile = "tenant"
        else:
            checkout_mode = "trial"
            profile = "demo"
        if invitation:
            form_data["admin_name"] = form_data["admin_name"] or str(invitation.get("recipient_name") or "")
            form_data["admin_email"] = form_data["admin_email"] or str(invitation.get("recipient_email") or "")
        catalog = direct_checkout_catalog(conn)
        if request.method == "POST":
            if not public_order_turnstile_enabled():
                error = "El alta pública no está disponible temporalmente."
            else:
                try:
                    rate_allowed, _ = consume_public_order_rate_limit(conn, control_plane_client_ip())
                except Exception:
                    conn.rollback()
                    rate_allowed = False
                    error = "No se pudo validar la solicitud. Inténtalo de nuevo más tarde."
                if not rate_allowed and error == "":
                    rate_limited = True
                    error = "Has alcanzado el límite de solicitudes. Inténtalo más tarde."
            honeypot_value = str(request.form.get(CP_PUBLIC_ORDER_HONEYPOT_FIELD) or "").strip()
            if error == "" and honeypot_value:
                error = "Solicitud inválida."
            elif error == "" and invitation and invitation["status"] != "pending":
                error = "Esta invitación ya no está disponible."
            elif error == "":
                ok_turnstile, message = verify_control_plane_turnstile(
                    request.form.get("cf-turnstile-response", ""),
                    control_plane_client_ip(),
                    required=True,
                )
                if not ok_turnstile:
                    error = message
            if checkout_mode not in {"trial", "pay_now"}:
                checkout_mode = "trial"
            if profile not in {"demo", "tenant"}:
                profile = "demo"
            if checkout_mode == "pay_now" and not invitation:
                error = "El pago inmediato solo está disponible mediante un enlace de invitación."
            if checkout_mode == "pay_now":
                profile = "tenant"
            if not error and (not form_data["slug"] or not form_data["business_name"] or not form_data["admin_name"] or not form_data["admin_email"] or not form_data["contact_phone"]):
                error = "Completa los datos del tenant y del administrador."
            password = str(request.form.get("admin_password") or "").strip()
            if not error and profile == "tenant" and len(password) < 10:
                error = "La contraseña inicial debe tener al menos 10 caracteres."
            if not error and invitation and form_data["admin_email"] != str(invitation.get("recipient_email") or "").strip().lower():
                error = "El email debe coincidir con el destinatario de la invitación."
            if not error and slug_has_conflict(conn, form_data["slug"], ignore_invitation_id=int(invitation["id"]) if invitation else None):
                error = "Ese subdominio ya está ocupado o reservado."
            try:
                if invitation:
                    offer_id = int(str(request.form.get("offer_id") or "0"))
                    selected_slugs = request.form.getlist("module_slugs")
                else:
                    offer_id = int(catalog["offers"][0]["id"]) if catalog.get("offers") else 0
                    selected_slugs = []
                offer, checkout_modules = contract_lines_for_direct_checkout(conn, offer_id=offer_id, selected_slugs=selected_slugs)
            except ValueError as exc:
                offer, checkout_modules = None, []
                if not error:
                    error = str(exc)
            if not error and offer:
                signup_mode = "public_pay_now" if checkout_mode == "pay_now" else ("public_tenant" if profile == "tenant" else "public_demo")
                if profile == "demo":
                    password = secrets.token_urlsafe(12)
                domain = f"{form_data['slug']}.{TENANT_DOMAIN_SUFFIX}".lower()
                req = conn.execute(
                    """
                    INSERT INTO tenant_requests (
                        partner_id, slug, domain, tenant_port, admin_name, admin_email, admin_password,
                        mariadb_container, mariadb_root_password, db_name, db_user, db_pass, notify_email_to,
                        signup_mode, business_name, contact_phone, status, provision_status, approval_status, source_type, notes, billing_offer_id, billing_status, contract_locked_at
                    ) VALUES (0, ?, ?, '8180', ?, ?, ?, 'nexgestion_mariadb', '', ?, ?, ?, ?, ?, ?, ?,
                              'pending', 'pending', 'pending', ?, ?, ?, 'checkout_pending', CURRENT_TIMESTAMP)
                    """,
                    (
                        form_data["slug"], domain, form_data["admin_name"], form_data["admin_email"], password,
                        f"crm_{form_data['slug']}", f"crm_{form_data['slug']}", secrets.token_urlsafe(18), form_data["admin_email"],
                        signup_mode, form_data["business_name"], form_data["contact_phone"],
                        "direct_invitation_checkout" if invitation else "direct_public_checkout",
                        "Alta pública congelada antes del Checkout.", int(offer["id"]),
                    ),
                )
                request_id = int(req.lastrowid or 0)
                selected_modules = selected_catalog_modules([str(item["slug"]) for item in checkout_modules], channel="direct", conn=conn)
                save_request_module_selection(conn, request_id, selected_modules, "customer")
                persist_direct_contract_lines(conn, request_id, offer, checkout_modules)
                config = load_stripe_billing_config()
                stripe = stripe_client(config)
                account_id, customer_id = ensure_direct_billing_account(
                    conn,
                    stripe,
                    contact_email=form_data["admin_email"],
                    customer_name=form_data["admin_name"],
                    customer_metadata={"control_plane_request_id": str(request_id)},
                )
                session_data = create_subscription_checkout(
                    stripe, customer_id=customer_id, price_id=str(offer["stripe_price_id"]), trial_days=CP_PUBLIC_ORDER_TRIAL_DAYS if checkout_mode == "trial" else 0,
                    success_url=f"{control_plane_public_url()}/billing/checkout/success?request_id={request_id}", cancel_url=control_plane_direct_order_url(token),
                    metadata={"request_id": str(request_id), "partner_id": "0", "offer_id": str(offer["id"]), "tenant_slug": form_data["slug"], "signup_mode": signup_mode, "checkout_mode": checkout_mode, "contract_version": "direct_public_v2"},
                    payment_method_collection="if_required" if checkout_mode == "trial" else "always",
                    missing_payment_method="create_invoice" if checkout_mode == "trial" else "",
                )
                checkout_id = str(stripe_object_value(session_data, "id", "") or "").strip()
                checkout_url = str(stripe_object_value(session_data, "url", "") or "").strip()
                if not checkout_id or not checkout_url:
                    raise StripeBillingError("Stripe no devolvió el Checkout esperado.")
                subscription = conn.execute("INSERT INTO billing_subscriptions (billing_account_id, stripe_checkout_session_id, checkout_expires_at, status) VALUES (?, ?, ?, 'checkout_pending')", (account_id, checkout_id, next_payment_iso(7)))
                conn.execute("UPDATE tenant_requests SET billing_account_id = ?, billing_subscription_id = ?, billing_checkout_session_id = ? WHERE id = ?", (account_id, int(subscription.lastrowid or 0), checkout_id, request_id))
                if invitation:
                    conn.execute("UPDATE tenant_invitations SET status = 'accepted', accepted_at = ?, consumed_at = ?, accepted_slug = ?, request_id = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?", (now_utc_iso(), now_utc_iso(), form_data["slug"], request_id, int(invitation["id"])))
                conn.commit()
                audit_log("direct_public.checkout_created", "tenant_request", str(request_id), form_data["slug"], f"offer={offer['id']}; modules={','.join(item['slug'] for item in checkout_modules)}", actor={"id": 0, "role": "public", "partner_id": 0})
                if embedded:
                    return render_template("public_order_checkout_redirect.html", checkout_url=checkout_url)
                return redirect(checkout_url)
        if not public_order_turnstile_enabled() and not error:
            error = "El alta pública no está disponible temporalmente."
        return render_template(
            "public_order.html",
            catalog=catalog if invitation else {"offers": [], "modules": []},
            invitation=invitation,
            token=token,
            embedded=embedded,
            error=error,
            form_data=form_data,
            trial_days=CP_PUBLIC_ORDER_TRIAL_DAYS,
            tenant_domain_suffix=TENANT_DOMAIN_SUFFIX,
            turnstile_enabled=public_order_turnstile_enabled(),
            turnstile_site_key=CP_TURNSTILE_SITE_KEY,
            public_order_security_ready=public_order_turnstile_enabled(),
            honeypot_field=CP_PUBLIC_ORDER_HONEYPOT_FIELD,
            checkout_mode=checkout_mode,
            profile=profile,
        ), (429 if rate_limited else 400 if request.method == "POST" and error else 200)
    except StripeBillingError as exc:
        conn.rollback()
        return str(exc), 400
    finally:
        conn.close()


@app.get("/")
def home():
    user = me()
    if not user:
        customer = customer_me()
        if customer:
            return redirect(url_for("customer_dashboard"))
        return redirect(url_for("login"))
    if has_admin_access(user):
        return redirect(url_for("admin_dashboard"))
    conn = db()
    try:
        if user_has_role(conn, user, "customer"):
            return redirect(url_for("customer_account"))
    finally:
        conn.close()
    return redirect(url_for("partner_dashboard"))


@app.route("/customer/access", methods=["GET", "POST"])
def customer_access_request():
    error = ""
    sent = False
    form_data = {"slug": sanitize_slug(request.args.get("slug", "")), "email": ""}
    turnstile_enabled = customer_turnstile_enabled()
    notice = pop_notice_payload()
    if request.method == "POST":
        form_data["slug"] = sanitize_slug(request.form.get("slug", ""))
        form_data["email"] = str(request.form.get("email") or "").strip().lower()
        if turnstile_enabled:
            ok, message = verify_control_plane_turnstile(request.form.get("cf-turnstile-response", ""), control_plane_client_ip())
            if not ok:
                error = message
        if error == "" and (form_data["slug"] == "" or form_data["email"] == ""):
            error = "Indica el tenant y el correo administrador."
        conn = db()
        try:
            target = customer_access_target_row(conn, slug=form_data["slug"], email=form_data["email"]) if error == "" else None
            if error == "" and target:
                token_data = issue_customer_access_token(conn, target)
                sent_ok, sent_msg = send_customer_access_email(target, token_data)
                if sent_ok:
                    conn.commit()
                    sent = True
                    audit_log("customer_access.token_issued", "tenant", str(target["tenant_slug"]), form_data["email"], "Magic link de facturación enviado", actor={"id": 0, "email": form_data["email"], "role": "customer"})
                else:
                    conn.rollback()
                    error = f"No se pudo enviar el enlace: {sent_msg[:250]}"
            elif error == "":
                sent = True
        finally:
            conn.close()
    return render_template(
        "customer_access.html",
        error=error,
        sent=sent,
        notice=notice,
        form_data=form_data,
        turnstile_enabled=turnstile_enabled,
        turnstile_site_key=CP_TURNSTILE_SITE_KEY,
    )


@app.get("/customer/access/<token>")
def customer_access_consume(token: str):
    resolved = str(token or "").strip()
    if resolved == "":
        return redirect(url_for("customer_access_request"))
    conn = db()
    try:
        row = conn.execute(
            """
            SELECT cat.*, t.slug AS tenant_slug
            FROM customer_access_tokens cat
            INNER JOIN tenants t ON t.id = cat.tenant_id
            WHERE cat.token_hash = ? AND cat.expires_at > ?
            LIMIT 1
            """,
            (sha256_hex(resolved), now_utc_iso()),
        ).fetchone()
        if not row:
            set_notice("El enlace ha caducado o ya no es válido.")
            return redirect(url_for("customer_access_request"))
        conn.execute(
            "UPDATE customer_access_tokens SET consumed_at = COALESCE(consumed_at, CURRENT_TIMESTAMP) WHERE id = ?",
            (int(row["id"] or 0),),
        )
        conn.commit()
        session["customer_access"] = {
            "tenant_id": int(row["tenant_id"] or 0),
            "tenant_request_id": int(row["tenant_request_id"] or 0),
            "tenant_slug": str(row["tenant_slug"] or "").strip().lower(),
            "access_email": str(row["access_email"] or "").strip().lower(),
            "expires_at": str(row["expires_at"] or "").strip(),
        }
    finally:
        conn.close()
    return redirect(url_for("customer_dashboard"))


@app.get("/account")
def customer_account():
    user = customer_account_user_or_login()
    if user is None:
        return redirect(url_for("login"))
    account_tab = "billing" if str(request.args.get("tab") or "").strip().lower() == "billing" else "crms"
    conn = db()
    try:
        if not user_can_use_customer_account(conn, user):
            abort(403)
        rows = [row_to_dict(row) for row in conn.execute(
            """
            SELECT request_row.id,request_row.slug,request_row.domain,request_row.business_name,
                   request_row.admin_name,request_row.provision_status,request_row.billing_status,
                   request_row.trial_ends_at,request_row.trial_block_at,request_row.trial_purge_at,
                   request_row.legacy_billing_starts_at,
                   request_row.trial_payment_url,request_row.created_at,tenant.id AS tenant_id
            FROM tenant_requests request_row
            LEFT JOIN tenants tenant ON tenant.request_id=request_row.id
            WHERE request_row.requester_user_id=?
            ORDER BY id DESC
            """,
            (int(user["id"]),),
        ).fetchall()]
        tenants = [
            customer_request_presentation(item)
            for item in build_request_operations(rows, latest_background_jobs_for_requests(conn, rows))
        ]
        tenant_ids = [int(item.get("tenant_id") or 0) for item in tenants if int(item.get("tenant_id") or 0) > 0]
        delegations_by_tenant: dict[int, list[dict[str, Any]]] = {}
        if tenant_ids:
            placeholders = ",".join("?" for _ in tenant_ids)
            delegation_rows = conn.execute(
                f"""
                SELECT d.tenant_id, d.partner_id, d.partner_user_id, d.status,
                       u.email AS partner_email,
                       COALESCE(NULLIF(profile.display_name,''), u.email) AS partner_name
                FROM partner_tenant_delegations d
                INNER JOIN users u ON u.id=d.partner_user_id
                LEFT JOIN control_plane_customer_profiles profile ON profile.user_id=u.id
                WHERE d.tenant_id IN ({placeholders}) AND d.status <> 'revoked'
                ORDER BY d.id ASC
                """,
                tuple(tenant_ids),
            ).fetchall()
            for row in delegation_rows:
                item = row_to_dict(row)
                delegations_by_tenant.setdefault(int(item["tenant_id"]), []).append(item)
        for item in tenants:
            item["partner_delegations"] = delegations_by_tenant.get(int(item.get("tenant_id") or 0), [])
        for item in tenants:
            item["mobile_qr_src"] = customer_tenant_qr_svg_data_uri(item)
        direct_offer_row = conn.execute(
            """
            SELECT bo.amount_cents, bo.currency, bo.billing_interval, bo.name
            FROM billing_offers bo
            INNER JOIN billing_services bs ON bs.id = bo.billing_service_id
            WHERE bo.status='published' AND bo.sales_channel='direct'
              AND bs.service_kind='crm_base' AND bo.stripe_price_id IS NOT NULL AND bo.stripe_price_id<>''
            ORDER BY bo.amount_cents ASC, bo.id DESC
            LIMIT 1
            """
        ).fetchone()
        direct_offer = row_to_dict(direct_offer_row) if direct_offer_row else None
        if direct_offer:
            direct_offer["formatted_amount"] = format_cents(direct_offer.get("amount_cents") or 0, direct_offer.get("currency") or "EUR")
            direct_offer["interval_label"] = billing_offer_interval_label(direct_offer.get("billing_interval"))
        customer_payments, customer_billing_portal_available = customer_account_payment_history(conn, int(user["id"]))
        for payment in customer_payments:
            payment["amount_label"] = format_cents(payment.get("amount_cents") or 0, payment.get("currency") or "EUR")
        profile = conn.execute(
            "SELECT display_name,company_name,phone,is_business,company_size,primary_need FROM control_plane_customer_profiles WHERE user_id=? LIMIT 1",
            (int(user["id"]),),
        ).fetchone()
        crm_availability = customer_new_crm_availability(conn, int(user["id"]))
    finally:
        conn.close()
    return render_template(
        "customer_account.html",
        tenants=tenants,
        direct_offer_available=direct_offer is not None,
        direct_offer=direct_offer,
        crm_preview_capabilities=CUSTOMER_CRM_CORE_PREVIEW,
        customer_payments=customer_payments,
        customer_billing_portal_available=customer_billing_portal_available,
        account_tab=account_tab,
        customer_profile=row_to_dict(profile) if profile else {},
        crm_availability=crm_availability,
        mobile_app_play_store_url=MOBILE_APP_PLAY_STORE_URL,
        mobile_app_qr_src=mobile_app_qr_svg_data_uri(),
        csrf_token=control_plane_csrf_token(),
        account_notice=pop_notice_payload(),
    )


@app.get("/account/billing/portal")
def customer_account_billing_portal():
    user = require_auth()
    conn = db()
    try:
        if not user_can_use_customer_account(conn, user):
            abort(403)
        account = conn.execute(
            """
            SELECT ba.stripe_customer_id
            FROM tenant_requests tr
            INNER JOIN billing_subscriptions bs ON bs.id = tr.billing_subscription_id
            INNER JOIN billing_accounts ba ON ba.id = bs.billing_account_id
            WHERE tr.requester_user_id = ?
              AND ba.account_type = 'direct'
              AND ba.stripe_customer_id IS NOT NULL
              AND ba.stripe_customer_id <> ''
            ORDER BY tr.id DESC
            LIMIT 1
            """,
            (int(user["id"]),),
        ).fetchone()
        if not account:
            set_notice("Todavía no hay una cuenta de facturación disponible para este perfil.")
            return redirect(url_for("customer_account"))
        portal_url = create_customer_portal_session(
            stripe_client(load_stripe_billing_config()),
            customer_id=str(account["stripe_customer_id"] or ""),
            return_url=f"{control_plane_public_url()}/account",
        )
    except StripeBillingError:
        set_notice("No se pudo abrir el portal de facturación. Inténtalo de nuevo en unos minutos.")
        return redirect(url_for("customer_account"))
    finally:
        conn.close()
    return redirect(portal_url)


@app.post("/account/requests/<int:request_id>/delegates/<int:partner_user_id>/revoke")
def customer_revoke_partner_delegate(request_id: int, partner_user_id: int):
    user = require_auth()
    if not control_plane_csrf_valid(request.form.get("_csrf", "")):
        abort(400, "Token de seguridad inválido.")
    conn = db()
    try:
        if not user_can_use_customer_account(conn, user):
            abort(403)
        delegation_row = conn.execute(
            """
            SELECT tenant.id AS tenant_id, tenant.slug AS tenant_slug,
                   d.partner_id, d.partner_user_id, d.status,
                   partner_user.email AS partner_email,
                   COALESCE(NULLIF(profile.display_name,''), partner_user.email) AS partner_name
            FROM tenant_requests request_row
            INNER JOIN tenants tenant ON tenant.request_id=request_row.id
            INNER JOIN partner_tenant_delegations d ON d.tenant_id=tenant.id
            INNER JOIN users partner_user ON partner_user.id=d.partner_user_id
            LEFT JOIN control_plane_customer_profiles profile ON profile.user_id=partner_user.id
            WHERE request_row.id=? AND request_row.requester_user_id=?
              AND d.partner_user_id=? AND d.status IN ('sync_pending','sync_failed','active','revoking','revoke_failed')
            LIMIT 1
            """,
            (request_id, int(user["id"]), partner_user_id),
        ).fetchone()
        if not delegation_row:
            abort(404)
        ok, message = revoke_partner_delegate_for_owner(
            conn,
            tenant_id=int(delegation_row["tenant_id"]),
            tenant_slug=sanitize_slug(str(delegation_row["tenant_slug"] or "")),
            delegation=row_to_dict(delegation_row),
            actor=user,
        )
        set_notice(message)
        if not ok:
            app.logger.error("No se pudo retirar el delegado %s de solicitud %s", partner_user_id, request_id)
    finally:
        conn.close()
    return redirect(url_for("customer_account"))


@app.get("/account/requests/<int:request_id>/status")
def customer_request_status(request_id: int):
    user = require_auth()
    conn = db()
    try:
        if not user_can_use_customer_account(conn, user):
            abort(403)
        row = conn.execute(
            """
            SELECT id,slug,domain,business_name,admin_name,provision_status,billing_status,
                   trial_ends_at,trial_block_at,trial_purge_at,legacy_billing_starts_at,trial_payment_url,created_at
            FROM tenant_requests
            WHERE id=? AND requester_user_id=?
            LIMIT 1
            """,
            (request_id, int(user["id"])),
        ).fetchone()
        if not row:
            abort(404)
        row_data = row_to_dict(row)
        item = customer_request_presentation(
            build_request_operations([row_data], latest_background_jobs_for_requests(conn, [row_data]))[0]
        )
        return jsonify({
            "request_id": int(item["id"]), "provision_status": item["provision_status"], "billing_status": item["billing_status"],
            "queue_status": item["queue_status"], "progress": item["queue_progress_label"], "detail": item["queue_detail"],
            "progress_percent": item["progress_percent"], "trial_ends_at": item["trial_ends_at_iso"],
            "trial_remaining_seconds": item["trial_remaining_seconds"], "trial_expired": item["trial_expired"],
            "payment_due": item["payment_due"], "payment_available": item["payment_available"],
            "ready": item["ready"], "failed": item["failed"],
        })
    finally:
        conn.close()


@app.post("/account/requests/<int:request_id>/retry")
def customer_retry_request_provision(request_id: int):
    user = require_auth()
    conn = db()
    try:
        if not user_can_use_customer_account(conn, user):
            abort(403)
        request_row = conn.execute(
            "SELECT * FROM tenant_requests WHERE id=? AND requester_user_id=? LIMIT 1",
            (request_id, int(user["id"])),
        ).fetchone()
        if not request_row:
            abort(404)
        try:
            job_id, cleanup_ok, _cleanup_detail = retry_failed_tenant_provision(
                conn,
                request_row,
                owner_user_id=int(user["id"]),
                owner_role="customer",
                progress_note="Reintento solicitado por el propietario de la cuenta.",
            )
        except ValueError as exc:
            set_notice(str(exc))
            return redirect(url_for("customer_account"))
        conn.commit()
        item = row_to_dict(request_row)
        audit_log(
            "customer.request_retry_provision",
            "tenant_request",
            str(request_id),
            str(item.get("slug") or ""),
            f"job_id={job_id}; cleanup_ok={1 if cleanup_ok else 0}",
            actor=user,
        )
        set_notice(f"Reintento encolado para {item.get('slug')}. Conservamos el mismo subdominio y la misma prueba.")
    finally:
        conn.close()
    invalidate_runtime_caches("discovered_tenants", "tenant_activity")
    return redirect(url_for("customer_account"))


@app.route("/account/onboarding", methods=["GET", "POST"])
def customer_onboarding():
    user = me()
    if not user:
        session["cp_login_return_path"] = "/account/onboarding"
        return redirect(url_for("login"))
    if not bool(int(user.get("is_active", 1) or 0)):
        session.clear()
        abort(403)
    error = ""
    form_data = {"business_name": "", "slug": "", "contact_phone": "", "is_business": "", "company_size": "", "primary_need": ""}
    conn = db()
    try:
        if not user_can_use_customer_account(conn, user):
            abort(403)
        referral_token = str(session.get("cp_partner_referral_token") or "").strip()
        referral = find_open_invitation_by_token(conn, referral_token) if referral_token else None
        invitation_kind = str((referral or {}).get("invitation_kind") or "").strip().lower()
        if referral_token and (
            not referral
            or invitation_kind not in {"partner_referral", "direct_public"}
            or str(referral.get("recipient_email") or "").strip().lower() != str(user.get("email") or "").strip().lower()
        ):
            error = "Esta invitación no está disponible para la cuenta con la que has iniciado sesión."
        profile = conn.execute("SELECT display_name,company_name,phone,is_business,company_size,primary_need FROM control_plane_customer_profiles WHERE user_id=? LIMIT 1", (int(user["id"]),)).fetchone()
        if profile:
            form_data["business_name"] = str(profile["company_name"] or profile["display_name"] or "")
            form_data["contact_phone"] = str(profile["phone"] or "")
            form_data["is_business"] = "yes" if profile["is_business"] == 1 else "no" if profile["is_business"] == 0 else ""
            form_data["company_size"] = str(profile["company_size"] or "")
            form_data["primary_need"] = str(profile["primary_need"] or "")
        availability = customer_new_crm_availability(conn, int(user["id"]))
        trial_hours = int(availability["trial_hours"] or 0)
        if not availability["allowed"]:
            error = str(availability["reason"])
        if request.method == "POST":
            if not control_plane_csrf_valid(request.form.get("_csrf", "")):
                abort(400, "Token de seguridad inválido.")
            form_data = {key: str(request.form.get(key) or "").strip() for key in form_data}
            form_data["slug"] = sanitize_slug(form_data["slug"])
            form_data["contact_phone"] = normalize_phone(form_data["contact_phone"])
            if form_data["is_business"] not in {"", "yes", "no"}:
                form_data["is_business"] = ""
            if form_data["company_size"] not in {"", "1-10", "11-50", "51+"}:
                form_data["company_size"] = ""
            if form_data["primary_need"] not in {"", "sales", "operations", "billing", "custom"}:
                form_data["primary_need"] = ""
            if error == "" and (not form_data["business_name"] or not form_data["slug"] or not form_data["contact_phone"]):
                error = "Completa el nombre del CRM, la dirección y tu móvil de contacto."
            if error == "" and slug_has_conflict(conn, form_data["slug"]):
                error = "Ese subdominio ya está ocupado o reservado."
            if error == "":
                is_business = 1 if form_data["is_business"] == "yes" else 0 if form_data["is_business"] == "no" else None
                conn.execute(
                    """INSERT INTO control_plane_customer_profiles (user_id,display_name,company_name,phone,is_business,company_size,primary_need)
                       VALUES (?,?,?,?,?,?,?)
                       ON DUPLICATE KEY UPDATE company_name=VALUES(company_name),phone=VALUES(phone),is_business=VALUES(is_business),company_size=VALUES(company_size),primary_need=VALUES(primary_need)""",
                    (int(user["id"]), str(profile["display_name"] if profile else user["email"]), form_data["business_name"], form_data["contact_phone"], is_business, form_data["company_size"] or None, form_data["primary_need"] or None),
                )
                now = utc_now()
                trial_end = now + timedelta(hours=trial_hours)
                block_at = trial_end + timedelta(days=1)
                purge_at = block_at + timedelta(days=15)
                request_id = int(conn.execute(
                    """INSERT INTO tenant_requests (partner_id,requester_user_id,slug,domain,tenant_port,admin_name,admin_email,admin_password,mariadb_container,mariadb_root_password,db_name,db_user,db_pass,notify_email_to,signup_mode,business_name,contact_phone,status,provision_status,approval_status,source_type,commercial_regime,notes,billing_status,trial_ends_at,trial_block_at,trial_purge_at,requested_trial_hours) VALUES (?,?,?,?,?,?,?,?,'nexgestion_mariadb','',?,?,?,?,?,?,?,'pending','pending','accepted',?,'direct_self_service','Alta directa desde cuenta cliente.','trialing',?,?,?,?)""",
                    (int(referral.get("partner_id") or 0) if invitation_kind == "partner_referral" else 0, int(user["id"]), form_data["slug"], f"{form_data['slug']}.{TENANT_DOMAIN_SUFFIX}", "8180", form_data["business_name"], user["email"], secrets.token_urlsafe(32), f"crm_{form_data['slug']}", f"crm_{form_data['slug']}", secrets.token_urlsafe(18), user["email"], "customer_trial_24h" if trial_hours == 24 else "customer_trial_14d", form_data["business_name"], form_data["contact_phone"], "partner_referral_onboarding" if invitation_kind == "partner_referral" else "direct_invitation_onboarding" if invitation_kind == "direct_public" else "customer_google_onboarding", trial_end.strftime("%Y-%m-%d %H:%M:%S"), block_at.strftime("%Y-%m-%d %H:%M:%S"), purge_at.strftime("%Y-%m-%d %H:%M:%S"), trial_hours),
                ).lastrowid)
                request_row = conn.execute("SELECT * FROM tenant_requests WHERE id=?", (request_id,)).fetchone()
                if referral:
                    conn.execute(
                        """UPDATE tenant_invitations
                           SET status='accepted',accepted_at=?,consumed_at=?,accepted_slug=?,request_id=?,updated_at=CURRENT_TIMESTAMP
                           WHERE id=? AND status='pending'""",
                        (now_utc_iso(), now_utc_iso(), form_data["slug"], request_id, int(referral["id"])),
                    )
                queue_tenant_provision_job(conn, request_row, billing_status="trialing", next_payment_due_at=trial_end.strftime("%Y-%m-%d %H:%M:%S"), owner_user_id=int(user["id"]), owner_role="customer")
                conn.commit()
                session.pop("cp_partner_referral_token", None)
                audit_log("customer.tenant_requested", "tenant_request", str(request_id), form_data["slug"], f"trial_hours={trial_hours}; invitation_kind={invitation_kind or 'none'}; partner_referral={int(referral.get('partner_id') or 0) if invitation_kind == 'partner_referral' else 0}", actor=user)
                return redirect(url_for("customer_account"))
    finally:
        conn.close()
    return render_template(
        "customer_onboarding.html",
        error=error,
        form_data=form_data,
        identity_email=str(user.get("email") or "").strip().lower(),
        identity_name=str(form_data.get("business_name") or user.get("email") or "").strip(),
        tenant_domain_suffix=TENANT_DOMAIN_SUFFIX,
        trial_label=f"Prueba de {trial_hours // 24} días",
        csrf_token=control_plane_csrf_token(),
    )


@app.get("/refer/<token>")
def partner_referral_start(token: str):
    raw_token = str(token or "").strip()
    conn = db()
    try:
        invitation = find_open_invitation_by_token(conn, raw_token)
        kind = str((invitation or {}).get("invitation_kind") or "").strip().lower()
        if not invitation or kind not in {"partner_referral", "partner_assisted_claim", "direct_public"}:
            abort(404)
    finally:
        conn.close()
    session["cp_partner_referral_token"] = raw_token
    if kind == "partner_assisted_claim":
        session["cp_login_return_path"] = "/account/assisted-claim"
        return redirect(url_for("customer_assisted_claim") if me() else url_for("login"))
    session["cp_login_return_path"] = "/account/onboarding"
    return redirect(url_for("customer_onboarding") if me() else url_for("login"))


@app.route("/account/assisted-claim", methods=["GET", "POST"])
def customer_assisted_claim():
    user = customer_account_user_or_login()
    if user is None:
        return redirect(url_for("login"))
    token = str(session.get("cp_partner_referral_token") or "").strip()
    conn = db()
    try:
        invitation = find_open_invitation_by_token(conn, token) if token else None
        if not invitation or str(invitation.get("invitation_kind") or "").strip().lower() != "partner_assisted_claim":
            abort(404)
        if str(invitation.get("recipient_email") or "").strip().lower() != str(user.get("email") or "").strip().lower():
            abort(403)
        request_row = conn.execute(
            "SELECT * FROM tenant_requests WHERE id=? AND partner_id=? AND requester_user_id IS NULL LIMIT 1",
            (int(invitation.get("request_id") or 0), int(invitation.get("partner_id") or 0)),
        ).fetchone()
        if not request_row or str(request_row["source_type"] or "").strip().lower() != "partner_assisted_setup":
            abort(404)
        request_data = row_to_dict(request_row)
        if request.method == "POST":
            if not control_plane_csrf_valid(request.form.get("_csrf", "")):
                abort(400, "Token de seguridad inválido.")
            if str(request_data.get("provision_status") or "").strip().lower() != "provisioned":
                set_notice("Tu CRM todavía se está preparando. Vuelve a intentarlo en unos minutos.")
                return redirect(url_for("customer_assisted_claim"))
            now = utc_now()
            trial_end = now + timedelta(days=14)
            block_at = trial_end + timedelta(days=1)
            purge_at = block_at + timedelta(days=15)
            conn.execute(
                """UPDATE tenant_requests
                   SET requester_user_id=?, signup_mode='customer_trial_14d', billing_status='trialing',
                       trial_ends_at=?, trial_block_at=?, trial_purge_at=?, requested_trial_hours=336,
                       admin_password=NULL, notes='CRM reclamado por su titular; prueba directa de 14 días activa.'
                   WHERE id=? AND requester_user_id IS NULL""",
                (int(user["id"]), trial_end.strftime("%Y-%m-%d %H:%M:%S"), block_at.strftime("%Y-%m-%d %H:%M:%S"), purge_at.strftime("%Y-%m-%d %H:%M:%S"), int(request_data["id"])),
            )
            tenant = conn.execute("SELECT id FROM tenants WHERE request_id=? LIMIT 1", (int(request_data["id"]),)).fetchone()
            if not tenant:
                conn.rollback()
                set_notice("El CRM aún no figura como disponible. Vuelve a intentarlo en unos minutos.")
                return redirect(url_for("customer_assisted_claim"))
            conn.execute("INSERT IGNORE INTO tenant_account_memberships (tenant_id,user_id,membership_role) VALUES (?,?,'owner')", (int(tenant["id"]), int(user["id"])))
            conn.execute("UPDATE tenants SET billing_status='trialing' WHERE id=?", (int(tenant["id"]),))
            conn.execute("UPDATE tenant_invitations SET status='accepted',accepted_at=UTC_TIMESTAMP(),consumed_at=UTC_TIMESTAMP(),updated_at=UTC_TIMESTAMP() WHERE id=? AND status='pending'", (int(invitation["id"]),))
            conn.commit()
            session.pop("cp_partner_referral_token", None)
            audit_log("customer.assisted_claim", "tenant_request", str(request_data["id"]), str(request_data["slug"]), "Titular reclamó CRM preparado por Partner.", actor=user)
            notify_tenant_provisioned(payload={**request_data, "admin_password": ""}, actor=user)
            set_notice("Tu CRM ya es tuyo. La prueba de 14 días acaba de comenzar.")
            return redirect(url_for("customer_account"))
    finally:
        conn.close()
    return render_template("customer_assisted_claim.html", invitation=invitation, tenant_request=request_data, csrf_token=control_plane_csrf_token())


@app.route("/partner/courtesy", methods=["GET", "POST"])
def partner_courtesy_onboarding():
    abort(404)


@app.post("/account/profile")
def customer_update_profile():
    user = require_auth()
    if not control_plane_csrf_valid(request.form.get("_csrf", "")):
        abort(400, "Token de seguridad inválido.")
    phone = normalize_phone(request.form.get("contact_phone", ""))
    if not phone:
        set_notice("Indica un móvil de contacto para guardar tu perfil.")
        return redirect(url_for("customer_account"))
    is_business = str(request.form.get("is_business") or "").strip()
    company_size = str(request.form.get("company_size") or "").strip()
    primary_need = str(request.form.get("primary_need") or "").strip()
    if is_business not in {"", "yes", "no"} or company_size not in {"", "1-10", "11-50", "51+"} or primary_need not in {"", "sales", "operations", "billing", "custom"}:
        abort(400, "Perfil de cliente no válido.")
    conn = db()
    try:
        if not user_can_use_customer_account(conn, user):
            abort(403)
        profile = conn.execute("SELECT display_name FROM control_plane_customer_profiles WHERE user_id=? LIMIT 1", (int(user["id"]),)).fetchone()
        company_name = str(request.form.get("company_name") or "").strip()[:190]
        conn.execute(
            """INSERT INTO control_plane_customer_profiles (user_id,display_name,company_name,phone,is_business,company_size,primary_need)
               VALUES (?,?,?,?,?,?,?)
               ON DUPLICATE KEY UPDATE company_name=VALUES(company_name),phone=VALUES(phone),is_business=VALUES(is_business),company_size=VALUES(company_size),primary_need=VALUES(primary_need)""",
            (int(user["id"]), str(profile["display_name"] if profile else user["email"]), company_name or None, phone, 1 if is_business == "yes" else 0 if is_business == "no" else None, company_size or None, primary_need or None),
        )
        conn.commit()
    finally:
        conn.close()
    audit_log("customer.profile_updated", "user", str(user["id"]), str(user["email"]), "Perfil comercial actualizado", actor=user)
    set_notice("Perfil actualizado.")
    return redirect(url_for("customer_account"))


@app.post("/account/requests/<int:request_id>/checkout")
def customer_request_checkout(request_id: int):
    user = require_auth()
    conn = db()
    checkout_url = ""
    request_row: Any = None
    try:
        if not user_can_use_customer_account(conn, user):
            abort(403)
        request_row = conn.execute(
            "SELECT * FROM tenant_requests WHERE id=? AND requester_user_id=? LIMIT 1",
            (request_id, int(user["id"])),
        ).fetchone()
        if not request_row:
            abort(404)
        request_data = row_to_dict(request_row)
        billing_status = str(request_data.get("billing_status") or "pending").strip().lower()
        if billing_status == "active":
            set_notice("Este CRM ya tiene una suscripción activa.")
            return redirect(url_for("customer_account"))
        if billing_status in {"cancelled", "purged"}:
            set_notice("Este CRM ya no admite contratación automática. Contacta con soporte.")
            return redirect(url_for("customer_account"))
        if billing_status not in {"trialing", "payment_required", "past_due", "checkout_pending"}:
            set_notice("Este CRM todavía no está disponible para contratación. Inténtalo de nuevo en unos minutos.")
            return redirect(url_for("customer_account"))
        existing_payment_url = str(request_data.get("trial_payment_url") or "").strip()
        if billing_status == "checkout_pending" and existing_payment_url:
            return redirect(existing_payment_url)

        catalog = direct_checkout_catalog(conn)
        if not catalog.get("offers"):
            raise StripeBillingError("No hay una tarifa directa publicada para contratar este CRM.")
        offer, checkout_modules = contract_lines_for_direct_checkout(
            conn,
            offer_id=int(catalog["offers"][0]["id"]),
            selected_slugs=[],
        )
        existing_line = conn.execute(
            "SELECT id FROM tenant_request_billing_lines WHERE tenant_request_id=? AND line_kind='crm_base' LIMIT 1",
            (request_id,),
        ).fetchone()
        if not existing_line:
            persist_direct_contract_lines(conn, request_id, offer, checkout_modules)

        stripe = stripe_client(load_stripe_billing_config())
        account_id, customer_id = ensure_direct_billing_account(
            conn,
            stripe,
            contact_email=str(user.get("email") or request_data.get("admin_email") or "").strip().lower(),
            customer_name=str(request_data.get("admin_name") or request_data.get("business_name") or user.get("email") or "Cliente").strip(),
            customer_metadata={"control_plane_user_id": str(user["id"]), "control_plane_request_id": str(request_id)},
        )
        metadata = {
            "request_id": str(request_id),
            "partner_id": "0",
            "offer_id": str(offer["id"]),
            "tenant_slug": str(request_data.get("slug") or ""),
            "signup_mode": str(request_data.get("signup_mode") or "customer_trial_14d"),
            "checkout_mode": "pay_now",
            "contract_version": "customer_self_service_v1",
        }
        session_data = create_subscription_checkout(
            stripe,
            customer_id=customer_id,
            price_id=str(offer["stripe_price_id"]),
            trial_days=0,
            success_url=f"{control_plane_public_url()}/billing/checkout/success?request_id={request_id}",
            cancel_url=f"{control_plane_public_url()}/account?checkout=cancelled",
            metadata=metadata,
        )
        checkout_id = str(stripe_object_value(session_data, "id", "") or "").strip()
        checkout_url = str(stripe_object_value(session_data, "url", "") or "").strip()
        if not checkout_id or not checkout_url:
            raise StripeBillingError("Stripe no devolvió el Checkout esperado.")
        subscription = conn.execute(
            "INSERT INTO billing_subscriptions (billing_account_id,stripe_checkout_session_id,checkout_expires_at,status) VALUES (?,?,?,'checkout_pending')",
            (account_id, checkout_id, next_payment_iso(7)),
        )
        conn.execute(
            """
            UPDATE tenant_requests
            SET billing_offer_id=?,billing_account_id=?,billing_subscription_id=?,billing_checkout_session_id=?,
                billing_status='checkout_pending',trial_payment_url=?,contract_locked_at=COALESCE(contract_locked_at,CURRENT_TIMESTAMP)
            WHERE id=?
            """,
            (int(offer["id"]), account_id, int(subscription.lastrowid or 0), checkout_id, checkout_url, request_id),
        )
        conn.commit()
    except (StripeBillingError, ValueError) as exc:
        conn.rollback()
        set_notice(str(exc))
        return redirect(url_for("customer_account"))
    except Exception:
        conn.rollback()
        raise
    finally:
        conn.close()
    audit_log(
        "customer.tenant_checkout_created",
        "tenant_request",
        str(request_id),
        str((row_to_dict(request_row) if request_row else {}).get("slug") or ""),
        "Checkout directo solicitado desde el área cliente.",
        actor=user,
    )
    return redirect(checkout_url)


@app.get("/customer")
def customer_dashboard():
    customer = require_customer_access()
    conn = db()
    try:
        snapshot = customer_billing_snapshot(conn, customer)
    finally:
        conn.close()
    return render_template(
        "customer_dashboard.html",
        customer=customer,
        snapshot=snapshot,
        format_cents=format_cents,
    )


@app.get("/customer/billing/portal")
def customer_billing_portal():
    customer = require_customer_access()
    conn = db()
    try:
        request_row = conn.execute("SELECT * FROM tenant_requests WHERE id = ? LIMIT 1", (int(customer["tenant_request_id"]),)).fetchone()
        if not request_row or not request_row["billing_account_id"]:
            return "Tu tenant no tiene portal de facturación disponible", 404
        account = conn.execute("SELECT * FROM billing_accounts WHERE id = ? LIMIT 1", (int(request_row["billing_account_id"]),)).fetchone()
        if not account:
            return "No se encontró la cuenta de facturación", 404
        stripe = stripe_client(load_stripe_billing_config())
        portal_url = create_customer_portal_session(
            stripe,
            customer_id=str(account["stripe_customer_id"] or ""),
            return_url=f"{control_plane_public_url()}/customer",
        )
    except StripeBillingError as exc:
        return str(exc), 400
    finally:
        conn.close()
    return redirect(portal_url)


@app.get("/customer/modules/<module_slug>/billing/portal")
def customer_module_billing_portal(module_slug: str):
    customer = require_customer_access()
    conn = db()
    try:
        entitlement = conn.execute(
            """
            SELECT tme.*, ba.stripe_customer_id
            FROM tenant_module_entitlements tme
            INNER JOIN billing_accounts ba ON ba.id = tme.billing_account_id
            WHERE tme.tenant_id = ? AND tme.module_slug = ? AND tme.billing_account_id IS NOT NULL
            LIMIT 1
            """,
            (int(customer["tenant_id"]), sanitize_slug(module_slug)),
        ).fetchone()
        if not entitlement:
            return "Ese módulo no tiene portal de facturación disponible", 404
        stripe = stripe_client(load_stripe_billing_config())
        portal_url = create_customer_portal_session(
            stripe,
            customer_id=str(entitlement["stripe_customer_id"] or ""),
            return_url=f"{control_plane_public_url()}/customer",
        )
    except StripeBillingError as exc:
        return str(exc), 400
    finally:
        conn.close()
    return redirect(portal_url)


@app.route("/login", methods=["GET", "POST"])
def login():
    error = ""
    email = ""
    turnstile_enabled = control_plane_turnstile_enabled()
    if "cp_login_form_ts" not in session:
        session["cp_login_form_ts"] = int(time.time())
    if request.method == "POST":
        email = request.form.get("email", "").strip().lower()
        password = request.form.get("password", "")
        honeypot_value = request.form.get(CP_LOGIN_HONEYPOT_FIELD, "").strip()
        elapsed = int(time.time()) - int(session.get("cp_login_form_ts", int(time.time())))
        if honeypot_value != "":
            time.sleep(0.35)
            error = "Solicitud inválida."
        elif elapsed < 2:
            time.sleep(0.25)
            error = "Solicitud inválida."
        elif turnstile_enabled:
            token = request.form.get("cf-turnstile-response", "")
            ok, message = verify_control_plane_turnstile(token, control_plane_client_ip())
            if not ok:
                error = message
        if error:
            session["cp_login_form_ts"] = int(time.time())
            return render_template(
                "login.html",
                error=error,
                email=email,
                turnstile_enabled=turnstile_enabled,
                turnstile_site_key=CP_TURNSTILE_SITE_KEY,
                honeypot_field=CP_LOGIN_HONEYPOT_FIELD,
            ), 400
        conn = db()
        row = conn.execute("SELECT * FROM users WHERE email = ?", (email,)).fetchone()
        if row and not bool(int(row["is_active"] if "is_active" in row.keys() else 1)):
            conn.close()
            session["cp_login_form_ts"] = int(time.time())
            return render_template(
                "login.html",
                error="Cuenta desactivada.",
                email=email,
                turnstile_enabled=turnstile_enabled,
                turnstile_site_key=CP_TURNSTILE_SITE_KEY,
                honeypot_field=CP_LOGIN_HONEYPOT_FIELD,
            ), 403
        if row and check_password_hash(row["password_hash"], password):
            conn.execute("UPDATE users SET last_login_at = ? WHERE id = ?", (now_utc_iso(), row["id"]))
            conn.commit()
            conn.close()
            session["uid"] = row["id"]
            session.pop("cp_login_form_ts", None)
            return redirect(control_plane_login_return_url())
        conn.close()
        session["cp_login_form_ts"] = int(time.time())
        return render_template(
            "login.html",
            error="Credenciales inválidas.",
            email=email,
            turnstile_enabled=turnstile_enabled,
            turnstile_site_key=CP_TURNSTILE_SITE_KEY,
            honeypot_field=CP_LOGIN_HONEYPOT_FIELD,
        ), 401
    return render_template(
        "login.html",
        error=error,
        email=email,
        turnstile_enabled=turnstile_enabled,
        turnstile_site_key=CP_TURNSTILE_SITE_KEY,
        honeypot_field=CP_LOGIN_HONEYPOT_FIELD,
    )


@app.get("/auth/google/start")
def control_plane_google_start():
    purpose = str(request.args.get("purpose") or "login").strip().lower()
    if purpose not in {"login", "link"}:
        abort(400)
    user_id = 0
    if purpose == "link":
        user = require_auth()
        user_id = int(user["id"])
    conn = db()
    try:
        state = secrets.token_urlsafe(32)
        code_verifier = secrets.token_urlsafe(64)
        conn.execute("DELETE FROM google_control_login_states WHERE expires_at < UTC_TIMESTAMP() OR used_at IS NOT NULL")
        conn.execute("INSERT INTO google_control_login_states (state_token,code_verifier,purpose,user_id,expires_at) VALUES (?,?,?,?,DATE_ADD(UTC_TIMESTAMP(), INTERVAL 10 MINUTE))", (state, code_verifier, purpose, user_id or None))
        conn.commit()
        flow = google_oauth_flow(state, code_verifier)
        authorize_url, _ = flow.authorization_url(access_type="online", include_granted_scopes="false", prompt="select_account")
        return redirect(authorize_url)
    except RuntimeError as exc:
        conn.rollback()
        return str(exc), 503
    finally:
        conn.close()


def control_plane_google_callback():
    state = str(request.args.get("state") or "").strip()
    code = str(request.args.get("code") or "").strip()
    if state == "" or code == "":
        return "La respuesta de Google no es válida.", 400
    conn = db()
    try:
        state_row = conn.execute("SELECT * FROM google_control_login_states WHERE state_token = ? AND used_at IS NULL AND expires_at >= UTC_TIMESTAMP() LIMIT 1", (state,)).fetchone()
        if not state_row:
            return "La solicitud Google ha caducado o ya fue utilizada.", 400
        identity = verified_google_identity(google_oauth_flow(state, str(state_row["code_verifier"] or "")), code)
        if not identity:
            return "No se pudo verificar la identidad devuelta por Google.", 401
        changed = conn.execute("UPDATE google_control_login_states SET used_at = UTC_TIMESTAMP() WHERE state_token = ? AND used_at IS NULL", (state,)).rowcount
        if changed != 1:
            conn.rollback()
            return "La solicitud Google ya fue utilizada.", 400
        purpose = str(state_row["purpose"] or "")
        if purpose == "link":
            user_id = int(state_row["user_id"] or 0)
            if int(session.get("uid") or 0) != user_id:
                conn.rollback()
                return "La sesión local ya no corresponde al enlace solicitado.", 403
            owner = conn.execute("SELECT user_id FROM control_plane_external_identities WHERE provider='google' AND subject=? LIMIT 1", (identity["sub"],)).fetchone()
            if owner and int(owner["user_id"]) != user_id:
                conn.rollback()
                return "Esta cuenta Google ya está vinculada a otro usuario del panel.", 409
            conn.execute("INSERT INTO control_plane_external_identities (provider,subject,user_id,email_snapshot) VALUES ('google',?,?,?) ON DUPLICATE KEY UPDATE user_id=VALUES(user_id),email_snapshot=VALUES(email_snapshot),updated_at=CURRENT_TIMESTAMP", (identity["sub"], user_id, identity["email"]))
            conn.commit()
            session["google_linked_email"] = identity["email"]
            audit_log("auth.google_link", "user", str(user_id), identity["email"], "Identidad Google vinculada")
            return redirect(url_for("home", google="linked"))
        linked = conn.execute("SELECT u.* FROM control_plane_external_identities i INNER JOIN users u ON u.id=i.user_id WHERE i.provider='google' AND i.subject=? LIMIT 1", (identity["sub"],)).fetchone()
        if linked and bool(int(linked["is_active"] or 0)):
            conn.execute("UPDATE users SET last_login_at=? WHERE id=?", (now_utc_iso(), linked["id"]))
            conn.commit()
            session["uid"] = linked["id"]
            session["google_linked_email"] = identity["email"]
            audit_log("auth.google_login", "user", str(linked["id"]), identity["email"], "Acceso Google")
            return redirect(control_plane_login_return_url())
        if linked:
            conn.commit()
            return "La cuenta vinculada está pendiente de activación o desactivada.", 403
        existing_email = conn.execute("SELECT id FROM users WHERE email = ? LIMIT 1", (identity["email"],)).fetchone()
        if existing_email:
            conn.commit()
            return "Ya existe una cuenta del panel con este correo. Inicia sesión y vincula Google desde tu sesión.", 409
        user_id = int(conn.execute(
            "INSERT INTO users (email,password_hash,role,partner_id,is_active) VALUES (?,?,'customer',NULL,1)",
            (identity["email"], generate_password_hash(secrets.token_urlsafe(32))),
        ).lastrowid)
        conn.execute("INSERT INTO control_plane_user_roles (user_id,role) VALUES (?,'customer')", (user_id,))
        conn.execute("INSERT INTO control_plane_customer_profiles (user_id,display_name) VALUES (?,?)", (user_id, identity["name"] or identity["email"]))
        conn.execute("INSERT INTO control_plane_external_identities (provider,subject,user_id,email_snapshot) VALUES ('google',?,?,?)", (identity["sub"], user_id, identity["email"]))
        conn.commit()
        session["uid"] = user_id
        session["google_linked_email"] = identity["email"]
        audit_log("customer.google_registration", "user", str(user_id), identity["email"], "Cuenta cliente creada desde Google")
        return redirect(url_for("customer_onboarding"))
    except RuntimeError as exc:
        conn.rollback()
        return str(exc), 503
    finally:
        conn.close()


@app.route("/auth/google/register-partner", methods=["GET", "POST"])
def control_plane_google_partner_register():
    claim_token = str(request.form.get("claim") or request.args.get("claim") or "").strip()
    conn = db()
    try:
        claim = conn.execute("SELECT * FROM google_control_registration_claims WHERE claim_token=? AND consumed_at IS NULL AND expires_at >= UTC_TIMESTAMP() LIMIT 1", (claim_token,)).fetchone()
        if not claim:
            return "La solicitud de registro ha caducado o ya fue utilizada.", 400
        if request.method == "GET":
            return render_template("google_partner_register.html", claim=claim, csrf_token=control_plane_csrf_token(), error="")
        if not control_plane_csrf_valid(request.form.get("_csrf", "")):
            return render_template("google_partner_register.html", claim=claim, csrf_token=control_plane_csrf_token(), error="Token de seguridad inválido."), 400
        name = str(request.form.get("name") or "").strip()[:190]
        contact_name = str(request.form.get("contact_name") or "").strip()[:190]
        phone = normalize_phone(request.form.get("mobile_phone", ""))
        if name == "" or contact_name == "":
            return render_template("google_partner_register.html", claim=claim, csrf_token=control_plane_csrf_token(), error="Indica empresa o nombre comercial y persona de contacto."), 400
        email = str(claim["email"] or "").strip().lower()
        if conn.execute("SELECT id FROM users WHERE email=? LIMIT 1", (email,)).fetchone() or conn.execute("SELECT id FROM partners WHERE contact_email=? LIMIT 1", (email,)).fetchone():
            return "Ya existe una cuenta con este correo. Pide al administrador que vincule o active tu acceso.", 409
        partner_id = int(conn.execute("INSERT INTO partners (name,contact_email,contact_name,mobile_phone,tier,is_channel_active,status) VALUES (?,?,?,?, 'bronze',0,'pending')", (name, email, contact_name, phone or None)).lastrowid)
        user_id = int(conn.execute("INSERT INTO users (email,password_hash,role,partner_id,is_active) VALUES (?,?,'partner',?,0)", (email, generate_password_hash(secrets.token_urlsafe(32)), partner_id)).lastrowid)
        conn.execute("INSERT INTO control_plane_external_identities (provider,subject,user_id,email_snapshot) VALUES ('google',?,?,?)", (str(claim["google_subject"]), user_id, email))
        conn.execute("UPDATE google_control_registration_claims SET consumed_at=UTC_TIMESTAMP() WHERE claim_token=? AND consumed_at IS NULL", (claim_token,))
        conn.commit()
        audit_log("partner.google_registration_requested", "partner", str(partner_id), name, f"email={email}; user_id={user_id}; pending activation")
        return render_template("google_partner_register.html", claim=None, csrf_token=control_plane_csrf_token(), error="", submitted=True)
    finally:
        conn.close()


@app.route("/forgot-password", methods=["GET", "POST"])
def forgot_password():
    error = ""
    done = False
    email = str(request.form.get("email", "")).strip().lower()
    turnstile_enabled = control_plane_turnstile_enabled()
    if request.method == "POST":
        if not control_plane_csrf_valid(request.form.get("_csrf", "")):
            error = "Token de seguridad inválido."
        elif request.form.get(CP_LOGIN_HONEYPOT_FIELD, "").strip() != "":
            time.sleep(0.35)
            error = "Solicitud inválida."
        elif email == "" or not re.fullmatch(r"[^\s@]+@[^\s@]+\.[^\s@]+", email):
            error = "Debes indicar un correo válido."
        elif turnstile_enabled:
            ok, message = verify_control_plane_turnstile(
                request.form.get("cf-turnstile-response", ""),
                control_plane_client_ip(),
            )
            if not ok:
                error = message
        if error == "":
            result = control_plane_password_reset_request(email)
            if not result.get("ok"):
                error = str(result.get("error") or "No se pudo procesar la recuperación.")
            else:
                done = True
    return render_template(
        "forgot_password.html",
        error=error,
        done=done,
        email=email,
        csrf_token=control_plane_csrf_token(),
        turnstile_enabled=turnstile_enabled,
        turnstile_site_key=CP_TURNSTILE_SITE_KEY,
        honeypot_field=CP_LOGIN_HONEYPOT_FIELD,
    ), (400 if error else 200)


@app.route("/reset-password", methods=["GET", "POST"])
def reset_password():
    token = str(request.form.get("token", "") or request.args.get("token", "")).strip()
    token_data = control_plane_password_reset_token(token)
    error = ""
    success = False
    if request.method == "POST":
        password = str(request.form.get("password", ""))
        password_confirm = str(request.form.get("password_confirm", ""))
        if not control_plane_csrf_valid(request.form.get("_csrf", "")):
            error = "Token de seguridad inválido."
        elif password == "" or password_confirm == "":
            error = "Debes indicar y confirmar la nueva contraseña."
        elif password != password_confirm:
            error = "Las contraseñas no coinciden."
        else:
            result = control_plane_password_reset_consume(token, password)
            if result.get("ok"):
                success = True
                token_data = None
            else:
                error = str(result.get("error") or "No se pudo restablecer la contraseña.")
    return render_template(
        "reset_password.html",
        error=error,
        success=success,
        token=token,
        token_data=token_data,
        csrf_token=control_plane_csrf_token(),
    ), (400 if error else 200)


@app.post("/logout")
def logout():
    session.clear()
    return redirect(url_for("login"))


@app.route("/invite/<token>", methods=["GET", "POST"])
def accept_invitation(token: str):
    raw_token = str(token or "").strip()
    if raw_token == "":
        abort(404)
    error = ""
    success_message = ""
    form_data = {
        "slug": "",
        "admin_name": "",
        "admin_email": "",
    }
    turnstile_enabled = customer_turnstile_enabled()
    if request.method == "POST":
        form_data["slug"] = sanitize_slug(request.form.get("slug", ""))
        form_data["admin_name"] = request.form.get("admin_name", "").strip()
        form_data["admin_email"] = request.form.get("admin_email", "").strip().lower()
    conn = db()
    try:
        invitation = find_open_invitation_by_token(conn, raw_token)
        if not invitation:
            abort(404)

        if request.method == "POST":
            if invitation["status"] != "pending":
                error = "La invitación ya no está disponible."
            elif turnstile_enabled:
                turnstile_token = request.form.get("cf-turnstile-response", "")
                ok_turnstile, message = verify_control_plane_turnstile(turnstile_token, control_plane_client_ip())
                if not ok_turnstile:
                    error = message

            slug = form_data["slug"]
            admin_name = form_data["admin_name"]
            admin_email = form_data["admin_email"]
            if error == "" and (slug == "" or admin_name == "" or admin_email == ""):
                error = "Completa todos los datos obligatorios."

            if error == "":
                if slug_has_conflict(conn, slug):
                    error = "Ese slug ya está ocupado o reservado por otra solicitud activa."

            if error == "":
                conn.execute(
                    """
                    UPDATE tenant_invitations
                    SET status = 'accepted',
                        accepted_at = ?,
                        consumed_at = ?,
                        accepted_slug = ?,
                        recipient_name = ?,
                        recipient_email = ?,
                        updated_at = CURRENT_TIMESTAMP
                    WHERE id = ?
                    """,
                    (
                        now_utc_iso(),
                        now_utc_iso(),
                        slug,
                        admin_name,
                        admin_email,
                        int(invitation.get("id") or 0),
                    ),
                )
                audit_log(
                    "invitation.accept",
                    "tenant_invitation",
                    str(invitation.get("id") or ""),
                    admin_email,
                    f"commercial_draft slug={slug}",
                    actor={
                        "id": invitation.get("invited_by_user_id"),
                        "email": invitation.get("recipient_email"),
                        "role": "partner",
                    },
                )
                success_message = "Datos recibidos. El partner completará la oferta, los módulos y el Checkout antes de crear el tenant."
                invitation = find_open_invitation_by_token(conn, raw_token) or {**invitation, "status": "accepted", "accepted_slug": slug}
                form_data["slug"] = slug
                form_data["admin_name"] = admin_name
                form_data["admin_email"] = admin_email
    finally:
        conn.commit()
        conn.close()

    return render_template(
        "accept_invitation.html",
        invitation=invitation,
        error=error,
        success_message=success_message,
        form_data=form_data,
        turnstile_enabled=turnstile_enabled,
        turnstile_site_key=CP_TURNSTILE_SITE_KEY,
    )


@app.get("/admin")
def admin_dashboard():
    user = require_admin_access()
    if request.args.get("refresh") == "1":
        invalidate_runtime_caches("discovered_tenants", "tenant_activity")
    active_tab = (request.args.get("tab", "overview") or "overview").strip().lower()
    if active_tab in {"requests", "queues"}:
        active_tab = "operations"
    if active_tab == "partners":
        return redirect(url_for("admin_dashboard", tab="users", account_type="partner"))
    if active_tab not in {"overview", "operations", "invitations", "tenants", "activity", "users", "support", "demos", "commissions", "billing", "system"}:
        active_tab = "overview"
    account_type = normalize_admin_account_type(request.args.get("account_type", "all"))
    operations_segment = (request.args.get("ops", "open") or "open").strip().lower()
    if operations_segment not in {"all", "open", "checkout", "provision", "failed", "live", "closed"}:
        operations_segment = "open"
    demo_status = (request.args.get("demo_status", "all") or "all").strip().lower()
    if demo_status not in {"all", "creating", "active", "expired", "failed", "purged"}:
        demo_status = "all"
    commission_period = normalize_period_month(request.args.get("period_month", ""))
    billing_view = (request.args.get("billing_view", "catalog") or "catalog").strip().lower()
    if billing_view not in {"catalog", "offers", "discounts"}:
        billing_view = "catalog"
    support_slug = sanitize_slug(request.args.get("slug", ""))
    admin_notice_payload = pop_notice_payload()
    support_msg = str(admin_notice_payload.get("message") or "").strip() or (request.args.get("support_msg", "") or "").strip()

    reqs: list[dict[str, Any]] = []
    filtered_request_operations: list[dict[str, Any]] = []
    operation_counts = operation_segment_counts([])
    invitations: list[dict[str, Any]] = []
    partner_options: list[dict[str, Any]] = []
    partner_name_by_id: dict[int, str] = {}
    admin_channel_charts: dict[str, Any] = {}
    commission_rows: list[dict[str, Any]] = []
    commission_totals = commission_ledger_totals([])
    account_counts = {"all": 0, "customer": 0, "partner": 0, "admin": 0}
    users: list[dict[str, Any]] = []
    demos: list[dict[str, Any]] = []
    demo_counts = {"all": 0, "creating": 0, "active": 0, "expired": 0, "failed": 0, "purged": 0}
    billing_offers: list[dict[str, Any]] = []
    official_modules_catalog: list[dict[str, Any]] = []
    partner_discount_rules: list[dict[str, Any]] = []
    direct_modules: list[dict[str, Any]] = []
    tenant_entitlement_map: dict[str, list[dict[str, Any]]] = {}
    tenants: list[dict[str, Any]] = []
    tenant_activity: list[dict[str, Any]] = []
    support_tenant: dict[str, Any] | None = None
    support_backups: list[dict[str, Any]] = []
    system_health: dict[str, Any] = {}
    queue_jobs: list[dict[str, Any]] = []
    queue_pagination = paginate(1, 0)
    stripe_billing_configured = False
    stats = {"partners": 0, "admins": 0, "demos_active": 0, "requests_pending": 0, "tenants": 0, "tenants_active": 0, "activity_risk": None}

    conn = db()
    try:
        if active_tab == "overview":
            stats = admin_overview_stats(conn)
            admin_channel_charts = build_admin_channel_charts(conn)

        if active_tab == "operations":
            req_rows = conn.execute(
                """
                SELECT tr.*, p.name AS partner_name, ti.id AS invitation_id,
                       ti.recipient_email AS invitation_recipient_email
                FROM tenant_requests tr
                LEFT JOIN partners p ON p.id = tr.partner_id
                LEFT JOIN tenant_invitations ti ON ti.request_id = tr.id
                ORDER BY tr.id DESC
                """
            ).fetchall()
            for row in req_rows:
                item = row_to_dict(row)
                item["source_label"] = request_source_label(item.get("source_type"))
                reqs.append(item)
            request_operations = build_request_operations(reqs, latest_background_jobs_for_requests(conn, reqs))
            operation_counts = operation_segment_counts(request_operations)
            filtered_request_operations = [item for item in request_operations if operation_segment_matches(item, operations_segment)]
            queue_jobs, queue_pagination = list_background_jobs(conn, page_raw=request.args.get("queue_page", "1"))

        if active_tab == "invitations":
            invitation_rows = conn.execute(
                """
                SELECT ti.*, p.name AS partner_name, tr.slug AS request_slug,
                       tr.approval_status AS request_approval_status,
                       tr.provision_status AS request_provision_status
                FROM tenant_invitations ti
                LEFT JOIN partners p ON p.id = ti.partner_id
                LEFT JOIN tenant_requests tr ON tr.id = ti.request_id
                ORDER BY ti.id DESC
                """
            ).fetchall()
            invitations = [hydrate_invitation_row(row) for row in invitation_rows]

        if active_tab in {"tenants", "activity", "support"}:
            tenant_registry = conn.execute("SELECT * FROM tenants ORDER BY id DESC").fetchall()
            discovered_tenants = get_cached_discovered_tenants()
            tenants = enrich_tenants_with_registry(discovered_tenants, tenant_registry)
            if active_tab == "tenants":
                tenants = enrich_admin_tenant_directory(conn, tenants)
                partners_for_tenants = list_admin_partner_options(conn)
                partner_name_by_id = {int(item.get("id") or 0): str(item.get("name") or "") for item in partners_for_tenants}
                tenant_entitlement_map = tenant_entitlement_summary_map(conn)
                direct_modules = grantable_modules_for_channel("direct", conn, include_unpublished=True)
            elif active_tab == "activity":
                tenant_activity = get_cached_tenant_activity(discovered_tenants)
            elif active_tab == "support":
                if support_slug == "" and tenants:
                    support_slug = sanitize_slug(str(tenants[0].get("slug", "")))
                if support_slug:
                    support_tenant = tenant_support_summary(STACK_ROOT, support_slug)
                    support_backups = list_tenant_backups(STACK_ROOT, support_slug)

        if active_tab == "users":
            account_rows = list_admin_account_rows(conn)
            account_counts = {
                "all": len(account_rows),
                "customer": sum(1 for item in account_rows if "customer" in item.get("capabilities", [])),
                "partner": sum(1 for item in account_rows if "partner" in item.get("capabilities", [])),
                "admin": sum(1 for item in account_rows if "admin" in item.get("capabilities", [])),
            }
            users = account_rows if account_type == "all" else [item for item in account_rows if account_type in item.get("capabilities", [])]
            partner_options = partner_parent_options(conn, 0, "bronze")

        if active_tab == "demos":
            demos_all = list_demo_rows(conn, "WHERE d.status IN ('queued', 'running', 'active', 'expired', 'purged', 'failed')")
            demo_counts = demo_status_counts(demos_all)
            demos = filter_demo_rows_by_status(demos_all, demo_status)

        if active_tab == "commissions":
            commission_rows = list_commission_ledger_rows(conn, "WHERE l.period_month = ?", (commission_period,))
            commission_totals = commission_ledger_totals(commission_rows)

        if active_tab == "billing":
            stripe_billing_configured = load_stripe_billing_config().is_configured
            if billing_view == "catalog":
                official_modules_catalog = list_official_module_catalog(conn)
            elif billing_view == "offers":
                billing_offers = list_billing_offers(conn)
            elif billing_view == "discounts":
                partner_discount_rules = [
                    row_to_dict(row)
                    for row in conn.execute("SELECT * FROM partner_discount_rules ORDER BY status = 'active' DESC, partner_tier, applies_to, min_amount_cents, id DESC").fetchall()
                ]

        if active_tab == "system":
            system_health = collect_system_health()
    finally:
        conn.close()
    return render_template(
        "admin.html",
        partner_name_by_id=partner_name_by_id,
        partner_parent_options=partner_options,
        reqs=reqs,
        request_operations=filtered_request_operations,
        request_operation_counts=operation_counts,
        operations_segment=operations_segment,
        invitations=invitations,
        tenants=tenants,
        tenant_activity=tenant_activity,
        users=users,
        account_type=account_type,
        account_counts=account_counts,
        demos=demos,
        demo_counts=demo_counts,
        demo_status=demo_status,
        queue_jobs=queue_jobs,
        queue_pagination=queue_pagination,
        can_manage_global_users=is_superadmin(user),
        stack_root=str(STACK_ROOT),
        active_tab=active_tab,
        billing_view=billing_view,
        admin_notice_payload=admin_notice_payload,
        support_slug=support_slug,
        support_tenant=support_tenant,
        support_backups=support_backups,
        support_msg=support_msg,
        stats=stats,
        admin_channel_charts=admin_channel_charts,
        commission_rows=commission_rows,
        commission_totals=commission_totals,
        commission_period=commission_period,
        billing_offers=billing_offers,
        official_modules_catalog=official_modules_catalog,
        partner_discount_rules=partner_discount_rules,
        stripe_billing_configured=stripe_billing_configured,
        direct_modules=direct_modules,
        tenant_entitlement_map=tenant_entitlement_map,
        system_health=system_health,
    )


def admin_tenant_return(slug: str):
    tenant_slug = sanitize_slug(slug)
    detail_url = url_for("admin_tenant_detail", slug=tenant_slug)
    if str(request.form.get("_return") or "").strip() == detail_url:
        return redirect(detail_url)
    return redirect(url_for("admin_dashboard", tab="tenants"))


@app.get("/admin/tenants/<slug>")
def admin_tenant_detail(slug: str):
    actor = require_admin_access()
    tenant_slug = sanitize_slug(slug)
    if tenant_slug == "":
        abort(404)

    conn = db()
    try:
        registry_row = conn.execute(
            """
            SELECT t.*, p.name AS partner_name, p.contact_email AS partner_email
            FROM tenants t
            LEFT JOIN partners p ON p.id = t.partner_id
            WHERE t.slug = ?
            LIMIT 1
            """,
            (tenant_slug,),
        ).fetchone()
        if not registry_row:
            abort(404)
        registry = row_to_dict(registry_row)
        request_row = conn.execute(
            "SELECT * FROM tenant_requests WHERE id = ? LIMIT 1",
            (int(registry.get("request_id") or 0),),
        ).fetchone()
        tenant_request = row_to_dict(request_row) if request_row else {}
        partners = list_admin_partner_options(conn)
        modules = grantable_modules_for_channel("direct", conn, include_unpublished=True)
        entitlements = tenant_entitlement_rows(conn, tenant_id=int(registry.get("id") or 0))

        private_contract_row = conn.execute(
            """
            SELECT c.*
            FROM tenant_private_billing_contracts c
            WHERE c.tenant_id = ? OR c.tenant_request_id = ?
            ORDER BY c.id DESC
            LIMIT 1
            """,
            (int(registry.get("id") or 0), int(registry.get("request_id") or 0)),
        ).fetchone()
        private_contract = row_to_dict(private_contract_row) if private_contract_row else None
        if private_contract:
            lines = private_billing_contract_lines(conn, int(private_contract.get("id") or 0))
            private_contract["recurring_amount_cents"] = sum(int(line.get("amount_cents") or 0) for line in lines if line.get("line_kind") == "recurring")
            private_contract["one_time_amount_cents"] = sum(int(line.get("amount_cents") or 0) for line in lines if line.get("line_kind") == "one_time")

        owners: list[dict[str, Any]] = []
        owner_candidates: list[dict[str, Any]] = []
        try:
            owner_rows = conn.execute(
                """
                SELECT m.membership_role, u.id AS user_id, u.email,
                       cp.display_name
                FROM tenant_account_memberships m
                INNER JOIN users u ON u.id = m.user_id
                LEFT JOIN control_plane_customer_profiles cp ON cp.user_id = u.id
                WHERE m.tenant_id = ?
                ORDER BY m.membership_role = 'owner' DESC, u.id ASC
                """,
                (int(registry.get("id") or 0),),
            ).fetchall()
            owners = [row_to_dict(row) for row in owner_rows]
        except Exception:
            # Compatibilidad durante el despliegue ordenado de la migración 0026.
            owners = []
        try:
            owner_candidates = [row_to_dict(row) for row in conn.execute(
                """
                SELECT u.id, u.email, u.role, cp.display_name, p.name AS partner_name
                FROM users u
                LEFT JOIN control_plane_customer_profiles cp ON cp.user_id=u.id
                LEFT JOIN partners p ON p.id=u.partner_id
                WHERE u.is_active=1 AND u.role IN ('customer','partner')
                ORDER BY COALESCE(NULLIF(cp.display_name,''), p.name, u.email), u.id
                """
            ).fetchall()]
        except Exception:
            owner_candidates = []

        audit_rows = conn.execute(
            """
            SELECT *
            FROM audit_log
            WHERE (target_type = 'tenant' AND target_id = ?)
               OR (target_type = 'tenant_request' AND (target_id = ? OR target_label = ?))
               OR target_label = ?
            ORDER BY id DESC
            LIMIT 40
            """,
            (tenant_slug, str(registry.get("request_id") or ""), tenant_slug, str(registry.get("domain") or "")),
        ).fetchall()
    finally:
        conn.close()

    discovered = get_cached_discovered_tenants()
    enriched = enrich_tenants_with_registry(discovered, [registry_row])
    tenant = next((item for item in enriched if sanitize_slug(str(item.get("slug") or "")) == tenant_slug), registry)
    return render_template(
        "admin_tenant_detail.html",
        tenant=tenant,
        tenant_request=tenant_request,
        partners=partners,
        direct_modules=modules,
        entitlements=entitlements,
        private_contract=private_contract,
        owners=owners,
        owner_candidates=owner_candidates,
        can_manage_owner=is_superadmin(actor),
        audit_rows=audit_rows,
        admin_notice_payload=pop_notice_payload(),
        csrf_token=control_plane_csrf_token(),
    )


def admin_partner_return(partner_id: int):
    requested = str(request.form.get("_return") or "").strip()
    legacy_detail_url = url_for("admin_partner_detail", partner_id=int(partner_id))
    if requested == legacy_detail_url:
        return redirect(legacy_detail_url)
    conn = db()
    try:
        linked_user = conn.execute(
            "SELECT id FROM users WHERE partner_id = ? ORDER BY id ASC LIMIT 1",
            (int(partner_id),),
        ).fetchone()
    finally:
        conn.close()
    if linked_user:
        user_detail_url = url_for("admin_user_detail", user_id=int(linked_user["id"]))
        if requested == user_detail_url:
            return redirect(user_detail_url)
    return redirect(url_for("admin_dashboard", tab="users", account_type="partner"))


@app.get("/admin/partners/<int:partner_id>")
def admin_partner_detail(partner_id: int):
    require_admin_access()
    conn = db()
    try:
        partner = get_partner_channel_profile(conn, partner_id)
        if not partner:
            abort(404)
        login = conn.execute(
            "SELECT id, email, is_active, last_login_at, created_at FROM users WHERE partner_id = ? ORDER BY id ASC LIMIT 1",
            (partner_id,),
        ).fetchone()
        if login:
            return redirect(url_for("admin_user_detail", user_id=int(login["id"])))
        children = get_partner_children_summary(conn, partner_id, partner.get("tier"))
        tenants = [
            row_to_dict(row)
            for row in conn.execute(
                "SELECT * FROM tenants WHERE partner_id = ? AND COALESCE(status, '') != 'deleted' ORDER BY id DESC",
                (partner_id,),
            ).fetchall()
        ]
        grants = list_partner_module_grants(conn, partner_id)
        available_modules = grantable_modules_for_channel("partner", conn)
        parent_options = partner_parent_options(conn, partner_id, str(partner.get("tier") or "bronze"))
        commission_rows = list_commission_ledger_rows(conn, "WHERE l.partner_id = ?", (partner_id,))
        try:
            billing_snapshot = partner_billing_snapshot(conn, partner_id)
        except Exception:
            app.logger.exception("Error cargando facturación del partner %s", partner_id)
            billing_snapshot = {
                "tenants": [], "tenant_count": 0, "live_tenants": 0, "past_due_tenants": 0,
                "total_monthly_label": format_cents(0), "total_one_time_charged_label": format_cents(0),
                "load_error": "No se pudo cargar la facturación. Revisa migraciones o tablas de billing.",
            }
        audit_rows = conn.execute(
            "SELECT * FROM audit_log WHERE target_type = 'partner' AND target_id = ? ORDER BY id DESC LIMIT 40",
            (str(partner_id),),
        ).fetchall()
    finally:
        conn.close()
    return render_template(
        "admin_partner_detail.html",
        partner=partner,
        login=row_to_dict(login) if login else None,
        children=children,
        tenants=tenants,
        grants=grants,
        partner_channel_modules=available_modules,
        partner_parent_options=parent_options,
        commission_rows=commission_rows,
        commission_totals=commission_ledger_totals(commission_rows),
        billing_snapshot=billing_snapshot,
        audit_rows=audit_rows,
        admin_notice_payload=pop_notice_payload(),
        csrf_token=control_plane_csrf_token(),
    )


def admin_user_return(user_id: int):
    detail_url = url_for("admin_user_detail", user_id=int(user_id))
    if str(request.form.get("_return") or "").strip() == detail_url:
        return redirect(detail_url)
    return redirect(url_for("admin_dashboard", tab="users"))


@app.get("/admin/users/<int:user_id>")
def admin_user_detail(user_id: int):
    actor = require_admin_access()
    conn = db()
    try:
        row = conn.execute(
            """
            SELECT u.*, p.name AS partner_name, p.contact_email AS partner_email
            FROM users u
            LEFT JOIN partners p ON p.id = u.partner_id
            WHERE u.id = ?
            LIMIT 1
            """,
            (user_id,),
        ).fetchone()
        if not row:
            abort(404)
        target_user = row_to_dict(row)
        roles = {normalize_role(target_user.get("role"))}
        try:
            role_rows = conn.execute("SELECT role FROM control_plane_user_roles WHERE user_id = ? ORDER BY role", (user_id,)).fetchall()
            roles.update(str(role["role"] or "").strip().lower() for role in role_rows if str(role["role"] or "").strip())
        except Exception:
            pass
        identities: list[dict[str, Any]] = []
        memberships: list[dict[str, Any]] = []
        try:
            identities = [row_to_dict(identity) for identity in conn.execute("SELECT provider, subject, email_snapshot, created_at FROM control_plane_external_identities WHERE user_id = ? ORDER BY id", (user_id,)).fetchall()]
            memberships = [row_to_dict(membership) for membership in conn.execute(
                """SELECT m.membership_role, m.created_at, t.slug, t.domain, t.status, t.billing_status
                   FROM tenant_account_memberships m
                   INNER JOIN tenants t ON t.id = m.tenant_id
                   WHERE m.user_id = ? ORDER BY m.id DESC""",
                (user_id,),
            ).fetchall()]
        except Exception:
            pass
        partner: dict[str, Any] | None = None
        attributed_tenants: list[dict[str, Any]] = []
        grants: list[dict[str, Any]] = []
        commission_rows: list[dict[str, Any]] = []
        courtesy_record: dict[str, Any] | None = None
        courtesy_candidates: list[dict[str, Any]] = []
        attribution_candidates: list[dict[str, Any]] = []
        partner_id = int(target_user.get("partner_id") or 0)
        if partner_id > 0:
            partner = get_partner_channel_profile(conn, partner_id)
            if partner:
                attributed_tenants = [
                    row_to_dict(tenant)
                    for tenant in conn.execute(
                        "SELECT * FROM tenants WHERE partner_id = ? AND COALESCE(status, '') != 'deleted' ORDER BY id DESC",
                        (partner_id,),
                    ).fetchall()
                ]
                grants = list_partner_module_grants(conn, partner_id)
                commission_rows = list_commission_ledger_rows(conn, "WHERE l.partner_id = ?", (partner_id,))
                courtesy_record = partner_courtesy_record(conn, partner_id)
                courtesy_candidates = [
                    row_to_dict(candidate)
                    for candidate in conn.execute(
                        """
                        SELECT t.slug,t.domain,t.status,tr.business_name,tr.admin_email
                        FROM tenants t
                        INNER JOIN tenant_requests tr ON tr.id=t.request_id
                        LEFT JOIN partner_courtesy_tenants pct ON pct.tenant_request_id=tr.id
                        WHERE COALESCE(t.partner_id,0)=0
                          AND COALESCE(t.status,'') != 'deleted'
                          AND tr.requester_user_id IS NULL
                          AND tr.source_type='admin_courtesy'
                          AND tr.billing_status='admin_courtesy'
                          AND pct.id IS NULL
                        ORDER BY t.slug ASC
                        """
                    ).fetchall()
                ]
                attribution_candidates = [
                    row_to_dict(candidate)
                    for candidate in conn.execute(
                        """
                        SELECT t.slug,t.domain,t.status,t.billing_status,tr.business_name,tr.admin_email
                        FROM tenants t
                        LEFT JOIN tenant_requests tr ON tr.id=t.request_id
                        LEFT JOIN partner_courtesy_tenants pct ON pct.tenant_request_id=tr.id
                        WHERE COALESCE(t.partner_id,0)=0
                          AND COALESCE(t.status,'') != 'deleted'
                          AND COALESCE(tr.commercial_regime,'') NOT IN ('partner_courtesy')
                          AND pct.id IS NULL
                        ORDER BY t.slug ASC
                        """
                    ).fetchall()
                ]
        audit_rows = conn.execute(
            """
            SELECT * FROM audit_log
            WHERE (target_type = 'user' AND target_id = ?)
               OR actor_user_id = ?
               OR (? > 0 AND target_type = 'partner' AND target_id = ?)
            ORDER BY id DESC LIMIT 50
            """,
            (str(user_id), user_id, partner_id, str(partner_id)),
        ).fetchall()
    finally:
        conn.close()
    return render_template(
        "admin_user_detail.html",
        target_user=target_user,
        roles=sorted(role for role in roles if role),
        identities=identities,
        memberships=memberships,
        partner=partner,
        attributed_tenants=attributed_tenants,
        grants=grants,
        commission_rows=commission_rows,
        commission_totals=commission_ledger_totals(commission_rows),
        courtesy_record=courtesy_record,
        courtesy_candidates=courtesy_candidates,
        attribution_candidates=attribution_candidates,
        audit_rows=audit_rows,
        can_manage=is_superadmin(actor),
        is_self=int(actor.get("id") or 0) == user_id,
        admin_notice_payload=pop_notice_payload(),
        csrf_token=control_plane_csrf_token(),
    )


@app.get("/admin/audit")
def admin_audit():
    require_admin_access()
    conn = db()
    try:
        audit_rows = conn.execute(
            """
            SELECT *
            FROM audit_log
            ORDER BY id DESC
            LIMIT 200
            """
        ).fetchall()
    finally:
        conn.close()
    return render_template(
        "admin_audit.html",
        audit_rows=audit_rows,
        csrf_token=control_plane_csrf_token(),
    )


def stripe_object_value(obj: Any, key: str, default: Any = None) -> Any:
    if isinstance(obj, dict):
        return obj.get(key, default)
    return getattr(obj, key, default)


def billing_notification_recipients(conn: Any, request_row: Any) -> list[str]:
    account = conn.execute(
        "SELECT * FROM billing_accounts WHERE id = ? LIMIT 1",
        (request_row["billing_account_id"],),
    ).fetchone()
    recipients: set[str] = set()
    if account and str(account["account_type"] or "") == "partner":
        partner = conn.execute("SELECT contact_email FROM partners WHERE id = ? LIMIT 1", (request_row["partner_id"],)).fetchone()
        partner_email = str((partner or {}).get("contact_email") or account["contact_email"] or "").strip().lower()
        if partner_email:
            recipients.add(partner_email)
    else:
        account_email = str((account or {}).get("contact_email") or "").strip().lower()
        if account_email:
            recipients.add(account_email)
    admin_email = str(request_row["admin_email"] or "").strip().lower()
    if admin_email:
        recipients.add(admin_email)
    return sorted(recipients)


def private_billing_contract_row(conn: Any, contract_id: int) -> dict[str, Any] | None:
    row = conn.execute(
        """
        SELECT c.*, tr.slug, tr.domain, tr.admin_name, tr.admin_email,
               tr.notify_email_to, tr.id AS request_id, t.id AS tenant_id,
               t.status AS tenant_status
        FROM tenant_private_billing_contracts c
        INNER JOIN tenant_requests tr ON tr.id = c.tenant_request_id
        LEFT JOIN tenants t ON t.request_id = tr.id
        WHERE c.id = ?
        LIMIT 1
        """,
        (contract_id,),
    ).fetchone()
    return row_to_dict(row) if row else None


def private_billing_contract_lines(conn: Any, contract_id: int) -> list[dict[str, Any]]:
    rows = conn.execute(
        "SELECT * FROM tenant_private_billing_lines WHERE contract_id = ? ORDER BY id ASC",
        (contract_id,),
    ).fetchall()
    return [row_to_dict(row) for row in rows]


def private_billing_contract_line_items(lines: list[dict[str, Any]]) -> list[dict[str, Any]]:
    items: list[dict[str, Any]] = []
    for line in lines:
        price_id = str(line.get("stripe_price_id") or "").strip()
        if price_id and int(line.get("amount_cents") or 0) > 0:
            items.append({"price_id": price_id, "line_kind": str(line.get("line_kind") or ""), "quantity": 1})
    return items


def private_billing_contract_email(
    contract: dict[str, Any],
    lines: list[dict[str, Any]],
    *,
    reminder: bool = False,
) -> tuple[str, str, str]:
    recipient = str(contract.get("admin_email") or contract.get("notify_email_to") or "").strip().lower()
    recipient_name = str(contract.get("admin_name") or "").strip()
    greeting = f"Hola {recipient_name}," if recipient_name else "Hola,"
    checkout_url = str(contract.get("checkout_url") or "").strip()
    currency = str(contract.get("currency") or "EUR").upper()
    recurring = sum(int(line.get("amount_cents") or 0) for line in lines if line.get("line_kind") == "recurring")
    one_time = sum(int(line.get("amount_cents") or 0) for line in lines if line.get("line_kind") == "one_time")
    intro = "Recordatorio: tu oferta privada de NEXGestion sigue pendiente." if reminder else "Hemos preparado una oferta privada para continuar con tu tenant NEXGestion."
    text_body = "\n".join(
        [
            greeting,
            "",
            intro,
            "",
            f"Tenant: {contract.get('slug') or '-'}",
            f"Cuota recurrente: {format_cents(recurring, currency)} / mes" if recurring else "Cuota recurrente: sin cuota mensual",
            f"Pago único: {format_cents(one_time, currency)}" if one_time else "Pago único: sin cargo adicional",
            "",
            "El cobro se realiza ahora al aceptar el enlace. El precio queda reservado únicamente para este tenant.",
            "",
            f"Completa el Checkout seguro aquí: {checkout_url}",
            "",
            f"El enlace caduca el {contract.get('link_expires_at') or '-'} UTC.",
            f"Si no se completa el pago antes del {contract.get('activation_deadline_at') or '-'} UTC, el tenant se suspenderá.",
            "",
            "Si ya has realizado el pago, ignora este mensaje.",
        ]
    )
    html_body = invitation_email_html(
        title="Oferta privada de NEXGestion",
        intro=f"{greeting} {intro}",
        cta_url=checkout_url,
        cta_label="Aceptar oferta y pagar",
        footer_note=f"Cuota mensual: {format_cents(recurring, currency) if recurring else 'sin cuota'} · Pago único: {format_cents(one_time, currency) if one_time else 'sin cargo'} · El enlace caduca el {contract.get('link_expires_at') or '-'} UTC.",
    )
    return recipient, text_body, html_body


def send_private_billing_contract_email(conn: Any, contract_id: int, *, reminder: bool = False) -> tuple[bool, str]:
    contract = private_billing_contract_row(conn, contract_id)
    if not contract:
        return False, "Contrato privado no encontrado."
    lines = private_billing_contract_lines(conn, contract_id)
    recipient, text_body, html_body = private_billing_contract_email(contract, lines, reminder=reminder)
    if not recipient:
        return False, "El tenant no tiene un correo de administración."
    return smtp_send_from_tools(
        recipient,
        "Recordatorio de oferta privada NEXGestion" if reminder else "Oferta privada NEXGestion: activa tu facturación",
        text_body,
        html_body,
    )


def activate_private_billing_contract(
    conn: Any,
    contract_id: int,
    *,
    subscription_id: str = "",
    invoice_id: str = "",
) -> bool:
    contract = private_billing_contract_row(conn, contract_id)
    if not contract or str(contract.get("status") or "") == "suspended":
        return False
    now = now_utc_iso()
    request_id = int(contract.get("request_id") or contract.get("tenant_request_id") or 0)
    billing_subscription_id = int(contract.get("billing_subscription_id") or 0)
    if subscription_id and billing_subscription_id:
        conn.execute(
            "UPDATE billing_subscriptions SET stripe_subscription_id = ?, status = 'active' WHERE id = ?",
            (subscription_id, billing_subscription_id),
        )
    conn.execute(
        """
        UPDATE tenant_private_billing_contracts
        SET status = 'active', stripe_subscription_id = COALESCE(NULLIF(?, ''), stripe_subscription_id), activated_at = COALESCE(activated_at, ?)
        WHERE id = ?
        """,
        (subscription_id, now, contract_id),
    )
    conn.execute(
        "UPDATE tenant_private_billing_lines SET status = 'active', stripe_invoice_id = COALESCE(NULLIF(?, ''), stripe_invoice_id), charged_at = COALESCE(charged_at, ?) WHERE contract_id = ? AND status IN ('pending', 'invoice_pending')",
        (invoice_id, now, contract_id),
    )
    if request_id > 0:
        conn.execute(
            "UPDATE tenant_requests SET billing_status = 'active', billing_account_id = COALESCE(billing_account_id, ?) WHERE id = ?",
            (contract.get("billing_account_id"), request_id),
        )
        conn.execute(
            "UPDATE tenants SET billing_status = 'active', billing_started_at = COALESCE(billing_started_at, ?), next_payment_due_at = CASE WHEN ? = '' THEN NULL ELSE next_payment_due_at END WHERE request_id = ?",
            (now, subscription_id, request_id),
        )
    return True


def process_private_contract_checkout_event(conn: Any, event_data: Any, event_type: str) -> bool:
    metadata = stripe_object_value(event_data, "metadata", {}) or {}
    try:
        contract_id = int(str(metadata.get("private_contract_id") or "0"))
    except (TypeError, ValueError):
        contract_id = 0
    if contract_id <= 0 or event_type not in {"checkout.session.completed", "checkout.session.async_payment_succeeded"}:
        return False
    payment_status = str(stripe_object_value(event_data, "payment_status", "") or "").strip().lower()
    if event_type == "checkout.session.completed" and payment_status not in {"paid", "no_payment_required"}:
        # It is still a private checkout event. Do not let an unpaid session
        # fall through into the public checkout handlers below.
        return True
    subscription_id = str(stripe_object_value(event_data, "subscription", "") or "").strip()
    invoice_id = str(stripe_object_value(event_data, "invoice", "") or "").strip()
    return activate_private_billing_contract(conn, contract_id, subscription_id=subscription_id, invoice_id=invoice_id)


def process_private_contract_invoice_event(conn: Any, event_data: Any, event_type: str) -> bool:
    subscription_id = str(stripe_object_value(event_data, "subscription", "") or "").strip()
    invoice_id = str(stripe_object_value(event_data, "id", "") or "").strip()
    if not subscription_id:
        return False
    contract = conn.execute(
        """
        SELECT id
        FROM tenant_private_billing_contracts
        WHERE stripe_subscription_id = ?
           OR billing_subscription_id = (SELECT id FROM billing_subscriptions WHERE stripe_subscription_id = ? LIMIT 1)
        LIMIT 1
        """,
        (subscription_id, subscription_id),
    ).fetchone()
    if not contract:
        return False
    if event_type == "invoice.paid":
        activate_private_billing_contract(conn, int(contract["id"]), subscription_id=subscription_id, invoice_id=invoice_id)
        return True
    if event_type == "invoice.payment_failed":
        conn.execute("UPDATE tenant_private_billing_contracts SET status = 'past_due' WHERE id = ? AND status = 'active'", (int(contract["id"]),))
        return True
    return False


def suspend_private_billing_contract(conn: Any, contract: dict[str, Any]) -> None:
    contract_id = int(contract.get("id") or 0)
    request_id = int(contract.get("request_id") or contract.get("tenant_request_id") or 0)
    if contract_id <= 0 or request_id <= 0:
        return
    tenant_slug = sanitize_slug(str(contract.get("slug") or ""))
    if tenant_slug:
        stopped, detail = tenant_action(STACK_ROOT, tenant_slug, "stop")
        if not stopped and "no encontrado" not in detail.lower():
            audit_log("billing.private_offer_suspend_failed", "tenant", tenant_slug, "", detail[:1500], actor={"id": 0, "role": "system", "partner_id": 0})
            return
    now = now_utc_iso()
    conn.execute("UPDATE tenant_private_billing_contracts SET status = 'suspended', suspended_at = ? WHERE id = ? AND status = 'link_sent'", (now, contract_id))
    conn.execute("UPDATE tenant_requests SET billing_status = 'suspended' WHERE id = ?", (request_id,))
    conn.execute("UPDATE tenants SET billing_status = 'suspended', status = 'suspended' WHERE request_id = ?", (request_id,))
    if int(contract.get("billing_subscription_id") or 0) > 0:
        conn.execute("UPDATE billing_subscriptions SET status = 'cancelled', cancelled_at = COALESCE(cancelled_at, CURRENT_TIMESTAMP) WHERE id = ? AND status = 'checkout_pending'", (contract["billing_subscription_id"],))
    recipient = str(contract.get("admin_email") or contract.get("notify_email_to") or "").strip().lower()
    if recipient:
        smtp_send_from_tools(
            recipient,
            "Tenant NEXGestion suspendido por falta de pago",
            f"El tenant {contract.get('slug') or '-'} ha sido suspendido porque no se completó el pago de la oferta privada dentro de {CP_PRIVATE_BILLING_GRACE_DAYS} días.",
        )


def process_private_courtesy_billing_cycle(conn: Any) -> None:
    now = utc_now()
    reminder_cutoff = now + timedelta(hours=CP_PRIVATE_BILLING_REMINDER_HOURS)
    rows = conn.execute(
        """
        SELECT c.*, tr.slug, tr.domain, tr.admin_name, tr.admin_email, tr.notify_email_to,
               tr.id AS request_id, t.id AS tenant_id, t.status AS tenant_status
        FROM tenant_private_billing_contracts c
        INNER JOIN tenant_requests tr ON tr.id = c.tenant_request_id
        LEFT JOIN tenants t ON t.request_id = tr.id
        WHERE c.status = 'link_sent' AND c.activation_deadline_at IS NOT NULL
        ORDER BY c.id ASC
        """
    ).fetchall()
    for raw in rows:
        contract = row_to_dict(raw)
        deadline = parse_utc_iso(str(contract.get("activation_deadline_at") or ""))
        link_expires = parse_utc_iso(str(contract.get("link_expires_at") or ""))
        if deadline and deadline <= now:
            suspend_private_billing_contract(conn, contract)
            continue
        if (
            link_expires
            and link_expires > now
            and link_expires <= reminder_cutoff
            and not contract.get("reminder_sent_at")
        ):
            sent_ok, _ = send_private_billing_contract_email(conn, int(contract["id"]), reminder=True)
            if sent_ok:
                conn.execute("UPDATE tenant_private_billing_contracts SET reminder_sent_at = ? WHERE id = ? AND reminder_sent_at IS NULL", (now_utc_iso(), int(contract["id"])))


def send_billing_notification(conn: Any, request_row: Any, notification_type: str, subject: str, body: str) -> None:
    subscription_id = int(request_row["billing_subscription_id"] or 0)
    if subscription_id <= 0:
        return
    for recipient in billing_notification_recipients(conn, request_row):
        already_sent = conn.execute(
            "SELECT id FROM billing_notifications WHERE billing_subscription_id = ? AND notification_type = ? AND recipient_email = ? LIMIT 1",
            (subscription_id, notification_type, recipient),
        ).fetchone()
        if already_sent:
            continue
        ok, detail = smtp_send_from_tools(recipient, subject, body)
        conn.execute(
            "INSERT INTO billing_notifications (billing_subscription_id, notification_type, recipient_email, delivery_status, detail) VALUES (?, ?, ?, ?, ?)",
            (subscription_id, notification_type, recipient, "sent" if ok else "failed", detail[:1500]),
        )


def retention_policy_for_fiscal_activity(has_fiscal_activity: bool) -> tuple[str, int]:
    if has_fiscal_activity:
        return "fiscal", CP_STRIPE_RETENTION_DAYS_FISCAL
    return "standard", CP_STRIPE_RETENTION_DAYS_STANDARD


def past_due_grace_ends_at(past_due_at: datetime | None) -> datetime | None:
    if past_due_at is None:
        return None
    return past_due_at + timedelta(days=CP_STRIPE_PAST_DUE_GRACE_DAYS)


def retention_notification_type(retention_ends_at: datetime, now: datetime) -> str:
    remaining_days = max(0, int((retention_ends_at - now).total_seconds() // 86400))
    return f"retention_week_{max(1, (remaining_days + 6) // 7):02d}"


def queue_retention_purge(conn: Any, request_row: Any, subscription_id: int) -> int:
    existing = conn.execute(
        "SELECT id FROM background_jobs WHERE job_type = 'tenant_retention_purge' AND payload_json LIKE ? AND status IN ('queued', 'running', 'succeeded') LIMIT 1",
        (f'%\"billing_subscription_id\":{subscription_id}%',),
    ).fetchone()
    if existing:
        return int(existing["id"])
    return queue_background_job(
        conn,
        owner_user_id=0,
        owner_role="system",
        partner_id=int(request_row["partner_id"] or 0),
        request_id=int(request_row["id"] or 0),
        job_type="tenant_retention_purge",
        target_slug=str(request_row["slug"] or ""),
        target_label=str(request_row["domain"] or request_row["slug"] or ""),
        payload={"billing_subscription_id": subscription_id, "request_id": int(request_row["id"] or 0), "slug": str(request_row["slug"] or "")},
    )


def process_public_trial_lifecycle(conn: Any) -> None:
    now = utc_now()
    rows = conn.execute(
        """
        SELECT tr.*, t.status AS tenant_status, t.slug AS tenant_slug,
               bs.id AS subscription_id, bs.stripe_subscription_id
        FROM tenant_requests tr
        LEFT JOIN tenants t ON t.request_id = tr.id
        LEFT JOIN billing_subscriptions bs ON bs.id = tr.billing_subscription_id
        WHERE tr.signup_mode IN ('public_demo', 'public_tenant', 'customer_trial_14d', 'customer_trial_24h')
          AND tr.trial_ends_at IS NOT NULL
          AND tr.billing_status NOT IN ('active', 'cancelled', 'purged')
        ORDER BY tr.id ASC
        """
    ).fetchall()
    for raw in rows:
        row = row_to_dict(raw)
        request_id = int(row.get("id") or 0)
        slug = sanitize_slug(str(row.get("tenant_slug") or row.get("slug") or ""))
        trial_end = parse_utc_iso(str(row.get("trial_ends_at") or ""))
        block_at = parse_utc_iso(str(row.get("trial_block_at") or ""))
        purge_at = parse_utc_iso(str(row.get("trial_purge_at") or ""))
        if trial_end and trial_end <= now and str(row.get("billing_status") or "").lower() == "trialing":
            conn.execute("UPDATE tenant_requests SET billing_status = 'payment_required' WHERE id = ?", (request_id,))
            conn.execute("UPDATE tenants SET billing_status = 'payment_required' WHERE request_id = ?", (request_id,))
            row["billing_status"] = "payment_required"

        if block_at and block_at <= now and not row.get("trial_blocked_at") and slug:
            stopped, detail = tenant_action(STACK_ROOT, slug, "stop")
            if not stopped and "no encontrado" not in detail.lower():
                audit_log("public_trial.block_failed", "tenant", slug, "", detail[:1500], actor={"id": 0, "role": "system", "partner_id": 0})
            else:
                blocked_at = now_utc_iso()
                conn.execute(
                    "UPDATE tenant_requests SET status = 'suspended', billing_status = 'payment_required', trial_blocked_at = ? WHERE id = ?",
                    (blocked_at, request_id),
                )
                conn.execute(
                    "UPDATE tenants SET status = 'suspended', billing_status = 'payment_required' WHERE request_id = ?",
                    (request_id,),
                )
                if str(row.get("trial_payment_url") or "").strip() and not row.get("trial_reminder_sent_at"):
                    sent_ok, _ = send_public_trial_payment_link_email(row, str(row.get("trial_payment_url") or ""), reminder=True)
                    if sent_ok:
                        conn.execute("UPDATE tenant_requests SET trial_reminder_sent_at = ? WHERE id = ?", (blocked_at, request_id))
                audit_log("public_trial.blocked", "tenant", slug, "", "Trial agotado sin pago; acceso suspendido.", actor={"id": 0, "role": "system", "partner_id": 0})

        if str(row.get("signup_mode") or "").strip().lower() not in {'public_demo', 'customer_trial_14d', 'customer_trial_24h'} or not purge_at or purge_at > now:
            continue
        if not slug:
            continue
        stripe_subscription_id = str(row.get("stripe_subscription_id") or "").strip()
        if stripe_subscription_id:
            try:
                cancel_subscription_now(stripe_client(load_stripe_billing_config()), stripe_subscription_id)
            except Exception as exc:
                app.logger.warning("No se pudo cancelar la suscripción Stripe de la demo %s antes de purgar: %s", slug, exc)
        deleted, delete_detail = destroy_tenant_completely(STACK_ROOT, slug)
        if not deleted and "no encontrado" not in delete_detail.lower():
            audit_log("public_trial.purge_failed", "tenant", slug, "", delete_detail[:1500], actor={"id": 0, "role": "system", "partner_id": 0})
            continue
        conn.execute(
            "UPDATE tenant_requests SET status = 'purged', provision_status = 'purged', billing_status = 'purged', notes = ? WHERE id = ?",
            (f"Demo purgada tras {CP_PUBLIC_DEMO_RETENTION_DAYS} días bloqueada.", request_id),
        )
        conn.execute("UPDATE tenants SET status = 'deleted', billing_status = 'purged' WHERE request_id = ?", (request_id,))
        if int(row.get("subscription_id") or 0) > 0:
            conn.execute(
                "UPDATE billing_subscriptions SET status = 'purged', purged_at = CURRENT_TIMESTAMP WHERE id = ?",
                (int(row["subscription_id"]),),
            )
        audit_log("public_trial.purged", "tenant", slug, "", f"Demo purgada. {delete_detail[:300]}", actor={"id": 0, "role": "system", "partner_id": 0})
    conn.commit()


def process_legacy_billing_schedule(conn: Any) -> None:
    """Enable self-service checkout on the configured date, never charge automatically."""
    rows = conn.execute(
        """SELECT tr.id,tr.slug,tr.requester_user_id,tr.legacy_billing_starts_at,t.id AS tenant_id
           FROM tenant_requests tr
           INNER JOIN tenants t ON t.request_id=tr.id
           INNER JOIN tenant_account_memberships m ON m.tenant_id=t.id
             AND m.user_id=tr.requester_user_id AND m.membership_role='owner'
           WHERE tr.billing_status='billing_scheduled'
             AND tr.legacy_billing_starts_at IS NOT NULL
             AND tr.legacy_billing_starts_at <= UTC_TIMESTAMP()"""
    ).fetchall()
    for raw in rows:
        row = row_to_dict(raw)
        request_id = int(row["id"])
        conn.execute("UPDATE tenant_requests SET billing_status='payment_required' WHERE id=? AND billing_status='billing_scheduled'", (request_id,))
        conn.execute("UPDATE tenants SET billing_status='payment_required',billing_started_at=COALESCE(billing_started_at,UTC_TIMESTAMP()),next_payment_due_at=NULL WHERE id=?", (int(row["tenant_id"]),))
        audit_log("tenant.legacy_billing_due", "tenant", str(row["slug"]), str(request_id), "Fecha administrativa alcanzada; pago disponible sólo para el propietario, sin cargo automático.", actor={"id": 0, "role": "system", "partner_id": 0})


def process_expired_partner_assisted_setups(conn: Any) -> None:
    """Remove prepared CRMs which were never claimed by their invited owner."""
    expire_pending_invitations(conn)
    rows = conn.execute(
        """SELECT tr.id,tr.slug,ti.id AS invitation_id
           FROM tenant_requests tr
           INNER JOIN tenant_invitations ti ON ti.request_id=tr.id
           WHERE tr.source_type='partner_assisted_setup'
             AND tr.requester_user_id IS NULL
             AND tr.provision_status='provisioned'
             AND ti.invitation_kind='partner_assisted_claim'
             AND ti.status IN ('expired','revoked')"""
    ).fetchall()
    for row in rows:
        request_id = int(row["id"])
        slug = sanitize_slug(str(row["slug"] or ""))
        deleted, detail = destroy_tenant_completely(STACK_ROOT, slug)
        if not deleted and "no encontrado" not in str(detail).lower():
            audit_log("partner.assisted_setup_purge_failed", "tenant", slug, str(request_id), str(detail)[:1500], actor={"id": 0, "role": "system", "partner_id": 0})
            continue
        conn.execute("UPDATE tenant_requests SET status='purged',provision_status='purged',billing_status='purged',notes=? WHERE id=?", ("CRM preparado no reclamado; purgado tras vencimiento o revocación de la invitación.", request_id))
        conn.execute("UPDATE tenants SET status='deleted',billing_status='purged' WHERE request_id=?", (request_id,))
        audit_log("partner.assisted_setup_purged", "tenant", slug, str(request_id), str(detail)[:500], actor={"id": 0, "role": "system", "partner_id": 0})
    conn.commit()


def process_billing_retention_cycle(*, force: bool = False) -> None:
    global RETENTION_LAST_SWEEP_AT
    now_timestamp = time.time()
    if not force and now_timestamp - RETENTION_LAST_SWEEP_AT < CP_STRIPE_RETENTION_SWEEP_SECONDS:
        return
    with RETENTION_SWEEP_LOCK:
        if not force and now_timestamp - RETENTION_LAST_SWEEP_AT < CP_STRIPE_RETENTION_SWEEP_SECONDS:
            return
        RETENTION_LAST_SWEEP_AT = now_timestamp
        conn = db()
        try:
            process_private_courtesy_billing_cycle(conn)
            process_public_trial_lifecycle(conn)
            process_legacy_billing_schedule(conn)
            process_expired_partner_assisted_setups(conn)
            past_due_rows = conn.execute(
                """
                SELECT bs.id AS subscription_id, bs.past_due_at, tr.id AS request_id, tr.slug, tr.partner_id, t.status AS tenant_status
                FROM billing_subscriptions bs
                INNER JOIN tenant_requests tr ON tr.billing_subscription_id = bs.id
                LEFT JOIN tenants t ON t.request_id = tr.id
                WHERE bs.status = 'past_due' AND bs.past_due_at IS NOT NULL
                """
            ).fetchall()
            rows = conn.execute(
                """
                SELECT bs.id AS subscription_id, bs.retention_ends_at, bs.retention_policy, tr.*
                FROM billing_subscriptions bs
                INNER JOIN tenant_requests tr ON tr.billing_subscription_id = bs.id
                WHERE bs.status = 'cancelled' AND bs.purged_at IS NULL AND bs.retention_ends_at IS NOT NULL
                """
            ).fetchall()
            now = utc_now()
            for row in past_due_rows:
                if str(row["tenant_status"] or "").strip().lower() == "suspended":
                    continue
                grace_end = past_due_grace_ends_at(parse_utc_iso(str(row["past_due_at"] or "")))
                if grace_end is None or grace_end > now:
                    continue
                tenant_slug = sanitize_slug(str(row["slug"] or ""))
                stopped, stop_detail = tenant_action(STACK_ROOT, tenant_slug, "stop")
                if not stopped and "no encontrado" not in stop_detail.lower():
                    audit_log(
                        "billing.past_due_suspend_failed",
                        "tenant",
                        tenant_slug,
                        "",
                        stop_detail[:1500],
                        actor={"id": 0, "role": "system", "partner_id": int(row["partner_id"] or 0)},
                    )
                    continue
                conn.execute("UPDATE tenants SET status = 'suspended' WHERE request_id = ?", (int(row["request_id"] or 0),))
                audit_log(
                    "billing.past_due_suspended",
                    "tenant",
                    tenant_slug,
                    "",
                    f"Grace de impago vencida ({CP_STRIPE_PAST_DUE_GRACE_DAYS} días).",
                    actor={"id": 0, "role": "system", "partner_id": int(row["partner_id"] or 0)},
                )
            for row in rows:
                retention_end = parse_utc_iso(str(row["retention_ends_at"] or ""))
                if retention_end is None:
                    continue
                if retention_end <= now:
                    queue_retention_purge(conn, row, int(row["subscription_id"] or 0))
                    continue
                week_type = retention_notification_type(retention_end, now)
                policy_label = "fiscal (90 días)" if str(row["retention_policy"] or "") == "fiscal" else "estándar (30 días)"
                send_billing_notification(
                    conn,
                    row,
                    week_type,
                    f"Recordatorio de recuperación del tenant {row['slug']}",
                    f"El tenant {row['slug']} permanece suspendido bajo retención {policy_label} hasta {row['retention_ends_at']} UTC. Antes de esa fecha solicita la recuperación del servicio para descargar las evidencias que necesites. Tras el vencimiento se programará la purga definitiva de datos operativos.",
                )
            conn.commit()
        finally:
            conn.close()


def cancel_billing_request(conn: Any, request_row: Any) -> None:
    subscription = conn.execute(
        "SELECT * FROM billing_subscriptions WHERE id = ? LIMIT 1",
        (request_row["billing_subscription_id"],),
    ).fetchone()
    if not subscription or str(subscription["stripe_subscription_id"] or "").strip() == "":
        raise StripeBillingError("La solicitud todavía no tiene una suscripción Stripe cancelable.")
    stripe = stripe_client(load_stripe_billing_config())
    cancel_subscription_at_period_end(stripe, str(subscription["stripe_subscription_id"]))
    cancel_at = str(request_row["next_payment_due_at"] or next_payment_iso(14))
    conn.execute(
        "UPDATE billing_subscriptions SET status = 'cancelling', cancel_at = ? WHERE id = ?",
        (cancel_at, subscription["id"]),
    )
    conn.execute("UPDATE tenant_requests SET billing_status = 'cancelling' WHERE id = ?", (request_row["id"],))
    send_billing_notification(
        conn,
        request_row,
        "cancellation_requested",
        "Cancelación programada de tu tenant NEXGestion",
        f"La cancelación del tenant {request_row['slug']} queda programada para el final de su periodo de prueba o facturación. Antes de esa fecha exporta las facturas y evidencias necesarias desde Facturación > Trazabilidad. Cuando Stripe confirme la baja, el tenant se suspenderá y se aplicará una retención de 30 días o 90 días si existe actividad fiscal.",
    )


def queue_paid_tenant_provision(conn: Any, request_row: Any, *, billing_status: str, next_payment_due_at: str) -> int:
    return queue_tenant_provision_job(
        conn,
        request_row,
        billing_status=billing_status,
        next_payment_due_at=next_payment_due_at,
        owner_user_id=0,
        owner_role="system",
        attempt_no=1,
        auto_retry_limit=CP_TENANT_PROVISION_AUTO_RETRIES,
        force=False,
        progress_note="Provision en cola tras validar Checkout.",
    )


@app.post("/partner/requests/<int:request_id>/checkout")
def partner_request_checkout(request_id: int):
    user = require_auth()
    if normalize_role(user["role"]) != "partner":
        abort(403)
    try:
        offer_id = int(str(request.form.get("offer_id") or "0"))
    except ValueError:
        return "Oferta inválida", 400
    conn = db()
    try:
        request_row = conn.execute(
            "SELECT * FROM tenant_requests WHERE id = ? AND partner_id = ? LIMIT 1",
            (request_id, int(user["partner_id"] or 0)),
        ).fetchone()
        offer = conn.execute(
            """
            SELECT bo.*, bs.service_code
            FROM billing_offers bo
            INNER JOIN billing_services bs ON bs.id = bo.billing_service_id
            WHERE bo.id = ? AND bo.status = 'published' AND bo.sales_channel = 'partner' AND bs.service_kind = 'crm_base'
            LIMIT 1
            """,
            (offer_id,),
        ).fetchone()
        if not request_row or not offer:
            return "Solicitud u oferta no encontrada", 404
        if str(request_row["billing_status"] or "pending") not in {"pending", "checkout_pending"}:
            return "La solicitud ya tiene un ciclo de facturación iniciado", 409
        config = load_stripe_billing_config()
        stripe = stripe_client(config)
        partner = conn.execute("SELECT * FROM partners WHERE id = ? LIMIT 1", (int(user["partner_id"] or 0),)).fetchone()
        account = conn.execute("SELECT * FROM billing_accounts WHERE partner_id = ? LIMIT 1", (int(user["partner_id"] or 0),)).fetchone()
        customer_id = str(account["stripe_customer_id"] or "").strip() if account else ""
        if customer_id == "":
            customer = stripe.Customer.create(
                email=str(partner["contact_email"] if partner else user.get("email") or "").strip().lower(),
                name=str(partner["name"] if partner else "Partner").strip(),
                metadata={"control_plane_partner_id": str(user["partner_id"] or 0)},
            )
            customer_id = str(stripe_object_value(customer, "id", "")).strip()
            if customer_id == "":
                raise StripeBillingError("Stripe no devolvió identificador de cliente.")
            if account:
                conn.execute("UPDATE billing_accounts SET stripe_customer_id = ? WHERE id = ?", (customer_id, account["id"]))
            else:
                cursor = conn.execute(
                    "INSERT INTO billing_accounts (account_type, partner_id, contact_email, stripe_customer_id) VALUES ('partner', ?, ?, ?)",
                    (int(user["partner_id"] or 0), str(partner["contact_email"] if partner else user.get("email") or "").strip().lower(), customer_id),
                )
                account = {"id": cursor.lastrowid}
        metadata = {"request_id": str(request_id), "partner_id": str(user["partner_id"] or 0), "offer_id": str(offer_id), "tenant_slug": str(request_row["slug"] or "")}
        session_data = create_subscription_checkout(
            stripe,
            customer_id=customer_id,
            price_id=str(offer["stripe_price_id"]),
            trial_days=int(offer["trial_days"] or config.trial_days),
            success_url=f"{control_plane_public_url()}/billing/checkout/success?request_id={request_id}",
            cancel_url=f"{control_plane_public_url()}/partner?checkout=cancelled",
            metadata=metadata,
        )
        session_id = str(stripe_object_value(session_data, "id", "")).strip()
        checkout_url = str(stripe_object_value(session_data, "url", "")).strip()
        if session_id == "" or checkout_url == "":
            raise StripeBillingError("Stripe no devolvió el Checkout esperado.")
        subscription_cursor = conn.execute(
            "INSERT INTO billing_subscriptions (billing_account_id, stripe_checkout_session_id, status) VALUES (?, ?, 'checkout_pending')",
            (account["id"], session_id),
        )
        conn.execute(
            "UPDATE tenant_requests SET billing_offer_id = ?, billing_account_id = ?, billing_subscription_id = ?, billing_checkout_session_id = ?, billing_status = 'checkout_pending' WHERE id = ?",
            (offer_id, account["id"], subscription_cursor.lastrowid, session_id, request_id),
        )
        conn.commit()
    except StripeBillingError as exc:
        conn.rollback()
        return str(exc), 400
    finally:
        conn.close()
    return redirect(checkout_url)


@app.post("/partner/requests/<int:request_id>/cancel")
def partner_request_cancel(request_id: int):
    user = require_auth()
    if normalize_role(user["role"]) != "partner":
        abort(403)
    conn = db()
    try:
        request_row = conn.execute(
            "SELECT * FROM tenant_requests WHERE id = ? AND partner_id = ? LIMIT 1",
            (request_id, int(user["partner_id"] or 0)),
        ).fetchone()
        if not request_row:
            return "Solicitud no encontrada", 404
        if str(request_row["billing_status"] or "") not in {"trialing", "active", "past_due"}:
            return "La solicitud no tiene una suscripción activa o en prueba que cancelar", 409
        cancel_billing_request(conn, request_row)
        conn.commit()
    except StripeBillingError as exc:
        conn.rollback()
        return str(exc), 400
    finally:
        conn.close()
    audit_log("billing.cancel_requested", "tenant_request", str(request_id), str(request_row["slug"]), "Cancelación solicitada por partner", actor=user)
    set_notice(f"Cancelación programada para {request_row['slug']}.")
    return redirect(url_for("partner_dashboard"))


@app.get("/partner/billing-portal")
def partner_billing_portal():
    user = require_auth()
    if normalize_role(user["role"]) != "partner":
        abort(403)
    conn = db()
    try:
        account = conn.execute("SELECT * FROM billing_accounts WHERE partner_id = ? LIMIT 1", (int(user["partner_id"] or 0),)).fetchone()
        if not account:
            return "Todavía no hay una cuenta de facturación para este partner", 404
        stripe = stripe_client(load_stripe_billing_config())
        portal_url = create_customer_portal_session(
            stripe,
            customer_id=str(account["stripe_customer_id"] or ""),
            return_url=f"{control_plane_public_url()}/partner",
        )
    except StripeBillingError as exc:
        return str(exc), 400
    finally:
        conn.close()
    audit_log("billing.portal.open", "billing_account", str(account["id"]), str(user.get("email") or ""), "Portal Stripe abierto por partner", actor=user)
    return redirect(portal_url)


@app.get("/billing/checkout/success")
def billing_checkout_success():
    return render_template("billing_checkout_success.html", customer_access_url=url_for("customer_access_request")), 200


def integration_request_payload() -> tuple[dict[str, Any] | None, str, str, str]:
    body_raw = request.get_data()
    payload = request.get_json(silent=True)
    if not isinstance(payload, dict):
        return None, "", "", ""
    tenant_slug = sanitize_slug(str(payload.get("tenant_slug") or ""))
    actor_ref = str(payload.get("actor_ref") or "").strip()
    capability = str(payload.get("capability") or "").strip().lower()
    if tenant_slug == "" or not re.fullmatch(r"[1-9][0-9]{0,18}", actor_ref) or capability != "calendar_work":
        return None, "", "", ""
    conn = db()
    try:
        verified = verify_tenant_integration_signature(conn, body_raw, tenant_slug)
    finally:
        conn.close()
    if not verified:
        return None, "", "", ""
    return payload, tenant_slug, actor_ref, capability


@app.post("/api/v1/tenant/integrations/google/start")
def tenant_google_integration_start():
    payload, tenant_slug, actor_ref, capability = integration_request_payload()
    if payload is None:
        return jsonify({"ok": False, "error": "unauthorized"}), 401
    completion_ref = str(payload.get("completion_ref") or "").strip()
    conn = db()
    try:
        return_url = google_integration_return_url(conn, tenant_slug, completion_ref)
        if return_url == "":
            return jsonify({"ok": False, "error": "Solicitud de integración Google no válida."}), 422
        state = secrets.token_urlsafe(32)
        code_verifier = secrets.token_urlsafe(64)
        conn.execute("DELETE FROM google_integration_states WHERE expires_at < UTC_TIMESTAMP() OR used_at IS NOT NULL")
        conn.execute(
            "INSERT INTO google_integration_states (state_token,code_verifier,tenant_slug,actor_ref,capability,completion_ref,return_url,expires_at) VALUES (?,?,?,?,?,?,?,DATE_ADD(UTC_TIMESTAMP(), INTERVAL 10 MINUTE))",
            (state, code_verifier, tenant_slug, actor_ref, capability, completion_ref, return_url),
        )
        conn.commit()
        flow = google_integration_oauth_flow(state, code_verifier)
        authorize_url, _ = flow.authorization_url(access_type="offline", include_granted_scopes="false", prompt="consent")
        return jsonify({"ok": True, "authorize_url": authorize_url})
    except RuntimeError as exc:
        conn.rollback()
        return jsonify({"ok": False, "error": str(exc)}), 503
    finally:
        conn.close()


@app.get("/auth/google/integrations/callback")
def google_integration_callback():
    state = str(request.args.get("state") or "").strip()
    code = str(request.args.get("code") or "").strip()
    oauth_error = str(request.args.get("error") or "").strip()
    if state == "":
        return "La respuesta de Google no es válida.", 400
    conn = db()
    try:
        row = conn.execute("SELECT * FROM google_integration_states WHERE state_token=? AND used_at IS NULL AND expires_at >= UTC_TIMESTAMP() LIMIT 1", (state,)).fetchone()
        if not row:
            return "La solicitud de integración Google ha caducado o ya fue utilizada.", 400
        changed = conn.execute("UPDATE google_integration_states SET used_at=UTC_TIMESTAMP() WHERE state_token=? AND used_at IS NULL", (state,)).rowcount
        if changed != 1:
            conn.rollback()
            return "La solicitud de integración Google ya fue utilizada.", 400
        return_url = str(row["return_url"] or "")
        if oauth_error or code == "":
            conn.commit()
            return redirect(f"{return_url}&status=cancelled")
        grant = verified_google_integration_grant(google_integration_oauth_flow(state, str(row["code_verifier"] or "")), code)
        if not grant:
            conn.commit()
            return redirect(f"{return_url}&status=failed")
        conn.execute("DELETE FROM google_integration_grants WHERE expires_at < UTC_TIMESTAMP() OR redeemed_at IS NOT NULL")
        encrypted_refresh = _encrypt_integration_grant_secret(
            grant["refresh_token"], str(row["tenant_slug"]), str(row["actor_ref"]), str(row["capability"]), str(row["completion_ref"])
        )
        conn.execute(
            "INSERT INTO google_integration_grants (completion_ref,tenant_slug,actor_ref,capability,google_subject,scopes,refresh_token_encrypted,expires_at) VALUES (?,?,?,?,?,?,?,DATE_ADD(UTC_TIMESTAMP(), INTERVAL 2 MINUTE))",
            (str(row["completion_ref"]), str(row["tenant_slug"]), str(row["actor_ref"]), str(row["capability"]), grant["subject"], grant["scopes"], encrypted_refresh),
        )
        conn.commit()
        return redirect(f"{return_url}&status=completed")
    except RuntimeError as exc:
        conn.rollback()
        return str(exc), 503
    finally:
        conn.close()


@app.post("/api/v1/tenant/integrations/google/redeem")
def tenant_google_integration_redeem():
    payload, tenant_slug, actor_ref, capability = integration_request_payload()
    if payload is None:
        return jsonify({"ok": False, "error": "unauthorized"}), 401
    completion_ref = str(payload.get("completion_ref") or "").strip()
    if not re.fullmatch(r"[A-Za-z0-9_-]{32,128}", completion_ref):
        return jsonify({"ok": False, "error": "grant inválido, caducado o ya utilizado"}), 401
    conn = db()
    try:
        row = conn.execute(
            "SELECT * FROM google_integration_grants WHERE completion_ref=? AND tenant_slug=? AND actor_ref=? AND capability=? AND redeemed_at IS NULL AND expires_at >= UTC_TIMESTAMP() LIMIT 1",
            (completion_ref, tenant_slug, actor_ref, capability),
        ).fetchone()
        if not row:
            return jsonify({"ok": False, "error": "grant inválido, caducado o ya utilizado"}), 401
        refresh_token = _decrypt_integration_grant_secret(str(row["refresh_token_encrypted"]), tenant_slug, actor_ref, capability, completion_ref)
        changed = conn.execute("UPDATE google_integration_grants SET redeemed_at=UTC_TIMESTAMP() WHERE completion_ref=? AND redeemed_at IS NULL", (completion_ref,)).rowcount
        if changed != 1:
            conn.rollback()
            return jsonify({"ok": False, "error": "grant ya utilizado"}), 401
        conn.commit()
        return jsonify({"ok": True, "grant": {"provider": "google", "capability": capability, "subject": str(row["google_subject"]), "scopes": str(row["scopes"]), "refresh_token": refresh_token}})
    except RuntimeError:
        conn.rollback()
        return jsonify({"ok": False, "error": "No se pudo canjear el grant de integración."}), 503
    finally:
        conn.close()


@app.post("/api/v1/tenant/google-login/start")
def tenant_google_login_start():
    body_raw = request.get_data()
    if not verify_tenant_api_signature(body_raw):
        return jsonify({"ok": False, "error": "unauthorized"}), 401
    payload = request.get_json(silent=True)
    if not isinstance(payload, dict):
        return jsonify({"ok": False, "error": "payload inválido"}), 400
    tenant_slug = sanitize_slug(str(payload.get("tenant_slug") or ""))
    audience = str(payload.get("audience") or "").strip().lower()
    return_url = str(payload.get("return_url") or "").strip()
    conn = db()
    try:
        if tenant_slug == "" or not valid_google_login_return_url(conn, tenant_slug, audience, return_url):
            return jsonify({"ok": False, "error": "Solicitud Google no válida para el tenant."}), 422
        state = secrets.token_urlsafe(32)
        code_verifier = secrets.token_urlsafe(64)
        conn.execute("DELETE FROM google_login_states WHERE expires_at < UTC_TIMESTAMP() OR used_at IS NOT NULL")
        conn.execute("INSERT INTO google_login_states (state_token,code_verifier,tenant_slug,audience,return_url,expires_at) VALUES (?,?,?,?,?,DATE_ADD(UTC_TIMESTAMP(), INTERVAL 10 MINUTE))", (state, code_verifier, tenant_slug, audience, return_url))
        conn.commit()
        flow = google_oauth_flow(state, code_verifier)
        authorize_url, _ = flow.authorization_url(access_type="online", include_granted_scopes="false", prompt="select_account")
        return jsonify({"ok": True, "authorize_url": authorize_url})
    except RuntimeError as exc:
        conn.rollback()
        return jsonify({"ok": False, "error": str(exc)}), 503
    finally:
        conn.close()


@app.get("/auth/google/callback")
def google_login_callback():
    state = str(request.args.get("state") or "").strip()
    code = str(request.args.get("code") or "").strip()
    if state == "" or code == "":
        return "La respuesta de Google no es válida.", 400
    control_conn = db()
    try:
        control_state = control_conn.execute("SELECT state_token FROM google_control_login_states WHERE state_token = ? LIMIT 1", (state,)).fetchone()
    except Exception:
        control_state = None
    finally:
        control_conn.close()
    if control_state:
        return control_plane_google_callback()
    conn = db()
    try:
        row = conn.execute("SELECT * FROM google_login_states WHERE state_token = ? AND used_at IS NULL AND expires_at >= UTC_TIMESTAMP() LIMIT 1", (state,)).fetchone()
        if not row:
            return "La solicitud Google ha caducado o ya fue utilizada.", 400
        identity = verified_google_identity(google_oauth_flow(state, str(row["code_verifier"] or "")), code)
        if not identity:
            return "Google no confirmó un correo electrónico verificable.", 401
        grant = secrets.token_urlsafe(32)
        conn.execute("UPDATE google_login_states SET used_at = UTC_TIMESTAMP() WHERE state_token = ? AND used_at IS NULL", (state,))
        conn.execute("DELETE FROM google_login_grants WHERE expires_at < UTC_TIMESTAMP() OR redeemed_at IS NOT NULL")
        conn.execute("INSERT INTO google_login_grants (grant_token,tenant_slug,audience,google_subject,email,email_verified,display_name,expires_at) VALUES (?,?,?,?,?,?,?,DATE_ADD(UTC_TIMESTAMP(), INTERVAL 2 MINUTE))", (grant, str(row["tenant_slug"]), str(row["audience"]), identity["sub"], identity["email"], 1, identity["name"]))
        conn.commit()
        separator = "&" if "?" in str(row["return_url"]) else "?"
        return redirect(f"{row['return_url']}{separator}grant={grant}")
    except RuntimeError as exc:
        conn.rollback()
        return str(exc), 503
    except Exception:
        conn.rollback()
        raise
    finally:
        conn.close()


@app.post("/api/v1/tenant/google-login/redeem")
def tenant_google_login_redeem():
    body_raw = request.get_data()
    if not verify_tenant_api_signature(body_raw):
        return jsonify({"ok": False, "error": "unauthorized"}), 401
    payload = request.get_json(silent=True)
    if not isinstance(payload, dict):
        return jsonify({"ok": False, "error": "payload inválido"}), 400
    tenant_slug = sanitize_slug(str(payload.get("tenant_slug") or ""))
    audience = str(payload.get("audience") or "").strip().lower()
    grant = str(payload.get("grant") or "").strip()
    conn = db()
    try:
        row = conn.execute("SELECT * FROM google_login_grants WHERE grant_token = ? AND tenant_slug = ? AND audience = ? AND redeemed_at IS NULL AND expires_at >= UTC_TIMESTAMP() LIMIT 1", (grant, tenant_slug, audience)).fetchone()
        if not row:
            return jsonify({"ok": False, "error": "grant inválido, caducado o ya utilizado"}), 401
        changed = conn.execute("UPDATE google_login_grants SET redeemed_at = UTC_TIMESTAMP() WHERE grant_token = ? AND redeemed_at IS NULL", (grant,)).rowcount
        if changed != 1:
            conn.rollback()
            return jsonify({"ok": False, "error": "grant ya utilizado"}), 401
        bootstrap_email = ""
        if audience == "staff":
            membership = conn.execute(
                """SELECT membership.membership_role, tr.admin_email,
                          control_user.email AS control_email
                   FROM control_plane_external_identities identity_map
                   INNER JOIN tenant_account_memberships membership
                     ON membership.user_id = identity_map.user_id
                    AND membership.membership_role IN ('owner','partner_delegate')
                   INNER JOIN tenants tenant ON tenant.id = membership.tenant_id
                   INNER JOIN users control_user ON control_user.id = membership.user_id AND control_user.is_active=1
                   LEFT JOIN tenant_requests tr ON tr.id = tenant.request_id
                   WHERE identity_map.provider='google' AND identity_map.subject=? AND tenant.slug=?
                   ORDER BY membership.membership_role = 'owner' DESC
                   LIMIT 1""",
                (str(row["google_subject"]), tenant_slug),
            ).fetchone()
            if membership:
                # The owner is bootstrapped with the initial tenant email.  A
                # delegated Partner is bootstrapped with the verified Control
                # Plane identity that was projected by the deployer.
                candidate = (
                    membership["admin_email"]
                    if str(membership["membership_role"] or "") == "owner"
                    else membership["control_email"]
                )
                bootstrap_email = str(candidate or "").strip().lower()
        conn.commit()
        return jsonify({"ok": True, "identity": {"sub": str(row["google_subject"]), "email": str(row["email"]), "email_verified": bool(row["email_verified"]), "name": str(row["display_name"] or "")}, "bootstrap_staff": bootstrap_email != "", "bootstrap_email": bootstrap_email})
    finally:
        conn.close()


@app.post("/api/v1/tenant/modules/acquire")
def acquire_tenant_module():
    body_raw = request.get_data()
    if not verify_tenant_api_signature(body_raw):
        return jsonify({"ok": False, "error": "unauthorized"}), 401
    payload = request.get_json(silent=True)
    if not isinstance(payload, dict):
        return jsonify({"ok": False, "error": "payload inválido"}), 400

    tenant_slug = sanitize_slug(str(payload.get("tenant_slug") or ""))
    module_slug = str(payload.get("module_slug") or "").strip().lower()
    buyer_email = str(payload.get("buyer_email") or "").strip().lower()
    buyer_name = str(payload.get("buyer_name") or "").strip() or buyer_email

    conn = db()
    try:
        module = next((item for item in load_module_catalog(conn) if str(item.get("slug") or "") == module_slug), None)
        if tenant_slug == "" or module is None or "direct" not in module["billing"].get("channels", []):
            return jsonify({"ok": False, "error": "Módulo no disponible para compra directa."}), 404
        if buyer_email == "":
            return jsonify({"ok": False, "error": "Falta el email del comprador."}), 422
        tenant = conn.execute("SELECT id, slug FROM tenants WHERE slug = ? LIMIT 1", (tenant_slug,)).fetchone()
        if not tenant:
            # Compatibilidad con tenants desplegados antes de que el Control
            # Plane registrase todos los provisionamientos. La llamada ya ha
            # sido autenticada por HMAC y ensure_registry_tenant únicamente
            # incorpora tenants que el stack puede descubrir o que proceden
            # de una solicitud existente; nunca acepta un slug arbitrario.
            tenant = ensure_registry_tenant(conn, tenant_slug)
        if not tenant:
            return jsonify({"ok": False, "error": "Tenant no registrado en el Panel."}), 404
        tenant_id = int(tenant["id"])
        existing = conn.execute(
            "SELECT status FROM tenant_module_entitlements WHERE tenant_id = ? AND module_slug = ? LIMIT 1",
            (tenant_id, module_slug),
        ).fetchone()
        if existing and str(existing["status"]) == "active":
            ok, detail = sync_tenant_module_entitlements(
                conn,
                tenant_slug=tenant_slug,
                tenant_id=tenant_id,
                actor={"id": 0, "role": "tenant", "email": buyer_email},
                reason=f"Reconciliación de adquisición directa {module_slug}",
            )
            if not ok:
                return tenant_module_sync_unavailable_response()
            return jsonify({"ok": True, "owned": True, "message": "El módulo ya pertenece a este tenant."})

        billing = module["billing"]
        amount_cents = int(billing.get("amount_cents") or 0)
        snapshot = (
            tenant_id,
            module_slug,
            str(module.get("name") or module_slug),
            str(module.get("version") or "0.0.0"),
            "direct",
            "free_claim" if amount_cents == 0 else "stripe_checkout",
            amount_cents,
            str(billing.get("currency") or "EUR").upper(),
        )
        if amount_cents == 0:
            conn.execute(
                """
                INSERT INTO tenant_module_entitlements (
                    tenant_id, module_slug, module_name, module_version, acquisition_channel,
                    acquisition_source, amount_cents, currency, status
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'active')
                ON DUPLICATE KEY UPDATE status = 'active', updated_at = CURRENT_TIMESTAMP
                """,
                snapshot,
            )
            conn.commit()
            ok, detail = sync_tenant_module_entitlements(
                conn,
                tenant_slug=tenant_slug,
                tenant_id=tenant_id,
                actor={"id": 0, "role": "tenant", "email": buyer_email},
                reason=f"Adquisición gratuita directa {module_slug}",
            )
            if not ok:
                conn.execute(
                    "UPDATE tenant_module_entitlements SET status = 'sync_pending' WHERE tenant_id = ? AND module_slug = ?",
                    (tenant_id, module_slug),
                )
                conn.commit()
                audit_log(
                    "tenant.modules.sync_pending",
                    "tenant",
                    tenant_slug,
                    module_slug,
                    f"Adquisición gratuita pendiente de sincronización: {detail}",
                    actor={"id": 0, "role": "tenant", "email": buyer_email},
                )
                return tenant_module_sync_unavailable_response()
            return jsonify({"ok": True, "owned": True, "message": "Módulo gratuito añadido a tu directorio."})

        owner = conn.execute(
            """
            SELECT owner_user.email,
                   COALESCE(NULLIF(profile.display_name,''), owner_user.email) AS owner_name
            FROM tenant_account_memberships membership
            INNER JOIN users owner_user ON owner_user.id=membership.user_id AND owner_user.is_active=1
            LEFT JOIN control_plane_customer_profiles profile ON profile.user_id=owner_user.id
            WHERE membership.tenant_id=? AND membership.membership_role='owner'
              AND LOWER(owner_user.email)=LOWER(?)
            LIMIT 1
            """,
            (tenant_id, buyer_email),
        ).fetchone()
        if not owner:
            return jsonify({
                "ok": False,
                "error": "Los módulos de pago sólo puede contratarlos el titular desde su Cuenta.",
            }), 403
        owner_data = row_to_dict(owner)

        offer = conn.execute(
            """
            SELECT bo.* FROM billing_offers bo
            INNER JOIN billing_services bs ON bs.id = bo.billing_service_id
            WHERE bs.service_kind = 'module' AND bs.service_code = ?
              AND bo.sales_channel = 'direct' AND bo.status = 'published'
            ORDER BY bo.id DESC LIMIT 1
            """,
            (f"module_{module_slug}",),
        ).fetchone()
        if not offer:
            return jsonify({"ok": False, "error": "Este módulo todavía no tiene una oferta Stripe sincronizada."}), 409

        stripe = stripe_client(load_stripe_billing_config())
        billing_account_id, customer_id = ensure_direct_billing_account(
            conn,
            stripe,
            contact_email=str(owner_data["email"]),
            customer_name=str(owner_data["owner_name"]),
            customer_metadata={"tenant_slug": tenant_slug},
        )
        entitlement = conn.execute(
            """
            INSERT INTO tenant_module_entitlements (
                tenant_id, module_slug, module_name, module_version, acquisition_channel,
                acquisition_source, amount_cents, currency, billing_offer_id, billing_account_id, status
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'checkout_pending')
            ON DUPLICATE KEY UPDATE
                module_name = VALUES(module_name), module_version = VALUES(module_version),
                acquisition_channel = VALUES(acquisition_channel), acquisition_source = VALUES(acquisition_source),
                amount_cents = VALUES(amount_cents), currency = VALUES(currency),
                billing_offer_id = VALUES(billing_offer_id), billing_account_id = VALUES(billing_account_id),
                status = 'checkout_pending', updated_at = CURRENT_TIMESTAMP
            """,
            (*snapshot, int(offer["id"]), billing_account_id),
        )
        entitlement_id = int(entitlement.lastrowid or 0)
        metadata = {
            "tenant_id": str(tenant_id),
            "tenant_slug": tenant_slug,
            "module_slug": module_slug,
            "entitlement_id": str(entitlement_id),
        }
        session_data = create_one_time_checkout(
            stripe,
            customer_id=customer_id,
            price_id=str(offer["stripe_price_id"]),
            success_url=f"{control_plane_public_url()}/billing/checkout/success?module={module_slug}",
            cancel_url=f"{control_plane_public_url()}/billing/checkout/success?cancelled=1",
            metadata=metadata,
        )
        checkout_id = str(stripe_object_value(session_data, "id", "") or "").strip()
        checkout_url = str(stripe_object_value(session_data, "url", "") or "").strip()
        if checkout_id == "" or checkout_url == "":
            raise StripeBillingError("Stripe no devolvió el Checkout esperado.")
        conn.execute(
            "UPDATE tenant_module_entitlements SET stripe_checkout_session_id = ? WHERE tenant_id = ? AND module_slug = ?",
            (checkout_id, tenant_id, module_slug),
        )
        conn.commit()
        return jsonify({"ok": True, "owned": False, "checkout_url": checkout_url})
    except StripeBillingError as exc:
        conn.rollback()
        return jsonify({"ok": False, "error": str(exc)}), 400
    except Exception:
        conn.rollback()
        raise
    finally:
        conn.close()


@app.post("/api/v1/tenant/billing/summary")
def tenant_billing_summary_api():
    body_raw = request.get_data()
    if not verify_tenant_api_signature(body_raw):
        return jsonify({"ok": False, "error": "unauthorized"}), 401
    payload = request.get_json(silent=True)
    if not isinstance(payload, dict):
        return jsonify({"ok": False, "error": "payload inválido"}), 400

    tenant_slug = sanitize_slug(str(payload.get("tenant_slug") or ""))
    if tenant_slug == "":
        return jsonify({"ok": False, "error": "tenant_slug requerido"}), 422

    conn = db()
    try:
        snapshot = tenant_billing_snapshot(conn, tenant_slug)
    finally:
        conn.close()

    if not snapshot["tenant"] and not snapshot["request"] and not snapshot["direct_purchases"] and not snapshot["billing_lines"]:
        return jsonify({"ok": False, "error": "Tenant no registrado en el Panel."}), 404
    return jsonify({"ok": True, "snapshot": snapshot})


@app.post("/api/v1/tenant/billing/access")
def tenant_billing_access_api():
    body_raw = request.get_data()
    if not verify_tenant_api_signature(body_raw):
        return jsonify({"ok": False, "error": "unauthorized"}), 401
    payload = request.get_json(silent=True)
    if not isinstance(payload, dict):
        return jsonify({"ok": False, "error": "payload inválido"}), 400
    tenant_slug = sanitize_slug(str(payload.get("tenant_slug") or ""))
    if tenant_slug == "":
        return jsonify({"ok": False, "error": "tenant_slug requerido"}), 422
    conn = db()
    try:
        row = conn.execute(
            """
            SELECT tr.signup_mode, tr.billing_status AS request_billing_status,
                   tr.trial_ends_at, tr.trial_block_at, tr.trial_payment_url,
                   t.status AS tenant_status, t.billing_status AS tenant_billing_status
            FROM tenant_requests tr
            LEFT JOIN tenants t ON t.request_id = tr.id
            WHERE tr.slug = ?
            ORDER BY tr.id DESC
            LIMIT 1
            """,
            (tenant_slug,),
        ).fetchone()
    finally:
        conn.close()
    if not row:
        return jsonify({"ok": True, "access": {"mode": "allowed", "payment_due": False, "payment_url": ""}})
    signup_mode = str(row["signup_mode"] or "").strip().lower()
    billing_status = str(row["request_billing_status"] or row["tenant_billing_status"] or "").strip().lower()
    tenant_status = str(row["tenant_status"] or "").strip().lower()
    trial_end = parse_utc_iso(str(row["trial_ends_at"] or ""))
    block_at = parse_utc_iso(str(row["trial_block_at"] or ""))
    now = utc_now()
    payment_url = str(row["trial_payment_url"] or "").strip()
    if billing_status in {"purged", "cancelled"} or tenant_status in {"deleted", "purged"}:
        return jsonify({"ok": True, "access": {"mode": "suspended", "payment_due": False, "payment_url": ""}})
    blocked = signup_mode in {"public_demo", "public_tenant"} and block_at is not None and block_at <= now and billing_status != "active"
    payment_due = signup_mode in {"public_demo", "public_tenant"} and trial_end is not None and trial_end <= now and billing_status != "active"
    if blocked or (tenant_status == "suspended" and billing_status != "active"):
        return jsonify({"ok": True, "access": {"mode": "payment_required", "payment_due": True, "payment_url": payment_url}})
    return jsonify({"ok": True, "access": {"mode": "allowed", "payment_due": payment_due, "payment_url": payment_url}})


@app.post("/api/v1/tenant/store/catalog")
def tenant_store_catalog_api():
    body_raw = request.get_data()
    if not verify_tenant_api_signature(body_raw):
        return jsonify({"ok": False, "error": "unauthorized"}), 401
    payload = request.get_json(silent=True)
    if not isinstance(payload, dict):
        return jsonify({"ok": False, "error": "payload inválido"}), 400

    tenant_slug = sanitize_slug(str(payload.get("tenant_slug") or ""))
    if tenant_slug == "":
        return jsonify({"ok": False, "error": "tenant_slug requerido"}), 422

    conn = db()
    try:
        tenant = conn.execute("SELECT id FROM tenants WHERE slug = ? LIMIT 1", (tenant_slug,)).fetchone()
        if not tenant:
            tenant = ensure_registry_tenant(conn, tenant_slug)
        if not tenant:
            return jsonify({"ok": False, "error": "Tenant no registrado en el Panel."}), 404
        owned_rows = conn.execute(
            "SELECT module_slug FROM tenant_module_entitlements WHERE tenant_id = ? AND status = 'active'",
            (int(tenant["id"]),),
        ).fetchall()
        owned_slugs = {str(row["module_slug"] or "").strip().lower() for row in owned_rows}
        modules = [
            item
            for item in load_module_catalog(conn)
            if "direct" in (item.get("billing", {}) or {}).get("channels", [])
        ]
    finally:
        conn.close()

    return jsonify({
        "ok": True,
        "modules": [{**item, "owned": str(item.get("slug") or "").strip().lower() in owned_slugs} for item in modules],
    })


def process_stripe_webhook_event(event_id: str, event_type: str, event_data: Any, config: Any) -> None:
    """Aplica los efectos de negocio de un evento Stripe ya persistido."""
    conn = db()
    try:
        private_checkout_handled = process_private_contract_checkout_event(conn, event_data, event_type)
        if private_checkout_handled:
            pass
        elif event_type == "checkout.session.completed":
            metadata = stripe_object_value(event_data, "metadata", {}) or {}
            module_slug = str(metadata.get("module_slug") or "").strip().lower()
            tenant_id = int(str(metadata.get("tenant_id") or "0"))
            checkout_id = str(stripe_object_value(event_data, "id", "") or "").strip()
            if module_slug and tenant_id > 0 and checkout_id:
                entitlement = conn.execute(
                    "SELECT tme.*, t.slug AS tenant_slug FROM tenant_module_entitlements tme INNER JOIN tenants t ON t.id = tme.tenant_id WHERE tme.tenant_id = ? AND tme.module_slug = ? AND tme.stripe_checkout_session_id = ? LIMIT 1",
                    (tenant_id, module_slug, checkout_id),
                ).fetchone()
                if entitlement:
                    conn.execute(
                        "UPDATE tenant_module_entitlements SET status = 'active', acquired_at = CURRENT_TIMESTAMP WHERE id = ?",
                        (int(entitlement["id"]),),
                    )
                    conn.commit()
                    ok, detail = sync_tenant_module_entitlements(
                        conn,
                        tenant_slug=str(entitlement["tenant_slug"]),
                        tenant_id=tenant_id,
                        actor={"id": 0, "role": "stripe_webhook"},
                        reason=f"Checkout directo completado {module_slug}",
                    )
                    if not ok:
                        raise RuntimeError(f"No se pudo conceder el módulo pagado: {detail}")
                    try_send_customer_access_email(tenant_id=tenant_id)
            else:
                request_id = int(str(metadata.get("request_id") or "0"))
                subscription_id = str(stripe_object_value(event_data, "subscription", "") or "").strip()
                request_row = conn.execute("SELECT * FROM tenant_requests WHERE id = ? LIMIT 1", (request_id,)).fetchone()
                if request_row and subscription_id:
                    offer = conn.execute("SELECT trial_days FROM billing_offers WHERE id = ? LIMIT 1", (request_row["billing_offer_id"],)).fetchone()
                    checkout_mode = str(metadata.get("checkout_mode") or "trial").strip().lower()
                    signup_mode = str(metadata.get("signup_mode") or request_row["signup_mode"] or "manual").strip().lower()
                    is_trial = checkout_mode != "pay_now"
                    trial_ends_at = next_payment_iso(int((offer or {}).get("trial_days") or CP_PUBLIC_ORDER_TRIAL_DAYS)) if is_trial else ""
                    billing_status = "trialing" if is_trial else "active"
                    payment_status = str(stripe_object_value(event_data, "payment_status", "") or "").strip().lower()
                    tenant_before_payment = conn.execute(
                        "SELECT status,slug FROM tenants WHERE request_id=? LIMIT 1",
                        (request_id,),
                    ).fetchone()
                    reactivate_tenant = False
                    if (
                        not is_trial
                        and payment_status in {"paid", "no_payment_required"}
                        and tenant_before_payment
                        and str(tenant_before_payment["status"] or "").strip().lower() == "suspended"
                    ):
                        tenant_slug = sanitize_slug(str(tenant_before_payment["slug"] or request_row["slug"] or ""))
                        started, start_detail = tenant_action(STACK_ROOT, tenant_slug, "start")
                        reactivate_tenant = started or "no encontrado" in start_detail.lower()
                        if not reactivate_tenant:
                            audit_log(
                                "billing.checkout_reactivation_failed",
                                "tenant",
                                tenant_slug,
                                "",
                                start_detail[:1500],
                                actor={"id": 0, "role": "system", "partner_id": int(request_row["partner_id"] or 0)},
                            )
                    conn.execute(
                        "UPDATE billing_subscriptions SET stripe_subscription_id = ?, status = ?, trial_ends_at = ? WHERE stripe_checkout_session_id = ?",
                        (subscription_id, billing_status, trial_ends_at or None, checkout_id),
                    )
                    subscription_row = conn.execute("SELECT id FROM billing_subscriptions WHERE stripe_subscription_id = ? LIMIT 1", (subscription_id,)).fetchone()
                    conn.execute(
                        """
                        UPDATE tenant_requests
                        SET billing_subscription_id = ?, signup_mode = ?, billing_status = ?,
                            status = CASE WHEN ? = 'active' THEN 'approved' ELSE status END,
                            next_payment_due_at = ?, trial_ends_at = ?,
                            trial_block_at = ?, trial_purge_at = ?, trial_payment_url = NULL
                        WHERE id = ?
                        """,
                        (
                            subscription_row["id"] if subscription_row else None,
                            signup_mode,
                            billing_status,
                            billing_status,
                            trial_ends_at or next_payment_iso(30),
                            trial_ends_at or None,
                            next_payment_iso(int((offer or {}).get("trial_days") or CP_PUBLIC_ORDER_TRIAL_DAYS) + CP_PUBLIC_TRIAL_BLOCK_DELAY_DAYS) if is_trial and signup_mode in {"public_demo", "public_tenant"} else None,
                            next_payment_iso(int((offer or {}).get("trial_days") or CP_PUBLIC_ORDER_TRIAL_DAYS) + CP_PUBLIC_TRIAL_BLOCK_DELAY_DAYS + CP_PUBLIC_DEMO_RETENTION_DAYS) if is_trial and signup_mode == "public_demo" else None,
                            request_id,
                        ),
                    )
                    conn.execute(
                        """
                        UPDATE tenant_request_billing_lines
                        SET status = CASE WHEN ? = 'active' OR list_amount_cents = 0 THEN 'active' ELSE 'trial' END
                        WHERE tenant_request_id = ? AND status = 'selected'
                        """,
                        (billing_status, request_id),
                    )
                    conn.execute(
                        """
                        UPDATE tenants
                        SET billing_status = ?,
                            status = CASE WHEN ? THEN 'active' ELSE status END,
                            billing_started_at = COALESCE(billing_started_at, ?),
                            next_payment_due_at = ?
                        WHERE request_id = ?
                        """,
                        (billing_status, 1 if reactivate_tenant else 0, now_utc_iso(), trial_ends_at or next_payment_iso(30), request_id),
                    )
                    if is_trial or payment_status in {"paid", "no_payment_required"}:
                        queue_paid_tenant_provision(conn, request_row, billing_status=billing_status, next_payment_due_at=trial_ends_at or next_payment_iso(30))
                    try_send_customer_access_email(request_id=request_id)
        elif event_type == "customer.subscription.trial_will_end":
            subscription_id = str(stripe_object_value(event_data, "id", "") or "").strip()
            request_row = conn.execute(
                "SELECT * FROM tenant_requests WHERE billing_subscription_id = (SELECT id FROM billing_subscriptions WHERE stripe_subscription_id = ? LIMIT 1) LIMIT 1",
                (subscription_id,),
            ).fetchone() if subscription_id else None
            if request_row and str(request_row["signup_mode"] or "").strip().lower() in {"public_demo", "public_tenant"} and not request_row["trial_reminder_sent_at"]:
                recipient = str(request_row["admin_email"] or request_row["notify_email_to"] or "").strip().lower()
                if recipient:
                    smtp_send_from_tools(
                        recipient,
                        "Tu prueba de NEXGestion termina pronto",
                        f"Tu prueba del tenant {request_row['slug']} termina en aproximadamente {CP_PUBLIC_TRIAL_REMINDER_DAYS} días. Te enviaremos el enlace de pago al finalizar para que conserves el mismo CRM.",
                    )
                conn.execute("UPDATE tenant_requests SET trial_reminder_sent_at = ? WHERE id = ?", (now_utc_iso(), request_row["id"]))
        elif event_type == "invoice.finalized":
            subscription_id = str(stripe_object_value(event_data, "subscription", "") or "").strip()
            invoice_id = str(stripe_object_value(event_data, "id", "") or "").strip()
            payment_url = str(
                stripe_object_value(event_data, "hosted_invoice_url", "")
                or stripe_object_value(event_data, "invoice_pdf", "")
                or ""
            ).strip()
            request_row = conn.execute(
                "SELECT * FROM tenant_requests WHERE billing_subscription_id = (SELECT id FROM billing_subscriptions WHERE stripe_subscription_id = ? LIMIT 1) LIMIT 1",
                (subscription_id,),
            ).fetchone() if subscription_id else None
            if request_row and payment_url and str(request_row["signup_mode"] or "").strip().lower() in {"public_demo", "public_tenant"}:
                conn.execute(
                    "UPDATE tenant_requests SET trial_payment_url = ?, trial_payment_invoice_id = ? WHERE id = ?",
                    (payment_url, invoice_id or None, request_row["id"]),
                )
                if not request_row["trial_payment_link_sent_at"]:
                    sent_ok, _ = send_public_trial_payment_link_email(request_row, payment_url)
                    if sent_ok:
                        conn.execute("UPDATE tenant_requests SET trial_payment_link_sent_at = ? WHERE id = ?", (now_utc_iso(), request_row["id"]))
        elif event_type == "invoice.created":
            subscription_id = str(stripe_object_value(event_data, "subscription", "") or "").strip()
            invoice_id = str(stripe_object_value(event_data, "id", "") or "").strip()
            invoice_status = str(stripe_object_value(event_data, "status", "") or "").strip().lower()
            billing_reason = str(stripe_object_value(event_data, "billing_reason", "") or "").strip().lower()
            request_row = conn.execute(
                "SELECT * FROM tenant_requests WHERE billing_subscription_id = (SELECT id FROM billing_subscriptions WHERE stripe_subscription_id = ? LIMIT 1) LIMIT 1",
                (subscription_id,),
            ).fetchone() if subscription_id else None
            if request_row and invoice_id and should_attach_trial_module_items(invoice_status, billing_reason):
                subscription = conn.execute(
                    "SELECT bs.*, ba.stripe_customer_id FROM billing_subscriptions bs INNER JOIN billing_accounts ba ON ba.id = bs.billing_account_id WHERE bs.stripe_subscription_id = ? LIMIT 1",
                    (subscription_id,),
                ).fetchone()
                lines = conn.execute(
                    """
                    SELECT * FROM tenant_request_billing_lines
                    WHERE tenant_request_id = ? AND line_kind = 'module' AND status = 'trial'
                      AND list_amount_cents > 0 AND stripe_price_id IS NOT NULL AND stripe_price_id <> ''
                    ORDER BY id ASC
                    """,
                    (request_row["id"],),
                ).fetchall()
                if subscription and lines:
                    stripe = stripe_client(config)
                    customer_id = str(subscription["stripe_customer_id"] or "").strip()
                    if not customer_id:
                        raise StripeBillingError("No se encontró el cliente Stripe del contrato partner.")
                    for line in lines:
                        line_id = int(line["id"])
                        add_invoice_item_from_price(
                            stripe,
                            customer_id=customer_id,
                            invoice_id=invoice_id,
                            price_id=str(line["stripe_price_id"]),
                            metadata={"request_id": str(request_row["id"]), "contract_line_id": str(line_id), "kind": "partner_module"},
                            idempotency_key=f"cp-webhook-{event_id}-invoice-{invoice_id}-line-{line_id}",
                        )
                        discount = int(line["discount_amount_cents"] or 0)
                        if discount:
                            add_invoice_discount_item(
                                stripe,
                                customer_id=customer_id,
                                invoice_id=invoice_id,
                                amount_cents=discount,
                                currency=str(line["currency"] or config.currency),
                                description=f"Descuento partner · {line['label']}",
                                metadata={"request_id": str(request_row["id"]), "contract_line_id": str(line_id), "kind": "partner_module_discount"},
                                idempotency_key=f"cp-webhook-{event_id}-invoice-{invoice_id}-line-{line_id}-discount",
                            )
                        conn.execute(
                            "UPDATE tenant_request_billing_lines SET status = 'invoice_pending', stripe_invoice_id = ? WHERE id = ? AND status = 'trial'",
                            (invoice_id, line_id),
                        )
        elif event_type in {"invoice.paid", "invoice.payment_failed"}:
            subscription_id = str(stripe_object_value(event_data, "subscription", "") or "").strip()
            invoice_id = str(stripe_object_value(event_data, "id", "") or "").strip()
            billing_status = "active" if event_type == "invoice.paid" else "past_due"
            next_payment_due_at = billing_cycle_end_iso_from_event(event_data)
            process_private_contract_invoice_event(conn, event_data, event_type)
            conn.execute(
                "UPDATE billing_subscriptions SET status = ?, past_due_at = CASE WHEN ? = 'past_due' THEN COALESCE(past_due_at, CURRENT_TIMESTAMP) ELSE NULL END WHERE stripe_subscription_id = ?",
                (billing_status, billing_status, subscription_id),
            )
            request_row = conn.execute("SELECT * FROM tenant_requests WHERE billing_subscription_id = (SELECT id FROM billing_subscriptions WHERE stripe_subscription_id = ? LIMIT 1) LIMIT 1", (subscription_id,)).fetchone()
            if request_row:
                tenant_row = conn.execute("SELECT status, slug FROM tenants WHERE request_id = ? LIMIT 1", (request_row["id"],)).fetchone()
                should_restart_tenant = (
                    event_type == "invoice.paid"
                    and str(request_row["billing_status"] or "").strip().lower() in {"past_due", "payment_required"}
                    and tenant_row
                    and str(tenant_row["status"] or "").strip().lower() == "suspended"
                )
                tenant_status = str((tenant_row or {}).get("status") or "").strip().lower()
                if should_restart_tenant:
                    tenant_slug = sanitize_slug(str((tenant_row or {}).get("slug") or request_row["slug"] or ""))
                    started, start_detail = tenant_action(STACK_ROOT, tenant_slug, "start")
                    if started or "no encontrado" in start_detail.lower():
                        tenant_status = "active"
                    else:
                        audit_log(
                            "billing.past_due_reactivation_failed",
                            "tenant",
                            tenant_slug,
                            "",
                            start_detail[:1500],
                            actor={"id": 0, "role": "system", "partner_id": int(request_row["partner_id"] or 0)},
                        )
                target_tenant_status = tenant_status or "active"
                if event_type == "invoice.paid":
                    target_tenant_status = "active" if should_restart_tenant or tenant_status != "suspended" else "suspended"
                conn.execute(
                    "UPDATE tenant_requests SET billing_status = ?, next_payment_due_at = COALESCE(?, next_payment_due_at) WHERE id = ?",
                    (billing_status, next_payment_due_at or None, request_row["id"]),
                )
                conn.execute(
                    "UPDATE tenants SET billing_status = ?, status = ?, next_payment_due_at = COALESCE(?, next_payment_due_at) WHERE request_id = ?",
                    (
                        billing_status,
                        target_tenant_status,
                        next_payment_due_at or None,
                        request_row["id"],
                    ),
                )
                if event_type == "invoice.paid" and invoice_id:
                    conn.execute(
                        "UPDATE tenant_request_billing_lines SET status = 'active', charged_at = CURRENT_TIMESTAMP WHERE tenant_request_id = ? AND stripe_invoice_id = ? AND status = 'invoice_pending'",
                        (request_row["id"], invoice_id),
                    )
        elif event_type == "customer.subscription.updated":
            subscription_id = str(stripe_object_value(event_data, "id", "") or "").strip()
            billing_status = internal_billing_status_from_subscription_update(event_data)
            next_payment_due_at = billing_cycle_end_iso_from_event(event_data)
            private_contract = conn.execute(
                "SELECT id FROM tenant_private_billing_contracts WHERE stripe_subscription_id = ? OR billing_subscription_id = (SELECT id FROM billing_subscriptions WHERE stripe_subscription_id = ? LIMIT 1) LIMIT 1",
                (subscription_id, subscription_id),
            ).fetchone()
            if private_contract:
                conn.execute("UPDATE tenant_private_billing_contracts SET status = ? WHERE id = ? AND status = 'active'", (billing_status, int(private_contract["id"])))
            conn.execute(
                "UPDATE billing_subscriptions SET status = ?, cancel_at = CASE WHEN ? = 'cancelling' THEN COALESCE(?, cancel_at) ELSE NULL END WHERE stripe_subscription_id = ?",
                (billing_status, billing_status, next_payment_due_at or None, subscription_id),
            )
            conn.execute(
                "UPDATE tenant_requests SET billing_status = ?, next_payment_due_at = COALESCE(?, next_payment_due_at) WHERE billing_subscription_id = (SELECT id FROM billing_subscriptions WHERE stripe_subscription_id = ? LIMIT 1)",
                (billing_status, next_payment_due_at or None, subscription_id),
            )
            conn.execute(
                "UPDATE tenants SET billing_status = ?, next_payment_due_at = COALESCE(?, next_payment_due_at) WHERE request_id = (SELECT id FROM tenant_requests WHERE billing_subscription_id = (SELECT id FROM billing_subscriptions WHERE stripe_subscription_id = ? LIMIT 1) LIMIT 1)",
                (billing_status, next_payment_due_at or None, subscription_id),
            )
        elif event_type == "customer.subscription.deleted":
            subscription_id = str(stripe_object_value(event_data, "id", "") or "").strip()
            private_contract = conn.execute(
                "SELECT id FROM tenant_private_billing_contracts WHERE stripe_subscription_id = ? OR billing_subscription_id = (SELECT id FROM billing_subscriptions WHERE stripe_subscription_id = ? LIMIT 1) LIMIT 1",
                (subscription_id, subscription_id),
            ).fetchone()
            if private_contract:
                conn.execute("UPDATE tenant_private_billing_contracts SET status = 'cancelled' WHERE id = ?", (int(private_contract["id"]),))
            request_row = conn.execute("SELECT * FROM tenant_requests WHERE billing_subscription_id = (SELECT id FROM billing_subscriptions WHERE stripe_subscription_id = ? LIMIT 1) LIMIT 1", (subscription_id,)).fetchone()
            tenant_slug = sanitize_slug(str((request_row or {}).get("slug") or ""))
            has_fiscal_activity, fiscal_detail = tenant_fiscal_activity_state(STACK_ROOT, tenant_slug) if tenant_slug else (True, "No se pudo identificar el tenant; se aplicará retención fiscal por seguridad.")
            retention_policy, retention_days = retention_policy_for_fiscal_activity(has_fiscal_activity)
            retention_ends_at = next_payment_iso(retention_days)
            conn.execute(
                "UPDATE billing_subscriptions SET status = 'cancelled', cancelled_at = CURRENT_TIMESTAMP, retention_ends_at = ?, retention_policy = ?, fiscal_activity_detected = ? WHERE stripe_subscription_id = ?",
                (retention_ends_at, retention_policy, 1 if has_fiscal_activity else 0, subscription_id),
            )
            if request_row:
                conn.execute("UPDATE tenant_requests SET billing_status = 'cancelled' WHERE id = ?", (request_row["id"],))
                conn.execute("UPDATE tenants SET billing_status = 'cancelled', status = 'suspended' WHERE request_id = ?", (request_row["id"],))
                conn.execute(
                    "UPDATE tenant_request_billing_lines SET status = 'cancelled' WHERE tenant_request_id = ? AND status IN ('selected', 'trial', 'invoice_pending')",
                    (request_row["id"],),
                )
                send_billing_notification(
                    conn,
                    request_row,
                    "retention_started",
                    "Tenant NEXGestion suspendido y en retención",
                    f"El tenant {request_row['slug']} ha sido suspendido. Se ha aplicado retención {'fiscal de 90 días' if retention_policy == 'fiscal' else 'estándar de 30 días'} hasta {retention_ends_at} UTC. Recibirás un recordatorio semanal. Antes del vencimiento solicita recuperación del servicio para descargar las evidencias necesarias. Detalle de clasificación: {fiscal_detail}",
                )
                stopped, stop_detail = tenant_action(STACK_ROOT, tenant_slug, "stop")
                if not stopped and "no encontrado" not in stop_detail.lower():
                    audit_log("billing.retention_suspend_failed", "tenant", tenant_slug, "", stop_detail[:1500], actor={"id": 0, "role": "system", "partner_id": int(request_row["partner_id"] or 0)})
        conn.execute("UPDATE billing_webhook_events SET processing_status = 'processed', processed_at = CURRENT_TIMESTAMP WHERE stripe_event_id = ?", (event_id,))
        conn.commit()
    finally:
        conn.close()


def queue_stripe_webhook_event(conn: Any, *, event_id: str, event_type: str, attempt_no: int = 1) -> int:
    return queue_background_job(
        conn,
        owner_user_id=0,
        owner_role="system",
        partner_id=0,
        request_id=0,
        job_type="stripe_webhook",
        target_slug="",
        target_label=event_type,
        payload={"stripe_event_id": event_id, "event_type": event_type, "attempt_no": max(1, attempt_no)},
    )


def requeue_failed_stripe_webhook_event(event_id: str) -> tuple[bool, str]:
    """Reencola un fallo Stripe bajo intervención operativa explícita."""
    normalized_id = str(event_id or "").strip()
    if not normalized_id:
        return False, "Falta stripe_event_id."
    conn = db()
    try:
        event = conn.execute(
            "SELECT event_type, processing_status FROM billing_webhook_events WHERE stripe_event_id = ? LIMIT 1",
            (normalized_id,),
        ).fetchone()
        if not event:
            return False, "Evento Stripe no encontrado."
        if str(event["processing_status"] or "").lower() != "failed":
            return False, "Solo se pueden reencolar eventos Stripe en estado failed."
        active = conn.execute(
            "SELECT id FROM background_jobs WHERE job_type = 'stripe_webhook' AND status IN ('queued', 'running') AND payload_json LIKE ? LIMIT 1",
            (f'%"stripe_event_id":"{normalized_id}"%',),
        ).fetchone()
        if active:
            return False, "El evento ya tiene un job Stripe activo."
        queue_stripe_webhook_event(conn, event_id=normalized_id, event_type=str(event["event_type"] or ""))
        conn.execute(
            "UPDATE billing_webhook_events SET processing_status = 'received', error_detail = NULL WHERE stripe_event_id = ?",
            (normalized_id,),
        )
        conn.commit()
    except Exception as exc:
        conn.rollback()
        return False, str(exc)
    finally:
        conn.close()
    audit_log("stripe.webhook_requeued", "billing_webhook_event", normalized_id, "", "Reencolado manual", actor={"id": 0, "role": "system", "partner_id": 0})
    return True, "Evento Stripe reencolado."


@app.post("/stripe/webhook")
def stripe_webhook():
    config = load_stripe_billing_config()
    try:
        stripe = stripe_client(config)
        event = construct_webhook_event(stripe, request.get_data(), request.headers.get("Stripe-Signature", ""), config.webhook_secret)
    except Exception as exc:
        return str(exc), 400
    event_id = str(stripe_object_value(event, "id", "")).strip()
    event_type = str(stripe_object_value(event, "type", "")).strip()
    if event_id == "" or event_type == "":
        return "Evento Stripe incompleto", 400
    payload_json = json.dumps(event.to_dict_recursive() if hasattr(event, "to_dict_recursive") else event, ensure_ascii=True, default=str)
    conn = db()
    try:
        existing = conn.execute("SELECT processing_status FROM billing_webhook_events WHERE stripe_event_id = ? LIMIT 1", (event_id,)).fetchone()
        if existing:
            return "ok", 200
        conn.execute(
            "INSERT INTO billing_webhook_events (stripe_event_id, event_type, payload_json, processing_status) VALUES (?, ?, ?, 'received')",
            (event_id, event_type, payload_json),
        )
        queue_stripe_webhook_event(conn, event_id=event_id, event_type=event_type)
        conn.commit()
    except Exception:
        conn.rollback()
        raise
    finally:
        conn.close()
    return "ok", 200


@app.post("/admin/billing/partner-discounts")
def create_partner_discount_rule():
    user = require_admin_access()
    tier = normalize_partner_tier(request.form.get("partner_tier", ""))
    applies_to = str(request.form.get("applies_to") or "").strip().lower()
    discount_type = str(request.form.get("discount_type") or "percent").strip().lower()
    try:
        value = float(str(request.form.get("discount_value") or "").replace(",", "."))
        min_raw = str(request.form.get("min_amount_cents") or "").strip()
        max_raw = str(request.form.get("max_amount_cents") or "").strip()
        min_amount = int(min_raw) if min_raw else None
        max_amount = int(max_raw) if max_raw else None
    except ValueError:
        return "Los importes de la regla deben ser numéricos.", 400
    if applies_to not in {"crm_base", "module"}:
        return "El ámbito de descuento no es válido.", 400
    if discount_type not in {"percent", "fixed_cents"} or value <= 0:
        return "Indica un descuento porcentual o en céntimos mayor que cero.", 400
    if discount_type == "percent" and value > 100:
        return "El porcentaje no puede superar 100.", 400
    if min_amount is not None and min_amount < 0 or max_amount is not None and max_amount < 0:
        return "Los límites del tramo no pueden ser negativos.", 400
    if min_amount is not None and max_amount is not None and min_amount > max_amount:
        return "El mínimo del tramo no puede superar el máximo.", 400
    conn = db()
    try:
        conn.execute(
            """
            INSERT INTO partner_discount_rules (partner_tier, applies_to, min_amount_cents, max_amount_cents, discount_type, discount_value)
            VALUES (?, ?, ?, ?, ?, ?)
            """,
            (tier, applies_to, min_amount, max_amount, discount_type, value),
        )
        conn.commit()
    finally:
        conn.close()
    audit_log("billing.partner_discount_rule_create", "partner_discount_rule", "", f"{tier}/{applies_to}", f"{discount_type}={value}", actor=user)
    set_notice("Regla de descuento partner creada. Solo afectará a nuevos contratos.")
    return redirect(url_for("admin_dashboard", tab="billing", billing_view="discounts"))


@app.post("/admin/billing/partner-discounts/<int:rule_id>/archive")
def archive_partner_discount_rule(rule_id: int):
    user = require_admin_access()
    conn = db()
    try:
        conn.execute("UPDATE partner_discount_rules SET status = 'archived', archived_at = CURRENT_TIMESTAMP WHERE id = ?", (rule_id,))
        conn.commit()
    finally:
        conn.close()
    audit_log("billing.partner_discount_rule_archive", "partner_discount_rule", str(rule_id), "", "Regla archivada", actor=user)
    set_notice("Regla archivada. Los contratos existentes mantienen su descuento congelado.")
    return redirect(url_for("admin_dashboard", tab="billing", billing_view="discounts"))


@app.post("/admin/billing/offers")
def create_billing_offer():
    user = require_admin_access()
    try:
        service_code = normalize_billing_code(request.form.get("service_code", ""), "Código de servicio")
        offer_code = normalize_billing_code(request.form.get("offer_code", ""), "Código de oferta")
        service_kind = normalize_billing_service_kind(request.form.get("service_kind", "crm_base"))
        sales_channel = normalize_billing_channel(request.form.get("sales_channel", "partner"))
        service_name = str(request.form.get("service_name", "")).strip()
        offer_name = str(request.form.get("offer_name", "")).strip()
        amount_cents = int(str(request.form.get("amount_cents", "")).strip())
    except ValueError as exc:
        return str(exc), 400
    if service_name == "" or offer_name == "":
        return "Nombre de servicio y oferta son obligatorios.", 400

    config = load_stripe_billing_config()
    conn = db()
    try:
        existing_offer = conn.execute("SELECT id FROM billing_offers WHERE offer_code = ? LIMIT 1", (offer_code,)).fetchone()
        if existing_offer:
            return "Ya existe una oferta con ese código.", 409
        service = conn.execute("SELECT * FROM billing_services WHERE service_code = ? LIMIT 1", (service_code,)).fetchone()
        if service and str(service["service_kind"]) != service_kind:
            return "El servicio ya existe con otro tipo.", 409
        stripe = stripe_client(config)
        stripe_product_id = str(service["stripe_product_id"] or "").strip() if service else ""
        if stripe_product_id == "":
            stripe_product_id = create_stripe_product(stripe, service_code=service_code, service_name=service_name, service_kind=service_kind)
            if service:
                conn.execute("UPDATE billing_services SET stripe_product_id = ? WHERE id = ?", (stripe_product_id, service["id"]))
            else:
                cursor = conn.execute(
                    "INSERT INTO billing_services (service_code, name, service_kind, stripe_product_id) VALUES (?, ?, ?, ?)",
                    (service_code, service_name, service_kind, stripe_product_id),
                )
                service = {"id": cursor.lastrowid}
        stripe_price_id = create_monthly_stripe_price(stripe, product_id=stripe_product_id, offer_code=offer_code, amount_cents=amount_cents, currency=config.currency)
        conn.execute(
            """
            INSERT INTO billing_offers (billing_service_id, offer_code, name, sales_channel, currency, amount_cents, billing_interval, trial_days, stripe_price_id, status, created_by_user_id)
            VALUES (?, ?, ?, ?, ?, ?, 'month', ?, ?, 'published', ?)
            """,
            (service["id"], offer_code, offer_name, sales_channel, config.currency, amount_cents, config.trial_days, stripe_price_id, user["id"]),
        )
        conn.commit()
    except StripeBillingError as exc:
        conn.rollback()
        return str(exc), 400
    except Exception:
        conn.rollback()
        raise
    finally:
        conn.close()
    audit_log("billing.offer.publish", "billing_offer", offer_code, offer_name, f"stripe_price={stripe_price_id}", actor=user)
    set_notice(f"Oferta {offer_name} publicada en Stripe.")
    return redirect(url_for("admin_dashboard", tab="billing", billing_view="offers"))


@app.post("/admin/billing/modules/sync")
def sync_module_billing_catalog():
    user = require_admin_access()
    config = load_stripe_billing_config()
    conn = db()
    created = 0
    skipped = 0
    try:
        stripe = stripe_client(config)
        for module in load_module_catalog(conn):
            billing = module["billing"]
            amount_cents = int(billing.get("amount_cents") or 0)
            if amount_cents <= 0:
                skipped += 1
                continue
            service_code = f"module_{module['slug']}"
            service = conn.execute("SELECT * FROM billing_services WHERE service_code = ? LIMIT 1", (service_code,)).fetchone()
            product_id = str(service["stripe_product_id"] or "").strip() if service else ""
            if not product_id:
                product_id = create_stripe_product(stripe, service_code=service_code, service_name=str(module["name"]), service_kind="module")
                if service:
                    conn.execute("UPDATE billing_services SET stripe_product_id = ?, name = ? WHERE id = ?", (product_id, module["name"], service["id"]))
                else:
                    cursor = conn.execute("INSERT INTO billing_services (service_code, name, service_kind, stripe_product_id) VALUES (?, ?, 'module', ?)", (service_code, module["name"], product_id))
                    service = {"id": cursor.lastrowid}
            for channel in billing.get("channels", []):
                offer_code = module_offer_code(module, channel)
                if conn.execute("SELECT id FROM billing_offers WHERE offer_code = ? LIMIT 1", (offer_code,)).fetchone():
                    skipped += 1
                    continue
                if billing.get("billing_type") == "monthly":
                    price_id = create_monthly_stripe_price(stripe, product_id=product_id, offer_code=offer_code, amount_cents=amount_cents, currency=str(billing["currency"]).lower())
                    interval, trial_days = "month", config.trial_days
                else:
                    price_id = create_one_time_stripe_price(stripe, product_id=product_id, offer_code=offer_code, amount_cents=amount_cents, currency=str(billing["currency"]).lower())
                    interval, trial_days = "one_time", 0
                conn.execute(
                    """INSERT INTO billing_offers (billing_service_id, offer_code, name, sales_channel, currency, amount_cents, billing_interval, trial_days, stripe_price_id, status, created_by_user_id)
                       VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'published', ?)""",
                    (service["id"], offer_code, f"{module['name']} · {channel}", channel, str(billing["currency"]).lower(), amount_cents, interval, trial_days, price_id, user["id"]),
                )
                created += 1
        conn.commit()
    except StripeBillingError as exc:
        conn.rollback()
        return str(exc), 400
    except Exception as exc:
        conn.rollback()
        app.logger.exception("Error sincronizando el catálogo comercial de módulos")
        detail = str(exc).strip() or exc.__class__.__name__
        return f"No se pudo sincronizar el catálogo de módulos: {detail}", 400
    finally:
        conn.close()
    audit_log("billing.modules.sync", "module_catalog", "build", "catálogo módulos", f"created={created} skipped={skipped}", actor=user)
    set_notice(f"Catálogo de módulos sincronizado: {created} ofertas nuevas, {skipped} omitidas.")
    return redirect(url_for("admin_dashboard", tab="billing", billing_view="catalog"))


@app.post("/admin/billing/modules/<module_slug>")
def update_official_module_catalog_entry(module_slug: str):
    user = require_admin_access()
    slug = sanitize_slug(module_slug)
    if slug == "":
        return "Módulo inválido.", 400
    sale_enabled = str(request.form.get("sale_enabled") or "").strip().lower() in {"1", "true", "on", "yes", "si", "sí"}
    billing_type = normalize_catalog_billing_type(request.form.get("billing_type", "one_time"))
    currency = str(request.form.get("currency") or "EUR").strip().upper() or "EUR"
    channels = normalize_catalog_channels(request.form.getlist("sales_channels"))
    try:
        amount_cents = int(str(request.form.get("amount_cents") or "0").strip() or "0")
    except ValueError:
        return "El importe debe ser un entero en céntimos.", 400
    if amount_cents < 0:
        return "El importe no puede ser negativo.", 400
    conn = db()
    try:
        sync_official_module_catalog(conn)
        row = conn.execute(
            "SELECT module_slug FROM official_module_catalog WHERE module_slug = ? AND build_visible = 1 LIMIT 1",
            (slug,),
        ).fetchone()
        if not row:
            return "Módulo oficial no encontrado en la build actual.", 404
        conn.execute(
            """
            UPDATE official_module_catalog
            SET sale_enabled = ?, billing_type = ?, amount_cents = ?, currency = ?, sales_channels = ?
            WHERE module_slug = ?
            """,
            (1 if sale_enabled else 0, billing_type, amount_cents, currency, ",".join(channels), slug),
        )
        conn.commit()
    finally:
        conn.close()
    audit_log(
        "billing.module_catalog.update",
        "official_module_catalog",
        slug,
        slug,
        f"sale_enabled={int(sale_enabled)} billing_type={billing_type} amount_cents={amount_cents} currency={currency} channels={','.join(channels)}",
        actor=user,
    )
    set_notice(f"Configuración comercial actualizada para {slug}.")
    return redirect(url_for("admin_dashboard", tab="billing", billing_view="catalog"))


@app.post("/admin/billing/offers/<int:offer_id>/archive")
def archive_billing_offer(offer_id: int):
    user = require_admin_access()
    conn = db()
    try:
        offer = conn.execute("SELECT * FROM billing_offers WHERE id = ? LIMIT 1", (offer_id,)).fetchone()
        if not offer:
            return "Oferta no encontrada.", 404
        if str(offer["status"]) == "archived":
            return redirect(url_for("admin_dashboard", tab="billing", billing_view="offers"))
        conn.execute("UPDATE billing_offers SET status = 'archived', archived_at = CURRENT_TIMESTAMP WHERE id = ?", (offer_id,))
        conn.commit()
    finally:
        conn.close()
    audit_log("billing.offer.archive", "billing_offer", str(offer_id), str(offer["offer_code"]), "Oferta archivada", actor=user)
    set_notice(f"Oferta {offer['offer_code']} archivada para nuevas ventas.")
    return redirect(url_for("admin_dashboard", tab="billing", billing_view="offers"))


@app.post("/admin/tenants/<slug>/billing/cancel")
def admin_cancel_tenant_billing(slug: str):
    user = require_admin_access()
    conn = db()
    try:
        request_row = conn.execute(
            "SELECT * FROM tenant_requests WHERE slug = ? ORDER BY id DESC LIMIT 1",
            (sanitize_slug(slug),),
        ).fetchone()
        if not request_row:
            return "Tenant no encontrado", 404
        if str(request_row["billing_status"] or "") not in {"trialing", "active", "past_due"}:
            return "El tenant no tiene una suscripción cancelable", 409
        cancel_billing_request(conn, request_row)
        conn.commit()
    except StripeBillingError as exc:
        conn.rollback()
        return str(exc), 400
    finally:
        conn.close()
    audit_log("billing.cancel_requested_admin", "tenant_request", str(request_row["id"]), str(request_row["slug"]), "Cancelación solicitada por admin", actor=user)
    set_notice(f"Cancelación programada para {request_row['slug']}.")
    return admin_tenant_return(slug)


@app.get("/admin/tenants/<slug>/billing/portal")
def admin_tenant_billing_portal(slug: str):
    user = require_admin_access()
    conn = db()
    try:
        request_data, account_data = resolve_tenant_billing_account(conn, slug)
        if not request_data:
            return "Tenant no encontrado", 404
        if not account_data:
            return "El tenant no tiene todavía una cuenta de facturación resoluble. Si es legacy, primero debe entrar en un ciclo de cobro o vincularse a una cuenta partner.", 404
        stripe = stripe_client(load_stripe_billing_config())
        portal_url = create_customer_portal_session(
            stripe,
            customer_id=str(account_data.get("stripe_customer_id") or ""),
            return_url=f"{control_plane_public_url()}{url_for('admin_tenant_detail', slug=sanitize_slug(slug))}",
        )
    except StripeBillingError as exc:
        return str(exc), 400
    finally:
        conn.close()
    audit_log("billing.portal.open_admin", "billing_account", str(account_data.get("id") or ""), str(request_data.get("slug") or sanitize_slug(slug)), "Portal Stripe abierto por admin", actor=user)
    return redirect(portal_url)


@app.get("/admin/tenants/<slug>/modules/<module_slug>/billing/portal")
def admin_tenant_module_billing_portal(slug: str, module_slug: str):
    user = require_admin_access()
    tenant_slug = sanitize_slug(slug)
    resolved_module_slug = sanitize_slug(module_slug)
    conn = db()
    try:
        tenant = conn.execute("SELECT id, slug FROM tenants WHERE slug = ? LIMIT 1", (tenant_slug,)).fetchone()
        if not tenant:
            return "Tenant no encontrado", 404
        entitlement = conn.execute(
            """
            SELECT tme.*, ba.stripe_customer_id
            FROM tenant_module_entitlements tme
            INNER JOIN billing_accounts ba ON ba.id = tme.billing_account_id
            WHERE tme.tenant_id = ? AND tme.module_slug = ? AND tme.billing_account_id IS NOT NULL
            LIMIT 1
            """,
            (int(tenant["id"] or 0), resolved_module_slug),
        ).fetchone()
        if not entitlement:
            return "Ese módulo no tiene cuenta de facturación enlazada", 404
        stripe = stripe_client(load_stripe_billing_config())
        portal_url = create_customer_portal_session(
            stripe,
            customer_id=str(entitlement["stripe_customer_id"] or ""),
            return_url=f"{control_plane_public_url()}{url_for('admin_tenant_detail', slug=tenant_slug)}",
        )
    except StripeBillingError as exc:
        return str(exc), 400
    finally:
        conn.close()
    audit_log(
        "billing.portal.open_admin_module",
        "tenant_module_entitlement",
        f"{tenant_slug}:{resolved_module_slug}",
        tenant_slug,
        "Portal Stripe de compra directa de módulo abierto por admin",
        actor=user,
    )
    return redirect(portal_url)


@app.post("/admin/partners")
def create_partner():
    user = require_admin_access()
    partner_id_raw = request.form.get("partner_id", "").strip()
    name = request.form.get("name", "").strip()
    email = request.form.get("email", "").strip().lower()
    contact_name = request.form.get("contact_name", "").strip()
    mobile_phone = normalize_phone(request.form.get("mobile_phone", ""))
    tier = normalize_partner_tier(request.form.get("tier", "bronze"))
    parent_partner_id_raw = request.form.get("parent_partner_id", "").strip()
    provided_password = request.form.get("password", "").strip()
    repair_existing = request.form.get("repair_existing", "").strip().lower() in {"1", "true", "on", "yes"}
    if not name or not email:
        return "Nombre/email requeridos", 400
    try:
        partner_id_form = int(partner_id_raw or "0")
        parent_partner_id = int(parent_partner_id_raw or "0")
    except ValueError:
        return "IDs de partner inválidos", 400

    conn = db()
    if partner_id_form > 0:
        partner = conn.execute("SELECT * FROM partners WHERE id = ? LIMIT 1", (partner_id_form,)).fetchone()
        if not partner:
            conn.close()
            return "Partner no encontrado", 404
        other = conn.execute("SELECT id FROM partners WHERE contact_email = ? AND id != ? LIMIT 1", (email, partner_id_form)).fetchone()
        if other:
            conn.close()
            return "Ya existe otro partner con ese email", 400
    else:
        partner = conn.execute("SELECT * FROM partners WHERE contact_email = ? LIMIT 1", (email,)).fetchone()
    if parent_partner_id > 0:
        conn.close()
        return "La jerarquía Partner sólo se conserva como histórico y no admite asignaciones nuevas.", 400
    if partner:
        partner_id = int(partner["id"])
        parent_partner_id = int(partner["parent_partner_id"] or 0)
        conn.execute(
            """
            UPDATE partners
            SET name = ?, contact_email = ?, contact_name = ?, mobile_phone = ?, tier = ?, parent_partner_id = ?, is_channel_active = 1
            WHERE id = ?
            """,
            (name, email, contact_name or None, mobile_phone or None, tier, parent_partner_id or None, partner_id),
        )
    else:
        cur = conn.execute(
            """
            INSERT INTO partners (name, contact_email, contact_name, mobile_phone, tier, parent_partner_id, is_channel_active)
            VALUES (?, ?, ?, ?, ?, ?, 1)
            """,
            (name, email, contact_name or None, mobile_phone or None, tier, parent_partner_id or None),
        )
        partner_id = int(cur.lastrowid)

    temp_password = provided_password or secrets.token_urlsafe(10)
    partner_user = conn.execute("SELECT * FROM users WHERE partner_id = ? ORDER BY id ASC LIMIT 1", (partner_id,)).fetchone()
    user_message = "Usuario partner existente conservado"
    if partner_user:
        partner_user_id = int(partner_user["id"])
        if repair_existing or provided_password:
            conn.execute(
                "UPDATE users SET email = ?, password_hash = ?, is_active = 1 WHERE id = ?",
                (email, generate_password_hash(temp_password), partner_user["id"]),
            )
            user_message = "Usuario partner reparado"
        else:
            conn.execute("UPDATE users SET email = ? WHERE id = ?", (email, partner_user["id"]))
    else:
        partner_user_cursor = conn.execute(
            "INSERT INTO users (email, password_hash, role, partner_id, is_active) VALUES (?, ?, 'partner', ?, 1)",
            (email, generate_password_hash(temp_password), partner_id),
        )
        partner_user_id = int(partner_user_cursor.lastrowid or 0)
        user_message = "Usuario partner creado"
    conn.execute(
        "INSERT IGNORE INTO control_plane_user_roles (user_id, role, granted_by_user_id) VALUES (?, 'partner', ?)",
        (partner_user_id, int(user.get("id") or 0) or None),
    )
    conn.commit()
    conn.close()
    audit_log(
        "partner.upsert",
        "partner",
        str(partner_id),
        name,
        f"{user_message}. email={email}. tier={tier}. parent_partner_id={parent_partner_id or 0}",
        actor=user,
    )

    if partner and not (repair_existing or provided_password):
        message = f"Partner actualizado. {user_message}. Activa 'reparar acceso' o indica password si quieres regenerar credenciales."
        if str(request.form.get("_return") or "").strip():
            set_notice(message)
            return admin_partner_return(partner_id)
        return message, 200

    panel_url = control_plane_public_url()
    sent_ok, sent_msg = smtp_send_from_tools(
        email,
        "Bienvenido a tu panel Partner NEXGestion",
        "\n".join(
            [
                f"Hola {contact_name or name},",
                "",
                "Tu acceso partner ha sido creado correctamente.",
                "",
                f"URL del panel: {panel_url}",
                f"Login: {email}",
                f"Password temporal: {temp_password}",
                "",
                "Recomendación:",
                "1) Accede al panel partner",
                "2) Cambia la contraseña tras el primer acceso",
                "3) Revisa tus tenants, demos y liquidaciones",
                "",
                "Si necesitas soporte, responde a este correo.",
            ]
        ),
    )
    suffix = " Credenciales enviadas por correo." if sent_ok else " La cuenta se creó, pero no se pudo enviar el correo. Configura SMTP y usa el restablecimiento de contraseña."
    status_code = 200 if partner else 201
    if str(request.form.get("_return") or "").strip():
        set_notice(f"Partner listo. {user_message}.{suffix}")
        return admin_partner_return(partner_id)
    return f"Partner listo. {user_message}.{suffix}", status_code


@app.post("/admin/partners/<int:partner_id>/module-grants")
def admin_partner_module_grant_upsert(partner_id: int):
    user = require_admin_access()
    set_notice("Los grants Partner históricos se conservan, pero no se pueden crear nuevos.")
    return admin_partner_return(partner_id)


@app.post("/admin/partners/<int:partner_id>/module-grants/<module_slug>/delete")
def admin_partner_module_grant_delete(partner_id: int, module_slug: str):
    user = require_admin_access()
    set_notice("Los grants Partner históricos no se modifican desde este flujo.")
    return admin_partner_return(partner_id)


@app.post("/admin/partners/<int:partner_id>/delete")
def delete_partner(partner_id: int):
    user = require_admin_access()
    conn = db()
    partner = conn.execute("SELECT name, contact_email FROM partners WHERE id = ? LIMIT 1", (partner_id,)).fetchone()
    linked = conn.execute("SELECT COUNT(1) FROM tenants WHERE partner_id = ?", (partner_id,)).fetchone()[0]
    child_partners = conn.execute("SELECT COUNT(1) FROM partners WHERE parent_partner_id = ?", (partner_id,)).fetchone()[0]
    if int(linked or 0) > 0:
        conn.close()
        return "No se puede eliminar partner con tenants asociados", 400
    if int(child_partners or 0) > 0:
        conn.close()
        return "No se puede eliminar partner con partners hijos asociados", 400
    conn.execute("DELETE FROM tenant_requests WHERE partner_id = ?", (partner_id,))
    conn.execute("DELETE FROM users WHERE partner_id = ? AND role = 'partner'", (partner_id,))
    conn.execute("DELETE FROM partners WHERE id = ?", (partner_id,))
    conn.commit()
    conn.close()
    audit_log(
        "partner.delete",
        "partner",
        str(partner_id),
        str((partner or {}).get("name") or ""),
        str((partner or {}).get("contact_email") or ""),
        actor=user,
    )
    return redirect(url_for("admin_dashboard"))


@app.post("/admin/partners/<int:partner_id>/reset-password")
def reset_partner_password(partner_id: int):
    user = require_admin_access()
    conn = db()
    row = conn.execute("SELECT id, email FROM users WHERE partner_id = ? ORDER BY id ASC LIMIT 1", (partner_id,)).fetchone()
    if not row:
        conn.close()
        return "Usuario partner no encontrado", 404
    temp_password = secrets.token_urlsafe(10)
    conn.execute("UPDATE users SET password_hash = ? WHERE id = ?", (generate_password_hash(temp_password), row["id"]))
    conn.commit()
    conn.close()
    sent_ok, sent_msg = smtp_send_from_tools(
        row["email"],
        "Restablecimiento acceso Partner NEXGestion Server",
        "\n".join(
            [
                "Se ha restablecido tu acceso partner.",
                f"Login: {row['email']}",
                f"Password temporal: {temp_password}",
                "Recomendacion: cambiar password tras primer acceso.",
            ]
        ),
    )
    audit_log(
        "partner.reset_password",
        "user",
        str(row["id"]),
        str(row["email"]),
        "Password restablecida para usuario partner",
        actor=user,
    )
    if sent_ok:
        if str(request.form.get("_return") or "").strip():
            set_notice(f"Password restablecida y enviada por correo a {row['email']}.")
            return admin_partner_return(partner_id)
        return f"Password restablecida y enviada por correo a {row['email']}", 200
    return "La contraseña se restableció, pero no se pudo enviar el correo. Revisa SMTP y solicita un nuevo restablecimiento.", 502


@app.post("/admin/tenants/create")
def admin_create_tenant():
    user = require_admin_access()
    official_contact = official_contact_for_actor(user)
    billing_mode = "courtesy"
    offer_id = 0
    payload = {
        "slug": sanitize_slug(request.form.get("slug", "")),
        "domain": request.form.get("domain", "").strip().lower(),
        "tenant_port": "8180",
        "admin_name": request.form.get("admin_name", "").strip(),
        "admin_email": request.form.get("admin_email", "").strip().lower(),
        "admin_password": request.form.get("admin_password", "").strip(),
        "mariadb_container": "nexgestion_mariadb",
        "mariadb_root_password": "",
        "db_name": "",
        "db_user": "",
        "db_pass": "",
        "notify_email_to": request.form.get("admin_email", "").strip().lower(),
        "official_contact_name": official_contact["name"],
        "official_contact_email": official_contact["email"],
        "official_contact_phone": official_contact["phone"],
    }
    if payload["domain"] == "":
        payload["domain"] = f"{payload['slug']}.{TENANT_DOMAIN_SUFFIX}"
    if payload["db_name"] == "":
        payload["db_name"] = f"crm_{payload['slug']}"
    if payload["db_user"] == "":
        payload["db_user"] = f"crm_{payload['slug']}"
    if payload["notify_email_to"] == "":
        payload["notify_email_to"] = payload["admin_email"]
    required = ["slug", "domain", "admin_name", "admin_email", "admin_password"]
    if any(payload[k] == "" for k in required):
        return "Faltan datos obligatorios para deploy", 400
    conn = db()
    try:
        selected_modules = selected_catalog_modules(request.form.getlist("module_slugs"), channel="direct", conn=conn)
        if slug_has_conflict(conn, payload["slug"]):
            return "Ya existe un tenant con ese slug", 400
        req_cur = conn.execute(
            """
        INSERT INTO tenant_requests (
            partner_id, slug, domain, tenant_port, admin_name, admin_email, admin_password,
            mariadb_container, mariadb_root_password, db_name, db_user, db_pass, notify_email_to,
            status, provision_status, approval_status, source_type, notes, billing_offer_id, billing_status
        )
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending', 'pending', 'pending', ?, ?, ?, ?)
        """,
            (
                0,
                payload["slug"],
                payload["domain"],
                payload["tenant_port"],
                payload["admin_name"],
                payload["admin_email"],
                payload["admin_password"],
                payload["mariadb_container"],
                payload["mariadb_root_password"],
                payload["db_name"],
                payload["db_user"],
                payload["db_pass"],
                payload["notify_email_to"],
                "admin_courtesy",
                "Cortesía administrativa sin facturación automática.",
                None,
                "admin_courtesy",
            ),
        )
        req_id = int(req_cur.lastrowid or 0)
        save_request_module_selection(conn, req_id, selected_modules, "admin")
        request_row = conn.execute("SELECT * FROM tenant_requests WHERE id = ?", (req_id,)).fetchone()
        queue_paid_tenant_provision(conn, request_row, billing_status="admin_courtesy", next_payment_due_at="")
        conn.commit()
    except ValueError as exc:
        conn.rollback()
        return str(exc), 400
    finally:
        conn.close()
    audit_log("tenant.create_admin_courtesy", "tenant_request", str(req_id), payload["slug"], "Cortesía administrativa sin facturación automática", actor=user)
    return redirect(url_for("admin_dashboard", tab="tenants"))


@app.post("/admin/direct-invitations")
def admin_create_direct_invitation():
    user = require_admin_access()
    recipient_email = str(request.form.get("recipient_email") or "").strip().lower()
    recipient_name = str(request.form.get("recipient_name") or "").strip()
    notes = str(request.form.get("notes") or "").strip()
    conn = db()
    try:
        ok, detail, invitation = create_direct_invitation(conn, actor=user, recipient_email=recipient_email, recipient_name=recipient_name, notes=notes)
        if not ok or invitation is None:
            set_notice(detail[:250])
            return redirect(url_for("admin_dashboard", tab="invitations"))
        sent_ok, sent_msg = send_direct_invitation_email(invitation)
        conn.commit()
    finally:
        conn.close()
    if sent_ok:
        set_notice(f"Invitación de prueba enviada a {recipient_email}.", {"public_url": str(invitation["public_url"])})
        audit_log("direct_invitation.create", "tenant_invitation", str(invitation["id"]), recipient_email, "Invitación directa de prueba enviada", actor=user)
    else:
        set_notice(f"Invitación creada pero correo falló: {sent_msg[:250]}", {"public_url": str(invitation["public_url"])})
        audit_log("direct_invitation.create_mail_failed", "tenant_invitation", str(invitation["id"]), recipient_email, sent_msg[:1500], actor=user)
    return redirect(url_for("admin_dashboard", tab="invitations"))


@app.post("/admin/invitations/<int:invitation_id>/regenerate-link")
def admin_regenerate_invitation_link(invitation_id: int):
    user = require_admin_access()
    conn = db()
    try:
        row = conn.execute("SELECT * FROM tenant_invitations WHERE id = ? LIMIT 1", (invitation_id,)).fetchone()
        if not row:
            return "Invitación no encontrada", 404
        invitation = hydrate_invitation_row(row)
        if invitation["status"] == "accepted":
            set_notice("La invitación ya fue utilizada y no puede generar un enlace nuevo.")
            return redirect(url_for("admin_dashboard", tab="invitations"))
        token = secrets.token_urlsafe(32)
        expires_at = invitation_expires_at_iso()
        conn.execute(
            """
            UPDATE tenant_invitations
            SET status = 'pending',
                token_hash = ?,
                public_token = ?,
                expires_at = ?,
                updated_at = CURRENT_TIMESTAMP
            WHERE id = ?
            """,
            (sha256_hex(token), token, expires_at, invitation_id),
        )
        refreshed = hydrate_invitation_row(conn.execute("SELECT * FROM tenant_invitations WHERE id = ? LIMIT 1", (invitation_id,)).fetchone())
        conn.commit()
    finally:
        conn.close()
    set_notice("Link de invitación generado.", {"public_url": str(refreshed.get("public_url") or "").strip()})
    audit_log("invitation.regenerate_link", "tenant_invitation", str(invitation_id), str(refreshed.get("recipient_email") or ""), "Link público regenerado sin email", actor=user)
    return redirect(url_for("admin_dashboard", tab="invitations"))


@app.post("/admin/tenants/<slug>/billing/private-offer")
def admin_create_private_billing_offer(slug: str):
    user = require_admin_access()
    tenant_slug = sanitize_slug(slug)
    try:
        recurring_cents = int(str(request.form.get("recurring_amount_cents") or "0").strip() or "0")
        one_time_cents = int(str(request.form.get("one_time_amount_cents") or "0").strip() or "0")
    except ValueError:
        return "Los importes deben ser números enteros en céntimos.", 400
    if recurring_cents < 0 or one_time_cents < 0 or recurring_cents + one_time_cents <= 0:
        return "Indica al menos un importe positivo para la oferta privada.", 400
    note = str(request.form.get("contract_note") or "").strip()[:500]
    conn = db()
    contract_id = 0
    try:
        request_row = conn.execute(
            "SELECT * FROM tenant_requests WHERE slug = ? ORDER BY id DESC LIMIT 1",
            (tenant_slug,),
        ).fetchone()
        tenant_row = conn.execute("SELECT * FROM tenants WHERE request_id = ? LIMIT 1", (int(request_row["id"] or 0),)).fetchone() if request_row else None
        if not request_row or not tenant_row:
            return "Tenant no encontrado en el registro del Control Plane.", 404
        if str(request_row["billing_status"] or "").strip().lower() != "admin_courtesy":
            return "Solo se puede crear una oferta privada para tenants en cortesía administrativa.", 409
        existing = conn.execute(
            "SELECT id, status FROM tenant_private_billing_contracts WHERE tenant_request_id = ? AND status IN ('draft', 'link_sent', 'checkout_pending', 'active') ORDER BY id DESC LIMIT 1",
            (int(request_row["id"]),),
        ).fetchone()
        if existing:
            return "Este tenant ya tiene una oferta privada abierta o activa. Usa reenviar recordatorio.", 409
        config = load_stripe_billing_config()
        stripe = stripe_client(config)
        account_id, customer_id = ensure_direct_billing_account(
            conn,
            stripe,
            contact_email=str(request_row["admin_email"] or request_row["notify_email_to"] or ""),
            customer_name=str(request_row["admin_name"] or tenant_slug),
            customer_metadata={"control_plane_tenant_slug": tenant_slug, "contract_kind": "admin_courtesy"},
        )
        contract_cursor = conn.execute(
            """
            INSERT INTO tenant_private_billing_contracts (
                tenant_request_id, tenant_id, billing_account_id, contract_kind, status, currency, contract_note, created_by_user_id,
                link_sent_at, link_expires_at, activation_deadline_at
            ) VALUES (?, ?, ?, 'admin_courtesy', 'draft', ?, ?, ?, ?, ?, ?)
            """,
            (
                int(request_row["id"]), int(tenant_row["id"]), account_id, config.currency.upper(), note,
                int(user.get("id") or 0), now_utc_iso(), future_utc_iso(CP_PRIVATE_BILLING_LINK_TTL_HOURS), next_payment_iso(CP_PRIVATE_BILLING_GRACE_DAYS),
            ),
        )
        contract_id = int(contract_cursor.lastrowid or 0)
        line_specs: list[tuple[str, str, int]] = []
        if recurring_cents > 0:
            line_specs.append(("recurring", "Servicio CRM privado", recurring_cents))
        if one_time_cents > 0:
            line_specs.append(("one_time", "Paquete único de activación", one_time_cents))
        line_items: list[dict[str, Any]] = []
        for line_kind, label, amount_cents in line_specs:
            product_id = create_stripe_product(
                stripe,
                service_code=f"private_{contract_id}_{line_kind}",
                service_name=f"{label} · {tenant_slug}",
                service_kind="private_contract",
            )
            if line_kind == "recurring":
                price_id = create_monthly_stripe_price(
                    stripe,
                    product_id=product_id,
                    offer_code=f"private_{contract_id}_monthly",
                    amount_cents=amount_cents,
                    currency=config.currency,
                )
            else:
                price_id = create_one_time_stripe_price(
                    stripe,
                    product_id=product_id,
                    offer_code=f"private_{contract_id}_one_time",
                    amount_cents=amount_cents,
                    currency=config.currency,
                )
            conn.execute(
                "INSERT INTO tenant_private_billing_lines (contract_id, line_kind, label, amount_cents, currency, stripe_product_id, stripe_price_id) VALUES (?, ?, ?, ?, ?, ?, ?)",
                (contract_id, line_kind, label, amount_cents, config.currency.upper(), product_id, price_id),
            )
            line_items.append({"price_id": price_id, "line_kind": line_kind, "quantity": 1})
        session_data = create_private_contract_checkout(
            stripe,
            customer_id=customer_id,
            line_items=line_items,
            success_url=f"{control_plane_public_url()}/billing/checkout/success?private_contract_id={contract_id}",
            cancel_url=f"{control_plane_public_url()}/billing/checkout/success?cancelled=1",
            metadata={"private_contract_id": str(contract_id), "request_id": str(request_row["id"]), "tenant_slug": tenant_slug, "contract_version": "private_courtesy_v1"},
        )
        session_id = str(stripe_object_value(session_data, "id", "") or "").strip()
        checkout_url = str(stripe_object_value(session_data, "url", "") or "").strip()
        if not session_id or not checkout_url:
            raise StripeBillingError("Stripe no devolvió el Checkout privado esperado.")
        link_expires_at = future_utc_iso(CP_PRIVATE_BILLING_LINK_TTL_HOURS)
        conn.execute(
            "UPDATE tenant_private_billing_contracts SET status = 'link_sent', stripe_checkout_session_id = ?, checkout_url = ?, link_sent_at = ?, link_expires_at = ? WHERE id = ?",
            (session_id, checkout_url, now_utc_iso(), link_expires_at, contract_id),
        )
        has_recurring = recurring_cents > 0
        subscription_id = 0
        if has_recurring:
            subscription_cursor = conn.execute(
                "INSERT INTO billing_subscriptions (billing_account_id, tenant_id, stripe_checkout_session_id, checkout_expires_at, status) VALUES (?, ?, ?, ?, 'checkout_pending')",
                (account_id, int(tenant_row["id"]), session_id, link_expires_at),
            )
            subscription_id = int(subscription_cursor.lastrowid or 0)
            conn.execute("UPDATE tenant_private_billing_contracts SET billing_subscription_id = ? WHERE id = ?", (subscription_id, contract_id))
        conn.execute(
            "UPDATE tenant_requests SET billing_account_id = ?, billing_subscription_id = ?, billing_checkout_session_id = ? WHERE id = ?",
            (account_id, subscription_id or None, session_id, int(request_row["id"])),
        )
        conn.commit()
        sent_ok, sent_msg = send_private_billing_contract_email(conn, contract_id)
    except (StripeBillingError, ValueError) as exc:
        if contract_id > 0:
            conn.execute("UPDATE tenant_private_billing_contracts SET status = 'failed' WHERE id = ?", (contract_id,))
            conn.commit()
        return str(exc), 400
    finally:
        conn.close()
    audit_log("billing.private_offer_created", "tenant_private_billing_contract", str(contract_id), tenant_slug, f"recurring={recurring_cents};one_time={one_time_cents};email={'sent' if sent_ok else 'failed'}", actor=user)
    message = "Oferta privada creada y enviada al cliente." if sent_ok else f"Oferta creada, pero el correo falló: {sent_msg[:250]}"
    set_notice(message, {"checkout_url": checkout_url})
    return admin_tenant_return(slug)


@app.post("/admin/tenants/<slug>/billing/private-offer/<int:contract_id>/resend")
def admin_resend_private_billing_offer(slug: str, contract_id: int):
    user = require_admin_access()
    tenant_slug = sanitize_slug(slug)
    conn = db()
    checkout_url = ""
    try:
        contract = private_billing_contract_row(conn, contract_id)
        if not contract or sanitize_slug(str(contract.get("slug") or "")) != tenant_slug:
            return "Oferta privada no encontrada.", 404
        if str(contract.get("status") or "") in {"active", "suspended", "cancelled"}:
            return "La oferta privada ya no admite recordatorios.", 409
        lines = private_billing_contract_lines(conn, contract_id)
        expires_at = parse_utc_iso(str(contract.get("link_expires_at") or ""))
        checkout_url = str(contract.get("checkout_url") or "").strip()
        if not checkout_url or not expires_at or expires_at <= utc_now():
            stripe = stripe_client(load_stripe_billing_config())
            previous_session_id = str(contract.get("stripe_checkout_session_id") or "").strip()
            if previous_session_id:
                try:
                    expire_checkout_session(stripe, previous_session_id)
                except Exception:
                    # El Checkout puede estar ya expirado; la nueva sesión es
                    # la única que debe quedar activa para este contrato.
                    pass
            account = conn.execute("SELECT stripe_customer_id FROM billing_accounts WHERE id = ? LIMIT 1", (int(contract.get("billing_account_id") or 0),)).fetchone()
            line_items = private_billing_contract_line_items(lines)
            session_data = create_private_contract_checkout(
                stripe,
                customer_id=str((account or {}).get("stripe_customer_id") or ""),
                line_items=line_items,
                success_url=f"{control_plane_public_url()}/billing/checkout/success?private_contract_id={contract_id}",
                cancel_url=f"{control_plane_public_url()}/billing/checkout/success?cancelled=1",
                metadata={"private_contract_id": str(contract_id), "request_id": str(contract.get("request_id") or 0), "tenant_slug": tenant_slug, "contract_version": "private_courtesy_v1"},
            )
            checkout_url = str(stripe_object_value(session_data, "url", "") or "").strip()
            session_id = str(stripe_object_value(session_data, "id", "") or "").strip()
            if not checkout_url or not session_id:
                raise StripeBillingError("Stripe no devolvió un nuevo Checkout privado.")
            link_expires_at = future_utc_iso(CP_PRIVATE_BILLING_LINK_TTL_HOURS)
            conn.execute(
                "UPDATE tenant_private_billing_contracts SET status = 'link_sent', stripe_checkout_session_id = ?, checkout_url = ?, link_sent_at = ?, link_expires_at = ?, reminder_sent_at = NULL WHERE id = ?",
                (session_id, checkout_url, now_utc_iso(), link_expires_at, contract_id),
            )
            if int(contract.get("billing_subscription_id") or 0) > 0:
                conn.execute("UPDATE billing_subscriptions SET stripe_checkout_session_id = ?, checkout_expires_at = ?, status = 'checkout_pending' WHERE id = ?", (session_id, link_expires_at, int(contract["billing_subscription_id"])))
        sent_ok, sent_msg = send_private_billing_contract_email(conn, contract_id, reminder=True)
        if sent_ok:
            conn.execute("UPDATE tenant_private_billing_contracts SET reminder_sent_at = ? WHERE id = ?", (now_utc_iso(), contract_id))
        conn.commit()
    except StripeBillingError as exc:
        conn.rollback()
        return str(exc), 400
    finally:
        conn.close()
    audit_log("billing.private_offer_resent", "tenant_private_billing_contract", str(contract_id), tenant_slug, f"email={'sent' if sent_ok else 'failed'}", actor=user)
    set_notice("Recordatorio reenviado." if sent_ok else f"Enlace regenerado, pero el correo falló: {sent_msg[:250]}", {"checkout_url": checkout_url})
    return admin_tenant_return(slug)


@app.post("/admin/tenants/<slug>/billing/start")
def admin_start_tenant_billing(slug: str):
    user = require_admin_access()
    if not control_plane_csrf_valid(request.form.get("_csrf", "")):
        abort(400, "Token de seguridad inválido.")
    tenant_slug = sanitize_slug(slug)
    raw_date = str(request.form.get("billing_start_date") or "").strip()
    clear_schedule = str(request.form.get("clear_schedule") or "") == "1"
    if tenant_slug == "":
        abort(404)
    scheduled_at: datetime | None = None
    if not clear_schedule:
        if raw_date == "":
            set_notice("Indica la fecha en que debe comenzar el pago o elimina la programación.")
            return admin_tenant_return(tenant_slug)
        try:
            scheduled_at = datetime.strptime(raw_date, "%Y-%m-%d")
        except ValueError:
            return "Fecha de inicio de pago inválida.", 400

    conn = db()
    try:
        tenant = conn.execute("SELECT * FROM tenants WHERE slug=? LIMIT 1", (tenant_slug,)).fetchone()
        if not tenant:
            abort(404)
        request_id = int(tenant["request_id"] or 0)
        request_row = conn.execute("SELECT * FROM tenant_requests WHERE id=? LIMIT 1", (request_id,)).fetchone() if request_id else None
        if not request_row:
            set_notice("Asigna antes una cuenta propietaria; así se crea el registro comercial legacy sin recrear el CRM.")
            return admin_tenant_return(tenant_slug)
        owner = conn.execute(
            """SELECT m.user_id FROM tenant_account_memberships m
               WHERE m.tenant_id=? AND m.membership_role='owner' LIMIT 1""",
            (int(tenant["id"]),),
        ).fetchone()
        if not owner:
            set_notice("Asigna antes una cuenta propietaria para que sólo esa persona pueda continuar el pago.")
            return admin_tenant_return(tenant_slug)
        current_status = str(request_row["billing_status"] or "pending").strip().lower()
        if current_status in {"active", "cancelling", "cancelled", "purged", "past_due", "checkout_pending"}:
            set_notice("Este CRM ya tiene un ciclo de facturación iniciado; no puede programarse como legacy.")
            return admin_tenant_return(tenant_slug)
        if clear_schedule:
            restored_status = "admin_courtesy" if str(request_row["source_type"] or "").strip().lower() == "admin_courtesy" else "pending"
            conn.execute(
                """UPDATE tenant_requests SET legacy_billing_starts_at=NULL,billing_status=?,trial_ends_at=NULL,
                   trial_block_at=NULL,trial_purge_at=NULL,requested_trial_hours=NULL WHERE id=?""",
                (restored_status, request_id),
            )
            conn.execute("UPDATE tenants SET billing_status=?,billing_started_at=NULL,next_payment_due_at=NULL WHERE id=?", (restored_status, int(tenant["id"])))
            conn.commit()
            audit_log("tenant.legacy_billing_schedule_cleared", "tenant", tenant_slug, str(request_id), "Cobro legacy sin fecha; no se genera cargo ni Checkout.", actor=user)
            set_notice("Programación eliminada. Este CRM no tendrá cobro hasta que indiques una fecha.")
            return admin_tenant_return(tenant_slug)
        now = utc_now()
        due_now = bool(scheduled_at and scheduled_at <= now)
        next_status = "payment_required" if due_now else "billing_scheduled"
        start_value = scheduled_at.strftime("%Y-%m-%d %H:%M:%S") if scheduled_at else None
        conn.execute(
            """UPDATE tenant_requests SET legacy_billing_starts_at=?,billing_status=?,trial_ends_at=NULL,
               trial_block_at=NULL,trial_purge_at=NULL,requested_trial_hours=NULL WHERE id=?""",
            (start_value, next_status, request_id),
        )
        conn.execute(
            "UPDATE tenants SET billing_status=?,billing_started_at=?,next_payment_due_at=NULL WHERE id=?",
            (next_status, now_utc_iso() if due_now else None, int(tenant["id"])),
        )
        conn.commit()
    finally:
        conn.close()
    audit_log(
        "tenant.legacy_billing_started" if due_now else "tenant.legacy_billing_scheduled",
        "tenant", tenant_slug, str(request_id),
        f"starts_at={start_value}; checkout sólo queda disponible para el propietario al llegar la fecha.", actor=user,
    )
    set_notice("El pago ya está disponible para el propietario desde su cuenta." if due_now else f"Pago programado para {raw_date}. Hasta entonces no habrá cargo ni Checkout.")
    return admin_tenant_return(tenant_slug)


def create_legacy_commercial_request(conn: Any, tenant: Any, owner: Any) -> int:
    """Attach an existing runtime to the customer-account contract without provisioning it again."""
    tenant_data = row_to_dict(tenant)
    existing_id = int(tenant_data.get("request_id") or 0)
    if existing_id:
        return existing_id
    slug = sanitize_slug(str(tenant_data.get("slug") or ""))
    if slug == "":
        raise ValueError("Tenant legacy sin slug válido.")
    owner_data = row_to_dict(owner)
    request_id = int(conn.execute(
        """INSERT INTO tenant_requests (
            partner_id,requester_user_id,slug,domain,tenant_port,admin_name,admin_email,admin_password,
            mariadb_container,mariadb_root_password,signup_mode,business_name,contact_phone,status,
            provision_status,approval_status,source_type,commercial_regime,notes,billing_status
        ) VALUES (0,?,?,?,?,?,?,?,'nexgestion_mariadb','','legacy_regularized',?,'','active',
                  'provisioned','accepted','legacy_regularized','legacy_direct',?,'pending')""",
        (
            int(owner_data["id"]), slug, str(tenant_data.get("domain") or f"{slug}.{TENANT_DOMAIN_SUFFIX}"), "8180",
            str(owner_data.get("display_name") or owner_data.get("partner_name") or owner_data.get("email") or slug)[:190],
            str(owner_data.get("email") or "").strip().lower(), secrets.token_urlsafe(32),
            slug[:190], "Registro comercial creado al regularizar un tenant legacy existente; no reprovisionar.",
        ),
    ).lastrowid)
    conn.execute("UPDATE tenants SET request_id=? WHERE id=? AND request_id IS NULL", (request_id, int(tenant_data["id"])))
    return request_id


@app.post("/admin/tenants/<slug>/owner")
def admin_assign_tenant_owner(slug: str):
    user = require_superadmin()
    if not control_plane_csrf_valid(request.form.get("_csrf", "")):
        abort(400, "Token de seguridad inválido.")
    tenant_slug = sanitize_slug(slug)
    try:
        owner_user_id = int(str(request.form.get("owner_user_id") or "0"))
    except ValueError:
        return "Cuenta propietaria inválida.", 400
    if tenant_slug == "" or owner_user_id <= 0:
        return "Selecciona una cuenta cliente o Partner activa.", 400
    conn = db()
    try:
        tenant = conn.execute("SELECT * FROM tenants WHERE slug=? LIMIT 1", (tenant_slug,)).fetchone()
        if not tenant or str(tenant["status"] or "").strip().lower() == "deleted":
            abort(404)
        owner = conn.execute(
            """SELECT u.id,u.email,u.role,cp.display_name,p.name AS partner_name
               FROM users u LEFT JOIN control_plane_customer_profiles cp ON cp.user_id=u.id
               LEFT JOIN partners p ON p.id=u.partner_id
               WHERE u.id=? AND u.is_active=1 AND u.role IN ('customer','partner') LIMIT 1""",
            (owner_user_id,),
        ).fetchone()
        if not owner:
            return "La cuenta debe estar activa y ser cliente o Partner.", 400
        request_id = create_legacy_commercial_request(conn, tenant, owner)
        conn.execute("DELETE FROM tenant_account_memberships WHERE tenant_id=? AND membership_role='owner'", (int(tenant["id"]),))
        conn.execute(
            """INSERT INTO tenant_account_memberships (tenant_id,user_id,membership_role)
               VALUES (?,?,'owner') ON DUPLICATE KEY UPDATE membership_role='owner'""",
            (int(tenant["id"]), owner_user_id),
        )
        conn.execute("UPDATE tenant_requests SET requester_user_id=? WHERE id=?", (owner_user_id, request_id))
        conn.commit()
    finally:
        conn.close()
    owner_data = row_to_dict(owner)
    audit_log("tenant.owner_regularized", "tenant", tenant_slug, str(request_id), f"owner_user_id={owner_user_id}; owner_email={owner_data.get('email')}; comercial y partner_id no modificados.", actor=user)
    set_notice(f"{owner_data.get('email')} es ahora el propietario de cuenta. El CRM no se recreó ni se inició ningún cobro.")
    return admin_tenant_return(tenant_slug)


@app.post("/admin/tenants/<slug>/integration-client/provision")
def admin_provision_tenant_integration_client(slug: str):
    user = require_superadmin()
    if not control_plane_csrf_valid(request.form.get("_csrf", "")):
        abort(400, "Token de seguridad inválido.")
    tenant_slug = sanitize_slug(slug)
    conn = db()
    try:
        tenant = conn.execute("SELECT status FROM tenants WHERE slug=? LIMIT 1", (tenant_slug,)).fetchone()
        if not tenant or str(tenant["status"] or "").lower() not in {"active", "running"}:
            return "Tenant no disponible para preparar integraciones.", 404
        integration_client = ensure_tenant_integration_client(conn, tenant_slug)
    finally:
        conn.close()
    ok, detail = provision_tenant_integration_client(STACK_ROOT, tenant_slug, integration_client["client_id"], integration_client["secret"])
    if not ok:
        audit_log("tenant.integration_client_provision_failed", "tenant", tenant_slug, "", detail[:500], actor=user)
        return f"No se pudo preparar la credencial de integración: {detail}", 502
    audit_log("tenant.integration_client_provisioned", "tenant", tenant_slug, integration_client["client_id"], "Credencial interna instalada o reconciliada", actor=user)
    set_notice(f"Credencial de integraciones preparada para {tenant_slug}.")
    return admin_tenant_return(tenant_slug)


@app.post("/admin/tenants/update")
def admin_update_tenants():
    user = require_admin_access()
    tag = request.form.get("tag", "latest").strip()
    if tag == "":
        return "Tag invalido", 400
    ok, detail = update_tenants_via_script(STACK_ROOT, tag)
    if not ok:
        return f"Error update tenants: {detail}", 400
    invalidate_runtime_caches("discovered_tenants", "tenant_activity")
    audit_log("tenant.update_massive", "stack", "", "", f"tag={tag}", actor=user)
    return redirect(url_for("admin_dashboard"))


@app.post("/admin/tenants/assign")
def admin_assign_tenant_partner():
    user = require_admin_access()
    slug = sanitize_slug(request.form.get("slug", ""))
    partner_id_raw = request.form.get("partner_id", "").strip()
    domain = request.form.get("domain", "").strip().lower()
    if slug == "":
        return "Slug requerido", 400
    try:
        partner_id = int(partner_id_raw or "0")
    except ValueError:
        return "Partner invalido", 400

    conn = db()
    if partner_id > 0:
        partner = conn.execute("SELECT id FROM partners WHERE id = ? LIMIT 1", (partner_id,)).fetchone()
        if not partner:
            conn.close()
            return "Partner no encontrado", 404

    tenant = ensure_registry_tenant(conn, slug)
    if not tenant:
        discovered = discover_tenant_by_slug(slug)
        if not discovered:
            conn.close()
            return f"Tenant no encontrado: {slug}", 404
        status = str(discovered.get("status") or "unknown").strip().lower()
        tenant_status = "active" if status == "running" else "stopped" if status == "stopped" else "failed" if status == "error" else "stopped"
        tenant_domain = domain or f"{slug}.{TENANT_DOMAIN_SUFFIX}"
        conn.execute(
            """
            INSERT INTO tenants (partner_id, slug, domain, status, approval_status, billing_status, notes)
            VALUES (?, ?, ?, ?, 'pending', 'pending', ?)
            """,
            (partner_id, slug, tenant_domain, tenant_status, str(discovered.get("detail") or "")[:500]),
        )
        tenant = conn.execute("SELECT * FROM tenants WHERE slug = ? LIMIT 1", (slug,)).fetchone()

    previous_partner_id = int(tenant["partner_id"] or 0)
    target_domain = domain or str(tenant["domain"] or f"{slug}.{TENANT_DOMAIN_SUFFIX}")
    conn.execute("UPDATE tenants SET partner_id = ?, domain = ? WHERE slug = ?", (partner_id, target_domain, slug))
    conn.commit()
    conn.close()
    invalidate_runtime_caches("discovered_tenants", "tenant_activity")
    previous_label = f"partner_id={previous_partner_id}" if previous_partner_id else "directo"
    target_label = f"partner_id={partner_id}" if partner_id else "directo"
    audit_log(
        "tenant.reassign_commercial_partner",
        "tenant",
        slug,
        target_domain,
        f"from={previous_label} to={target_label}; tenant_requests y ledger histórico no modificados",
        actor=user,
    )
    set_notice(f"Atribución comercial de {slug} actualizada: {previous_label} → {target_label}.")
    return admin_tenant_return(slug)


@app.post("/admin/tenants/<slug>/module-entitlements")
def admin_grant_tenant_module(slug: str):
    user = require_admin_access()
    tenant_slug = sanitize_slug(slug)
    module_slug = sanitize_slug(request.form.get("module_slug", ""))
    if tenant_slug == "" or module_slug == "":
        return "Tenant y módulo requeridos", 400
    conn = db()
    try:
        module = next((item for item in grantable_modules_for_channel("direct", conn, include_unpublished=True) if str(item.get("slug") or "") == module_slug), None)
        if not module:
            return "Módulo no disponible para concesión administrativa directa", 400
        tenant = ensure_registry_tenant(conn, tenant_slug)
        if not tenant:
            return "Tenant no encontrado", 404
        tenant_id = int(tenant["id"] or 0)
        billing = module.get("billing", {}) if isinstance(module.get("billing"), dict) else {}
        conn.execute(
            """
            INSERT INTO tenant_module_entitlements (
                tenant_id, module_slug, module_name, module_version, acquisition_channel,
                acquisition_source, amount_cents, currency, status
            ) VALUES (?, ?, ?, ?, 'admin', 'admin_grant', ?, ?, 'active')
            ON DUPLICATE KEY UPDATE
                module_name = VALUES(module_name),
                module_version = VALUES(module_version),
                acquisition_channel = VALUES(acquisition_channel),
                acquisition_source = VALUES(acquisition_source),
                amount_cents = VALUES(amount_cents),
                currency = VALUES(currency),
                status = 'active',
                acquired_at = CURRENT_TIMESTAMP,
                updated_at = CURRENT_TIMESTAMP
            """,
            (
                tenant_id,
                module_slug,
                str(module.get("name") or module_slug),
                str(module.get("version") or "0.0.0"),
                int(billing.get("amount_cents") or 0),
                str(billing.get("currency") or "EUR").upper(),
            ),
        )
        conn.commit()
        ok, detail = sync_tenant_module_entitlements(
            conn,
            tenant_slug=tenant_slug,
            tenant_id=tenant_id,
            actor=user,
            reason=f"Grant admin {module_slug}",
        )
        if not ok:
            return f"No se pudo sincronizar el tenant: {detail}", 502
    finally:
        conn.close()
    set_notice(f"Módulo {module_slug} concedido a {tenant_slug}.")
    return admin_tenant_return(slug)


@app.post("/admin/tenants/<slug>/module-entitlements/<module_slug>/delete")
def admin_revoke_tenant_module(slug: str, module_slug: str):
    user = require_admin_access()
    tenant_slug = sanitize_slug(slug)
    normalized_slug = sanitize_slug(module_slug)
    conn = db()
    try:
        tenant = ensure_registry_tenant(conn, tenant_slug)
        if not tenant:
            return "Tenant no encontrado", 404
        tenant_id = int(tenant["id"] or 0)
        conn.execute(
            "DELETE FROM tenant_module_entitlements WHERE tenant_id = ? AND module_slug = ?",
            (tenant_id, normalized_slug),
        )
        conn.commit()
        ok, detail = sync_tenant_module_entitlements(
            conn,
            tenant_slug=tenant_slug,
            tenant_id=tenant_id,
            actor=user,
            reason=f"Revoke admin {normalized_slug}",
        )
        if not ok:
            return f"No se pudo sincronizar el tenant: {detail}", 502
    finally:
        conn.close()
    set_notice(f"Módulo {normalized_slug} retirado de {tenant_slug}.")
    return admin_tenant_return(slug)


@app.post("/admin/request/<int:req_id>/approve")
def approve_request(req_id: int):
    require_admin_access()
    set_notice("La aprobación manual fue retirada: Stripe inicia automáticamente el provisioning al completar Checkout.")
    return redirect(url_for("admin_dashboard", tab="requests"))


@app.post("/admin/request/<int:req_id>/reject")
def reject_request(req_id: int):
    require_admin_access()
    set_notice("El rechazo manual fue retirado. Usa cancelación o soporte solo cuando exista una incidencia real.")
    return redirect(url_for("admin_dashboard"))


@app.post("/admin/request/<int:req_id>/delete")
def delete_request(req_id: int):
    user = require_admin_access()
    conn = db()
    conn.execute("DELETE FROM tenant_requests WHERE id = ?", (req_id,))
    conn.commit()
    conn.close()
    invalidate_runtime_caches("discovered_tenants", "tenant_activity")
    audit_log("request.delete", "request", str(req_id), "", "Solicitud eliminada", actor=user)
    return redirect(url_for("admin_dashboard"))


@app.post("/admin/request/<int:req_id>/retry-provision")
def admin_retry_request_provision(req_id: int):
    user = require_admin_access()
    conn = db()
    request_row = conn.execute("SELECT * FROM tenant_requests WHERE id = ? LIMIT 1", (req_id,)).fetchone()
    if not request_row:
        conn.close()
        return "Solicitud no encontrada", 404
    try:
        job_id, cleanup_ok, _cleanup_detail = retry_failed_tenant_provision(
            conn,
            request_row,
            owner_user_id=int(user.get("id") or 0),
            owner_role=normalize_role(user.get("role")),
            progress_note="Reintento manual programado por administración.",
        )
    except ValueError as exc:
        conn.close()
        return str(exc), 400
    conn.commit()
    conn.close()
    invalidate_runtime_caches("discovered_tenants", "tenant_activity")
    item = row_to_dict(request_row)
    audit_log(
        "request.retry_provision",
        "tenant_request",
        str(req_id),
        str(item.get("slug") or ""),
        f"job_id={job_id}; cleanup_ok={1 if cleanup_ok else 0}",
        actor=user,
    )
    set_notice(f"Reintento manual encolado para {item.get('slug')}.")
    return redirect(url_for("admin_dashboard", tab="operations", ops="failed"))


@app.post("/admin/request/<int:req_id>/release-slug")
def admin_release_request_slug(req_id: int):
    user = require_admin_access()
    conn = db()
    request_row = conn.execute("SELECT * FROM tenant_requests WHERE id = ? LIMIT 1", (req_id,)).fetchone()
    if not request_row:
        conn.close()
        return "Solicitud no encontrada", 404
    item = row_to_dict(request_row)
    if str(item.get("provision_status") or "").strip().lower() != "failed":
        conn.close()
        return "Solo se puede liberar el slug de una solicitud fallida.", 400
    slug = sanitize_slug(str(item.get("slug") or ""))
    latest_job = conn.execute(
        """
        SELECT status
        FROM background_jobs
        WHERE request_id = ? AND job_type = 'tenant_provision'
        ORDER BY id DESC
        LIMIT 1
        """,
        (req_id,),
    ).fetchone()
    if latest_job and str(latest_job["status"] or "").strip().lower() in {"queued", "running"}:
        conn.close()
        return "No se puede liberar el slug mientras haya un provisioning en curso.", 400
    cleanup_ok, cleanup_detail = cleanup_failed_tenant_artifacts(conn, slug, req_id)
    conn.execute(
        "UPDATE tenant_requests SET status = 'failed', provision_status = 'failed', notes = ? WHERE id = ?",
        (f"{str(item.get('notes') or '').strip()}\nSlug liberado manualmente. {cleanup_detail}".strip()[:2000], req_id),
    )
    conn.execute("UPDATE tenant_invitations SET request_id = NULL, accepted_slug = NULL WHERE request_id = ?", (req_id,))
    conn.commit()
    conn.close()
    invalidate_runtime_caches("discovered_tenants", "tenant_activity")
    audit_log(
        "request.release_slug",
        "tenant_request",
        str(req_id),
        slug,
        f"cleanup_ok={1 if cleanup_ok else 0}; {cleanup_detail[:300]}",
        actor=user,
    )
    set_notice(f"Slug liberado para {slug}.")
    return redirect(url_for("admin_dashboard", tab="operations", ops="failed"))


@app.post("/admin/requests/delete-all")
def delete_all_requests():
    user = require_admin_access()
    conn = db()
    conn.execute("DELETE FROM tenant_requests")
    conn.commit()
    conn.close()
    invalidate_runtime_caches("discovered_tenants", "tenant_activity")
    audit_log("request.delete_all", "request", "", "", "Cola de solicitudes vaciada", actor=user)
    return redirect(url_for("admin_dashboard"))


@app.post("/admin/tenants/<slug>/<action>")
def tenant_admin_action(slug: str, action: str):
    user = require_admin_access()
    if action not in {"start", "stop", "restart"}:
        abort(404)
    resolved_slug = resolve_tenant_slug(slug)
    ok, detail = tenant_action(STACK_ROOT, resolved_slug, action)
    if not ok:
        return f"Error {action} {resolved_slug or slug}: {detail}", 400
    conn = db()
    if action == "stop":
        conn.execute("UPDATE tenants SET status='stopped' WHERE slug=?", (resolved_slug,))
    elif action == "start" or action == "restart":
        conn.execute("UPDATE tenants SET status='active' WHERE slug=?", (resolved_slug,))
    elif action == "delete":
        conn.execute("UPDATE tenants SET status='deleted' WHERE slug=?", (resolved_slug,))
    conn.commit()
    conn.close()
    invalidate_runtime_caches("discovered_tenants", "tenant_activity")
    audit_log("tenant.action", "tenant", resolved_slug or slug, "", f"action={action}", actor=user)
    return admin_tenant_return(resolved_slug or slug)


@app.post("/admin/tenants/<slug>/approval/<decision>")
def tenant_admin_approval(slug: str, decision: str):
    require_admin_access()
    set_notice("La aprobación manual de tenants fue retirada. El ciclo comercial se gobierna por Checkout, facturación y soporte.")
    return redirect(url_for("admin_dashboard"))


@app.post("/admin/tenants/<slug>/purge")
def tenant_admin_purge(slug: str):
    user = require_admin_access()

    conn = db()
    tenant = find_tenant_record(conn, slug)
    resolved_slug = resolve_tenant_slug(slug)
    if tenant:
        resolved_slug = sanitize_slug(str(tenant["slug"]))
    elif resolved_slug:
        tenant = ensure_registry_tenant(conn, resolved_slug)
    if not tenant:
        raw = (slug or "").strip().lower()
        direct = sanitize_slug(raw)
        conn.execute("DELETE FROM tenant_requests WHERE LOWER(slug) IN (?, ?) OR LOWER(domain) IN (?, ?)", (raw, direct, raw, f"{direct}.{TENANT_DOMAIN_SUFFIX}".lower()))
        conn.execute("DELETE FROM tenants WHERE LOWER(slug) IN (?, ?) OR LOWER(domain) IN (?, ?)", (raw, direct, raw, f"{direct}.{TENANT_DOMAIN_SUFFIX}".lower()))
        conn.commit()
        conn.close()
        invalidate_runtime_caches("discovered_tenants", "tenant_activity")
        audit_log("tenant.purge_orphan", "tenant", direct or raw, "", "Tenant huérfano purgado de registro", actor=user)
        return redirect(url_for("admin_dashboard"))
    request_id = tenant["request_id"] if "request_id" in tenant.keys() else None

    approval_status = str(tenant["approval_status"] or "pending").strip().lower()
    if approval_status == "accepted":
        conn.close()
        return "No se puede purgar un tenant aceptado desde esta acción.", 400

    conn.execute(
        "UPDATE tenants SET approval_status='rejected', billing_status='pending' WHERE slug=?",
        (resolved_slug,),
    )
    conn.execute(
        "UPDATE tenant_requests SET approval_status='rejected', status='rejected' WHERE slug=?",
        (resolved_slug,),
    )
    conn.commit()
    conn.close()

    discovered = next((item for item in discover_tenants(STACK_ROOT) if str(item.get("slug", "")) == resolved_slug), None)
    current_status = str((discovered or {}).get("status") or "").strip().lower()

    if current_status == "running":
        ok, detail = tenant_action(STACK_ROOT, resolved_slug, "stop")
        if not ok:
            return f"Error purge {resolved_slug}: no se pudo detener antes de borrar. {detail}", 400

    ok, detail = tenant_action(STACK_ROOT, resolved_slug, "delete")
    if not ok and "Tenant no encontrado" not in detail:
        return f"Error purge {resolved_slug}: {detail}", 400

    conn = db()
    if request_id:
        conn.execute("DELETE FROM tenant_requests WHERE id = ?", (request_id,))
    else:
        conn.execute("DELETE FROM tenant_requests WHERE slug = ?", (resolved_slug,))
    conn.execute("DELETE FROM tenants WHERE slug = ?", (resolved_slug,))
    conn.commit()
    conn.close()
    invalidate_runtime_caches("discovered_tenants", "tenant_activity")
    audit_log("tenant.purge", "tenant", resolved_slug, "", "Tenant purgado", actor=user)
    return redirect(url_for("admin_dashboard"))


@app.post("/admin/support/backup")
def admin_support_backup():
    user = require_admin_access()
    slug = sanitize_slug(request.form.get("slug", ""))
    if slug == "":
        return "Slug requerido", 400
    ok, detail = create_tenant_backup(STACK_ROOT, slug)
    audit_log(
        "tenant.backup",
        "tenant",
        slug,
        slug,
        ("OK: " if ok else "FAIL: ") + detail[:1500],
        actor=user,
    )
    set_notice("Backup completado" if ok else f"Backup falló: {detail[:250]}")
    if not ok:
        return redirect(url_for("admin_dashboard", tab="support", slug=slug))
    return redirect(url_for("admin_dashboard", tab="support", slug=slug))


@app.post("/admin/support/rotate-db-password")
def admin_support_rotate_db_password():
    user = require_admin_access()
    slug = sanitize_slug(request.form.get("slug", ""))
    new_password = request.form.get("new_password", "").strip() or secrets.token_urlsafe(18)
    if slug == "":
        return "Slug requerido", 400
    ok, detail = rotate_tenant_db_password(STACK_ROOT, slug, new_password)
    audit_log(
        "tenant.rotate_db_password",
        "tenant",
        slug,
        slug,
        ("OK: " if ok else "FAIL: ") + detail[:1500],
        actor=user,
    )
    set_notice("DB password rotada correctamente." if ok else f"Rotación falló: {detail[:250]}")
    if not ok:
        return redirect(url_for("admin_dashboard", tab="support", slug=slug))
    return redirect(url_for("admin_dashboard", tab="support", slug=slug))


@app.post("/admin/support/update-domain")
def admin_support_update_domain():
    user = require_admin_access()
    slug = sanitize_slug(request.form.get("slug", ""))
    domain = (request.form.get("domain", "") or "").strip().lower()
    app_url = (request.form.get("app_url", "") or "").strip()
    if slug == "":
        return "Slug requerido", 400
    ok, detail = update_tenant_domain_settings(STACK_ROOT, slug, domain, app_url)
    if ok:
        conn = db()
        tenant = ensure_registry_tenant(conn, slug)
        if tenant:
            conn.execute("UPDATE tenants SET domain = ? WHERE slug = ?", (domain, slug))
            conn.execute("UPDATE tenant_requests SET domain = ? WHERE slug = ?", (domain, slug))
            conn.commit()
        conn.close()
        invalidate_runtime_caches("discovered_tenants", "tenant_activity")
    audit_log(
        "tenant.update_domain",
        "tenant",
        slug,
        domain,
        ("OK: " if ok else "FAIL: ") + detail[:1500],
        actor=user,
    )
    set_notice("Dominio actualizado" if ok else f"Cambio de dominio falló: {detail[:250]}")
    return redirect(url_for("admin_dashboard", tab="support", slug=slug))


@app.post("/admin/support/restore")
def admin_support_restore():
    user = require_admin_access()
    source_slug = sanitize_slug(request.form.get("source_slug", ""))
    backup_name = (request.form.get("backup_name", "") or "").strip()
    target_slug = sanitize_slug(request.form.get("target_slug", ""))
    target_port = (request.form.get("target_port", "") or "").strip()
    image_tag = (request.form.get("image_tag", "") or "").strip()
    if source_slug == "" or backup_name == "" or target_slug == "":
        return "Faltan datos para restore", 400
    ok, detail = restore_tenant_backup(STACK_ROOT, backup_name, target_slug, target_port, image_tag)
    if ok:
        summary = tenant_support_summary(STACK_ROOT, target_slug)
        if summary:
            conn = db()
            upsert_tenant_registry(
                conn,
                partner_id=0,
                slug=target_slug,
                domain=str(summary.get("domain") or f"{target_slug}.{TENANT_DOMAIN_SUFFIX}"),
                status="active",
                request_id=None,
                approval_status="pending",
                billing_status="pending",
                notes="Tenant restaurado desde backup",
                overwrite_domain=True,
                overwrite_notes=True,
            )
            conn.commit()
            conn.close()
    audit_log(
        "tenant.restore_backup",
        "tenant",
        target_slug,
        backup_name,
        ("OK: " if ok else "FAIL: ") + detail[:1500],
        actor=user,
    )
    set_notice("Restore completado" if ok else f"Restore falló: {detail[:250]}")
    invalidate_runtime_caches("discovered_tenants", "tenant_activity")
    return redirect(url_for("admin_dashboard", tab="support", slug=source_slug if not ok else target_slug))


@app.post("/admin/demos/create")
def admin_create_demo():
    user = require_admin_access()
    ok, detail, demo = create_demo_for_actor(user)
    if ok and demo:
        set_notice(f"Demo en cola: https://{demo['domain']} | login: {demo['admin_email']} | job #{demo['job_id']}. Las credenciales se enviarán por correo cuando esté lista.")
        audit_log("demo.queue", "demo", demo["slot"], demo["domain"], f"Demo encolada job={demo['job_id']}", actor=user)
    else:
        set_notice(f"Creación demo falló: {detail[:250]}")
        audit_log("demo.create_failed", "demo", "", "", detail[:1500], actor=user)
    return redirect(url_for("admin_dashboard", tab="demos"))


@app.post("/admin/demos/<int:demo_id>/purge")
def admin_purge_demo(demo_id: int):
    user = require_admin_access()
    ok, detail = purge_demo_record(user, demo_id)
    set_notice("Demo purgada" if ok else f"Purga demo falló: {detail[:250]}")
    audit_log("demo.purge", "demo", str(demo_id), "", ("OK: " if ok else "FAIL: ") + detail[:1500], actor=user)
    return redirect(url_for("admin_dashboard", tab="demos"))


@app.post("/admin/demos/<int:demo_id>/retry-cleanup")
def admin_retry_demo_cleanup(demo_id: int):
    user = require_admin_access()
    ok, detail = retry_demo_cleanup(user, demo_id)
    set_notice("Reintento de limpieza completado" if ok else f"Reintento falló: {detail[:250]}")
    audit_log("demo.retry_cleanup", "demo", str(demo_id), "", ("OK: " if ok else "FAIL: ") + detail[:1500], actor=user)
    return redirect(url_for("admin_dashboard", tab="demos", demo_status="failed"))


@app.post("/admin/commissions/generate")
def admin_generate_commissions():
    user = require_admin_access()
    period_month = normalize_period_month(request.form.get("period_month", ""))
    conn = db()
    try:
        result = generate_commission_ledger_for_period(conn, period_month)
    finally:
        conn.close()
    set_notice(
        f"Ledger generado para {result['period_month']}: {result['created']} creados, {result['updated']} actualizados"
    )
    audit_log(
        "commission.generate",
        "commission_ledger",
        result["period_month"],
        result["period_month"],
        f"created={result['created']} updated={result['updated']}",
        actor=user,
    )
    return redirect(url_for("admin_dashboard", tab="commissions", period_month=result["period_month"]))


@app.post("/admin/commissions/<int:ledger_id>/mark-paid")
def admin_mark_commission_paid(ledger_id: int):
    user = require_admin_access()
    conn = db()
    row = conn.execute("SELECT * FROM partner_commission_ledger WHERE id = ? LIMIT 1", (ledger_id,)).fetchone()
    if not row:
        conn.close()
        return "Liquidación no encontrada", 404
    period_month = str(row["period_month"] or "")
    conn.execute(
        "UPDATE partner_commission_ledger SET status = 'paid', paid_at = ? WHERE id = ?",
        (now_utc_iso(), ledger_id),
    )
    conn.commit()
    conn.close()
    set_notice("Liquidación marcada como pagada")
    audit_log("commission.mark_paid", "commission_ledger", str(ledger_id), period_month, "Marcada pagada", actor=user)
    return redirect(url_for("admin_dashboard", tab="commissions", period_month=period_month))


@app.get("/admin/commissions/export")
def admin_export_commissions():
    user = require_admin_access()
    period_month = normalize_period_month(request.args.get("period_month", ""))
    conn = db()
    try:
        rows = list_commission_ledger_rows(conn, "WHERE l.period_month = ?", (period_month,))
    finally:
        conn.close()
    lines = [
        "period_month,partner_name,partner_email,tier,direct_billable_active,indirect_billable_active,amount_direct,amount_indirect,amount_total,status"
    ]
    for item in rows:
        values = [
            item.get("period_month", ""),
            item.get("partner_name", ""),
            item.get("partner_email", ""),
            item.get("tier", ""),
            str(item.get("direct_billable_active", 0)),
            str(item.get("indirect_billable_active", 0)),
            str(item.get("amount_direct", 0)),
            str(item.get("amount_indirect", 0)),
            str(item.get("amount_total", 0)),
            item.get("status", ""),
        ]
        escaped = ['"' + str(value).replace('"', '""') + '"' for value in values]
        lines.append(",".join(escaped))
    audit_log("commission.export_admin", "commission_ledger", period_month, period_month, f"rows={len(rows)}", actor=user)
    return Response(
        "\n".join(lines),
        mimetype="text/csv",
        headers={"Content-Disposition": f"attachment; filename=commissions_{period_month}.csv"},
    )


@app.post("/admin/users")
def admin_create_user_account():
    actor = require_superadmin()
    account_type = str(request.form.get("account_type") or "").strip().lower()
    if account_type not in {"customer", "partner", "admin_global"}:
        return "Grupo de cuenta inválido", 400

    display_name = str(request.form.get("display_name") or "").strip()
    email = str(request.form.get("email") or "").strip().lower()
    phone = normalize_phone(request.form.get("phone", ""))
    provided_password = str(request.form.get("password") or "").strip()
    if display_name == "" or email == "" or "@" not in email:
        return "Nombre y email válido son obligatorios", 400
    if provided_password and len(provided_password) < 10:
        return "La contraseña manual debe tener al menos 10 caracteres", 400

    tier = normalize_partner_tier(request.form.get("tier", "bronze"))
    try:
        parent_partner_id = int(str(request.form.get("parent_partner_id") or "0"))
    except ValueError:
        return "Partner jefe inválido", 400
    if account_type != "partner":
        parent_partner_id = 0
    if parent_partner_id > 0:
        return "La jerarquía Partner sólo se conserva como histórico y no admite asignaciones nuevas.", 400

    temp_password = provided_password or secrets.token_urlsafe(12)
    conn = db()
    partner_id = 0
    try:
        if conn.execute("SELECT id FROM users WHERE email = ? LIMIT 1", (email,)).fetchone():
            return "Ya existe una cuenta con ese email", 400
        if account_type == "partner":
            if conn.execute("SELECT id FROM partners WHERE contact_email = ? LIMIT 1", (email,)).fetchone():
                return "Ya existe un perfil partner con ese email", 400
            partner_cursor = conn.execute(
                """
                INSERT INTO partners (
                    name, contact_email, contact_name, mobile_phone,
                    tier, parent_partner_id, is_channel_active, status
                ) VALUES (?, ?, ?, ?, ?, ?, 1, 'active')
                """,
                (display_name, email, display_name, phone or None, tier, parent_partner_id or None),
            )
            partner_id = int(partner_cursor.lastrowid or 0)

        primary_role = account_type
        user_cursor = conn.execute(
            "INSERT INTO users (email, password_hash, role, partner_id, is_active) VALUES (?, ?, ?, ?, 1)",
            (email, generate_password_hash(temp_password), primary_role, partner_id or None),
        )
        user_id = int(user_cursor.lastrowid or 0)
        conn.execute(
            "INSERT IGNORE INTO control_plane_user_roles (user_id, role, granted_by_user_id) VALUES (?, ?, ?)",
            (user_id, primary_role, int(actor.get("id") or 0) or None),
        )
        if account_type == "customer":
            conn.execute(
                "INSERT INTO control_plane_customer_profiles (user_id, display_name, phone) VALUES (?, ?, ?)",
                (user_id, display_name, phone or None),
            )
        conn.commit()
    except Exception:
        conn.rollback()
        raise
    finally:
        conn.close()

    account_label = {"customer": "cliente", "partner": f"partner {tier}", "admin_global": "administración global"}[account_type]
    sent_ok, sent_msg = smtp_send_from_tools(
        email,
        "Tu acceso a NEXGestion Control Plane",
        "\n".join(
            [
                f"Hola {display_name},",
                "",
                f"Se ha creado tu cuenta de {account_label}.",
                f"URL: {control_plane_public_url()}",
                f"Login: {email}",
                f"Password temporal: {temp_password}",
                "",
                "Cambia la contraseña después del primer acceso.",
            ]
        ),
    )
    audit_log(
        "user.create_account",
        "user",
        str(user_id),
        email,
        f"account_type={account_type}; partner_id={partner_id}; tier={tier if partner_id else '-'}; email={'sent' if sent_ok else 'failed'}",
        actor=actor,
    )
    if sent_ok:
        set_notice(f"Cuenta {account_label} creada y acceso enviado a {email}.")
    else:
        set_notice(f"Cuenta {account_label} creada, pero no se pudo enviar el acceso: {sent_msg[:180]}")
    return redirect(url_for("admin_dashboard", tab="users", account_type=admin_account_capability(primary_role)))


@app.post("/admin/users/<int:user_id>/courtesy")
def admin_assign_partner_courtesy(user_id: int):
    actor = require_superadmin()
    if not control_plane_csrf_valid(request.form.get("_csrf", "")):
        abort(400, "Token de seguridad inválido.")
    conn = db()
    try:
        user_row = conn.execute("SELECT * FROM users WHERE id=? AND role='partner' AND is_active=1 LIMIT 1", (user_id,)).fetchone()
        if not user_row:
            abort(404)
        tenant = assign_existing_tenant_as_partner_courtesy(
            conn,
            user=row_to_dict(user_row),
            tenant_slug=str(request.form.get("tenant_slug") or ""),
        )
        conn.commit()
    except ValueError as exc:
        conn.rollback()
        set_notice(str(exc))
        return redirect(url_for("admin_user_detail", user_id=user_id))
    finally:
        conn.close()
    audit_log("admin.partner_courtesy_assigned", "tenant", str(tenant["tenant_id"]), str(tenant["slug"]), "Cortesía administrativa existente asignada al Partner.", actor=actor)
    set_notice("CRM de cortesía existente asignado al Partner, sin cobro.")
    return redirect(url_for("admin_user_detail", user_id=user_id))


@app.post("/admin/users/<int:user_id>/tenant-attributions")
def admin_assign_partner_tenant_attribution(user_id: int):
    actor = require_superadmin()
    if not control_plane_csrf_valid(request.form.get("_csrf", "")):
        abort(400, "Token de seguridad inválido.")
    slug = sanitize_slug(str(request.form.get("tenant_slug") or ""))
    if slug == "":
        return "Selecciona un CRM de cliente.", 400
    conn = db()
    try:
        partner_user = conn.execute(
            "SELECT id,partner_id FROM users WHERE id=? AND role='partner' AND is_active=1 LIMIT 1",
            (user_id,),
        ).fetchone()
        if not partner_user or int(partner_user["partner_id"] or 0) <= 0:
            abort(404)
        tenant = conn.execute(
            """
            SELECT t.id,t.slug,t.domain,t.partner_id
            FROM tenants t
            LEFT JOIN tenant_requests tr ON tr.id=t.request_id
            LEFT JOIN partner_courtesy_tenants pct ON pct.tenant_request_id=tr.id
            WHERE t.slug=?
              AND COALESCE(t.partner_id,0)=0
              AND COALESCE(t.status,'') != 'deleted'
              AND COALESCE(tr.commercial_regime,'') NOT IN ('partner_courtesy')
              AND pct.id IS NULL
            FOR UPDATE
            """,
            (slug,),
        ).fetchone()
        if not tenant:
            return "El CRM seleccionado no está disponible para atribución manual.", 400
        partner_id = int(partner_user["partner_id"])
        conn.execute("UPDATE tenants SET partner_id=? WHERE id=?", (partner_id, int(tenant["id"])))
        conn.commit()
    finally:
        conn.close()
    audit_log(
        "tenant.assign_commercial_partner_manual",
        "tenant",
        slug,
        str(tenant["domain"] or ""),
        f"partner_id={partner_id}; tenant_requests, ownership, billing y accesos no modificados",
        actor=actor,
    )
    set_notice(f"CRM {slug} atribuido comercialmente al Partner. No se modificaron titularidad, cobro ni acceso.")
    return redirect(url_for("admin_user_detail", user_id=user_id))


@app.post("/admin/users/global")
def create_global_admin():
    user = require_superadmin()
    email = request.form.get("email", "").strip().lower()
    password = request.form.get("password", "").strip()
    if not email or not password:
        return "Email y password requeridos", 400

    conn = db()
    existing = conn.execute("SELECT id FROM users WHERE email = ? LIMIT 1", (email,)).fetchone()
    if existing:
        conn.close()
        return "Ya existe un usuario con ese email", 400
    conn.execute(
        "INSERT INTO users (email, password_hash, role, is_active) VALUES (?, ?, ?, 1)",
        (email, generate_password_hash(password), "admin_global"),
    )
    conn.commit()
    conn.close()
    audit_log("user.create_global", "user", email, email, "role=admin_global", actor=user)
    return redirect(url_for("admin_dashboard", tab="users"))


@app.post("/admin/users/<int:user_id>/toggle-status")
def toggle_user_status(user_id: int):
    actor = require_superadmin()
    conn = db()
    target = conn.execute("SELECT * FROM users WHERE id = ? LIMIT 1", (user_id,)).fetchone()
    if not target:
        conn.close()
        return "Usuario no encontrado", 404
    if int(target["id"]) == int(actor["id"]):
        conn.close()
        return "No puedes desactivarte a ti mismo", 400
    is_partner = normalize_role(target["role"]) == "partner" and int(target["partner_id"] or 0) > 0
    if is_partner and bool(int(target["is_active"] if "is_active" in target.keys() else 1)):
        partner_id = int(target["partner_id"] or 0)
        conversion = convert_partner_courtesy_to_direct_trial(conn, partner_id=partner_id, owner_user_id=int(target["id"]))
        conn.execute("UPDATE users SET role='customer',is_active=1 WHERE id=?", (user_id,))
        conn.execute("UPDATE partners SET status='pending',is_channel_active=0 WHERE id=?", (partner_id,))
        next_status = 1
        transition_detail = f"partner_to_customer=1; courtesy_conversion={conversion['reason'] if not conversion['converted'] else 'started'}"
    else:
        next_status = 0 if bool(int(target["is_active"] if "is_active" in target.keys() else 1)) else 1
        conn.execute("UPDATE users SET is_active = ? WHERE id = ?", (next_status, user_id))
        transition_detail = f"is_active={next_status}"
    conn.commit()
    conn.close()
    audit_log(
        "user.toggle_status",
        "user",
        str(user_id),
        str(target["email"]),
        transition_detail,
        actor=actor,
    )
    if is_partner and next_status:
        set_notice(f"Partner desactivado como canal. {target['email']} conserva su cuenta cliente y su CRM inicia una prueba directa de 14 días si tenía cortesía.")
    else:
        set_notice(f"Usuario {target['email']} {'activado' if next_status else 'desactivado'}.")
    return admin_user_return(user_id)


@app.post("/admin/users/<int:user_id>/reset-password")
def reset_user_password(user_id: int):
    actor = require_superadmin()
    conn = db()
    target = conn.execute("SELECT * FROM users WHERE id = ? LIMIT 1", (user_id,)).fetchone()
    if not target:
        conn.close()
        return "Usuario no encontrado", 404
    temp_password = secrets.token_urlsafe(10)
    conn.execute(
        "UPDATE users SET password_hash = ?, is_active = 1 WHERE id = ?",
        (generate_password_hash(temp_password), user_id),
    )
    conn.commit()
    conn.close()
    sent_ok, sent_msg = smtp_send_from_tools(
        str(target["email"]),
        "Restablecimiento acceso NEXGestion Control Plane",
        "\n".join(
            [
                "Se ha restablecido tu acceso al control plane.",
                f"Login: {target['email']}",
                f"Password temporal: {temp_password}",
                "Recomendacion: cambiar password tras primer acceso.",
            ]
        ),
    )
    audit_log(
        "user.reset_password",
        "user",
        str(user_id),
        str(target["email"]),
        "Password restablecida",
        actor=actor,
    )
    if sent_ok:
        set_notice(f"Password restablecida y enviada a {target['email']}.")
        return admin_user_return(user_id)
    return "La contraseña se restableció, pero no se pudo enviar el correo. Revisa SMTP y solicita un nuevo restablecimiento.", 502


@app.get("/partner")
def partner_dashboard():
    user = require_auth()
    if normalize_role(user["role"]) != "partner":
        abort(403)
    demo_status = (request.args.get("demo_status", "all") or "all").strip().lower()
    if demo_status not in {"all", "creating", "active", "expired", "failed", "purged"}:
        demo_status = "all"
    operations_segment = (request.args.get("ops", "open") or "open").strip().lower()
    if operations_segment not in {"all", "open", "checkout", "provision", "failed", "live", "closed"}:
        operations_segment = "open"
    partner_tab = (request.args.get("tab", "summary") or "summary").strip().lower()
    if partner_tab == "referrals":
        partner_tab = "onboarding"
    if partner_tab not in {"summary", "onboarding", "demos", "commissions", "tools"}:
        partner_tab = "summary"
    queue_page_raw = request.args.get("queue_page", "1")
    conn = db()
    pid = safe_int(user.get("partner_id"))
    invitations: list[dict[str, Any]] = []
    req_rows: list[Any] = []
    billing_offers: list[Any] = []
    tenant_registry: list[Any] = []
    tenant_entitlement_map: dict[str, list[dict[str, Any]]] = {}
    demos_all: list[dict[str, Any]] = []
    active_demo_count = 0
    try:
        invitations = list_partner_invitations(conn, pid)
    except Exception:
        app.logger.exception("Error cargando invitaciones del partner %s", pid)
    try:
        req_rows = conn.execute(
            """
            SELECT tr.*,
                   ti.id AS invitation_id,
                   ti.recipient_email AS invitation_recipient_email
            FROM tenant_requests tr
            LEFT JOIN tenant_invitations ti ON ti.request_id = tr.id
            WHERE tr.partner_id = ?
            ORDER BY tr.id DESC
            """,
            (pid,),
        ).fetchall()
    except Exception:
        app.logger.exception("Error cargando tenant_requests del partner %s", pid)
    try:
        billing_offers = conn.execute(
            """
            SELECT bo.*, bs.service_code
            FROM billing_offers bo
            INNER JOIN billing_services bs ON bs.id = bo.billing_service_id
            WHERE bo.status = 'published' AND bo.sales_channel = 'partner' AND bs.service_kind = 'crm_base'
            ORDER BY bo.amount_cents ASC, bo.id DESC
            """
        ).fetchall()
    except Exception:
        app.logger.exception("Error cargando billing_offers partner del partner %s", pid)
    partner_modules = [item for item in load_module_catalog(conn) if "partner" in item["billing"].get("channels", [])]
    try:
        # El catálogo CRM no depende de que el perfil comercial esté completo.
        # partner_checkout_catalog() aplica bronze cuando no puede resolver el nivel.
        checkout_catalog = partner_checkout_catalog(conn, pid)
    except Exception:
        app.logger.exception("Error cargando checkout_catalog del partner %s", pid)
        checkout_catalog = {"offers": [], "modules": [], "tier": "bronze", "base_offer_source": "none"}
    reqs = []
    for row in req_rows:
        item = row_to_dict(row)
        item["source_label"] = request_source_label(item.get("source_type"))
        reqs.append(item)
    request_operations = build_request_operations(reqs, latest_background_jobs_for_requests(conn, reqs))
    operation_counts = operation_segment_counts(request_operations)
    filtered_request_operations = [item for item in request_operations if operation_segment_matches(item, operations_segment)]
    try:
        tenant_registry = conn.execute("SELECT * FROM tenants WHERE partner_id = ? ORDER BY id DESC", (pid,)).fetchall()
    except Exception:
        app.logger.exception("Error cargando tenants del partner %s", pid)
    try:
        tenant_entitlement_map = tenant_entitlement_summary_map(conn, partner_id=pid)
    except Exception:
        app.logger.exception("Error cargando entitlements de tenants del partner %s", pid)
    try:
        tenant_custom_module_activity = partner_custom_module_activity_map(conn, pid)
    except Exception:
        app.logger.exception("Error cargando auditoría de módulos custom del partner %s", pid)
    try:
        demos_all = list_demo_rows(conn, "WHERE d.partner_id = ?", (pid,), include_credentials=True)
        active_demo_count = active_partner_demo_count(conn, pid)
    except Exception:
        app.logger.exception("Error cargando demos del partner %s", pid)
    partner_profile: dict[str, Any] | None = None
    partner_courtesy: dict[str, Any] | None = None
    child_partners: list[dict[str, Any]] = []
    commission_ledger: list[dict[str, Any]] = []
    queue_jobs: list[dict[str, Any]] = []
    queue_pagination = paginate(1, 0)
    if pid > 0:
        try:
            partner_profile = get_partner_channel_profile(conn, pid)
            partner_courtesy = partner_courtesy_record(conn, pid)
            child_partners = get_partner_children_summary(conn, pid, (partner_profile or {}).get("tier"))
            commission_ledger = list_commission_ledger_rows(conn, "WHERE l.partner_id = ?", (pid,))
        except Exception:
            app.logger.exception("Error cargando contexto comercial del partner %s", pid)
    else:
        app.logger.warning("Login partner sin partner_id valido para usuario %s", user.get("email"))
    commission_ledger_totals_data = commission_ledger_totals(commission_ledger)
    tenants = enrich_tenants_with_registry(get_cached_discovered_tenants(), tenant_registry)
    tenants = [tenant for tenant in tenants if safe_int(tenant.get("partner_id")) == pid]
    tenants = enrich_partner_direct_tenants(conn, tenants, pid)
    tenant_slugs = {
        sanitize_slug(str(tenant.get("slug") or ""))
        for tenant in tenants
        if sanitize_slug(str(tenant.get("slug") or ""))
    }
    invitation_slugs = {
        sanitize_slug(str(invitation.get("request_slug") or ""))
        for invitation in invitations
        if str(invitation.get("status") or "").strip().lower() not in {"accepted", "revoked", "expired"}
        and sanitize_slug(str(invitation.get("request_slug") or ""))
    }
    partner_client_rows = [
        {
            "kind": "onboarding",
            "name": invitation.get("recipient_name") or "Titular pendiente",
            "email": invitation.get("recipient_email") or "",
            "slug": invitation.get("request_slug") or "-",
            "status": invitation.get("status") or "pending",
            "runtime_status": "",
            "deadline_label": "Pendiente de registro",
            "deadline_tone": "pending",
            "next_milestone": "-",
            "crm_url": "",
            "invitation_id": invitation.get("id"),
        }
        for invitation in invitations
        if not (
            str(invitation.get("status") or "").strip().lower() == "accepted"
            and sanitize_slug(str(invitation.get("request_slug") or "")) in tenant_slugs
        )
    ]
    partner_client_rows.extend(
        {
            "kind": "attributed",
            "name": tenant.get("business_name") or tenant.get("slug") or "CRM atribuido",
            "email": tenant.get("admin_email") or "",
            "slug": tenant.get("slug") or "-",
            "status": tenant.get("client_billing_status") or tenant.get("billing_status") or tenant.get("status") or "unknown",
            "runtime_status": tenant.get("runtime_status") or "",
            "deadline_label": tenant.get("client_deadline_label") or "",
            "deadline_tone": tenant.get("client_deadline_tone") or "unknown",
            "next_milestone": tenant.get("client_next_milestone") or "-",
            "crm_url": tenant.get("app_url") or "",
            "invitation_id": 0,
        }
        for tenant in tenants
        if sanitize_slug(str(tenant.get("slug") or "")) not in invitation_slugs
    )
    for client in partner_client_rows:
        slug = sanitize_slug(str(client.get("slug") or ""))
        client["customer_access_url"] = (
            f"{control_plane_public_url().rstrip('/')}{url_for('customer_access_request')}?{urlencode({'slug': slug})}"
            if slug else ""
        )
    tenant_stage_summary = tenant_stage_counts(tenants)
    try:
        queue_jobs, queue_pagination = list_background_jobs(conn, page_raw=queue_page_raw, partner_id=pid, public_details=True)
    except Exception:
        app.logger.exception("Error cargando background_jobs del partner %s", pid)
    try:
        partner_grants = list_partner_module_grants(conn, pid)
        partner_assignable_modules = partner_grantable_modules(conn, pid)
    except Exception:
        app.logger.exception("Error cargando grants gratuitos del partner %s", pid)
        partner_grants = []
        partner_assignable_modules = []
    network_stage_summary = {
        "trial": sum(int(item.get("tenants_trial") or 0) for item in child_partners),
        "demo": sum(int(item.get("tenants_demo") or 0) for item in child_partners),
        "production": sum(int(item.get("tenants_production") or 0) for item in child_partners),
    }
    try:
        partner_billing = partner_billing_snapshot(conn, pid)
    except Exception:
        app.logger.exception("Error cargando facturación del partner %s", pid)
        partner_billing = {
            "tenants": [],
            "total_monthly_cents": 0,
            "total_monthly_label": format_cents(0),
            "total_one_time_charged_cents": 0,
            "total_one_time_charged_label": format_cents(0),
            "tenant_count": 0,
            "live_tenants": 0,
            "past_due_tenants": 0,
            "load_error": "No se pudo cargar la facturación. Revisa migraciones o tablas de billing.",
        }
    conn.close()
    demo_counts = demo_status_counts(demos_all)
    demos = [item for item in filter_demo_rows_by_status(demos_all, demo_status) if str(item.get("status") or "").strip().lower() != "purged"]
    partner_channel_charts = build_partner_channel_charts(partner_profile, child_partners, tenants, demos_all)
    return render_template(
        "partner_v2.html",
        partner_tab=partner_tab,
        partner_tab_labels={"summary": "Resumen", "onboarding": "Clientes en onboarding", "demos": "Demos", "commissions": "Comisiones", "tools": "Módulos privados"},
        invitations=invitations,
        partner_client_rows=partner_client_rows,
        reqs=reqs,
        tenants=tenants,
        queue_jobs=queue_jobs,
        queue_pagination=queue_pagination,
        request_operations=filtered_request_operations,
        request_operation_counts=operation_counts,
        operations_segment=operations_segment,
        demos=demos,
        partner_profile=partner_profile,
        partner_courtesy=partner_courtesy,
        child_partners=child_partners,
        partner_channel_charts=partner_channel_charts,
        commission_ledger=commission_ledger,
        commission_ledger_totals=commission_ledger_totals_data,
        tenant_stage_summary=tenant_stage_summary,
        network_stage_summary=network_stage_summary,
        demo_counts=demo_counts,
        demo_status=demo_status,
        active_demo_count=active_demo_count,
        demo_limit=3,
        partner_notice_payload=pop_notice_payload(),
        billing_offers=[row_to_dict(row) for row in billing_offers],
        partner_modules=partner_modules,
        partner_module_grants=partner_grants,
        partner_assignable_modules=partner_assignable_modules,
        tenant_entitlement_map=tenant_entitlement_map,
        tenant_custom_module_activity=tenant_custom_module_activity,
        partner_checkout_catalog=checkout_catalog,
        partner_billing=partner_billing,
        tenant_domain_suffix=TENANT_DOMAIN_SUFFIX,
    )


@app.post("/partner/tenants/<slug>/module-entitlements")
def partner_grant_tenant_module(slug: str):
    user = require_auth()
    if normalize_role(user["role"]) != "partner":
        abort(403)
    set_notice("Los módulos se adquieren y gestionan desde la cuenta titular del CRM.")
    return redirect(url_for("partner_dashboard"))

    # Historical implementation retained while legacy entitlements remain
    # auditable; this route no longer mutates tenant rights.
    tenant_slug = sanitize_slug(slug)
    module_slug = sanitize_slug(request.form.get("module_slug", ""))
    partner_id = safe_int(user.get("partner_id"))
    if tenant_slug == "" or module_slug == "":
        return "Tenant y módulo requeridos", 400
    conn = db()
    try:
        tenant = ensure_registry_tenant(conn, tenant_slug)
        if not tenant:
            return "Tenant no encontrado", 404
        if int(tenant["partner_id"] or 0) != partner_id:
            return "No puedes modificar tenants de otro partner", 403
        allowed = partner_granted_module_slugs(conn, partner_id)
        if module_slug not in allowed:
            return "Ese módulo no está autorizado gratis para tu canal", 403
        module = next((item for item in partner_grantable_modules(conn, partner_id) if str(item.get("slug") or "") == module_slug), None)
        if not module:
            return "Módulo no encontrado en tu catálogo gratuito", 404
        tenant_id = int(tenant["id"] or 0)
        billing = module.get("billing", {}) if isinstance(module.get("billing"), dict) else {}
        conn.execute(
            """
            INSERT INTO tenant_module_entitlements (
                tenant_id, module_slug, module_name, module_version, acquisition_channel,
                acquisition_source, amount_cents, currency, status
            ) VALUES (?, ?, ?, ?, 'partner', 'partner_grant', ?, ?, 'active')
            ON DUPLICATE KEY UPDATE
                module_name = VALUES(module_name),
                module_version = VALUES(module_version),
                acquisition_channel = VALUES(acquisition_channel),
                acquisition_source = VALUES(acquisition_source),
                amount_cents = VALUES(amount_cents),
                currency = VALUES(currency),
                status = 'active',
                acquired_at = CURRENT_TIMESTAMP,
                updated_at = CURRENT_TIMESTAMP
            """,
            (
                tenant_id,
                module_slug,
                str(module.get("name") or module_slug),
                str(module.get("version") or "0.0.0"),
                int(billing.get("amount_cents") or 0),
                str(billing.get("currency") or "EUR").upper(),
            ),
        )
        conn.commit()
        ok, detail = sync_tenant_module_entitlements(
            conn,
            tenant_slug=tenant_slug,
            tenant_id=tenant_id,
            actor=user,
            reason=f"Grant partner {module_slug}",
        )
        if not ok:
            return f"No se pudo sincronizar el tenant: {detail}", 502
    finally:
        conn.close()
    set_notice(f"Módulo {module_slug} concedido a {tenant_slug}.")
    return redirect(url_for("partner_dashboard"))


@app.post("/partner/tenants/<slug>/custom-modules")
def partner_upload_custom_module(slug: str):
    user = require_auth()
    if normalize_role(user["role"]) != "partner":
        abort(403)
    tenant_slug = sanitize_slug(slug)
    uploaded = request.files.get("module_zip")
    if tenant_slug == "":
        return "Tenant inválido.", 400
    if uploaded is None:
        return "No se recibió el ZIP del módulo.", 400
    filename = str(uploaded.filename or "").strip().lower()
    if not filename.endswith(".zip"):
        return "El archivo debe ser .zip.", 400

    partner_id = safe_int(user.get("partner_id"))
    temp_path = ""
    conn = db()
    try:
        tenant = ensure_registry_tenant(conn, tenant_slug)
        if not tenant:
            return "Tenant no encontrado", 404
        if int(tenant["partner_id"] or 0) != partner_id:
            return "No puedes subir módulos a tenants de otro partner", 403
        official_slugs = set(module_catalog_index(conn, include_unpublished=True).keys())
        with tempfile.NamedTemporaryFile(prefix="cp_partner_module_", suffix=".zip", delete=False) as tmp:
            uploaded.save(tmp)
            temp_path = tmp.name
        ok, detail = deploy_partner_custom_module_zip(
            STACK_ROOT,
            tenant_slug,
            Path(temp_path),
            forbidden_slugs=official_slugs,
        )
        if not ok:
            return str(detail), 400
        payload = detail if isinstance(detail, dict) else {"slug": "", "operation": "unknown", "target_path": ""}
    finally:
        conn.close()
        if temp_path:
            try:
                os.unlink(temp_path)
            except OSError:
                pass
    audit_log(
        "partner.custom_module.deploy",
        "tenant",
        tenant_slug,
        str(payload.get("slug") or ""),
        f"operation={payload.get('operation') or 'unknown'} path={payload.get('target_path') or ''}",
        actor=user,
    )
    action_label = "actualizado" if str(payload.get("operation") or "") == "update" else "copiado"
    set_notice(
        f"Módulo custom {action_label} para {tenant_slug}: {payload.get('slug')}. El tenant debe instalarlo o actualizarlo desde su CRM."
    )
    return redirect(url_for("partner_dashboard"))


@app.post("/partner/tenants/<slug>/module-entitlements/<module_slug>/delete")
def partner_revoke_tenant_module(slug: str, module_slug: str):
    user = require_auth()
    if normalize_role(user["role"]) != "partner":
        abort(403)
    set_notice("Los derechos históricos de módulos no se revocan desde Partner.")
    return redirect(url_for("partner_dashboard"))

    # Historical implementation retained while legacy entitlements remain
    # auditable; this route no longer mutates tenant rights.
    tenant_slug = sanitize_slug(slug)
    normalized_slug = sanitize_slug(module_slug)
    partner_id = safe_int(user.get("partner_id"))
    conn = db()
    try:
        tenant = ensure_registry_tenant(conn, tenant_slug)
        if not tenant:
            return "Tenant no encontrado", 404
        if int(tenant["partner_id"] or 0) != partner_id:
            return "No puedes modificar tenants de otro partner", 403
        if normalized_slug not in partner_granted_module_slugs(conn, partner_id):
            return "Ese módulo no está autorizado gratis para tu canal", 403
        tenant_id = int(tenant["id"] or 0)
        existing = conn.execute(
            "SELECT acquisition_source FROM tenant_module_entitlements WHERE tenant_id = ? AND module_slug = ? LIMIT 1",
            (tenant_id, normalized_slug),
        ).fetchone()
        if not existing:
            set_notice(f"El tenant {tenant_slug} no tenía asignado {normalized_slug}.")
            return redirect(url_for("partner_dashboard"))
        if str(existing["acquisition_source"] or "") not in {"partner_grant", "admin_grant"}:
            return "Solo se pueden revocar concesiones manuales desde este panel", 403
        conn.execute(
            "DELETE FROM tenant_module_entitlements WHERE tenant_id = ? AND module_slug = ?",
            (tenant_id, normalized_slug),
        )
        conn.commit()
        ok, detail = sync_tenant_module_entitlements(
            conn,
            tenant_slug=tenant_slug,
            tenant_id=tenant_id,
            actor=user,
            reason=f"Revoke partner {normalized_slug}",
        )
        if not ok:
            return f"No se pudo sincronizar el tenant: {detail}", 502
    finally:
        conn.close()
    set_notice(f"Módulo {normalized_slug} retirado de {tenant_slug}.")
    return redirect(url_for("partner_dashboard"))


@app.post("/partner/invitations")
def partner_create_invitation():
    user = require_auth()
    if normalize_role(user["role"]) != "partner":
        abort(403)
    if not control_plane_csrf_valid(request.form.get("_csrf", "")):
        abort(400, "Token de seguridad inválido.")
    recipient_email = request.form.get("recipient_email", "").strip().lower()
    recipient_name = request.form.get("recipient_name", "").strip()
    notes = request.form.get("notes", "").strip()
    conn = db()
    try:
        ok, detail, invitation = create_partner_invitation(
            conn,
            actor=user,
            recipient_email=recipient_email,
            recipient_name=recipient_name,
            notes=notes,
        )
        if not ok or invitation is None:
            set_notice(detail[:250])
            return redirect(url_for("partner_dashboard"))
        sent_ok, sent_msg = send_partner_invitation_email(user, invitation)
        conn.commit()
    finally:
        conn.close()
    if sent_ok:
        set_notice(
            f"Invitación enviada a {recipient_email}. Caduca en {CP_INVITATION_TTL_HOURS}h.",
            {"public_url": str(invitation.get("public_url") or "").strip()},
        )
        audit_log("invitation.create", "tenant_invitation", str(invitation["id"]), recipient_email, "Invitación enviada", actor=user)
    else:
        set_notice(f"Invitación creada pero correo falló: {sent_msg[:250]}")
        audit_log("invitation.create_mail_failed", "tenant_invitation", str(invitation["id"]), recipient_email, sent_msg[:1500], actor=user)
    return redirect(url_for("partner_dashboard"))


@app.post("/partner/tenants/<slug>/customer-access")
def partner_send_customer_access(slug: str):
    user = require_auth()
    if normalize_role(user["role"]) != "partner":
        abort(403)
    if not control_plane_csrf_valid(request.form.get("_csrf", "")):
        abort(400, "Token de seguridad inválido.")
    tenant_slug = sanitize_slug(slug)
    conn = db()
    try:
        tenant = conn.execute(
            "SELECT id FROM tenants WHERE slug=? AND partner_id=? LIMIT 1",
            (tenant_slug, safe_int(user.get("partner_id"))),
        ).fetchone()
        if not tenant:
            abort(404)
        target = customer_access_target_for_tenant_id(conn, int(tenant["id"] or 0))
        if not target or not str(target.get("admin_email") or target.get("notify_email_to") or "").strip():
            return "El CRM no tiene un correo de cliente al que enviar el acceso.", 409
        token_data = issue_customer_access_token(conn, target)
        sent_ok, sent_msg = send_customer_access_email(target, token_data)
        if not sent_ok:
            conn.rollback()
            set_notice(f"No se pudo enviar el enlace al cliente: {sent_msg[:250]}")
            return redirect(url_for("partner_dashboard", tab="onboarding"))
        conn.commit()
    finally:
        conn.close()
    audit_log(
        "partner.customer_access_sent",
        "tenant",
        tenant_slug,
        str(token_data.get("access_email") or ""),
        "Enlace seguro de acceso y continuidad de facturación enviado al correo administrador.",
        actor=user,
    )
    set_notice("Enlace de acceso y continuidad de pago enviado al cliente.")
    return redirect(url_for("partner_dashboard", tab="onboarding"))


@app.post("/partner/tenants/<slug>/request-password-reset")
def partner_request_tenant_password_reset(slug: str):
    user = require_auth()
    if normalize_role(user["role"]) != "partner":
        abort(403)
    if not control_plane_csrf_valid(request.form.get("_csrf", "")):
        abort(400, "Token de seguridad inválido.")
    tenant_slug = sanitize_slug(slug)
    partner_id = safe_int(user.get("partner_id"))
    recent_reset = None
    conn = db()
    try:
        target_row = conn.execute(
            """
            SELECT t.id AS tenant_id, t.slug AS tenant_slug, t.domain AS tenant_domain,
                   t.status AS tenant_status, t.partner_id,
                   tr.admin_name, tr.admin_email, tr.notify_email_to
            FROM tenants t
            LEFT JOIN tenant_requests tr ON tr.id = t.request_id
            WHERE t.slug = ?
              AND t.partner_id = ?
              AND COALESCE(t.status, '') NOT IN ('deleted', 'purged')
            LIMIT 1
            """,
            (tenant_slug, partner_id),
        ).fetchone()
        if target_row:
            recent_reset = conn.execute(
                """
                SELECT id FROM audit_log
                WHERE actor_user_id = ?
                  AND target_type = 'tenant'
                  AND target_id = ?
                  AND action IN ('partner.tenant_password_reset', 'partner.tenant_password_reset_mail_failed')
                  AND created_at >= DATE_SUB(UTC_TIMESTAMP(), INTERVAL 5 MINUTE)
                LIMIT 1
                """,
                (safe_int(user.get("id")), tenant_slug),
            ).fetchone()
    finally:
        conn.close()
    target = row_to_dict(target_row) if target_row else None
    if not target:
        abort(404)
    if recent_reset:
        set_notice("Ya se solicitó un restablecimiento para este tenant durante los últimos 5 minutos.")
        return redirect(url_for("partner_dashboard", tab="onboarding"))
    recipient = str(target.get("admin_email") or target.get("notify_email_to") or "").strip().lower()
    if not recipient:
        runtime_target = tenant_support_summary(STACK_ROOT, tenant_slug) or {}
        recipient = str(runtime_target.get("admin_email") or "").strip().lower()
        if recipient:
            target["admin_email"] = recipient
    if not recipient:
        set_notice("El tenant no tiene correo administrador para recibir el restablecimiento.")
        audit_log("partner.tenant_password_reset_failed", "tenant", tenant_slug, "", "Falta correo administrador", actor=user)
        return redirect(url_for("partner_dashboard", tab="onboarding"))

    new_password = secrets.token_urlsafe(15)
    ok, detail = reset_tenant_admin_password(STACK_ROOT, tenant_slug, recipient, new_password)
    if not ok:
        set_notice(f"No se pudo restablecer la contraseña del tenant: {detail[:250]}")
        audit_log("partner.tenant_password_reset_failed", "tenant", tenant_slug, recipient, detail[:1500], actor=user)
        return redirect(url_for("partner_dashboard", tab="onboarding"))

    target["admin_email"] = recipient
    sent_ok, sent_detail = send_tenant_admin_password_reset_email(target, new_password)
    if sent_ok:
        set_notice("Restablecimiento solicitado: la nueva clave se ha enviado al correo administrador del tenant.")
        audit_log("partner.tenant_password_reset", "tenant", tenant_slug, recipient, "Contraseña restablecida y enviada al correo administrador.", actor=user)
    else:
        set_notice("La contraseña del tenant se ha restablecido, pero no se pudo enviar el correo. Revisa SMTP.")
        app.logger.error("Tenant %s restablecido para %s, pero el correo falló: %s", tenant_slug, recipient, sent_detail)
        audit_log("partner.tenant_password_reset_mail_failed", "tenant", tenant_slug, recipient, sent_detail[:1500], actor=user)
    return redirect(url_for("partner_dashboard", tab="onboarding"))


@app.post("/partner/assisted-onboardings")
def partner_create_assisted_onboarding():
    user = require_auth()
    if normalize_role(user["role"]) != "partner":
        abort(403)
    if not control_plane_csrf_valid(request.form.get("_csrf", "")):
        abort(400, "Token de seguridad inválido.")
    conn = db()
    try:
        ok, detail, invitation = create_partner_assisted_setup(
            conn,
            actor=user,
            recipient_email=str(request.form.get("recipient_email") or ""),
            recipient_name=str(request.form.get("recipient_name") or ""),
            business_name=str(request.form.get("business_name") or ""),
            slug=str(request.form.get("slug") or ""),
            contact_phone=str(request.form.get("contact_phone") or ""),
            notes=str(request.form.get("notes") or ""),
        )
        if not ok or invitation is None:
            conn.rollback()
            set_notice(detail[:250])
            return redirect(url_for("partner_dashboard", tab="onboarding"))
        conn.commit()
    except Exception:
        conn.rollback()
        raise
    finally:
        conn.close()
    set_notice(f"CRM de {invitation['recipient_email']} en preparación. Envía la invitación cuando quieras desde su fila.")
    audit_log("partner.assisted_onboarding.create", "tenant_request", str(invitation["request_id"]), str(invitation["recipient_email"]), f"job_id={invitation['job_id']}; invitation_pending=1", actor=user)
    return redirect(url_for("partner_dashboard", tab="onboarding"))


@app.post("/partner/invitations/<int:invitation_id>/revoke")
def partner_revoke_invitation(invitation_id: int):
    user = require_auth()
    if normalize_role(user["role"]) != "partner":
        abort(403)
    conn = db()
    try:
        invitation = conn.execute("SELECT * FROM tenant_invitations WHERE id = ? AND partner_id = ? LIMIT 1", (invitation_id, int(user["partner_id"] or 0))).fetchone()
        if not invitation:
            return "Invitación no encontrada", 404
        row = hydrate_invitation_row(invitation)
        if row["status"] == "accepted":
            set_notice("La invitación ya fue utilizada y no puede revocarse.")
        else:
            conn.execute(
                "UPDATE tenant_invitations SET status = 'revoked', updated_at = CURRENT_TIMESTAMP WHERE id = ?",
                (invitation_id,),
            )
            conn.commit()
            set_notice("Invitación revocada.")
            audit_log("invitation.revoke", "tenant_invitation", str(invitation_id), str(row.get("recipient_email") or ""), "Invitación revocada", actor=user)
    finally:
        conn.close()
    return redirect(url_for("partner_dashboard"))


@app.post("/partner/invitations/<int:invitation_id>/resend")
def partner_resend_invitation(invitation_id: int):
    user = require_auth()
    if normalize_role(user["role"]) != "partner":
        abort(403)
    conn = db()
    try:
        invitation = conn.execute("SELECT * FROM tenant_invitations WHERE id = ? AND partner_id = ? LIMIT 1", (invitation_id, int(user["partner_id"] or 0))).fetchone()
        if not invitation:
            return "Invitación no encontrada", 404
        row = hydrate_invitation_row(invitation)
        if row["status"] == "accepted":
            set_notice("La invitación ya fue utilizada y no puede reenviarse.")
            return redirect(url_for("partner_dashboard"))
        token = secrets.token_urlsafe(32)
        expires_at = invitation_expires_at_iso()
        conn.execute(
            """
            UPDATE tenant_invitations
            SET status = 'pending',
                token_hash = ?,
                public_token = ?,
                expires_at = ?,
                updated_at = CURRENT_TIMESTAMP
            WHERE id = ?
            """,
            (sha256_hex(token), token, expires_at, invitation_id),
        )
        refreshed = {
            **row,
            "id": invitation_id,
            "recipient_email": str(row.get("recipient_email") or ""),
            "recipient_name": str(row.get("recipient_name") or ""),
            "public_token": token,
            "public_url": invitation_public_url_for_row({**row, "public_token": token}),
            "expires_at": expires_at,
        }
        sent_ok, sent_msg = send_partner_invitation_email(user, refreshed)
        conn.commit()
    finally:
        conn.close()
    if sent_ok:
        set_notice(
            f"Invitación reenviada a {refreshed['recipient_email']}.",
            {"public_url": str(refreshed.get("public_url") or "").strip()},
        )
        audit_log("invitation.resend", "tenant_invitation", str(invitation_id), str(refreshed.get("recipient_email") or ""), "Invitación reenviada", actor=user)
    else:
        set_notice(f"No se pudo reenviar la invitación: {sent_msg[:250]}")
        audit_log("invitation.resend_failed", "tenant_invitation", str(invitation_id), str(refreshed.get("recipient_email") or ""), sent_msg[:1500], actor=user)
    return redirect(url_for("partner_dashboard"))


@app.post("/partner/demos/create")
def partner_create_demo():
    user = require_auth()
    if normalize_role(user["role"]) != "partner":
        abort(403)
    ok, detail, demo = create_demo_for_actor(user)
    if ok and demo:
        set_notice(f"Demo en cola: https://{demo['domain']} | login: {demo['admin_email']} | job #{demo['job_id']}. Las credenciales se enviarán por correo cuando esté lista.")
        audit_log("demo.queue", "demo", demo["slot"], demo["domain"], f"Demo encolada job={demo['job_id']}", actor=user)
    else:
        set_notice(f"Creación demo falló: {detail[:250]}")
        audit_log("demo.create_failed", "demo", "", "", detail[:1500], actor=user)
    return redirect(url_for("partner_dashboard", tab="demos"))


@app.post("/partner/demos/<int:demo_id>/regenerate-password")
def partner_regenerate_demo_password(demo_id: int):
    user = require_auth()
    if normalize_role(user["role"]) != "partner":
        abort(403)
    if not control_plane_csrf_valid(request.form.get("_csrf", "")):
        abort(400, "Token de seguridad inválido.")
    partner_id = safe_int(user.get("partner_id"))
    recent_regeneration = None
    conn = db()
    try:
        demo_row = conn.execute(
            "SELECT * FROM demo_tenants WHERE id = ? AND partner_id = ? LIMIT 1",
            (demo_id, partner_id),
        ).fetchone()
        if demo_row:
            recent_regeneration = conn.execute(
                """
                SELECT id FROM audit_log
                WHERE actor_user_id = ?
                  AND target_type = 'demo'
                  AND target_id = ?
                  AND action = 'demo.password_regenerated'
                  AND created_at >= DATE_SUB(UTC_TIMESTAMP(), INTERVAL 5 MINUTE)
                LIMIT 1
                """,
                (safe_int(user.get("id")), str(demo_id)),
            ).fetchone()
    finally:
        conn.close()
    demo = row_to_dict(demo_row) if demo_row else None
    if not demo:
        abort(404)
    if recent_regeneration:
        set_notice("Ya se regeneró la clave de este demo durante los últimos 5 minutos.")
        return redirect(url_for("partner_dashboard", tab="demos"))
    raw_status = str(demo.get("status") or "").strip().lower()
    if raw_status != "active":
        set_notice("La clave sólo puede regenerarse cuando el demo está activo.")
        return redirect(url_for("partner_dashboard", tab="demos"))
    tenant_slug = sanitize_slug(str(demo.get("tenant_slug") or demo.get("slot_slug") or ""))
    admin_email = str(demo.get("admin_email") or "").strip().lower()
    if not tenant_slug or not admin_email:
        set_notice("El demo no tiene datos suficientes para regenerar su clave.")
        return redirect(url_for("partner_dashboard", tab="demos"))

    new_password = secrets.token_urlsafe(15)
    ok, detail = reset_tenant_admin_password(STACK_ROOT, tenant_slug, admin_email, new_password)
    if not ok:
        set_notice(f"No se pudo regenerar la clave del demo: {detail[:250]}")
        audit_log("demo.password_regenerate_failed", "demo", str(demo_id), str(demo.get("tenant_domain") or ""), detail[:1500], actor=user)
        return redirect(url_for("partner_dashboard", tab="demos"))

    encrypted_password = encrypt_demo_password(new_password, str(demo.get("slot_slug") or tenant_slug))
    conn = db()
    try:
        updated = conn.execute(
            "UPDATE demo_tenants SET admin_password = NULL, admin_password_encrypted = ? WHERE id = ? AND partner_id = ? AND status = 'active'",
            (encrypted_password, demo_id, partner_id),
        ).rowcount
        if updated != 1:
            conn.rollback()
            set_notice("El demo cambió de estado mientras se regeneraba la clave.")
            return redirect(url_for("partner_dashboard", tab="demos"))
        conn.commit()
    finally:
        conn.close()
    set_notice("Clave del demo regenerada. Ya puedes verla en la tabla de demos.")
    audit_log("demo.password_regenerated", "demo", str(demo_id), str(demo.get("tenant_domain") or ""), "Clave regenerada y almacenada cifrada.", actor=user)
    return redirect(url_for("partner_dashboard", tab="demos"))


@app.post("/partner/demos/<int:demo_id>/purge")
def partner_purge_demo(demo_id: int):
    user = require_auth()
    if normalize_role(user["role"]) != "partner":
        abort(403)
    ok, detail = purge_demo_record(user, demo_id)
    set_notice("Demo purgada" if ok else f"Purga demo falló: {detail[:250]}")
    audit_log("demo.purge", "demo", str(demo_id), "", ("OK: " if ok else "FAIL: ") + detail[:1500], actor=user)
    return redirect(url_for("partner_dashboard", tab="demos"))


@app.post("/partner/demos/<int:demo_id>/retry-cleanup")
def partner_retry_demo_cleanup(demo_id: int):
    user = require_auth()
    if normalize_role(user["role"]) != "partner":
        abort(403)
    ok, detail = retry_demo_cleanup(user, demo_id)
    set_notice("Reintento de limpieza completado" if ok else f"Reintento falló: {detail[:250]}")
    audit_log("demo.retry_cleanup", "demo", str(demo_id), "", ("OK: " if ok else "FAIL: ") + detail[:1500], actor=user)
    return redirect(url_for("partner_dashboard", demo_status="failed"))


@app.get("/partner/commissions/export")
def partner_export_commissions():
    user = require_auth()
    if normalize_role(user["role"]) != "partner":
        abort(403)
    conn = db()
    try:
        rows = list_commission_ledger_rows(conn, "WHERE l.partner_id = ?", (user["partner_id"],))
    finally:
        conn.close()
    lines = [
        "period_month,tier,direct_billable_active,indirect_billable_active,amount_direct,amount_indirect,amount_total,status"
    ]
    for item in rows:
        values = [
            item.get("period_month", ""),
            item.get("tier", ""),
            str(item.get("direct_billable_active", 0)),
            str(item.get("indirect_billable_active", 0)),
            str(item.get("amount_direct", 0)),
            str(item.get("amount_indirect", 0)),
            str(item.get("amount_total", 0)),
            item.get("status", ""),
        ]
        escaped = ['"' + str(value).replace('"', '""') + '"' for value in values]
        lines.append(",".join(escaped))
    audit_log("commission.export_partner", "commission_ledger", str(user["partner_id"]), str(user.get("email") or ""), f"rows={len(rows)}", actor=user)
    return Response(
        "\n".join(lines),
        mimetype="text/csv",
        headers={"Content-Disposition": "attachment; filename=my_commissions.csv"},
    )


@app.post("/partner/requests")
def new_request():
    user = require_auth()
    if normalize_role(user["role"]) != "partner":
        abort(403)
    # Ruta de compatibilidad: no debe volver a crear altas que esquiven la
    # propiedad y el Checkout directo del cliente referido.
    set_notice("El alta manual fue sustituida por el enlace de referido.")
    return redirect(url_for("partner_dashboard"))


@app.post("/partner/tenant-orders/checkout")
def partner_tenant_order_checkout():
    """Compatibilidad: las nuevas ventas Partner ahora se inician como referido directo."""
    user = require_auth()
    if normalize_role(user["role"]) != "partner":
        abort(403)
    set_notice("Las nuevas ventas se realizan mediante un enlace de referido; el cliente configura y paga su propio CRM.")
    return redirect(url_for("partner_dashboard"))

    # Legacy unreachable below: it is retained temporarily as source reference
    # for historical contract fields while in-flight Stripe sessions finish.
    partner_id = int(user.get("partner_id") or 0)
    if partner_id <= 0:
        return "Tu cuenta no está vinculada a un partner comercial.", 403
    try:
        offer_id = int(str(request.form.get("offer_id") or "0"))
        invitation_id = int(str(request.form.get("invitation_id") or "0"))
    except ValueError:
        return "Selecciona una oferta base válida.", 400
    slug = sanitize_slug(request.form.get("slug", ""))
    admin_name = str(request.form.get("admin_name") or "").strip()
    admin_email = str(request.form.get("admin_email") or "").strip().lower()
    admin_password = str(request.form.get("admin_password") or "").strip()
    domain = f"{slug}.{TENANT_DOMAIN_SUFFIX}".lower() if slug else ""
    if not slug or not domain or not admin_name or not admin_email or not admin_password:
        return "Completa los datos del tenant y del administrador antes de continuar.", 400
    conn = db()
    try:
        profile = get_partner_channel_profile(conn, partner_id)
        if not profile or not bool(profile.get("is_channel_active")):
            return "Tu canal partner no está activo para crear nuevos tenants.", 403
        invitation = None
        if invitation_id:
            invitation = conn.execute(
                "SELECT * FROM tenant_invitations WHERE id = ? AND partner_id = ? LIMIT 1",
                (invitation_id, partner_id),
            ).fetchone()
            if not invitation or str(invitation["status"] or "").lower() != "accepted" or invitation["request_id"]:
                return "El borrador de invitación ya no está disponible para completar.", 409
            if sanitize_slug(str(invitation["accepted_slug"] or "")) != slug:
                return "El slug no coincide con el dato confirmado por el cliente invitado.", 400
            if str(invitation["recipient_email"] or "").strip().lower() != admin_email:
                return "El email debe coincidir con el confirmado desde la invitación.", 400
        if slug_has_conflict(conn, slug, ignore_invitation_id=invitation_id or None):
            return "Ese slug ya está ocupado o reservado por otra solicitud activa.", 409
        offer, checkout_modules, tier = contract_lines_for_partner_checkout(
            conn,
            partner_id=partner_id,
            offer_id=offer_id,
            selected_slugs=request.form.getlist("module_slugs"),
        )
        selected_modules = selected_catalog_modules([str(item["slug"]) for item in checkout_modules], channel="partner", conn=conn)
        req = conn.execute(
            """
            INSERT INTO tenant_requests (
                partner_id, slug, domain, tenant_port, admin_name, admin_email, admin_password,
                mariadb_container, mariadb_root_password, db_name, db_user, db_pass, notify_email_to,
                status, provision_status, approval_status, source_type, notes, billing_offer_id, billing_status,
                partner_tier_snapshot, contract_locked_at
            ) VALUES (?, ?, ?, '8180', ?, ?, ?, 'nexgestion_mariadb', '', ?, ?, ?, ?,
                      'pending', 'pending', 'pending', 'partner_checkout', ?, ?, 'checkout_pending', ?, CURRENT_TIMESTAMP)
            """,
            (
                partner_id, slug, domain, admin_name, admin_email, admin_password,
                f"crm_{slug}", f"crm_{slug}", secrets.token_urlsafe(18), admin_email,
                "Contrato de partner congelado antes del Checkout.", offer_id, tier,
            ),
        )
        request_id = int(req.lastrowid or 0)
        save_request_module_selection(conn, request_id, selected_modules, "partner")
        persist_partner_contract_lines(conn, request_id, offer, checkout_modules, tier)

        config = load_stripe_billing_config()
        stripe = stripe_client(config)
        partner = conn.execute("SELECT * FROM partners WHERE id = ? LIMIT 1", (partner_id,)).fetchone()
        account = conn.execute("SELECT * FROM billing_accounts WHERE partner_id = ? LIMIT 1", (partner_id,)).fetchone()
        customer_id = str((account or {}).get("stripe_customer_id") or "").strip()
        if not customer_id:
            customer = stripe.Customer.create(
                email=str((partner or {}).get("contact_email") or user.get("email") or "").strip().lower(),
                name=str((partner or {}).get("name") or "Partner").strip(),
                metadata={"control_plane_partner_id": str(partner_id)},
            )
            customer_id = str(stripe_object_value(customer, "id", "") or "").strip()
            if not customer_id:
                raise StripeBillingError("Stripe no devolvió identificador de cliente.")
            if account:
                conn.execute("UPDATE billing_accounts SET stripe_customer_id = ? WHERE id = ?", (customer_id, account["id"]))
            else:
                account_cursor = conn.execute(
                    "INSERT INTO billing_accounts (account_type, partner_id, contact_email, stripe_customer_id) VALUES ('partner', ?, ?, ?)",
                    (partner_id, str((partner or {}).get("contact_email") or user.get("email") or "").strip().lower(), customer_id),
                )
                account = {"id": int(account_cursor.lastrowid or 0)}

        base_line = conn.execute(
            "SELECT * FROM tenant_request_billing_lines WHERE tenant_request_id = ? AND line_kind = 'crm_base' LIMIT 1",
            (request_id,),
        ).fetchone()
        coupon_id = ""
        if base_line and int(base_line["discount_amount_cents"] or 0) > 0:
            coupon_id = resolve_stripe_discount_coupon(
                conn,
                stripe,
                discount_type=str(base_line["discount_type"] or "percent"),
                discount_value=float(base_line["discount_value"] or 0),
                currency=str(base_line["currency"] or config.currency),
            )
        metadata = {
            "request_id": str(request_id), "partner_id": str(partner_id), "offer_id": str(offer_id),
            "tenant_slug": slug, "contract_tier": tier, "contract_version": "partner_trial_v1",
        }
        session_data = create_subscription_checkout(
            stripe,
            customer_id=customer_id,
            price_id=str(offer["stripe_price_id"]),
            trial_days=int(offer.get("trial_days") or config.trial_days),
            success_url=f"{control_plane_public_url()}/billing/checkout/success?request_id={request_id}",
            cancel_url=f"{control_plane_public_url()}/partner?checkout=cancelled",
            metadata=metadata,
            discounts=[{"coupon": coupon_id}] if coupon_id else None,
        )
        session_id = str(stripe_object_value(session_data, "id", "") or "").strip()
        checkout_url = str(stripe_object_value(session_data, "url", "") or "").strip()
        if not session_id or not checkout_url:
            raise StripeBillingError("Stripe no devolvió el Checkout esperado.")
        subscription = conn.execute(
            "INSERT INTO billing_subscriptions (billing_account_id, stripe_checkout_session_id, checkout_expires_at, stripe_coupon_id, status) VALUES (?, ?, ?, ?, 'checkout_pending')",
            (int((account or {}).get("id") or 0), session_id, next_payment_iso(7), coupon_id or None),
        )
        conn.execute(
            "UPDATE tenant_requests SET billing_account_id = ?, billing_subscription_id = ?, billing_checkout_session_id = ? WHERE id = ?",
            (int((account or {}).get("id") or 0), int(subscription.lastrowid or 0), session_id, request_id),
        )
        if invitation:
            conn.execute(
                "UPDATE tenant_invitations SET request_id = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?",
                (request_id, invitation_id),
            )
        conn.commit()
    except (StripeBillingError, ValueError) as exc:
        conn.rollback()
        return str(exc), 400
    except Exception:
        conn.rollback()
        raise
    finally:
        conn.close()
    audit_log(
        "partner.tenant_checkout_created", "tenant_request", str(request_id), slug,
        f"tier={tier}; offer={offer_id}; modules={','.join(item['slug'] for item in checkout_modules)}", actor=user,
    )
    return redirect(checkout_url)


if __name__ == "__main__":
    host = os.environ.get("CP_HOST", "127.0.0.1")
    port = int(os.environ.get("CP_PORT", "5099"))
    debug_enabled = str(os.environ.get("CP_DEBUG", "0") or "0").strip().lower() in {"1", "true", "yes", "on"}
    app.run(host=host, port=port, debug=debug_enabled)
