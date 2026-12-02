-- Módulo: Colaboradores v1.1.0 — SQLite

CREATE TABLE IF NOT EXISTS col_empresas (
    id               INTEGER PRIMARY KEY AUTOINCREMENT,
    nombre           TEXT NOT NULL,
    cif              TEXT DEFAULT NULL,
    razon_social     TEXT DEFAULT NULL,
    domicilio_fiscal TEXT DEFAULT NULL,
    telefono         TEXT DEFAULT NULL,
    email            TEXT DEFAULT NULL,
    web              TEXT DEFAULT NULL,
    sector           TEXT DEFAULT NULL,
    num_empleados    INTEGER DEFAULT NULL,
    persona_contacto TEXT DEFAULT NULL,
    estado           TEXT NOT NULL DEFAULT 'activa' CHECK (estado IN ('activa','en_liquidacion','inactiva')),
    cliente_id       INTEGER DEFAULT NULL REFERENCES clients(id) ON DELETE SET NULL,
    created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_col_emp_nombre ON col_empresas(nombre);

CREATE TABLE IF NOT EXISTS col_colaboradores (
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
CREATE INDEX IF NOT EXISTS idx_col_nombre  ON col_colaboradores(nombre);
CREATE INDEX IF NOT EXISTS idx_col_tipo    ON col_colaboradores(tipo);
CREATE INDEX IF NOT EXISTS idx_col_estado  ON col_colaboradores(estado);
CREATE INDEX IF NOT EXISTS idx_col_empresa ON col_colaboradores(empresa_id);

CREATE TABLE IF NOT EXISTS col_rol_funciones (
    id                   INTEGER PRIMARY KEY AUTOINCREMENT,
    colaborador_id       INTEGER NOT NULL UNIQUE REFERENCES col_colaboradores(id) ON DELETE CASCADE,
    categoria            TEXT DEFAULT NULL CHECK (categoria IS NULL OR categoria IN ('comercial','marketing','desarrollo','administracion','soporte','consultoria','operaciones','logistica')),
    rol_proyecto         TEXT DEFAULT NULL,
    nivel_acceso_crm     TEXT NOT NULL DEFAULT 'sin_acceso' CHECK (nivel_acceso_crm IN ('sin_acceso','lectura','escritura','administrador')),
    manager_id           INTEGER DEFAULT NULL,
    comision_tarifa      REAL DEFAULT NULL,
    tipo_tarifa          TEXT DEFAULT NULL CHECK (tipo_tarifa IS NULL OR tipo_tarifa IN ('fijo','por_hora','por_proyecto','comision')),
    especializacion_tags TEXT DEFAULT NULL,
    prioridad            TEXT NOT NULL DEFAULT 'media' CHECK (prioridad IN ('alta','media','baja')),
    updated_at           DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS col_contratos (
    id                 INTEGER PRIMARY KEY AUTOINCREMENT,
    colaborador_id     INTEGER NOT NULL REFERENCES col_colaboradores(id) ON DELETE CASCADE,
    tipo               TEXT NOT NULL CHECK (tipo IN ('laboral','mercantil','nda','colaboracion','autonomo')),
    fecha_inicio       TEXT NOT NULL,
    fecha_fin          TEXT DEFAULT NULL,
    estado             TEXT NOT NULL DEFAULT 'pendiente_firma' CHECK (estado IN ('activo','vencido','pendiente_firma','terminado')),
    archivo_url        TEXT DEFAULT NULL,
    notas              TEXT DEFAULT NULL,
    created_at         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    created_by_user_id INTEGER DEFAULT NULL
);
CREATE INDEX IF NOT EXISTS idx_col_cont_col    ON col_contratos(colaborador_id);
CREATE INDEX IF NOT EXISTS idx_col_cont_estado ON col_contratos(estado);
CREATE INDEX IF NOT EXISTS idx_col_cont_fin    ON col_contratos(fecha_fin);

CREATE TABLE IF NOT EXISTS col_evaluaciones (
    id                INTEGER PRIMARY KEY AUTOINCREMENT,
    colaborador_id    INTEGER NOT NULL REFERENCES col_colaboradores(id) ON DELETE CASCADE,
    rating            INTEGER NOT NULL DEFAULT 3,
    periodo           TEXT NOT NULL DEFAULT 'trimestral' CHECK (periodo IN ('trimestral','anual','puntual')),
    comentarios       TEXT DEFAULT NULL,
    evaluador_user_id INTEGER DEFAULT NULL,
    created_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_col_eval_col ON col_evaluaciones(colaborador_id);

CREATE TABLE IF NOT EXISTS col_hitos (
    id             INTEGER PRIMARY KEY AUTOINCREMENT,
    colaborador_id INTEGER NOT NULL REFERENCES col_colaboradores(id) ON DELETE CASCADE,
    descripcion    TEXT NOT NULL,
    fecha          TEXT NOT NULL,
    created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_col_hitos_col ON col_hitos(colaborador_id);

CREATE TABLE IF NOT EXISTS col_incidencias (
    id             INTEGER PRIMARY KEY AUTOINCREMENT,
    colaborador_id INTEGER NOT NULL REFERENCES col_colaboradores(id) ON DELETE CASCADE,
    descripcion    TEXT NOT NULL,
    fecha          TEXT NOT NULL,
    estado         TEXT NOT NULL DEFAULT 'abierta' CHECK (estado IN ('abierta','cerrada')),
    created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_col_inc_col ON col_incidencias(colaborador_id);

CREATE TABLE IF NOT EXISTS col_pagos (
    id                 INTEGER PRIMARY KEY AUTOINCREMENT,
    colaborador_id     INTEGER NOT NULL REFERENCES col_colaboradores(id) ON DELETE CASCADE,
    concepto           TEXT NOT NULL,
    importe            REAL NOT NULL DEFAULT 0.00,
    fecha_pago         TEXT NOT NULL,
    estado             TEXT NOT NULL DEFAULT 'pendiente' CHECK (estado IN ('pendiente','pagado','vencido')),
    created_at         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    created_by_user_id INTEGER DEFAULT NULL
);
CREATE INDEX IF NOT EXISTS idx_col_pago_col ON col_pagos(colaborador_id);

CREATE TABLE IF NOT EXISTS col_facturas (
    id             INTEGER PRIMARY KEY AUTOINCREMENT,
    colaborador_id INTEGER NOT NULL REFERENCES col_colaboradores(id) ON DELETE CASCADE,
    num_factura    TEXT NOT NULL,
    fecha          TEXT NOT NULL,
    importe        REAL NOT NULL DEFAULT 0.00,
    estado         TEXT NOT NULL DEFAULT 'pendiente' CHECK (estado IN ('pendiente','pagada','vencida')),
    archivo_url    TEXT DEFAULT NULL,
    created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_col_fac_col ON col_facturas(colaborador_id);

CREATE TABLE IF NOT EXISTS col_clientes_rel (
    id                INTEGER PRIMARY KEY AUTOINCREMENT,
    colaborador_id    INTEGER NOT NULL REFERENCES col_colaboradores(id) ON DELETE CASCADE,
    cliente_id        INTEGER NOT NULL REFERENCES clients(id) ON DELETE CASCADE,
    tipo_relacion     TEXT NOT NULL DEFAULT 'comercial_asignado' CHECK (tipo_relacion IN ('gestor','proveedor_servicio','comercial_asignado','consultor')),
    fecha_vinculacion TEXT NOT NULL,
    estado            TEXT NOT NULL DEFAULT 'activo' CHECK (estado IN ('activo','en_espera','en_negociacion','finalizado')),
    created_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE (colaborador_id, cliente_id)
);
CREATE INDEX IF NOT EXISTS idx_col_rel_cliente ON col_clientes_rel(cliente_id);

-- ─── Mejora 4: Secciones de la ficha ──────────────────────────────────────────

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

-- ─── Mejora 1: Tipos y estados dinámicos ──────────────────────────────────────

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

-- ─── Mejora 3: Configuración de secciones y campos personalizados ─────────────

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
