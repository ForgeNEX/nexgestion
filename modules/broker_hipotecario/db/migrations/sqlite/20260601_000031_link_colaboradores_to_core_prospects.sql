ALTER TABLE broker_colaboradores ADD COLUMN prospect_id INTEGER NULL;

UPDATE broker_colaboradores
SET prospect_id = (
    SELECT p.id
    FROM prospects p
    WHERE (
        (broker_colaboradores.email IS NOT NULL AND broker_colaboradores.email <> '' AND p.email = broker_colaboradores.email)
        OR
        (broker_colaboradores.telefono IS NOT NULL AND broker_colaboradores.telefono <> '' AND p.phone = broker_colaboradores.telefono)
    )
    ORDER BY p.id ASC
    LIMIT 1
)
WHERE prospect_id IS NULL;

CREATE INDEX IF NOT EXISTS idx_broker_colaboradores_prospect ON broker_colaboradores(prospect_id);
