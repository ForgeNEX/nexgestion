-- FLOTA · Compraventa de vehículos — esquema SQLite (preview y core SQLite)
-- Regla: sin DEFAULT de fecha en SQL (portabilidad MySQL); los timestamps los
-- rellena PHP. Datos maestros (estados de ciclo de vida, fuentes) van aquí
-- como INSERT OR IGNORE para que un install real quede usable.

CREATE TABLE IF NOT EXISTS fl_estados (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    clave VARCHAR(60) NOT NULL UNIQUE,
    nombre VARCHAR(120) NOT NULL,
    color VARCHAR(30) NOT NULL DEFAULT 'slate',
    orden INTEGER NOT NULL DEFAULT 0,
    es_sistema INTEGER NOT NULL DEFAULT 0,
    activo INTEGER NOT NULL DEFAULT 1
);

CREATE TABLE IF NOT EXISTS fl_fuentes (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    nombre VARCHAR(190) NOT NULL UNIQUE,
    veces_usada INTEGER NOT NULL DEFAULT 0,
    created_at TEXT
);

CREATE TABLE IF NOT EXISTS fl_vehiculos (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    matricula VARCHAR(20) NOT NULL UNIQUE,
    vin VARCHAR(40),
    marca VARCHAR(80) NOT NULL,
    modelo VARCHAR(120) NOT NULL,
    version VARCHAR(160),
    anio INTEGER NOT NULL,
    km INTEGER NOT NULL DEFAULT 0,
    combustible VARCHAR(20) NOT NULL DEFAULT 'gasolina',
    cambio VARCHAR(20) NOT NULL DEFAULT 'manual',
    color VARCHAR(60),
    puertas INTEGER,
    potencia_cv INTEGER,
    precio_compra REAL NOT NULL DEFAULT 0,
    precio_venta REAL NOT NULL DEFAULT 0,
    notas TEXT,
    estado_id INTEGER NOT NULL,
    ubicacion_zona VARCHAR(120),
    ubicacion_posicion VARCHAR(160),
    fuente_id INTEGER,
    origen_cliente_id INTEGER,
    origen_texto VARCHAR(190),
    fecha_adquisicion TEXT,
    comercial_id INTEGER,
    comision_pct REAL,
    cliente_id INTEGER,
    operacion_id INTEGER,
    fecha_alta TEXT NOT NULL,
    fecha_venta TEXT,
    fecha_matriculacion TEXT,
    cilindrada INTEGER,
    etiqueta_dgt VARCHAR(20),
    itv_vigente INTEGER NOT NULL DEFAULT 0,
    itv_caducidad TEXT,
    num_propietarios INTEGER,
    uso_anterior VARCHAR(30),
    tiene_cargas INTEGER NOT NULL DEFAULT 0,
    cargas_importe REAL,
    cargas_entidad VARCHAR(190),
    embargos INTEGER NOT NULL DEFAULT 0,
    impuesto_al_dia INTEGER NOT NULL DEFAULT 0,
    siniestros INTEGER NOT NULL DEFAULT 0,
    siniestros_desc TEXT,
    num_llaves VARCHAR(10),
    mando_adicional INTEGER NOT NULL DEFAULT 0,
    manuales INTEGER NOT NULL DEFAULT 0,
    rueda_repuesto VARCHAR(20),
    gato_herramientas INTEGER NOT NULL DEFAULT 0,
    alfombrillas INTEGER NOT NULL DEFAULT 0,
    chaleco_triangulos INTEGER NOT NULL DEFAULT 0,
    extras TEXT,
    estado_carroceria VARCHAR(20),
    danos_desc TEXT,
    estado_pintura VARCHAR(20),
    estado_tapiceria VARCHAR(20),
    estado_neumaticos VARCHAR(20),
    correa_cambiada INTEGER NOT NULL DEFAULT 0,
    correa_km INTEGER,
    testigos INTEGER NOT NULL DEFAULT 0,
    testigos_desc TEXT,
    arranca_ok INTEGER NOT NULL DEFAULT 1,
    averias TEXT,
    obs_mecanicas TEXT,
    captacion_id INTEGER,
    deleted_at TEXT,
    created_at TEXT,
    updated_at TEXT,
    created_by VARCHAR(120)
);
CREATE INDEX IF NOT EXISTS idx_fl_veh_captacion ON fl_vehiculos (captacion_id);
CREATE INDEX IF NOT EXISTS idx_fl_veh_estado  ON fl_vehiculos (estado_id);
CREATE INDEX IF NOT EXISTS idx_fl_veh_marca   ON fl_vehiculos (marca);
CREATE INDEX IF NOT EXISTS idx_fl_veh_deleted ON fl_vehiculos (deleted_at);
CREATE INDEX IF NOT EXISTS idx_fl_veh_cliente ON fl_vehiculos (cliente_id);

CREATE TABLE IF NOT EXISTS fl_fotos (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    vehiculo_id INTEGER NOT NULL,
    filename VARCHAR(255) NOT NULL,
    path VARCHAR(255) NOT NULL,
    es_principal INTEGER NOT NULL DEFAULT 0,
    orden INTEGER NOT NULL DEFAULT 0,
    size INTEGER NOT NULL DEFAULT 0,
    mime VARCHAR(80) NOT NULL DEFAULT 'image/jpeg',
    created_at TEXT,
    created_by VARCHAR(120)
);
CREATE INDEX IF NOT EXISTS idx_fl_fotos_veh ON fl_fotos (vehiculo_id);

CREATE TABLE IF NOT EXISTS fl_documentos (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    vehiculo_id INTEGER NOT NULL,
    tipo VARCHAR(40) NOT NULL DEFAULT 'otro',
    filename VARCHAR(255) NOT NULL,
    path VARCHAR(255) NOT NULL,
    size INTEGER NOT NULL DEFAULT 0,
    mime VARCHAR(120) NOT NULL DEFAULT 'application/octet-stream',
    created_at TEXT,
    created_by VARCHAR(120),
    media_id INTEGER
);
CREATE INDEX IF NOT EXISTS idx_fl_docs_veh ON fl_documentos (vehiculo_id);

-- Idempotencia de import_commit: ver comentario en install.mysql.sql.
CREATE TABLE IF NOT EXISTS fl_import_batches (
    token VARCHAR(64) PRIMARY KEY,
    resultado TEXT NOT NULL,
    created_at TEXT
);

CREATE TABLE IF NOT EXISTS fl_operaciones (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    vehiculo_id INTEGER NOT NULL,
    cliente_id INTEGER NOT NULL,
    tipo VARCHAR(20) NOT NULL DEFAULT 'reserva',
    estado VARCHAR(20) NOT NULL DEFAULT 'activa',
    importe_senal REAL,
    precio_final REAL,
    fecha TEXT NOT NULL,
    notas TEXT,
    motivo_cancelacion TEXT,
    created_at TEXT,
    created_by VARCHAR(120),
    cancelada_at TEXT,
    convertida_at TEXT
);
CREATE INDEX IF NOT EXISTS idx_fl_ops_veh ON fl_operaciones (vehiculo_id);
CREATE INDEX IF NOT EXISTS idx_fl_ops_cli ON fl_operaciones (cliente_id);

CREATE TABLE IF NOT EXISTS fl_historial (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    vehiculo_id INTEGER NOT NULL,
    tipo VARCHAR(20) NOT NULL DEFAULT 'campo',
    campo VARCHAR(120) NOT NULL,
    valor_anterior TEXT,
    valor_nuevo TEXT,
    usuario VARCHAR(120),
    created_at TEXT
);
CREATE INDEX IF NOT EXISTS idx_fl_hist_veh ON fl_historial (vehiculo_id);

CREATE TABLE IF NOT EXISTS fl_settings (
    clave VARCHAR(120) NOT NULL PRIMARY KEY,
    valor TEXT,
    updated_at TEXT
);

-- ── Datos maestros: estados del ciclo de vida (claves de sistema fijas) ─────
INSERT OR IGNORE INTO fl_estados (clave, nombre, color, orden, es_sistema, activo) VALUES
    ('transito',    'En tránsito',    'amber',   10, 1, 1),
    ('preparacion', 'En preparación', 'sky',     20, 1, 1),
    ('disponible',  'Disponible',     'emerald', 30, 1, 1),
    ('reservado',   'Reservado',      'violet',  40, 1, 1),
    ('vendido',     'Vendido',        'blue',    50, 1, 1),
    ('baja',        'De baja',        'slate',   60, 1, 1);

-- ── Datos maestros: fuentes de adquisición iniciales (lista viva) ───────────
INSERT OR IGNORE INTO fl_fuentes (nombre, veces_usada, created_at) VALUES
    ('Compra a particular', 0, NULL),
    ('Vehículo a cambio',   0, NULL),
    ('Compra a mayorista',  0, NULL),
    ('Subasta',             0, NULL);
