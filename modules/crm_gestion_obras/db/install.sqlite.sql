-- ═══════════════════════════════════════════════════════════════════════════
-- CORECONS · crm_gestion_obras — esquema SQLite (idempotente)
-- Prefijo go_. Fechas ISO (YYYY-MM-DD), dinero REAL con punto decimal.
-- Clientes = tabla core `clients`; usuarios = tabla core `users`.
-- ═══════════════════════════════════════════════════════════════════════════

-- ── Transversales ────────────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS go_settings (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    clave TEXT NOT NULL UNIQUE,
    valor TEXT,
    grupo TEXT NOT NULL DEFAULT 'general',
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS go_notificaciones (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER NOT NULL DEFAULT 1,
    tipo TEXT NOT NULL DEFAULT 'info',        -- info|alerta|exito|riesgo
    titulo TEXT NOT NULL,
    mensaje TEXT,
    link TEXT,
    is_read INTEGER NOT NULL DEFAULT 0,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_go_notif_user ON go_notificaciones(user_id, is_read);

CREATE TABLE IF NOT EXISTS go_auditoria (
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
CREATE INDEX IF NOT EXISTS idx_go_audit_ent ON go_auditoria(entidad, entidad_id);

CREATE TABLE IF NOT EXISTS go_numeracion (
    prefijo TEXT NOT NULL,                    -- PRE|OBR|CERT|FAC|OC|INC
    anio INTEGER NOT NULL,
    ultimo INTEGER NOT NULL DEFAULT 0,
    PRIMARY KEY (prefijo, anio)
);

-- ── CRM comercial ────────────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS go_leads (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    nombre TEXT NOT NULL,
    empresa TEXT,
    telefono TEXT,
    email TEXT,
    canal TEXT NOT NULL DEFAULT 'manual',     -- web|idealista|fotocasa|facebook|linkedin|instagram|google_ads|meta_ads|referido|manual
    tipo_proyecto TEXT NOT NULL DEFAULT 'reforma_integral', -- reforma_integral|bano|cocina|obra_nueva|local|rehabilitacion|fachada|otro
    zona TEXT,
    presupuesto_estimado REAL,
    clasificacion TEXT NOT NULL DEFAULT 'frio',  -- caliente|templado|frio  (IA)
    score INTEGER NOT NULL DEFAULT 0,            -- 0-100 (IA)
    prob_cierre REAL NOT NULL DEFAULT 0,         -- 0-100 % (IA)
    estado TEXT NOT NULL DEFAULT 'nuevo',        -- nuevo|contactado|cualificado|descartado
    motivo_descarte TEXT,
    agente_id INTEGER,                           -- users.id
    client_id INTEGER,                           -- clients.id si ya es cliente
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_go_leads_estado ON go_leads(estado, clasificacion);

-- Timeline 360º compartido: leads y clientes
CREATE TABLE IF NOT EXISTS go_interacciones (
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
CREATE INDEX IF NOT EXISTS idx_go_inter_ent ON go_interacciones(entity_type, entity_id);
CREATE INDEX IF NOT EXISTS idx_go_inter_cli ON go_interacciones(client_id);

CREATE TABLE IF NOT EXISTS go_oportunidades (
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
    presupuesto_id INTEGER,                    -- go_presupuestos
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_go_opp_etapa ON go_oportunidades(estado, etapa);

CREATE TABLE IF NOT EXISTS go_etapas (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    clave TEXT NOT NULL UNIQUE,
    label TEXT NOT NULL,
    color TEXT NOT NULL DEFAULT 'slate',
    icon TEXT NOT NULL DEFAULT 'circle',
    orden INTEGER NOT NULL DEFAULT 0,
    activo INTEGER NOT NULL DEFAULT 1
);

CREATE TABLE IF NOT EXISTS go_preventas (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    oportunidad_id INTEGER,
    client_id INTEGER NOT NULL,
    condiciones TEXT,
    importe_senal REAL NOT NULL DEFAULT 0,
    forma_pago TEXT NOT NULL DEFAULT 'transferencia', -- transferencia|domiciliacion|tarjeta|efectivo
    estado TEXT NOT NULL DEFAULT 'pendiente',  -- pendiente|confirmada|cancelada
    fecha TEXT NOT NULL,
    contrato_generado INTEGER NOT NULL DEFAULT 0,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

-- ── Presupuestos IA ──────────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS go_presupuestos (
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
CREATE INDEX IF NOT EXISTS idx_go_pre_estado ON go_presupuestos(estado);
CREATE INDEX IF NOT EXISTS idx_go_pre_cli ON go_presupuestos(client_id);

CREATE TABLE IF NOT EXISTS go_presupuesto_capitulos (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    presupuesto_id INTEGER NOT NULL,
    codigo TEXT NOT NULL DEFAULT '',
    nombre TEXT NOT NULL,
    orden INTEGER NOT NULL DEFAULT 100
);
CREATE INDEX IF NOT EXISTS idx_go_cap_pre ON go_presupuesto_capitulos(presupuesto_id);

CREATE TABLE IF NOT EXISTS go_presupuesto_partidas (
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
    material_id INTEGER,                       -- go_materiales
    proveedor_id INTEGER,                      -- go_proveedores (elegido)
    categoria_mo TEXT,                         -- go_categorias.nombre para el coste/hora
    horas_mo REAL NOT NULL DEFAULT 0,          -- horas de mano de obra por unidad (rendimiento)
    rendimiento TEXT,                          -- texto de referencia (ej. 0,45 h/m²)
    fuente_precio TEXT NOT NULL DEFAULT 'manual', -- proveedor|rrhh|catalogo|historial|banco|manual
    orden INTEGER NOT NULL DEFAULT 100
);
CREATE INDEX IF NOT EXISTS idx_go_par_pre ON go_presupuesto_partidas(presupuesto_id);
CREATE INDEX IF NOT EXISTS idx_go_par_cap ON go_presupuesto_partidas(capitulo_id);

-- Banco de precios (propio + bancos externos importados)
CREATE TABLE IF NOT EXISTS go_precios (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    codigo TEXT NOT NULL,
    descripcion TEXT NOT NULL,
    unidad TEXT NOT NULL DEFAULT 'ud',
    precio_base REAL NOT NULL DEFAULT 0,
    fuente TEXT NOT NULL DEFAULT 'propio',     -- propio|bc3|fiebdc|preoc
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_go_precios_cod ON go_precios(codigo);

-- ── Proyectos y obras ────────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS go_obras (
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
    jefe_obra_id INTEGER,                      -- go_trabajadores.id (es_jefe_obra=1)
    estado TEXT NOT NULL DEFAULT 'planificacion', -- planificacion|ejecucion|parada|terminada|entregada
    progreso_pct REAL NOT NULL DEFAULT 0,      -- calc desde cronograma
    importe_contratado REAL NOT NULL DEFAULT 0, -- PEC baseline (read-only)
    umbral_desviacion_pct REAL NOT NULL DEFAULT 10,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_go_obras_estado ON go_obras(estado);
CREATE INDEX IF NOT EXISTS idx_go_obras_cli ON go_obras(client_id);

CREATE TABLE IF NOT EXISTS go_crono_tareas (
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
CREATE INDEX IF NOT EXISTS idx_go_crono_obra ON go_crono_tareas(obra_id);

CREATE TABLE IF NOT EXISTS go_tareas (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    obra_id INTEGER NOT NULL,
    titulo TEXT NOT NULL,
    descripcion TEXT,
    responsable_id INTEGER,                    -- go_trabajadores.id
    prioridad TEXT NOT NULL DEFAULT 'media',   -- baja|media|alta|urgente
    fecha_limite TEXT,
    estado TEXT NOT NULL DEFAULT 'pendiente',  -- pendiente|en_curso|completada
    recursos TEXT,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_go_tareas_obra ON go_tareas(obra_id, estado);

CREATE TABLE IF NOT EXISTS go_subcontratas (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    obra_id INTEGER NOT NULL,
    proveedor_id INTEGER NOT NULL,             -- go_proveedores
    tipo_trabajo TEXT NOT NULL,
    importe REAL NOT NULL DEFAULT 0,
    estado TEXT NOT NULL DEFAULT 'activa',     -- activa|finalizada|cancelada
    puntualidad INTEGER,                       -- 1-5
    calidad INTEGER,                           -- 1-5
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_go_sub_obra ON go_subcontratas(obra_id);

CREATE TABLE IF NOT EXISTS go_subcontrata_hitos (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    subcontrata_id INTEGER NOT NULL,
    concepto TEXT NOT NULL,
    importe REAL NOT NULL DEFAULT 0,
    fecha TEXT,
    pagado INTEGER NOT NULL DEFAULT 0,
    pagado_at TEXT
);

CREATE TABLE IF NOT EXISTS go_documentos (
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
CREATE INDEX IF NOT EXISTS idx_go_docs_obra ON go_documentos(obra_id);

-- Incidencias compartidas: obra (ejecución) y postventa
CREATE TABLE IF NOT EXISTS go_incidencias (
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
CREATE INDEX IF NOT EXISTS idx_go_inc_ambito ON go_incidencias(ambito, estado);
CREATE INDEX IF NOT EXISTS idx_go_inc_obra ON go_incidencias(obra_id);

CREATE TABLE IF NOT EXISTS go_incidencia_acciones (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    incidencia_id INTEGER NOT NULL,
    accion TEXT NOT NULL,
    user_id INTEGER NOT NULL DEFAULT 1,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

-- ── Control financiero ───────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS go_certificaciones (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    numero TEXT NOT NULL UNIQUE,               -- CERT-2026-0001
    obra_id INTEGER NOT NULL,
    fase TEXT NOT NULL,
    pct_completado REAL NOT NULL DEFAULT 0,
    importe REAL NOT NULL DEFAULT 0,
    evidencias TEXT,
    factura_id INTEGER,                        -- go_facturas emitida
    estado TEXT NOT NULL DEFAULT 'emitida',    -- emitida|facturada
    fecha TEXT NOT NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_go_cert_obra ON go_certificaciones(obra_id);

CREATE TABLE IF NOT EXISTS go_facturas (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    numero TEXT NOT NULL UNIQUE,               -- FAC-2026-0001 (emitidas) | nº proveedor (recibidas)
    direccion TEXT NOT NULL DEFAULT 'emitida', -- emitida|recibida
    client_id INTEGER,                         -- emitidas
    proveedor_id INTEGER,                      -- recibidas (go_proveedores)
    obra_id INTEGER,
    certificacion_id INTEGER,
    pedido_id INTEGER,                         -- go_pedidos (recibidas ligadas a OC)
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
CREATE INDEX IF NOT EXISTS idx_go_fac_dir ON go_facturas(direccion, estado);
CREATE INDEX IF NOT EXISTS idx_go_fac_obra ON go_facturas(obra_id);

CREATE TABLE IF NOT EXISTS go_tesoreria (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    tipo TEXT NOT NULL DEFAULT 'cobro',        -- pago|cobro|deposito
    concepto TEXT NOT NULL,
    importe REAL NOT NULL DEFAULT 0,
    fecha_prevista TEXT NOT NULL,
    fecha_real TEXT,
    estado TEXT NOT NULL DEFAULT 'previsto',   -- previsto|realizado|vencido
    obra_id INTEGER,
    factura_id INTEGER,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_go_tes_estado ON go_tesoreria(estado, fecha_prevista);

CREATE TABLE IF NOT EXISTS go_avales (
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
CREATE TABLE IF NOT EXISTS go_costes (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    obra_id INTEGER NOT NULL,
    partida_id INTEGER,                        -- go_presupuesto_partidas (opcional)
    categoria TEXT NOT NULL DEFAULT 'otros',   -- materiales|mano_obra|subcontratas|otros
    origen TEXT NOT NULL DEFAULT 'manual',     -- fichaje|parte|pedido|factura_prov|subcontrata|manual
    origen_id INTEGER,                         -- id de la fila origen (idempotencia)
    concepto TEXT NOT NULL,
    importe REAL NOT NULL DEFAULT 0,
    fecha TEXT NOT NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_go_costes_obra ON go_costes(obra_id, categoria);
CREATE UNIQUE INDEX IF NOT EXISTS uq_go_costes_origen ON go_costes(origen, origen_id) WHERE origen_id IS NOT NULL;

-- ── RRHH y partes ────────────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS go_trabajadores (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    nombre TEXT NOT NULL,
    categoria TEXT NOT NULL DEFAULT 'peon',    -- go_categorias.nombre
    coste_hora REAL NOT NULL DEFAULT 0,        -- coste/hora individual
    telefono TEXT,
    email TEXT,
    estado TEXT NOT NULL DEFAULT 'activo',     -- activo|baja|inactivo
    fecha_alta TEXT,
    es_jefe_obra INTEGER NOT NULL DEFAULT 0,
    user_id INTEGER,                           -- users.id si tiene acceso
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_go_trab_estado ON go_trabajadores(estado, categoria);

CREATE TABLE IF NOT EXISTS go_categorias (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    nombre TEXT NOT NULL UNIQUE,               -- oficial_1a|oficial_2a|peon|electricista|fontanero|encargado|...
    label TEXT NOT NULL,
    coste_hora_convenio REAL NOT NULL DEFAULT 0,
    coste_hora_real REAL,                      -- calculado desde fichajes/partes (job)
    rendimiento_ref REAL,                      -- h/ud de referencia
    justificacion_ajuste TEXT,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS go_fichajes (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    trabajador_id INTEGER NOT NULL,
    obra_id INTEGER NOT NULL,
    partida_id INTEGER,
    fecha TEXT NOT NULL,
    horas REAL NOT NULL DEFAULT 0,
    tipo TEXT NOT NULL DEFAULT 'normal',       -- normal|extra
    origen TEXT NOT NULL DEFAULT 'manual',     -- manual|parte
    parte_id INTEGER,                          -- go_partes si procede de un parte validado
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_go_fich_obra ON go_fichajes(obra_id, fecha);
CREATE INDEX IF NOT EXISTS idx_go_fich_trab ON go_fichajes(trabajador_id, fecha);

CREATE TABLE IF NOT EXISTS go_partes (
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
CREATE INDEX IF NOT EXISTS idx_go_partes_obra ON go_partes(obra_id, fecha);

CREATE TABLE IF NOT EXISTS go_ausencias (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    trabajador_id INTEGER NOT NULL,
    tipo TEXT NOT NULL DEFAULT 'vacaciones',   -- vacaciones|baja|permiso
    fecha_inicio TEXT NOT NULL,
    fecha_fin TEXT NOT NULL,
    turno TEXT,
    notas TEXT,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_go_aus_trab ON go_ausencias(trabajador_id, fecha_inicio);

CREATE TABLE IF NOT EXISTS go_epis (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    trabajador_id INTEGER NOT NULL,
    epi TEXT NOT NULL,
    fecha_entrega TEXT NOT NULL,
    notas TEXT
);

CREATE TABLE IF NOT EXISTS go_prl (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    trabajador_id INTEGER NOT NULL,
    formacion TEXT NOT NULL,
    estado TEXT NOT NULL DEFAULT 'vigente',    -- vigente|caducada|pendiente
    fecha TEXT,
    fecha_caducidad TEXT
);

-- ── Compras y proveedores ────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS go_proveedores (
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

CREATE TABLE IF NOT EXISTS go_materiales (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    codigo TEXT NOT NULL UNIQUE,
    nombre TEXT NOT NULL,
    categoria TEXT NOT NULL DEFAULT 'general', -- estructura|albanileria|fontaneria|electricidad|carpinteria|pintura|aislamiento|revestimientos|general
    unidad TEXT NOT NULL DEFAULT 'ud',
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS go_tarifas (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    material_id INTEGER NOT NULL,
    proveedor_id INTEGER NOT NULL,
    precio REAL NOT NULL DEFAULT 0,
    unidad TEXT NOT NULL DEFAULT 'ud',
    preferido INTEGER NOT NULL DEFAULT 0,      -- proveedor preferido para este material
    fecha_actualizacion TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE (material_id, proveedor_id)
);
CREATE INDEX IF NOT EXISTS idx_go_tarifas_mat ON go_tarifas(material_id);

CREATE TABLE IF NOT EXISTS go_tarifa_historial (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    tarifa_id INTEGER NOT NULL,
    precio_anterior REAL,
    precio_nuevo REAL NOT NULL,
    fecha TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS go_pedidos (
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
CREATE INDEX IF NOT EXISTS idx_go_ped_estado ON go_pedidos(estado);
CREATE INDEX IF NOT EXISTS idx_go_ped_obra ON go_pedidos(obra_id);

CREATE TABLE IF NOT EXISTS go_pedido_lineas (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    pedido_id INTEGER NOT NULL,
    material_id INTEGER,
    descripcion TEXT NOT NULL,
    cantidad REAL NOT NULL DEFAULT 1,
    precio REAL NOT NULL DEFAULT 0,
    importe REAL NOT NULL DEFAULT 0,
    recibido INTEGER NOT NULL DEFAULT 0
);
CREATE INDEX IF NOT EXISTS idx_go_pedlin_ped ON go_pedido_lineas(pedido_id);

-- ── Postventa y garantías ────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS go_garantias (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    obra_id INTEGER NOT NULL,
    tipo TEXT NOT NULL DEFAULT 'acabados',     -- acabados|instalaciones|estructural (LOE 10 años)
    fecha_inicio TEXT NOT NULL,
    duracion_meses INTEGER NOT NULL DEFAULT 12,
    fecha_fin TEXT NOT NULL,
    estado TEXT NOT NULL DEFAULT 'activa',     -- activa|vencida
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_go_gar_obra ON go_garantias(obra_id);

-- ── IA y analítica ───────────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS go_riesgos (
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
CREATE INDEX IF NOT EXISTS idx_go_riesgos_obra ON go_riesgos(obra_id, estado);

CREATE TABLE IF NOT EXISTS go_paneles (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER NOT NULL DEFAULT 1,
    nombre TEXT NOT NULL,
    widgets_json TEXT NOT NULL DEFAULT '[]',
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS go_mercado (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    region TEXT NOT NULL,
    zona TEXT NOT NULL,
    precio_m2 REAL NOT NULL DEFAULT 0,
    tendencia_pct REAL NOT NULL DEFAULT 0,
    demanda TEXT NOT NULL DEFAULT 'media',     -- alta|media|baja
    fecha TEXT NOT NULL
);

CREATE TABLE IF NOT EXISTS go_sentimientos (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    entity_type TEXT NOT NULL DEFAULT 'encuesta', -- encuesta|email|interaccion
    entity_id INTEGER,
    client_id INTEGER,
    texto TEXT NOT NULL,
    sentimiento TEXT NOT NULL DEFAULT 'neutral',  -- positivo|negativo|neutral
    tema TEXT,                                     -- plazos|calidad|precio|trato|limpieza|otro
    fecha TEXT NOT NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

-- ── Configuración ────────────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS go_catalogo (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    codigo TEXT NOT NULL UNIQUE,
    descripcion TEXT NOT NULL,
    unidad TEXT NOT NULL DEFAULT 'ud',
    precio REAL NOT NULL DEFAULT 0,
    categoria TEXT NOT NULL DEFAULT 'general',
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

-- Categorías de material del catálogo/tarifas (go_catalogo.categoria,
-- go_materiales.categoria). nombre es la clave estable referenciada por esas
-- columnas: gestionable desde Catálogo de precios (crear/editar/eliminar).
CREATE TABLE IF NOT EXISTS go_categorias_material (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    nombre TEXT NOT NULL UNIQUE,
    label TEXT NOT NULL,
    color TEXT NOT NULL DEFAULT 'slate',
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
INSERT OR IGNORE INTO go_categorias_material (nombre, label, color) VALUES
  ('estructura',     'Estructura',     'indigo'),
  ('albanileria',    'Albañilería',    'orange'),
  ('fontaneria',     'Fontanería',     'sky'),
  ('electricidad',   'Electricidad',   'amber'),
  ('carpinteria',    'Carpintería',    'teal'),
  ('pintura',        'Pintura',        'fuchsia'),
  ('aislamiento',    'Aislamiento',    'violet'),
  ('revestimientos', 'Revestimientos', 'lime'),
  ('general',        'General',        'slate');

CREATE TABLE IF NOT EXISTS go_plantillas (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    nombre TEXT NOT NULL,
    tipo_obra TEXT NOT NULL DEFAULT 'reforma_integral',
    gg_pct REAL NOT NULL DEFAULT 13,
    bi_pct REAL NOT NULL DEFAULT 6,
    indirectos_pct REAL NOT NULL DEFAULT 0,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS go_plantilla_partidas (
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
CREATE INDEX IF NOT EXISTS idx_go_pltpar_plt ON go_plantilla_partidas(plantilla_id);

-- ── Datos maestros / reference data (necesarios para operar, NO son datos demo) ──
-- Categorías de oficio del convenio de construcción con su coste/hora de convenio.
-- coste_hora_real queda NULL hasta que el job lo calcule desde fichajes reales.
-- Idempotente (nombre es UNIQUE): reinstalar no duplica.
INSERT OR IGNORE INTO go_categorias (nombre, label, coste_hora_convenio, coste_hora_real) VALUES
  ('oficial_1a',   'Oficial 1ª',   24.50, NULL),
  ('oficial_2a',   'Oficial 2ª',   22.10, NULL),
  ('peon',         'Peón',         19.80, NULL),
  ('electricista', 'Electricista', 26.00, NULL),
  ('fontanero',    'Fontanero',    25.50, NULL),
  ('encargado',    'Encargado',    29.00, NULL),
  ('alicatador',   'Alicatador',   24.00, NULL),
  ('pintor',       'Pintor',       22.50, NULL);
