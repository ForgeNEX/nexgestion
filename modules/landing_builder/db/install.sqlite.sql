CREATE TABLE IF NOT EXISTS mod_landing_builder_pages (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  name TEXT NOT NULL,
  slug TEXT NOT NULL UNIQUE,
  template_key TEXT NOT NULL DEFAULT 'template_clean_01',
  status TEXT NOT NULL DEFAULT 'draft',
  logo_url TEXT NULL,
  hero_title TEXT NOT NULL,
  hero_subtitle TEXT NULL,
  hero_image_url TEXT NULL,
  cta_button_text TEXT NOT NULL DEFAULT 'Quiero información',
  cta_success_message TEXT NOT NULL DEFAULT 'Gracias, te contactaremos pronto.',
  footer_text TEXT NULL,
  blocks_json TEXT NULL,
  created_by_user_id INTEGER NULL,
  updated_by_user_id INTEGER NULL,
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_mod_landing_builder_status ON mod_landing_builder_pages(status);

CREATE TABLE IF NOT EXISTS mod_landing_builder_leads (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  landing_id INTEGER NOT NULL,
  prospect_id INTEGER NULL,
  full_name TEXT NOT NULL,
  email TEXT NULL,
  phone TEXT NULL,
  message TEXT NULL,
  consent_accepted INTEGER NOT NULL DEFAULT 0,
  source TEXT NOT NULL,
  utm_json TEXT NULL,
  ip_address TEXT NULL,
  user_agent TEXT NULL,
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (landing_id) REFERENCES mod_landing_builder_pages(id) ON DELETE CASCADE,
  FOREIGN KEY (prospect_id) REFERENCES prospects(id) ON DELETE SET NULL
);
CREATE INDEX IF NOT EXISTS idx_mod_landing_builder_leads_landing ON mod_landing_builder_leads(landing_id);
CREATE INDEX IF NOT EXISTS idx_mod_landing_builder_leads_prospect ON mod_landing_builder_leads(prospect_id);

INSERT INTO public_route_aliases (
  module_slug, endpoint_id, title, target_file, methods, alias_path, is_enabled, is_iframe_enabled, iframe_height, created_at, updated_at
)
SELECT
  'landing_builder',
  'landing_public',
  'Landing pública',
  'public/landing.php',
  'GET,POST',
  'landing',
  1,
  1,
  1200,
  CURRENT_TIMESTAMP,
  CURRENT_TIMESTAMP
WHERE EXISTS (SELECT 1 FROM modules WHERE slug = 'landing_builder')
  AND NOT EXISTS (
    SELECT 1 FROM public_route_aliases
    WHERE module_slug = 'landing_builder' AND endpoint_id = 'landing_public'
  )
  AND NOT EXISTS (
    SELECT 1 FROM public_route_aliases
    WHERE alias_path = 'landing'
  );
