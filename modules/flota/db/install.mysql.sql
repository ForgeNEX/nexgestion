-- FLOTA · Compraventa de vehículos — esquema MySQL (producción)
-- Reglas MySQL aplicadas: nada de TEXT con DEFAULT ni TEXT en claves/UNIQUE
-- (VARCHAR con longitud); fechas como DATE/DATETIME sin default (las rellena PHP).

CREATE TABLE IF NOT EXISTS fl_estados (
    id INT AUTO_INCREMENT PRIMARY KEY,
    clave VARCHAR(60) NOT NULL UNIQUE,
    nombre VARCHAR(120) NOT NULL,
    color VARCHAR(30) NOT NULL DEFAULT 'slate',
    orden INT NOT NULL DEFAULT 0,
    es_sistema TINYINT(1) NOT NULL DEFAULT 0,
    activo TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS fl_fuentes (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(190) NOT NULL UNIQUE,
    veces_usada INT NOT NULL DEFAULT 0,
    created_at DATETIME NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS fl_vehiculos (
    id INT AUTO_INCREMENT PRIMARY KEY,
    matricula VARCHAR(20) NOT NULL UNIQUE,
    vin VARCHAR(40) NULL,
    marca VARCHAR(80) NOT NULL,
    modelo VARCHAR(120) NOT NULL,
    version VARCHAR(160) NULL,
    anio INT NOT NULL,
    km INT NOT NULL DEFAULT 0,
    combustible VARCHAR(20) NOT NULL DEFAULT 'gasolina',
    cambio VARCHAR(20) NOT NULL DEFAULT 'manual',
    color VARCHAR(60) NULL,
    puertas INT NULL,
    potencia_cv INT NULL,
    precio_compra DECIMAL(12,2) NOT NULL DEFAULT 0,
    precio_venta DECIMAL(12,2) NOT NULL DEFAULT 0,
    notas TEXT NULL,
    estado_id INT NOT NULL,
    ubicacion_zona VARCHAR(120) NULL,
    ubicacion_posicion VARCHAR(160) NULL,
    fuente_id INT NULL,
    origen_cliente_id INT NULL,
    origen_texto VARCHAR(190) NULL,
    fecha_adquisicion DATE NULL,
    comercial_id INT NULL,
    comision_pct DECIMAL(5,2) NULL,
    cliente_id INT NULL,
    operacion_id INT NULL,
    fecha_alta DATE NOT NULL,
    fecha_venta DATE NULL,
    -- ── Datos que llegan 1:1 desde Captación de vehículos (cv_captaciones) ──
    -- Mismos nombres y semántica que en cv_captaciones para que el volcado a
    -- inventario sea campo a campo y sin traducción (los desplegables usan las
    -- MISMAS claves: etiqueta_dgt, uso_anterior, num_llaves, rueda_repuesto,
    -- estado_general, estado_pintura, estado_neumaticos).
    fecha_matriculacion DATE NULL,
    cilindrada INT NULL,
    etiqueta_dgt VARCHAR(20) NULL,
    -- Situación legal y administrativa
    itv_vigente TINYINT(1) NOT NULL DEFAULT 0,
    itv_caducidad DATE NULL,
    num_propietarios INT NULL,
    uso_anterior VARCHAR(30) NULL,
    tiene_cargas TINYINT(1) NOT NULL DEFAULT 0,
    cargas_importe DECIMAL(12,2) NULL,
    cargas_entidad VARCHAR(190) NULL,
    embargos TINYINT(1) NOT NULL DEFAULT 0,
    impuesto_al_dia TINYINT(1) NOT NULL DEFAULT 0,
    siniestros TINYINT(1) NOT NULL DEFAULT 0,
    siniestros_desc TEXT NULL,
    -- Equipamiento y llaves
    num_llaves VARCHAR(10) NULL,
    mando_adicional TINYINT(1) NOT NULL DEFAULT 0,
    manuales TINYINT(1) NOT NULL DEFAULT 0,
    rueda_repuesto VARCHAR(20) NULL,
    gato_herramientas TINYINT(1) NOT NULL DEFAULT 0,
    alfombrillas TINYINT(1) NOT NULL DEFAULT 0,
    chaleco_triangulos TINYINT(1) NOT NULL DEFAULT 0,
    extras TEXT NULL,
    -- Estado físico y mecánico
    estado_carroceria VARCHAR(20) NULL,
    danos_desc TEXT NULL,
    estado_pintura VARCHAR(20) NULL,
    estado_tapiceria VARCHAR(20) NULL,
    estado_neumaticos VARCHAR(20) NULL,
    correa_cambiada TINYINT(1) NOT NULL DEFAULT 0,
    correa_km INT NULL,
    testigos TINYINT(1) NOT NULL DEFAULT 0,
    testigos_desc TEXT NULL,
    arranca_ok TINYINT(1) NOT NULL DEFAULT 1,
    averias TEXT NULL,
    obs_mecanicas TEXT NULL,
    -- Enlace inverso a la captación de origen (cv_captaciones.id)
    captacion_id INT NULL,
    deleted_at DATETIME NULL,
    created_at DATETIME NULL,
    updated_at DATETIME NULL,
    created_by VARCHAR(120) NULL,
    KEY idx_fl_veh_estado (estado_id),
    KEY idx_fl_veh_marca (marca),
    KEY idx_fl_veh_deleted (deleted_at),
    KEY idx_fl_veh_cliente (cliente_id),
    KEY idx_fl_veh_captacion (captacion_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS fl_fotos (
    id INT AUTO_INCREMENT PRIMARY KEY,
    vehiculo_id INT NOT NULL,
    filename VARCHAR(255) NOT NULL,
    path VARCHAR(255) NOT NULL,
    es_principal TINYINT(1) NOT NULL DEFAULT 0,
    orden INT NOT NULL DEFAULT 0,
    size INT NOT NULL DEFAULT 0,
    mime VARCHAR(80) NOT NULL DEFAULT 'image/jpeg',
    created_at DATETIME NULL,
    created_by VARCHAR(120) NULL,
    KEY idx_fl_fotos_veh (vehiculo_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS fl_documentos (
    id INT AUTO_INCREMENT PRIMARY KEY,
    vehiculo_id INT NOT NULL,
    tipo VARCHAR(40) NOT NULL DEFAULT 'otro',
    filename VARCHAR(255) NOT NULL,
    path VARCHAR(255) NOT NULL,
    size INT NOT NULL DEFAULT 0,
    mime VARCHAR(120) NOT NULL DEFAULT 'application/octet-stream',
    created_at DATETIME NULL,
    created_by VARCHAR(120) NULL,
    media_id INT NULL,
    KEY idx_fl_docs_veh (vehiculo_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Idempotencia de import_commit: si el mismo lote (mismo batch_token del
-- wizard) llega duplicado — doble clic, handler repetido tras un swap de
-- vista — la 2ª vez se devuelve el resultado cacheado en vez de reprocesar
-- el lote (la 2ª pasada vería la matrícula ya insertada por la 1ª y
-- reportaría "0 insertados" pisando el resumen correcto).
CREATE TABLE IF NOT EXISTS fl_import_batches (
    token VARCHAR(64) PRIMARY KEY,
    resultado TEXT NOT NULL,
    created_at DATETIME NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS fl_operaciones (
    id INT AUTO_INCREMENT PRIMARY KEY,
    vehiculo_id INT NOT NULL,
    cliente_id INT NOT NULL,
    tipo VARCHAR(20) NOT NULL DEFAULT 'reserva',
    estado VARCHAR(20) NOT NULL DEFAULT 'activa',
    importe_senal DECIMAL(12,2) NULL,
    precio_final DECIMAL(12,2) NULL,
    fecha DATE NOT NULL,
    notas TEXT NULL,
    motivo_cancelacion TEXT NULL,
    created_at DATETIME NULL,
    created_by VARCHAR(120) NULL,
    cancelada_at DATETIME NULL,
    convertida_at DATETIME NULL,
    KEY idx_fl_ops_veh (vehiculo_id),
    KEY idx_fl_ops_cli (cliente_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS fl_historial (
    id INT AUTO_INCREMENT PRIMARY KEY,
    vehiculo_id INT NOT NULL,
    tipo VARCHAR(20) NOT NULL DEFAULT 'campo',
    campo VARCHAR(120) NOT NULL,
    valor_anterior TEXT NULL,
    valor_nuevo TEXT NULL,
    usuario VARCHAR(120) NULL,
    created_at DATETIME NULL,
    KEY idx_fl_hist_veh (vehiculo_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS fl_settings (
    clave VARCHAR(120) NOT NULL PRIMARY KEY,
    valor TEXT NULL,
    updated_at DATETIME NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── Datos maestros: estados del ciclo de vida (claves de sistema fijas) ─────
INSERT IGNORE INTO fl_estados (clave, nombre, color, orden, es_sistema, activo) VALUES
    ('transito',    'En tránsito',    'amber',   10, 1, 1),
    ('preparacion', 'En preparación', 'sky',     20, 1, 1),
    ('disponible',  'Disponible',     'emerald', 30, 1, 1),
    ('reservado',   'Reservado',      'violet',  40, 1, 1),
    ('vendido',     'Vendido',        'blue',    50, 1, 1),
    ('baja',        'De baja',        'slate',   60, 1, 1);

-- ── Datos maestros: fuentes de adquisición iniciales (lista viva) ───────────
INSERT IGNORE INTO fl_fuentes (nombre, veces_usada, created_at) VALUES
    ('Compra a particular', 0, NULL),
    ('Vehículo a cambio',   0, NULL),
    ('Compra a mayorista',  0, NULL),
    ('Subasta',             0, NULL);
