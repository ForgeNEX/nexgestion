-- Módulo: Proveedores v1.0.0 — MySQL/MariaDB
-- Idempotente: usa CREATE TABLE IF NOT EXISTS + INSERT IGNORE

CREATE TABLE IF NOT EXISTS prov_proveedores (
    id                  INT UNSIGNED NOT NULL AUTO_INCREMENT,
    nombre              VARCHAR(200) NOT NULL,
    nif_cif             VARCHAR(30)  DEFAULT NULL,
    telefono            VARCHAR(30)  DEFAULT NULL,
    email               VARCHAR(120) DEFAULT NULL,
    persona_contacto    VARCHAR(150) DEFAULT NULL,
    pais                VARCHAR(80)  DEFAULT NULL,
    ciudad              VARCHAR(100) DEFAULT NULL,
    provincia           VARCHAR(100) DEFAULT NULL,
    direccion           VARCHAR(300) DEFAULT NULL,
    web                 VARCHAR(200) DEFAULT NULL,
    forma_pago          VARCHAR(100) DEFAULT NULL,
    plazo_entrega_dias  INT UNSIGNED DEFAULT NULL,
    sector              VARCHAR(150) DEFAULT NULL,
    -- VARCHAR (no ENUM): los estados son dinámicos vía prov_estados
    estado              VARCHAR(50) NOT NULL DEFAULT 'activo',
    calificacion        TINYINT UNSIGNED NOT NULL DEFAULT 3,
    fecha_alta          DATE         NOT NULL,
    notas_internas      TEXT         DEFAULT NULL,
    created_by          INT UNSIGNED DEFAULT NULL,
    updated_at          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    created_at          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    INDEX idx_prov_nombre  (nombre),
    INDEX idx_prov_estado  (estado),
    INDEX idx_prov_pais    (pais)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS prov_contactos (
    id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
    proveedor_id   INT UNSIGNED NOT NULL,
    nombre         VARCHAR(150) NOT NULL,
    cargo          VARCHAR(100) DEFAULT NULL,
    telefono       VARCHAR(30)  DEFAULT NULL,
    email          VARCHAR(120) DEFAULT NULL,
    notas          TEXT         DEFAULT NULL,
    created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    INDEX idx_prov_cont_prov (proveedor_id),
    CONSTRAINT fk_prov_cont_prov FOREIGN KEY (proveedor_id) REFERENCES prov_proveedores(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS prov_productos (
    id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
    codigo        VARCHAR(60)  DEFAULT NULL,
    nombre        VARCHAR(200) NOT NULL,
    descripcion   TEXT         DEFAULT NULL,
    categoria     VARCHAR(100) DEFAULT NULL,
    unidad_medida VARCHAR(30)  DEFAULT NULL,
    activo        TINYINT(1)   NOT NULL DEFAULT 1,
    created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    INDEX idx_prov_prod_nombre (nombre),
    INDEX idx_prov_prod_codigo (codigo)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS prov_proveedor_producto (
    id                        INT UNSIGNED NOT NULL AUTO_INCREMENT,
    proveedor_id              INT UNSIGNED NOT NULL,
    producto_id               INT UNSIGNED NOT NULL,
    precio_compra             DECIMAL(12,4) DEFAULT NULL,
    moneda                    VARCHAR(10)  NOT NULL DEFAULT 'EUR',
    stock_minimo              DECIMAL(12,3) DEFAULT NULL,
    plazo_entrega_dias        INT UNSIGNED DEFAULT NULL,
    disponibilidad            ENUM('disponible','no_disponible','descatalogado') NOT NULL DEFAULT 'disponible',
    ultima_actualizacion_precio DATE        DEFAULT NULL,
    notas_especiales          TEXT         DEFAULT NULL,
    favorito                  TINYINT(1)   NOT NULL DEFAULT 0,
    created_at                DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at                DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_prov_pp (proveedor_id, producto_id),
    INDEX idx_prov_pp_prod (producto_id),
    CONSTRAINT fk_prov_pp_prov FOREIGN KEY (proveedor_id) REFERENCES prov_proveedores(id) ON DELETE CASCADE,
    CONSTRAINT fk_prov_pp_prod FOREIGN KEY (producto_id)  REFERENCES prov_productos(id)   ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS prov_descuentos_volumen (
    id                    INT UNSIGNED NOT NULL AUTO_INCREMENT,
    proveedor_producto_id INT UNSIGNED NOT NULL,
    cantidad_minima       DECIMAL(12,3) NOT NULL,
    descuento_porcentaje  DECIMAL(5,2)  NOT NULL,
    PRIMARY KEY (id),
    INDEX idx_prov_dv_pp (proveedor_producto_id),
    CONSTRAINT fk_prov_dv_pp FOREIGN KEY (proveedor_producto_id) REFERENCES prov_proveedor_producto(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS prov_historial_precios (
    id                    INT UNSIGNED NOT NULL AUTO_INCREMENT,
    proveedor_producto_id INT UNSIGNED NOT NULL,
    precio                DECIMAL(12,4) NOT NULL,
    precio_anterior       DECIMAL(12,4) DEFAULT NULL,
    moneda                VARCHAR(10)  NOT NULL DEFAULT 'EUR',
    fecha_registro        DATE NOT NULL,
    fecha_cambio          DATETIME DEFAULT NULL,
    usuario_id            INT UNSIGNED DEFAULT NULL,
    usuario_nombre        VARCHAR(200) DEFAULT NULL,
    PRIMARY KEY (id),
    INDEX idx_prov_hp_pp   (proveedor_producto_id),
    INDEX idx_prov_hp_fecha (fecha_registro),
    CONSTRAINT fk_prov_hp_pp FOREIGN KEY (proveedor_producto_id) REFERENCES prov_proveedor_producto(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS prov_documentos (
    id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
    proveedor_id   INT UNSIGNED NOT NULL,
    -- VARCHAR (no ENUM): los tipos son configurables vía prov_tipos_documento
    tipo           VARCHAR(50) NOT NULL DEFAULT 'otro',
    nombre_archivo VARCHAR(300) NOT NULL,
    ruta_archivo   VARCHAR(500) NOT NULL,
    tamano_bytes   INT UNSIGNED DEFAULT NULL,
    fecha_subida   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    subido_por     INT UNSIGNED DEFAULT NULL,
    PRIMARY KEY (id),
    INDEX idx_prov_doc_prov (proveedor_id),
    CONSTRAINT fk_prov_doc_prov FOREIGN KEY (proveedor_id) REFERENCES prov_proveedores(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS prov_notas (
    id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
    proveedor_id INT UNSIGNED NOT NULL,
    nota         TEXT NOT NULL,
    usuario_id   INT UNSIGNED DEFAULT NULL,
    created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    INDEX idx_prov_nota_prov (proveedor_id),
    CONSTRAINT fk_prov_nota_prov FOREIGN KEY (proveedor_id) REFERENCES prov_proveedores(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS prov_evaluaciones (
    id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
    proveedor_id INT UNSIGNED NOT NULL,
    calificacion TINYINT UNSIGNED NOT NULL DEFAULT 3,
    comentario   TEXT         DEFAULT NULL,
    tipo         ENUM('rutina','incidencia','auditoria') NOT NULL DEFAULT 'rutina',
    usuario_id   INT UNSIGNED DEFAULT NULL,
    created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    INDEX idx_prov_eval_prov (proveedor_id),
    CONSTRAINT fk_prov_eval_prov FOREIGN KEY (proveedor_id) REFERENCES prov_proveedores(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS prov_incidencias (
    id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
    proveedor_id    INT UNSIGNED NOT NULL,
    titulo          VARCHAR(200) NOT NULL,
    descripcion     TEXT         DEFAULT NULL,
    -- VARCHAR (no ENUM): admite los 5 estados canónicos (abierta/en_gestion/escalada/resuelta/cerrada)
    estado          VARCHAR(20) NOT NULL DEFAULT 'abierta',
    fecha_apertura  DATE NOT NULL,
    fecha_cierre    DATE DEFAULT NULL,
    usuario_id      INT UNSIGNED DEFAULT NULL,
    PRIMARY KEY (id),
    INDEX idx_prov_inc_prov   (proveedor_id),
    INDEX idx_prov_inc_estado (estado),
    CONSTRAINT fk_prov_inc_prov FOREIGN KEY (proveedor_id) REFERENCES prov_proveedores(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS prov_pedidos (
    id                    INT UNSIGNED NOT NULL AUTO_INCREMENT,
    proveedor_id          INT UNSIGNED NOT NULL,
    numero_pedido         VARCHAR(60)  NOT NULL,
    estado                ENUM('borrador','enviado','confirmado','recibido','parcial','cancelado') NOT NULL DEFAULT 'borrador',
    fecha_pedido          DATE NOT NULL,
    fecha_entrega_prevista DATE DEFAULT NULL,
    fecha_recepcion       DATE DEFAULT NULL,
    total                 DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    moneda                VARCHAR(10)   NOT NULL DEFAULT 'EUR',
    notas                 TEXT          DEFAULT NULL,
    direccion_entrega     VARCHAR(300)  DEFAULT NULL,
    referencia_interna    VARCHAR(100)  DEFAULT NULL,
    notas_proveedor       TEXT          DEFAULT NULL,
    created_by            INT UNSIGNED  DEFAULT NULL,
    updated_at            DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    created_at            DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    INDEX idx_prov_ped_prov   (proveedor_id),
    INDEX idx_prov_ped_estado (estado),
    INDEX idx_prov_ped_num    (numero_pedido),
    CONSTRAINT fk_prov_ped_prov FOREIGN KEY (proveedor_id) REFERENCES prov_proveedores(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS prov_pedido_lineas (
    id                   INT UNSIGNED NOT NULL AUTO_INCREMENT,
    pedido_id            INT UNSIGNED NOT NULL,
    producto_id          INT UNSIGNED DEFAULT NULL,
    descripcion_libre    VARCHAR(300) DEFAULT NULL,
    cantidad             DECIMAL(12,3) NOT NULL DEFAULT 1,
    precio_unitario      DECIMAL(12,4) NOT NULL DEFAULT 0,
    descuento_porcentaje DECIMAL(5,2)  NOT NULL DEFAULT 0,
    subtotal             DECIMAL(12,2) NOT NULL DEFAULT 0,
    cantidad_recibida    DECIMAL(12,3) NOT NULL DEFAULT 0,
    notas                TEXT          DEFAULT NULL,
    PRIMARY KEY (id),
    INDEX idx_prov_pl_pedido (pedido_id),
    CONSTRAINT fk_prov_pl_pedido FOREIGN KEY (pedido_id) REFERENCES prov_pedidos(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS prov_custom_fields (
    id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
    entidad         ENUM('proveedor','producto','pedido') NOT NULL DEFAULT 'proveedor',
    nombre          VARCHAR(100) NOT NULL,
    label           VARCHAR(200) NOT NULL,
    tipo            ENUM('text','number','date','select','checkbox','textarea','file','url','email','phone') NOT NULL DEFAULT 'text',
    opciones_json   TEXT         DEFAULT NULL,
    visible         TINYINT(1)   NOT NULL DEFAULT 1,
    obligatorio     TINYINT(1)   NOT NULL DEFAULT 0,
    orden           INT UNSIGNED NOT NULL DEFAULT 0,
    validacion_json TEXT         DEFAULT NULL,
    created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    INDEX idx_prov_cf_entidad (entidad)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS prov_custom_field_values (
    id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
    field_id   INT UNSIGNED NOT NULL,
    entidad_id INT UNSIGNED NOT NULL,
    valor      TEXT         DEFAULT NULL,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_prov_cfv (field_id, entidad_id),
    INDEX idx_prov_cfv_field  (field_id),
    INDEX idx_prov_cfv_entidad (entidad_id),
    CONSTRAINT fk_prov_cfv_field FOREIGN KEY (field_id) REFERENCES prov_custom_fields(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS prov_section_config (
    id                    INT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id               INT UNSIGNED NOT NULL,
    secciones_visibles_json TEXT        DEFAULT NULL,
    orden_secciones_json  TEXT          DEFAULT NULL,
    updated_at            DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_prov_sc_user (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS prov_column_config (
    id        INT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id   INT UNSIGNED NOT NULL,
    vista_id  VARCHAR(80)  NOT NULL,
    columnas_json TEXT      DEFAULT NULL,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_prov_cc (user_id, vista_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS prov_saved_filters (
    id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id     INT UNSIGNED NOT NULL,
    nombre      VARCHAR(100) NOT NULL,
    vista       VARCHAR(50)  NOT NULL DEFAULT 'panel',
    filtros_json TEXT        NOT NULL,
    es_global   TINYINT(1)  NOT NULL DEFAULT 0,
    created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    INDEX idx_prov_sf_user (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS prov_view_preferences (
    id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id        INT UNSIGNED NOT NULL,
    vista_preferida ENUM('tabla','kanban','tarjetas','mapa') NOT NULL DEFAULT 'tabla',
    updated_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_prov_vp_user (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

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

-- ── Configuración global del módulo (clave / valor) ──────────────────────────
CREATE TABLE IF NOT EXISTS prov_module_settings (
    id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
    clave      VARCHAR(100) NOT NULL,
    valor      TEXT         DEFAULT NULL,
    updated_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_prov_ms_clave (clave)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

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

-- ── Valores de campos personalizados para sub-entidades ──────────────────────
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
