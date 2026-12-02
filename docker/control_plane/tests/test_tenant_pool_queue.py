from __future__ import annotations

import sqlite3
import unittest


class _Conn:
    """Envoltorio minimo con la misma forma que usa el control plane:
    `execute(sql, params)` con marcadores `?`, `.commit()` y filas por clave."""

    def __init__(self, path: str = ":memory:", create: bool = True) -> None:
        self.raw = sqlite3.connect(path)
        self.raw.row_factory = sqlite3.Row
        if not create:
            return
        self.raw.execute(
            "CREATE TABLE tenant_pool_slots ("
            " id INTEGER PRIMARY KEY AUTOINCREMENT,"
            " resource_key TEXT NOT NULL UNIQUE,"
            " status TEXT NOT NULL DEFAULT 'filling',"
            " modules_preloaded TEXT NULL,"
            " fill_job_id INTEGER NULL,"
            " filled_at TEXT NULL,"
            " claimed_at TEXT NULL,"
            " last_error TEXT NULL,"
            " created_at TEXT NULL,"
            " updated_at TEXT NULL)"
        )

    def execute(self, sql, params=()):
        return self.raw.execute(sql, params)

    def commit(self):
        self.raw.commit()

    def close(self):
        self.raw.close()


def _ready(conn: _Conn, key: str) -> None:
    conn.execute(
        "INSERT INTO tenant_pool_slots (resource_key, status, filled_at) VALUES (?, 'ready', ?)",
        (key, "2026-09-21T10:00:00Z"),
    )
    conn.commit()


class TenantPoolQueueTests(unittest.TestCase):
    """El inventario del pool: reservar, reponer y no bloquear nunca un alta."""

    def setUp(self) -> None:
        import sys
        from pathlib import Path

        sys.path.insert(0, str(Path(__file__).resolve().parents[1]))
        import app as control_plane

        self.app = control_plane
        self.conn = _Conn()
        self.addCleanup(self.conn.close)
        # El pool esta apagado por defecto; se enciende solo para la prueba.
        self._pool_was = control_plane.CP_TENANT_POOL_ENABLED
        control_plane.CP_TENANT_POOL_ENABLED = True
        self.addCleanup(setattr, control_plane, "CP_TENANT_POOL_ENABLED", self._pool_was)

    def _reserve(self) -> dict | None:
        """Llama a la funcion REAL del control plane, con una base sqlite en
        memoria que imita la forma de su conexion. Reimplementar el SQL aqui
        probaria la copia, no el codigo que se despliega."""
        return self.app.reserve_ready_pool_slot(self.conn, "cliente")

    def test_two_sequential_claims_cannot_take_the_same_slot(self) -> None:
        _ready(self.conn, "nxsaaaa1111")
        first = self._reserve()
        second = self._reserve()
        self.assertIsNotNone(first)
        self.assertIsNone(second)

    def test_a_stale_reader_never_wins_the_slot(self) -> None:
        """La garantia de la reserva: el UPDATE va condicionado al estado.

        Secuencialmente no se puede distinguir una reserva atomica de una que
        no lo es -la segunda llamada no encuentra nada porque la primera ya
        cambio el estado-. Lo que hay que probar es el SOLAPE: alguien lee el
        slot y, antes de que escriba, otro se lo lleva. Se simula con un
        gancho que cambia el estado justo despues del SELECT.

        No se usan dos conexiones a un fichero sqlite porque su bloqueo no se
        parece al de MariaDB y lo unico que se mediria es sqlite.
        """
        _ready(self.conn, "nxsunico0001")
        outer = self

        class _StolenUnderneath(_Conn):
            def __init__(self, inner: _Conn) -> None:
                self.raw = inner.raw
                self._fired = False

            def execute(self, sql, params=()):
                cursor = self.raw.execute(sql, params)
                if not self._fired and sql.strip().upper().startswith("SELECT * FROM TENANT_POOL_SLOTS"):
                    self._fired = True
                    # Otro proceso se lo lleva entre el SELECT y el UPDATE.
                    self.raw.execute("UPDATE tenant_pool_slots SET status='reserved' WHERE resource_key='nxsunico0001'")
                return cursor

        result = outer.app.reserve_ready_pool_slot(_StolenUnderneath(self.conn), "cliente-a")
        self.assertIsNone(result, "quien llega tarde no se lleva un slot que ya es de otro")

    def test_the_oldest_ready_slot_goes_first(self) -> None:
        self.conn.execute(
            "INSERT INTO tenant_pool_slots (resource_key, status, filled_at) VALUES ('nxsnuevo0001','ready','2026-09-21T12:00:00Z')"
        )
        self.conn.execute(
            "INSERT INTO tenant_pool_slots (resource_key, status, filled_at) VALUES ('nxsviejo0001','ready','2026-09-20T09:00:00Z')"
        )
        self.conn.commit()
        # Primero el mas antiguo: es el que mas riesgo tiene de quedarse
        # desfasado, asi que conviene rotarlo antes.
        self.assertEqual("nxsviejo0001", (self._reserve() or {})["resource_key"])

    def test_no_ready_slot_means_no_reservation_not_an_error(self) -> None:
        self.conn.execute(
            "INSERT INTO tenant_pool_slots (resource_key, status) VALUES ('nxsllenando1','filling')"
        )
        self.conn.commit()
        # Un slot a medio llenar no vale: el alta cae al despliegue completo.
        self.assertIsNone(self._reserve())
        # Y sigue llenandose: la reserva fallida no lo deja en un estado raro.
        row = self.conn.execute("SELECT status FROM tenant_pool_slots WHERE resource_key='nxsllenando1'").fetchone()
        self.assertEqual("filling", row["status"])

    def test_a_failed_slot_is_never_handed_to_a_client(self) -> None:
        self.conn.execute(
            "INSERT INTO tenant_pool_slots (resource_key, status) VALUES ('nxsroto00001','failed')"
        )
        self.conn.commit()
        self.assertIsNone(self._reserve())

    def test_refill_counts_slots_in_flight_so_it_does_not_overshoot(self) -> None:
        def missing(target: int) -> int:
            available = self.app.count_pool_slots(self.conn, "ready") + self.app.count_pool_slots(self.conn, "filling")
            return max(0, target - available)

        _ready(self.conn, "nxslisto0001")
        self.conn.execute("INSERT INTO tenant_pool_slots (resource_key, status) VALUES ('nxsvuelo0001','filling')")
        self.conn.commit()
        # Uno listo + uno en vuelo = objetivo 2 cubierto. Sin contar los que
        # ya estan llenandose, varias altas seguidas encolarian de mas.
        self.assertEqual(0, missing(2))
        self.assertEqual(2, missing(4))


class TenantPoolSweepTests(unittest.TestCase):
    """El barrido decide QUE retirar. El derecho a retirarlo lo comprueba
    ops.py, que es quien puede leer el .env.crm real."""

    def setUp(self) -> None:
        import sys
        from pathlib import Path

        sys.path.insert(0, str(Path(__file__).resolve().parents[1]))
        import app as control_plane

        self.app = control_plane
        self.conn = _Conn()
        self.addCleanup(self.conn.close)
        self.conn.raw.execute("ALTER TABLE tenant_pool_slots ADD COLUMN retired_at TEXT NULL")

    def _rows(self, status: str) -> list[str]:
        return [
            r["resource_key"]
            for r in self.conn.execute("SELECT resource_key FROM tenant_pool_slots WHERE status = ?", (status,))
        ]

    def _candidates(self, max_age_days: int) -> list[str]:
        """Replica la SELECCION del barrido (no su ejecucion, que llama a
        docker): fallidos siempre, listos solo si caducaron."""
        from datetime import datetime, timedelta, timezone

        out = [
            r["resource_key"]
            for r in self.conn.execute(
                "SELECT resource_key FROM tenant_pool_slots WHERE status = 'failed' AND resource_key NOT LIKE 'pending-%'"
            )
        ]
        if max_age_days > 0:
            cutoff = (datetime.now(timezone.utc) - timedelta(days=max_age_days)).strftime("%Y-%m-%d %H:%M:%S")
            out += [
                r["resource_key"]
                for r in self.conn.execute(
                    "SELECT resource_key FROM tenant_pool_slots WHERE status = 'ready' AND filled_at IS NOT NULL AND filled_at < ?",
                    (cutoff,),
                )
            ]
        return out

    def test_a_failed_slot_is_always_a_candidate(self) -> None:
        self.conn.execute("INSERT INTO tenant_pool_slots (resource_key,status) VALUES ('nxsroto00001','failed')")
        self.conn.commit()
        self.assertIn("nxsroto00001", self._candidates(14))

    def test_a_slot_that_never_got_a_key_is_not_a_candidate(self) -> None:
        # Una fila 'pending-…' es un llenado encolado que aun no tiene nada en
        # disco: mandarla a retirar seria pedirle a ops.py que borre un
        # directorio inexistente.
        self.conn.execute("INSERT INTO tenant_pool_slots (resource_key,status) VALUES ('pending-deadbeef','failed')")
        self.conn.commit()
        self.assertEqual([], self._candidates(14))

    def test_a_fresh_ready_slot_is_left_alone(self) -> None:
        from datetime import datetime, timezone

        now = datetime.now(timezone.utc).strftime("%Y-%m-%d %H:%M:%S")
        self.conn.execute(
            "INSERT INTO tenant_pool_slots (resource_key,status,filled_at) VALUES ('nxsnuevo0001','ready',?)", (now,)
        )
        self.conn.commit()
        self.assertEqual([], self._candidates(14))

    def test_an_expired_ready_slot_is_retired(self) -> None:
        from datetime import datetime, timedelta, timezone

        old = (datetime.now(timezone.utc) - timedelta(days=30)).strftime("%Y-%m-%d %H:%M:%S")
        self.conn.execute(
            "INSERT INTO tenant_pool_slots (resource_key,status,filled_at) VALUES ('nxsviejo0001','ready',?)", (old,)
        )
        self.conn.commit()
        self.assertIn("nxsviejo0001", self._candidates(14))

    def test_zero_days_means_slots_never_expire_on_their_own(self) -> None:
        from datetime import datetime, timedelta, timezone

        old = (datetime.now(timezone.utc) - timedelta(days=365)).strftime("%Y-%m-%d %H:%M:%S")
        self.conn.execute(
            "INSERT INTO tenant_pool_slots (resource_key,status,filled_at) VALUES ('nxsantiguo01','ready',?)", (old,)
        )
        self.conn.commit()
        # Con 0 dias el operador esta diciendo "no los retires solo".
        self.assertEqual([], self._candidates(0))

    def test_the_sweep_does_nothing_while_the_pool_is_off(self) -> None:
        previous = self.app.CP_TENANT_POOL_ENABLED
        self.app.CP_TENANT_POOL_ENABLED = False
        try:
            self.assertEqual((0, 0), self.app.sweep_tenant_pool_inline())
            self.assertEqual((0, 0), self.app.process_tenant_pool_cycle())
        finally:
            self.app.CP_TENANT_POOL_ENABLED = previous


class TenantPoolBrakeTests(unittest.TestCase):
    """Un pool mal configurado no puede martillear Docker indefinidamente."""

    def setUp(self) -> None:
        import sys
        from pathlib import Path

        sys.path.insert(0, str(Path(__file__).resolve().parents[1]))
        import app as control_plane

        self.app = control_plane
        self.conn = _Conn()
        self.addCleanup(self.conn.close)
        self._was = control_plane.CP_TENANT_POOL_ENABLED
        control_plane.CP_TENANT_POOL_ENABLED = True
        self.addCleanup(setattr, control_plane, "CP_TENANT_POOL_ENABLED", self._was)
        # Encolar de verdad necesita la tabla de trabajos: lo que se mide aqui
        # es si el freno deja pasar o no, y para eso tiene que llegar hasta el
        # INSERT real.
        self.conn.raw.execute(
            "CREATE TABLE background_jobs (id INTEGER PRIMARY KEY AUTOINCREMENT, owner_user_id INTEGER,"
            " owner_role TEXT, partner_id INTEGER, request_id INTEGER NULL, job_type TEXT,"
            " target_slug TEXT NULL, target_label TEXT NULL, status TEXT, progress_label TEXT,"
            " payload_json TEXT, created_at TEXT, updated_at TEXT)"
        )

    def _fail(self, key: str, *, hours_ago: float) -> None:
        from datetime import datetime, timedelta, timezone

        when = (datetime.now(timezone.utc) - timedelta(hours=hours_ago)).strftime("%Y-%m-%d %H:%M:%S")
        self.conn.execute(
            "INSERT INTO tenant_pool_slots (resource_key, status, updated_at) VALUES (?, 'failed', ?)",
            (key, when),
        )
        self.conn.commit()

    def test_repeated_recent_failures_stop_the_refill(self) -> None:
        for i in range(self.app.CP_TENANT_POOL_FAILURE_BRAKE):
            self._fail(f"pending-fallo{i}", hours_ago=0.1)
        # Sin freno pediria dos despliegues completos cada diez minutos.
        self.assertEqual([], self.app.queue_pool_fill_jobs(self.conn, reason="prueba"))

    def test_old_failures_do_not_keep_the_pool_stopped(self) -> None:
        for i in range(self.app.CP_TENANT_POOL_FAILURE_BRAKE + 2):
            self._fail(f"pending-viejo{i}", hours_ago=5)
        # El contador mira solo la ultima hora: un problema resuelto ayer no
        # puede dejar el pool parado para siempre.
        self.assertNotEqual([], self.app.queue_pool_fill_jobs(self.conn, reason="prueba"))

    def test_below_the_brake_the_pool_keeps_trying(self) -> None:
        self._fail("pending-unico", hours_ago=0.1)
        self.assertNotEqual([], self.app.queue_pool_fill_jobs(self.conn, reason="prueba"))


class TenantPoolEligibilityTests(unittest.TestCase):
    """El pool solo cubre la zona propia."""

    SUFFIX = "nexgestion.es"

    def _eligible(self, domain: str, only_own_zone: bool = True) -> bool:
        import sys
        from pathlib import Path

        sys.path.insert(0, str(Path(__file__).resolve().parents[1]))
        import app as control_plane

        previous = control_plane.CP_TENANT_POOL_ONLY_OWN_ZONE
        control_plane.CP_TENANT_POOL_ONLY_OWN_ZONE = only_own_zone
        try:
            return control_plane.pool_domain_is_eligible(domain)
        finally:
            control_plane.CP_TENANT_POOL_ONLY_OWN_ZONE = previous

    def test_own_zone_uses_the_pool(self) -> None:
        self.assertTrue(self._eligible("acme.nexgestion.es"))

    def test_partner_custom_domain_falls_back_to_full_deploy(self) -> None:
        # No se puede pre-pagar DNS ni certificado de un dominio que el control
        # plane no controla y que no conoce hasta el alta.
        self.assertFalse(self._eligible("crm.cliente-propio.com"))
        self.assertFalse(self._eligible("nexgestion.es.attacker.com"))

    def test_the_zone_restriction_can_be_lifted_deliberately(self) -> None:
        self.assertTrue(self._eligible("crm.cliente-propio.com", only_own_zone=False))


if __name__ == "__main__":
    unittest.main(verbosity=2)
