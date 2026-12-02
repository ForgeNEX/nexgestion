CREATE TABLE IF NOT EXISTS mod_tarjeta_presentacion_cards (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  slug VARCHAR(120) NOT NULL,
  display_name VARCHAR(190) NOT NULL,
  headline VARCHAR(190) NULL,
  bio TEXT NULL,
  company_name VARCHAR(190) NULL,
  contact_phone VARCHAR(60) NULL,
  contact_whatsapp VARCHAR(60) NULL,
  contact_email VARCHAR(190) NULL,
  booking_url VARCHAR(255) NULL,
  website_url VARCHAR(255) NULL,
  linkedin_url VARCHAR(255) NULL,
  instagram_url VARCHAR(255) NULL,
  custom_links_json JSON NULL,
  avatar_path VARCHAR(255) NULL,
  banner_path VARCHAR(255) NULL,
  theme VARCHAR(30) NOT NULL DEFAULT 'ocean',
  is_public TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_mod_tp_user (user_id),
  UNIQUE KEY uq_mod_tp_slug (slug),
  CONSTRAINT fk_mod_tp_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  INDEX idx_mod_tp_public (is_public),
  INDEX idx_mod_tp_company (company_name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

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
