CREATE TABLE IF NOT EXISTS mod_clientes_peludos_states (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(80) NOT NULL UNIQUE,
    color VARCHAR(7) NOT NULL DEFAULT '#3B82F6',
    is_default TINYINT(1) NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_cp_states_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mod_clientes_peludos_tags (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(80) NOT NULL UNIQUE,
    color VARCHAR(7) NOT NULL DEFAULT '#3B82F6',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_cp_tags_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mod_clientes_peludos_breeds (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(120) NOT NULL UNIQUE,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_cp_breeds_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mod_clientes_peludos_pets (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    client_id INT UNSIGNED NULL,
    pet_name VARCHAR(120) NOT NULL,
    breed VARCHAR(120) NULL,
    age_years INT UNSIGNED NOT NULL DEFAULT 0,
    owner_name VARCHAR(160) NOT NULL,
    owner_phone VARCHAR(40) NULL,
    owner_address VARCHAR(255) NULL,
    status VARCHAR(40) NOT NULL DEFAULT 'activo',
    coat_type VARCHAR(80) NULL,
    temperament_tag VARCHAR(80) NULL,
    last_service VARCHAR(160) NULL,
    medical_alert TEXT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_cp_pets_client (client_id),
    KEY idx_cp_pets_status (status),
    KEY idx_cp_pets_breed (breed),
    CONSTRAINT fk_cp_pets_client FOREIGN KEY (client_id) REFERENCES clients(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mod_clientes_peludos_historial (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    pet_id INT UNSIGNED NOT NULL,
    entry_type VARCHAR(30) NOT NULL,
    entry_title VARCHAR(180) NOT NULL,
    entry_notes TEXT NULL,
    created_by INT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_cp_hist_pet (pet_id, created_at),
    CONSTRAINT fk_cp_hist_pet FOREIGN KEY (pet_id) REFERENCES mod_clientes_peludos_pets(id) ON DELETE CASCADE,
    CONSTRAINT fk_cp_hist_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mod_clientes_peludos_agenda (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    pet_id INT UNSIGNED NOT NULL,
    event_title VARCHAR(180) NOT NULL,
    event_start DATETIME NOT NULL,
    event_end DATETIME NOT NULL,
    event_status VARCHAR(30) NOT NULL DEFAULT 'pending',
    notes TEXT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_cp_agenda_range (event_start, event_end),
    KEY idx_cp_agenda_pet (pet_id),
    CONSTRAINT fk_cp_agenda_pet FOREIGN KEY (pet_id) REFERENCES mod_clientes_peludos_pets(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO core_media_collections (slug, name, module_slug, entity_type_prefix, default_entity_id, is_active)
SELECT 'clientes_peludos', 'Clientes Peludos', 'clientes_peludos', 'clientes_peludos_pet', 1, 1
WHERE NOT EXISTS (SELECT 1 FROM core_media_collections WHERE slug = 'clientes_peludos');

INSERT INTO mod_clientes_peludos_states (name, color, is_default) VALUES ('Activo', '#10B981', 1) ON DUPLICATE KEY UPDATE color = '#10B981';
INSERT INTO mod_clientes_peludos_states (name, color, is_default) VALUES ('Inactivo', '#94A3B8', 0) ON DUPLICATE KEY UPDATE color = '#94A3B8';
INSERT INTO mod_clientes_peludos_states (name, color, is_default) VALUES ('En tratamiento', '#F59E0B', 0) ON DUPLICATE KEY UPDATE color = '#F59E0B';

INSERT INTO mod_clientes_peludos_tags (name, color) VALUES ('Pelo largo', '#3B82F6') ON DUPLICATE KEY UPDATE color = '#3B82F6';
INSERT INTO mod_clientes_peludos_tags (name, color) VALUES ('Nervioso', '#A855F7') ON DUPLICATE KEY UPDATE color = '#A855F7';
INSERT INTO mod_clientes_peludos_tags (name, color) VALUES ('Agresivo', '#EF4444') ON DUPLICATE KEY UPDATE color = '#EF4444';

INSERT INTO mod_clientes_peludos_breeds (name) VALUES ('Beagle') ON DUPLICATE KEY UPDATE name = 'Beagle';
INSERT INTO mod_clientes_peludos_breeds (name) VALUES ('Golden Retriever') ON DUPLICATE KEY UPDATE name = 'Golden Retriever';
INSERT INTO mod_clientes_peludos_breeds (name) VALUES ('Labrador') ON DUPLICATE KEY UPDATE name = 'Labrador';
INSERT INTO mod_clientes_peludos_breeds (name) VALUES ('Pastor Alemán') ON DUPLICATE KEY UPDATE name = 'Pastor Alemán';
INSERT INTO mod_clientes_peludos_breeds (name) VALUES ('Bulldog') ON DUPLICATE KEY UPDATE name = 'Bulldog';

-- Sin datos demo automáticos: la instalación debe quedar limpia.
