CREATE TABLE core_whiteboards (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    title TEXT NOT NULL,
    description TEXT NULL,
    scene_json TEXT NULL,
    scene_version TEXT NOT NULL DEFAULT 'fabric-v1',
    client_id INTEGER NULL,
    prospect_id INTEGER NULL,
    created_by_user_id INTEGER NULL,
    updated_by_user_id INTEGER NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX idx_whiteboards_client ON core_whiteboards (client_id);
CREATE INDEX idx_whiteboards_prospect ON core_whiteboards (prospect_id);
CREATE INDEX idx_whiteboards_updated ON core_whiteboards (updated_at);

