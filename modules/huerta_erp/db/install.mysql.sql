-- Módulo tecnicos: instalación (mysql). Generado desde una única definición: mantener paridad con el otro driver.
-- Troceo del core: una sentencia por cada ";" a final de línea. No usar ";" dentro de literales.

CREATE TABLE IF NOT EXISTS tec_ajustes (
    clave VARCHAR(64) NOT NULL PRIMARY KEY,
    valor TEXT,
    updated_at DATETIME
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tec_zonas (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(120) NOT NULL,
    color VARCHAR(16),
    codigos_postales TEXT,
    centro_lat DECIMAL(12,6),
    centro_lng DECIMAL(12,6),
    activo INT NOT NULL DEFAULT 1,
    notas TEXT,
    created_at DATETIME,
    updated_at DATETIME
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tec_operadoras (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    codigo VARCHAR(40) NOT NULL,
    nombre VARCHAR(120) NOT NULL,
    linea VARCHAR(20) NOT NULL DEFAULT 'fibra',
    color VARCHAR(16),
    portal_url VARCHAR(255),
    conector VARCHAR(20) NOT NULL DEFAULT 'manual',
    api_base_url VARCHAR(255),
    api_auth VARCHAR(20) NOT NULL DEFAULT 'none',
    api_usuario VARCHAR(160),
    api_secreto_enc TEXT,
    api_endpoint_ordenes VARCHAR(255),
    api_endpoint_cerradas VARCHAR(255),
    api_mapeo_json TEXT,
    api_por_tecnico INT NOT NULL DEFAULT 0,
    webhook_secret VARCHAR(128),
    sync_cada_min INT NOT NULL DEFAULT 15,
    ultima_sync_at DATETIME,
    ultima_sync_estado VARCHAR(20),
    ultima_sync_msg TEXT,
    activo INT NOT NULL DEFAULT 1,
    notas TEXT,
    created_at DATETIME,
    updated_at DATETIME,
    UNIQUE KEY uq_tec_operadoras_codigo (codigo)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tec_comercializadoras (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    codigo VARCHAR(40) NOT NULL,
    nombre VARCHAR(120) NOT NULL,
    grupo VARCHAR(80),
    color VARCHAR(16),
    color_texto VARCHAR(16),
    prefijos VARCHAR(255),
    activo INT NOT NULL DEFAULT 1,
    orden INT NOT NULL DEFAULT 0,
    created_at DATETIME,
    updated_at DATETIME,
    UNIQUE KEY uq_tec_comercializadoras_codigo (codigo)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tec_tecnicos (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    codigo VARCHAR(40),
    nombre VARCHAR(120) NOT NULL,
    apellidos VARCHAR(160),
    dni VARCHAR(20),
    telefono VARCHAR(40),
    email VARCHAR(160),
    user_id INT,
    trabajador_id INT,
    zona_id INT,
    vehiculo_id INT,
    centro VARCHAR(120),
    linea VARCHAR(20) NOT NULL DEFAULT 'fibra',
    gremios VARCHAR(255),
    tipo_contrato VARCHAR(20) NOT NULL DEFAULT 'plantilla',
    modalidad_pago VARCHAR(20) NOT NULL DEFAULT 'fijo',
    coste_mensual_cents INT NOT NULL DEFAULT 0,
    coste_hora_cents INT NOT NULL DEFAULT 0,
    objetivo_puntos_dia DECIMAL(12,6),
    color VARCHAR(16),
    fecha_alta DATE,
    fecha_baja DATE,
    estado VARCHAR(20) NOT NULL DEFAULT 'activo',
    last_lat DECIMAL(12,6),
    last_lng DECIMAL(12,6),
    last_pos_at DATETIME,
    last_pos_fuente VARCHAR(20),
    notas TEXT,
    created_at DATETIME,
    updated_at DATETIME,
    KEY ix_tec_tecnicos_user (user_id),
    KEY ix_tec_tecnicos_estado (estado)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tec_credenciales (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    tecnico_id INT NOT NULL,
    operadora_id INT NOT NULL,
    usuario VARCHAR(160),
    password_enc TEXT,
    id_externo VARCHAR(80),
    notas TEXT,
    updated_by INT,
    updated_at DATETIME,
    UNIQUE KEY uq_tec_credenciales (tecnico_id, operadora_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tec_actividades (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    operadora_id INT,
    linea VARCHAR(20) NOT NULL DEFAULT 'fibra',
    codigo VARCHAR(40) NOT NULL,
    descripcion VARCHAR(255) NOT NULL,
    grupo VARCHAR(40) NOT NULL DEFAULT 'otros',
    columna_hoja VARCHAR(40),
    puntos DECIMAL(12,6),
    precio_cents INT NOT NULL DEFAULT 0,
    precio_festivo_cents INT NOT NULL DEFAULT 0,
    pago_tecnico_cents INT NOT NULL DEFAULT 0,
    unidad VARCHAR(20) NOT NULL DEFAULT 'ud',
    activo INT NOT NULL DEFAULT 1,
    orden INT NOT NULL DEFAULT 0,
    created_at DATETIME,
    updated_at DATETIME,
    KEY ix_tec_actividades_codigo (codigo),
    KEY ix_tec_actividades_operadora (operadora_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tec_mapeo_tipos (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    operadora_id INT,
    texto_origen VARCHAR(160) NOT NULL,
    actividad_id INT NOT NULL,
    created_at DATETIME,
    KEY ix_tec_mapeo_texto (texto_origen)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tec_ordenes (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    operadora_id INT NOT NULL,
    linea VARCHAR(20) NOT NULL DEFAULT 'fibra',
    tecnico_id INT,
    codigo_externo VARCHAR(80) NOT NULL,
    comercializadora_id INT,
    marca VARCHAR(80),
    tipo_trabajo VARCHAR(120),
    actividad_id INT,
    fecha DATE NOT NULL,
    franja_inicio VARCHAR(5),
    franja_fin VARCHAR(5),
    cliente_nombre VARCHAR(160),
    direccion VARCHAR(255),
    codigo_postal VARCHAR(10),
    poblacion VARCHAR(120),
    provincia VARCHAR(120),
    telefono VARCHAR(40),
    email VARCHAR(160),
    lat DECIMAL(12,6),
    lng DECIMAL(12,6),
    zona_id INT,
    estado VARCHAR(20) NOT NULL DEFAULT 'pendiente',
    estado_origen VARCHAR(80),
    cerrada_at DATETIME,
    gremio VARCHAR(40),
    prioridad VARCHAR(20) NOT NULL DEFAULT 'normal',
    sla_contacto_at DATETIME,
    sla_resolucion_at DATETIME,
    contactado_at DATETIME,
    cita_at DATETIME,
    cobertura VARCHAR(20),
    presupuesto_estado VARCHAR(20) NOT NULL DEFAULT 'no_requiere',
    presupuesto_importe_cents INT NOT NULL DEFAULT 0,
    conforme_nombre VARCHAR(160),
    conforme_dni VARCHAR(20),
    firma_path VARCHAR(255),
    horas_total DECIMAL(12,6) NOT NULL DEFAULT 0,
    importe_total_cents INT NOT NULL DEFAULT 0,
    coste_total_cents INT NOT NULL DEFAULT 0,
    certificada_periodo VARCHAR(7),
    observaciones TEXT,
    origen VARCHAR(20) NOT NULL DEFAULT 'manual',
    importacion_id INT,
    payload_json TEXT,
    produccion_generada INT NOT NULL DEFAULT 0,
    created_at DATETIME,
    updated_at DATETIME,
    UNIQUE KEY uq_tec_ordenes_ext (operadora_id, codigo_externo),
    KEY ix_tec_ordenes_fecha (fecha),
    KEY ix_tec_ordenes_tecnico (tecnico_id, fecha),
    KEY ix_tec_ordenes_estado (estado),
    KEY ix_tec_ordenes_com (comercializadora_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tec_orden_visitas (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    orden_id INT NOT NULL,
    tecnico_id INT,
    fecha DATE NOT NULL,
    hora_inicio VARCHAR(5),
    hora_fin VARCHAR(5),
    horas DECIMAL(12,6) NOT NULL DEFAULT 0,
    resultado VARCHAR(30),
    lat DECIMAL(12,6),
    lng DECIMAL(12,6),
    notas TEXT,
    created_by INT,
    created_at DATETIME,
    KEY ix_tec_ovis_orden (orden_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tec_orden_partidas (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    orden_id INT NOT NULL,
    tipo VARCHAR(20) NOT NULL DEFAULT 'material',
    actividad_id INT,
    articulo_id INT,
    descripcion VARCHAR(255) NOT NULL,
    cantidad DECIMAL(12,6) NOT NULL DEFAULT 1,
    precio_cents INT NOT NULL DEFAULT 0,
    coste_cents INT NOT NULL DEFAULT 0,
    facturable INT NOT NULL DEFAULT 1,
    created_by INT,
    created_at DATETIME,
    KEY ix_tec_opart_orden (orden_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tec_orden_adjuntos (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    orden_id INT NOT NULL,
    tipo VARCHAR(20) NOT NULL DEFAULT 'foto',
    ruta VARCHAR(255) NOT NULL,
    nombre VARCHAR(190),
    mime VARCHAR(80),
    created_by INT,
    created_at DATETIME,
    KEY ix_tec_oadj_orden (orden_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tec_produccion (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    tecnico_id INT NOT NULL,
    fecha DATE NOT NULL,
    operadora_id INT,
    orden_id INT,
    codigo_orden VARCHAR(80),
    actividad_id INT NOT NULL,
    cantidad DECIMAL(12,6) NOT NULL DEFAULT 1,
    festivo INT NOT NULL DEFAULT 0,
    puntos DECIMAL(12,6),
    importe_cents INT NOT NULL DEFAULT 0,
    pago_tecnico_cents INT NOT NULL DEFAULT 0,
    origen VARCHAR(20) NOT NULL DEFAULT 'manual',
    estado VARCHAR(20) NOT NULL DEFAULT 'pendiente',
    validado_por INT,
    validado_at DATETIME,
    motivo_rechazo VARCHAR(255),
    notas TEXT,
    created_by INT,
    created_at DATETIME,
    updated_at DATETIME,
    KEY ix_tec_produccion_tf (tecnico_id, fecha),
    KEY ix_tec_produccion_fecha (fecha),
    KEY ix_tec_produccion_orden (codigo_orden)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tec_importaciones (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    tipo VARCHAR(20) NOT NULL,
    operadora_id INT,
    periodo VARCHAR(7),
    fichero VARCHAR(255),
    filas INT NOT NULL DEFAULT 0,
    filas_ok INT NOT NULL DEFAULT 0,
    filas_error INT NOT NULL DEFAULT 0,
    resumen_json TEXT,
    usuario_id INT,
    created_at DATETIME,
    KEY ix_tec_importaciones_periodo (periodo)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tec_liquidacion_lineas (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    importacion_id INT NOT NULL,
    operadora_id INT,
    periodo VARCHAR(7) NOT NULL,
    operadora_texto VARCHAR(80),
    tipo_mov VARCHAR(40),
    contrata VARCHAR(160),
    centro VARCHAR(120),
    codigo_servicio VARCHAR(40),
    descripcion VARCHAR(255),
    cantidad DECIMAL(12,6),
    extra_festivo DECIMAL(12,6),
    cantidad_total DECIMAL(12,6),
    importe_cents INT,
    actividad_id INT,
    KEY ix_tec_liq_periodo (periodo, codigo_servicio),
    KEY ix_tec_liq_import (importacion_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tec_turnos (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    tecnico_id INT NOT NULL,
    fecha DATE NOT NULL,
    tipo VARCHAR(20) NOT NULL DEFAULT 'manana',
    hora_inicio VARCHAR(5),
    hora_fin VARCHAR(5),
    zona_id INT,
    notas VARCHAR(255),
    created_at DATETIME,
    updated_at DATETIME,
    UNIQUE KEY uq_tec_turnos (tecnico_id, fecha)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tec_posiciones (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    tecnico_id INT NOT NULL,
    ts DATETIME NOT NULL,
    lat DECIMAL(12,6) NOT NULL,
    lng DECIMAL(12,6) NOT NULL,
    precision_m INT,
    fuente VARCHAR(20) NOT NULL DEFAULT 'app',
    KEY ix_tec_posiciones_tt (tecnico_id, ts)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tec_almacenes (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(120) NOT NULL,
    tipo VARCHAR(20) NOT NULL DEFAULT 'principal',
    vehiculo_id INT,
    tecnico_id INT,
    direccion VARCHAR(255),
    activo INT NOT NULL DEFAULT 1,
    notas TEXT,
    created_at DATETIME,
    updated_at DATETIME,
    KEY ix_tec_almacenes_tec (tecnico_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tec_articulos (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    codigo VARCHAR(60) NOT NULL,
    nombre VARCHAR(160) NOT NULL,
    categoria VARCHAR(20) NOT NULL DEFAULT 'material',
    serializado INT NOT NULL DEFAULT 0,
    unidad VARCHAR(20) NOT NULL DEFAULT 'ud',
    stock_minimo DECIMAL(12,6),
    coste_cents INT NOT NULL DEFAULT 0,
    propiedad VARCHAR(20) NOT NULL DEFAULT 'empresa',
    operadora_id INT,
    caducidad_meses INT,
    activo INT NOT NULL DEFAULT 1,
    notas TEXT,
    created_at DATETIME,
    updated_at DATETIME,
    UNIQUE KEY uq_tec_articulos_codigo (codigo)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tec_stock (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    almacen_id INT NOT NULL,
    articulo_id INT NOT NULL,
    cantidad DECIMAL(12,6) NOT NULL DEFAULT 0,
    updated_at DATETIME,
    UNIQUE KEY uq_tec_stock (almacen_id, articulo_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tec_equipos (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    articulo_id INT NOT NULL,
    numero_serie VARCHAR(120) NOT NULL,
    mac VARCHAR(40),
    estado VARCHAR(20) NOT NULL DEFAULT 'en_almacen',
    almacen_id INT,
    tecnico_id INT,
    orden_id INT,
    codigo_orden VARCHAR(80),
    cliente_ref VARCHAR(255),
    instalado_at DATETIME,
    notas TEXT,
    created_at DATETIME,
    updated_at DATETIME,
    UNIQUE KEY uq_tec_equipos_serie (numero_serie),
    KEY ix_tec_equipos_estado (estado),
    KEY ix_tec_equipos_almacen (almacen_id),
    KEY ix_tec_equipos_tecnico (tecnico_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tec_movimientos (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    tipo VARCHAR(30) NOT NULL,
    articulo_id INT NOT NULL,
    equipo_id INT,
    cantidad DECIMAL(12,6) NOT NULL DEFAULT 1,
    almacen_origen_id INT,
    almacen_destino_id INT,
    tecnico_origen_id INT,
    tecnico_destino_id INT,
    orden_id INT,
    codigo_orden VARCHAR(80),
    estado VARCHAR(20) NOT NULL DEFAULT 'confirmado',
    usuario_id INT,
    notas VARCHAR(255),
    created_at DATETIME,
    confirmado_at DATETIME,
    KEY ix_tec_mov_equipo (equipo_id),
    KEY ix_tec_mov_fecha (created_at),
    KEY ix_tec_mov_estado (estado, tecnico_destino_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tec_asignaciones (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    articulo_id INT NOT NULL,
    tecnico_id INT NOT NULL,
    cantidad DECIMAL(12,6) NOT NULL DEFAULT 1,
    talla VARCHAR(20),
    numero_serie VARCHAR(120),
    fecha_entrega DATE,
    fecha_caducidad DATE,
    fecha_devolucion DATE,
    estado VARCHAR(20) NOT NULL DEFAULT 'entregado',
    notas VARCHAR(255),
    created_at DATETIME,
    updated_at DATETIME,
    KEY ix_tec_asig_tecnico (tecnico_id, estado)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tec_vehiculos (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    matricula VARCHAR(20) NOT NULL,
    nombre VARCHAR(80),
    marca VARCHAR(80),
    modelo VARCHAR(80),
    anio INT,
    tecnico_id INT,
    almacen_id INT,
    combustible VARCHAR(20) NOT NULL DEFAULT 'diesel',
    km_actual INT NOT NULL DEFAULT 0,
    itv_fecha DATE,
    seguro_fecha DATE,
    revision_fecha DATE,
    revision_km INT,
    renting_mensual_cents INT NOT NULL DEFAULT 0,
    estado VARCHAR(20) NOT NULL DEFAULT 'activo',
    notas TEXT,
    created_at DATETIME,
    updated_at DATETIME,
    UNIQUE KEY uq_tec_vehiculos_matricula (matricula)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tec_vehiculo_bloqueos (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    vehiculo_id INT,
    start_at DATETIME NOT NULL,
    end_at DATETIME NOT NULL,
    motivo VARCHAR(20) NOT NULL DEFAULT 'taller',
    descripcion VARCHAR(190),
    estado VARCHAR(20) NOT NULL DEFAULT 'activo',
    created_by INT,
    created_at DATETIME,
    KEY ix_tec_vbloq_rango (start_at, end_at),
    KEY ix_tec_vbloq_veh (vehiculo_id, start_at, end_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tec_vehiculo_asignaciones (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    vehiculo_id INT NOT NULL,
    tecnico_id INT NOT NULL,
    start_at DATETIME NOT NULL,
    end_at DATETIME NOT NULL,
    km_salida INT,
    km_llegada INT,
    motivo VARCHAR(190),
    estado VARCHAR(20) NOT NULL DEFAULT 'activa',
    created_by INT,
    created_at DATETIME,
    KEY ix_tec_vasig_veh (vehiculo_id, start_at, end_at),
    KEY ix_tec_vasig_tec (tecnico_id, start_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tec_vehiculo_jornadas (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    vehiculo_id INT NOT NULL,
    tecnico_id INT NOT NULL,
    fecha DATE NOT NULL,
    km_inicio INT,
    km_fin INT,
    entrada_at DATETIME,
    salida_at DATETIME,
    origen VARCHAR(20) NOT NULL DEFAULT 'app',
    incidencias TEXT,
    created_by INT,
    created_at DATETIME,
    updated_at DATETIME,
    UNIQUE KEY uq_tec_vjor (vehiculo_id, tecnico_id, fecha)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tec_combustible (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    vehiculo_id INT NOT NULL,
    tecnico_id INT,
    fecha DATE NOT NULL,
    litros DECIMAL(12,6),
    importe_cents INT NOT NULL DEFAULT 0,
    km INT,
    estacion VARCHAR(120),
    tarjeta VARCHAR(40),
    ticket_path VARCHAR(255),
    notas VARCHAR(255),
    created_by INT,
    created_at DATETIME,
    KEY ix_tec_comb_vf (vehiculo_id, fecha)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tec_gastos (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    tecnico_id INT,
    vehiculo_id INT,
    fecha DATE NOT NULL,
    concepto VARCHAR(20) NOT NULL DEFAULT 'otro',
    importe_cents INT NOT NULL DEFAULT 0,
    notas VARCHAR(255),
    created_by INT,
    created_at DATETIME,
    KEY ix_tec_gastos_fecha (fecha)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tec_sync_log (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    operadora_id INT,
    inicio DATETIME,
    fin DATETIME,
    estado VARCHAR(20),
    nuevas INT NOT NULL DEFAULT 0,
    actualizadas INT NOT NULL DEFAULT 0,
    cerradas INT NOT NULL DEFAULT 0,
    mensaje TEXT,
    origen VARCHAR(20),
    KEY ix_tec_sync_op (operadora_id, inicio)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tec_geocache (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    clave VARCHAR(64) NOT NULL,
    direccion VARCHAR(255),
    lat DECIMAL(12,6),
    lng DECIMAL(12,6),
    created_at DATETIME,
    UNIQUE KEY uq_tec_geocache (clave)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tec_log (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    ts DATETIME,
    usuario_id INT,
    tecnico_id INT,
    entidad VARCHAR(40),
    entidad_id INT,
    accion VARCHAR(60),
    detalle TEXT,
    KEY ix_tec_log_ts (ts)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO tec_ajustes (clave, valor, updated_at) VALUES ('esquema_version', '1', NOW());
-- Semillas idempotentes (solo si la tabla está vacía o falta la fila).
INSERT INTO tec_operadoras (codigo, nombre, linea, color, conector, api_auth, sync_cada_min, activo, created_at, updated_at) SELECT 'TELECO', 'Teleco', 'ambas', '#2563eb', 'excel', 'none', 15, 1, NOW(), NOW() FROM tec_ajustes WHERE NOT EXISTS (SELECT 1 FROM tec_operadoras WHERE codigo = 'TELECO') LIMIT 1;
INSERT INTO tec_operadoras (codigo, nombre, linea, color, conector, api_auth, sync_cada_min, activo, created_at, updated_at) SELECT 'OBREMO', 'Obremo', 'fibra', '#f59e0b', 'excel', 'none', 15, 1, NOW(), NOW() FROM tec_ajustes WHERE NOT EXISTS (SELECT 1 FROM tec_operadoras WHERE codigo = 'OBREMO') LIMIT 1;
INSERT INTO tec_operadoras (codigo, nombre, linea, color, conector, api_auth, sync_cada_min, activo, created_at, updated_at) SELECT 'ENDESA', 'Endesa', 'reformas', '#0ea5e9', 'manual', 'none', 15, 1, NOW(), NOW() FROM tec_ajustes WHERE NOT EXISTS (SELECT 1 FROM tec_operadoras WHERE codigo = 'ENDESA') LIMIT 1;
INSERT INTO tec_actividades (operadora_id, linea, codigo, descripcion, grupo, columna_hoja, puntos, precio_cents, precio_festivo_cents, pago_tecnico_cents, unidad, activo, orden, created_at, updated_at) SELECT NULL, 'fibra', 'MOI01', 'Inst. Exterior hasta 60m', 'alta', 'ALTA', 0, 0, 0, 0, 'ud', 1, 10, NOW(), NOW() FROM tec_ajustes WHERE clave = 'esquema_version' AND NOT EXISTS (SELECT 1 FROM tec_actividades WHERE codigo = 'MOI01');
INSERT INTO tec_actividades (operadora_id, linea, codigo, descripcion, grupo, columna_hoja, puntos, precio_cents, precio_festivo_cents, pago_tecnico_cents, unidad, activo, orden, created_at, updated_at) SELECT NULL, 'fibra', 'MOI02', 'Inst. Exterior desde 61m', 'alta', 'ALTA 80', 0, 0, 0, 0, 'ud', 1, 20, NOW(), NOW() FROM tec_ajustes WHERE clave = 'esquema_version' AND NOT EXISTS (SELECT 1 FROM tec_actividades WHERE codigo = 'MOI02');
INSERT INTO tec_actividades (operadora_id, linea, codigo, descripcion, grupo, columna_hoja, puntos, precio_cents, precio_festivo_cents, pago_tecnico_cents, unidad, activo, orden, created_at, updated_at) SELECT NULL, 'fibra', 'MOI03', 'Inst. Interior hasta 60m', 'alta', '', 0, 0, 0, 0, 'ud', 1, 30, NOW(), NOW() FROM tec_ajustes WHERE clave = 'esquema_version' AND NOT EXISTS (SELECT 1 FROM tec_actividades WHERE codigo = 'MOI03');
INSERT INTO tec_actividades (operadora_id, linea, codigo, descripcion, grupo, columna_hoja, puntos, precio_cents, precio_festivo_cents, pago_tecnico_cents, unidad, activo, orden, created_at, updated_at) SELECT NULL, 'fibra', 'MOI04', 'Inst. Interior desde 61m', 'alta', '', 0, 0, 0, 0, 'ud', 1, 40, NOW(), NOW() FROM tec_ajustes WHERE clave = 'esquema_version' AND NOT EXISTS (SELECT 1 FROM tec_actividades WHERE codigo = 'MOI04');
INSERT INTO tec_actividades (operadora_id, linea, codigo, descripcion, grupo, columna_hoja, puntos, precio_cents, precio_festivo_cents, pago_tecnico_cents, unidad, activo, orden, created_at, updated_at) SELECT NULL, 'fibra', 'MOI05', 'Inst. Reutilizada F.O.', 'alta', 'MONT', 0, 0, 0, 0, 'ud', 1, 50, NOW(), NOW() FROM tec_ajustes WHERE clave = 'esquema_version' AND NOT EXISTS (SELECT 1 FROM tec_actividades WHERE codigo = 'MOI05');
INSERT INTO tec_actividades (operadora_id, linea, codigo, descripcion, grupo, columna_hoja, puntos, precio_cents, precio_festivo_cents, pago_tecnico_cents, unidad, activo, orden, created_at, updated_at) SELECT NULL, 'fibra', 'MOI08', 'Inst. Postes hasta 60m', 'poste', 'POSTE 20-60', 0, 0, 0, 0, 'ud', 1, 60, NOW(), NOW() FROM tec_ajustes WHERE clave = 'esquema_version' AND NOT EXISTS (SELECT 1 FROM tec_actividades WHERE codigo = 'MOI08');
INSERT INTO tec_actividades (operadora_id, linea, codigo, descripcion, grupo, columna_hoja, puntos, precio_cents, precio_festivo_cents, pago_tecnico_cents, unidad, activo, orden, created_at, updated_at) SELECT NULL, 'fibra', 'MOI09', 'Inst. Postes desde 61m', 'poste', 'POSTE 80-220', 0, 0, 0, 0, 'ud', 1, 70, NOW(), NOW() FROM tec_ajustes WHERE clave = 'esquema_version' AND NOT EXISTS (SELECT 1 FROM tec_actividades WHERE codigo = 'MOI09');
INSERT INTO tec_actividades (operadora_id, linea, codigo, descripcion, grupo, columna_hoja, puntos, precio_cents, precio_festivo_cents, pago_tecnico_cents, unidad, activo, orden, created_at, updated_at) SELECT NULL, 'fibra', 'MOI10', 'Inst. Postes desde 221m', 'poste', 'POSTE 400', 0, 0, 0, 0, 'ud', 1, 80, NOW(), NOW() FROM tec_ajustes WHERE clave = 'esquema_version' AND NOT EXISTS (SELECT 1 FROM tec_actividades WHERE codigo = 'MOI10');
INSERT INTO tec_actividades (operadora_id, linea, codigo, descripcion, grupo, columna_hoja, puntos, precio_cents, precio_festivo_cents, pago_tecnico_cents, unidad, activo, orden, created_at, updated_at) SELECT NULL, 'fibra', 'MOI11', 'Inst. Postes Reutilizada F.O.', 'poste', 'POSTE MONT', 0, 0, 0, 0, 'ud', 1, 90, NOW(), NOW() FROM tec_ajustes WHERE clave = 'esquema_version' AND NOT EXISTS (SELECT 1 FROM tec_actividades WHERE codigo = 'MOI11');
INSERT INTO tec_actividades (operadora_id, linea, codigo, descripcion, grupo, columna_hoja, puntos, precio_cents, precio_festivo_cents, pago_tecnico_cents, unidad, activo, orden, created_at, updated_at) SELECT NULL, 'fibra', 'MOI15', 'Instalación STB', 'deco', 'DECO EQUIPO', 0, 0, 0, 0, 'ud', 1, 100, NOW(), NOW() FROM tec_ajustes WHERE clave = 'esquema_version' AND NOT EXISTS (SELECT 1 FROM tec_actividades WHERE codigo = 'MOI15');
INSERT INTO tec_actividades (operadora_id, linea, codigo, descripcion, grupo, columna_hoja, puntos, precio_cents, precio_festivo_cents, pago_tecnico_cents, unidad, activo, orden, created_at, updated_at) SELECT NULL, 'fibra', 'MOI16', 'Venta repetidor wifi/mesh', 'venta', 'REP WIFI', 0, 0, 0, 0, 'ud', 1, 110, NOW(), NOW() FROM tec_ajustes WHERE clave = 'esquema_version' AND NOT EXISTS (SELECT 1 FROM tec_actividades WHERE codigo = 'MOI16');
INSERT INTO tec_actividades (operadora_id, linea, codigo, descripcion, grupo, columna_hoja, puntos, precio_cents, precio_festivo_cents, pago_tecnico_cents, unidad, activo, orden, created_at, updated_at) SELECT NULL, 'fibra', 'MOI25', 'Avería Laborable (FTTH + ADSL)', 'averia', 'AVERIA', 0, 0, 0, 0, 'ud', 1, 120, NOW(), NOW() FROM tec_ajustes WHERE clave = 'esquema_version' AND NOT EXISTS (SELECT 1 FROM tec_actividades WHERE codigo = 'MOI25');
INSERT INTO tec_actividades (operadora_id, linea, codigo, descripcion, grupo, columna_hoja, puntos, precio_cents, precio_festivo_cents, pago_tecnico_cents, unidad, activo, orden, created_at, updated_at) SELECT NULL, 'fibra', 'MOI26', 'Reparación de acometida solicitada', 'averia', 'AVERIA POSTE', 0, 0, 0, 0, 'ud', 1, 130, NOW(), NOW() FROM tec_ajustes WHERE clave = 'esquema_version' AND NOT EXISTS (SELECT 1 FROM tec_actividades WHERE codigo = 'MOI26');
INSERT INTO tec_actividades (operadora_id, linea, codigo, descripcion, grupo, columna_hoja, puntos, precio_cents, precio_festivo_cents, pago_tecnico_cents, unidad, activo, orden, created_at, updated_at) SELECT NULL, 'fibra', 'MOI28', 'Postventa a petición de cliente', 'postventa', 'POST VENTA', 0, 0, 0, 0, 'ud', 1, 140, NOW(), NOW() FROM tec_ajustes WHERE clave = 'esquema_version' AND NOT EXISTS (SELECT 1 FROM tec_actividades WHERE codigo = 'MOI28');
INSERT INTO tec_actividades (operadora_id, linea, codigo, descripcion, grupo, columna_hoja, puntos, precio_cents, precio_festivo_cents, pago_tecnico_cents, unidad, activo, orden, created_at, updated_at) SELECT NULL, 'fibra', 'MOI29', 'Extra Fin de Semana', 'extra', 'AVERIA GUARDIA SAB', 0, 0, 0, 0, 'ud', 1, 150, NOW(), NOW() FROM tec_ajustes WHERE clave = 'esquema_version' AND NOT EXISTS (SELECT 1 FROM tec_actividades WHERE codigo = 'MOI29');
INSERT INTO tec_actividades (operadora_id, linea, codigo, descripcion, grupo, columna_hoja, puntos, precio_cents, precio_festivo_cents, pago_tecnico_cents, unidad, activo, orden, created_at, updated_at) SELECT NULL, 'fibra', 'MOI31', 'Complemento subida Poste Laborable', 'poste', '', 0, 0, 0, 0, 'ud', 1, 160, NOW(), NOW() FROM tec_ajustes WHERE clave = 'esquema_version' AND NOT EXISTS (SELECT 1 FROM tec_actividades WHERE codigo = 'MOI31');
INSERT INTO tec_actividades (operadora_id, linea, codigo, descripcion, grupo, columna_hoja, puntos, precio_cents, precio_festivo_cents, pago_tecnico_cents, unidad, activo, orden, created_at, updated_at) SELECT NULL, 'fibra', 'MOI32', 'Complemento subida Poste Festivo', 'poste', '', 0, 0, 0, 0, 'ud', 1, 170, NOW(), NOW() FROM tec_ajustes WHERE clave = 'esquema_version' AND NOT EXISTS (SELECT 1 FROM tec_actividades WHERE codigo = 'MOI32');
INSERT INTO tec_actividades (operadora_id, linea, codigo, descripcion, grupo, columna_hoja, puntos, precio_cents, precio_festivo_cents, pago_tecnico_cents, unidad, activo, orden, created_at, updated_at) SELECT NULL, 'fibra', 'B2B.4.1', 'AVERIA EMPRESA', 'averia', '', 0, 0, 0, 0, 'ud', 1, 180, NOW(), NOW() FROM tec_ajustes WHERE clave = 'esquema_version' AND NOT EXISTS (SELECT 1 FROM tec_actividades WHERE codigo = 'B2B.4.1');
INSERT INTO tec_actividades (operadora_id, linea, codigo, descripcion, grupo, columna_hoja, puntos, precio_cents, precio_festivo_cents, pago_tecnico_cents, unidad, activo, orden, created_at, updated_at) SELECT NULL, 'fibra', 'SERVV', 'Extras manuales', 'extra', '', 0, 0, 0, 0, 'ud', 1, 190, NOW(), NOW() FROM tec_ajustes WHERE clave = 'esquema_version' AND NOT EXISTS (SELECT 1 FROM tec_actividades WHERE codigo = 'SERVV');
INSERT INTO tec_actividades (operadora_id, linea, codigo, descripcion, grupo, columna_hoja, puntos, precio_cents, precio_festivo_cents, pago_tecnico_cents, unidad, activo, orden, created_at, updated_at) SELECT NULL, 'fibra', 'GUARDIA-DOM', 'Avería guardia domingo (hoja física)', 'extra', 'AVERIA GUARDIA DOM', 0, 0, 0, 0, 'ud', 1, 200, NOW(), NOW() FROM tec_ajustes WHERE clave = 'esquema_version' AND NOT EXISTS (SELECT 1 FROM tec_actividades WHERE codigo = 'GUARDIA-DOM');
INSERT INTO tec_actividades (operadora_id, linea, codigo, descripcion, grupo, columna_hoja, puntos, precio_cents, precio_festivo_cents, pago_tecnico_cents, unidad, activo, orden, created_at, updated_at) SELECT NULL, 'reformas', 'REF-DESP', 'Desplazamiento', 'desplazamiento', '', 0, 0, 0, 0, 'ud', 1, 510, NOW(), NOW() FROM tec_ajustes WHERE clave = 'esquema_version' AND NOT EXISTS (SELECT 1 FROM tec_actividades WHERE codigo = 'REF-DESP');
INSERT INTO tec_actividades (operadora_id, linea, codigo, descripcion, grupo, columna_hoja, puntos, precio_cents, precio_festivo_cents, pago_tecnico_cents, unidad, activo, orden, created_at, updated_at) SELECT NULL, 'reformas', 'REF-DIAG', 'Diagnóstico sin reparación', 'diagnostico', '', 0, 0, 0, 0, 'ud', 1, 520, NOW(), NOW() FROM tec_ajustes WHERE clave = 'esquema_version' AND NOT EXISTS (SELECT 1 FROM tec_actividades WHERE codigo = 'REF-DIAG');
INSERT INTO tec_actividades (operadora_id, linea, codigo, descripcion, grupo, columna_hoja, puntos, precio_cents, precio_festivo_cents, pago_tecnico_cents, unidad, activo, orden, created_at, updated_at) SELECT NULL, 'reformas', 'REF-HORA', 'Hora de mano de obra', 'mano_obra', '', 0, 0, 0, 0, 'h', 1, 530, NOW(), NOW() FROM tec_ajustes WHERE clave = 'esquema_version' AND NOT EXISTS (SELECT 1 FROM tec_actividades WHERE codigo = 'REF-HORA');
INSERT INTO tec_actividades (operadora_id, linea, codigo, descripcion, grupo, columna_hoja, puntos, precio_cents, precio_festivo_cents, pago_tecnico_cents, unidad, activo, orden, created_at, updated_at) SELECT NULL, 'reformas', 'REF-URG', 'Recargo urgencia / fuera de horario', 'recargo', '', 0, 0, 0, 0, 'ud', 1, 540, NOW(), NOW() FROM tec_ajustes WHERE clave = 'esquema_version' AND NOT EXISTS (SELECT 1 FROM tec_actividades WHERE codigo = 'REF-URG');
INSERT INTO tec_actividades (operadora_id, linea, codigo, descripcion, grupo, columna_hoja, puntos, precio_cents, precio_festivo_cents, pago_tecnico_cents, unidad, activo, orden, created_at, updated_at) SELECT NULL, 'reformas', 'REF-ELEC', 'Reparación eléctrica básica', 'electricidad', '', 0, 0, 0, 0, 'ud', 1, 550, NOW(), NOW() FROM tec_ajustes WHERE clave = 'esquema_version' AND NOT EXISTS (SELECT 1 FROM tec_actividades WHERE codigo = 'REF-ELEC');
INSERT INTO tec_actividades (operadora_id, linea, codigo, descripcion, grupo, columna_hoja, puntos, precio_cents, precio_festivo_cents, pago_tecnico_cents, unidad, activo, orden, created_at, updated_at) SELECT NULL, 'reformas', 'REF-FONT', 'Reparación fontanería básica', 'fontaneria', '', 0, 0, 0, 0, 'ud', 1, 560, NOW(), NOW() FROM tec_ajustes WHERE clave = 'esquema_version' AND NOT EXISTS (SELECT 1 FROM tec_actividades WHERE codigo = 'REF-FONT');
INSERT INTO tec_actividades (operadora_id, linea, codigo, descripcion, grupo, columna_hoja, puntos, precio_cents, precio_festivo_cents, pago_tecnico_cents, unidad, activo, orden, created_at, updated_at) SELECT NULL, 'reformas', 'REF-ALB', 'Remate de albañilería', 'albanileria', '', 0, 0, 0, 0, 'ud', 1, 570, NOW(), NOW() FROM tec_ajustes WHERE clave = 'esquema_version' AND NOT EXISTS (SELECT 1 FROM tec_actividades WHERE codigo = 'REF-ALB');
INSERT INTO tec_comercializadoras (codigo, nombre, grupo, color, color_texto, prefijos, activo, orden, created_at, updated_at) SELECT 'PEPEPHONE', 'Pepephone', 'MasOrange', '#e30613', '#ffffff', 'PP', 1, 10, NOW(), NOW() FROM tec_ajustes WHERE clave = 'esquema_version' AND NOT EXISTS (SELECT 1 FROM tec_comercializadoras WHERE codigo = 'PEPEPHONE');
INSERT INTO tec_comercializadoras (codigo, nombre, grupo, color, color_texto, prefijos, activo, orden, created_at, updated_at) SELECT 'YOIGO', 'Yoigo', 'MasOrange', '#1fa9c9', '#ffffff', 'ATC-', 1, 20, NOW(), NOW() FROM tec_ajustes WHERE clave = 'esquema_version' AND NOT EXISTS (SELECT 1 FROM tec_comercializadoras WHERE codigo = 'YOIGO');
INSERT INTO tec_comercializadoras (codigo, nombre, grupo, color, color_texto, prefijos, activo, orden, created_at, updated_at) SELECT 'MARBLANCA', 'Marblanca (Tu Operador)', 'Tu Operador', '#0e7490', '#ffffff', 'WD_', 1, 30, NOW(), NOW() FROM tec_ajustes WHERE clave = 'esquema_version' AND NOT EXISTS (SELECT 1 FROM tec_comercializadoras WHERE codigo = 'MARBLANCA');
INSERT INTO tec_comercializadoras (codigo, nombre, grupo, color, color_texto, prefijos, activo, orden, created_at, updated_at) SELECT 'ORANGE', 'Orange', 'MasOrange', '#ff7900', '#000000', '', 1, 40, NOW(), NOW() FROM tec_ajustes WHERE clave = 'esquema_version' AND NOT EXISTS (SELECT 1 FROM tec_comercializadoras WHERE codigo = 'ORANGE');
INSERT INTO tec_comercializadoras (codigo, nombre, grupo, color, color_texto, prefijos, activo, orden, created_at, updated_at) SELECT 'JAZZTEL', 'Jazztel', 'MasOrange', '#ffcc00', '#000000', '', 1, 50, NOW(), NOW() FROM tec_ajustes WHERE clave = 'esquema_version' AND NOT EXISTS (SELECT 1 FROM tec_comercializadoras WHERE codigo = 'JAZZTEL');
INSERT INTO tec_comercializadoras (codigo, nombre, grupo, color, color_texto, prefijos, activo, orden, created_at, updated_at) SELECT 'MASMOVIL', 'MásMóvil', 'MasOrange', '#ffd200', '#000000', '', 1, 60, NOW(), NOW() FROM tec_ajustes WHERE clave = 'esquema_version' AND NOT EXISTS (SELECT 1 FROM tec_comercializadoras WHERE codigo = 'MASMOVIL');
INSERT INTO tec_comercializadoras (codigo, nombre, grupo, color, color_texto, prefijos, activo, orden, created_at, updated_at) SELECT 'SIMYO', 'Simyo', 'MasOrange', '#ff6600', '#ffffff', '', 1, 70, NOW(), NOW() FROM tec_ajustes WHERE clave = 'esquema_version' AND NOT EXISTS (SELECT 1 FROM tec_comercializadoras WHERE codigo = 'SIMYO');
INSERT INTO tec_comercializadoras (codigo, nombre, grupo, color, color_texto, prefijos, activo, orden, created_at, updated_at) SELECT 'LEBARA', 'Lebara', 'MasOrange', '#00a0df', '#ffffff', '', 1, 80, NOW(), NOW() FROM tec_ajustes WHERE clave = 'esquema_version' AND NOT EXISTS (SELECT 1 FROM tec_comercializadoras WHERE codigo = 'LEBARA');
INSERT INTO tec_comercializadoras (codigo, nombre, grupo, color, color_texto, prefijos, activo, orden, created_at, updated_at) SELECT 'EUSKALTEL', 'Euskaltel', 'MasOrange', '#e2001a', '#ffffff', '', 1, 90, NOW(), NOW() FROM tec_ajustes WHERE clave = 'esquema_version' AND NOT EXISTS (SELECT 1 FROM tec_comercializadoras WHERE codigo = 'EUSKALTEL');
INSERT INTO tec_comercializadoras (codigo, nombre, grupo, color, color_texto, prefijos, activo, orden, created_at, updated_at) SELECT 'VIRGIN', 'Virgin telco', 'MasOrange', '#cc0000', '#ffffff', '', 1, 100, NOW(), NOW() FROM tec_ajustes WHERE clave = 'esquema_version' AND NOT EXISTS (SELECT 1 FROM tec_comercializadoras WHERE codigo = 'VIRGIN');
INSERT INTO tec_comercializadoras (codigo, nombre, grupo, color, color_texto, prefijos, activo, orden, created_at, updated_at) SELECT 'LOWI', 'Lowi', 'Vodafone', '#ff4f9a', '#ffffff', '', 1, 110, NOW(), NOW() FROM tec_ajustes WHERE clave = 'esquema_version' AND NOT EXISTS (SELECT 1 FROM tec_comercializadoras WHERE codigo = 'LOWI');
INSERT INTO tec_comercializadoras (codigo, nombre, grupo, color, color_texto, prefijos, activo, orden, created_at, updated_at) SELECT 'VODAFONE', 'Vodafone', 'Vodafone', '#e60000', '#ffffff', '', 1, 120, NOW(), NOW() FROM tec_ajustes WHERE clave = 'esquema_version' AND NOT EXISTS (SELECT 1 FROM tec_comercializadoras WHERE codigo = 'VODAFONE');
INSERT INTO tec_comercializadoras (codigo, nombre, grupo, color, color_texto, prefijos, activo, orden, created_at, updated_at) SELECT 'MOVISTAR', 'Movistar', 'Telefónica', '#019df4', '#ffffff', '', 1, 130, NOW(), NOW() FROM tec_ajustes WHERE clave = 'esquema_version' AND NOT EXISTS (SELECT 1 FROM tec_comercializadoras WHERE codigo = 'MOVISTAR');
INSERT INTO tec_comercializadoras (codigo, nombre, grupo, color, color_texto, prefijos, activo, orden, created_at, updated_at) SELECT 'DIGI', 'Digi', 'Digi', '#1d4f91', '#ffffff', '', 1, 140, NOW(), NOW() FROM tec_ajustes WHERE clave = 'esquema_version' AND NOT EXISTS (SELECT 1 FROM tec_comercializadoras WHERE codigo = 'DIGI');
INSERT INTO tec_comercializadoras (codigo, nombre, grupo, color, color_texto, prefijos, activo, orden, created_at, updated_at) SELECT 'ENDESA', 'Endesa', 'Endesa', '#0ea5e9', '#ffffff', '', 1, 150, NOW(), NOW() FROM tec_ajustes WHERE clave = 'esquema_version' AND NOT EXISTS (SELECT 1 FROM tec_comercializadoras WHERE codigo = 'ENDESA');
INSERT INTO tec_almacenes (nombre, tipo, activo, created_at, updated_at) SELECT 'Almacén principal', 'principal', 1, NOW(), NOW() FROM tec_ajustes WHERE clave = 'esquema_version' AND NOT EXISTS (SELECT 1 FROM tec_almacenes WHERE tipo = 'principal');

-- ===================== Reformas/Obras + Administración (fork adaptado de crm_gestion_obras) =====================

-- ---- obras.install.mysql.sql ----
-- ═══════════════════════════════════════════════════════════════════════════
-- Grupo Huerta · huerta_erp — esquema MySQL (InnoDB, utf8mb4). Idempotente por
-- CREATE TABLE IF NOT EXISTS. Índices declarados dentro del CREATE TABLE porque
-- MySQL no soporta CREATE INDEX IF NOT EXISTS. Traducido de install.sqlite.sql.
-- ═══════════════════════════════════════════════════════════════════════════

CREATE TABLE IF NOT EXISTS hue_settings (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  clave VARCHAR(191) NOT NULL UNIQUE,
  valor TEXT,
  grupo VARCHAR(191) NOT NULL DEFAULT 'general',
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS hue_notificaciones (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL DEFAULT 1,
  tipo VARCHAR(191) NOT NULL DEFAULT 'info',
  titulo TEXT NOT NULL,
  mensaje TEXT,
  link TEXT,
  is_read INT NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_go_notif_user (user_id, is_read)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS hue_auditoria (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  modulo TEXT NOT NULL,
  entidad VARCHAR(191) NOT NULL,
  entidad_id INT NOT NULL DEFAULT 0,
  accion TEXT NOT NULL,
  campo TEXT,
  valor_old TEXT,
  valor_new TEXT,
  user_id INT NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_go_audit_ent (entidad, entidad_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS hue_numeracion (
  prefijo VARCHAR(20) NOT NULL,
  anio INT NOT NULL,
  ultimo INT NOT NULL DEFAULT 0,
  PRIMARY KEY (prefijo, anio)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS hue_interacciones (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  entity_type VARCHAR(191) NOT NULL DEFAULT 'lead',
  entity_id INT NOT NULL,
  client_id INT,
  tipo VARCHAR(191) NOT NULL DEFAULT 'nota',
  titulo TEXT NOT NULL,
  detalle TEXT,
  geolocalizacion TEXT,
  fecha TEXT,
  sentimiento TEXT,
  user_id INT NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_go_inter_ent (entity_type, entity_id),
  KEY idx_go_inter_cli (client_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS hue_oportunidades (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  lead_id INT,
  client_id INT,
  nombre TEXT NOT NULL,
  tipo_obra VARCHAR(191) NOT NULL DEFAULT 'reforma_integral',
  importe_estimado DECIMAL(14,2) NOT NULL DEFAULT 0,
  etapa VARCHAR(191) NOT NULL DEFAULT 'contacto',
  etapa_desde DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  estado VARCHAR(191) NOT NULL DEFAULT 'abierta',
  motivo_perdida TEXT,
  prob_cierre DECIMAL(14,2) NOT NULL DEFAULT 0,
  agente_id INT,
  presupuesto_id INT,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_go_opp_etapa (estado, etapa)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS hue_etapas (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  clave VARCHAR(191) NOT NULL UNIQUE,
  label VARCHAR(191) NOT NULL,
  color VARCHAR(32) NOT NULL DEFAULT 'slate',
  icon VARCHAR(64) NOT NULL DEFAULT 'circle',
  orden INT NOT NULL DEFAULT 0,
  activo TINYINT NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS hue_presupuestos (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  numero VARCHAR(191) NOT NULL UNIQUE,
  client_id INT NOT NULL,
  oportunidad_id INT,
  obra_id INT,
  tipo_obra VARCHAR(191) NOT NULL DEFAULT 'reforma_integral',
  origen VARCHAR(191) NOT NULL DEFAULT 'manual',
  plantilla_id INT,
  pem DECIMAL(14,2) NOT NULL DEFAULT 0,
  gg_pct DECIMAL(14,2) NOT NULL DEFAULT 13,
  bi_pct DECIMAL(14,2) NOT NULL DEFAULT 6,
  indirectos_pct DECIMAL(14,2) NOT NULL DEFAULT 0,
  margen_pct DECIMAL(14,2) NOT NULL DEFAULT 0,
  pec DECIMAL(14,2) NOT NULL DEFAULT 0,
  valido_hasta TEXT,
  estado VARCHAR(191) NOT NULL DEFAULT 'borrador',
  version INT NOT NULL DEFAULT 1,
  parent_id INT,
  resumen_ia TEXT,
  notas TEXT,
  created_by INT NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_go_pre_estado (estado),
  KEY idx_go_pre_cli (client_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS hue_presupuesto_capitulos (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  presupuesto_id INT NOT NULL,
  codigo VARCHAR(191) NOT NULL DEFAULT '',
  nombre TEXT NOT NULL,
  orden INT NOT NULL DEFAULT 100,
  KEY idx_go_cap_pre (presupuesto_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS hue_presupuesto_partidas (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  presupuesto_id INT NOT NULL,
  capitulo_id INT NOT NULL,
  codigo VARCHAR(191) NOT NULL DEFAULT '',
  descripcion TEXT NOT NULL,
  unidad VARCHAR(191) NOT NULL DEFAULT 'ud',
  cantidad DECIMAL(14,2) NOT NULL DEFAULT 1,
  precio_material DECIMAL(14,2) NOT NULL DEFAULT 0,
  precio_mano_obra DECIMAL(14,2) NOT NULL DEFAULT 0,
  precio_indirecto DECIMAL(14,2) NOT NULL DEFAULT 0,
  precio_unitario DECIMAL(14,2) NOT NULL DEFAULT 0,
  importe DECIMAL(14,2) NOT NULL DEFAULT 0,
  material_id INT,
  proveedor_id INT,
  categoria_mo TEXT,
  horas_mo DECIMAL(14,2) NOT NULL DEFAULT 0,
  rendimiento TEXT,
  fuente_precio VARCHAR(191) NOT NULL DEFAULT 'manual',
  orden INT NOT NULL DEFAULT 100,
  KEY idx_go_par_pre (presupuesto_id),
  KEY idx_go_par_cap (capitulo_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS hue_precios (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  codigo VARCHAR(191) NOT NULL,
  descripcion TEXT NOT NULL,
  unidad VARCHAR(191) NOT NULL DEFAULT 'ud',
  precio_base DECIMAL(14,2) NOT NULL DEFAULT 0,
  fuente VARCHAR(191) NOT NULL DEFAULT 'propio',
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_go_precios_cod (codigo)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS hue_obras (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  numero VARCHAR(191) NOT NULL UNIQUE,
  nombre TEXT NOT NULL,
  client_id INT NOT NULL,
  tipo_obra VARCHAR(191) NOT NULL DEFAULT 'reforma_integral',
  presupuesto_id INT,
  direccion TEXT,
  geolocalizacion TEXT,
  fecha_inicio TEXT,
  fecha_fin_prevista TEXT,
  fecha_fin_real TEXT,
  jefe_obra_id INT,
  estado VARCHAR(191) NOT NULL DEFAULT 'planificacion',
  progreso_pct DECIMAL(14,2) NOT NULL DEFAULT 0,
  importe_contratado DECIMAL(14,2) NOT NULL DEFAULT 0,
  umbral_desviacion_pct DECIMAL(14,2) NOT NULL DEFAULT 10,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_go_obras_estado (estado),
  KEY idx_go_obras_cli (client_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS hue_crono_tareas (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  obra_id INT NOT NULL,
  nombre TEXT NOT NULL,
  fecha_inicio TEXT NOT NULL,
  fecha_fin TEXT NOT NULL,
  dependencia_id INT,
  responsable TEXT,
  progreso_pct DECIMAL(14,2) NOT NULL DEFAULT 0,
  es_hito INT NOT NULL DEFAULT 0,
  orden INT NOT NULL DEFAULT 100,
  KEY idx_go_crono_obra (obra_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS hue_tareas (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  obra_id INT NOT NULL,
  titulo TEXT NOT NULL,
  descripcion TEXT,
  responsable_id INT,
  prioridad VARCHAR(191) NOT NULL DEFAULT 'media',
  fecha_limite TEXT,
  estado VARCHAR(191) NOT NULL DEFAULT 'pendiente',
  recursos TEXT,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_go_tareas_obra (obra_id, estado)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS hue_subcontratas (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  obra_id INT NOT NULL,
  proveedor_id INT NOT NULL,
  tipo_trabajo TEXT NOT NULL,
  importe DECIMAL(14,2) NOT NULL DEFAULT 0,
  estado VARCHAR(191) NOT NULL DEFAULT 'activa',
  puntualidad INT,
  calidad INT,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_go_sub_obra (obra_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS hue_subcontrata_hitos (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  subcontrata_id INT NOT NULL,
  concepto TEXT NOT NULL,
  importe DECIMAL(14,2) NOT NULL DEFAULT 0,
  fecha TEXT,
  pagado INT NOT NULL DEFAULT 0,
  pagado_at TEXT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS hue_documentos (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  obra_id INT NOT NULL,
  nombre TEXT NOT NULL,
  tipo VARCHAR(191) NOT NULL DEFAULT 'otro',
  version INT NOT NULL DEFAULT 1,
  file_name TEXT,
  notas TEXT,
  visible_cliente INT NOT NULL DEFAULT 0,
  uploaded_by INT NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_go_docs_obra (obra_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS hue_incidencias (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  numero VARCHAR(191) NOT NULL UNIQUE,
  ambito VARCHAR(191) NOT NULL DEFAULT 'obra',
  obra_id INT,
  client_id INT,
  tipo VARCHAR(191) NOT NULL DEFAULT 'otro',
  titulo TEXT NOT NULL,
  descripcion TEXT,
  evidencias TEXT,
  geolocalizacion TEXT,
  responsable_id INT,
  estado VARCHAR(191) NOT NULL DEFAULT 'abierta',
  fecha_limite TEXT,
  fecha_resolucion TEXT,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_go_inc_ambito (ambito, estado),
  KEY idx_go_inc_obra (obra_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS hue_incidencia_acciones (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  incidencia_id INT NOT NULL,
  accion TEXT NOT NULL,
  user_id INT NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS hue_certificaciones (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  numero VARCHAR(191) NOT NULL UNIQUE,
  obra_id INT NOT NULL,
  fase TEXT NOT NULL,
  pct_completado DECIMAL(14,2) NOT NULL DEFAULT 0,
  importe DECIMAL(14,2) NOT NULL DEFAULT 0,
  evidencias TEXT,
  factura_id INT,
  factura_ref VARCHAR(191),
  facturada_at VARCHAR(191),
  estado VARCHAR(191) NOT NULL DEFAULT 'emitida',
  fecha TEXT NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_go_cert_obra (obra_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS hue_facturas (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  numero VARCHAR(191) NOT NULL UNIQUE,
  direccion VARCHAR(191) NOT NULL DEFAULT 'emitida',
  client_id INT,
  proveedor_id INT,
  obra_id INT,
  certificacion_id INT,
  pedido_id INT,
  concepto TEXT,
  base DECIMAL(14,2) NOT NULL DEFAULT 0,
  iva_pct DECIMAL(14,2) NOT NULL DEFAULT 21,
  iva DECIMAL(14,2) NOT NULL DEFAULT 0,
  total DECIMAL(14,2) NOT NULL DEFAULT 0,
  forma_pago VARCHAR(191) NOT NULL DEFAULT 'transferencia',
  condicion_pago TEXT,
  estado VARCHAR(191) NOT NULL DEFAULT 'emitida',
  fecha TEXT NOT NULL,
  vencimiento TEXT,
  pagada_at TEXT,
  rectifica_id INT,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_go_fac_dir (direccion, estado),
  KEY idx_go_fac_obra (obra_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS hue_tesoreria (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  tipo VARCHAR(191) NOT NULL DEFAULT 'cobro',
  concepto TEXT NOT NULL,
  importe DECIMAL(14,2) NOT NULL DEFAULT 0,
  fecha_prevista VARCHAR(191) NOT NULL,
  fecha_real TEXT,
  estado VARCHAR(191) NOT NULL DEFAULT 'previsto',
  obra_id INT,
  factura_id INT,
  client_id INT,
  certificacion_id INT,
  factura_ref VARCHAR(191),
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_go_tes_estado (estado, fecha_prevista)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS hue_avales (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  tipo VARCHAR(191) NOT NULL DEFAULT 'aval',
  concepto TEXT NOT NULL,
  entidad TEXT,
  importe DECIMAL(14,2) NOT NULL DEFAULT 0,
  obra_id INT,
  fecha_vencimiento TEXT,
  estado VARCHAR(191) NOT NULL DEFAULT 'activo',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS hue_costes (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  obra_id INT NOT NULL,
  partida_id INT,
  categoria VARCHAR(191) NOT NULL DEFAULT 'otros',
  origen VARCHAR(191) NOT NULL DEFAULT 'manual',
  origen_id INT,
  concepto TEXT NOT NULL,
  importe DECIMAL(14,2) NOT NULL DEFAULT 0,
  fecha TEXT NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_go_costes_obra (obra_id, categoria),
  UNIQUE KEY uq_go_costes_origen (origen, origen_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS hue_trabajadores (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  nombre TEXT NOT NULL,
  categoria VARCHAR(191) NOT NULL DEFAULT 'peon',
  coste_hora DECIMAL(14,2) NOT NULL DEFAULT 0,
  telefono TEXT,
  email TEXT,
  estado VARCHAR(191) NOT NULL DEFAULT 'activo',
  fecha_alta TEXT,
  es_jefe_obra INT NOT NULL DEFAULT 0,
  user_id INT,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_go_trab_estado (estado, categoria)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS hue_categorias (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  nombre VARCHAR(191) NOT NULL UNIQUE,
  label TEXT NOT NULL,
  coste_hora_convenio DECIMAL(14,2) NOT NULL DEFAULT 0,
  coste_hora_real DECIMAL(14,2),
  rendimiento_ref DECIMAL(14,2),
  justificacion_ajuste TEXT,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


CREATE TABLE IF NOT EXISTS hue_partes (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  trabajador_id INT NOT NULL,
  obra_id INT NOT NULL,
  fecha VARCHAR(191) NOT NULL,
  tareas TEXT,
  horas DECIMAL(14,2) NOT NULL DEFAULT 0,
  materiales TEXT,
  observaciones TEXT,
  estado VARCHAR(191) NOT NULL DEFAULT 'pendiente',
  sync_uid VARCHAR(191) UNIQUE,
  validado_by INT,
  validado_at TEXT,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_go_partes_obra (obra_id, fecha)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS hue_ausencias (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  trabajador_id INT NOT NULL,
  tipo VARCHAR(191) NOT NULL DEFAULT 'vacaciones',
  fecha_inicio VARCHAR(191) NOT NULL,
  fecha_fin TEXT NOT NULL,
  turno TEXT,
  notas TEXT,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_go_aus_trab (trabajador_id, fecha_inicio)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS hue_epis (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  trabajador_id INT NOT NULL,
  epi TEXT NOT NULL,
  fecha_entrega TEXT NOT NULL,
  notas TEXT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS hue_prl (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  trabajador_id INT NOT NULL,
  formacion TEXT NOT NULL,
  estado VARCHAR(191) NOT NULL DEFAULT 'vigente',
  fecha TEXT,
  fecha_caducidad TEXT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS hue_proveedores (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  nombre TEXT NOT NULL,
  razon_social TEXT,
  nif TEXT,
  telefono TEXT,
  email TEXT,
  condiciones_pago TEXT,
  puntualidad INT NOT NULL DEFAULT 3,
  calidad INT NOT NULL DEFAULT 3,
  estado VARCHAR(191) NOT NULL DEFAULT 'activo',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS hue_materiales (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  codigo VARCHAR(191) NOT NULL UNIQUE,
  nombre TEXT NOT NULL,
  categoria VARCHAR(191) NOT NULL DEFAULT 'general',
  unidad VARCHAR(191) NOT NULL DEFAULT 'ud',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS hue_tarifas (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  material_id INT NOT NULL,
  proveedor_id INT NOT NULL,
  precio DECIMAL(14,2) NOT NULL DEFAULT 0,
  unidad VARCHAR(191) NOT NULL DEFAULT 'ud',
  preferido INT NOT NULL DEFAULT 0,
  fecha_actualizacion DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE (material_id, proveedor_id),
  KEY idx_go_tarifas_mat (material_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS hue_tarifa_historial (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  tarifa_id INT NOT NULL,
  precio_anterior DECIMAL(14,2),
  precio_nuevo DECIMAL(14,2) NOT NULL,
  fecha DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS hue_pedidos (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  numero VARCHAR(191) NOT NULL UNIQUE,
  proveedor_id INT NOT NULL,
  obra_id INT,
  presupuesto_id INT,
  origen VARCHAR(191) NOT NULL DEFAULT 'manual',
  estado VARCHAR(191) NOT NULL DEFAULT 'borrador',
  importe DECIMAL(14,2) NOT NULL DEFAULT 0,
  fecha TEXT NOT NULL,
  recibido_at TEXT,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_go_ped_estado (estado),
  KEY idx_go_ped_obra (obra_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS hue_pedido_lineas (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  pedido_id INT NOT NULL,
  material_id INT,
  descripcion TEXT NOT NULL,
  cantidad DECIMAL(14,2) NOT NULL DEFAULT 1,
  precio DECIMAL(14,2) NOT NULL DEFAULT 0,
  importe DECIMAL(14,2) NOT NULL DEFAULT 0,
  recibido INT NOT NULL DEFAULT 0,
  KEY idx_go_pedlin_ped (pedido_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS hue_riesgos (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  obra_id INT NOT NULL,
  tipo VARCHAR(191) NOT NULL DEFAULT 'retraso',
  nivel VARCHAR(191) NOT NULL DEFAULT 'medio',
  probabilidad DECIMAL(14,2) NOT NULL DEFAULT 0,
  descripcion TEXT NOT NULL,
  recomendacion TEXT,
  estado VARCHAR(191) NOT NULL DEFAULT 'activo',
  gestionado_by INT,
  gestionado_at TEXT,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_go_riesgos_obra (obra_id, estado)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS hue_paneles (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL DEFAULT 1,
  nombre TEXT NOT NULL,
  widgets_json TEXT NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS hue_catalogo (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  codigo VARCHAR(191) NOT NULL UNIQUE,
  descripcion TEXT NOT NULL,
  unidad VARCHAR(191) NOT NULL DEFAULT 'ud',
  precio DECIMAL(14,2) NOT NULL DEFAULT 0,
  categoria VARCHAR(191) NOT NULL DEFAULT 'general',
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Categorías de material del catálogo/tarifas (hue_catalogo.categoria,
-- hue_materiales.categoria). nombre es la clave estable referenciada por esas
-- columnas: gestionable desde Catálogo de precios (crear/editar/eliminar).
CREATE TABLE IF NOT EXISTS hue_categorias_material (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  nombre VARCHAR(191) NOT NULL UNIQUE,
  label VARCHAR(191) NOT NULL,
  color VARCHAR(32) NOT NULL DEFAULT 'slate',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT IGNORE INTO hue_categorias_material (nombre, label, color) VALUES
  ('estructura',     'Estructura',     'indigo'),
  ('albanileria',    'Albañilería',    'orange'),
  ('fontaneria',     'Fontanería',     'sky'),
  ('electricidad',   'Electricidad',   'amber'),
  ('carpinteria',    'Carpintería',    'teal'),
  ('pintura',        'Pintura',        'fuchsia'),
  ('aislamiento',    'Aislamiento',    'violet'),
  ('revestimientos', 'Revestimientos', 'lime'),
  ('general',        'General',        'slate');

CREATE TABLE IF NOT EXISTS hue_plantillas (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  nombre TEXT NOT NULL,
  tipo_obra VARCHAR(191) NOT NULL DEFAULT 'reforma_integral',
  gg_pct DECIMAL(14,2) NOT NULL DEFAULT 13,
  bi_pct DECIMAL(14,2) NOT NULL DEFAULT 6,
  indirectos_pct DECIMAL(14,2) NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS hue_plantilla_partidas (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  plantilla_id INT NOT NULL,
  capitulo VARCHAR(191) NOT NULL DEFAULT 'General',
  codigo VARCHAR(191) NOT NULL DEFAULT '',
  descripcion TEXT NOT NULL,
  unidad VARCHAR(191) NOT NULL DEFAULT 'ud',
  cantidad_ref DECIMAL(14,2) NOT NULL DEFAULT 1,
  categoria_mo TEXT,
  horas_mo DECIMAL(14,2) NOT NULL DEFAULT 0,
  material_id INT,
  orden INT NOT NULL DEFAULT 100,
  KEY idx_go_pltpar_plt (plantilla_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ── Datos maestros / reference data (necesarios para operar, NO son datos demo) ──
-- Categorías de oficio del convenio de construcción con su coste/hora de convenio.
-- coste_hora_real queda NULL hasta que el job lo calcule desde fichajes reales.
-- Idempotente (nombre es UNIQUE): reinstalar no duplica.
INSERT IGNORE INTO hue_categorias (nombre, label, coste_hora_convenio, coste_hora_real) VALUES
  ('oficial_1a',   'Oficial 1ª',   24.50, NULL),
  ('oficial_2a',   'Oficial 2ª',   22.10, NULL),
  ('peon',         'Peón',         19.80, NULL),
  ('electricista', 'Electricista', 26.00, NULL),
  ('fontanero',    'Fontanero',    25.50, NULL),
  ('encargado',    'Encargado',    29.00, NULL),
  ('alicatador',   'Alicatador',   24.00, NULL),
  ('pintor',       'Pintor',       22.50, NULL);

-- ---- admin.install.mysql.sql ----
-- huerta_erp · Administración (RRHH, nóminas, documentos, evaluaciones). Maestro de personas: hue_trabajadores.
-- Paridad estricta con admin.install.sqlite.sql. Sin punto y coma dentro de literales.

-- Datos laborales ampliados 1:1 con hue_trabajadores (DNI, contrato, prueba, nacimiento, línea para no técnicos)
CREATE TABLE IF NOT EXISTS hue_rrhh_fichas (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  trabajador_id INT NOT NULL,
  dni VARCHAR(20),
  num_ss VARCHAR(40),
  fecha_nacimiento DATE,
  puesto VARCHAR(120),
  linea VARCHAR(20),
  tipo_contrato VARCHAR(30) NOT NULL DEFAULT 'indefinido',
  jornada VARCHAR(20) NOT NULL DEFAULT 'completa',
  fecha_fin_contrato DATE,
  fecha_fin_prueba DATE,
  fecha_baja DATE,
  motivo_baja VARCHAR(190),
  notas TEXT,
  updated_by INT,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_hue_rrhh_fichas_trab (trabajador_id),
  KEY ix_hue_rrhh_fichas_dni (dni)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Nóminas mensuales (fuente de COSTE REAL de personal para la rentabilidad). Importes en céntimos.
CREATE TABLE IF NOT EXISTS hue_nominas (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  trabajador_id INT NOT NULL,
  periodo VARCHAR(7) NOT NULL,
  tipo VARCHAR(20) NOT NULL DEFAULT 'mensual',
  bruto_cents BIGINT NOT NULL DEFAULT 0,
  ss_trabajador_cents BIGINT NOT NULL DEFAULT 0,
  irpf_cents BIGINT NOT NULL DEFAULT 0,
  neto_cents BIGINT NOT NULL DEFAULT 0,
  ss_empresa_cents BIGINT NOT NULL DEFAULT 0,
  otros_costes_cents BIGINT NOT NULL DEFAULT 0,
  coste_empresa_cents BIGINT NOT NULL DEFAULT 0,
  horas_extra DECIMAL(10,2) NOT NULL DEFAULT 0,
  horas_extra_cents BIGINT NOT NULL DEFAULT 0,
  dietas_cents BIGINT NOT NULL DEFAULT 0,
  pdf_ruta VARCHAR(190),
  pdf_nombre VARCHAR(190),
  origen VARCHAR(20) NOT NULL DEFAULT 'manual',
  notas TEXT,
  created_by INT,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_hue_nominas (trabajador_id, periodo, tipo),
  KEY ix_hue_nominas_periodo (periodo)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Documentos del trabajador (contrato, nómina, DNI, certificado, PRL, otros) con caducidad
CREATE TABLE IF NOT EXISTS hue_rrhh_documentos (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  trabajador_id INT NOT NULL,
  tipo VARCHAR(20) NOT NULL DEFAULT 'otro',
  nombre VARCHAR(190) NOT NULL,
  ruta VARCHAR(190) NOT NULL,
  fichero VARCHAR(190),
  mime VARCHAR(120),
  size_bytes INT NOT NULL DEFAULT 0,
  periodo VARCHAR(7),
  fecha_caducidad DATE,
  notas TEXT,
  subido_por INT,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY ix_hue_rrhh_docs_trab (trabajador_id, tipo),
  KEY ix_hue_rrhh_docs_cad (fecha_caducidad)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Evaluaciones de desempeño + objetivos
CREATE TABLE IF NOT EXISTS hue_evaluaciones (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  trabajador_id INT NOT NULL,
  evaluador_user_id INT,
  evaluador_nombre VARCHAR(160),
  fecha DATE NOT NULL,
  periodo VARCHAR(60) NOT NULL,
  puntuacion INT NOT NULL DEFAULT 5,
  comentarios TEXT,
  plan_mejora TEXT,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY ix_hue_evaluaciones_trab (trabajador_id, fecha)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS hue_evaluacion_objetivos (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  evaluacion_id INT NOT NULL,
  titulo VARCHAR(255) NOT NULL,
  estado VARCHAR(20) NOT NULL DEFAULT 'parcial',
  orden INT NOT NULL DEFAULT 0,
  KEY ix_hue_eval_obj_eval (evaluacion_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---- contabilidad.install.mysql.sql ----
CREATE TABLE IF NOT EXISTS hue_gastos_generales (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  fecha DATE NOT NULL,
  categoria VARCHAR(40) NOT NULL DEFAULT 'otros',
  proveedor VARCHAR(191),
  concepto VARCHAR(255) NOT NULL,
  num_factura VARCHAR(80),
  base_cents BIGINT NOT NULL DEFAULT 0,
  iva_pct DECIMAL(6,2) NOT NULL DEFAULT 21,
  iva_cents BIGINT NOT NULL DEFAULT 0,
  total_cents BIGINT NOT NULL DEFAULT 0,
  pagado TINYINT NOT NULL DEFAULT 0,
  fecha_pago DATE,
  notas TEXT,
  created_by INT,
  created_at DATETIME,
  updated_at DATETIME,
  KEY ix_hue_gg_fecha (fecha),
  KEY ix_hue_gg_categoria (categoria, fecha)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---- demo.install.mysql.sql ----
-- huerta_erp · Datos de demostración: registro exacto de lo sembrado (tabla + id, clave o valor previo) para borrarlo sin rastro.
-- Paridad estricta con demo.install.sqlite.sql. Sin punto y coma dentro de literales.
CREATE TABLE IF NOT EXISTS tec_demo_registro (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    tabla VARCHAR(64) NOT NULL,
    registro_id INT NOT NULL DEFAULT 0,
    clave VARCHAR(190),
    accion VARCHAR(20) NOT NULL DEFAULT 'insert',
    datos TEXT,
    created_at DATETIME,
    KEY ix_tec_demo_reg_tabla (tabla, registro_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

