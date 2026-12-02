-- ============================================================
-- Módulo: broker_hipotecario — Install SQLite (idempotente)
-- ============================================================

CREATE TABLE IF NOT EXISTS broker_bancos (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    nombre TEXT NOT NULL,
    logo_url TEXT NULL,
    activo INTEGER NOT NULL DEFAULT 1,
    creado_en TEXT NOT NULL DEFAULT (datetime('now'))
);

CREATE TABLE IF NOT EXISTS broker_notarias (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    nombre TEXT NOT NULL,
    direccion TEXT NULL,
    localidad TEXT NULL,
    telefono TEXT NULL,
    email TEXT NULL,
    notas TEXT NULL,
    creado_en TEXT NOT NULL DEFAULT (datetime('now'))
);

CREATE TABLE IF NOT EXISTS broker_gastos_predefinidos (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    nombre TEXT NOT NULL,
    tipo TEXT NOT NULL DEFAULT 'fijo',
    valor REAL NOT NULL DEFAULT 0,
    base TEXT NOT NULL DEFAULT 'escrituracion',
    descripcion TEXT NULL,
    activo INTEGER NOT NULL DEFAULT 1,
    orden INTEGER NOT NULL DEFAULT 100,
    creado_en TEXT NOT NULL DEFAULT (datetime('now'))
);

CREATE TABLE IF NOT EXISTS broker_colaboradores (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    prospect_id INTEGER NULL REFERENCES prospects(id) ON DELETE SET NULL,
    nombre TEXT NOT NULL,
    empresa TEXT NULL,
    telefono TEXT NULL,
    email TEXT NULL,
    tipo TEXT NOT NULL DEFAULT 'otro',
    comision_porcentaje REAL NULL,
    comision_fija REAL NULL,
    activo INTEGER NOT NULL DEFAULT 1,
    notas TEXT NULL,
    creado_en TEXT NOT NULL DEFAULT (datetime('now'))
);

CREATE TABLE IF NOT EXISTS broker_inmuebles (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    referencia TEXT NULL,
    direccion TEXT NULL,
    localidad TEXT NULL,
    descripcion TEXT NULL,
    precio REAL NULL,
    colaborador_id INTEGER NULL REFERENCES broker_colaboradores(id) ON DELETE SET NULL,
    estado TEXT NOT NULL DEFAULT 'disponible',
    notas TEXT NULL,
    creado_por INTEGER NULL REFERENCES users(id) ON DELETE SET NULL,
    creado_en TEXT NOT NULL DEFAULT (datetime('now'))
);

CREATE TABLE IF NOT EXISTS broker_simulaciones (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    codigo TEXT NOT NULL,
    titulo TEXT NULL,
    precio_inmueble REAL NOT NULL DEFAULT 0,
    hipoteca REAL NOT NULL DEFAULT 0,
    plazo_anios INTEGER NOT NULL DEFAULT 30,
    tin REAL NOT NULL DEFAULT 0,
    tae REAL NULL,
    cuota_mensual REAL NOT NULL DEFAULT 0,
    ltv REAL NULL,
    dti REAL NULL,
    gastos_json TEXT NULL,
    datos_json TEXT NULL,
    inmueble_id INTEGER NULL REFERENCES broker_inmuebles(id) ON DELETE SET NULL,
    notaria_id INTEGER NULL REFERENCES broker_notarias(id) ON DELETE SET NULL,
    precio_escrituracion REAL NULL,
    expediente_id INTEGER NULL,
    estado TEXT NOT NULL DEFAULT 'borrador',
    creado_por INTEGER NULL REFERENCES users(id) ON DELETE SET NULL,
    creado_en TEXT NOT NULL DEFAULT (datetime('now')),
    actualizado_en TEXT NOT NULL DEFAULT (datetime('now'))
);

CREATE TABLE IF NOT EXISTS broker_simulacion_clientes (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    simulacion_id INTEGER NOT NULL REFERENCES broker_simulaciones(id) ON DELETE CASCADE,
    client_id INTEGER NOT NULL REFERENCES clients(id) ON DELETE CASCADE,
    es_titular INTEGER NOT NULL DEFAULT 1
);

CREATE TABLE IF NOT EXISTS broker_expedientes (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    codigo TEXT NOT NULL,
    client_id INTEGER NOT NULL REFERENCES clients(id) ON DELETE CASCADE,
    banco_id INTEGER NULL REFERENCES broker_bancos(id) ON DELETE SET NULL,
    notaria_id INTEGER NULL REFERENCES broker_notarias(id) ON DELETE SET NULL,
    colaborador_id INTEGER NULL REFERENCES broker_colaboradores(id) ON DELETE SET NULL,
    simulacion_id INTEGER NULL REFERENCES broker_simulaciones(id) ON DELETE SET NULL,
    inmueble_id INTEGER NULL REFERENCES broker_inmuebles(id) ON DELETE SET NULL,
    precio_compraventa REAL NULL,
    hipoteca_solicitada REAL NULL,
    plazo_anios INTEGER NULL,
    estado TEXT NOT NULL DEFAULT 'nuevo',
    honorarios_fijos REAL NULL,
    honorarios_porcentaje REAL NULL,
    cesion_honorarios REAL NULL,
    notas TEXT NULL,
    creado_por INTEGER NULL REFERENCES users(id) ON DELETE SET NULL,
    creado_en TEXT NOT NULL DEFAULT (datetime('now')),
    actualizado_en TEXT NOT NULL DEFAULT (datetime('now'))
);

CREATE TABLE IF NOT EXISTS broker_ofertas_bancarias (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    expediente_id INTEGER NOT NULL REFERENCES broker_expedientes(id) ON DELETE CASCADE,
    banco_id INTEGER NOT NULL REFERENCES broker_bancos(id) ON DELETE CASCADE,
    tin REAL NOT NULL DEFAULT 0,
    tae REAL NULL,
    cuota REAL NOT NULL DEFAULT 0,
    plazo_anios INTEGER NOT NULL DEFAULT 30,
    vinculaciones TEXT NULL,
    notas TEXT NULL,
    estado TEXT NOT NULL DEFAULT 'pendiente',
    creado_en TEXT NOT NULL DEFAULT (datetime('now'))
);

CREATE TABLE IF NOT EXISTS broker_hitos_expediente (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    expediente_id INTEGER NOT NULL REFERENCES broker_expedientes(id) ON DELETE CASCADE,
    tipo TEXT NOT NULL,
    fecha TEXT NULL,
    completado INTEGER NOT NULL DEFAULT 0,
    notas TEXT NULL,
    creado_en TEXT NOT NULL DEFAULT (datetime('now'))
);

CREATE TABLE IF NOT EXISTS broker_documentos (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    expediente_id INTEGER NOT NULL REFERENCES broker_expedientes(id) ON DELETE CASCADE,
    nombre TEXT NOT NULL,
    tipo TEXT NULL,
    archivo_path TEXT NULL,
    estado TEXT NOT NULL DEFAULT 'pendiente',
    notas TEXT NULL,
    subido_por INTEGER NULL REFERENCES users(id) ON DELETE SET NULL,
    creado_en TEXT NOT NULL DEFAULT (datetime('now'))
);

CREATE TABLE IF NOT EXISTS broker_notas_expediente (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    expediente_id INTEGER NOT NULL REFERENCES broker_expedientes(id) ON DELETE CASCADE,
    contenido TEXT NOT NULL,
    user_id INTEGER NULL REFERENCES users(id) ON DELETE SET NULL,
    creado_en TEXT NOT NULL DEFAULT (datetime('now'))
);

CREATE TABLE IF NOT EXISTS broker_tareas_expediente (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    expediente_id INTEGER NOT NULL REFERENCES broker_expedientes(id) ON DELETE CASCADE,
    titulo TEXT NOT NULL,
    completada INTEGER NOT NULL DEFAULT 0,
    user_id INTEGER NULL REFERENCES users(id) ON DELETE SET NULL,
    creado_en TEXT NOT NULL DEFAULT (datetime('now'))
);

CREATE TABLE IF NOT EXISTS broker_ingresos (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    client_id INTEGER NOT NULL REFERENCES clients(id) ON DELETE CASCADE,
    tipo TEXT NOT NULL DEFAULT 'nomina',
    descripcion TEXT NULL,
    importe REAL NOT NULL DEFAULT 0,
    periodicidad TEXT NOT NULL DEFAULT 'mensual',
    prorrateo_mensual REAL NOT NULL DEFAULT 0,
    creado_en TEXT NOT NULL DEFAULT (datetime('now'))
);

CREATE TABLE IF NOT EXISTS broker_deudas (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    client_id INTEGER NOT NULL REFERENCES clients(id) ON DELETE CASCADE,
    tipo TEXT NOT NULL DEFAULT 'prestamo',
    descripcion TEXT NULL,
    cuota_mensual REAL NOT NULL DEFAULT 0,
    saldo_pendiente REAL NULL,
    acreedor TEXT NULL,
    creado_en TEXT NOT NULL DEFAULT (datetime('now'))
);
