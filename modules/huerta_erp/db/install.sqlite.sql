-- Módulo tecnicos: instalación (sqlite). Generado desde una única definición: mantener paridad con el otro driver.
-- Troceo del core: una sentencia por cada ";" a final de línea. No usar ";" dentro de literales.

CREATE TABLE IF NOT EXISTS tec_ajustes (
    clave TEXT PRIMARY KEY,
    valor TEXT,
    updated_at TEXT
);

CREATE TABLE IF NOT EXISTS tec_zonas (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    nombre TEXT NOT NULL,
    color TEXT,
    codigos_postales TEXT,
    centro_lat REAL,
    centro_lng REAL,
    activo INTEGER NOT NULL DEFAULT 1,
    notas TEXT,
    created_at TEXT,
    updated_at TEXT
);

CREATE TABLE IF NOT EXISTS tec_operadoras (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    codigo TEXT NOT NULL,
    nombre TEXT NOT NULL,
    linea TEXT NOT NULL DEFAULT 'fibra',
    color TEXT,
    portal_url TEXT,
    conector TEXT NOT NULL DEFAULT 'manual',
    api_base_url TEXT,
    api_auth TEXT NOT NULL DEFAULT 'none',
    api_usuario TEXT,
    api_secreto_enc TEXT,
    api_endpoint_ordenes TEXT,
    api_endpoint_cerradas TEXT,
    api_mapeo_json TEXT,
    api_por_tecnico INTEGER NOT NULL DEFAULT 0,
    webhook_secret TEXT,
    sync_cada_min INTEGER NOT NULL DEFAULT 15,
    ultima_sync_at TEXT,
    ultima_sync_estado TEXT,
    ultima_sync_msg TEXT,
    activo INTEGER NOT NULL DEFAULT 1,
    notas TEXT,
    created_at TEXT,
    updated_at TEXT,
    UNIQUE (codigo)
);

CREATE TABLE IF NOT EXISTS tec_comercializadoras (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    codigo TEXT NOT NULL,
    nombre TEXT NOT NULL,
    grupo TEXT,
    color TEXT,
    color_texto TEXT,
    prefijos TEXT,
    activo INTEGER NOT NULL DEFAULT 1,
    orden INTEGER NOT NULL DEFAULT 0,
    created_at TEXT,
    updated_at TEXT,
    UNIQUE (codigo)
);

CREATE TABLE IF NOT EXISTS tec_tecnicos (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    codigo TEXT,
    nombre TEXT NOT NULL,
    apellidos TEXT,
    dni TEXT,
    telefono TEXT,
    email TEXT,
    user_id INTEGER,
    trabajador_id INTEGER,
    zona_id INTEGER,
    vehiculo_id INTEGER,
    centro TEXT,
    linea TEXT NOT NULL DEFAULT 'fibra',
    gremios TEXT,
    tipo_contrato TEXT NOT NULL DEFAULT 'plantilla',
    modalidad_pago TEXT NOT NULL DEFAULT 'fijo',
    coste_mensual_cents INTEGER NOT NULL DEFAULT 0,
    coste_hora_cents INTEGER NOT NULL DEFAULT 0,
    objetivo_puntos_dia REAL,
    color TEXT,
    fecha_alta TEXT,
    fecha_baja TEXT,
    estado TEXT NOT NULL DEFAULT 'activo',
    last_lat REAL,
    last_lng REAL,
    last_pos_at TEXT,
    last_pos_fuente TEXT,
    notas TEXT,
    created_at TEXT,
    updated_at TEXT
);
CREATE INDEX IF NOT EXISTS ix_tec_tecnicos_user ON tec_tecnicos (user_id);
CREATE INDEX IF NOT EXISTS ix_tec_tecnicos_estado ON tec_tecnicos (estado);

CREATE TABLE IF NOT EXISTS tec_credenciales (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    tecnico_id INTEGER NOT NULL,
    operadora_id INTEGER NOT NULL,
    usuario TEXT,
    password_enc TEXT,
    id_externo TEXT,
    notas TEXT,
    updated_by INTEGER,
    updated_at TEXT,
    UNIQUE (tecnico_id, operadora_id)
);

CREATE TABLE IF NOT EXISTS tec_actividades (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    operadora_id INTEGER,
    linea TEXT NOT NULL DEFAULT 'fibra',
    codigo TEXT NOT NULL,
    descripcion TEXT NOT NULL,
    grupo TEXT NOT NULL DEFAULT 'otros',
    columna_hoja TEXT,
    puntos REAL,
    precio_cents INTEGER NOT NULL DEFAULT 0,
    precio_festivo_cents INTEGER NOT NULL DEFAULT 0,
    pago_tecnico_cents INTEGER NOT NULL DEFAULT 0,
    unidad TEXT NOT NULL DEFAULT 'ud',
    activo INTEGER NOT NULL DEFAULT 1,
    orden INTEGER NOT NULL DEFAULT 0,
    created_at TEXT,
    updated_at TEXT
);
CREATE INDEX IF NOT EXISTS ix_tec_actividades_codigo ON tec_actividades (codigo);
CREATE INDEX IF NOT EXISTS ix_tec_actividades_operadora ON tec_actividades (operadora_id);

CREATE TABLE IF NOT EXISTS tec_mapeo_tipos (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    operadora_id INTEGER,
    texto_origen TEXT NOT NULL,
    actividad_id INTEGER NOT NULL,
    created_at TEXT
);
CREATE INDEX IF NOT EXISTS ix_tec_mapeo_texto ON tec_mapeo_tipos (texto_origen);

CREATE TABLE IF NOT EXISTS tec_ordenes (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    operadora_id INTEGER NOT NULL,
    linea TEXT NOT NULL DEFAULT 'fibra',
    tecnico_id INTEGER,
    codigo_externo TEXT NOT NULL,
    comercializadora_id INTEGER,
    marca TEXT,
    tipo_trabajo TEXT,
    actividad_id INTEGER,
    fecha TEXT NOT NULL,
    franja_inicio TEXT,
    franja_fin TEXT,
    cliente_nombre TEXT,
    direccion TEXT,
    codigo_postal TEXT,
    poblacion TEXT,
    provincia TEXT,
    telefono TEXT,
    email TEXT,
    lat REAL,
    lng REAL,
    zona_id INTEGER,
    estado TEXT NOT NULL DEFAULT 'pendiente',
    estado_origen TEXT,
    cerrada_at TEXT,
    gremio TEXT,
    prioridad TEXT NOT NULL DEFAULT 'normal',
    sla_contacto_at TEXT,
    sla_resolucion_at TEXT,
    contactado_at TEXT,
    cita_at TEXT,
    cobertura TEXT,
    presupuesto_estado TEXT NOT NULL DEFAULT 'no_requiere',
    presupuesto_importe_cents INTEGER NOT NULL DEFAULT 0,
    conforme_nombre TEXT,
    conforme_dni TEXT,
    firma_path TEXT,
    horas_total REAL NOT NULL DEFAULT 0,
    importe_total_cents INTEGER NOT NULL DEFAULT 0,
    coste_total_cents INTEGER NOT NULL DEFAULT 0,
    certificada_periodo TEXT,
    observaciones TEXT,
    origen TEXT NOT NULL DEFAULT 'manual',
    importacion_id INTEGER,
    payload_json TEXT,
    produccion_generada INTEGER NOT NULL DEFAULT 0,
    created_at TEXT,
    updated_at TEXT,
    UNIQUE (operadora_id, codigo_externo)
);
CREATE INDEX IF NOT EXISTS ix_tec_ordenes_fecha ON tec_ordenes (fecha);
CREATE INDEX IF NOT EXISTS ix_tec_ordenes_tecnico ON tec_ordenes (tecnico_id, fecha);
CREATE INDEX IF NOT EXISTS ix_tec_ordenes_estado ON tec_ordenes (estado);
CREATE INDEX IF NOT EXISTS ix_tec_ordenes_com ON tec_ordenes (comercializadora_id);

CREATE TABLE IF NOT EXISTS tec_orden_visitas (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    orden_id INTEGER NOT NULL,
    tecnico_id INTEGER,
    fecha TEXT NOT NULL,
    hora_inicio TEXT,
    hora_fin TEXT,
    horas REAL NOT NULL DEFAULT 0,
    resultado TEXT,
    lat REAL,
    lng REAL,
    notas TEXT,
    created_by INTEGER,
    created_at TEXT
);
CREATE INDEX IF NOT EXISTS ix_tec_ovis_orden ON tec_orden_visitas (orden_id);

CREATE TABLE IF NOT EXISTS tec_orden_partidas (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    orden_id INTEGER NOT NULL,
    tipo TEXT NOT NULL DEFAULT 'material',
    actividad_id INTEGER,
    articulo_id INTEGER,
    descripcion TEXT NOT NULL,
    cantidad REAL NOT NULL DEFAULT 1,
    precio_cents INTEGER NOT NULL DEFAULT 0,
    coste_cents INTEGER NOT NULL DEFAULT 0,
    facturable INTEGER NOT NULL DEFAULT 1,
    created_by INTEGER,
    created_at TEXT
);
CREATE INDEX IF NOT EXISTS ix_tec_opart_orden ON tec_orden_partidas (orden_id);

CREATE TABLE IF NOT EXISTS tec_orden_adjuntos (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    orden_id INTEGER NOT NULL,
    tipo TEXT NOT NULL DEFAULT 'foto',
    ruta TEXT NOT NULL,
    nombre TEXT,
    mime TEXT,
    created_by INTEGER,
    created_at TEXT
);
CREATE INDEX IF NOT EXISTS ix_tec_oadj_orden ON tec_orden_adjuntos (orden_id);

CREATE TABLE IF NOT EXISTS tec_produccion (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    tecnico_id INTEGER NOT NULL,
    fecha TEXT NOT NULL,
    operadora_id INTEGER,
    orden_id INTEGER,
    codigo_orden TEXT,
    actividad_id INTEGER NOT NULL,
    cantidad REAL NOT NULL DEFAULT 1,
    festivo INTEGER NOT NULL DEFAULT 0,
    puntos REAL,
    importe_cents INTEGER NOT NULL DEFAULT 0,
    pago_tecnico_cents INTEGER NOT NULL DEFAULT 0,
    origen TEXT NOT NULL DEFAULT 'manual',
    estado TEXT NOT NULL DEFAULT 'pendiente',
    validado_por INTEGER,
    validado_at TEXT,
    motivo_rechazo TEXT,
    notas TEXT,
    created_by INTEGER,
    created_at TEXT,
    updated_at TEXT
);
CREATE INDEX IF NOT EXISTS ix_tec_produccion_tf ON tec_produccion (tecnico_id, fecha);
CREATE INDEX IF NOT EXISTS ix_tec_produccion_fecha ON tec_produccion (fecha);
CREATE INDEX IF NOT EXISTS ix_tec_produccion_orden ON tec_produccion (codigo_orden);

CREATE TABLE IF NOT EXISTS tec_importaciones (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    tipo TEXT NOT NULL,
    operadora_id INTEGER,
    periodo TEXT,
    fichero TEXT,
    filas INTEGER NOT NULL DEFAULT 0,
    filas_ok INTEGER NOT NULL DEFAULT 0,
    filas_error INTEGER NOT NULL DEFAULT 0,
    resumen_json TEXT,
    usuario_id INTEGER,
    created_at TEXT
);
CREATE INDEX IF NOT EXISTS ix_tec_importaciones_periodo ON tec_importaciones (periodo);

CREATE TABLE IF NOT EXISTS tec_liquidacion_lineas (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    importacion_id INTEGER NOT NULL,
    operadora_id INTEGER,
    periodo TEXT NOT NULL,
    operadora_texto TEXT,
    tipo_mov TEXT,
    contrata TEXT,
    centro TEXT,
    codigo_servicio TEXT,
    descripcion TEXT,
    cantidad REAL,
    extra_festivo REAL,
    cantidad_total REAL,
    importe_cents INTEGER,
    actividad_id INTEGER
);
CREATE INDEX IF NOT EXISTS ix_tec_liq_periodo ON tec_liquidacion_lineas (periodo, codigo_servicio);
CREATE INDEX IF NOT EXISTS ix_tec_liq_import ON tec_liquidacion_lineas (importacion_id);

CREATE TABLE IF NOT EXISTS tec_turnos (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    tecnico_id INTEGER NOT NULL,
    fecha TEXT NOT NULL,
    tipo TEXT NOT NULL DEFAULT 'manana',
    hora_inicio TEXT,
    hora_fin TEXT,
    zona_id INTEGER,
    notas TEXT,
    created_at TEXT,
    updated_at TEXT,
    UNIQUE (tecnico_id, fecha)
);

CREATE TABLE IF NOT EXISTS tec_posiciones (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    tecnico_id INTEGER NOT NULL,
    ts TEXT NOT NULL,
    lat REAL NOT NULL,
    lng REAL NOT NULL,
    precision_m INTEGER,
    fuente TEXT NOT NULL DEFAULT 'app'
);
CREATE INDEX IF NOT EXISTS ix_tec_posiciones_tt ON tec_posiciones (tecnico_id, ts);

CREATE TABLE IF NOT EXISTS tec_almacenes (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    nombre TEXT NOT NULL,
    tipo TEXT NOT NULL DEFAULT 'principal',
    vehiculo_id INTEGER,
    tecnico_id INTEGER,
    direccion TEXT,
    activo INTEGER NOT NULL DEFAULT 1,
    notas TEXT,
    created_at TEXT,
    updated_at TEXT
);
CREATE INDEX IF NOT EXISTS ix_tec_almacenes_tec ON tec_almacenes (tecnico_id);

CREATE TABLE IF NOT EXISTS tec_articulos (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    codigo TEXT NOT NULL,
    nombre TEXT NOT NULL,
    categoria TEXT NOT NULL DEFAULT 'material',
    serializado INTEGER NOT NULL DEFAULT 0,
    unidad TEXT NOT NULL DEFAULT 'ud',
    stock_minimo REAL,
    coste_cents INTEGER NOT NULL DEFAULT 0,
    propiedad TEXT NOT NULL DEFAULT 'empresa',
    operadora_id INTEGER,
    caducidad_meses INTEGER,
    activo INTEGER NOT NULL DEFAULT 1,
    notas TEXT,
    created_at TEXT,
    updated_at TEXT,
    UNIQUE (codigo)
);

CREATE TABLE IF NOT EXISTS tec_stock (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    almacen_id INTEGER NOT NULL,
    articulo_id INTEGER NOT NULL,
    cantidad REAL NOT NULL DEFAULT 0,
    updated_at TEXT,
    UNIQUE (almacen_id, articulo_id)
);

CREATE TABLE IF NOT EXISTS tec_equipos (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    articulo_id INTEGER NOT NULL,
    numero_serie TEXT NOT NULL,
    mac TEXT,
    estado TEXT NOT NULL DEFAULT 'en_almacen',
    almacen_id INTEGER,
    tecnico_id INTEGER,
    orden_id INTEGER,
    codigo_orden TEXT,
    cliente_ref TEXT,
    instalado_at TEXT,
    notas TEXT,
    created_at TEXT,
    updated_at TEXT,
    UNIQUE (numero_serie)
);
CREATE INDEX IF NOT EXISTS ix_tec_equipos_estado ON tec_equipos (estado);
CREATE INDEX IF NOT EXISTS ix_tec_equipos_almacen ON tec_equipos (almacen_id);
CREATE INDEX IF NOT EXISTS ix_tec_equipos_tecnico ON tec_equipos (tecnico_id);

CREATE TABLE IF NOT EXISTS tec_movimientos (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    tipo TEXT NOT NULL,
    articulo_id INTEGER NOT NULL,
    equipo_id INTEGER,
    cantidad REAL NOT NULL DEFAULT 1,
    almacen_origen_id INTEGER,
    almacen_destino_id INTEGER,
    tecnico_origen_id INTEGER,
    tecnico_destino_id INTEGER,
    orden_id INTEGER,
    codigo_orden TEXT,
    estado TEXT NOT NULL DEFAULT 'confirmado',
    usuario_id INTEGER,
    notas TEXT,
    created_at TEXT,
    confirmado_at TEXT
);
CREATE INDEX IF NOT EXISTS ix_tec_mov_equipo ON tec_movimientos (equipo_id);
CREATE INDEX IF NOT EXISTS ix_tec_mov_fecha ON tec_movimientos (created_at);
CREATE INDEX IF NOT EXISTS ix_tec_mov_estado ON tec_movimientos (estado, tecnico_destino_id);

CREATE TABLE IF NOT EXISTS tec_asignaciones (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    articulo_id INTEGER NOT NULL,
    tecnico_id INTEGER NOT NULL,
    cantidad REAL NOT NULL DEFAULT 1,
    talla TEXT,
    numero_serie TEXT,
    fecha_entrega TEXT,
    fecha_caducidad TEXT,
    fecha_devolucion TEXT,
    estado TEXT NOT NULL DEFAULT 'entregado',
    notas TEXT,
    created_at TEXT,
    updated_at TEXT
);
CREATE INDEX IF NOT EXISTS ix_tec_asig_tecnico ON tec_asignaciones (tecnico_id, estado);

CREATE TABLE IF NOT EXISTS tec_vehiculos (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    matricula TEXT NOT NULL,
    nombre TEXT,
    marca TEXT,
    modelo TEXT,
    anio INTEGER,
    tecnico_id INTEGER,
    almacen_id INTEGER,
    combustible TEXT NOT NULL DEFAULT 'diesel',
    km_actual INTEGER NOT NULL DEFAULT 0,
    itv_fecha TEXT,
    seguro_fecha TEXT,
    revision_fecha TEXT,
    revision_km INTEGER,
    renting_mensual_cents INTEGER NOT NULL DEFAULT 0,
    estado TEXT NOT NULL DEFAULT 'activo',
    notas TEXT,
    created_at TEXT,
    updated_at TEXT,
    UNIQUE (matricula)
);

CREATE TABLE IF NOT EXISTS tec_vehiculo_bloqueos (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    vehiculo_id INTEGER,
    start_at TEXT NOT NULL,
    end_at TEXT NOT NULL,
    motivo TEXT NOT NULL DEFAULT 'taller',
    descripcion TEXT,
    estado TEXT NOT NULL DEFAULT 'activo',
    created_by INTEGER,
    created_at TEXT
);
CREATE INDEX IF NOT EXISTS ix_tec_vbloq_rango ON tec_vehiculo_bloqueos (start_at, end_at);
CREATE INDEX IF NOT EXISTS ix_tec_vbloq_veh ON tec_vehiculo_bloqueos (vehiculo_id, start_at, end_at);

CREATE TABLE IF NOT EXISTS tec_vehiculo_asignaciones (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    vehiculo_id INTEGER NOT NULL,
    tecnico_id INTEGER NOT NULL,
    start_at TEXT NOT NULL,
    end_at TEXT NOT NULL,
    km_salida INTEGER,
    km_llegada INTEGER,
    motivo TEXT,
    estado TEXT NOT NULL DEFAULT 'activa',
    created_by INTEGER,
    created_at TEXT
);
CREATE INDEX IF NOT EXISTS ix_tec_vasig_veh ON tec_vehiculo_asignaciones (vehiculo_id, start_at, end_at);
CREATE INDEX IF NOT EXISTS ix_tec_vasig_tec ON tec_vehiculo_asignaciones (tecnico_id, start_at);

CREATE TABLE IF NOT EXISTS tec_vehiculo_jornadas (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    vehiculo_id INTEGER NOT NULL,
    tecnico_id INTEGER NOT NULL,
    fecha TEXT NOT NULL,
    km_inicio INTEGER,
    km_fin INTEGER,
    entrada_at TEXT,
    salida_at TEXT,
    origen TEXT NOT NULL DEFAULT 'app',
    incidencias TEXT,
    created_by INTEGER,
    created_at TEXT,
    updated_at TEXT,
    UNIQUE (vehiculo_id, tecnico_id, fecha)
);

CREATE TABLE IF NOT EXISTS tec_combustible (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    vehiculo_id INTEGER NOT NULL,
    tecnico_id INTEGER,
    fecha TEXT NOT NULL,
    litros REAL,
    importe_cents INTEGER NOT NULL DEFAULT 0,
    km INTEGER,
    estacion TEXT,
    tarjeta TEXT,
    ticket_path TEXT,
    notas TEXT,
    created_by INTEGER,
    created_at TEXT
);
CREATE INDEX IF NOT EXISTS ix_tec_comb_vf ON tec_combustible (vehiculo_id, fecha);

CREATE TABLE IF NOT EXISTS tec_gastos (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    tecnico_id INTEGER,
    vehiculo_id INTEGER,
    fecha TEXT NOT NULL,
    concepto TEXT NOT NULL DEFAULT 'otro',
    importe_cents INTEGER NOT NULL DEFAULT 0,
    notas TEXT,
    created_by INTEGER,
    created_at TEXT
);
CREATE INDEX IF NOT EXISTS ix_tec_gastos_fecha ON tec_gastos (fecha);

CREATE TABLE IF NOT EXISTS tec_sync_log (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    operadora_id INTEGER,
    inicio TEXT,
    fin TEXT,
    estado TEXT,
    nuevas INTEGER NOT NULL DEFAULT 0,
    actualizadas INTEGER NOT NULL DEFAULT 0,
    cerradas INTEGER NOT NULL DEFAULT 0,
    mensaje TEXT,
    origen TEXT
);
CREATE INDEX IF NOT EXISTS ix_tec_sync_op ON tec_sync_log (operadora_id, inicio);

CREATE TABLE IF NOT EXISTS tec_geocache (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    clave TEXT NOT NULL,
    direccion TEXT,
    lat REAL,
    lng REAL,
    created_at TEXT,
    UNIQUE (clave)
);

CREATE TABLE IF NOT EXISTS tec_log (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    ts TEXT,
    usuario_id INTEGER,
    tecnico_id INTEGER,
    entidad TEXT,
    entidad_id INTEGER,
    accion TEXT,
    detalle TEXT
);
CREATE INDEX IF NOT EXISTS ix_tec_log_ts ON tec_log (ts);

INSERT INTO tec_ajustes (clave, valor, updated_at) SELECT 'esquema_version', '1', datetime('now') WHERE NOT EXISTS (SELECT 1 FROM tec_ajustes WHERE clave = 'esquema_version');
-- Semillas idempotentes (solo si la tabla está vacía o falta la fila).
INSERT INTO tec_operadoras (codigo, nombre, linea, color, conector, api_auth, sync_cada_min, activo, created_at, updated_at) SELECT 'TELECO', 'Teleco', 'ambas', '#2563eb', 'excel', 'none', 15, 1, datetime('now'), datetime('now') FROM tec_ajustes WHERE NOT EXISTS (SELECT 1 FROM tec_operadoras WHERE codigo = 'TELECO') LIMIT 1;
INSERT INTO tec_operadoras (codigo, nombre, linea, color, conector, api_auth, sync_cada_min, activo, created_at, updated_at) SELECT 'OBREMO', 'Obremo', 'fibra', '#f59e0b', 'excel', 'none', 15, 1, datetime('now'), datetime('now') FROM tec_ajustes WHERE NOT EXISTS (SELECT 1 FROM tec_operadoras WHERE codigo = 'OBREMO') LIMIT 1;
INSERT INTO tec_operadoras (codigo, nombre, linea, color, conector, api_auth, sync_cada_min, activo, created_at, updated_at) SELECT 'ENDESA', 'Endesa', 'reformas', '#0ea5e9', 'manual', 'none', 15, 1, datetime('now'), datetime('now') FROM tec_ajustes WHERE NOT EXISTS (SELECT 1 FROM tec_operadoras WHERE codigo = 'ENDESA') LIMIT 1;
INSERT INTO tec_actividades (operadora_id, linea, codigo, descripcion, grupo, columna_hoja, puntos, precio_cents, precio_festivo_cents, pago_tecnico_cents, unidad, activo, orden, created_at, updated_at) SELECT NULL, 'fibra', 'MOI01', 'Inst. Exterior hasta 60m', 'alta', 'ALTA', 0, 0, 0, 0, 'ud', 1, 10, datetime('now'), datetime('now') FROM tec_ajustes WHERE clave = 'esquema_version' AND NOT EXISTS (SELECT 1 FROM tec_actividades WHERE codigo = 'MOI01');
INSERT INTO tec_actividades (operadora_id, linea, codigo, descripcion, grupo, columna_hoja, puntos, precio_cents, precio_festivo_cents, pago_tecnico_cents, unidad, activo, orden, created_at, updated_at) SELECT NULL, 'fibra', 'MOI02', 'Inst. Exterior desde 61m', 'alta', 'ALTA 80', 0, 0, 0, 0, 'ud', 1, 20, datetime('now'), datetime('now') FROM tec_ajustes WHERE clave = 'esquema_version' AND NOT EXISTS (SELECT 1 FROM tec_actividades WHERE codigo = 'MOI02');
INSERT INTO tec_actividades (operadora_id, linea, codigo, descripcion, grupo, columna_hoja, puntos, precio_cents, precio_festivo_cents, pago_tecnico_cents, unidad, activo, orden, created_at, updated_at) SELECT NULL, 'fibra', 'MOI03', 'Inst. Interior hasta 60m', 'alta', '', 0, 0, 0, 0, 'ud', 1, 30, datetime('now'), datetime('now') FROM tec_ajustes WHERE clave = 'esquema_version' AND NOT EXISTS (SELECT 1 FROM tec_actividades WHERE codigo = 'MOI03');
INSERT INTO tec_actividades (operadora_id, linea, codigo, descripcion, grupo, columna_hoja, puntos, precio_cents, precio_festivo_cents, pago_tecnico_cents, unidad, activo, orden, created_at, updated_at) SELECT NULL, 'fibra', 'MOI04', 'Inst. Interior desde 61m', 'alta', '', 0, 0, 0, 0, 'ud', 1, 40, datetime('now'), datetime('now') FROM tec_ajustes WHERE clave = 'esquema_version' AND NOT EXISTS (SELECT 1 FROM tec_actividades WHERE codigo = 'MOI04');
INSERT INTO tec_actividades (operadora_id, linea, codigo, descripcion, grupo, columna_hoja, puntos, precio_cents, precio_festivo_cents, pago_tecnico_cents, unidad, activo, orden, created_at, updated_at) SELECT NULL, 'fibra', 'MOI05', 'Inst. Reutilizada F.O.', 'alta', 'MONT', 0, 0, 0, 0, 'ud', 1, 50, datetime('now'), datetime('now') FROM tec_ajustes WHERE clave = 'esquema_version' AND NOT EXISTS (SELECT 1 FROM tec_actividades WHERE codigo = 'MOI05');
INSERT INTO tec_actividades (operadora_id, linea, codigo, descripcion, grupo, columna_hoja, puntos, precio_cents, precio_festivo_cents, pago_tecnico_cents, unidad, activo, orden, created_at, updated_at) SELECT NULL, 'fibra', 'MOI08', 'Inst. Postes hasta 60m', 'poste', 'POSTE 20-60', 0, 0, 0, 0, 'ud', 1, 60, datetime('now'), datetime('now') FROM tec_ajustes WHERE clave = 'esquema_version' AND NOT EXISTS (SELECT 1 FROM tec_actividades WHERE codigo = 'MOI08');
INSERT INTO tec_actividades (operadora_id, linea, codigo, descripcion, grupo, columna_hoja, puntos, precio_cents, precio_festivo_cents, pago_tecnico_cents, unidad, activo, orden, created_at, updated_at) SELECT NULL, 'fibra', 'MOI09', 'Inst. Postes desde 61m', 'poste', 'POSTE 80-220', 0, 0, 0, 0, 'ud', 1, 70, datetime('now'), datetime('now') FROM tec_ajustes WHERE clave = 'esquema_version' AND NOT EXISTS (SELECT 1 FROM tec_actividades WHERE codigo = 'MOI09');
INSERT INTO tec_actividades (operadora_id, linea, codigo, descripcion, grupo, columna_hoja, puntos, precio_cents, precio_festivo_cents, pago_tecnico_cents, unidad, activo, orden, created_at, updated_at) SELECT NULL, 'fibra', 'MOI10', 'Inst. Postes desde 221m', 'poste', 'POSTE 400', 0, 0, 0, 0, 'ud', 1, 80, datetime('now'), datetime('now') FROM tec_ajustes WHERE clave = 'esquema_version' AND NOT EXISTS (SELECT 1 FROM tec_actividades WHERE codigo = 'MOI10');
INSERT INTO tec_actividades (operadora_id, linea, codigo, descripcion, grupo, columna_hoja, puntos, precio_cents, precio_festivo_cents, pago_tecnico_cents, unidad, activo, orden, created_at, updated_at) SELECT NULL, 'fibra', 'MOI11', 'Inst. Postes Reutilizada F.O.', 'poste', 'POSTE MONT', 0, 0, 0, 0, 'ud', 1, 90, datetime('now'), datetime('now') FROM tec_ajustes WHERE clave = 'esquema_version' AND NOT EXISTS (SELECT 1 FROM tec_actividades WHERE codigo = 'MOI11');
INSERT INTO tec_actividades (operadora_id, linea, codigo, descripcion, grupo, columna_hoja, puntos, precio_cents, precio_festivo_cents, pago_tecnico_cents, unidad, activo, orden, created_at, updated_at) SELECT NULL, 'fibra', 'MOI15', 'Instalación STB', 'deco', 'DECO EQUIPO', 0, 0, 0, 0, 'ud', 1, 100, datetime('now'), datetime('now') FROM tec_ajustes WHERE clave = 'esquema_version' AND NOT EXISTS (SELECT 1 FROM tec_actividades WHERE codigo = 'MOI15');
INSERT INTO tec_actividades (operadora_id, linea, codigo, descripcion, grupo, columna_hoja, puntos, precio_cents, precio_festivo_cents, pago_tecnico_cents, unidad, activo, orden, created_at, updated_at) SELECT NULL, 'fibra', 'MOI16', 'Venta repetidor wifi/mesh', 'venta', 'REP WIFI', 0, 0, 0, 0, 'ud', 1, 110, datetime('now'), datetime('now') FROM tec_ajustes WHERE clave = 'esquema_version' AND NOT EXISTS (SELECT 1 FROM tec_actividades WHERE codigo = 'MOI16');
INSERT INTO tec_actividades (operadora_id, linea, codigo, descripcion, grupo, columna_hoja, puntos, precio_cents, precio_festivo_cents, pago_tecnico_cents, unidad, activo, orden, created_at, updated_at) SELECT NULL, 'fibra', 'MOI25', 'Avería Laborable (FTTH + ADSL)', 'averia', 'AVERIA', 0, 0, 0, 0, 'ud', 1, 120, datetime('now'), datetime('now') FROM tec_ajustes WHERE clave = 'esquema_version' AND NOT EXISTS (SELECT 1 FROM tec_actividades WHERE codigo = 'MOI25');
INSERT INTO tec_actividades (operadora_id, linea, codigo, descripcion, grupo, columna_hoja, puntos, precio_cents, precio_festivo_cents, pago_tecnico_cents, unidad, activo, orden, created_at, updated_at) SELECT NULL, 'fibra', 'MOI26', 'Reparación de acometida solicitada', 'averia', 'AVERIA POSTE', 0, 0, 0, 0, 'ud', 1, 130, datetime('now'), datetime('now') FROM tec_ajustes WHERE clave = 'esquema_version' AND NOT EXISTS (SELECT 1 FROM tec_actividades WHERE codigo = 'MOI26');
INSERT INTO tec_actividades (operadora_id, linea, codigo, descripcion, grupo, columna_hoja, puntos, precio_cents, precio_festivo_cents, pago_tecnico_cents, unidad, activo, orden, created_at, updated_at) SELECT NULL, 'fibra', 'MOI28', 'Postventa a petición de cliente', 'postventa', 'POST VENTA', 0, 0, 0, 0, 'ud', 1, 140, datetime('now'), datetime('now') FROM tec_ajustes WHERE clave = 'esquema_version' AND NOT EXISTS (SELECT 1 FROM tec_actividades WHERE codigo = 'MOI28');
INSERT INTO tec_actividades (operadora_id, linea, codigo, descripcion, grupo, columna_hoja, puntos, precio_cents, precio_festivo_cents, pago_tecnico_cents, unidad, activo, orden, created_at, updated_at) SELECT NULL, 'fibra', 'MOI29', 'Extra Fin de Semana', 'extra', 'AVERIA GUARDIA SAB', 0, 0, 0, 0, 'ud', 1, 150, datetime('now'), datetime('now') FROM tec_ajustes WHERE clave = 'esquema_version' AND NOT EXISTS (SELECT 1 FROM tec_actividades WHERE codigo = 'MOI29');
INSERT INTO tec_actividades (operadora_id, linea, codigo, descripcion, grupo, columna_hoja, puntos, precio_cents, precio_festivo_cents, pago_tecnico_cents, unidad, activo, orden, created_at, updated_at) SELECT NULL, 'fibra', 'MOI31', 'Complemento subida Poste Laborable', 'poste', '', 0, 0, 0, 0, 'ud', 1, 160, datetime('now'), datetime('now') FROM tec_ajustes WHERE clave = 'esquema_version' AND NOT EXISTS (SELECT 1 FROM tec_actividades WHERE codigo = 'MOI31');
INSERT INTO tec_actividades (operadora_id, linea, codigo, descripcion, grupo, columna_hoja, puntos, precio_cents, precio_festivo_cents, pago_tecnico_cents, unidad, activo, orden, created_at, updated_at) SELECT NULL, 'fibra', 'MOI32', 'Complemento subida Poste Festivo', 'poste', '', 0, 0, 0, 0, 'ud', 1, 170, datetime('now'), datetime('now') FROM tec_ajustes WHERE clave = 'esquema_version' AND NOT EXISTS (SELECT 1 FROM tec_actividades WHERE codigo = 'MOI32');
INSERT INTO tec_actividades (operadora_id, linea, codigo, descripcion, grupo, columna_hoja, puntos, precio_cents, precio_festivo_cents, pago_tecnico_cents, unidad, activo, orden, created_at, updated_at) SELECT NULL, 'fibra', 'B2B.4.1', 'AVERIA EMPRESA', 'averia', '', 0, 0, 0, 0, 'ud', 1, 180, datetime('now'), datetime('now') FROM tec_ajustes WHERE clave = 'esquema_version' AND NOT EXISTS (SELECT 1 FROM tec_actividades WHERE codigo = 'B2B.4.1');
INSERT INTO tec_actividades (operadora_id, linea, codigo, descripcion, grupo, columna_hoja, puntos, precio_cents, precio_festivo_cents, pago_tecnico_cents, unidad, activo, orden, created_at, updated_at) SELECT NULL, 'fibra', 'SERVV', 'Extras manuales', 'extra', '', 0, 0, 0, 0, 'ud', 1, 190, datetime('now'), datetime('now') FROM tec_ajustes WHERE clave = 'esquema_version' AND NOT EXISTS (SELECT 1 FROM tec_actividades WHERE codigo = 'SERVV');
INSERT INTO tec_actividades (operadora_id, linea, codigo, descripcion, grupo, columna_hoja, puntos, precio_cents, precio_festivo_cents, pago_tecnico_cents, unidad, activo, orden, created_at, updated_at) SELECT NULL, 'fibra', 'GUARDIA-DOM', 'Avería guardia domingo (hoja física)', 'extra', 'AVERIA GUARDIA DOM', 0, 0, 0, 0, 'ud', 1, 200, datetime('now'), datetime('now') FROM tec_ajustes WHERE clave = 'esquema_version' AND NOT EXISTS (SELECT 1 FROM tec_actividades WHERE codigo = 'GUARDIA-DOM');
INSERT INTO tec_actividades (operadora_id, linea, codigo, descripcion, grupo, columna_hoja, puntos, precio_cents, precio_festivo_cents, pago_tecnico_cents, unidad, activo, orden, created_at, updated_at) SELECT NULL, 'reformas', 'REF-DESP', 'Desplazamiento', 'desplazamiento', '', 0, 0, 0, 0, 'ud', 1, 510, datetime('now'), datetime('now') FROM tec_ajustes WHERE clave = 'esquema_version' AND NOT EXISTS (SELECT 1 FROM tec_actividades WHERE codigo = 'REF-DESP');
INSERT INTO tec_actividades (operadora_id, linea, codigo, descripcion, grupo, columna_hoja, puntos, precio_cents, precio_festivo_cents, pago_tecnico_cents, unidad, activo, orden, created_at, updated_at) SELECT NULL, 'reformas', 'REF-DIAG', 'Diagnóstico sin reparación', 'diagnostico', '', 0, 0, 0, 0, 'ud', 1, 520, datetime('now'), datetime('now') FROM tec_ajustes WHERE clave = 'esquema_version' AND NOT EXISTS (SELECT 1 FROM tec_actividades WHERE codigo = 'REF-DIAG');
INSERT INTO tec_actividades (operadora_id, linea, codigo, descripcion, grupo, columna_hoja, puntos, precio_cents, precio_festivo_cents, pago_tecnico_cents, unidad, activo, orden, created_at, updated_at) SELECT NULL, 'reformas', 'REF-HORA', 'Hora de mano de obra', 'mano_obra', '', 0, 0, 0, 0, 'h', 1, 530, datetime('now'), datetime('now') FROM tec_ajustes WHERE clave = 'esquema_version' AND NOT EXISTS (SELECT 1 FROM tec_actividades WHERE codigo = 'REF-HORA');
INSERT INTO tec_actividades (operadora_id, linea, codigo, descripcion, grupo, columna_hoja, puntos, precio_cents, precio_festivo_cents, pago_tecnico_cents, unidad, activo, orden, created_at, updated_at) SELECT NULL, 'reformas', 'REF-URG', 'Recargo urgencia / fuera de horario', 'recargo', '', 0, 0, 0, 0, 'ud', 1, 540, datetime('now'), datetime('now') FROM tec_ajustes WHERE clave = 'esquema_version' AND NOT EXISTS (SELECT 1 FROM tec_actividades WHERE codigo = 'REF-URG');
INSERT INTO tec_actividades (operadora_id, linea, codigo, descripcion, grupo, columna_hoja, puntos, precio_cents, precio_festivo_cents, pago_tecnico_cents, unidad, activo, orden, created_at, updated_at) SELECT NULL, 'reformas', 'REF-ELEC', 'Reparación eléctrica básica', 'electricidad', '', 0, 0, 0, 0, 'ud', 1, 550, datetime('now'), datetime('now') FROM tec_ajustes WHERE clave = 'esquema_version' AND NOT EXISTS (SELECT 1 FROM tec_actividades WHERE codigo = 'REF-ELEC');
INSERT INTO tec_actividades (operadora_id, linea, codigo, descripcion, grupo, columna_hoja, puntos, precio_cents, precio_festivo_cents, pago_tecnico_cents, unidad, activo, orden, created_at, updated_at) SELECT NULL, 'reformas', 'REF-FONT', 'Reparación fontanería básica', 'fontaneria', '', 0, 0, 0, 0, 'ud', 1, 560, datetime('now'), datetime('now') FROM tec_ajustes WHERE clave = 'esquema_version' AND NOT EXISTS (SELECT 1 FROM tec_actividades WHERE codigo = 'REF-FONT');
INSERT INTO tec_actividades (operadora_id, linea, codigo, descripcion, grupo, columna_hoja, puntos, precio_cents, precio_festivo_cents, pago_tecnico_cents, unidad, activo, orden, created_at, updated_at) SELECT NULL, 'reformas', 'REF-ALB', 'Remate de albañilería', 'albanileria', '', 0, 0, 0, 0, 'ud', 1, 570, datetime('now'), datetime('now') FROM tec_ajustes WHERE clave = 'esquema_version' AND NOT EXISTS (SELECT 1 FROM tec_actividades WHERE codigo = 'REF-ALB');
INSERT INTO tec_comercializadoras (codigo, nombre, grupo, color, color_texto, prefijos, activo, orden, created_at, updated_at) SELECT 'PEPEPHONE', 'Pepephone', 'MasOrange', '#e30613', '#ffffff', 'PP', 1, 10, datetime('now'), datetime('now') FROM tec_ajustes WHERE clave = 'esquema_version' AND NOT EXISTS (SELECT 1 FROM tec_comercializadoras WHERE codigo = 'PEPEPHONE');
INSERT INTO tec_comercializadoras (codigo, nombre, grupo, color, color_texto, prefijos, activo, orden, created_at, updated_at) SELECT 'YOIGO', 'Yoigo', 'MasOrange', '#1fa9c9', '#ffffff', 'ATC-', 1, 20, datetime('now'), datetime('now') FROM tec_ajustes WHERE clave = 'esquema_version' AND NOT EXISTS (SELECT 1 FROM tec_comercializadoras WHERE codigo = 'YOIGO');
INSERT INTO tec_comercializadoras (codigo, nombre, grupo, color, color_texto, prefijos, activo, orden, created_at, updated_at) SELECT 'MARBLANCA', 'Marblanca (Tu Operador)', 'Tu Operador', '#0e7490', '#ffffff', 'WD_', 1, 30, datetime('now'), datetime('now') FROM tec_ajustes WHERE clave = 'esquema_version' AND NOT EXISTS (SELECT 1 FROM tec_comercializadoras WHERE codigo = 'MARBLANCA');
INSERT INTO tec_comercializadoras (codigo, nombre, grupo, color, color_texto, prefijos, activo, orden, created_at, updated_at) SELECT 'ORANGE', 'Orange', 'MasOrange', '#ff7900', '#000000', '', 1, 40, datetime('now'), datetime('now') FROM tec_ajustes WHERE clave = 'esquema_version' AND NOT EXISTS (SELECT 1 FROM tec_comercializadoras WHERE codigo = 'ORANGE');
INSERT INTO tec_comercializadoras (codigo, nombre, grupo, color, color_texto, prefijos, activo, orden, created_at, updated_at) SELECT 'JAZZTEL', 'Jazztel', 'MasOrange', '#ffcc00', '#000000', '', 1, 50, datetime('now'), datetime('now') FROM tec_ajustes WHERE clave = 'esquema_version' AND NOT EXISTS (SELECT 1 FROM tec_comercializadoras WHERE codigo = 'JAZZTEL');
INSERT INTO tec_comercializadoras (codigo, nombre, grupo, color, color_texto, prefijos, activo, orden, created_at, updated_at) SELECT 'MASMOVIL', 'MásMóvil', 'MasOrange', '#ffd200', '#000000', '', 1, 60, datetime('now'), datetime('now') FROM tec_ajustes WHERE clave = 'esquema_version' AND NOT EXISTS (SELECT 1 FROM tec_comercializadoras WHERE codigo = 'MASMOVIL');
INSERT INTO tec_comercializadoras (codigo, nombre, grupo, color, color_texto, prefijos, activo, orden, created_at, updated_at) SELECT 'SIMYO', 'Simyo', 'MasOrange', '#ff6600', '#ffffff', '', 1, 70, datetime('now'), datetime('now') FROM tec_ajustes WHERE clave = 'esquema_version' AND NOT EXISTS (SELECT 1 FROM tec_comercializadoras WHERE codigo = 'SIMYO');
INSERT INTO tec_comercializadoras (codigo, nombre, grupo, color, color_texto, prefijos, activo, orden, created_at, updated_at) SELECT 'LEBARA', 'Lebara', 'MasOrange', '#00a0df', '#ffffff', '', 1, 80, datetime('now'), datetime('now') FROM tec_ajustes WHERE clave = 'esquema_version' AND NOT EXISTS (SELECT 1 FROM tec_comercializadoras WHERE codigo = 'LEBARA');
INSERT INTO tec_comercializadoras (codigo, nombre, grupo, color, color_texto, prefijos, activo, orden, created_at, updated_at) SELECT 'EUSKALTEL', 'Euskaltel', 'MasOrange', '#e2001a', '#ffffff', '', 1, 90, datetime('now'), datetime('now') FROM tec_ajustes WHERE clave = 'esquema_version' AND NOT EXISTS (SELECT 1 FROM tec_comercializadoras WHERE codigo = 'EUSKALTEL');
INSERT INTO tec_comercializadoras (codigo, nombre, grupo, color, color_texto, prefijos, activo, orden, created_at, updated_at) SELECT 'VIRGIN', 'Virgin telco', 'MasOrange', '#cc0000', '#ffffff', '', 1, 100, datetime('now'), datetime('now') FROM tec_ajustes WHERE clave = 'esquema_version' AND NOT EXISTS (SELECT 1 FROM tec_comercializadoras WHERE codigo = 'VIRGIN');
INSERT INTO tec_comercializadoras (codigo, nombre, grupo, color, color_texto, prefijos, activo, orden, created_at, updated_at) SELECT 'LOWI', 'Lowi', 'Vodafone', '#ff4f9a', '#ffffff', '', 1, 110, datetime('now'), datetime('now') FROM tec_ajustes WHERE clave = 'esquema_version' AND NOT EXISTS (SELECT 1 FROM tec_comercializadoras WHERE codigo = 'LOWI');
INSERT INTO tec_comercializadoras (codigo, nombre, grupo, color, color_texto, prefijos, activo, orden, created_at, updated_at) SELECT 'VODAFONE', 'Vodafone', 'Vodafone', '#e60000', '#ffffff', '', 1, 120, datetime('now'), datetime('now') FROM tec_ajustes WHERE clave = 'esquema_version' AND NOT EXISTS (SELECT 1 FROM tec_comercializadoras WHERE codigo = 'VODAFONE');
INSERT INTO tec_comercializadoras (codigo, nombre, grupo, color, color_texto, prefijos, activo, orden, created_at, updated_at) SELECT 'MOVISTAR', 'Movistar', 'Telefónica', '#019df4', '#ffffff', '', 1, 130, datetime('now'), datetime('now') FROM tec_ajustes WHERE clave = 'esquema_version' AND NOT EXISTS (SELECT 1 FROM tec_comercializadoras WHERE codigo = 'MOVISTAR');
INSERT INTO tec_comercializadoras (codigo, nombre, grupo, color, color_texto, prefijos, activo, orden, created_at, updated_at) SELECT 'DIGI', 'Digi', 'Digi', '#1d4f91', '#ffffff', '', 1, 140, datetime('now'), datetime('now') FROM tec_ajustes WHERE clave = 'esquema_version' AND NOT EXISTS (SELECT 1 FROM tec_comercializadoras WHERE codigo = 'DIGI');
INSERT INTO tec_comercializadoras (codigo, nombre, grupo, color, color_texto, prefijos, activo, orden, created_at, updated_at) SELECT 'ENDESA', 'Endesa', 'Endesa', '#0ea5e9', '#ffffff', '', 1, 150, datetime('now'), datetime('now') FROM tec_ajustes WHERE clave = 'esquema_version' AND NOT EXISTS (SELECT 1 FROM tec_comercializadoras WHERE codigo = 'ENDESA');
INSERT INTO tec_almacenes (nombre, tipo, activo, created_at, updated_at) SELECT 'Almacén principal', 'principal', 1, datetime('now'), datetime('now') FROM tec_ajustes WHERE clave = 'esquema_version' AND NOT EXISTS (SELECT 1 FROM tec_almacenes WHERE tipo = 'principal');

-- ===================== Reformas/Obras + Administración (fork adaptado de crm_gestion_obras) =====================

-- ---- obras.install.sqlite.sql ----
-- ═══════════════════════════════════════════════════════════════════════════
-- Grupo Huerta · huerta_erp — esquema SQLite (idempotente)
-- Prefijo hue_. Fechas ISO (YYYY-MM-DD), dinero REAL con punto decimal.
-- Clientes = tabla core `clients`; usuarios = tabla core `users`.
-- ═══════════════════════════════════════════════════════════════════════════

-- ── Transversales ────────────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS hue_settings (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    clave TEXT NOT NULL UNIQUE,
    valor TEXT,
    grupo TEXT NOT NULL DEFAULT 'general',
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS hue_notificaciones (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER NOT NULL DEFAULT 1,
    tipo TEXT NOT NULL DEFAULT 'info',        -- info|alerta|exito|riesgo
    titulo TEXT NOT NULL,
    mensaje TEXT,
    link TEXT,
    is_read INTEGER NOT NULL DEFAULT 0,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_go_notif_user ON hue_notificaciones(user_id, is_read);

CREATE TABLE IF NOT EXISTS hue_auditoria (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    modulo TEXT NOT NULL,                     -- presupuestos|crm|proyectos|financiero|rrhh|compras|postventa|ia|config
    entidad TEXT NOT NULL,                    -- tabla o concepto
    entidad_id INTEGER NOT NULL DEFAULT 0,
    accion TEXT NOT NULL,                     -- crear|editar|eliminar|estado|...
    campo TEXT,
    valor_old TEXT,
    valor_new TEXT,
    user_id INTEGER NOT NULL DEFAULT 1,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_go_audit_ent ON hue_auditoria(entidad, entidad_id);

CREATE TABLE IF NOT EXISTS hue_numeracion (
    prefijo TEXT NOT NULL,                    -- PRE|OBR|CERT|FAC|OC|INC
    anio INTEGER NOT NULL,
    ultimo INTEGER NOT NULL DEFAULT 0,
    PRIMARY KEY (prefijo, anio)
);

-- Timeline 360º compartido: leads y clientes
CREATE TABLE IF NOT EXISTS hue_interacciones (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    entity_type TEXT NOT NULL DEFAULT 'lead',  -- lead|cliente
    entity_id INTEGER NOT NULL,
    client_id INTEGER,                         -- redundante para el 360 del cliente
    tipo TEXT NOT NULL DEFAULT 'nota',         -- llamada|email|visita|whatsapp|reunion|nota|tarea|campana
    titulo TEXT NOT NULL,
    detalle TEXT,
    geolocalizacion TEXT,
    fecha TEXT,                                -- para tareas programadas
    sentimiento TEXT,                          -- positivo|negativo|neutral (IA)
    user_id INTEGER NOT NULL DEFAULT 1,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_go_inter_ent ON hue_interacciones(entity_type, entity_id);
CREATE INDEX IF NOT EXISTS idx_go_inter_cli ON hue_interacciones(client_id);

CREATE TABLE IF NOT EXISTS hue_oportunidades (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    lead_id INTEGER,
    client_id INTEGER,
    nombre TEXT NOT NULL,
    tipo_obra TEXT NOT NULL DEFAULT 'reforma_integral',
    importe_estimado REAL NOT NULL DEFAULT 0,
    etapa TEXT NOT NULL DEFAULT 'contacto',    -- contacto|visita|presupuesto|negociacion|firma
    etapa_desde TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    estado TEXT NOT NULL DEFAULT 'abierta',    -- abierta|ganada|perdida
    motivo_perdida TEXT,
    prob_cierre REAL NOT NULL DEFAULT 0,
    agente_id INTEGER,
    presupuesto_id INTEGER,                    -- hue_presupuestos
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_go_opp_etapa ON hue_oportunidades(estado, etapa);

CREATE TABLE IF NOT EXISTS hue_etapas (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    clave TEXT NOT NULL UNIQUE,
    label TEXT NOT NULL,
    color TEXT NOT NULL DEFAULT 'slate',
    icon TEXT NOT NULL DEFAULT 'circle',
    orden INTEGER NOT NULL DEFAULT 0,
    activo INTEGER NOT NULL DEFAULT 1
);

-- ── Presupuestos de reforma ──────────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS hue_presupuestos (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    numero TEXT NOT NULL UNIQUE,               -- PRE-2026-0001
    client_id INTEGER NOT NULL,
    oportunidad_id INTEGER,
    obra_id INTEGER,                           -- si ya se convirtió
    tipo_obra TEXT NOT NULL DEFAULT 'reforma_integral',
    origen TEXT NOT NULL DEFAULT 'manual',     -- manual|memoria|historial|plantilla
    plantilla_id INTEGER,
    pem REAL NOT NULL DEFAULT 0,               -- presupuesto ejecución material (calc)
    gg_pct REAL NOT NULL DEFAULT 13,
    bi_pct REAL NOT NULL DEFAULT 6,
    indirectos_pct REAL NOT NULL DEFAULT 0,
    margen_pct REAL NOT NULL DEFAULT 0,
    pec REAL NOT NULL DEFAULT 0,               -- presupuesto ejecución por contrata (calc)
    valido_hasta TEXT,
    estado TEXT NOT NULL DEFAULT 'borrador',   -- borrador|enviado|aceptado|rechazado|caducado
    version INTEGER NOT NULL DEFAULT 1,
    parent_id INTEGER,                         -- versión anterior
    resumen_ia TEXT,                           -- resumen en lenguaje natural
    notas TEXT,
    created_by INTEGER NOT NULL DEFAULT 1,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_go_pre_estado ON hue_presupuestos(estado);
CREATE INDEX IF NOT EXISTS idx_go_pre_cli ON hue_presupuestos(client_id);

CREATE TABLE IF NOT EXISTS hue_presupuesto_capitulos (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    presupuesto_id INTEGER NOT NULL,
    codigo TEXT NOT NULL DEFAULT '',
    nombre TEXT NOT NULL,
    orden INTEGER NOT NULL DEFAULT 100
);
CREATE INDEX IF NOT EXISTS idx_go_cap_pre ON hue_presupuesto_capitulos(presupuesto_id);

CREATE TABLE IF NOT EXISTS hue_presupuesto_partidas (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    presupuesto_id INTEGER NOT NULL,
    capitulo_id INTEGER NOT NULL,
    codigo TEXT NOT NULL DEFAULT '',
    descripcion TEXT NOT NULL,
    unidad TEXT NOT NULL DEFAULT 'ud',         -- m2|m3|ml|ud|h|kg|pa
    cantidad REAL NOT NULL DEFAULT 1,
    precio_material REAL NOT NULL DEFAULT 0,
    precio_mano_obra REAL NOT NULL DEFAULT 0,
    precio_indirecto REAL NOT NULL DEFAULT 0,
    precio_unitario REAL NOT NULL DEFAULT 0,   -- calc: mat+mo+ind
    importe REAL NOT NULL DEFAULT 0,           -- calc: cantidad × unitario
    material_id INTEGER,                       -- hue_materiales
    proveedor_id INTEGER,                      -- hue_proveedores (elegido)
    categoria_mo TEXT,                         -- hue_categorias.nombre para el coste/hora
    horas_mo REAL NOT NULL DEFAULT 0,          -- horas de mano de obra por unidad (rendimiento)
    rendimiento TEXT,                          -- texto de referencia (ej. 0,45 h/m²)
    fuente_precio TEXT NOT NULL DEFAULT 'manual', -- proveedor|rrhh|catalogo|historial|banco|manual
    orden INTEGER NOT NULL DEFAULT 100
);
CREATE INDEX IF NOT EXISTS idx_go_par_pre ON hue_presupuesto_partidas(presupuesto_id);
CREATE INDEX IF NOT EXISTS idx_go_par_cap ON hue_presupuesto_partidas(capitulo_id);

-- Banco de precios (propio + bancos externos importados)
CREATE TABLE IF NOT EXISTS hue_precios (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    codigo TEXT NOT NULL,
    descripcion TEXT NOT NULL,
    unidad TEXT NOT NULL DEFAULT 'ud',
    precio_base REAL NOT NULL DEFAULT 0,
    fuente TEXT NOT NULL DEFAULT 'propio',     -- propio|bc3|fiebdc|preoc
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_go_precios_cod ON hue_precios(codigo);

-- ── Proyectos y obras ────────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS hue_obras (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    numero TEXT NOT NULL UNIQUE,               -- OBR-2026-0001
    nombre TEXT NOT NULL,
    client_id INTEGER NOT NULL,
    tipo_obra TEXT NOT NULL DEFAULT 'reforma_integral',
    presupuesto_id INTEGER,                    -- presupuesto aceptado origen
    direccion TEXT,
    geolocalizacion TEXT,                      -- "lat,lng" o texto
    fecha_inicio TEXT,
    fecha_fin_prevista TEXT,
    fecha_fin_real TEXT,
    jefe_obra_id INTEGER,                      -- hue_trabajadores.id (es_jefe_obra=1)
    estado TEXT NOT NULL DEFAULT 'planificacion', -- planificacion|ejecucion|parada|terminada|entregada
    progreso_pct REAL NOT NULL DEFAULT 0,      -- calc desde cronograma
    importe_contratado REAL NOT NULL DEFAULT 0, -- PEC baseline (read-only)
    umbral_desviacion_pct REAL NOT NULL DEFAULT 10,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_go_obras_estado ON hue_obras(estado);
CREATE INDEX IF NOT EXISTS idx_go_obras_cli ON hue_obras(client_id);

CREATE TABLE IF NOT EXISTS hue_crono_tareas (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    obra_id INTEGER NOT NULL,
    nombre TEXT NOT NULL,
    fecha_inicio TEXT NOT NULL,
    fecha_fin TEXT NOT NULL,
    dependencia_id INTEGER,                    -- tarea previa
    responsable TEXT,
    progreso_pct REAL NOT NULL DEFAULT 0,
    es_hito INTEGER NOT NULL DEFAULT 0,
    orden INTEGER NOT NULL DEFAULT 100
);
CREATE INDEX IF NOT EXISTS idx_go_crono_obra ON hue_crono_tareas(obra_id);

CREATE TABLE IF NOT EXISTS hue_tareas (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    obra_id INTEGER NOT NULL,
    titulo TEXT NOT NULL,
    descripcion TEXT,
    responsable_id INTEGER,                    -- hue_trabajadores.id
    prioridad TEXT NOT NULL DEFAULT 'media',   -- baja|media|alta|urgente
    fecha_limite TEXT,
    estado TEXT NOT NULL DEFAULT 'pendiente',  -- pendiente|en_curso|completada
    recursos TEXT,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_go_tareas_obra ON hue_tareas(obra_id, estado);

CREATE TABLE IF NOT EXISTS hue_subcontratas (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    obra_id INTEGER NOT NULL,
    proveedor_id INTEGER NOT NULL,             -- hue_proveedores
    tipo_trabajo TEXT NOT NULL,
    importe REAL NOT NULL DEFAULT 0,
    estado TEXT NOT NULL DEFAULT 'activa',     -- activa|finalizada|cancelada
    puntualidad INTEGER,                       -- 1-5
    calidad INTEGER,                           -- 1-5
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_go_sub_obra ON hue_subcontratas(obra_id);

CREATE TABLE IF NOT EXISTS hue_subcontrata_hitos (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    subcontrata_id INTEGER NOT NULL,
    concepto TEXT NOT NULL,
    importe REAL NOT NULL DEFAULT 0,
    fecha TEXT,
    pagado INTEGER NOT NULL DEFAULT 0,
    pagado_at TEXT
);

CREATE TABLE IF NOT EXISTS hue_documentos (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    obra_id INTEGER NOT NULL,
    nombre TEXT NOT NULL,
    tipo TEXT NOT NULL DEFAULT 'otro',         -- plano|licencia|contrato|certificado|manual|otro
    version INTEGER NOT NULL DEFAULT 1,
    file_name TEXT,                            -- fichero en storage/ (o NULL si solo registro)
    notas TEXT,
    visible_cliente INTEGER NOT NULL DEFAULT 0,
    uploaded_by INTEGER NOT NULL DEFAULT 1,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_go_docs_obra ON hue_documentos(obra_id);

-- Incidencias compartidas: obra (ejecución) y postventa
CREATE TABLE IF NOT EXISTS hue_incidencias (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    numero TEXT NOT NULL UNIQUE,               -- INC-2026-0001
    ambito TEXT NOT NULL DEFAULT 'obra',       -- obra|postventa
    obra_id INTEGER,
    client_id INTEGER,
    tipo TEXT NOT NULL DEFAULT 'otro',         -- defecto_instalacion|estructural|acabados|humedades|suministro|seguridad|otro
    titulo TEXT NOT NULL,
    descripcion TEXT,
    evidencias TEXT,                           -- JSON de nombres de fichero
    geolocalizacion TEXT,
    responsable_id INTEGER,                    -- users.id
    estado TEXT NOT NULL DEFAULT 'abierta',    -- abierta|en_curso|resuelta|cerrada
    fecha_limite TEXT,
    fecha_resolucion TEXT,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_go_inc_ambito ON hue_incidencias(ambito, estado);
CREATE INDEX IF NOT EXISTS idx_go_inc_obra ON hue_incidencias(obra_id);

CREATE TABLE IF NOT EXISTS hue_incidencia_acciones (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    incidencia_id INTEGER NOT NULL,
    accion TEXT NOT NULL,
    user_id INTEGER NOT NULL DEFAULT 1,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

-- ── Control financiero ───────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS hue_certificaciones (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    numero TEXT NOT NULL UNIQUE,               -- CERT-2026-0001
    obra_id INTEGER NOT NULL,
    fase TEXT NOT NULL,
    pct_completado REAL NOT NULL DEFAULT 0,
    importe REAL NOT NULL DEFAULT 0,
    evidencias TEXT,
    factura_id INTEGER,                        -- (legado) la factura se emite en la facturación del core
    factura_ref TEXT,                          -- nº de la factura emitida en la facturación del core
    facturada_at TEXT,                         -- fecha en que se marcó facturada
    estado TEXT NOT NULL DEFAULT 'emitida',    -- emitida|facturada
    fecha TEXT NOT NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_go_cert_obra ON hue_certificaciones(obra_id);

CREATE TABLE IF NOT EXISTS hue_facturas (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    numero TEXT NOT NULL UNIQUE,               -- FAC-2026-0001 (emitidas) | nº proveedor (recibidas)
    direccion TEXT NOT NULL DEFAULT 'emitida', -- emitida|recibida
    client_id INTEGER,                         -- emitidas
    proveedor_id INTEGER,                      -- recibidas (hue_proveedores)
    obra_id INTEGER,
    certificacion_id INTEGER,
    pedido_id INTEGER,                         -- hue_pedidos (recibidas ligadas a OC)
    concepto TEXT,
    base REAL NOT NULL DEFAULT 0,
    iva_pct REAL NOT NULL DEFAULT 21,
    iva REAL NOT NULL DEFAULT 0,
    total REAL NOT NULL DEFAULT 0,
    forma_pago TEXT NOT NULL DEFAULT 'transferencia',
    condicion_pago TEXT,                       -- a_entrega|por_hito|30_dias|60_dias
    estado TEXT NOT NULL DEFAULT 'emitida',    -- emitida|pagada|vencida|rectificada
    fecha TEXT NOT NULL,
    vencimiento TEXT,
    pagada_at TEXT,
    rectifica_id INTEGER,                      -- factura a la que rectifica
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_go_fac_dir ON hue_facturas(direccion, estado);
CREATE INDEX IF NOT EXISTS idx_go_fac_obra ON hue_facturas(obra_id);

CREATE TABLE IF NOT EXISTS hue_tesoreria (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    tipo TEXT NOT NULL DEFAULT 'cobro',        -- pago|cobro|deposito
    concepto TEXT NOT NULL,
    importe REAL NOT NULL DEFAULT 0,
    fecha_prevista TEXT NOT NULL,
    fecha_real TEXT,
    estado TEXT NOT NULL DEFAULT 'previsto',   -- previsto|realizado|vencido
    obra_id INTEGER,
    factura_id INTEGER,                        -- hue_facturas (pagos de facturas de proveedor)
    client_id INTEGER,                         -- clients.id (cobros al cliente)
    certificacion_id INTEGER,                  -- hue_certificaciones (cobro de una certificación)
    factura_ref TEXT,                          -- nº de la factura del core que origina el cobro
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_go_tes_estado ON hue_tesoreria(estado, fecha_prevista);

CREATE TABLE IF NOT EXISTS hue_avales (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    tipo TEXT NOT NULL DEFAULT 'aval',         -- aval|fianza|garantia_bancaria
    concepto TEXT NOT NULL,
    entidad TEXT,
    importe REAL NOT NULL DEFAULT 0,
    obra_id INTEGER,
    fecha_vencimiento TEXT,
    estado TEXT NOT NULL DEFAULT 'activo',     -- activo|renovado|liberado
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

-- Libro mayor de coste real por obra (la columna vertebral de la integración)
CREATE TABLE IF NOT EXISTS hue_costes (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    obra_id INTEGER NOT NULL,
    partida_id INTEGER,                        -- hue_presupuesto_partidas (opcional)
    categoria TEXT NOT NULL DEFAULT 'otros',   -- materiales|mano_obra|subcontratas|otros
    origen TEXT NOT NULL DEFAULT 'manual',     -- fichaje|parte|pedido|factura_prov|subcontrata|manual
    origen_id INTEGER,                         -- id de la fila origen (idempotencia)
    concepto TEXT NOT NULL,
    importe REAL NOT NULL DEFAULT 0,
    fecha TEXT NOT NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_go_costes_obra ON hue_costes(obra_id, categoria);
CREATE UNIQUE INDEX IF NOT EXISTS uq_go_costes_origen ON hue_costes(origen, origen_id) WHERE origen_id IS NOT NULL;

-- ── RRHH y partes ────────────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS hue_trabajadores (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    nombre TEXT NOT NULL,
    categoria TEXT NOT NULL DEFAULT 'peon',    -- hue_categorias.nombre
    coste_hora REAL NOT NULL DEFAULT 0,        -- coste/hora individual
    telefono TEXT,
    email TEXT,
    estado TEXT NOT NULL DEFAULT 'activo',     -- activo|baja|inactivo
    fecha_alta TEXT,
    es_jefe_obra INTEGER NOT NULL DEFAULT 0,
    user_id INTEGER,                           -- users.id si tiene acceso
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_go_trab_estado ON hue_trabajadores(estado, categoria);

CREATE TABLE IF NOT EXISTS hue_categorias (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    nombre TEXT NOT NULL UNIQUE,               -- oficial_1a|oficial_2a|peon|electricista|fontanero|encargado|...
    label TEXT NOT NULL,
    coste_hora_convenio REAL NOT NULL DEFAULT 0,
    coste_hora_real REAL,                      -- calculado desde fichajes/partes (job)
    rendimiento_ref REAL,                      -- h/ud de referencia
    justificacion_ajuste TEXT,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);


CREATE TABLE IF NOT EXISTS hue_partes (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    trabajador_id INTEGER NOT NULL,
    obra_id INTEGER NOT NULL,
    fecha TEXT NOT NULL,
    tareas TEXT,
    horas REAL NOT NULL DEFAULT 0,
    materiales TEXT,
    observaciones TEXT,
    estado TEXT NOT NULL DEFAULT 'pendiente',  -- pendiente|validado
    sync_uid TEXT UNIQUE,                      -- idempotencia app de campo
    validado_by INTEGER,
    validado_at TEXT,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_go_partes_obra ON hue_partes(obra_id, fecha);

CREATE TABLE IF NOT EXISTS hue_ausencias (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    trabajador_id INTEGER NOT NULL,
    tipo TEXT NOT NULL DEFAULT 'vacaciones',   -- vacaciones|baja|permiso
    fecha_inicio TEXT NOT NULL,
    fecha_fin TEXT NOT NULL,
    turno TEXT,
    notas TEXT,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_go_aus_trab ON hue_ausencias(trabajador_id, fecha_inicio);

CREATE TABLE IF NOT EXISTS hue_epis (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    trabajador_id INTEGER NOT NULL,
    epi TEXT NOT NULL,
    fecha_entrega TEXT NOT NULL,
    notas TEXT
);

CREATE TABLE IF NOT EXISTS hue_prl (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    trabajador_id INTEGER NOT NULL,
    formacion TEXT NOT NULL,
    estado TEXT NOT NULL DEFAULT 'vigente',    -- vigente|caducada|pendiente
    fecha TEXT,
    fecha_caducidad TEXT
);

-- ── Compras y proveedores ────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS hue_proveedores (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    nombre TEXT NOT NULL,
    razon_social TEXT,
    nif TEXT,
    telefono TEXT,
    email TEXT,
    condiciones_pago TEXT,
    puntualidad INTEGER NOT NULL DEFAULT 3,    -- 1-5
    calidad INTEGER NOT NULL DEFAULT 3,        -- 1-5
    estado TEXT NOT NULL DEFAULT 'activo',     -- activo|inactivo
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS hue_materiales (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    codigo TEXT NOT NULL UNIQUE,
    nombre TEXT NOT NULL,
    categoria TEXT NOT NULL DEFAULT 'general', -- estructura|albanileria|fontaneria|electricidad|carpinteria|pintura|aislamiento|revestimientos|general
    unidad TEXT NOT NULL DEFAULT 'ud',
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS hue_tarifas (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    material_id INTEGER NOT NULL,
    proveedor_id INTEGER NOT NULL,
    precio REAL NOT NULL DEFAULT 0,
    unidad TEXT NOT NULL DEFAULT 'ud',
    preferido INTEGER NOT NULL DEFAULT 0,      -- proveedor preferido para este material
    fecha_actualizacion TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE (material_id, proveedor_id)
);
CREATE INDEX IF NOT EXISTS idx_go_tarifas_mat ON hue_tarifas(material_id);

CREATE TABLE IF NOT EXISTS hue_tarifa_historial (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    tarifa_id INTEGER NOT NULL,
    precio_anterior REAL,
    precio_nuevo REAL NOT NULL,
    fecha TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS hue_pedidos (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    numero TEXT NOT NULL UNIQUE,               -- OC-2026-0001
    proveedor_id INTEGER NOT NULL,
    obra_id INTEGER,
    presupuesto_id INTEGER,                    -- si nació del presupuesto aceptado
    origen TEXT NOT NULL DEFAULT 'manual',     -- manual|presupuesto
    estado TEXT NOT NULL DEFAULT 'borrador',   -- borrador|enviado|recibido|facturado
    importe REAL NOT NULL DEFAULT 0,
    fecha TEXT NOT NULL,
    recibido_at TEXT,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_go_ped_estado ON hue_pedidos(estado);
CREATE INDEX IF NOT EXISTS idx_go_ped_obra ON hue_pedidos(obra_id);

CREATE TABLE IF NOT EXISTS hue_pedido_lineas (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    pedido_id INTEGER NOT NULL,
    material_id INTEGER,
    descripcion TEXT NOT NULL,
    cantidad REAL NOT NULL DEFAULT 1,
    precio REAL NOT NULL DEFAULT 0,
    importe REAL NOT NULL DEFAULT 0,
    recibido INTEGER NOT NULL DEFAULT 0
);
CREATE INDEX IF NOT EXISTS idx_go_pedlin_ped ON hue_pedido_lineas(pedido_id);

-- ── IA y analítica ───────────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS hue_riesgos (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    obra_id INTEGER NOT NULL,
    tipo TEXT NOT NULL DEFAULT 'retraso',      -- retraso|sobrecoste|calidad
    nivel TEXT NOT NULL DEFAULT 'medio',       -- bajo|medio|alto
    probabilidad REAL NOT NULL DEFAULT 0,      -- 0-100
    descripcion TEXT NOT NULL,
    recomendacion TEXT,
    estado TEXT NOT NULL DEFAULT 'activo',     -- activo|gestionado
    gestionado_by INTEGER,
    gestionado_at TEXT,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_go_riesgos_obra ON hue_riesgos(obra_id, estado);

CREATE TABLE IF NOT EXISTS hue_paneles (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER NOT NULL DEFAULT 1,
    nombre TEXT NOT NULL,
    widgets_json TEXT NOT NULL DEFAULT '[]',
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

-- ── Configuración ────────────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS hue_catalogo (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    codigo TEXT NOT NULL UNIQUE,
    descripcion TEXT NOT NULL,
    unidad TEXT NOT NULL DEFAULT 'ud',
    precio REAL NOT NULL DEFAULT 0,
    categoria TEXT NOT NULL DEFAULT 'general',
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

-- Categorías de material del catálogo/tarifas (hue_catalogo.categoria,
-- hue_materiales.categoria). nombre es la clave estable referenciada por esas
-- columnas: gestionable desde Catálogo de precios (crear/editar/eliminar).
CREATE TABLE IF NOT EXISTS hue_categorias_material (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    nombre TEXT NOT NULL UNIQUE,
    label TEXT NOT NULL,
    color TEXT NOT NULL DEFAULT 'slate',
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
INSERT OR IGNORE INTO hue_categorias_material (nombre, label, color) VALUES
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
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    nombre TEXT NOT NULL,
    tipo_obra TEXT NOT NULL DEFAULT 'reforma_integral',
    gg_pct REAL NOT NULL DEFAULT 13,
    bi_pct REAL NOT NULL DEFAULT 6,
    indirectos_pct REAL NOT NULL DEFAULT 0,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS hue_plantilla_partidas (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    plantilla_id INTEGER NOT NULL,
    capitulo TEXT NOT NULL DEFAULT 'General',
    codigo TEXT NOT NULL DEFAULT '',
    descripcion TEXT NOT NULL,
    unidad TEXT NOT NULL DEFAULT 'ud',
    cantidad_ref REAL NOT NULL DEFAULT 1,
    categoria_mo TEXT,
    horas_mo REAL NOT NULL DEFAULT 0,
    material_id INTEGER,
    orden INTEGER NOT NULL DEFAULT 100
);
CREATE INDEX IF NOT EXISTS idx_go_pltpar_plt ON hue_plantilla_partidas(plantilla_id);

-- ── Datos maestros / reference data (necesarios para operar, NO son datos demo) ──
-- Categorías de oficio del convenio de construcción con su coste/hora de convenio.
-- coste_hora_real queda NULL hasta que el job lo calcule desde fichajes reales.
-- Idempotente (nombre es UNIQUE): reinstalar no duplica.
INSERT OR IGNORE INTO hue_categorias (nombre, label, coste_hora_convenio, coste_hora_real) VALUES
  ('oficial_1a',   'Oficial 1ª',   24.50, NULL),
  ('oficial_2a',   'Oficial 2ª',   22.10, NULL),
  ('peon',         'Peón',         19.80, NULL),
  ('electricista', 'Electricista', 26.00, NULL),
  ('fontanero',    'Fontanero',    25.50, NULL),
  ('encargado',    'Encargado',    29.00, NULL),
  ('alicatador',   'Alicatador',   24.00, NULL),
  ('pintor',       'Pintor',       22.50, NULL);

-- ---- admin.install.sqlite.sql ----
-- huerta_erp · Administración (RRHH, nóminas, documentos, evaluaciones). Maestro de personas: hue_trabajadores.
-- Paridad estricta con admin.install.mysql.sql. Sin punto y coma dentro de literales.

-- Datos laborales ampliados 1:1 con hue_trabajadores (DNI, contrato, prueba, nacimiento, línea para no técnicos)
CREATE TABLE IF NOT EXISTS hue_rrhh_fichas (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    trabajador_id INTEGER NOT NULL,
    dni TEXT,
    num_ss TEXT,
    fecha_nacimiento TEXT,
    puesto TEXT,
    linea TEXT,
    tipo_contrato TEXT NOT NULL DEFAULT 'indefinido',
    jornada TEXT NOT NULL DEFAULT 'completa',
    fecha_fin_contrato TEXT,
    fecha_fin_prueba TEXT,
    fecha_baja TEXT,
    motivo_baja TEXT,
    notas TEXT,
    updated_by INTEGER,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE (trabajador_id)
);
CREATE INDEX IF NOT EXISTS ix_hue_rrhh_fichas_dni ON hue_rrhh_fichas (dni);

-- Nóminas mensuales (fuente de COSTE REAL de personal para la rentabilidad). Importes en céntimos.
CREATE TABLE IF NOT EXISTS hue_nominas (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    trabajador_id INTEGER NOT NULL,
    periodo TEXT NOT NULL,
    tipo TEXT NOT NULL DEFAULT 'mensual',
    bruto_cents INTEGER NOT NULL DEFAULT 0,
    ss_trabajador_cents INTEGER NOT NULL DEFAULT 0,
    irpf_cents INTEGER NOT NULL DEFAULT 0,
    neto_cents INTEGER NOT NULL DEFAULT 0,
    ss_empresa_cents INTEGER NOT NULL DEFAULT 0,
    otros_costes_cents INTEGER NOT NULL DEFAULT 0,
    coste_empresa_cents INTEGER NOT NULL DEFAULT 0,
    horas_extra REAL NOT NULL DEFAULT 0,
    horas_extra_cents INTEGER NOT NULL DEFAULT 0,
    dietas_cents INTEGER NOT NULL DEFAULT 0,
    pdf_ruta TEXT,
    pdf_nombre TEXT,
    origen TEXT NOT NULL DEFAULT 'manual',
    notas TEXT,
    created_by INTEGER,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE (trabajador_id, periodo, tipo)
);
CREATE INDEX IF NOT EXISTS ix_hue_nominas_periodo ON hue_nominas (periodo);

-- Documentos del trabajador (contrato, nómina, DNI, certificado, PRL, otros) con caducidad
CREATE TABLE IF NOT EXISTS hue_rrhh_documentos (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    trabajador_id INTEGER NOT NULL,
    tipo TEXT NOT NULL DEFAULT 'otro',
    nombre TEXT NOT NULL,
    ruta TEXT NOT NULL,
    fichero TEXT,
    mime TEXT,
    size_bytes INTEGER NOT NULL DEFAULT 0,
    periodo TEXT,
    fecha_caducidad TEXT,
    notas TEXT,
    subido_por INTEGER,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS ix_hue_rrhh_docs_trab ON hue_rrhh_documentos (trabajador_id, tipo);
CREATE INDEX IF NOT EXISTS ix_hue_rrhh_docs_cad ON hue_rrhh_documentos (fecha_caducidad);

-- Evaluaciones de desempeño + objetivos
CREATE TABLE IF NOT EXISTS hue_evaluaciones (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    trabajador_id INTEGER NOT NULL,
    evaluador_user_id INTEGER,
    evaluador_nombre TEXT,
    fecha TEXT NOT NULL,
    periodo TEXT NOT NULL,
    puntuacion INTEGER NOT NULL DEFAULT 5,
    comentarios TEXT,
    plan_mejora TEXT,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS ix_hue_evaluaciones_trab ON hue_evaluaciones (trabajador_id, fecha);

CREATE TABLE IF NOT EXISTS hue_evaluacion_objetivos (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    evaluacion_id INTEGER NOT NULL,
    titulo TEXT NOT NULL,
    estado TEXT NOT NULL DEFAULT 'parcial',
    orden INTEGER NOT NULL DEFAULT 0
);
CREATE INDEX IF NOT EXISTS ix_hue_eval_obj_eval ON hue_evaluacion_objetivos (evaluacion_id);

-- ---- contabilidad.install.sqlite.sql ----
CREATE TABLE IF NOT EXISTS hue_gastos_generales (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    fecha TEXT NOT NULL,
    categoria TEXT NOT NULL DEFAULT 'otros',
    proveedor TEXT,
    concepto TEXT NOT NULL,
    num_factura TEXT,
    base_cents INTEGER NOT NULL DEFAULT 0,
    iva_pct REAL NOT NULL DEFAULT 21,
    iva_cents INTEGER NOT NULL DEFAULT 0,
    total_cents INTEGER NOT NULL DEFAULT 0,
    pagado INTEGER NOT NULL DEFAULT 0,
    fecha_pago TEXT,
    notas TEXT,
    created_by INTEGER,
    created_at TEXT,
    updated_at TEXT
);
CREATE INDEX IF NOT EXISTS ix_hue_gg_fecha ON hue_gastos_generales (fecha);
CREATE INDEX IF NOT EXISTS ix_hue_gg_categoria ON hue_gastos_generales (categoria, fecha);

-- ---- demo.install.sqlite.sql ----
-- huerta_erp · Datos de demostración: registro exacto de lo sembrado (tabla + id, clave o valor previo) para borrarlo sin rastro.
-- Paridad estricta con demo.install.mysql.sql. Sin punto y coma dentro de literales.
CREATE TABLE IF NOT EXISTS tec_demo_registro (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    tabla TEXT NOT NULL,
    registro_id INTEGER NOT NULL DEFAULT 0,
    clave TEXT,
    accion TEXT NOT NULL DEFAULT 'insert',
    datos TEXT,
    created_at TEXT
);
CREATE INDEX IF NOT EXISTS ix_tec_demo_reg_tabla ON tec_demo_registro (tabla, registro_id);

