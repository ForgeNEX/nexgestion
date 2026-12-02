from __future__ import annotations

import unittest
from pathlib import Path


class PartnerEcosystemSchemaTests(unittest.TestCase):
    def test_next_payment_snapshot_migration_adds_column_and_backfills_legacy_tenants(self) -> None:
        migration = (
            Path(__file__).resolve().parents[1]
            / "migrations/mysql/20260814_0031_tenant_request_next_payment_due_at.sql"
        ).read_text(encoding="utf-8")

        self.assertIn("ADD COLUMN IF NOT EXISTS next_payment_due_at DATETIME NULL", migration)
        self.assertIn("idx_tenant_requests_next_payment_due_at", migration)
        self.assertIn("UPDATE tenant_requests tr", migration)
        self.assertIn("FROM tenants", migration)
        self.assertIn("MAX(next_payment_due_at)", migration)
        self.assertNotIn("DROP TABLE", migration)
        self.assertNotIn("DROP COLUMN", migration)

    def test_commercial_regime_migration_preserves_legacy_contracts_and_reserves_one_courtesy(self) -> None:
        migration = (
            Path(__file__).resolve().parents[1]
            / "migrations/mysql/20260814_0028_partner_ecosystem_commercial_regime.sql"
        ).read_text(encoding="utf-8")

        self.assertIn("ADD COLUMN IF NOT EXISTS commercial_regime", migration)
        self.assertIn("legacy_partner_reseller", migration)
        self.assertIn("legacy_direct", migration)
        self.assertIn("CREATE TABLE IF NOT EXISTS partner_courtesy_tenants", migration)
        self.assertIn("UNIQUE KEY uniq_partner_courtesy_tenants_partner (partner_id)", migration)
        self.assertIn("UNIQUE KEY uniq_partner_courtesy_tenants_request (tenant_request_id)", migration)
        self.assertIn("direct_trial_started_at", migration)
        self.assertNotIn("DELETE FROM", migration)
