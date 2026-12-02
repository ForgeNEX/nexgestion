from pathlib import Path
import unittest


class PartnerDelegateContractTests(unittest.TestCase):
    def test_tenant_delegate_script_is_idempotent_and_never_bootstraps_owner(self) -> None:
        root = Path(__file__).resolve().parents[3]
        source = (root / "bin" / "sync_partner_delegate.php").read_text(encoding="utf-8")
        self.assertIn("partner_delegated_admins", source)
        self.assertIn("--mode=upsert|revoke", source)
        self.assertIn("El email ya pertenece a un usuario local no delegado", source)
        self.assertNotIn("provision_tenant.php", source)

    def test_tenant_password_reset_targets_only_existing_administrator(self) -> None:
        root = Path(__file__).resolve().parents[3]
        source = (root / "bin" / "reset_tenant_admin_password.php").read_text(encoding="utf-8")
        self.assertIn("LOWER(u.email) = LOWER(:email)", source)
        self.assertIn("g.name = 'Administrador'", source)
        self.assertIn("No existe un administrador activo con ese email", source)
        self.assertNotIn("INSERT INTO users", source)
        self.assertNotIn("provision_tenant.php", source)

    def test_ops_command_uses_compose_exec_without_recreate(self) -> None:
        root = Path(__file__).resolve().parents[2]
        service = (root / "ops" / "services" / "crm.py").read_text(encoding="utf-8")
        command = (root / "ops" / "commands" / "crm.py").read_text(encoding="utf-8")
        self.assertIn("def sync_partner_delegate(", service)
        self.assertIn("bin/sync_partner_delegate.php", service)
        self.assertNotIn("force-recreate", service[service.index("def sync_partner_delegate("):service.index("def wait_for_mariadb_ready(")])
        self.assertIn("sync-partner-delegate", command)

    def test_provisioned_partner_referral_projects_only_an_active_partner_admin(self) -> None:
        root = Path(__file__).resolve().parents[3]
        source = (root / "docker" / "control_plane" / "app.py").read_text(encoding="utf-8")
        worker_start = source.index("def process_tenant_provision_job")
        worker_body = source[worker_start : source.index("\ndef process_tenant_retention_purge_job", worker_start)]
        helper_start = source.index("def sync_partner_delegate_after_provisioning")
        helper_body = source[helper_start:worker_start]

        self.assertIn('source_type in {"partner_referral_onboarding", "partner_assisted_setup"}', worker_body)
        self.assertIn("u.role='partner' AND u.is_active=1", worker_body)
        self.assertIn("sync_partner_delegate_after_provisioning", worker_body)
        self.assertIn("sync_partner_delegate_via_deployer", helper_body)
        self.assertIn("membership_role=VALUES(membership_role)", helper_body)
        self.assertIn("partner.tenant_delegate_sync_failed", helper_body)

    def test_google_bootstrap_accepts_only_owner_or_active_partner_delegate_membership(self) -> None:
        root = Path(__file__).resolve().parents[3]
        source = (root / "docker" / "control_plane" / "app.py").read_text(encoding="utf-8")
        self.assertIn("membership.membership_role IN ('owner','partner_delegate')", source)
        self.assertIn("control_user.is_active=1", source)

    def test_assisted_setup_keeps_partner_access_and_defers_customer_trial_until_claim(self) -> None:
        root = Path(__file__).resolve().parents[3]
        source = (root / "docker" / "control_plane" / "app.py").read_text(encoding="utf-8")
        create_start = source.index("def create_partner_assisted_setup")
        create_body = source[create_start : source.index("\ndef send_partner_invitation_email", create_start)]
        claim_start = source.index("def customer_assisted_claim")
        claim_body = source[claim_start : source.index("\n\n@app.route(\"/partner/courtesy\"", claim_start)]
        lifecycle_start = source.index("def process_expired_partner_assisted_setups")
        lifecycle_body = source[lifecycle_start : source.index("\ndef process_billing_retention_cycle", lifecycle_start)]

        self.assertIn("'partner_assisted_setup'", create_body)
        self.assertIn("'partner_assisted_claim'", create_body)
        self.assertIn("billing_status=\"setup_pending\"", create_body)
        self.assertIn("requester_user_id IS NULL", claim_body)
        self.assertIn("billing_status='trialing'", claim_body)
        self.assertIn("membership_role) VALUES (?,?,'owner')", claim_body)
        self.assertIn("destroy_tenant_completely", lifecycle_body)
        self.assertIn("ti.status IN ('expired','revoked')", lifecycle_body)

    def test_customer_owner_revocation_removes_google_membership_and_uses_local_revoke(self) -> None:
        root = Path(__file__).resolve().parents[3]
        source = (root / "docker" / "control_plane" / "app.py").read_text(encoding="utf-8")
        helper_start = source.index("def revoke_partner_delegate_for_owner")
        helper_body = source[helper_start:source.index("\ndef process_tenant_provision_job", helper_start)]
        route_start = source.index("def customer_revoke_partner_delegate")
        route_body = source[route_start:source.index("\n\n@app.get(\"/account/requests", route_start)]

        self.assertIn("DELETE FROM tenant_account_memberships", helper_body)
        self.assertIn("membership_role='partner_delegate'", helper_body)
        self.assertIn('mode="revoke"', helper_body)
        self.assertIn("status='revoke_failed'", helper_body)
        self.assertIn("request_row.requester_user_id=?", route_body)
        self.assertIn("customer.partner_delegate_revoked", helper_body)
