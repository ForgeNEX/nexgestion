-- Informatica TI: documentacion tecnica indexada por cliente (manuales,
-- contratos, configuraciones, runbooks). El archivo real se adjunta con el
-- selector de medios ya usado por activos/incidencias/credenciales
-- (core_media con entity_type = 'it_document'); esta tabla es el indice con
-- titulo, categoria, cliente, activo relacionado y responsable.

CREATE TABLE IF NOT EXISTS mod_it_documents (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    client_id INTEGER NOT NULL,
    asset_id INTEGER,
    assigned_user_id INTEGER,
    title TEXT NOT NULL,
    doc_type TEXT NOT NULL DEFAULT 'otro',
    external_url TEXT,
    notes TEXT,
    status TEXT NOT NULL DEFAULT 'vigente',
    created_by INTEGER,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_it_documents_client ON mod_it_documents(client_id);
CREATE INDEX IF NOT EXISTS idx_it_documents_asset ON mod_it_documents(asset_id);
CREATE INDEX IF NOT EXISTS idx_it_documents_type ON mod_it_documents(doc_type);

INSERT INTO module_group_permissions (module_slug, group_id, permission_key, is_allowed, created_at, updated_at)
SELECT 'informatica_ti', group_id, 'it_documentos.ver', is_allowed, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP
FROM module_group_permissions
WHERE module_slug = 'informatica_ti' AND permission_key = 'it_servicios.ver'
ON CONFLICT(module_slug, group_id, permission_key) DO UPDATE SET is_allowed = excluded.is_allowed, updated_at = CURRENT_TIMESTAMP;

INSERT INTO module_group_permissions (module_slug, group_id, permission_key, is_allowed, created_at, updated_at)
SELECT 'informatica_ti', group_id, 'it_documentos.gestionar', is_allowed, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP
FROM module_group_permissions
WHERE module_slug = 'informatica_ti' AND permission_key = 'it_servicios.gestionar'
ON CONFLICT(module_slug, group_id, permission_key) DO UPDATE SET is_allowed = excluded.is_allowed, updated_at = CURRENT_TIMESTAMP;
