ALTER TABLE broker_colaboradores
    ADD COLUMN prospect_id INT UNSIGNED NULL AFTER id;

ALTER TABLE broker_colaboradores
    ADD INDEX idx_broker_colaboradores_prospect (prospect_id);

ALTER TABLE broker_colaboradores
    ADD CONSTRAINT fk_broker_colaboradores_prospect
    FOREIGN KEY (prospect_id) REFERENCES prospects(id) ON DELETE SET NULL;

UPDATE broker_colaboradores bc
LEFT JOIN prospects p ON (
    (bc.email IS NOT NULL AND bc.email <> '' AND p.email = bc.email)
    OR (bc.telefono IS NOT NULL AND bc.telefono <> '' AND p.phone = bc.telefono)
)
SET bc.prospect_id = COALESCE(bc.prospect_id, p.id)
WHERE bc.prospect_id IS NULL;
