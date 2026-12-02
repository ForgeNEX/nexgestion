-- Módulo: Colaboradores v1.1.0 — MySQL/MariaDB

CREATE TABLE IF NOT EXISTS col_empresas (
    id               INT UNSIGNED NOT NULL AUTO_INCREMENT,
    nombre           VARCHAR(200) NOT NULL,
    cif              VARCHAR(30)  DEFAULT NULL,
    razon_social     VARCHAR(200) DEFAULT NULL,
    domicilio_fiscal VARCHAR(300) DEFAULT NULL,
    telefono         VARCHAR(30)  DEFAULT NULL,
    email            VARCHAR(120) DEFAULT NULL,
    web              VARCHAR(200) DEFAULT NULL,
    sector           VARCHAR(100) DEFAULT NULL,
    num_empleados    INT UNSIGNED DEFAULT NULL,
    persona_contacto VARCHAR(150) DEFAULT NULL,
    estado           ENUM('activa','en_liquidacion','inactiva') NOT NULL DEFAULT 'activa',
    cliente_id       INT UNSIGNED DEFAULT NULL,
    created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    INDEX idx_col_emp_nombre (nombre),
    INDEX idx_col_emp_cliente (cliente_id),
    CONSTRAINT fk_col_emp_cliente FOREIGN KEY (cliente_id) REFERENCES clients(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS col_colaboradores (
    id                 INT UNSIGNED NOT NULL AUTO_INCREMENT,
    nombre             VARCHAR(100) NOT NULL,
    apellidos          VARCHAR(150) DEFAULT NULL,
    dni_nie            VARCHAR(20)  DEFAULT NULL,
    fecha_nacimiento   DATE         DEFAULT NULL,
    nacionalidad       VARCHAR(60)  DEFAULT NULL,
    direccion          VARCHAR(300) DEFAULT NULL,
    telefono           VARCHAR(30)  NOT NULL,
    email_personal     VARCHAR(120) NOT NULL,
    email_corporativo  VARCHAR(120) DEFAULT NULL,
    foto_url           VARCHAR(500) DEFAULT NULL,
    cargo              VARCHAR(150) NOT NULL,
    departamento       VARCHAR(100) DEFAULT NULL,
    especializacion    TEXT         DEFAULT NULL,
    codigo_interno     VARCHAR(50)  DEFAULT NULL,
    tipo               VARCHAR(100) NOT NULL DEFAULT 'empleado',
    zona_geografica    VARCHAR(100) DEFAULT NULL,
    fecha_alta         DATE         NOT NULL,
    estado             VARCHAR(100) NOT NULL DEFAULT 'activo',
    empresa_id         INT UNSIGNED DEFAULT NULL,
    created_at         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    created_by_user_id INT UNSIGNED DEFAULT NULL,
    PRIMARY KEY (id),
    INDEX idx_col_nombre  (nombre),
    INDEX idx_col_tipo    (tipo),
    INDEX idx_col_estado  (estado),
    INDEX idx_col_empresa (empresa_id),
    CONSTRAINT fk_col_empresa FOREIGN KEY (empresa_id) REFERENCES col_empresas(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS col_rol_funciones (
    id                   INT UNSIGNED NOT NULL AUTO_INCREMENT,
    colaborador_id       INT UNSIGNED NOT NULL,
    categoria            ENUM('comercial','marketing','desarrollo','administracion','soporte','consultoria','operaciones','logistica') DEFAULT NULL,
    rol_proyecto         VARCHAR(200) DEFAULT NULL,
    nivel_acceso_crm     ENUM('sin_acceso','lectura','escritura','administrador') NOT NULL DEFAULT 'sin_acceso',
    manager_id           INT UNSIGNED DEFAULT NULL,
    comision_tarifa      DECIMAL(10,2) DEFAULT NULL,
    tipo_tarifa          ENUM('fijo','por_hora','por_proyecto','comision') DEFAULT NULL,
    especializacion_tags TEXT DEFAULT NULL,
    prioridad            ENUM('alta','media','baja') NOT NULL DEFAULT 'media',
    updated_at           DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_col_rol (colaborador_id),
    CONSTRAINT fk_col_rol_col FOREIGN KEY (colaborador_id) REFERENCES col_colaboradores(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS col_contratos (
    id                 INT UNSIGNED NOT NULL AUTO_INCREMENT,
    colaborador_id     INT UNSIGNED NOT NULL,
    tipo               ENUM('laboral','mercantil','nda','colaboracion','autonomo') NOT NULL,
    fecha_inicio       DATE NOT NULL,
    fecha_fin          DATE DEFAULT NULL,
    estado             ENUM('activo','vencido','pendiente_firma','terminado') NOT NULL DEFAULT 'pendiente_firma',
    archivo_url        VARCHAR(500) DEFAULT NULL,
    notas              TEXT DEFAULT NULL,
    created_at         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    created_by_user_id INT UNSIGNED DEFAULT NULL,
    PRIMARY KEY (id),
    INDEX idx_col_cont_col    (colaborador_id),
    INDEX idx_col_cont_estado (estado),
    INDEX idx_col_cont_fin    (fecha_fin),
    CONSTRAINT fk_col_cont_col FOREIGN KEY (colaborador_id) REFERENCES col_colaboradores(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS col_evaluaciones (
    id                INT UNSIGNED NOT NULL AUTO_INCREMENT,
    colaborador_id    INT UNSIGNED NOT NULL,
    rating            TINYINT UNSIGNED NOT NULL DEFAULT 3,
    periodo           ENUM('trimestral','anual','puntual') NOT NULL DEFAULT 'trimestral',
    comentarios       TEXT DEFAULT NULL,
    evaluador_user_id INT UNSIGNED DEFAULT NULL,
    created_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    INDEX idx_col_eval_col (colaborador_id),
    CONSTRAINT fk_col_eval_col FOREIGN KEY (colaborador_id) REFERENCES col_colaboradores(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS col_hitos (
    id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
    colaborador_id INT UNSIGNED NOT NULL,
    descripcion    TEXT NOT NULL,
    fecha          DATE NOT NULL,
    created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    INDEX idx_col_hitos_col (colaborador_id),
    CONSTRAINT fk_col_hitos_col FOREIGN KEY (colaborador_id) REFERENCES col_colaboradores(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS col_incidencias (
    id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
    colaborador_id INT UNSIGNED NOT NULL,
    descripcion    TEXT NOT NULL,
    fecha          DATE NOT NULL,
    estado         ENUM('abierta','cerrada') NOT NULL DEFAULT 'abierta',
    created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    INDEX idx_col_inc_col (colaborador_id),
    CONSTRAINT fk_col_inc_col FOREIGN KEY (colaborador_id) REFERENCES col_colaboradores(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS col_pagos (
    id                 INT UNSIGNED NOT NULL AUTO_INCREMENT,
    colaborador_id     INT UNSIGNED NOT NULL,
    concepto           VARCHAR(200) NOT NULL,
    importe            DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    fecha_pago         DATE NOT NULL,
    estado             ENUM('pendiente','pagado','vencido') NOT NULL DEFAULT 'pendiente',
    created_at         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    created_by_user_id INT UNSIGNED DEFAULT NULL,
    PRIMARY KEY (id),
    INDEX idx_col_pago_col (colaborador_id),
    CONSTRAINT fk_col_pago_col FOREIGN KEY (colaborador_id) REFERENCES col_colaboradores(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS col_facturas (
    id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
    colaborador_id INT UNSIGNED NOT NULL,
    num_factura    VARCHAR(60) NOT NULL,
    fecha          DATE NOT NULL,
    importe        DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    estado         ENUM('pendiente','pagada','vencida') NOT NULL DEFAULT 'pendiente',
    archivo_url    VARCHAR(500) DEFAULT NULL,
    created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    INDEX idx_col_fac_col (colaborador_id),
    CONSTRAINT fk_col_fac_col FOREIGN KEY (colaborador_id) REFERENCES col_colaboradores(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS col_clientes_rel (
    id                INT UNSIGNED NOT NULL AUTO_INCREMENT,
    colaborador_id    INT UNSIGNED NOT NULL,
    cliente_id        INT UNSIGNED NOT NULL,
    tipo_relacion     ENUM('gestor','proveedor_servicio','comercial_asignado','consultor') NOT NULL DEFAULT 'comercial_asignado',
    fecha_vinculacion DATE NOT NULL,
    estado            ENUM('activo','en_espera','en_negociacion','finalizado') NOT NULL DEFAULT 'activo',
    created_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_col_rel (colaborador_id, cliente_id),
    INDEX idx_col_rel_cliente (cliente_id),
    CONSTRAINT fk_col_rel_col FOREIGN KEY (colaborador_id) REFERENCES col_colaboradores(id) ON DELETE CASCADE,
    CONSTRAINT fk_col_rel_cliente FOREIGN KEY (cliente_id) REFERENCES clients(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ─── Mejora 1: Tipos y estados dinámicos ──────────────────────────────────────
-- ─── Mejora 4: Secciones de la ficha (visibilidad + secciones personalizadas) ─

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

-- ─── Mejora 3: Configuración de secciones y campos personalizados ─────────────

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
