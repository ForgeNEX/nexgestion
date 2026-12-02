-- NEX Obras · gob_rrhh — install SQLite (preview). Tablas PROPIAS del módulo,
-- renombradas go_→gob_ del monolito gestion_obras (índices incluidos: en SQLite
-- los nombres de índice son globales y chocarían con el monolito conviviendo).
-- gob_categorias (oficios) es de gob_base; gob_costes es de gob_obras.
-- obra_id es NULLABLE (a diferencia del monolito): el módulo Obras puede no
-- estar instalado y los fichajes/partes deben poder guardarse sin obra.

CREATE TABLE IF NOT EXISTS gob_trabajadores (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    nombre TEXT NOT NULL,
    categoria TEXT NOT NULL DEFAULT 'peon',    -- gob_categorias.nombre (gob_base)
    coste_hora REAL NOT NULL DEFAULT 0,        -- coste/hora individual
    telefono TEXT,
    email TEXT,
    estado TEXT NOT NULL DEFAULT 'activo',     -- activo|baja|inactivo
    fecha_alta TEXT,
    es_jefe_obra INTEGER NOT NULL DEFAULT 0,
    user_id INTEGER,                           -- users.id si tiene acceso
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_gob_trab_estado ON gob_trabajadores(estado, categoria);

CREATE TABLE IF NOT EXISTS gob_fichajes (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    trabajador_id INTEGER NOT NULL,
    obra_id INTEGER,                           -- gob_obras.id (NULL sin módulo Obras)
    partida_id INTEGER,
    fecha TEXT NOT NULL,
    horas REAL NOT NULL DEFAULT 0,
    tipo TEXT NOT NULL DEFAULT 'normal',       -- normal|extra
    origen TEXT NOT NULL DEFAULT 'manual',     -- manual|parte
    parte_id INTEGER,                          -- gob_partes si procede de un parte validado
    hora_inicio TEXT,                          -- HH:MM opcional, para calcular horas nocturnas
    hora_fin TEXT,
    lat REAL,                                  -- geolocalización opcional (app móvil)
    lng REAL,
    desde_app INTEGER NOT NULL DEFAULT 0,      -- 1 si el fichaje se marcó como enviado desde la app de campo
    horas_extra REAL NOT NULL DEFAULT 0,       -- derivado: exceso sobre 8h/día del trabajador
    horas_nocturnas REAL NOT NULL DEFAULT 0,   -- derivado: solape con 22:00-06:00 (requiere hora_inicio/hora_fin)
    dist_obra_m REAL,                          -- distancia (m) fichaje↔obra al guardar (NULL = no comprobable)
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_gob_fich_obra ON gob_fichajes(obra_id, fecha);
CREATE INDEX IF NOT EXISTS idx_gob_fich_trab ON gob_fichajes(trabajador_id, fecha);

CREATE TABLE IF NOT EXISTS gob_partes (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    trabajador_id INTEGER NOT NULL,
    obra_id INTEGER,                           -- gob_obras.id (NULL sin módulo Obras)
    fecha TEXT NOT NULL,
    tareas TEXT,
    horas REAL NOT NULL DEFAULT 0,
    materiales TEXT,
    observaciones TEXT,
    estado TEXT NOT NULL DEFAULT 'pendiente',  -- pendiente|validado
    sync_uid TEXT UNIQUE,                      -- idempotencia app de campo
    validado_by INTEGER,
    validado_at TEXT,
    fotos TEXT,                                -- JSON array de nombres de fichero en storage/
    incidencia TEXT,                           -- texto libre de incidencia reportada
    incidencia_severidad TEXT,                 -- baja|media|alta (solo si hay incidencia)
    firma_file TEXT,                           -- PNG de la firma del jefe de obra en storage/
    firma_nombre TEXT,                         -- nombre de quien firma
    firma_at TEXT,                             -- fecha/hora de la firma
    firma_user_id INTEGER,                     -- users.id de quien firma
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_gob_partes_obra ON gob_partes(obra_id, fecha);

CREATE TABLE IF NOT EXISTS gob_ausencias (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    trabajador_id INTEGER NOT NULL,
    tipo TEXT NOT NULL DEFAULT 'vacaciones',   -- vacaciones|baja|permiso
    fecha_inicio TEXT NOT NULL,
    fecha_fin TEXT NOT NULL,
    turno TEXT,
    notas TEXT,
    estado TEXT NOT NULL DEFAULT 'pendiente',  -- pendiente|aprobada|rechazada
    obra_id INTEGER,                           -- gob_obras.id opcional, para calendario por obra
    aprobado_by INTEGER,
    aprobado_at TEXT,
    motivo_rechazo TEXT,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_gob_aus_trab ON gob_ausencias(trabajador_id, fecha_inicio);
CREATE INDEX IF NOT EXISTS idx_gob_aus_estado ON gob_ausencias(estado);

-- Histórico de evolución del coste/hora real por categoría (una fila por
-- recálculo, alimenta el gráfico de evolución de costes_mo.php).
CREATE TABLE IF NOT EXISTS gob_coste_hora_historico (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    categoria TEXT NOT NULL,
    coste_hora REAL NOT NULL,
    fecha TEXT NOT NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_gob_coste_hist ON gob_coste_hora_historico(categoria, fecha);

-- Override individual de coste/hora (prioridad sobre el coste por categoría).
CREATE TABLE IF NOT EXISTS gob_coste_hora_trabajador (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    trabajador_id INTEGER NOT NULL UNIQUE,
    coste_hora REAL NOT NULL,
    notas TEXT,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

-- Documentos versionados del trabajador (contrato, DNI, certificados PRL…),
-- mismo patrón que gob_obras.gob_documentos. prl_id opcional: adjunto ligado
-- a una formación PRL concreta (views/trabajador_detalle.php, pestaña PRL).
CREATE TABLE IF NOT EXISTS gob_rrhh_documentos (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    trabajador_id INTEGER NOT NULL,
    prl_id INTEGER,
    nombre TEXT NOT NULL,
    tipo TEXT NOT NULL DEFAULT 'otro',         -- contrato|dni|certificado|formacion|otro
    version INTEGER NOT NULL DEFAULT 1,
    file_name TEXT,
    notas TEXT,
    uploaded_by INTEGER NOT NULL DEFAULT 1,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_gob_rrhh_docs_trab ON gob_rrhh_documentos(trabajador_id);

CREATE TABLE IF NOT EXISTS gob_epis (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    trabajador_id INTEGER NOT NULL,
    epi TEXT NOT NULL,
    fecha_entrega TEXT NOT NULL,
    fecha_caducidad TEXT,                      -- vida útil del EPI (opcional): alimenta las alertas
    notas TEXT
);

CREATE TABLE IF NOT EXISTS gob_prl (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    trabajador_id INTEGER NOT NULL,
    formacion TEXT NOT NULL,
    estado TEXT NOT NULL DEFAULT 'vigente',    -- vigente|caducada|pendiente
    fecha TEXT,
    fecha_caducidad TEXT
);
