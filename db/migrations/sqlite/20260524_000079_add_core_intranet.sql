CREATE TABLE IF NOT EXISTS core_intranet_posts (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    title TEXT NOT NULL,
    excerpt TEXT NULL,
    content TEXT NULL,
    content_json TEXT NULL,
    cover_media_id INTEGER NULL,
    cover_url TEXT NULL,
    link_url TEXT NULL,
    bg_color TEXT NULL,
    status TEXT NOT NULL DEFAULT 'draft',
    published_at TEXT NULL,
    created_by_user_id INTEGER NULL,
    updated_by_user_id INTEGER NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_core_intranet_posts_status ON core_intranet_posts(status);
CREATE INDEX IF NOT EXISTS idx_core_intranet_posts_published ON core_intranet_posts(published_at);
CREATE INDEX IF NOT EXISTS idx_core_intranet_posts_updated ON core_intranet_posts(updated_at);

CREATE TABLE IF NOT EXISTS core_intranet_layouts (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    scope_key TEXT NOT NULL DEFAULT 'main',
    group_id INTEGER NULL,
    user_id INTEGER NULL,
    layout_json TEXT NOT NULL,
    updated_by_user_id INTEGER NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE UNIQUE INDEX IF NOT EXISTS uq_core_intranet_layout_scope
ON core_intranet_layouts(scope_key, group_id, user_id);
CREATE INDEX IF NOT EXISTS idx_core_intranet_layouts_updated ON core_intranet_layouts(updated_at);
