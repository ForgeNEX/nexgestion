-- Conserva en la solicitud el snapshot comercial del próximo pago.
-- `tenants.next_payment_due_at` sigue siendo la proyección runtime del tenant;
-- esta columna permite a los flujos de solicitud, Partner y Administración
-- leer el mismo hito aunque el runtime todavía no esté disponible.
ALTER TABLE tenant_requests
    ADD COLUMN IF NOT EXISTS next_payment_due_at DATETIME NULL AFTER billing_status;

CREATE INDEX IF NOT EXISTS idx_tenant_requests_next_payment_due_at
    ON tenant_requests (next_payment_due_at, billing_status);

-- Backfill aditivo para instalaciones legacy. Si hubiera más de un runtime
-- asociado a una solicitud, conserva la fecha más avanzada.
UPDATE tenant_requests tr
INNER JOIN (
    SELECT request_id, MAX(next_payment_due_at) AS next_payment_due_at
    FROM tenants
    WHERE request_id IS NOT NULL AND next_payment_due_at IS NOT NULL
    GROUP BY request_id
) t ON t.request_id = tr.id
SET tr.next_payment_due_at = t.next_payment_due_at
WHERE tr.next_payment_due_at IS NULL;
