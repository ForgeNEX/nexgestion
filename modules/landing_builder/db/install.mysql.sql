CREATE TABLE IF NOT EXISTS mod_landing_builder_pages (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  name VARCHAR(120) NOT NULL,
  slug VARCHAR(120) NOT NULL,
  template_key VARCHAR(80) NOT NULL DEFAULT 'template_clean_01',
  status ENUM('draft','published') NOT NULL DEFAULT 'draft',
  logo_url VARCHAR(500) NULL,
  hero_title VARCHAR(220) NOT NULL,
  hero_subtitle TEXT NULL,
  hero_image_url VARCHAR(500) NULL,
  cta_button_text VARCHAR(80) NOT NULL DEFAULT 'Quiero información',
  cta_success_message VARCHAR(220) NOT NULL DEFAULT 'Gracias, te contactaremos pronto.',
  footer_text VARCHAR(220) NULL,
  blocks_json LONGTEXT NULL,
  created_by_user_id INT UNSIGNED NULL,
  updated_by_user_id INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_mod_landing_builder_slug (slug),
  KEY idx_mod_landing_builder_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mod_landing_builder_leads (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  landing_id INT UNSIGNED NOT NULL,
  prospect_id INT UNSIGNED NULL,
  full_name VARCHAR(160) NOT NULL,
  email VARCHAR(190) NULL,
  phone VARCHAR(60) NULL,
  message TEXT NULL,
  consent_accepted TINYINT(1) NOT NULL DEFAULT 0,
  source VARCHAR(140) NOT NULL,
  utm_json LONGTEXT NULL,
  ip_address VARCHAR(64) NULL,
  user_agent VARCHAR(500) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_mod_landing_builder_leads_landing (landing_id),
  KEY idx_mod_landing_builder_leads_prospect (prospect_id),
  CONSTRAINT fk_mod_landing_builder_leads_landing FOREIGN KEY (landing_id) REFERENCES mod_landing_builder_pages(id) ON DELETE CASCADE,
  CONSTRAINT fk_mod_landing_builder_leads_prospect FOREIGN KEY (prospect_id) REFERENCES prospects(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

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
