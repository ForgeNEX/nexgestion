-- Reconciliación de metadata para 000140 después de hacerla idempotente.
-- No reejecuta cambios de esquema; solo elimina el drift esperado en tenants
-- donde 000140 ya estaba aplicada con el SQL anterior.
UPDATE schema_migrations
SET checksum = 'fac8f9809f8e2d791f4d2a4210f6c1f2b4058bda551b6505bbb4ea3ff690030a',
    last_attempted_at = CURRENT_TIMESTAMP
WHERE migration = '20260808_000140_add_user_profile_observatory_fields.sql'
  AND status = 'applied'
  AND checksum = '8b63d00a18303318598c26626491e32da47829558c7e22487c89af5a3cbbc38f';
