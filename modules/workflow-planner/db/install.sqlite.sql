CREATE TABLE IF NOT EXISTS mod_wf_projects (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    client_id INTEGER NOT NULL,
    title TEXT NOT NULL,
    canvas_data TEXT,
    status TEXT DEFAULT 'active',
    viability_score REAL,
    created_by INTEGER,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS mod_wf_comments (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    project_id INTEGER NOT NULL,
    node_id TEXT,
    user_id INTEGER,
    comment TEXT NOT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (project_id) REFERENCES mod_wf_projects(id) ON DELETE CASCADE
);

CREATE INDEX idx_wf_projects_client ON mod_wf_projects(client_id);
CREATE INDEX idx_wf_projects_status ON mod_wf_projects(status);
