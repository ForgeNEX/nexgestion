-- Migración Colaboradores v1.0.0 → v1.2.0 — MySQL/MariaDB
-- Ejecutar solo en instalaciones existentes

-- ─── v1.2.0: Secciones de la ficha ────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS col_profile_sections (
    id        INT UNSIGNED NOT NULL AUTO_INCREMENT,
    slug      VARCHAR(100) NOT NULL,
    nombre    VARCHAR(100) NOT NULL,
    icono     VARCHAR(100) DEFAULT NULL,
    orden     INT UNSIGNED NOT NULL DEFAULT 0,
    visible   TINYINT(1)   NOT NULL DEFAULT 1,
    is_system TINYINT(1)   NOT NULL DEFAULT 1,
    created_at DATETIME    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_col_ps_slug (slug)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO col_profile_sections (slug, nombre, icono, orden, visible, is_system) VALUES
    ('perfil',      'Perfil',          '👤', 1, 1, 1),
    ('empresa',     'Empresa',         '🏢', 2, 1, 1),
    ('rol',         'Rol y Función',   '💼', 3, 1, 1),
    ('contratos',   'Contratos',       '📄', 4, 1, 1),
    ('evaluacion',  'Evaluación',      '⭐', 5, 1, 1),
    ('facturacion', 'Facturación',     '💳', 6, 1, 1),
    ('dashboard',   'Dashboard',       '📊', 7, 1, 1),
    ('clientes',    'Clientes',        '👥', 8, 1, 1);

-- ─── v1.1.0 (below): dynamic tipos/estados + section settings ──────────────────

-- Cambiar tipo/estado de ENUM a VARCHAR para soportar valores dinámicos
ALTER TABLE col_colaboradores
    MODIFY tipo   VARCHAR(100) NOT NULL DEFAULT 'empleado',
    MODIFY estado VARCHAR(100) NOT NULL DEFAULT 'activo';

-- Crear tablas de tipos y estados dinámicos
CREATE TABLE IF NOT EXISTS col_tipos (
    id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
    nombre     VARCHAR(100) NOT NULL,
    slug       VARCHAR(100) NOT NULL,
    orden      INT UNSIGNED NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_col_tipo_slug (slug)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO col_tipos (nombre, slug, orden) VALUES
    ('Comercial', 'comercial', 1),
    ('Freelance', 'freelance', 2),
    ('Empleado',  'empleado',  3),
    ('Proveedor', 'proveedor', 4),
    ('Socio',     'socio',     5);

CREATE TABLE IF NOT EXISTS col_estados (
    id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
    nombre       VARCHAR(100) NOT NULL,
    slug         VARCHAR(100) NOT NULL,
    color_class  VARCHAR(200) NOT NULL DEFAULT 'text-secondary bg-neutral',
    show_as_card TINYINT(1)   NOT NULL DEFAULT 1,
    orden        INT UNSIGNED NOT NULL DEFAULT 0,
    created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_col_estado_slug (slug)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO col_estados (nombre, slug, color_class, show_as_card, orden) VALUES
    ('Activo',     'activo',     'text-emerald-700 bg-emerald-500/10', 1, 1),
    ('Inactivo',   'inactivo',   'text-secondary bg-neutral',          1, 2),
    ('Baja',       'baja',       'text-red-700 bg-red-500/10',         1, 3),
    ('Suspendido', 'suspendido', 'text-amber-700 bg-amber-500/10',     1, 4);

-- Crear tablas de configuración de secciones y campos personalizados
CREATE TABLE IF NOT EXISTS col_section_settings (
    id        INT UNSIGNED NOT NULL AUTO_INCREMENT,
    seccion   VARCHAR(50)  NOT NULL,
    campo     VARCHAR(100) NOT NULL,
    visible   TINYINT(1)   NOT NULL DEFAULT 1,
    requerido TINYINT(1)   NOT NULL DEFAULT 0,
    PRIMARY KEY (id),
    UNIQUE KEY uq_col_sec_campo (seccion, campo)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS col_custom_fields (
    id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
    seccion      VARCHAR(50)  NOT NULL,
    campo_nombre VARCHAR(100) NOT NULL,
    campo_label  VARCHAR(200) NOT NULL,
    campo_tipo   VARCHAR(20)  NOT NULL DEFAULT 'text',
    requerido    TINYINT(1)   NOT NULL DEFAULT 0,
    opciones     TEXT         DEFAULT NULL,
    orden        INT UNSIGNED NOT NULL DEFAULT 0,
    created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    INDEX idx_col_cf_seccion (seccion)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS col_custom_field_values (
    id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
    colaborador_id  INT UNSIGNED NOT NULL,
    custom_field_id INT UNSIGNED NOT NULL,
    valor           TEXT         DEFAULT NULL,
    updated_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_col_cfv (colaborador_id, custom_field_id),
    INDEX idx_col_cfv_col (colaborador_id),
    CONSTRAINT fk_col_cfv_col FOREIGN KEY (colaborador_id)  REFERENCES col_colaboradores(id) ON DELETE CASCADE,
    CONSTRAINT fk_col_cfv_cf  FOREIGN KEY (custom_field_id) REFERENCES col_custom_fields(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
