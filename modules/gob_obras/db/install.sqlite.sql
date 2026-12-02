-- NEX Obras · gob_obras — esquema sqlite (9 tablas propias, incl. libro mayor gob_costes).
-- Derivado del monolito gestion_obras (go_→gob_); idempotente.

-- ── Proyectos y obras ────────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS gob_obras (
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
    jefe_obra_id INTEGER,                      -- gob_trabajadores.id (es_jefe_obra=1)
    estado TEXT NOT NULL DEFAULT 'planificacion', -- planificacion|ejecucion|parada|terminada|entregada
    progreso_pct REAL NOT NULL DEFAULT 0,      -- calc desde cronograma
    importe_contratado REAL NOT NULL DEFAULT 0, -- PEC baseline (read-only)
    umbral_desviacion_pct REAL NOT NULL DEFAULT 10,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_gob_obras_estado ON gob_obras(estado);

CREATE INDEX IF NOT EXISTS idx_gob_obras_cli ON gob_obras(client_id);

CREATE TABLE IF NOT EXISTS gob_crono_tareas (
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

CREATE INDEX IF NOT EXISTS idx_gob_crono_obra ON gob_crono_tareas(obra_id);

CREATE TABLE IF NOT EXISTS gob_tareas (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    obra_id INTEGER NOT NULL,
    titulo TEXT NOT NULL,
    descripcion TEXT,
    responsable_id INTEGER,                    -- gob_trabajadores.id
    prioridad TEXT NOT NULL DEFAULT 'media',   -- baja|media|alta|urgente
    fecha_limite TEXT,
    estado TEXT NOT NULL DEFAULT 'pendiente',  -- pendiente|en_curso|completada
    recursos TEXT,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_gob_tareas_obra ON gob_tareas(obra_id, estado);

CREATE TABLE IF NOT EXISTS gob_subcontratas (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    obra_id INTEGER NOT NULL,
    proveedor_id INTEGER NOT NULL,             -- gob_proveedores
    tipo_trabajo TEXT NOT NULL,
    importe REAL NOT NULL DEFAULT 0,
    estado TEXT NOT NULL DEFAULT 'activa',     -- activa|finalizada|cancelada
    puntualidad INTEGER,                       -- 1-5
    calidad INTEGER,                           -- 1-5
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_gob_sub_obra ON gob_subcontratas(obra_id);

CREATE TABLE IF NOT EXISTS gob_subcontrata_hitos (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    subcontrata_id INTEGER NOT NULL,
    concepto TEXT NOT NULL,
    importe REAL NOT NULL DEFAULT 0,
    fecha TEXT,
    pagado INTEGER NOT NULL DEFAULT 0,
    pagado_at TEXT
);

CREATE TABLE IF NOT EXISTS gob_documentos (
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

CREATE INDEX IF NOT EXISTS idx_gob_docs_obra ON gob_documentos(obra_id);

-- Incidencias compartidas: obra (ejecución) y postventa
CREATE TABLE IF NOT EXISTS gob_incidencias (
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

CREATE INDEX IF NOT EXISTS idx_gob_inc_ambito ON gob_incidencias(ambito, estado);

CREATE INDEX IF NOT EXISTS idx_gob_inc_obra ON gob_incidencias(obra_id);

CREATE TABLE IF NOT EXISTS gob_incidencia_acciones (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    incidencia_id INTEGER NOT NULL,
    accion TEXT NOT NULL,
    user_id INTEGER NOT NULL DEFAULT 1,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

-- Libro mayor de coste real por obra (la columna vertebral de la integración)
CREATE TABLE IF NOT EXISTS gob_costes (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    obra_id INTEGER NOT NULL,
    partida_id INTEGER,                        -- gob_presupuesto_partidas (opcional)
    categoria TEXT NOT NULL DEFAULT 'otros',   -- materiales|mano_obra|subcontratas|otros
    origen TEXT NOT NULL DEFAULT 'manual',     -- fichaje|parte|pedido|factura_prov|subcontrata|manual
    origen_id INTEGER,                         -- id de la fila origen (idempotencia)
    concepto TEXT NOT NULL,
    importe REAL NOT NULL DEFAULT 0,
    fecha TEXT NOT NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_gob_costes_obra ON gob_costes(obra_id, categoria);

CREATE UNIQUE INDEX IF NOT EXISTS uq_gob_costes_origen ON gob_costes(origen, origen_id) WHERE origen_id IS NOT NULL;

-- Caché de geocodificación (Nominatim/OpenStreetMap): guarda la dirección
-- consultada junto a sus coordenadas para no repetir llamadas al servicio
-- público. direccion_norm es la clave normalizada (minúsculas, sin acentos ni
-- signos) que calcula gobo_geo_cache_key().
CREATE TABLE IF NOT EXISTS gob_geocache (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    direccion_norm TEXT NOT NULL UNIQUE,
    direccion TEXT NOT NULL,
    lat REAL NOT NULL,
    lon REAL NOT NULL,
    display_name TEXT,
    origen TEXT NOT NULL DEFAULT 'nominatim',
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
