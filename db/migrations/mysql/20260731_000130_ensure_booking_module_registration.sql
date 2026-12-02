INSERT INTO modules (slug, name, description, version, is_core, installed, enabled, metadata, created_at, updated_at)
SELECT 'booking', 'Booking', 'Panel de citas y reservas', '1.0.0', 1, 1, 1, '{}', CURRENT_TIMESTAMP, CURRENT_TIMESTAMP
WHERE NOT EXISTS (
  SELECT 1
  FROM modules
  WHERE slug = 'booking'
);
