-- NEX Obras · gob_clientes360 — install (SQLite).
-- Tabla PROPIA del módulo: gob_interacciones (timeline 360º de clientes; los
-- leads de gob_seguimientos también anclan aquí sus interacciones vía
-- entity_type='lead'). CREATE del timeline del monolito renombrado
-- go_→gob_ (índices incluidos: en SQLite los nombres de índice son globales).

CREATE TABLE IF NOT EXISTS gob_interacciones (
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
CREATE INDEX IF NOT EXISTS idx_gob_inter_ent ON gob_interacciones(entity_type, entity_id);
CREATE INDEX IF NOT EXISTS idx_gob_inter_cli ON gob_interacciones(client_id);
