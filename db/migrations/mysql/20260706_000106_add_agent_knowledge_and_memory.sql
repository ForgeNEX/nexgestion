CREATE TABLE IF NOT EXISTS agent_profiles (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    slug VARCHAR(120) NOT NULL,
    name VARCHAR(190) NOT NULL,
    description TEXT NULL,
    base_instruction MEDIUMTEXT NULL,
    confirmation_policy_json JSON NULL,
    default_scopes_json JSON NULL,
    knowledge_policy_json JSON NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_by_user_id INT NULL,
    updated_by_user_id INT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_agent_profiles_slug (slug),
    KEY idx_agent_profiles_active (is_active)
);

CREATE TABLE IF NOT EXISTS agent_profile_api_keys (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    agent_profile_id INT UNSIGNED NOT NULL,
    api_key_id INT UNSIGNED NOT NULL,
    agent_name VARCHAR(190) NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    last_used_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_agent_profile_api_key (agent_profile_id, api_key_id),
    KEY idx_agent_profile_api_key_lookup (api_key_id, is_active),
    CONSTRAINT fk_agent_profile_api_keys_profile
        FOREIGN KEY (agent_profile_id) REFERENCES agent_profiles(id)
        ON DELETE CASCADE,
    CONSTRAINT fk_agent_profile_api_keys_api_key
        FOREIGN KEY (api_key_id) REFERENCES api_keys(id)
        ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS agent_knowledge_sections (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    section_key VARCHAR(120) NOT NULL,
    title VARCHAR(190) NOT NULL,
    content_markdown MEDIUMTEXT NULL,
    content_json JSON NULL,
    visibility_policy_json JSON NULL,
    sort_order INT NOT NULL DEFAULT 100,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    updated_by_user_id INT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_agent_knowledge_sections_key (section_key),
    KEY idx_agent_knowledge_sections_active (is_active, sort_order)
);

CREATE TABLE IF NOT EXISTS agent_knowledge_snapshots (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    agent_profile_id INT UNSIGNED NULL,
    api_key_id INT UNSIGNED NOT NULL,
    snapshot_kind VARCHAR(50) NOT NULL,
    version_hash CHAR(40) NOT NULL,
    etag VARCHAR(80) NOT NULL,
    payload_json LONGTEXT NULL,
    rendered_markdown MEDIUMTEXT NULL,
    generated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    expires_at DATETIME NULL,
    KEY idx_agent_knowledge_snapshots_lookup (api_key_id, snapshot_kind, generated_at),
    KEY idx_agent_knowledge_snapshots_profile (agent_profile_id),
    CONSTRAINT fk_agent_knowledge_snapshots_profile
        FOREIGN KEY (agent_profile_id) REFERENCES agent_profiles(id)
        ON DELETE SET NULL,
    CONSTRAINT fk_agent_knowledge_snapshots_api_key
        FOREIGN KEY (api_key_id) REFERENCES api_keys(id)
        ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS agent_memory_entries (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    api_key_id INT UNSIGNED NOT NULL,
    agent_profile_id INT UNSIGNED NULL,
    entity_type VARCHAR(80) NULL,
    entity_id INT NULL,
    memory_type VARCHAR(80) NOT NULL,
    summary_text VARCHAR(800) NOT NULL,
    detail_json LONGTEXT NULL,
    priority INT NOT NULL DEFAULT 50,
    token_weight INT NOT NULL DEFAULT 0,
    is_pinned TINYINT(1) NOT NULL DEFAULT 0,
    expires_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_agent_memory_entries_lookup (api_key_id, entity_type, entity_id),
    KEY idx_agent_memory_entries_expiry (expires_at),
    CONSTRAINT fk_agent_memory_entries_api_key
        FOREIGN KEY (api_key_id) REFERENCES api_keys(id)
        ON DELETE CASCADE,
    CONSTRAINT fk_agent_memory_entries_profile
        FOREIGN KEY (agent_profile_id) REFERENCES agent_profiles(id)
        ON DELETE SET NULL
);

CREATE TABLE IF NOT EXISTS agent_activity_log (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    api_key_id INT UNSIGNED NOT NULL,
    agent_profile_id INT UNSIGNED NULL,
    agent_name VARCHAR(190) NULL,
    correlation_id VARCHAR(120) NULL,
    event_type VARCHAR(80) NOT NULL,
    resource VARCHAR(160) NOT NULL,
    request_meta_json LONGTEXT NULL,
    response_meta_json LONGTEXT NULL,
    status_code SMALLINT NOT NULL DEFAULT 200,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_agent_activity_log_api_key (api_key_id, created_at),
    KEY idx_agent_activity_log_profile (agent_profile_id, created_at),
    KEY idx_agent_activity_log_event (event_type, created_at),
    CONSTRAINT fk_agent_activity_log_api_key
        FOREIGN KEY (api_key_id) REFERENCES api_keys(id)
        ON DELETE CASCADE,
    CONSTRAINT fk_agent_activity_log_profile
        FOREIGN KEY (agent_profile_id) REFERENCES agent_profiles(id)
        ON DELETE SET NULL
);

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
    JSON_OBJECT('mode', 'mixed', 'require_confirmation_for', JSON_ARRAY('tickets.reply', 'tickets.close', 'clients.write', 'prospects.convert')),
    JSON_ARRAY('agent:read'),
    JSON_OBJECT('max_memory_summary_chars', 800, 'max_memory_detail_chars', 4000, 'default_memory_ttl_days', 30),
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
