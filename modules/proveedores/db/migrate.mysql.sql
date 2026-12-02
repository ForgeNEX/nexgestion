-- Migración Proveedores v1.0.0 → v1.1.0 — MySQL/MariaDB
-- Añade sistema de configuración avanzada (estados dinámicos, secciones de ficha, campos por sección)
-- Ejecutar solo en instalaciones existentes; usar install.mysql.sql para instalaciones nuevas.

-- ── Estados dinámicos de proveedor ───────────────────────────────────────────
CREATE TABLE IF NOT EXISTS prov_estados (
    id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
    nombre       VARCHAR(100) NOT NULL,
    slug         VARCHAR(100) NOT NULL,
    color_class  VARCHAR(200) NOT NULL DEFAULT 'text-secondary bg-neutral',
    show_as_card TINYINT(1)   NOT NULL DEFAULT 1,
    orden        INT UNSIGNED NOT NULL DEFAULT 0,
    created_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_prov_estado_slug (slug)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO prov_estados (nombre, slug, color_class, show_as_card, orden) VALUES
    ('Activo',        'activo',        'text-emerald-700 bg-emerald-500/10', 1, 1),
    ('Inactivo',      'inactivo',      'text-secondary bg-neutral',          1, 2),
    ('En Evaluación', 'en_evaluacion', 'text-amber-700 bg-amber-500/10',     1, 3),
    ('Suspendido',    'suspendido',    'text-red-700 bg-red-500/10',         0, 4);

-- ── Configuración global del módulo (clave / valor) ──────────────────────────
CREATE TABLE IF NOT EXISTS prov_module_settings (
    id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
    clave      VARCHAR(100) NOT NULL,
    valor      TEXT         DEFAULT NULL,
    updated_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_prov_ms_clave (clave)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Pestañas visibles por defecto (todas activas)
INSERT IGNORE INTO prov_module_settings (clave, valor) VALUES
    ('tabs_visible', '["productos","analisis","pedidos"]');

-- ── Secciones de la ficha de proveedor ───────────────────────────────────────
CREATE TABLE IF NOT EXISTS prov_profile_sections (
    id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
    slug       VARCHAR(100) NOT NULL,
    nombre     VARCHAR(100) NOT NULL,
    icono      VARCHAR(100)          DEFAULT NULL,
    orden      INT UNSIGNED NOT NULL DEFAULT 0,
    visible    TINYINT(1)   NOT NULL DEFAULT 1,
    is_system  TINYINT(1)   NOT NULL DEFAULT 1,
    created_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_prov_ps_slug (slug)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO prov_profile_sections (slug, nombre, icono, orden, visible, is_system) VALUES
    ('datos',      'Datos',       '📋', 1, 1, 1),
    ('contactos',  'Contactos',   '👥', 2, 1, 1),
    ('productos',  'Productos',   '📦', 3, 1, 1),
    ('pedidos',    'Pedidos',     '🛒', 4, 1, 1),
    ('documentos', 'Documentos',  '📄', 5, 1, 1),
    ('evaluacion', 'Evaluación',  '⭐', 6, 1, 1),
    ('notas',      'Notas',       '📝', 7, 1, 1);

-- ── Visibilidad y obligatoriedad de campos por sección ───────────────────────
CREATE TABLE IF NOT EXISTS prov_section_settings (
    id        INT UNSIGNED NOT NULL AUTO_INCREMENT,
    seccion   VARCHAR(50)  NOT NULL,
    campo     VARCHAR(100) NOT NULL,
    visible   TINYINT(1)   NOT NULL DEFAULT 1,
    requerido TINYINT(1)   NOT NULL DEFAULT 0,
    PRIMARY KEY (id),
    UNIQUE KEY uq_prov_ss_sc (seccion, campo)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── Campos personalizados por sección de la ficha ────────────────────────────
CREATE TABLE IF NOT EXISTS prov_section_cf (
    id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
    seccion      VARCHAR(50)  NOT NULL,
    campo_nombre VARCHAR(100) NOT NULL,
    campo_label  VARCHAR(200) NOT NULL,
    campo_tipo   VARCHAR(20)  NOT NULL DEFAULT 'text',
    requerido    TINYINT(1)   NOT NULL DEFAULT 0,
    opciones     TEXT                  DEFAULT NULL,
    orden        INT UNSIGNED NOT NULL DEFAULT 0,
    created_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    INDEX idx_prov_scf_sec (seccion)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── Valores de campos personalizados por sección y proveedor ─────────────────
CREATE TABLE IF NOT EXISTS prov_section_cfv (
    id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
    proveedor_id INT UNSIGNED NOT NULL,
    cf_id        INT UNSIGNED NOT NULL,
    valor        TEXT                  DEFAULT NULL,
    updated_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_prov_scfv (proveedor_id, cf_id),
    INDEX idx_prov_scfv_prov (proveedor_id),
    CONSTRAINT fk_prov_scfv_prov FOREIGN KEY (proveedor_id) REFERENCES prov_proveedores(id) ON DELETE CASCADE,
    CONSTRAINT fk_prov_scfv_cf   FOREIGN KEY (cf_id)        REFERENCES prov_section_cf(id)  ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── Valores de campos personalizados para sub-entidades (contactos, productos, evaluacion…) ──
CREATE TABLE IF NOT EXISTS prov_scf_item_vals (
    id        INT UNSIGNED NOT NULL AUTO_INCREMENT,
    seccion   VARCHAR(50)  NOT NULL,
    entity_id INT UNSIGNED NOT NULL,
    cf_id     INT UNSIGNED NOT NULL,
    valor     TEXT         DEFAULT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_prov_scfiv (seccion, cf_id, entity_id),
    INDEX idx_prov_scfiv (seccion, entity_id),
    CONSTRAINT fk_prov_scfiv_cf FOREIGN KEY (cf_id) REFERENCES prov_section_cf(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── Campo sector en tabla de proveedores ─────────────────────────────────────
ALTER TABLE prov_proveedores ADD COLUMN IF NOT EXISTS sector VARCHAR(150) DEFAULT NULL;

-- ── Historial de precios: columnas extendidas ────────────────────────────────
ALTER TABLE prov_historial_precios ADD COLUMN IF NOT EXISTS precio_anterior DECIMAL(12,4) DEFAULT NULL;
ALTER TABLE prov_historial_precios ADD COLUMN IF NOT EXISTS usuario_nombre VARCHAR(200) DEFAULT NULL;
ALTER TABLE prov_historial_precios ADD COLUMN IF NOT EXISTS fecha_cambio DATETIME DEFAULT NULL;

-- Retrocompletar fecha_cambio donde sea NULL usando fecha_registro
UPDATE prov_historial_precios SET fecha_cambio = fecha_registro WHERE fecha_cambio IS NULL;

-- ── Historial de estados de pedidos ─────────────────────────────────────────
CREATE TABLE IF NOT EXISTS prov_pedido_historial_estados (
    id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
    pedido_id       INT UNSIGNED NOT NULL,
    estado_anterior VARCHAR(30)  DEFAULT NULL,
    estado_nuevo    VARCHAR(30)  NOT NULL,
    notas           TEXT         DEFAULT NULL,
    usuario_id      INT UNSIGNED DEFAULT NULL,
    created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    INDEX idx_prov_phe_pedido (pedido_id),
    CONSTRAINT fk_prov_phe_pedido FOREIGN KEY (pedido_id) REFERENCES prov_pedidos(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── Pedidos: campos adicionales ──────────────────────────────────────────────
ALTER TABLE prov_pedidos ADD COLUMN IF NOT EXISTS direccion_entrega  VARCHAR(300) DEFAULT NULL;
ALTER TABLE prov_pedidos ADD COLUMN IF NOT EXISTS referencia_interna VARCHAR(100) DEFAULT NULL;
ALTER TABLE prov_pedidos ADD COLUMN IF NOT EXISTS notas_proveedor    TEXT         DEFAULT NULL;

-- ── Etiquetas de proveedor ────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS prov_etiquetas (
    id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    nombre      VARCHAR(100) NOT NULL,
    color_class VARCHAR(100) NOT NULL DEFAULT 'text-secondary bg-neutral',
    orden       INT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS prov_proveedor_etiquetas (
    id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
    proveedor_id INT UNSIGNED NOT NULL,
    etiqueta_id  INT UNSIGNED NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_prov_etq (proveedor_id, etiqueta_id),
    CONSTRAINT fk_prov_petq_prov FOREIGN KEY (proveedor_id) REFERENCES prov_proveedores(id) ON DELETE CASCADE,
    CONSTRAINT fk_prov_petq_etq  FOREIGN KEY (etiqueta_id)  REFERENCES prov_etiquetas(id)   ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ════════════════════════════════════════════════════════════════════════════
-- Migración Proveedores v1.2 → v2.0 — MySQL/MariaDB
-- ════════════════════════════════════════════════════════════════════════════

ALTER TABLE prov_pedidos ADD COLUMN IF NOT EXISTS factura_ref    VARCHAR(100) DEFAULT NULL;
ALTER TABLE prov_pedidos ADD COLUMN IF NOT EXISTS factura_id     INT UNSIGNED DEFAULT NULL;
ALTER TABLE prov_pedidos ADD COLUMN IF NOT EXISTS factura_estado VARCHAR(30) NOT NULL DEFAULT 'sin_factura';
ALTER TABLE prov_pedidos ADD COLUMN IF NOT EXISTS origen         VARCHAR(20) DEFAULT NULL;

ALTER TABLE prov_saved_filters ADD COLUMN IF NOT EXISTS vista VARCHAR(50) NOT NULL DEFAULT 'panel';

ALTER TABLE prov_proveedores       ADD COLUMN IF NOT EXISTS provincia       VARCHAR(100) DEFAULT NULL;
ALTER TABLE prov_proveedores       ADD COLUMN IF NOT EXISTS sector          VARCHAR(200) DEFAULT NULL;
ALTER TABLE prov_section_cf        ADD COLUMN IF NOT EXISTS visible         TINYINT(1) NOT NULL DEFAULT 1;
ALTER TABLE prov_historial_precios ADD COLUMN IF NOT EXISTS precio_anterior DECIMAL(12,4) DEFAULT NULL;
ALTER TABLE prov_historial_precios ADD COLUMN IF NOT EXISTS usuario_nombre  VARCHAR(200) DEFAULT NULL;
ALTER TABLE prov_historial_precios ADD COLUMN IF NOT EXISTS fecha_cambio    DATETIME DEFAULT NULL;

CREATE TABLE IF NOT EXISTS prov_producto_etiquetas (
    id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    producto_id INT UNSIGNED NOT NULL,
    etiqueta_id INT UNSIGNED NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_prod_etq (producto_id, etiqueta_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS prov_pedido_etiquetas (
    id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    pedido_id   INT UNSIGNED NOT NULL,
    etiqueta_id INT UNSIGNED NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_ped_etq (pedido_id, etiqueta_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS prov_tipos_documento (
    id     INT UNSIGNED NOT NULL AUTO_INCREMENT,
    nombre VARCHAR(100) NOT NULL,
    slug   VARCHAR(100) NOT NULL,
    orden  INT NOT NULL DEFAULT 0,
    PRIMARY KEY (id),
    UNIQUE KEY uq_slug (slug)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
INSERT IGNORE INTO prov_tipos_documento (nombre, slug, orden) VALUES
    ('Factura','factura',10),('Contrato','contrato',20),('Certificado','certificado',30),
    ('Catálogo','catalogo',40),('Otro','otro',50);

-- ── v2.2.0: ENUMs rígidos → VARCHAR (estados/tipos dinámicos) ────────────────
-- MODIFY es repetible: seguro en re-ejecuciones del migrate.
ALTER TABLE prov_proveedores MODIFY COLUMN estado VARCHAR(50) NOT NULL DEFAULT 'activo';
ALTER TABLE prov_documentos  MODIFY COLUMN tipo   VARCHAR(50) NOT NULL DEFAULT 'otro';
ALTER TABLE prov_incidencias MODIFY COLUMN estado VARCHAR(20) NOT NULL DEFAULT 'abierta';
