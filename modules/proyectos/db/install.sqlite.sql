-- Proyectos · esquema SQLite (idempotente)
-- Prefijo pj_. Fechas ISO (YYYY-MM-DD), decimales con punto.

CREATE TABLE IF NOT EXISTS pj_settings (
    setting_key   TEXT PRIMARY KEY,
    setting_value TEXT
);

CREATE TABLE IF NOT EXISTS pj_notificaciones (
    id         INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id    INTEGER,
    tipo       TEXT NOT NULL DEFAULT 'info',           -- info|success|warning|error
    titulo     TEXT NOT NULL,
    mensaje    TEXT,
    link       TEXT,
    clave      TEXT,                                    -- clave de idempotencia de jobs (p.ej. tarea_vencida:12:2026-07-22)
    leida      INTEGER NOT NULL DEFAULT 0,
    created_at TEXT NOT NULL DEFAULT (datetime('now'))
);
CREATE UNIQUE INDEX IF NOT EXISTS idx_pj_notif_clave ON pj_notificaciones (clave) WHERE clave IS NOT NULL;

CREATE TABLE IF NOT EXISTS pj_auditoria (
    id          INTEGER PRIMARY KEY AUTOINCREMENT,
    proyecto_id INTEGER,
    entidad     TEXT NOT NULL,                          -- pj_proyectos|pj_tareas|pj_hitos|...
    entidad_id  INTEGER,
    user_id     INTEGER,
    user_name   TEXT,
    accion      TEXT NOT NULL,                          -- crear|editar|eliminar|estado|asignar|fecha|dependencia
    campo       TEXT,
    valor_old   TEXT,
    valor_new   TEXT,
    created_at  TEXT NOT NULL DEFAULT (datetime('now'))
);
CREATE INDEX IF NOT EXISTS idx_pj_audit_proyecto ON pj_auditoria (proyecto_id, created_at);

CREATE TABLE IF NOT EXISTS pj_proyectos (
    id                  INTEGER PRIMARY KEY AUTOINCREMENT,
    nombre              TEXT NOT NULL,
    client_id           INTEGER,                        -- FK lógica a clients (core)
    cliente_nombre      TEXT,                           -- cache de nombre para listados/exports
    objetivo            TEXT,
    fase                TEXT NOT NULL DEFAULT 'planificacion',  -- planificacion|en_curso|en_revision|cerrado
    salud               TEXT NOT NULL DEFAULT 'verde',          -- verde|ambar|rojo
    responsable_user_id INTEGER,
    fecha_inicio        TEXT,
    fecha_fin           TEXT,
    presupuesto_importe REAL,
    presupuesto_horas   REAL,
    criterios_exito     TEXT,
    cadencia_revision   TEXT NOT NULL DEFAULT 'quincenal',      -- semanal|quincenal|mensual
    proxima_revision    TEXT,
    decisor_user_id     INTEGER,
    baseline_id         INTEGER,                        -- baseline activa (pj_baselines)
    plantilla_id        INTEGER,                        -- plantilla origen, si aplica
    archivado           INTEGER NOT NULL DEFAULT 0,
    created_at          TEXT NOT NULL DEFAULT (datetime('now')),
    updated_at          TEXT NOT NULL DEFAULT (datetime('now'))
);
CREATE INDEX IF NOT EXISTS idx_pj_proyectos_cliente ON pj_proyectos (client_id);

CREATE TABLE IF NOT EXISTS pj_iniciativas (
    id                  INTEGER PRIMARY KEY AUTOINCREMENT,
    proyecto_id         INTEGER NOT NULL,
    nombre              TEXT NOT NULL,
    color               TEXT NOT NULL DEFAULT 'indigo', -- indigo|emerald|amber|rose|sky|violet|slate
    responsable_user_id INTEGER,
    fecha_inicio        TEXT,
    fecha_fin           TEXT,
    orden               INTEGER NOT NULL DEFAULT 0,
    created_at          TEXT NOT NULL DEFAULT (datetime('now'))
);
CREATE INDEX IF NOT EXISTS idx_pj_iniciativas_proyecto ON pj_iniciativas (proyecto_id, orden);

CREATE TABLE IF NOT EXISTS pj_listas (
    id           INTEGER PRIMARY KEY AUTOINCREMENT,
    proyecto_id  INTEGER NOT NULL,
    iniciativa_id INTEGER,
    nombre       TEXT NOT NULL,
    orden        INTEGER NOT NULL DEFAULT 0
);
CREATE INDEX IF NOT EXISTS idx_pj_listas_proyecto ON pj_listas (proyecto_id, orden);

CREATE TABLE IF NOT EXISTS pj_tareas (
    id               INTEGER PRIMARY KEY AUTOINCREMENT,
    proyecto_id      INTEGER NOT NULL,
    iniciativa_id    INTEGER,
    lista_id         INTEGER,
    parent_id        INTEGER,                           -- NULL = tarea; con valor = subtarea
    titulo           TEXT NOT NULL,
    descripcion      TEXT,
    asignado_user_id INTEGER,
    seguidores       TEXT,                              -- JSON array de user_ids
    estado           TEXT NOT NULL DEFAULT 'por_hacer', -- por_hacer|en_curso|en_revision|hecho
    prioridad        TEXT NOT NULL DEFAULT 'media',     -- baja|media|alta|urgente
    fecha_inicio     TEXT,
    fecha_limite     TEXT,
    horas_estimadas  REAL,
    horas_reales     REAL NOT NULL DEFAULT 0,           -- cache: suma de pj_horas
    avance           INTEGER NOT NULL DEFAULT 0,        -- 0-100
    avance_auto      INTEGER NOT NULL DEFAULT 1,        -- 1 = calculado desde subtareas si las hay
    orden            INTEGER NOT NULL DEFAULT 0,
    completada_at    TEXT,
    recordatorio_enviado INTEGER NOT NULL DEFAULT 0,    -- aviso de fecha límite ya emitido
    created_at       TEXT NOT NULL DEFAULT (datetime('now')),
    updated_at       TEXT NOT NULL DEFAULT (datetime('now'))
);
CREATE INDEX IF NOT EXISTS idx_pj_tareas_proyecto ON pj_tareas (proyecto_id, estado);
CREATE INDEX IF NOT EXISTS idx_pj_tareas_asignado ON pj_tareas (asignado_user_id, estado);
CREATE INDEX IF NOT EXISTS idx_pj_tareas_parent   ON pj_tareas (parent_id);

CREATE TABLE IF NOT EXISTS pj_dependencias (
    id            INTEGER PRIMARY KEY AUTOINCREMENT,
    proyecto_id   INTEGER NOT NULL,
    tarea_id      INTEGER NOT NULL,                     -- la tarea que depende
    depende_de_id INTEGER NOT NULL,                     -- debe completarse antes
    UNIQUE (tarea_id, depende_de_id)
);
CREATE INDEX IF NOT EXISTS idx_pj_dep_proyecto ON pj_dependencias (proyecto_id);

CREATE TABLE IF NOT EXISTS pj_baselines (
    id          INTEGER PRIMARY KEY AUTOINCREMENT,
    proyecto_id INTEGER NOT NULL,
    nombre      TEXT NOT NULL,
    snapshot    TEXT NOT NULL,                          -- JSON: tareas [{id,titulo,fecha_inicio,fecha_limite,horas_estimadas}], hitos
    created_by  INTEGER,
    created_at  TEXT NOT NULL DEFAULT (datetime('now'))
);

CREATE TABLE IF NOT EXISTS pj_hitos (
    id                  INTEGER PRIMARY KEY AUTOINCREMENT,
    proyecto_id         INTEGER NOT NULL,
    iniciativa_id       INTEGER,
    nombre              TEXT NOT NULL,
    tipo                TEXT NOT NULL DEFAULT 'hito',   -- entrega|hito
    descripcion         TEXT,
    fecha_objetivo      TEXT,
    estado              TEXT NOT NULL DEFAULT 'pendiente', -- pendiente|en_curso|entregado|aprobado
    requiere_aprobacion INTEGER NOT NULL DEFAULT 0,
    entregado_at        TEXT,
    aprobado_at         TEXT,
    aviso_enviado       INTEGER NOT NULL DEFAULT 0,
    created_at          TEXT NOT NULL DEFAULT (datetime('now'))
);
CREATE INDEX IF NOT EXISTS idx_pj_hitos_proyecto ON pj_hitos (proyecto_id, fecha_objetivo);

CREATE TABLE IF NOT EXISTS pj_documentos (
    id          INTEGER PRIMARY KEY AUTOINCREMENT,
    proyecto_id INTEGER NOT NULL,
    hito_id     INTEGER,                                -- adjunto de una entrega/hito, si aplica
    nombre      TEXT NOT NULL,
    media_id    INTEGER,                                -- FK lógica a core_media (módulo Medios)
    url         TEXT,                                   -- alternativa: enlace externo
    subido_por  INTEGER,
    created_at  TEXT NOT NULL DEFAULT (datetime('now'))
);
CREATE INDEX IF NOT EXISTS idx_pj_docs_proyecto ON pj_documentos (proyecto_id);

CREATE TABLE IF NOT EXISTS pj_riesgos (
    id                  INTEGER PRIMARY KEY AUTOINCREMENT,
    proyecto_id         INTEGER NOT NULL,
    descripcion         TEXT NOT NULL,
    probabilidad        TEXT NOT NULL DEFAULT 'media',  -- baja|media|alta
    impacto             TEXT NOT NULL DEFAULT 'medio',  -- bajo|medio|alto
    nivel               INTEGER NOT NULL DEFAULT 4,     -- prob(1-3) x impacto(1-3): 1-9
    mitigacion          TEXT,
    responsable_user_id INTEGER,
    estado              TEXT NOT NULL DEFAULT 'abierto', -- abierto|seguimiento|cerrado
    alerta_enviada      INTEGER NOT NULL DEFAULT 0,
    created_at          TEXT NOT NULL DEFAULT (datetime('now')),
    updated_at          TEXT NOT NULL DEFAULT (datetime('now'))
);
CREATE INDEX IF NOT EXISTS idx_pj_riesgos_proyecto ON pj_riesgos (proyecto_id, estado);

CREATE TABLE IF NOT EXISTS pj_revisiones (
    id                  INTEGER PRIMARY KEY AUTOINCREMENT,
    proyecto_id         INTEGER NOT NULL,
    fecha               TEXT NOT NULL,
    responsable_user_id INTEGER,
    estado              TEXT NOT NULL DEFAULT 'programada', -- programada|realizada
    acta                TEXT,                           -- notas de la revisión
    decisiones          TEXT,                           -- JSON array de strings
    autor_user_id       INTEGER,
    autor_nombre        TEXT,
    realizada_at        TEXT,
    recordatorio_enviado INTEGER NOT NULL DEFAULT 0,
    created_at          TEXT NOT NULL DEFAULT (datetime('now'))
);
CREATE INDEX IF NOT EXISTS idx_pj_revisiones_proyecto ON pj_revisiones (proyecto_id, fecha);

CREATE TABLE IF NOT EXISTS pj_horas (
    id          INTEGER PRIMARY KEY AUTOINCREMENT,
    proyecto_id INTEGER NOT NULL,
    tarea_id    INTEGER,
    user_id     INTEGER NOT NULL,
    fecha       TEXT NOT NULL,
    horas       REAL NOT NULL,
    nota        TEXT,
    origen      TEXT NOT NULL DEFAULT 'manual',         -- manual|cronometro
    created_at  TEXT NOT NULL DEFAULT (datetime('now'))
);
CREATE INDEX IF NOT EXISTS idx_pj_horas_proyecto ON pj_horas (proyecto_id, fecha);
CREATE INDEX IF NOT EXISTS idx_pj_horas_user     ON pj_horas (user_id, fecha);

CREATE TABLE IF NOT EXISTS pj_plantillas (
    id          INTEGER PRIMARY KEY AUTOINCREMENT,
    nombre      TEXT NOT NULL,
    tipo        TEXT NOT NULL DEFAULT 'general',        -- web|crm|automatizacion|ecommerce|app|marketing|general
    descripcion TEXT,
    estructura  TEXT NOT NULL,                          -- JSON: {iniciativas:[{nombre,color,listas:[{nombre,tareas:[{titulo,horas,offset_dias,duracion_dias,subtareas:[],depende_de:idx}]}]}],hitos:[{nombre,tipo,offset_dias}]}
    origen      TEXT NOT NULL DEFAULT 'manual',         -- manual|proyecto|ia
    created_at  TEXT NOT NULL DEFAULT (datetime('now')),
    updated_at  TEXT NOT NULL DEFAULT (datetime('now'))
);

CREATE TABLE IF NOT EXISTS pj_ia_drafts (
    id          INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id     INTEGER,
    descripcion TEXT NOT NULL,                          -- lo que escribió el usuario (histórico de iteraciones en params)
    params      TEXT,                                   -- JSON: {plazo_semanas, devs, tipo, historial:[...]}
    draft       TEXT NOT NULL,                          -- JSON del plan generado (mismo formato que pj_plantillas.estructura + fechas + estimacion + avisos)
    estado      TEXT NOT NULL DEFAULT 'borrador',       -- borrador|confirmado|descartado
    proyecto_id INTEGER,                                -- proyecto creado al confirmar
    motor       TEXT NOT NULL DEFAULT 'heuristico',     -- heuristico|llm
    created_at  TEXT NOT NULL DEFAULT (datetime('now')),
    updated_at  TEXT NOT NULL DEFAULT (datetime('now'))
);

CREATE TABLE IF NOT EXISTS pj_ticket_links (
    id           INTEGER PRIMARY KEY AUTOINCREMENT,
    proyecto_id  INTEGER NOT NULL,
    ticket_tabla TEXT NOT NULL,                         -- tabla core detectada (tickets|crm_tickets|...)
    ticket_id    INTEGER NOT NULL,
    titulo_cache TEXT,
    created_at   TEXT NOT NULL DEFAULT (datetime('now')),
    UNIQUE (proyecto_id, ticket_tabla, ticket_id)
);

CREATE TABLE IF NOT EXISTS pj_notas (
    id            INTEGER PRIMARY KEY AUTOINCREMENT,
    proyecto_id   INTEGER NOT NULL,
    autor_user_id INTEGER,
    autor_nombre  TEXT,
    body          TEXT NOT NULL,
    created_at    TEXT NOT NULL DEFAULT (datetime('now'))
);
CREATE INDEX IF NOT EXISTS idx_pj_notas_proyecto ON pj_notas (proyecto_id, created_at);

-- Ajustes por defecto (datos de referencia necesarios para que la UI sea usable)
INSERT OR IGNORE INTO pj_settings (setting_key, setting_value) VALUES
    ('umbral_carga_pct',       '130'),   -- % sobre la media del equipo que marca sobrecarga (rojo)
    ('umbral_carga_alto_pct',  '110'),   -- % sobre la media que marca carga alta (ámbar)
    ('capacidad_semanal_horas','35'),    -- capacidad por persona y semana
    ('dias_aviso_hito',        '7'),     -- avisar X días antes de un hito
    ('horas_dia_efectivas',    '6'),     -- horas efectivas/día que usa el estimador IA
    ('ia_temperatura',         '0.4');
