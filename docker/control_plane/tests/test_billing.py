from __future__ import annotations

import json
import os
import re
import tempfile
import unittest
from pathlib import Path
from types import SimpleNamespace
from unittest.mock import patch

from billing import (
    StripeBillingError,
    add_invoice_discount_item,
    add_invoice_item_from_price,
    cancel_subscription_at_period_end,
    create_customer_portal_session,
    create_monthly_stripe_price,
    create_one_time_checkout,
    create_one_time_stripe_price,
    create_private_contract_checkout,
    create_stripe_product,
    create_subscription_checkout,
    load_stripe_billing_config,
)
from flask import Response

from app import (
    all_demo_module_slugs,
    app,
    billing_cycle_end_iso_from_event,
    build_request_operations,
    control_plane_customer_access_url,
    control_plane_client_ip,
    db,
    ensure_direct_billing_account,
    internal_billing_status_from_subscription_update,
    is_reserved_partner_demo_slot,
    list_customer_invoice_events,
    should_attach_trial_module_items,
    classify_request_operation,
    contract_lines_for_direct_checkout,
    contract_lines_for_partner_checkout,
    direct_checkout_catalog,
    customer_turnstile_enabled,
    bytes_label,
    customer_account_payment_history,
    hydrate_invitation_row,
    hydrate_background_job,
    invitation_email_html,
    list_demo_rows,
    parse_json_lines,
    parse_percent_value,
    partner_checkout_catalog,
    public_order_turnstile_enabled,
    provision_retry_plan_from_job,
    protect_public_order_embedding,
    protect_control_plane_mutations_from_csrf,
    process_background_job,
    redact_provision_payload,
    redact_background_job_detail,
    public_background_job_detail,
    CSRF_PROTECTED_MUTATION_ENDPOINTS,
    send_direct_invitation_email,
    sync_missing_demo_artifacts_inline,
    tenant_billing_snapshot,
    acquire_tenant_module,
    tenant_store_catalog_api,
)


class _FakeProduct:
    @staticmethod
    def create(**kwargs):
        return {"id": "prod_test", "request": kwargs}


class _FakePrice:
    @staticmethod
    def create(**kwargs):
        return {"id": "price_test", "request": kwargs}


class _FakeStripe:
    Product = _FakeProduct
    Price = _FakePrice


class _FakeCustomer:
    calls = []

    @classmethod
    def create(cls, **kwargs):
        cls.calls.append(kwargs)
        return {"id": f"cus_test_{len(cls.calls)}", "request": kwargs}


class _TypedStripeObject:
    def __init__(self, **values):
        self.__dict__.update(values)


class _TypedProduct:
    @staticmethod
    def create(**_kwargs):
        return _TypedStripeObject(id="prod_typed")


class _TypedPrice:
    @staticmethod
    def create(**_kwargs):
        return _TypedStripeObject(id="price_typed")


class _TypedStripe:
    Product = _TypedProduct
    Price = _TypedPrice


class _FakeBillingPortalSession:
    @staticmethod
    def create(**kwargs):
        return {"url": "https://billing.stripe.test/session", "request": kwargs}


class _FakeBillingPortal:
    Session = _FakeBillingPortalSession


class _FakeSubscription:
    last_call = None

    @classmethod
    def modify(cls, subscription_id, **kwargs):
        cls.last_call = (subscription_id, kwargs)
        return {"id": subscription_id}


class _FakeCheckoutSession:
    last_request = None

    @classmethod
    def create(cls, **kwargs):
        cls.last_request = kwargs
        return {"id": "cs_module_test", "url": "https://checkout.stripe.test/module"}


class _FakeCheckout:
    Session = _FakeCheckoutSession


class _FakeInvoiceItem:
    calls = []

    @classmethod
    def create(cls, **kwargs):
        cls.calls.append(kwargs)
        return {"id": "ii_test", "request": kwargs}


class _CatalogResult:
    def __init__(self, rows):
        self.rows = rows

    def fetchall(self):
        return self.rows


class _CatalogConnection:
    def __init__(self, base_rows, module_rows=None):
        self.base_rows = base_rows
        self.module_rows = module_rows or []

    def execute(self, query, _params=()):
        if "bs.service_kind = 'crm_base'" in query:
            return _CatalogResult(self.base_rows)
        if "bs.service_kind = 'module'" in query:
            return _CatalogResult(self.module_rows)
        raise AssertionError(f"Consulta inesperada: {query}")


class _DemoConnection:
    def __init__(self, rows):
        self.rows = rows

    def execute(self, _query, _params=()):
        return _CatalogResult(self.rows)


class _DemoSyncConnection:
    def __init__(self, rows):
        self.rows = rows
        self.updates = []
        self.deletes = []
        self.committed = False
        self.closed = False

    def execute(self, query, params=()):
        normalized = " ".join(str(query).split())
        if normalized.startswith("SELECT id, tenant_slug, slot_slug FROM demo_tenants"):
            return _CatalogResult(self.rows)
        if normalized.startswith("UPDATE demo_tenants SET status = 'purged'"):
            self.updates.append(params)
            return _CatalogResult([])
        if normalized.startswith("DELETE FROM tenant_requests") or normalized.startswith("DELETE FROM tenants"):
            self.deletes.append((normalized, params))
            return _CatalogResult([])
        raise AssertionError(f"Consulta inesperada: {query}")

    def commit(self):
        self.committed = True

    def close(self):
        self.closed = True


class _DirectAccountResult:
    def __init__(self, row):
        self.row = row

    def fetchone(self):
        return self.row


class _DirectAccountCursor:
    def __init__(self, lastrowid):
        self.lastrowid = lastrowid


class _DirectAccountConnection:
    def __init__(self, existing_row=None):
        self.existing_row = existing_row
        self.inserted = []
        self.updated = []

    def execute(self, query, params=()):
        normalized = " ".join(str(query).split())
        if normalized.startswith("SELECT * FROM billing_accounts"):
            return _DirectAccountResult(self.existing_row)
        if normalized.startswith("UPDATE billing_accounts SET stripe_customer_id = ?"):
            self.updated.append(params)
            if self.existing_row is not None:
                self.existing_row = {
                    **self.existing_row,
                    "stripe_customer_id": params[0],
                    "contact_email": params[1],
                    "status": "active",
                }
            return _DirectAccountCursor(0)
        if normalized.startswith("INSERT INTO billing_accounts"):
            self.inserted.append(params)
            return _DirectAccountCursor(77)
        raise AssertionError(f"Consulta inesperada: {query}")


class _InvoiceHistoryConnection:
    def __init__(self, rows):
        self.rows = rows

    def execute(self, query, _params=()):
        normalized = " ".join(str(query).split())
        if normalized.startswith("SELECT event_type, payload_json, processed_at, created_at FROM billing_webhook_events"):
            return _CatalogResult(self.rows)
        raise AssertionError(f"Consulta inesperada: {query}")


class _CustomerAccountPaymentHistoryConnection:
    def execute(self, query, _params=()):
        normalized = " ".join(str(query).split())
        if normalized.startswith("SELECT tr.id AS tenant_request_id"):
            return _CatalogResult([
                {"tenant_request_id": 31, "slug": "acme", "business_name": "Acme CRM", "stripe_subscription_id": "sub_owned", "stripe_customer_id": "cus_owned"},
            ])
        if normalized.startswith("SELECT event_type, payload_json, processed_at, created_at FROM billing_webhook_events"):
            return _CatalogResult([
                {"event_type": "invoice.paid", "processed_at": "2026-08-13 12:00:00", "created_at": "2026-08-13 11:59:00", "payload_json": json.dumps({"data": {"object": {"id": "in_owned", "subscription": "sub_owned", "amount_paid": 5900, "currency": "eur"}}})},
                {"event_type": "invoice.paid", "processed_at": "2026-08-12 12:00:00", "created_at": "2026-08-12 11:59:00", "payload_json": json.dumps({"data": {"object": {"id": "in_other", "subscription": "sub_other", "amount_paid": 9900, "currency": "eur"}}})},
            ])
        raise AssertionError(f"Consulta inesperada: {query}")


class _TenantBillingSummaryConnection:
    def __init__(self):
        self.tenant_row = {"id": 9, "slug": "acme", "request_id": 21, "billing_status": "active"}
        self.request_row = {"id": 21, "slug": "acme", "billing_subscription_id": 31, "billing_status": "active"}
        self.lines = [
            {"id": 1, "label": "CRM Base", "billing_type": "monthly", "status": "active", "net_amount_cents": 5900},
            {"id": 2, "label": "Módulo Forms", "billing_type": "monthly", "status": "trial", "net_amount_cents": 900},
            {"id": 3, "label": "Módulo SEO", "billing_type": "one_time", "status": "active", "net_amount_cents": 2500},
        ]
        self.subscription_row = {"id": 31, "stripe_subscription_id": "sub_tenant", "stripe_customer_id": "cus_tenant"}
        self.offer_rows = [
            {"service_code": "module_support", "billing_type": "monthly", "amount_cents": 1500},
            {"service_code": "module_docs", "billing_type": "one_time", "amount_cents": 700},
        ]

    def execute(self, query, params=()):
        normalized = " ".join(str(query).split())
        if normalized.startswith("SELECT * FROM tenants WHERE slug = ? LIMIT 1"):
            return _DirectAccountResult(self.tenant_row)
        if normalized.startswith("SELECT * FROM tenant_requests WHERE id = ? LIMIT 1"):
            return _DirectAccountResult(self.request_row)
        if normalized.startswith("SELECT * FROM tenant_request_billing_lines WHERE tenant_request_id = ?"):
            return _CatalogResult(self.lines)
        if normalized.startswith("SELECT bs.*, ba.contact_email FROM billing_subscriptions bs"):
            return _DirectAccountResult(self.subscription_row)
        if normalized.startswith("SELECT bo.*, bs.service_code FROM billing_offers bo"):
            return _CatalogResult(self.offer_rows)
        raise AssertionError(f"Consulta inesperada: {query}")


class BillingTests(unittest.TestCase):
    def test_db_connection_does_not_apply_schema_or_start_a_worker(self) -> None:
        sentinel_connection = object()
        with patch("app.connect", return_value=sentinel_connection) as connect_mock:
            self.assertIs(db(), sentinel_connection)
        connect_mock.assert_called_once()

    def test_session_cookie_defaults_are_secure(self) -> None:
        self.assertTrue(app.config["SESSION_COOKIE_HTTPONLY"])
        self.assertTrue(app.config["SESSION_COOKIE_SECURE"])
        self.assertEqual("Lax", app.config["SESSION_COOKIE_SAMESITE"])

    def test_terminal_job_payload_redacts_credentials(self) -> None:
        payload = redact_provision_payload(
            {"slug": "demo", "admin_password": "secret", "db_pass": "db-secret", "mariadb_root_password": "root-secret"}
        )
        self.assertEqual({"slug": "demo"}, payload)

    def test_worker_hydration_keeps_generated_provisioning_credentials_private_to_worker(self) -> None:
        row = {
            "status": "queued",
            "payload_json": json.dumps({"slug": "demo", "admin_password": "secret", "db_pass": "db-secret"}),
        }
        self.assertEqual({"slug": "demo"}, hydrate_background_job(row)["payload"])
        self.assertEqual("secret", hydrate_background_job(row, redact_payload=False)["payload"]["admin_password"])

    def test_provision_job_details_never_expose_credentials_to_non_staff(self) -> None:
        detail = redact_background_job_detail(
            "crm deploy --admin-email=owner@example.test --admin-password=initial-secret --db-pass db-secret MYSQL_PASSWORD=db-secret"
        )
        self.assertNotIn("initial-secret", detail)
        self.assertNotIn("db-secret", detail)
        self.assertIn("[REDACTED]", detail)
        public_detail = public_background_job_detail({"job_type": "tenant_provision", "status": "succeeded", "detail": detail})
        self.assertNotIn("owner@example.test", public_detail)
        self.assertNotIn("crm deploy", public_detail)
        self.assertIn("CRM está disponible", public_detail)
    def test_system_metric_parsers_are_tolerant(self) -> None:
        self.assertEqual(12.5, parse_percent_value("12.50%"))
        self.assertIsNone(parse_percent_value("n/a"))
        self.assertEqual("1.0 KB", bytes_label(1024))
        self.assertEqual([{"Name": "crm", "CPUPerc": "1.2%"}], parse_json_lines('{"Name":"crm","CPUPerc":"1.2%"}\nnot-json\n'))

    def test_config_uses_safe_defaults(self) -> None:
        with patch.dict(os.environ, {"CP_STRIPE_CURRENCY": "eur", "CP_STRIPE_TRIAL_DAYS": "14"}, clear=False):
            config = load_stripe_billing_config()
        self.assertEqual("eur", config.currency)
        self.assertEqual(14, config.trial_days)

    def test_invalid_trial_days_are_rejected(self) -> None:
        with patch.dict(os.environ, {"CP_STRIPE_TRIAL_DAYS": "bad"}, clear=False):
            with self.assertRaises(StripeBillingError):
                load_stripe_billing_config()

    def test_creates_monthly_product_and_price(self) -> None:
        stripe = _FakeStripe()
        product_id = create_stripe_product(stripe, service_code="crm_base", service_name="CRM Base", service_kind="crm_base")
        price_id = create_monthly_stripe_price(
            stripe,
            product_id=product_id,
            offer_code="crm_partner_v1",
            amount_cents=4900,
            currency="eur",
        )
        self.assertEqual("prod_test", product_id)
        self.assertEqual("price_test", price_id)

    def test_zero_price_is_rejected_for_recurring_offer(self) -> None:
        with self.assertRaises(StripeBillingError):
            create_monthly_stripe_price(
                _FakeStripe(),
                product_id="prod_test",
                offer_code="crm_partner_v1",
                amount_cents=0,
                currency="eur",
            )

    def test_creates_one_time_price(self) -> None:
        self.assertEqual(
            "price_test",
            create_one_time_stripe_price(
                _FakeStripe(), product_id="prod_test", offer_code="module_flota_direct_1_1200", amount_cents=1200, currency="eur"
            ),
        )

    def test_supports_typed_stripe_objects(self) -> None:
        stripe = _TypedStripe()
        product_id = create_stripe_product(stripe, service_code="module_blog", service_name="Blogs", service_kind="module")
        self.assertEqual("prod_typed", product_id)
        self.assertEqual(
            "price_typed",
            create_one_time_stripe_price(stripe, product_id=product_id, offer_code="module_blog_direct_1_1_2_4900", amount_cents=4900, currency="eur"),
        )

    def test_cancellation_is_scheduled_at_period_end(self) -> None:
        stripe = _FakeStripe()
        stripe.Subscription = _FakeSubscription
        cancel_subscription_at_period_end(stripe, "sub_test")
        self.assertEqual(("sub_test", {"cancel_at_period_end": True}), _FakeSubscription.last_call)

    def test_creates_customer_billing_portal(self) -> None:
        stripe = _FakeStripe()
        stripe.billing_portal = _FakeBillingPortal
        self.assertEqual(
            "https://billing.stripe.test/session",
            create_customer_portal_session(stripe, customer_id="cus_test", return_url="https://panel.test/partner"),
        )

    def test_direct_billing_account_reuses_existing_customer(self) -> None:
        stripe = _FakeStripe()
        stripe.Customer = _FakeCustomer
        _FakeCustomer.calls = []
        conn = _DirectAccountConnection(existing_row={"id": 12, "stripe_customer_id": "cus_existing", "contact_email": "buyer@test.com"})
        account_id, customer_id = ensure_direct_billing_account(
            conn,
            stripe,
            contact_email="buyer@test.com",
            customer_name="Buyer",
            customer_metadata={"tenant_slug": "demo"},
        )
        self.assertEqual(12, account_id)
        self.assertEqual("cus_existing", customer_id)
        self.assertEqual([], _FakeCustomer.calls)

    def test_direct_billing_account_creates_customer_when_missing(self) -> None:
        stripe = _FakeStripe()
        stripe.Customer = _FakeCustomer
        _FakeCustomer.calls = []
        conn = _DirectAccountConnection()
        account_id, customer_id = ensure_direct_billing_account(
            conn,
            stripe,
            contact_email="buyer@test.com",
            customer_name="Buyer",
            customer_metadata={"tenant_slug": "demo"},
        )
        self.assertEqual(77, account_id)
        self.assertEqual("cus_test_1", customer_id)
        self.assertEqual("buyer@test.com", _FakeCustomer.calls[0]["email"])

    def test_customer_access_url_uses_control_plane_base(self) -> None:
        with patch.dict(os.environ, {"CP_DOMAIN": "panel.test"}, clear=False):
            self.assertEqual("https://panel.test/customer/access/token123", control_plane_customer_access_url("token123"))

    def test_invoice_history_filters_by_subscription(self) -> None:
        conn = _InvoiceHistoryConnection([
            {
                "event_type": "invoice.paid",
                "processed_at": "2026-07-20 10:00:00",
                "created_at": "2026-07-20 09:59:00",
                "payload_json": json.dumps({"data": {"object": {"id": "in_ok", "subscription": "sub_ok", "amount_paid": 4900, "currency": "eur", "status": "paid"}}}),
            },
            {
                "event_type": "invoice.payment_failed",
                "processed_at": "2026-07-21 10:00:00",
                "created_at": "2026-07-21 09:59:00",
                "payload_json": json.dumps({"data": {"object": {"id": "in_other", "subscription": "sub_other", "amount_due": 1200, "currency": "eur", "status": "open"}}}),
            },
        ])
        history = list_customer_invoice_events(conn, "sub_ok")
        self.assertEqual(1, len(history))
        self.assertEqual("in_ok", history[0]["stripe_invoice_id"])
        self.assertEqual(4900, history[0]["amount_cents"])

    def test_customer_account_payment_history_is_limited_to_owned_subscriptions(self) -> None:
        history, has_portal = customer_account_payment_history(_CustomerAccountPaymentHistoryConnection(), 42)
        self.assertTrue(has_portal)
        self.assertEqual(1, len(history))
        self.assertEqual("Acme CRM", history[0]["tenant_label"])
        self.assertEqual("in_owned", history[0]["stripe_invoice_id"])
        self.assertEqual(5900, history[0]["amount_cents"])

    def test_tenant_billing_snapshot_aggregates_contract_and_direct_modules(self) -> None:
        conn = _TenantBillingSummaryConnection()
        direct_purchases = [
            {"module_slug": "support", "module_name": "Support", "status": "active", "acquisition_channel": "direct", "amount_cents": 1500, "billing_account_id": 77},
            {"module_slug": "docs", "module_name": "Docs", "status": "active", "acquisition_channel": "direct", "amount_cents": 700, "billing_account_id": 78},
        ]
        invoice_events = [{"event_type": "invoice.paid", "amount_cents": 6800, "created_at": "2026-07-26 10:00:00"}]
        with patch("app.tenant_entitlement_rows", return_value=direct_purchases), patch("app.list_customer_invoice_events", return_value=invoice_events):
            snapshot = tenant_billing_snapshot(conn, "acme")
        self.assertEqual("83.00 EUR", snapshot["monthly_total_label"])
        self.assertEqual(8300, snapshot["monthly_total_cents"])
        self.assertEqual(6800, snapshot["contract_monthly_cents"])
        self.assertEqual(1500, snapshot["direct_monthly_cents"])
        self.assertEqual(3200, snapshot["one_time_total_cents"])
        self.assertEqual("Cobro realizado", snapshot["invoice_events"][0]["event_type_label"])

    def test_creates_one_time_module_checkout(self) -> None:
        stripe = _FakeStripe()
        stripe.checkout = _FakeCheckout
        checkout = create_one_time_checkout(
            stripe,
            customer_id="cus_test",
            price_id="price_module_test",
            success_url="https://panel.test/success",
            cancel_url="https://panel.test/cancel",
            metadata={"module_slug": "blog"},
        )
        self.assertEqual("cs_module_test", checkout["id"])
        self.assertEqual("payment", _FakeCheckoutSession.last_request["mode"])
        self.assertEqual([{"price": "price_module_test", "quantity": 1}], _FakeCheckoutSession.last_request["line_items"])

    def test_partner_catalog_uses_general_crm_offer_when_partner_offer_is_missing(self) -> None:
        conn = _CatalogConnection([
            {"id": 11, "name": "CRM general", "sales_channel": "direct", "amount_cents": 4900, "currency": "eur", "stripe_price_id": "price_direct"},
        ])
        with patch("app.get_partner_channel_profile", return_value={"tier": "bronze"}), patch("app.active_partner_discount_rules", return_value=[]), patch("app.load_module_catalog", return_value=[]):
            catalog = partner_checkout_catalog(conn, 7)
        self.assertEqual("direct_fallback", catalog["base_offer_source"])
        self.assertEqual([11], [offer["id"] for offer in catalog["offers"]])

    def test_partner_catalog_keeps_base_offer_when_a_paid_module_has_no_offer(self) -> None:
        conn = _CatalogConnection([
            {"id": 11, "name": "CRM general", "sales_channel": "direct", "amount_cents": 4900, "currency": "eur", "stripe_price_id": "price_direct"},
        ])
        modules = [{
            "slug": "blog",
            "name": "Blogs",
            "billing": {"amount_cents": 4900, "currency": "EUR", "billing_type": "one_time", "channels": ["partner"]},
        }]
        with patch("app.get_partner_channel_profile", return_value={"tier": "bronze"}), patch("app.active_partner_discount_rules", return_value=[]), patch("app.load_module_catalog", return_value=modules):
            catalog = partner_checkout_catalog(conn, 7)
        self.assertEqual([11], [offer["id"] for offer in catalog["offers"]])
        self.assertEqual("", catalog["modules"][0]["stripe_price_id"])
        self.assertFalse(catalog["modules"][0]["available"])

    def test_partner_catalog_keeps_crm_offers_when_the_partner_profile_is_missing(self) -> None:
        conn = _CatalogConnection([
            {"id": 12, "name": "CRM partner", "sales_channel": "partner", "amount_cents": 8000, "currency": "eur", "stripe_price_id": "price_partner"},
        ])
        with patch("app.get_partner_channel_profile", return_value=None), patch("app.active_partner_discount_rules", return_value=[]), patch("app.load_module_catalog", return_value=[]):
            catalog = partner_checkout_catalog(conn, 0)
        self.assertEqual("bronze", catalog["tier"])
        self.assertEqual([12], [offer["id"] for offer in catalog["offers"]])

    def test_classify_request_operation_prioritizes_failed_queue(self) -> None:
        self.assertEqual(
            "failed",
            classify_request_operation({"billing_status": "trialing", "provision_status": "running", "queue_status": "failed"}),
        )

    def test_build_request_operations_attaches_latest_queue_by_slug_fallback(self) -> None:
        operations = build_request_operations(
            [{"id": 18, "slug": "pandacar", "billing_status": "checkout_pending", "provision_status": "pending"}],
            {
                "slug:pandacar": {
                    "id": 77,
                    "status": "queued",
                    "status_label": "en cola",
                    "progress_label": "Esperando turno",
                    "detail": "",
                    "finished_at": "",
                }
            },
        )
        self.assertEqual(1, len(operations))
        self.assertEqual(77, operations[0]["queue_job_id"])
        self.assertEqual("checkout", operations[0]["operation_state"])
        self.assertEqual(1, operations[0]["queue_attempt_no"])

    def test_provision_retry_plan_stops_after_configured_limit(self) -> None:
        plan = provision_retry_plan_from_job({"payload": {"attempt_no": 3, "auto_retry_limit": 3}})
        self.assertEqual(3, plan["attempt_no"])
        self.assertEqual(4, plan["next_attempt_no"])
        self.assertFalse(plan["should_auto_retry"])

    def test_partner_catalog_prioritizes_partner_crm_offer(self) -> None:
        conn = _CatalogConnection([
            {"id": 11, "name": "CRM general", "sales_channel": "direct", "amount_cents": 4900, "currency": "eur", "stripe_price_id": "price_direct"},
            {"id": 12, "name": "CRM partner", "sales_channel": "partner", "amount_cents": 4500, "currency": "eur", "stripe_price_id": "price_partner"},
        ])
        with patch("app.get_partner_channel_profile", return_value={"tier": "bronze"}), patch("app.active_partner_discount_rules", return_value=[]), patch("app.load_module_catalog", return_value=[]):
            catalog = partner_checkout_catalog(conn, 7)
        self.assertEqual("partner", catalog["base_offer_source"])
        self.assertEqual([12], [offer["id"] for offer in catalog["offers"]])

    def test_partner_checkout_accepts_the_general_offer_used_as_fallback(self) -> None:
        conn = _CatalogConnection([
            {"id": 11, "name": "CRM general", "sales_channel": "direct", "amount_cents": 4900, "currency": "eur", "stripe_price_id": "price_direct"},
        ])
        with patch("app.get_partner_channel_profile", return_value={"tier": "bronze"}), patch("app.active_partner_discount_rules", return_value=[]), patch("app.load_module_catalog", return_value=[]):
            offer, modules, tier = contract_lines_for_partner_checkout(conn, partner_id=7, offer_id=11, selected_slugs=[])
        self.assertEqual(11, offer["id"])
        self.assertEqual([], modules)
        self.assertEqual("bronze", tier)

    def test_partner_catalog_applies_module_percent_discount_without_bounds(self) -> None:
        conn = _CatalogConnection(
            [{"id": 12, "name": "CRM partner", "sales_channel": "partner", "amount_cents": 3999, "currency": "eur", "stripe_price_id": "price_partner"}],
            [{"id": 31, "service_code": "module_control_horas", "amount_cents": 2900, "currency": "eur", "stripe_price_id": "price_module"}],
        )
        modules = [{
            "slug": "control_horas",
            "name": "Control de Horas",
            "billing": {"amount_cents": 2900, "currency": "EUR", "billing_type": "one_time", "channels": ["partner"]},
        }]
        rules = [{
            "applies_to": "module",
            "min_amount_cents": None,
            "max_amount_cents": None,
            "discount_type": "percent",
            "discount_value": 15,
        }]
        with patch("app.get_partner_channel_profile", return_value={"tier": "gold"}), patch("app.active_partner_discount_rules", return_value=rules), patch("app.load_module_catalog", return_value=modules):
            catalog = partner_checkout_catalog(conn, 7)
        self.assertEqual(435, catalog["modules"][0]["discount_cents"])
        self.assertEqual(2465, catalog["modules"][0]["net_amount_cents"])
        self.assertEqual("15% partner", catalog["modules"][0]["rule_label"])

    def test_direct_checkout_uses_only_direct_catalog_without_partner_discount(self) -> None:
        conn = _CatalogConnection(
            [{"id": 21, "name": "CRM directo", "sales_channel": "direct", "amount_cents": 8000, "currency": "EUR", "stripe_price_id": "price_direct"}],
            [{"id": 22, "service_code": "module_blog", "amount_cents": 4900, "currency": "EUR", "stripe_price_id": "price_blog"}],
        )
        modules = [{
            "slug": "blog", "name": "Blogs",
            "billing": {"amount_cents": 4900, "currency": "EUR", "billing_type": "one_time", "channels": ["direct"]},
        }]
        with patch("app.load_module_catalog", return_value=modules):
            catalog = direct_checkout_catalog(conn)
            offer, selected = contract_lines_for_direct_checkout(conn, offer_id=21, selected_slugs=["blog"])
        self.assertEqual([21], [item["id"] for item in catalog["offers"]])
        self.assertEqual("price_direct", offer["stripe_price_id"])
        self.assertEqual("price_blog", selected[0]["stripe_price_id"])
        self.assertNotIn("discount_cents", selected[0])

    def test_public_order_csp_allows_only_the_configured_landing_origins(self) -> None:
        with app.test_request_context("/order?embed=1"):
            response = protect_public_order_embedding(Response("ok"))
        csp = response.headers["Content-Security-Policy"]
        self.assertIn("https://nexgestion.es", csp)
        self.assertIn("https://*.forgenex.com", csp)
        self.assertNotIn("X-Frame-Options", response.headers)

    def test_customer_turnstile_is_disabled_unless_public_forms_opt_in(self) -> None:
        with patch("app.CP_CUSTOMER_TURNSTILE_ENABLED", False), patch("app.CP_TURNSTILE_SITE_KEY", "site"), patch("app.CP_TURNSTILE_SECRET_KEY", "secret"):
            self.assertFalse(customer_turnstile_enabled())
        with patch("app.CP_CUSTOMER_TURNSTILE_ENABLED", True), patch("app.CP_TURNSTILE_SITE_KEY", "site"), patch("app.CP_TURNSTILE_SECRET_KEY", "secret"):
            self.assertTrue(customer_turnstile_enabled())

    def test_public_order_turnstile_fails_closed_without_keys(self) -> None:
        with patch("app.CP_PUBLIC_ORDER_TURNSTILE_ENABLED", True), patch("app.CP_TURNSTILE_SITE_KEY", "site"), patch("app.CP_TURNSTILE_SECRET_KEY", "secret"):
            self.assertTrue(public_order_turnstile_enabled())
        with patch("app.CP_PUBLIC_ORDER_TURNSTILE_ENABLED", True), patch("app.CP_TURNSTILE_SITE_KEY", ""), patch("app.CP_TURNSTILE_SECRET_KEY", ""):
            self.assertFalse(public_order_turnstile_enabled())

    def test_invitation_email_html_contains_logo_and_cta(self) -> None:
        html = invitation_email_html(
            title="Activa tu CRM",
            intro="Hola, bienvenido a bordo.",
            cta_url="https://panel.test/order?token=abc",
            cta_label="Activar mi CRM",
            footer_note="Caduca pronto.",
        )
        self.assertIn("/static/logo.png", html)
        self.assertIn("Activar mi CRM", html)
        self.assertIn("https://panel.test/order?token=abc", html)

    def test_hydrated_invitation_exposes_copyable_public_url(self) -> None:
        direct = hydrate_invitation_row({
            "status": "pending",
            "expires_at": "2999-01-01 00:00:00",
            "accepted_slug": "",
            "invitation_kind": "direct_public",
            "public_token": "direct-token",
        })
        partner = hydrate_invitation_row({
            "status": "pending",
            "expires_at": "2999-01-01 00:00:00",
            "accepted_slug": "",
            "invitation_kind": "partner",
            "public_token": "partner-token",
        })
        self.assertIn("/refer/direct-token", direct["public_url"])
        self.assertIn("/invite/partner-token", partner["public_url"])

    def test_direct_invitation_email_sends_html_alternative(self) -> None:
        invitation = {"recipient_email": "cliente@test.local", "recipient_name": "Cliente", "public_url": "https://panel.test/refer/abc"}
        with patch("app.smtp_send_from_tools", return_value=(True, "ok")) as send:
            ok, detail = send_direct_invitation_email(invitation)
        self.assertTrue(ok)
        self.assertEqual("ok", detail)
        args = send.call_args.args
        self.assertEqual("cliente@test.local", args[0])
        self.assertIn("Bienvenido a bordo", args[2])
        self.assertIn("<html", args[3])
        self.assertIn("Crear mi CRM", args[3])

    def test_all_demo_module_slugs_includes_every_sale_enabled_module_slug(self) -> None:
        modules = [
            {"slug": "blog", "billing": {"sale_enabled": True}},
            {"slug": "control_horas", "billing": {"sale_enabled": True}},
        ]
        with patch("app.load_module_catalog", return_value=modules):
            self.assertEqual(["blog", "control_horas"], all_demo_module_slugs())

    def test_partner_demo_slots_are_reserved_from_public_slugs(self) -> None:
        self.assertTrue(is_reserved_partner_demo_slot("demo"))
        self.assertTrue(is_reserved_partner_demo_slot("demo49"))
        self.assertFalse(is_reserved_partner_demo_slot("demo50"))
        self.assertFalse(is_reserved_partner_demo_slot("demo-cliente"))

    def test_list_demo_rows_is_read_only_and_does_not_run_maintenance(self) -> None:
        with patch("app.cleanup_expired_demos_inline") as cleanup, patch("app.sync_missing_demo_artifacts_inline") as sync:
            rows = list_demo_rows(
                _DemoConnection([{"id": 1, "status": "active", "expires_at": "2999-01-01 00:00:00", "admin_password": "secret"}])
            )
        cleanup.assert_not_called()
        sync.assert_not_called()
        self.assertEqual(1, len(rows))
        self.assertNotIn("admin_password", rows[0])

    def test_list_demo_rows_marks_queued_and_running_as_creating(self) -> None:
        demo_rows = [
            {"id": 1, "status": "queued", "expires_at": "2999-01-01 00:00:00"},
            {"id": 2, "status": "running", "expires_at": "2999-01-01 00:00:00"},
        ]
        with patch("app.cleanup_expired_demos_inline"), patch("app.sync_missing_demo_artifacts_inline"):
            rows = list_demo_rows(_DemoConnection(demo_rows))
        self.assertEqual(["creating", "creating"], [row["display_status"] for row in rows])

    def test_sync_missing_demo_artifacts_marks_active_demo_as_purged(self) -> None:
        fake_conn = _DemoSyncConnection([{"id": 7, "tenant_slug": "demo7", "slot_slug": "demo7"}])
        with tempfile.TemporaryDirectory() as tmp:
            with patch("app.STACK_ROOT", Path(tmp)), patch("app.db", return_value=fake_conn), patch("app.invalidate_runtime_caches"):
                purged = sync_missing_demo_artifacts_inline()
        self.assertEqual(1, purged)
        self.assertEqual(1, len(fake_conn.updates))
        self.assertIn("demo7", fake_conn.deletes[0][1])
        self.assertTrue(fake_conn.committed)
        self.assertTrue(fake_conn.closed)

    def test_trial_subscription_can_keep_a_contract_discount(self) -> None:
        stripe = _FakeStripe()
        stripe.checkout = _FakeCheckout
        create_subscription_checkout(
            stripe,
            customer_id="cus_test",
            price_id="price_crm_test",
            trial_days=14,
            success_url="https://panel.test/success",
            cancel_url="https://panel.test/cancel",
            metadata={"request_id": "1"},
            discounts=[{"coupon": "coupon_partner"}],
        )
        self.assertEqual("subscription", _FakeCheckoutSession.last_request["mode"])
        self.assertEqual([{"coupon": "coupon_partner"}], _FakeCheckoutSession.last_request["discounts"])
        self.assertEqual(14, _FakeCheckoutSession.last_request["subscription_data"]["trial_period_days"])

    def test_public_trial_checkout_does_not_collect_card_and_creates_invoice_at_end(self) -> None:
        stripe = _FakeStripe()
        stripe.checkout = _FakeCheckout
        create_subscription_checkout(
            stripe,
            customer_id="cus_public",
            price_id="price_crm_public",
            trial_days=14,
            success_url="https://panel.test/success",
            cancel_url="https://panel.test/cancel",
            metadata={"signup_mode": "public_demo"},
            payment_method_collection="if_required",
            missing_payment_method="create_invoice",
        )
        request = _FakeCheckoutSession.last_request
        self.assertEqual("if_required", request["payment_method_collection"])
        self.assertEqual(
            {"end_behavior": {"missing_payment_method": "create_invoice"}},
            request["subscription_data"]["trial_settings"],
        )

    def test_pay_now_checkout_does_not_send_zero_trial_to_stripe(self) -> None:
        stripe = _FakeStripe()
        stripe.checkout = _FakeCheckout
        create_subscription_checkout(
            stripe,
            customer_id="cus_public",
            price_id="price_crm_public",
            trial_days=0,
            success_url="https://panel.test/success",
            cancel_url="https://panel.test/cancel",
            metadata={"checkout_mode": "pay_now"},
        )
        self.assertNotIn("trial_period_days", _FakeCheckoutSession.last_request["subscription_data"])

    def test_private_contract_checkout_combines_recurring_and_one_time_prices(self) -> None:
        stripe = _FakeStripe()
        stripe.checkout = _FakeCheckout
        create_private_contract_checkout(
            stripe,
            customer_id="cus_private",
            line_items=[
                {"price_id": "price_monthly", "line_kind": "recurring"},
                {"price_id": "price_setup", "line_kind": "one_time"},
            ],
            success_url="https://panel.test/success",
            cancel_url="https://panel.test/cancel",
            metadata={"private_contract_id": "12"},
        )
        self.assertEqual("subscription", _FakeCheckoutSession.last_request["mode"])
        self.assertEqual(
            [{"price": "price_monthly", "quantity": 1}, {"price": "price_setup", "quantity": 1}],
            _FakeCheckoutSession.last_request["line_items"],
        )
        self.assertEqual("12", _FakeCheckoutSession.last_request["metadata"]["private_contract_id"])

    def test_private_contract_checkout_uses_payment_mode_for_one_time_only(self) -> None:
        stripe = _FakeStripe()
        stripe.checkout = _FakeCheckout
        create_private_contract_checkout(
            stripe,
            customer_id="cus_private",
            line_items=[{"price_id": "price_setup", "line_kind": "one_time"}],
            success_url="https://panel.test/success",
            cancel_url="https://panel.test/cancel",
            metadata={"private_contract_id": "13"},
        )
        self.assertEqual("payment", _FakeCheckoutSession.last_request["mode"])
        self.assertNotIn("subscription_data", _FakeCheckoutSession.last_request)

    def test_private_contract_checkout_rejects_unknown_line_kind(self) -> None:
        stripe = _FakeStripe()
        stripe.checkout = _FakeCheckout
        with self.assertRaises(StripeBillingError):
            create_private_contract_checkout(
                stripe,
                customer_id="cus_private",
                line_items=[{"price_id": "price_setup", "line_kind": "unknown"}],
                success_url="https://panel.test/success",
                cancel_url="https://panel.test/cancel",
                metadata={"private_contract_id": "14"},
            )

    def test_trial_module_items_are_added_only_to_the_final_draft_invoice(self) -> None:
        stripe = _FakeStripe()
        stripe.InvoiceItem = _FakeInvoiceItem
        _FakeInvoiceItem.calls = []
        add_invoice_item_from_price(
            stripe, customer_id="cus_test", invoice_id="in_test", price_id="price_module", metadata={"line": "7"}, idempotency_key="event-line"
        )
        add_invoice_discount_item(
            stripe, customer_id="cus_test", invoice_id="in_test", amount_cents=500, currency="eur",
            description="Descuento partner", metadata={"line": "7"},
            idempotency_key="event-line-discount",
        )
        self.assertEqual("price_module", _FakeInvoiceItem.calls[0]["price"])
        self.assertEqual(-500, _FakeInvoiceItem.calls[1]["amount"])
        self.assertEqual("in_test", _FakeInvoiceItem.calls[1]["invoice"])
        self.assertEqual("event-line", _FakeInvoiceItem.calls[0]["idempotency_key"])
        self.assertEqual("event-line-discount", _FakeInvoiceItem.calls[1]["idempotency_key"])

    def test_trial_module_items_ignore_subscription_create_invoices(self) -> None:
        self.assertFalse(should_attach_trial_module_items("draft", "subscription_create"))
        self.assertTrue(should_attach_trial_module_items("draft", "subscription_cycle"))

    def test_billing_cycle_end_prefers_invoice_line_periods(self) -> None:
        event_data = {
            "period_end": 1780000000,
            "lines": {
                "data": [
                    {"period": {"end": 1781000000}},
                    {"period": {"end": 1782000000}},
                ]
            },
        }
        self.assertEqual("2026-06-21 00:00:00", billing_cycle_end_iso_from_event(event_data))

    def test_subscription_update_status_tracks_cancelling_and_reactivation(self) -> None:
        self.assertEqual(
            "cancelling",
            internal_billing_status_from_subscription_update({"cancel_at_period_end": True, "status": "active"}),
        )
        self.assertEqual(
            "active",
            internal_billing_status_from_subscription_update({"cancel_at_period_end": False, "status": "active"}),
        )
        self.assertEqual(
            "trialing",
            internal_billing_status_from_subscription_update({"cancel_at_period_end": False, "status": "trialing"}),
        )
        self.assertEqual(
            "past_due",
            internal_billing_status_from_subscription_update({"cancel_at_period_end": False, "status": "unpaid"}),
        )

class ControlPlaneCsrfTests(unittest.TestCase):
    def test_all_authenticated_template_posts_are_centrally_protected(self) -> None:
        template_root = Path(__file__).resolve().parents[1] / "templates"
        for filename in ("admin.html", "partner.html", "layout.html"):
            content = (template_root / filename).read_text(encoding="utf-8")
            for form in re.finditer(r'<form\b[^>]*\bmethod="post"[^>]*>', content):
                endpoint = re.search(r"url_for\('([A-Za-z0-9_]+)'", form.group(0))
                if endpoint:
                    self.assertIn(endpoint.group(1), CSRF_PROTECTED_MUTATION_ENDPOINTS, f"{filename}:{endpoint.group(1)}")
                    token_window = content[form.end():form.end() + 400]
                    self.assertIn('name="_csrf"', token_window, f"{filename}:{endpoint.group(1)}")

    def test_converted_mutations_reject_get_and_post_without_token(self) -> None:
        client = app.test_client()
        self.assertEqual(405, client.get("/admin/users/1/toggle-status").status_code)
        self.assertEqual(400, client.post("/admin/users/1/toggle-status").status_code)
        self.assertEqual(400, client.post("/partner/demos/create").status_code)

    def test_converted_mutation_accepts_the_session_token(self) -> None:
        with app.test_request_context(
            "/admin/users/1/toggle-status",
            method="POST",
            data={"_csrf": "known-token"},
        ):
            from flask import session

            session["cp_csrf_token"] = "known-token"
            self.assertIsNone(protect_control_plane_mutations_from_csrf())

    def test_client_ip_honors_forwarded_headers_only_from_trusted_proxy(self) -> None:
        with app.test_request_context("/order", headers={"X-Forwarded-For": "203.0.113.10"}, environ_base={"REMOTE_ADDR": "198.51.100.20"}):
            self.assertEqual("198.51.100.20", control_plane_client_ip())
        with app.test_request_context("/order", headers={"X-Forwarded-For": "203.0.113.10"}, environ_base={"REMOTE_ADDR": "127.0.0.1"}):
            self.assertEqual("203.0.113.10", control_plane_client_ip())


class TenantModuleAcquisitionTests(unittest.TestCase):
    def test_store_catalog_marks_only_active_entitlements_as_owned(self) -> None:
        class _Connection:
            def execute(self, query, _params=()):
                normalized = " ".join(str(query).split())
                if normalized.startswith("SELECT id FROM tenants"):
                    return SimpleNamespace(fetchone=lambda: {"id": 41})
                if normalized.startswith("SELECT module_slug FROM tenant_module_entitlements"):
                    return SimpleNamespace(fetchall=lambda: [{"module_slug": "calendar"}])
                raise AssertionError(f"Consulta inesperada: {normalized}")

            def close(self):
                return None

        catalog = [
            {"slug": "calendar", "billing": {"channels": ["direct"], "amount_cents": 0}},
            {"slug": "contracts", "billing": {"channels": ["direct"], "amount_cents": 700}},
        ]
        with (
            patch("app.verify_tenant_api_signature", return_value=True),
            patch("app.db", return_value=_Connection()),
            patch("app.load_module_catalog", return_value=catalog),
            app.test_request_context("/api/v1/tenant/store/catalog", method="POST", json={"tenant_slug": "demo"}),
        ):
            response = tenant_store_catalog_api()

        self.assertEqual(200, response.status_code)
        modules = {item["slug"]: item for item in response.get_json()["modules"]}
        self.assertTrue(modules["calendar"]["owned"])
        self.assertFalse(modules["contracts"]["owned"])
    def test_existing_entitlement_reconciles_the_tenant_before_reporting_owned(self) -> None:
        class _Connection:
            def execute(self, query, _params=()):
                normalized = " ".join(str(query).split())
                if normalized.startswith("SELECT id, slug FROM tenants"):
                    return SimpleNamespace(fetchone=lambda: {"id": 41, "slug": "demo"})
                if normalized.startswith("SELECT status FROM tenant_module_entitlements"):
                    return SimpleNamespace(fetchone=lambda: {"status": "active"})
                raise AssertionError(f"Consulta inesperada: {normalized}")

            def close(self):
                return None

        connection = _Connection()
        module = {
            "slug": "contracts",
            "name": "Contratos",
            "billing": {"channels": ["direct"], "amount_cents": 0, "currency": "EUR"},
        }
        with (
            patch("app.verify_tenant_api_signature", return_value=True),
            patch("app.db", return_value=connection),
            patch("app.load_module_catalog", return_value=[module]),
            patch("app.sync_tenant_module_entitlements", return_value=(True, "ok")) as sync,
            app.test_request_context(
                "/api/v1/tenant/modules/acquire",
                method="POST",
                json={"tenant_slug": "demo", "module_slug": "contracts", "buyer_email": "admin@example.test"},
            ),
        ):
            response = acquire_tenant_module()

        self.assertEqual(200, response.status_code)
        self.assertTrue(response.get_json()["owned"])
        sync.assert_called_once_with(
            connection,
            tenant_slug="demo",
            tenant_id=41,
            actor={"id": 0, "role": "tenant", "email": "admin@example.test"},
            reason="Reconciliación de adquisición directa contracts",
        )

    def test_free_acquisition_marks_entitlement_pending_and_hides_runtime_diagnostics_on_sync_failure(self) -> None:
        statements: list[str] = []

        class _Connection:
            def __init__(self):
                self.commits = 0

            def execute(self, query, _params=()):
                normalized = " ".join(str(query).split())
                statements.append(normalized)
                if normalized.startswith("SELECT id, slug FROM tenants"):
                    return SimpleNamespace(fetchone=lambda: {"id": 41, "slug": "demo"})
                if normalized.startswith("SELECT status FROM tenant_module_entitlements"):
                    return SimpleNamespace(fetchone=lambda: None)
                return SimpleNamespace(lastrowid=0)

            def commit(self):
                self.commits += 1

            def rollback(self):
                return None

            def close(self):
                return None

        connection = _Connection()
        module = {
            "slug": "contracts",
            "name": "Contratos",
            "billing": {"channels": ["direct"], "amount_cents": 0, "currency": "EUR"},
        }
        with (
            patch("app.verify_tenant_api_signature", return_value=True),
            patch("app.db", return_value=connection),
            patch("app.load_module_catalog", return_value=[module]),
            patch("app.sync_tenant_module_entitlements", return_value=(False, "docker compose traceback /opt/nexgestion")),
            patch("app.audit_log") as audit,
            app.test_request_context(
                "/api/v1/tenant/modules/acquire",
                method="POST",
                json={"tenant_slug": "demo", "module_slug": "contracts", "buyer_email": "admin@example.test"},
            ),
        ):
            response, status_code = acquire_tenant_module()

        payload = response.get_json()
        self.assertEqual(409, status_code)
        self.assertTrue(payload["retryable"])
        self.assertNotIn("docker", payload["error"].lower())
        self.assertTrue(any("UPDATE tenant_module_entitlements SET status = 'sync_pending'" in statement for statement in statements))
        self.assertEqual(2, connection.commits)
        audit.assert_called_once()

    def test_paid_acquisition_rejects_a_delegated_partner_before_creating_checkout(self) -> None:
        class _Connection:
            def execute(self, query, _params=()):
                normalized = " ".join(str(query).split())
                if normalized.startswith("SELECT id, slug FROM tenants"):
                    return SimpleNamespace(fetchone=lambda: {"id": 41, "slug": "demo"})
                if normalized.startswith("SELECT status FROM tenant_module_entitlements"):
                    return SimpleNamespace(fetchone=lambda: None)
                if normalized.startswith("SELECT owner_user.email"):
                    return SimpleNamespace(fetchone=lambda: None)
                raise AssertionError(f"Consulta inesperada: {normalized}")

            def close(self):
                return None

        module = {
            "slug": "contracts",
            "name": "Contratos",
            "billing": {"channels": ["direct"], "amount_cents": 700, "currency": "EUR"},
        }
        with (
            patch("app.verify_tenant_api_signature", return_value=True),
            patch("app.db", return_value=_Connection()),
            patch("app.load_module_catalog", return_value=[module]),
            patch("app.stripe_client") as stripe,
            app.test_request_context(
                "/api/v1/tenant/modules/acquire",
                method="POST",
                json={"tenant_slug": "demo", "module_slug": "contracts", "buyer_email": "partner@example.test"},
            ),
        ):
            response, status_code = acquire_tenant_module()

        self.assertEqual(403, status_code)
        self.assertIn("titular", response.get_json()["error"])
        stripe.assert_not_called()


class StripeWebhookQueueTests(unittest.TestCase):
    def test_webhook_persists_and_queues_without_running_business_effects(self) -> None:
        statements: list[str] = []

        class _WebhookConnection:
            def execute(self, query, _params=()):
                statements.append(" ".join(str(query).split()))
                if "SELECT processing_status FROM billing_webhook_events" in str(query):
                    return SimpleNamespace(fetchone=lambda: None)
                return SimpleNamespace(lastrowid=42)

            def commit(self):
                return None

            def rollback(self):
                return None

            def close(self):
                return None

        event = {"id": "evt_durable", "type": "invoice.paid", "data": {"object": {"id": "in_test"}}}
        with patch("app.db", return_value=_WebhookConnection()), patch("app.load_stripe_billing_config", return_value=SimpleNamespace(webhook_secret="test")), patch("app.stripe_client"), patch("app.construct_webhook_event", return_value=event), patch("app.process_stripe_webhook_event") as process_event:
            response = app.test_client().post("/stripe/webhook", data=b"{}", headers={"Stripe-Signature": "test"})
        self.assertEqual(200, response.status_code)
        process_event.assert_not_called()
        self.assertTrue(any("INSERT INTO billing_webhook_events" in statement for statement in statements))
        self.assertTrue(any("INSERT INTO background_jobs" in statement for statement in statements))

    def test_background_worker_dispatches_stripe_events_to_the_durable_handler(self) -> None:
        with patch("app.process_stripe_webhook_job") as process_job:
            process_background_job({"id": 17, "job_type": "stripe_webhook", "payload": {"stripe_event_id": "evt_test"}})
        process_job.assert_called_once()


if __name__ == "__main__":
    unittest.main()
