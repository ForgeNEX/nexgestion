CREATE TABLE IF NOT EXISTS agent_profiles (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    slug TEXT NOT NULL UNIQUE,
    name TEXT NOT NULL,
    description TEXT NULL,
    base_instruction TEXT NULL,
    confirmation_policy_json TEXT NULL,
    default_scopes_json TEXT NULL,
    knowledge_policy_json TEXT NULL,
    is_active INTEGER NOT NULL DEFAULT 1,
    created_by_user_id INTEGER NULL,
    updated_by_user_id INTEGER NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_agent_profiles_active ON agent_profiles(is_active);

CREATE TABLE IF NOT EXISTS agent_profile_api_keys (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    agent_profile_id INTEGER NOT NULL,
    api_key_id INTEGER NOT NULL,
    agent_name TEXT NULL,
    is_active INTEGER NOT NULL DEFAULT 1,
    last_used_at TEXT NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE(agent_profile_id, api_key_id),
    FOREIGN KEY (agent_profile_id) REFERENCES agent_profiles(id) ON DELETE CASCADE,
    FOREIGN KEY (api_key_id) REFERENCES api_keys(id) ON DELETE CASCADE
);

CREATE INDEX IF NOT EXISTS idx_agent_profile_api_key_lookup ON agent_profile_api_keys(api_key_id, is_active);

CREATE TABLE IF NOT EXISTS agent_knowledge_sections (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    section_key TEXT NOT NULL UNIQUE,
    title TEXT NOT NULL,
    content_markdown TEXT NULL,
    content_json TEXT NULL,
    visibility_policy_json TEXT NULL,
    sort_order INTEGER NOT NULL DEFAULT 100,
    is_active INTEGER NOT NULL DEFAULT 1,
    updated_by_user_id INTEGER NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_agent_knowledge_sections_active ON agent_knowledge_sections(is_active, sort_order);

CREATE TABLE IF NOT EXISTS agent_knowledge_snapshots (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    agent_profile_id INTEGER NULL,
    api_key_id INTEGER NOT NULL,
    snapshot_kind TEXT NOT NULL,
    version_hash TEXT NOT NULL,
    etag TEXT NOT NULL,
    payload_json TEXT NULL,
    rendered_markdown TEXT NULL,
    generated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    expires_at TEXT NULL,
    FOREIGN KEY (agent_profile_id) REFERENCES agent_profiles(id) ON DELETE SET NULL,
    FOREIGN KEY (api_key_id) REFERENCES api_keys(id) ON DELETE CASCADE
);

CREATE INDEX IF NOT EXISTS idx_agent_knowledge_snapshots_lookup ON agent_knowledge_snapshots(api_key_id, snapshot_kind, generated_at);
CREATE INDEX IF NOT EXISTS idx_agent_knowledge_snapshots_profile ON agent_knowledge_snapshots(agent_profile_id);

CREATE TABLE IF NOT EXISTS agent_memory_entries (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    api_key_id INTEGER NOT NULL,
    agent_profile_id INTEGER NULL,
    entity_type TEXT NULL,
    entity_id INTEGER NULL,
    memory_type TEXT NOT NULL,
    summary_text TEXT NOT NULL,
    detail_json TEXT NULL,
    priority INTEGER NOT NULL DEFAULT 50,
    token_weight INTEGER NOT NULL DEFAULT 0,
    is_pinned INTEGER NOT NULL DEFAULT 0,
    expires_at TEXT NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (api_key_id) REFERENCES api_keys(id) ON DELETE CASCADE,
    FOREIGN KEY (agent_profile_id) REFERENCES agent_profiles(id) ON DELETE SET NULL
);

CREATE INDEX IF NOT EXISTS idx_agent_memory_entries_lookup ON agent_memory_entries(api_key_id, entity_type, entity_id);
CREATE INDEX IF NOT EXISTS idx_agent_memory_entries_expiry ON agent_memory_entries(expires_at);

CREATE TABLE IF NOT EXISTS agent_activity_log (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    api_key_id INTEGER NOT NULL,
    agent_profile_id INTEGER NULL,
    agent_name TEXT NULL,
    correlation_id TEXT NULL,
    event_type TEXT NOT NULL,
    resource TEXT NOT NULL,
    request_meta_json TEXT NULL,
    response_meta_json TEXT NULL,
    status_code INTEGER NOT NULL DEFAULT 200,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (api_key_id) REFERENCES api_keys(id) ON DELETE CASCADE,
    FOREIGN KEY (agent_profile_id) REFERENCES agent_profiles(id) ON DELETE SET NULL
);

CREATE INDEX IF NOT EXISTS idx_agent_activity_log_api_key ON agent_activity_log(api_key_id, created_at);
CREATE INDEX IF NOT EXISTS idx_agent_activity_log_profile ON agent_activity_log(agent_profile_id, created_at);
CREATE INDEX IF NOT EXISTS idx_agent_activity_log_event ON agent_activity_log(event_type, created_at);

INSERT INTO agent_profiles (
    slug,
    name,
    description,
    base_instruction,
    confirmation_policy_json,
    default_scopes_json,
    knowledge_policy_json,
    is_active
)
SELECT
    'system-default',
    'System Default Agent',
    'Perfil base para agentes externos conectados al CRM.',
    'Lee primero el runtime profile, la policy del agente y el catálogo de acciones antes de ejecutar ninguna mutación. Nunca confirmes una acción sin entity_id verificable.',
    '{"mode":"mixed","require_confirmation_for":["tickets.reply","tickets.close","clients.write","prospects.convert"]}',
    '["agent:read"]',
    '{"max_memory_summary_chars":800,"max_memory_detail_chars":4000,"default_memory_ttl_days":30}',
    1
WHERE NOT EXISTS (
    SELECT 1
    FROM agent_profiles
    WHERE slug = 'system-default'
);

INSERT INTO agent_knowledge_sections (
    section_key,
    title,
    content_markdown,
    sort_order,
    is_active
)
SELECT
    'tenant_working_rules',
    'Reglas operativas del tenant',
    'Este bloque debe adaptarse por cliente. Úsalo para explicar límites, tono, reglas de negocio y cualquier excepción real del CRM desplegado.',
    100,
    1
WHERE NOT EXISTS (
    SELECT 1
    FROM agent_knowledge_sections
    WHERE section_key = 'tenant_working_rules'
);

INSERT INTO agent_knowledge_sections (
    section_key,
    title,
    content_markdown,
    sort_order,
    is_active
)
SELECT
    'memory_write_rules',
    'Reglas de escritura de memoria',
    '- Escribe solo resúmenes cortos y útiles.\n- No guardes secretos ni credenciales.\n- Antes de actuar, consulta el estado real del CRM.\n- Usa la memoria para evitar duplicados y para dejar el siguiente paso claro.',
    110,
    1
WHERE NOT EXISTS (
    SELECT 1
    FROM agent_knowledge_sections
    WHERE section_key = 'memory_write_rules'
);

INSERT INTO agent_knowledge_sections (
    section_key,
    title,
    content_markdown,
    sort_order,
    is_active
)
SELECT
    'response_confirmation_rules',
    'Reglas de confirmación de acciones',
    '- No afirmes éxito si falta entity_id.\n- Cita canonical_url o preview_url cuando el usuario pida prueba fuerte.\n- Si la API devuelve 403, interpreta falta de scope.\n- Si devuelve 422, interpreta payload inválido o regla de negocio.',
    120,
    1
WHERE NOT EXISTS (
    SELECT 1
    FROM agent_knowledge_sections
    WHERE section_key = 'response_confirmation_rules'
);
