CREATE TABLE IF NOT EXISTS es_templates (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    name TEXT NOT NULL,
    category TEXT NOT NULL DEFAULT 'otro',
    creation_mode TEXT NOT NULL DEFAULT 'brand',
    brand_name TEXT NULL,
    subject_line TEXT NULL,
    html_content TEXT NOT NULL,
    colors_json TEXT NULL,
    created_by_user_id INTEGER NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (created_by_user_id) REFERENCES users(id) ON DELETE SET NULL
);
CREATE INDEX IF NOT EXISTS idx_es_templates_user ON es_templates(created_by_user_id);
CREATE INDEX IF NOT EXISTS idx_es_templates_category ON es_templates(category);
CREATE INDEX IF NOT EXISTS idx_es_templates_mode ON es_templates(creation_mode);
CREATE INDEX IF NOT EXISTS idx_es_templates_created ON es_templates(created_at);

CREATE TABLE IF NOT EXISTS es_custom_formats (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    name TEXT NOT NULL,
    width_px INTEGER NOT NULL DEFAULT 600,
    height_px INTEGER NULL,
    created_by_user_id INTEGER NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (created_by_user_id) REFERENCES users(id) ON DELETE SET NULL
);
