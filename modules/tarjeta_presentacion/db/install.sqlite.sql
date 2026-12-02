CREATE TABLE IF NOT EXISTS mod_tarjeta_presentacion_cards (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  user_id INTEGER NOT NULL,
  slug TEXT NOT NULL UNIQUE,
  display_name TEXT NOT NULL,
  headline TEXT NULL,
  bio TEXT NULL,
  company_name TEXT NULL,
  contact_phone TEXT NULL,
  contact_whatsapp TEXT NULL,
  contact_email TEXT NULL,
  booking_url TEXT NULL,
  website_url TEXT NULL,
  linkedin_url TEXT NULL,
  instagram_url TEXT NULL,
  custom_links_json TEXT NULL,
  avatar_path TEXT NULL,
  banner_path TEXT NULL,
  theme TEXT NOT NULL DEFAULT 'ocean',
  is_public INTEGER NOT NULL DEFAULT 1,
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE UNIQUE INDEX IF NOT EXISTS uq_mod_tp_user ON mod_tarjeta_presentacion_cards(user_id);
CREATE INDEX IF NOT EXISTS idx_mod_tp_public ON mod_tarjeta_presentacion_cards(is_public);
CREATE INDEX IF NOT EXISTS idx_mod_tp_company ON mod_tarjeta_presentacion_cards(company_name);

INSERT INTO public_route_aliases (
  module_slug, endpoint_id, title, target_file, methods, alias_path, is_enabled, is_iframe_enabled, iframe_height, created_at, updated_at
)
SELECT
  'tarjeta_presentacion',
  'public_card',
  'Tarjeta publica',
  'public/card.php',
  'GET',
  'tarjeta',
  1,
  1,
  920,
  CURRENT_TIMESTAMP,
  CURRENT_TIMESTAMP
WHERE EXISTS (SELECT 1 FROM modules WHERE slug = 'tarjeta_presentacion')
  AND NOT EXISTS (
    SELECT 1 FROM public_route_aliases
    WHERE module_slug = 'tarjeta_presentacion' AND endpoint_id = 'public_card'
  )
  AND NOT EXISTS (
    SELECT 1 FROM public_route_aliases
    WHERE alias_path = 'tarjeta'
  );
