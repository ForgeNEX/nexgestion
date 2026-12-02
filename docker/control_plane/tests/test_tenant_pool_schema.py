from __future__ import annotations

import sqlite3
import unittest
from pathlib import Path

MIGRATION = (
    Path(__file__).resolve().parents[1]
    / "migrations/mysql/20260921_0039_tenant_pool_slots.sql"
)


class TenantPoolSchemaTests(unittest.TestCase):
    """El inventario del pool y el mapa clave de recurso <-> cliente."""

    def _sql(self) -> str:
        return MIGRATION.read_text(encoding="utf-8")

    def test_migration_creates_the_slot_inventory_with_a_unique_resource_key(self) -> None:
        sql = self._sql()
        self.assertIn("CREATE TABLE IF NOT EXISTS tenant_pool_slots", sql)
        # Sin este UNIQUE, dos llenados concurrentes podrian reclamar la misma
        # clave y pisarse el directorio, el contenedor y la base de datos.
        self.assertIn("UNIQUE KEY uniq_tenant_pool_slots_resource_key (resource_key)", sql)
        self.assertIn("KEY idx_tenant_pool_slots_status (status)", sql)

    def test_migration_is_additive_and_backwards_compatible(self) -> None:
        sql = self._sql()
        # `resource_key` nace NULL: un tenant anterior al pool resuelve por
        # COALESCE(resource_key, slug) a su directorio de siempre.
        self.assertIn("ADD COLUMN IF NOT EXISTS resource_key VARCHAR(64) NULL", sql)
        self.assertNotIn("NOT NULL", sql.split("ALTER TABLE tenants")[1].split(";")[0])
        # Nada destructivo: esta migracion corre sobre una base con clientes.
        for forbidden in ("DROP TABLE", "DROP COLUMN", "DELETE FROM", "TRUNCATE", "RENAME"):
            self.assertNotIn(forbidden, sql.upper())

    def test_statements_split_cleanly_with_the_project_runner(self) -> None:
        import sys

        sys.path.insert(0, str(Path(__file__).resolve().parents[1]))
        from migrations import split_sql_statements

        statements = split_sql_statements(self._sql())
        self.assertEqual(5, len(statements))
        self.assertTrue(all(chunk.strip() for chunk in statements))

    def test_schema_applies_and_the_mapping_resolves_both_generations(self) -> None:
        """Ejercita el COALESCE contra una base real, no contra el texto."""
        conn = sqlite3.connect(":memory:")
        conn.row_factory = sqlite3.Row
        # Equivalente sqlite de las dos tablas que toca la migracion.
        conn.execute("CREATE TABLE tenants (id INTEGER PRIMARY KEY, slug TEXT, domain TEXT, resource_key TEXT NULL)")
        conn.execute(
            "CREATE TABLE tenant_pool_slots (id INTEGER PRIMARY KEY, resource_key TEXT NOT NULL UNIQUE,"
            " status TEXT NOT NULL DEFAULT 'filling', claimed_tenant_id INTEGER NULL)"
        )
        # Un tenant anterior al pool y uno nacido de el.
        conn.execute("INSERT INTO tenants (slug, domain, resource_key) VALUES ('iberlux', 'iberlux.nexgestion.es', NULL)")
        conn.execute("INSERT INTO tenants (slug, domain, resource_key) VALUES ('acme', 'acme.nexgestion.es', 'nxsabcd1234')")

        rows = {
            row["slug"]: row["key"]
            for row in conn.execute("SELECT slug, COALESCE(resource_key, slug) AS key FROM tenants")
        }
        self.assertEqual("iberlux", rows["iberlux"], "el tenant antiguo resuelve a su directorio de siempre")
        self.assertEqual("nxsabcd1234", rows["acme"], "el nacido del pool resuelve a su clave opaca")

        # El UNIQUE del inventario impide que dos slots compartan clave.
        conn.execute("INSERT INTO tenant_pool_slots (resource_key) VALUES ('nxsabcd1234')")
        with self.assertRaises(sqlite3.IntegrityError):
            conn.execute("INSERT INTO tenant_pool_slots (resource_key) VALUES ('nxsabcd1234')")
        conn.close()


if __name__ == "__main__":
    unittest.main(verbosity=2)
