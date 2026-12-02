from __future__ import annotations

import importlib.util
import hashlib
import hmac
import re
import time
import unittest
from pathlib import Path
from unittest.mock import MagicMock, patch

from flask import session

from app import _decrypt_integration_client_secret, _encrypt_integration_client_secret, app, control_plane_login_return_url, google_integration_config, google_integration_return_url, google_login_config, notify_tenant_provisioned, user_can_use_customer_account, verify_tenant_integration_signature


class GoogleControlAuthTests(unittest.TestCase):
    @unittest.skipUnless(importlib.util.find_spec("cryptography") is not None, "cryptography no está instalado en este entorno")
    def test_integration_client_secret_is_encrypted_and_bound_to_tenant_and_client(self) -> None:
        with patch.dict("os.environ", {"CP_SECRET_KEY": "test-control-plane-key"}, clear=False):
            ciphertext = _encrypt_integration_client_secret("tenant-secret", "acme", "tic_client")
            self.assertNotIn("tenant-secret", ciphertext)
            self.assertEqual("tenant-secret", _decrypt_integration_client_secret(ciphertext, "acme", "tic_client"))
            with self.assertRaises(Exception):
                _decrypt_integration_client_secret(ciphertext, "other", "tic_client")

    def test_tenant_integration_signature_binds_client_tenant_and_rejects_replay(self) -> None:
        class Result:
            def __init__(self, row=None, rowcount=0):
                self._row = row
                self.rowcount = rowcount

            def fetchone(self):
                return self._row

        class Connection:
            def __init__(self, *, client_status="active", tenant_status="running"):
                self.nonces = set()
                self.commits = 0
                self.client_status = client_status
                self.tenant_status = tenant_status

            def execute(self, sql, params=()):
                if "FROM tenant_integration_clients" in sql:
                    return Result({
                        "tenant_slug": "acme",
                        "client_id": params[0],
                        "secret_encrypted": "ciphertext",
                        "status": self.client_status,
                        "tenant_status": self.tenant_status,
                    })
                if sql.startswith("INSERT IGNORE"):
                    key = (params[0], params[1])
                    if key in self.nonces:
                        return Result(rowcount=0)
                    self.nonces.add(key)
                    return Result(rowcount=1)
                return Result()

            def commit(self):
                self.commits += 1

        client_id = "tic_" + "a" * 32
        nonce = "n" * 32
        body = b'{"capability":"calendar_work"}'
        timestamp = str(int(time.time()))
        canonical = f"POST\n/integration/test\n{timestamp}\n{nonce}\n{body.decode('utf-8')}"
        signature = hmac.new(b"tenant-secret", canonical.encode("utf-8"), hashlib.sha256).hexdigest()
        headers = {"X-CRM-ID": client_id, "X-CRM-TS": timestamp, "X-CRM-NONCE": nonce, "X-CRM-SIGN": signature}
        conn = Connection()

        with patch("app._decrypt_integration_client_secret", return_value="tenant-secret"):
            with app.test_request_context("/integration/test", method="POST", headers=headers):
                self.assertTrue(verify_tenant_integration_signature(conn, body, "acme"))
            with app.test_request_context("/integration/test", method="POST", headers=headers):
                self.assertFalse(verify_tenant_integration_signature(conn, body, "acme"))

        self.assertEqual(2, conn.commits)

        with patch("app._decrypt_integration_client_secret", return_value="tenant-secret"):
            with app.test_request_context("/integration/test", method="POST", headers=headers):
                self.assertFalse(verify_tenant_integration_signature(Connection(client_status="revoked"), body, "acme"))
            with app.test_request_context("/integration/test", method="POST", headers=headers):
                self.assertFalse(verify_tenant_integration_signature(Connection(tenant_status="stopped"), body, "acme"))

    def test_anonymous_customer_account_redirects_to_login_and_retains_only_account_return(self) -> None:
        client = app.test_client()

        response = client.get("/account")

        self.assertEqual(302, response.status_code)
        self.assertTrue(response.headers["Location"].endswith("/login"))
        with client.session_transaction() as session_data:
            self.assertEqual("/account", session_data.get("cp_login_return_path"))

    def test_customer_account_return_is_consumed_after_login(self) -> None:
        with app.test_request_context("/"):
            session["cp_login_return_path"] = "/account"
            self.assertEqual("/account", control_plane_login_return_url())
            self.assertNotIn("cp_login_return_path", session)

    def test_partner_and_admin_can_use_their_own_customer_account(self) -> None:
        conn = MagicMock()

        self.assertTrue(user_can_use_customer_account(conn, {"role": "customer"}))
        self.assertTrue(user_can_use_customer_account(conn, {"role": "partner"}))
        self.assertTrue(user_can_use_customer_account(conn, {"role": "admin_global"}))
        self.assertTrue(user_can_use_customer_account(conn, {"role": "superadmin"}))
        conn.execute.assert_not_called()

    def test_partner_courtesy_has_one_assignment_and_deactivation_converts_without_stripe(self) -> None:
        source = (Path(__file__).resolve().parents[1] / "app.py").read_text(encoding="utf-8")
        create_start = source.index("def create_partner_courtesy_request")
        create_body = source[create_start : source.index("\ndef convert_partner_courtesy_to_direct_trial", create_start)]
        convert_start = source.index("def convert_partner_courtesy_to_direct_trial")
        convert_body = source[convert_start : source.index("\ndef operation_segment_counts", convert_start)]
        toggle_start = source.index("def toggle_user_status")
        toggle_body = source[toggle_start : source.index("\n\n@app.post(\"/admin/users/<int:user_id>/reset-password\")", toggle_start)]

        self.assertIn("partner_courtesy_tenants", create_body)
        self.assertIn("source_type,commercial_regime", create_body)
        self.assertIn("'partner_courtesy','partner_courtesy'", create_body)
        self.assertIn("commercial_regime='direct_self_service'", convert_body)
        self.assertIn("trialing", convert_body)
        self.assertIn("timedelta(days=14)", convert_body)
        self.assertNotIn("stripe_client", convert_body)
        self.assertIn("convert_partner_courtesy_to_direct_trial", toggle_body)
        self.assertIn("role='customer',is_active=1", toggle_body)

    def test_provisioning_uses_current_request_billing_state_after_partner_conversion(self) -> None:
        source = (Path(__file__).resolve().parents[1] / "app.py").read_text(encoding="utf-8")
        worker_start = source.index("def process_tenant_provision_job")
        worker_body = source[worker_start : source.index("\ndef process_tenant_retention_purge_job", worker_start)]

        self.assertIn("current_request = conn.execute", worker_body)
        self.assertIn("SELECT billing_status,next_payment_due_at FROM tenant_requests", worker_body)
        self.assertIn('current_request["billing_status"]', worker_body)

    def test_all_customer_account_mutations_use_the_buyer_capability(self) -> None:
        source = (Path(__file__).resolve().parents[1] / "app.py").read_text(encoding="utf-8")
        account_area = source[source.index('def customer_account():') : source.index('\n\n@app.get("/customer")', source.index('def customer_account():'))]

        self.assertEqual(8, account_area.count("user_can_use_customer_account(conn, user)"))
        self.assertNotIn('user_has_role(conn, user, "customer")', account_area)

    def test_customer_tenant_provision_sends_a_secret_free_admin_notice(self) -> None:
        conn = MagicMock()
        conn.execute.return_value.fetchall.return_value = [{"email": "admin@example.test"}, {"email": "admin@example.test"}]
        payload = {
            "slug": "flotaindias",
            "domain": "flotaindias.nexgestion.es",
            "admin_email": "cliente@example.test",
            "admin_password": "must-not-leak",
            "request_id": 87,
        }
        with patch("app.db", return_value=conn), patch("app.smtp_send_from_tools", return_value=(True, "ok")) as send:
            notify_tenant_provisioned(payload=payload, actor={"role": "customer"})

        conn.close.assert_called_once()
        send.assert_called_once()
        recipient, subject, body = send.call_args.args
        self.assertEqual("admin@example.test", recipient)
        self.assertEqual("Nuevo CRM NEXGestion desplegado", subject)
        self.assertIn("flotaindias", body)
        self.assertIn("cliente@example.test", body)
        self.assertNotIn("must-not-leak", body)

    def test_google_redirect_uri_defaults_to_single_panel_callback(self) -> None:
        with patch.dict("os.environ", {"CP_DOMAIN": "panel.example.test", "CP_GOOGLE_REDIRECT_URI": ""}, clear=False):
            self.assertEqual(
                "https://panel.example.test/auth/google/callback",
                google_login_config()["redirect_uri"],
            )

    def test_google_integration_uses_its_own_client_and_fixed_callback(self) -> None:
        with patch.dict("os.environ", {"CP_DOMAIN": "panel.example.test", "CP_GOOGLE_INTEGRATION_CLIENT_ID": "integration-client", "CP_GOOGLE_INTEGRATION_CLIENT_SECRET": "integration-secret", "CP_GOOGLE_INTEGRATION_REDIRECT_URI": ""}, clear=False):
            config = google_integration_config()

        self.assertEqual("integration-client", config["client_id"])
        self.assertEqual("integration-secret", config["client_secret"])
        self.assertEqual("https://panel.example.test/auth/google/integrations/callback", config["redirect_uri"])

    def test_google_integration_return_is_derived_from_the_registered_tenant_domain(self) -> None:
        class Result:
            def fetchone(self):
                return {"domain": "acme.example.test", "status": "running"}

        class Connection:
            def execute(self, sql, params):
                self.sql = sql
                self.params = params
                return Result()

        conn = Connection()
        completion_ref = "c" * 40
        self.assertEqual(
            f"https://acme.example.test/google_auth.php?action=integration_complete&completion={completion_ref}",
            google_integration_return_url(conn, "acme", completion_ref),
        )
        self.assertEqual("", google_integration_return_url(conn, "acme", "short"))

    def test_google_integration_broker_is_separate_and_uses_one_time_encrypted_grants(self) -> None:
        root = Path(__file__).resolve().parents[1]
        source = (root / "app.py").read_text(encoding="utf-8")
        migration = (root / "migrations/mysql/20260912_0003_google_integration_broker.sql").read_text(encoding="utf-8")
        paths = {rule.rule for rule in app.url_map.iter_rules()}

        self.assertIn("/api/v1/tenant/integrations/google/start", paths)
        self.assertIn("/api/v1/tenant/integrations/google/redeem", paths)
        self.assertIn("/auth/google/integrations/callback", paths)
        self.assertIn("GOOGLE_CALENDAR_APP_CREATED_SCOPE", source)
        self.assertIn('access_type="offline"', source)
        self.assertIn('prompt="consent"', source)
        self.assertIn("verify_tenant_integration_signature", source)
        self.assertIn("_encrypt_integration_grant_secret", source)
        self.assertIn("refresh_token_encrypted", migration)
        self.assertIn("code_verifier", migration)
        self.assertIn("redeemed_at", migration)

    def test_google_control_routes_are_registered(self) -> None:
        paths = {rule.rule for rule in app.url_map.iter_rules()}
        self.assertIn("/auth/google/start", paths)
        self.assertIn("/auth/google/callback", paths)
        self.assertIn("/auth/google/register-partner", paths)
        self.assertIn("/admin/tenants/<slug>/integration-client/provision", paths)
        self.assertIn("/account", paths)
        self.assertIn("/account/onboarding", paths)
        self.assertIn("/account/assisted-claim", paths)
        self.assertIn("/account/profile", paths)
        self.assertIn('"customer_update_profile"', (Path(__file__).resolve().parents[1] / "app.py").read_text(encoding="utf-8"))
        self.assertIn("/account/requests/<int:request_id>/status", paths)
        self.assertIn("/account/requests/<int:request_id>/checkout", paths)
        self.assertIn("/account/requests/<int:request_id>/delegates/<int:partner_user_id>/revoke", paths)
        self.assertIn("/account/billing/portal", paths)
        self.assertIn("/partner/courtesy", paths)
        self.assertIn("/admin/users/<int:user_id>/courtesy", paths)
        self.assertIn("/refer/<token>", paths)
        self.assertIn("/partner/assisted-onboardings", paths)

    def test_pkce_migration_persists_verifier_for_both_google_state_tables(self) -> None:
        migration = (Path(__file__).resolve().parents[1] / "migrations/mysql/20260812_0025_google_oauth_pkce.sql").read_text(encoding="utf-8")
        self.assertIn("ALTER TABLE google_login_states", migration)
        self.assertIn("ALTER TABLE google_control_login_states", migration)
        self.assertEqual(2, migration.count("code_verifier"))

    def test_google_identity_exchange_neutralizes_scope_alias_comparison(self) -> None:
        source = (Path(__file__).resolve().parents[1] / "app.py").read_text(encoding="utf-8")
        start = source.index("def verified_google_identity")
        body = source[start : source.index("\ndef official_contact_for_actor", start)]
        self.assertIn("flow.oauth2session.scope = None", body)

    def test_header_distinguishes_linked_google_identity(self) -> None:
        layout = (Path(__file__).resolve().parents[1] / "templates/layout.html").read_text(encoding="utf-8")
        self.assertIn("google_linked_email", layout)
        self.assertIn("Google vinculado", layout)

    def test_google_callback_refreshes_cached_link_feedback(self) -> None:
        source = (Path(__file__).resolve().parents[1] / "app.py").read_text(encoding="utf-8")
        start = source.index("def control_plane_google_callback")
        body = source[start : source.index('\n\n@app.route("/auth/google/register-partner"', start)]
        self.assertGreaterEqual(body.count('session["google_linked_email"] = identity["email"]'), 3)

    def test_unknown_google_identity_creates_customer_not_partner(self) -> None:
        source = (Path(__file__).resolve().parents[1] / "app.py").read_text(encoding="utf-8")
        start = source.index("def control_plane_google_callback")
        body = source[start : source.index("\n\n@app.route(\"/auth/google/register-partner\"", start)]
        self.assertIn("'customer'", body)
        self.assertIn("customer_onboarding", body)
        self.assertNotIn("control_plane_google_partner_register", body)

    def test_customer_area_reads_owned_jobs_and_polls_real_status(self) -> None:
        root = Path(__file__).resolve().parents[1]
        source = (root / "app.py").read_text(encoding="utf-8")
        template = (root / "templates/customer_account.html").read_text(encoding="utf-8")
        self.assertIn("latest_background_jobs_for_requests", source)
        self.assertIn("requester_user_id=?", source)
        self.assertIn("customer_request_status", source)
        self.assertIn("data-status-url", template)
        self.assertIn("setInterval(refresh, 4000)", template)
        self.assertIn("data-countdown", template)
        self.assertIn("data-progress-fill", template)
        self.assertIn("customer_request_checkout", template)

    def test_customer_can_retry_only_its_own_failed_tenant_request(self) -> None:
        root = Path(__file__).resolve().parents[1]
        source = (root / "app.py").read_text(encoding="utf-8")
        template = (root / "templates/customer_account.html").read_text(encoding="utf-8")
        start = source.index("def customer_retry_request_provision")
        body = source[start : source.index('\n\n@app.route("/account/onboarding"', start)]
        self.assertIn("requester_user_id=?", body)
        self.assertIn("retry_failed_tenant_provision", body)
        self.assertIn("owner_role=\"customer\"", body)
        self.assertIn("customer.request_retry_provision", body)
        self.assertIn('"customer_retry_request_provision"', source)
        self.assertIn("{% if item['failed'] %}", template)
        self.assertIn("customer_retry_request_provision", template)
        self.assertIn('name="_csrf"', template)

    def test_customer_onboarding_requires_mobile_and_persists_optional_discovery(self) -> None:
        root = Path(__file__).resolve().parents[1]
        source = (root / "app.py").read_text(encoding="utf-8")
        template = (root / "templates/customer_onboarding.html").read_text(encoding="utf-8")
        start = source.index("def customer_onboarding")
        body = source[start : source.index('\n\n@app.post("/account/requests/', start)]
        self.assertIn('not form_data["business_name"] or not form_data["slug"] or not form_data["contact_phone"]', body)
        self.assertIn("control_plane_customer_profiles", body)
        self.assertIn("primary_need", body)
        self.assertIn("Propietario verificado", template)
        self.assertIn("data-domain-preview", template)
        self.assertIn('name="contact_phone" required', template)
        self.assertIn('name="primary_need"', template)

    def test_customer_account_hides_new_crm_action_during_unpaid_trial(self) -> None:
        root = Path(__file__).resolve().parents[1]
        source = (root / "app.py").read_text(encoding="utf-8")
        template = (root / "templates/customer_account.html").read_text(encoding="utf-8")
        start = source.index("def customer_new_crm_availability")
        body = source[start : source.index("\ndef operation_segment_counts", start)]
        self.assertIn("billing_status='trialing'", body)
        self.assertIn("trial_ends_at > UTC_TIMESTAMP()", body)
        self.assertIn("Ya tienes una prueba activa", body)
        self.assertIn("crm_availability['allowed']", template)
        self.assertIn("customer_update_profile", template)

    def test_customer_profile_discovery_migration_extends_canonical_profile(self) -> None:
        migration = (Path(__file__).resolve().parents[1] / "migrations/mysql/20260813_0027_customer_profile_discovery.sql").read_text(encoding="utf-8")
        self.assertIn("control_plane_customer_profiles", migration)
        self.assertIn("company_name", migration)
        self.assertIn("is_business", migration)
        self.assertIn("company_size", migration)
        self.assertIn("primary_need", migration)

    def test_customer_onboarding_insert_matches_all_request_values(self) -> None:
        source = (Path(__file__).resolve().parents[1] / "app.py").read_text(encoding="utf-8")
        start = source.index("def customer_onboarding")
        body = source[start : source.index('\n\n@app.get("/refer/<token>")', start)]
        self.assertIn("partner_referral_onboarding", body)
        self.assertIn("commercial_regime", body)
        self.assertIn("requester_user_id", body)
        self.assertIn("UPDATE tenant_invitations", body)
        self.assertIn('"direct_public"', body)
        self.assertIn('"direct_invitation_onboarding"', body)

    def test_legacy_order_without_token_redirects_to_authenticated_account(self) -> None:
        response = app.test_client().get("/order")

        self.assertEqual(302, response.status_code)
        self.assertTrue(response.headers["Location"].endswith("/account"))

    def test_direct_invitation_is_accepted_only_by_its_authenticated_email(self) -> None:
        source = (Path(__file__).resolve().parents[1] / "app.py").read_text(encoding="utf-8")
        start = source.index("def customer_onboarding")
        body = source[start : source.index('\n\n@app.get("/refer/<token>")', start)]

        self.assertIn('invitation_kind not in {"partner_referral", "direct_public"}', body)
        self.assertIn('str(referral.get("recipient_email")', body)

    def test_partner_referral_keeps_customer_owner_and_direct_checkout(self) -> None:
        source = (Path(__file__).resolve().parents[1] / "app.py").read_text(encoding="utf-8")
        referral_start = source.index("def partner_referral_start")
        referral_body = source[referral_start : source.index('\n\n@app.route("/partner/courtesy"', referral_start)]
        invitation_start = source.index("def create_partner_invitation")
        invitation_body = source[invitation_start : source.index("\ndef create_direct_invitation", invitation_start)]
        checkout_start = source.index("def partner_tenant_order_checkout")
        checkout_body = source[checkout_start : source.index("\n\nif __name__", checkout_start)]

        self.assertIn("'partner_referral'", invitation_body)
        self.assertIn("mismo Partner", invitation_body)
        self.assertIn("cp_partner_referral_token", referral_body)
        self.assertIn('"/account/onboarding"', referral_body)
        self.assertIn("enlace de referido", checkout_body)
        self.assertNotIn("create_subscription_checkout(", checkout_body.split("return redirect(url_for(\"partner_dashboard\"))", 1)[0])

    def test_partner_network_and_grants_are_historical_only(self) -> None:
        source = (Path(__file__).resolve().parents[1] / "app.py").read_text(encoding="utf-8")
        snapshot_start = source.index("def partner_commission_snapshot")
        snapshot_body = source[snapshot_start : source.index("\ndef generate_commission_ledger_for_period", snapshot_start)]
        ledger_start = source.index("def generate_commission_ledger_for_period")
        ledger_body = source[ledger_start : source.index("\ndef list_commission_ledger_rows", ledger_start)]
        grants_start = source.index("def admin_partner_module_grant_upsert")
        grants_body = source[grants_start : source.index("\n\n@app.post(\"/admin/partners/<int:partner_id>/delete\")", grants_start)]

        self.assertIn("indirect_billable = 0", snapshot_body)
        self.assertIn('"indirect_rate": 0.0', snapshot_body)
        self.assertIn("Historical periods are immutable", ledger_body)
        self.assertNotIn("INSERT INTO partner_module_grants", grants_body)
        self.assertIn("no se pueden crear nuevos", grants_body)

    def test_partner_courtesy_is_assigned_only_by_administration(self) -> None:
        root = Path(__file__).resolve().parents[1]
        source = (root / "app.py").read_text(encoding="utf-8")
        partner_route = source[source.index("def partner_courtesy_onboarding"):source.index("\n\n@app.post(\"/account/profile\")")]
        admin_route = source[source.index("def admin_assign_partner_courtesy"):source.index("\n\n@app.post(\"/admin/users/global\")")]
        profile = (root / "templates" / "admin_user_detail.html").read_text(encoding="utf-8")

        self.assertIn("abort(404)", partner_route)
        self.assertIn("require_superadmin()", admin_route)
        self.assertIn("assign_existing_tenant_as_partner_courtesy", admin_route)
        self.assertNotIn("create_partner_courtesy_request(conn", admin_route)
        self.assertIn("admin_assign_partner_courtesy", profile)
        self.assertIn('name="tenant_slug"', profile)

    def test_manual_partner_attribution_does_not_change_customer_commerce_or_access(self) -> None:
        source = (Path(__file__).resolve().parents[1] / "app.py").read_text(encoding="utf-8")
        start = source.index("def admin_assign_partner_tenant_attribution")
        body = source[start : source.index('\n\n@app.post("/admin/users/global")', start)]

        self.assertIn("require_superadmin()", body)
        self.assertIn("UPDATE tenants SET partner_id", body)
        self.assertNotIn("UPDATE tenant_requests", body)
        self.assertNotIn("tenant_account_memberships", body)

    def test_partner_dashboard_has_separated_tabs(self) -> None:
        root = Path(__file__).resolve().parents[1]
        source = (root / "app.py").read_text(encoding="utf-8")
        template = (root / "templates/partner_v2.html").read_text(encoding="utf-8")
        self.assertIn('"summary", "onboarding", "demos", "commissions", "tools"', source)
        self.assertIn('"partner_v2.html"', source)
        self.assertIn("hx-boost=\"true\"", template)
        self.assertIn("Clientes en onboarding", template)
        self.assertIn("Comisiones", template)
        self.assertIn("partner_profile['tier']|title", template)

    def test_partner_onboarding_separates_preparation_from_email_invitation(self) -> None:
        root = Path(__file__).resolve().parents[1]
        source = (root / "app.py").read_text(encoding="utf-8")
        template = (root / "templates/partner_v2.html").read_text(encoding="utf-8")
        start = source.index("def partner_create_assisted_onboarding")
        body = source[start : source.index('\n\n@app.post("/partner/invitations/<int:invitation_id>/revoke")', start)]

        self.assertIn("conn.commit()", body)
        self.assertNotIn("send_partner_invitation_email", body)
        self.assertIn("data-modal-open=\"partner-onboarding-create\"", template)
        self.assertIn("Crear CRM para cliente", template)
        self.assertIn("Enviar invitación", template)
        self.assertIn("partner_resend_invitation", template)

    def test_partner_onboarding_includes_manually_attributed_crms_without_an_invitation(self) -> None:
        root = Path(__file__).resolve().parents[1]
        source = (root / "app.py").read_text(encoding="utf-8")
        template = (root / "templates/partner_v2.html").read_text(encoding="utf-8")
        start = source.index("def partner_dashboard")
        body = source[start : source.index('\n\n@app.post("/partner/tenants/<slug>/module-entitlements")', start)]

        self.assertIn("partner_client_rows", body)
        self.assertIn('"kind": "attributed"', body)
        self.assertIn("partner_client_rows", template)
        self.assertIn("Seguimiento activo", template)

    def test_partner_client_directory_shows_operational_deadlines_without_billing_detail(self) -> None:
        root = Path(__file__).resolve().parents[1]
        source = (root / "app.py").read_text(encoding="utf-8")
        template = (root / "templates/partner_v2.html").read_text(encoding="utf-8")
        helper_start = source.index("def enrich_partner_direct_tenants")
        helper = source[helper_start : source.index("\ndef list_partner_rows", helper_start)]
        self.assertIn("trial_ends_at", helper)
        self.assertIn("legacy_billing_starts_at", helper)
        self.assertIn("client_next_milestone", helper)
        self.assertIn("Estado y plazo", template)
        self.assertIn("Próximo hito", template)
        self.assertIn("Abrir CRM", template)
        self.assertIn("La facturación, importes y titularidad", template)
        self.assertNotIn("amount_cents", template)

    def test_partner_can_invite_a_customer_or_send_safe_payment_access(self) -> None:
        root = Path(__file__).resolve().parents[1]
        source = (root / "app.py").read_text(encoding="utf-8")
        template = (root / "templates/partner_v2.html").read_text(encoding="utf-8")
        invite_start = source.index("def partner_create_invitation")
        invite_body = source[invite_start : source.index('\n\n@app.post("/partner/tenants/<slug>/customer-access")', invite_start)]
        access_start = source.index("def partner_send_customer_access")
        access_body = source[access_start : source.index('\n\n@app.post("/partner/assisted-onboardings")', access_start)]

        self.assertIn("control_plane_csrf_valid", invite_body)
        self.assertIn("send_partner_invitation_email", invite_body)
        self.assertIn("partner_id=?", access_body)
        self.assertIn("send_customer_access_email", access_body)
        self.assertIn("Invitar cliente", template)
        self.assertIn("Copiar enlace cliente", template)
        self.assertIn("Enviar acceso de pago", template)
        self.assertNotIn("Tu CRM base", template)

    def test_partner_portal_hides_purged_demo_history_and_names_private_modules(self) -> None:
        root = Path(__file__).resolve().parents[1]
        source = (root / "app.py").read_text(encoding="utf-8")
        template = (root / "templates/partner_v2.html").read_text(encoding="utf-8")

        self.assertIn('str(item.get("status") or "").strip().lower() != "purged"', source)
        self.assertIn("Módulos privados", template)
        self.assertIn("partner_upload_custom_module", template)

    def test_partner_portal_exposes_demo_credentials_but_only_requests_tenant_reset(self) -> None:
        root = Path(__file__).resolve().parents[1]
        source = (root / "app.py").read_text(encoding="utf-8")
        template = (root / "templates/partner_v2.html").read_text(encoding="utf-8")
        self.assertIn("admin_password_encrypted", source)
        self.assertIn("include_credentials=True", source)
        self.assertIn("credential_password", template)
        self.assertIn("partner_regenerate_demo_password", template)
        self.assertIn("partner_request_tenant_password_reset", template)
        self.assertIn("nunca verás su contraseña", template)
        self.assertIn("partner_request_tenant_password_reset", source)
        self.assertIn("partner_regenerate_demo_password", source)
        self.assertNotIn("client['admin_password']", template)

    def test_customer_checkout_is_owner_scoped_and_reuses_direct_billing(self) -> None:
        source = (Path(__file__).resolve().parents[1] / "app.py").read_text(encoding="utf-8")
        start = source.index("def customer_request_checkout")
        body = source[start : source.index('\n\n@app.get("/customer")', start)]
        self.assertIn("requester_user_id=?", body)
        self.assertIn("ensure_direct_billing_account", body)
        self.assertIn("contract_lines_for_direct_checkout", body)
        self.assertIn('"checkout_mode": "pay_now"', body)
        self.assertIn("trial_days=0", body)
        self.assertIn('{"trialing", "payment_required", "past_due", "checkout_pending"}', body)
        self.assertNotIn("La prueba sigue activa", body)

    def test_customer_account_offers_checkout_during_active_trial(self) -> None:
        root = Path(__file__).resolve().parents[1]
        source = (root / "app.py").read_text(encoding="utf-8")
        start = source.index("def customer_request_presentation")
        body = source[start : source.index("\ndef customer_new_crm_availability", start)]
        self.assertIn('billing_status in {"trialing", "payment_required", "past_due", "checkout_pending"}', body)

    def test_customer_account_keeps_legacy_schedule_visible_but_not_payable_early(self) -> None:
        root = Path(__file__).resolve().parents[1]
        source = (root / "app.py").read_text(encoding="utf-8")
        template = (root / "templates/customer_account.html").read_text(encoding="utf-8")
        presentation_start = source.index("def customer_request_presentation")
        presentation = source[presentation_start : source.index("\ndef customer_new_crm_availability", presentation_start)]
        self.assertIn("legacy_billing_starts_at", presentation)
        self.assertIn("billing_scheduled", template)
        self.assertIn("No se generará ningún cargo antes", template)

    def test_customer_account_commercial_preview_uses_the_published_direct_offer(self) -> None:
        root = Path(__file__).resolve().parents[1]
        source = (root / "app.py").read_text(encoding="utf-8")
        template = (root / "templates/customer_account.html").read_text(encoding="utf-8")
        start = source.index("def customer_account")
        body = source[start : source.index("\n\n@app.get(\"/account/requests/<int:request_id>/status\")", start)]
        self.assertIn("ORDER BY bo.amount_cents ASC, bo.id DESC", body)
        self.assertIn('direct_offer["formatted_amount"]', body)
        self.assertIn("crm_preview_capabilities=CUSTOMER_CRM_CORE_PREVIEW", body)
        self.assertIn("crm-commercial-preview", template)
        self.assertIn("direct_offer['formatted_amount']", template)
        self.assertIn("crm_preview_capabilities", template)
        self.assertIn("crm-preview-tooltip", template)

    def test_customer_account_exposes_owned_stripe_payment_history(self) -> None:
        root = Path(__file__).resolve().parents[1]
        source = (root / "app.py").read_text(encoding="utf-8")
        template = (root / "templates/customer_account.html").read_text(encoding="utf-8")
        start = source.index("def customer_account_payment_history")
        body = source[start : source.index("\ndef customer_billing_snapshot", start)]
        self.assertIn("tr.requester_user_id = ?", body)
        self.assertIn("event_type = 'invoice.paid'", body)
        self.assertIn("customer_account_billing_portal", source)
        self.assertIn("customer-payments", template)
        self.assertIn("customer_payments", template)
        self.assertIn("Ver facturas en Stripe", template)

    def test_tenant_staff_bootstrap_requires_tenant_specific_control_plane_membership(self) -> None:
        root = Path(__file__).resolve().parents[1]
        source = (root / "app.py").read_text(encoding="utf-8")
        tenant_callback = (root.parents[1] / "google_auth.php").read_text(encoding="utf-8")
        self.assertIn("tenant_account_memberships membership", source)
        self.assertIn("membership.membership_role IN ('owner','partner_delegate')", source)
        self.assertIn("control_user.is_active=1", source)
        self.assertIn("membership.membership_role = 'owner'", source)
        self.assertIn("control_email", source)
        self.assertIn("bootstrap_staff", source)
        self.assertIn("bootstrap_email", source)
        self.assertIn("GoogleIdentity::link($pdo, 'staff', $bootstrapUserId, $identity, null)", tenant_callback)

    def test_partner_reassignment_only_changes_current_commercial_attribution(self) -> None:
        root = Path(__file__).resolve().parents[1]
        source = (root / "app.py").read_text(encoding="utf-8")
        start = source.index("def admin_assign_tenant_partner")
        body = source[start : source.index("\n\n@app.post(\"/admin/tenants/<slug>/module-entitlements\")", start)]
        template = (root / "templates/admin_tenant_detail.html").read_text(encoding="utf-8")
        self.assertIn("UPDATE tenants SET partner_id", body)
        self.assertNotIn("UPDATE tenant_requests SET partner_id", body)
        self.assertIn("tenant.reassign_commercial_partner", body)
        self.assertIn("ledger histórico no modificados", body)
        self.assertIn("Guardar atribución", template)


if __name__ == "__main__":
    unittest.main()
