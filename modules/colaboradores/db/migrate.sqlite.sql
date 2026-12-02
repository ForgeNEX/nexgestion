-- Migración Colaboradores v1.0.0 → v1.2.0 — SQLite

-- ─── v1.2.0: Secciones de la ficha ────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS col_profile_sections (
    id        INTEGER PRIMARY KEY AUTOINCREMENT,
    slug      TEXT NOT NULL UNIQUE,
    nombre    TEXT NOT NULL,
    icono     TEXT DEFAULT NULL,
    orden     INTEGER NOT NULL DEFAULT 0,
    visible   INTEGER NOT NULL DEFAULT 1,
    is_system INTEGER NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
);

INSERT OR IGNORE INTO col_profile_sections (slug, nombre, icono, orden, visible, is_system) VALUES
    ('perfil',      'Perfil',          '👤', 1, 1, 1),
    ('empresa',     'Empresa',         '🏢', 2, 1, 1),
    ('rol',         'Rol y Función',   '💼', 3, 1, 1),
    ('contratos',   'Contratos',       '📄', 4, 1, 1),
    ('evaluacion',  'Evaluación',      '⭐', 5, 1, 1),
    ('facturacion', 'Facturación',     '💳', 6, 1, 1),
    ('dashboard',   'Dashboard',       '📊', 7, 1, 1),
    ('clientes',    'Clientes',        '👥', 8, 1, 1);

-- ─── v1.1.0: reconstruir col_colaboradores sin CHECK en tipo/estado ────────────
-- SQLite no permite ALTER COLUMN: se reconstruye col_colaboradores

PRAGMA foreign_keys = OFF;
BEGIN TRANSACTION;

CREATE TABLE col_colaboradores_new (
    id                 INTEGER PRIMARY KEY AUTOINCREMENT,
    nombre             TEXT NOT NULL,
    apellidos          TEXT DEFAULT NULL,
    dni_nie            TEXT DEFAULT NULL,
    fecha_nacimiento   TEXT DEFAULT NULL,
    nacionalidad       TEXT DEFAULT NULL,
    direccion          TEXT DEFAULT NULL,
    telefono           TEXT NOT NULL,
    email_personal     TEXT NOT NULL,
    email_corporativo  TEXT DEFAULT NULL,
    foto_url           TEXT DEFAULT NULL,
    cargo              TEXT NOT NULL,
    departamento       TEXT DEFAULT NULL,
    especializacion    TEXT DEFAULT NULL,
    codigo_interno     TEXT DEFAULT NULL,
    tipo               TEXT NOT NULL DEFAULT 'empleado',
    zona_geografica    TEXT DEFAULT NULL,
    fecha_alta         TEXT NOT NULL,
    estado             TEXT NOT NULL DEFAULT 'activo',
    empresa_id         INTEGER DEFAULT NULL REFERENCES col_empresas(id) ON DELETE SET NULL,
    created_at         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    created_by_user_id INTEGER DEFAULT NULL
);

INSERT INTO col_colaboradores_new SELECT * FROM col_colaboradores;
DROP TABLE col_colaboradores;
ALTER TABLE col_colaboradores_new RENAME TO col_colaboradores;

CREATE INDEX IF NOT EXISTS idx_col_nombre  ON col_colaboradores(nombre);
CREATE INDEX IF NOT EXISTS idx_col_tipo    ON col_colaboradores(tipo);
CREATE INDEX IF NOT EXISTS idx_col_estado  ON col_colaboradores(estado);
CREATE INDEX IF NOT EXISTS idx_col_empresa ON col_colaboradores(empresa_id);

COMMIT;
PRAGMA foreign_keys = ON;

-- Crear tablas nuevas
CREATE TABLE IF NOT EXISTS col_tipos (
    id         INTEGER PRIMARY KEY AUTOINCREMENT,
    nombre     TEXT NOT NULL,
    slug       TEXT NOT NULL UNIQUE,
    orden      INTEGER NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
);

INSERT OR IGNORE INTO col_tipos (nombre, slug, orden) VALUES
    ('Comercial', 'comercial', 1),
    ('Freelance', 'freelance', 2),
    ('Empleado',  'empleado',  3),
    ('Proveedor', 'proveedor', 4),
    ('Socio',     'socio',     5);

CREATE TABLE IF NOT EXISTS col_estados (
    id           INTEGER PRIMARY KEY AUTOINCREMENT,
    nombre       TEXT NOT NULL,
    slug         TEXT NOT NULL UNIQUE,
    color_class  TEXT NOT NULL DEFAULT 'text-secondary bg-neutral',
    show_as_card INTEGER NOT NULL DEFAULT 1,
    orden        INTEGER NOT NULL DEFAULT 0,
    created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
);

INSERT OR IGNORE INTO col_estados (nombre, slug, color_class, show_as_card, orden) VALUES
    ('Activo',     'activo',     'text-emerald-700 bg-emerald-500/10', 1, 1),
    ('Inactivo',   'inactivo',   'text-secondary bg-neutral',          1, 2),
    ('Baja',       'baja',       'text-red-700 bg-red-500/10',         1, 3),
    ('Suspendido', 'suspendido', 'text-amber-700 bg-amber-500/10',     1, 4);

CREATE TABLE IF NOT EXISTS col_section_settings (
    id        INTEGER PRIMARY KEY AUTOINCREMENT,
    seccion   TEXT NOT NULL,
    campo     TEXT NOT NULL,
    visible   INTEGER NOT NULL DEFAULT 1,
    requerido INTEGER NOT NULL DEFAULT 0,
    UNIQUE (seccion, campo)
);

CREATE TABLE IF NOT EXISTS col_custom_fields (
    id           INTEGER PRIMARY KEY AUTOINCREMENT,
    seccion      TEXT NOT NULL,
    campo_nombre TEXT NOT NULL,
    campo_label  TEXT NOT NULL,
    campo_tipo   TEXT NOT NULL DEFAULT 'text',
    requerido    INTEGER NOT NULL DEFAULT 0,
    opciones     TEXT DEFAULT NULL,
    orden        INTEGER NOT NULL DEFAULT 0,
    created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_col_cf_seccion ON col_custom_fields(seccion);

CREATE TABLE IF NOT EXISTS col_custom_field_values (
    id              INTEGER PRIMARY KEY AUTOINCREMENT,
    colaborador_id  INTEGER NOT NULL REFERENCES col_colaboradores(id) ON DELETE CASCADE,
    custom_field_id INTEGER NOT NULL REFERENCES col_custom_fields(id) ON DELETE CASCADE,
    valor           TEXT DEFAULT NULL,
    updated_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE (colaborador_id, custom_field_id)
);
CREATE INDEX IF NOT EXISTS idx_col_cfv_col ON col_custom_field_values(colaborador_id);
