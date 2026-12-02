from __future__ import annotations

import unittest

from app import enrich_tenants_with_registry


class TenantRuntimeReconciliationTests(unittest.TestCase):
    def test_registry_tenant_without_runtime_is_projected_as_missing(self) -> None:
        rows = enrich_tenants_with_registry(
            [],
            [{"id": 7, "slug": "orphan", "domain": "orphan.nexgestion.es", "status": "active", "billing_status": "active"}],
        )

        self.assertEqual(1, len(rows))
        self.assertEqual("active", rows[0]["status"])
        self.assertEqual("missing", rows[0]["runtime_status"])
        self.assertTrue(rows[0]["runtime_missing"])

    def test_deleted_registry_tenant_is_not_part_of_runtime_inventory(self) -> None:
        rows = enrich_tenants_with_registry(
            [],
            [{"id": 8, "slug": "deleted", "domain": "deleted.nexgestion.es", "status": "deleted"}],
        )

        self.assertEqual([], rows)

    def test_discovered_tenant_keeps_its_actual_runtime_status(self) -> None:
        rows = enrich_tenants_with_registry(
            [{"slug": "offline", "status": "stopped", "detail": "container stopped"}],
            [{"id": 9, "slug": "offline", "domain": "offline.nexgestion.es", "status": "active"}],
        )

        self.assertEqual("stopped", rows[0]["runtime_status"])
        self.assertFalse(rows[0]["runtime_missing"])


if __name__ == "__main__":
    unittest.main()
