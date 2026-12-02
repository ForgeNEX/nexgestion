-- Reconciliación acotada de metadata para una migración histórica modificada.
-- Solo transforma los checksums originales conocidos de 000085; no reejecuta SQL.
UPDATE schema_migrations
SET checksum = 'd91493262a8fd61d7bd2ff40f2a530746a84c79a9c48679bcbd19eaa2c874afc',
    last_attempted_at = CURRENT_TIMESTAMP
WHERE migration = '20260601_000085_grant_booking_to_usuarios.sql'
  AND status = 'applied'
  AND checksum IN (
      'dc16bb4a98a13d260221dd6880edccfdebfb866c9462b94aa6898989050be7fa',
      'a9416cf071765fcc0c8501a33bec79a8483cb68d53b7a9aa4ffaf559bb1e0ff0'
  );
