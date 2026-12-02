CREATE TABLE IF NOT EXISTS mod_clientes_peludos_states (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    name TEXT NOT NULL UNIQUE,
    color TEXT NOT NULL DEFAULT '#3B82F6',
    is_default INTEGER NOT NULL DEFAULT 0,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS mod_clientes_peludos_tags (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    name TEXT NOT NULL UNIQUE,
    color TEXT NOT NULL DEFAULT '#3B82F6',
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS mod_clientes_peludos_breeds (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    name TEXT NOT NULL UNIQUE,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS mod_clientes_peludos_pets (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    client_id INTEGER NULL,
    pet_name TEXT NOT NULL,
    breed TEXT NULL,
    age_years INTEGER NOT NULL DEFAULT 0,
    owner_name TEXT NOT NULL,
    owner_phone TEXT NULL,
    owner_address TEXT NULL,
    status TEXT NOT NULL DEFAULT 'activo',
    coat_type TEXT NULL,
    temperament_tag TEXT NULL,
    last_service TEXT NULL,
    medical_alert TEXT NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS mod_clientes_peludos_historial (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    pet_id INTEGER NOT NULL,
    entry_type TEXT NOT NULL,
    entry_title TEXT NOT NULL,
    entry_notes TEXT NULL,
    created_by INTEGER NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS mod_clientes_peludos_agenda (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    pet_id INTEGER NOT NULL,
    event_title TEXT NOT NULL,
    event_start TEXT NOT NULL,
    event_end TEXT NOT NULL,
    event_status TEXT NOT NULL DEFAULT 'pending',
    notes TEXT NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

-- Sin datos demo automáticos: la instalación debe quedar limpia.

INSERT INTO core_media_collections (slug, name, module_slug, entity_type_prefix, default_entity_id, is_active)
SELECT 'clientes_peludos', 'Clientes Peludos', 'clientes_peludos', 'clientes_peludos_pet', 1, 1
WHERE NOT EXISTS (SELECT 1 FROM core_media_collections WHERE slug = 'clientes_peludos');

INSERT OR IGNORE INTO mod_clientes_peludos_states (name, color, is_default) VALUES ('Activo', '#10B981', 1);
INSERT OR IGNORE INTO mod_clientes_peludos_states (name, color, is_default) VALUES ('Inactivo', '#94A3B8', 0);
INSERT OR IGNORE INTO mod_clientes_peludos_states (name, color, is_default) VALUES ('En tratamiento', '#F59E0B', 0);

INSERT OR IGNORE INTO mod_clientes_peludos_tags (name, color) VALUES ('Pelo largo', '#3B82F6');
INSERT OR IGNORE INTO mod_clientes_peludos_tags (name, color) VALUES ('Nervioso', '#A855F7');
INSERT OR IGNORE INTO mod_clientes_peludos_tags (name, color) VALUES ('Agresivo', '#EF4444');

INSERT OR IGNORE INTO mod_clientes_peludos_breeds (name) VALUES ('Beagle');
INSERT OR IGNORE INTO mod_clientes_peludos_breeds (name) VALUES ('Golden Retriever');
INSERT OR IGNORE INTO mod_clientes_peludos_breeds (name) VALUES ('Labrador');
INSERT OR IGNORE INTO mod_clientes_peludos_breeds (name) VALUES ('Pastor Alemán');
INSERT OR IGNORE INTO mod_clientes_peludos_breeds (name) VALUES ('Bulldog');
