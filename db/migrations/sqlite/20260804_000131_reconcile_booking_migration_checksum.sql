-- Reconciliación acotada de metadata para una migración histórica modificada.
-- Solo transforma los checksums originales conocidos de 000085; no reejecuta SQL.
UPDATE schema_migrations
SET checksum = '916dded9261d5682fd4844a0ec0e603a512884a2641311a14d48e706652e3319',
    last_attempted_at = CURRENT_TIMESTAMP
WHERE migration = '20260601_000085_grant_booking_to_usuarios.sql'
  AND status = 'applied'
  AND checksum IN (
      'f4fd246413968f3c4d3fff1d75da0d44fe6c6a01b19fc2e72e00bf6c55bc9a42',
      'a7d9f41fd674c49edd525239512487206b36436af71d202444ca1d118509ca8f'
  );
