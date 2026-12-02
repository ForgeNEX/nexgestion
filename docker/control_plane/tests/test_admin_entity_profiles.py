from __future__ import annotations

import unittest
from pathlib import Path

from app import app


class AdminEntityProfilesTests(unittest.TestCase):
    def test_entity_profile_and_audit_routes_are_registered(self) -> None:
        paths = {rule.rule for rule in app.url_map.iter_rules()}
        for path in (
            "/admin/tenants/<slug>",
            "/admin/partners/<int:partner_id>",
            "/admin/users",
            "/admin/users/<int:user_id>",
            "/admin/audit",
        ):
            self.assertIn(path, paths)

    def test_tenant_index_is_read_only_and_delegates_operations_to_profile(self) -> None:
        template = (Path(__file__).resolve().parents[1] / "templates" / "admin.html").read_text(encoding="utf-8")
        start = template.index("{% if active_tab == 'tenants' %}")
        section = template[start : template.index("{% if active_tab == 'activity' %}", start)]
        self.assertIn("Abrir ficha", section)
        self.assertNotIn("admin_assign_tenant_partner", section)
        self.assertNotIn("tenant_admin_action", section)
        self.assertNotIn("admin_grant_tenant_module", section)
        self.assertNotIn("admin_create_private_billing_offer", section)

    def test_tenant_index_surfaces_related_owner_partner_and_commercial_deadlines(self) -> None:
        root = Path(__file__).resolve().parents[1]
        source = (root / "app.py").read_text(encoding="utf-8")
        template = (root / "templates" / "admin.html").read_text(encoding="utf-8")
        helper_start = source.index("def enrich_admin_tenant_directory")
        helper = source[helper_start : source.index("\ndef ensure_registry_tenant", helper_start)]
        tenant_section_start = template.index("{% if active_tab == 'tenants' %}")
        tenant_section = template[tenant_section_start : template.index("{% if active_tab == 'activity' %}", tenant_section_start)]
        self.assertIn("tenant_account_memberships", helper)
        self.assertIn("trial_ends_at", helper)
        self.assertIn("partner_user_id", helper)
        self.assertIn("enrich_admin_tenant_directory(conn, tenants)", source)
        self.assertIn("Propietario", tenant_section)
        self.assertIn("Partner encargado", tenant_section)
        self.assertIn("Abrir CRM", tenant_section)
        self.assertIn("admin_user_detail", tenant_section)

    def test_tenant_profile_groups_existing_contracts_without_new_mutations(self) -> None:
        root = Path(__file__).resolve().parents[1]
        profile = (root / "templates" / "admin_tenant_detail.html").read_text(encoding="utf-8")
        for endpoint in (
            "tenant_admin_action",
            "admin_assign_tenant_partner",
            "admin_grant_tenant_module",
            "admin_revoke_tenant_module",
            "admin_tenant_billing_portal",
            "admin_create_private_billing_offer",
            "admin_cancel_tenant_billing",
            "admin_assign_tenant_owner",
            "admin_start_tenant_billing",
        ):
            self.assertIn(endpoint, profile)
        self.assertIn('name="_return"', profile)
        self.assertIn("Cuenta propietaria", profile)
        self.assertIn("Actividad administrativa", profile)
        self.assertIn("Comenzar proceso de pago", profile)
        self.assertIn("Asignar propietario", profile)

    def test_tenant_profile_regularizes_legacy_ownership_without_reassigning_partner(self) -> None:
        root = Path(__file__).resolve().parents[1]
        source = (root / "app.py").read_text(encoding="utf-8")
        start = source.index("def admin_assign_tenant_owner")
        body = source[start : source.index("\n\n@app.post(\"/admin/tenants/update\")", start)]
        self.assertIn("create_legacy_commercial_request", body)
        self.assertIn("tenant_account_memberships", body)
        self.assertIn("requester_user_id", body)
        self.assertNotIn("UPDATE tenants SET partner_id", body)

    def test_legacy_billing_schedule_requires_owner_and_does_not_create_checkout(self) -> None:
        source = (Path(__file__).resolve().parents[1] / "app.py").read_text(encoding="utf-8")
        start = source.index("def admin_start_tenant_billing")
        body = source[start : source.index("\n\ndef create_legacy_commercial_request", start)]
        self.assertIn("legacy_billing_starts_at", body)
        self.assertIn("billing_scheduled", body)
        self.assertIn("payment_required", body)
        self.assertNotIn("create_subscription_checkout", body)
        self.assertIn("m.membership_role='owner'", body)

    def test_tenant_profile_actions_return_to_the_originating_profile(self) -> None:
        source = (Path(__file__).resolve().parents[1] / "app.py").read_text(encoding="utf-8")
        self.assertIn("def admin_tenant_return", source)
        self.assertGreaterEqual(source.count("return admin_tenant_return("), 7)
        self.assertIn("url_for('admin_tenant_detail', slug=tenant_slug)", source)

    def test_partner_index_is_folded_into_unified_accounts(self) -> None:
        template = (Path(__file__).resolve().parents[1] / "templates" / "admin.html").read_text(encoding="utf-8")
        source = (Path(__file__).resolve().parents[1] / "app.py").read_text(encoding="utf-8")
        self.assertNotIn("active_tab == 'partners'", template)
        self.assertNotIn("tab='partners'", template)
        self.assertIn('if active_tab == "partners":', source)
        self.assertIn('account_type="partner"', source)

    def test_account_profile_groups_partner_channel_operations(self) -> None:
        root = Path(__file__).resolve().parents[1]
        profile = (root / "templates" / "admin_user_detail.html").read_text(encoding="utf-8")
        for endpoint in (
            "create_partner",
            "admin_tenant_detail",
            "admin_assign_partner_courtesy",
            "admin_assign_partner_tenant_attribution",
        ):
            self.assertIn(endpoint, profile)
        self.assertIn("CRM de cortesía", profile)
        self.assertIn("CRM de clientes atribuidos", profile)
        self.assertIn("Historial y vínculos de cuenta", profile)
        self.assertNotIn("admin_partner_module_grant_upsert", profile)
        self.assertNotIn("admin_partner_module_grant_delete", profile)
        self.assertIn('name="_return"', profile)
        self.assertNotIn("Facturación del canal", profile)
        self.assertNotIn("Red comercial", profile)

    def test_user_index_delegates_account_operations_to_profile(self) -> None:
        template = (Path(__file__).resolve().parents[1] / "templates" / "admin.html").read_text(encoding="utf-8")
        start = template.index("{% if active_tab == 'users' %}")
        section = template[start : template.index('<div id="account-create-modal"', start)]
        self.assertIn("admin_user_detail", section)
        self.assertIn("account_type", section)
        self.assertIn("item['capabilities']", section)
        self.assertIn("item['partner_tier']", section)
        self.assertNotIn("reset_user_password", section)
        self.assertNotIn("toggle_user_status", section)
        self.assertNotIn("audit_log", section)

    def test_unified_account_modal_selects_group_and_partner_rank(self) -> None:
        root = Path(__file__).resolve().parents[1]
        template = (root / "templates" / "admin.html").read_text(encoding="utf-8")
        runtime = (root / "static" / "control-plane.js").read_text(encoding="utf-8")
        self.assertIn("admin_create_user_account", template)
        self.assertIn('value="customer"', template)
        self.assertIn('value="partner"', template)
        self.assertIn('value="admin_global"', template)
        self.assertIn("data-account-partner-field", template)
        self.assertNotIn('name="assign_courtesy"', template)
        self.assertIn("se crea primero desde Tenants", template)
        self.assertIn("syncAccountFields", runtime)

    def test_partner_creation_keeps_courtesy_as_a_separate_administrative_assignment(self) -> None:
        source = (Path(__file__).resolve().parents[1] / "app.py").read_text(encoding="utf-8")
        start = source.index("def admin_create_user_account")
        body = source[start : source.index('\n\n@app.post("/admin/users/<int:user_id>/courtesy")', start)]

        self.assertNotIn("assign_courtesy", body)
        self.assertNotIn("create_partner_courtesy_request", body)
        self.assertIn("INSERT INTO partners", body)

    def test_user_profile_keeps_privileged_operations_and_identity_context(self) -> None:
        root = Path(__file__).resolve().parents[1]
        profile = (root / "templates" / "admin_user_detail.html").read_text(encoding="utf-8")
        self.assertIn("reset_user_password", profile)
        self.assertIn("toggle_user_status", profile)
        self.assertIn('name="_return"', profile)
        self.assertIn("Identidades externas", profile)
        self.assertIn("Membresías propias", profile)
        self.assertIn("Canal Partner", profile)
        self.assertIn("Actividad de cuenta", profile)
        self.assertIn("Historial y vínculos de cuenta", profile)

    def test_layout_uses_premium_shell_without_notebook_grid(self) -> None:
        layout = (Path(__file__).resolve().parents[1] / "templates" / "layout.html").read_text(encoding="utf-8")
        self.assertNotIn('<body class="bg-grid', layout)
        self.assertNotIn("body::before", layout)
        self.assertIn("family=Space+Grotesk", layout)
        self.assertIn("control-plane-header", layout)
        self.assertIn("control-tab.is-active", layout)
        self.assertIn("flex-wrap: nowrap", layout)
        self.assertIn("min-height: 4rem", layout)
        self.assertIn("max-width: 90rem", layout)
        self.assertIn("a { color: inherit; text-decoration: none; }", layout)
        self.assertNotIn("box-shadow: 3px 3px 0", layout)
        self.assertNotIn("2px 2px 0 #000", layout)

    def test_layout_uses_versioned_local_runtime_assets(self) -> None:
        layout = (Path(__file__).resolve().parents[1] / "templates" / "layout.html").read_text(encoding="utf-8")
        self.assertIn("control-plane-utilities.css", layout)
        self.assertIn("control-plane.js", layout)
        self.assertIn("runtime/htmx.min.js", layout)
        self.assertNotIn("control_plane_htmx_asset", layout)
        self.assertNotIn("@tailwindcss/browser", layout)
        self.assertNotIn("CONTROL <span", layout)
        runtime = (Path(__file__).resolve().parents[1] / "static" / "control-plane.js").read_text(encoding="utf-8")
        self.assertIn("/static/runtime/echarts.min.js", runtime)
        self.assertNotIn("cdn.jsdelivr.net/npm/echarts", runtime)
        static_root = Path(__file__).resolve().parents[1] / "static" / "runtime"
        self.assertTrue((static_root / "htmx.min.js").is_file())
        self.assertTrue((static_root / "echarts.min.js").is_file())

    def test_admin_navigation_is_progressively_enhanced_and_billing_is_segmented(self) -> None:
        template = (Path(__file__).resolve().parents[1] / "templates" / "admin.html").read_text(encoding="utf-8")
        source = (Path(__file__).resolve().parents[1] / "app.py").read_text(encoding="utf-8")
        runtime = (Path(__file__).resolve().parents[1] / "static" / "control-plane.js").read_text(encoding="utf-8")
        self.assertIn('hx-target="#admin-panel"', template)
        self.assertIn('hx-sync="this:replace"', template)
        self.assertIn('hx-select="#admin-panel > *"', template)
        self.assertIn('hx-swap="innerHTML', template)
        self.assertNotIn('hx-select="#admin-panel"', template)
        self.assertNotIn('hx-swap="outerHTML', template)
        self.assertIn("billing_view == 'catalog'", template)
        self.assertIn("billing_view == 'offers'", template)
        self.assertIn("billing_view == 'discounts'", template)
        self.assertIn('if active_tab == "billing":', source)
        self.assertIn("initTables", runtime)
        self.assertIn("htmx:afterSwap", runtime)

    def test_partner_charts_use_deferred_local_echarts(self) -> None:
        partner = (Path(__file__).resolve().parents[1] / "templates" / "partner.html").read_text(encoding="utf-8")
        self.assertIn("runtime/echarts.min.js", partner)
        self.assertNotIn("control_plane_echarts_asset", partner)
        self.assertIn("defer", partner)
        self.assertIn("initPartnerCharts", partner)
        self.assertNotIn("cdn.jsdelivr.net/npm/echarts", partner)

    def test_demo_listing_is_not_a_destructive_get(self) -> None:
        source = (Path(__file__).resolve().parents[1] / "app.py").read_text(encoding="utf-8")
        start = source.index("def list_demo_rows(")
        end = source.index("\ndef ", start + 10)
        listing = source[start:end]
        self.assertNotIn("cleanup_expired_demos_inline()", listing)
        self.assertNotIn("sync_missing_demo_artifacts_inline()", listing)
        self.assertIn("process_demo_maintenance_cycle()", source)

    def test_admin_navigation_starts_without_redundant_page_heading(self) -> None:
        template = (Path(__file__).resolve().parents[1] / "templates" / "admin.html").read_text(encoding="utf-8")
        nav_position = template.index('<nav class="brutalist-card')
        self.assertNotIn("admin-overview", template[:nav_position])
        self.assertNotIn("Panel de control", template[:nav_position])
        self.assertNotIn("Entorno <code>", template[:nav_position])

    def test_activity_is_summary_only_and_audit_detail_is_collapsible(self) -> None:
        root = Path(__file__).resolve().parents[1]
        template = (root / "templates" / "admin.html").read_text(encoding="utf-8")
        start = template.index("{% if active_tab == 'activity' %}")
        section = template[start : template.index("{% if active_tab == 'commissions' %}", start)]
        self.assertIn("admin_audit", section)
        self.assertIn("admin_tenant_detail", section)
        self.assertNotIn("t['error']", section)
        self.assertNotIn("t['delete_reason']", section)

        audit = (root / "templates" / "admin_audit.html").read_text(encoding="utf-8")
        self.assertIn("<details>", audit)
        self.assertNotIn("<table", audit)


if __name__ == "__main__":
    unittest.main()
