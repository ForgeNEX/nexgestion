-- blog · install (SQLite) — idempotente
CREATE TABLE IF NOT EXISTS blog_blogs (
    id           INTEGER PRIMARY KEY AUTOINCREMENT,
    name         TEXT NOT NULL,
    site_url     TEXT DEFAULT NULL,
    description  TEXT DEFAULT NULL,
    status       TEXT NOT NULL DEFAULT 'active',
    embed_token  TEXT NOT NULL UNIQUE,
    theme_json   TEXT DEFAULT NULL,
    layout_json  TEXT DEFAULT NULL,
    created_at   TEXT NOT NULL DEFAULT (datetime('now')),
    updated_at   TEXT NOT NULL DEFAULT (datetime('now'))
);

CREATE TABLE IF NOT EXISTS blog_posts (
    id            INTEGER PRIMARY KEY AUTOINCREMENT,
    blog_id       INTEGER NOT NULL,
    title         TEXT NOT NULL,
    slug          TEXT NOT NULL,
    cover_image   TEXT DEFAULT NULL,
    gallery_json  TEXT DEFAULT NULL,
    content_html  TEXT DEFAULT NULL,
    excerpt       TEXT DEFAULT NULL,
    hashtags      TEXT DEFAULT NULL,
    show_title    INTEGER NOT NULL DEFAULT 1,
    show_excerpt  INTEGER NOT NULL DEFAULT 1,
    show_hashtags INTEGER NOT NULL DEFAULT 1,
    category_id   INTEGER DEFAULT NULL,
    author        TEXT DEFAULT NULL,
    status        TEXT NOT NULL DEFAULT 'draft',
    publish_at    TEXT DEFAULT NULL,
    likes_count   INTEGER NOT NULL DEFAULT 0,
    views_count   INTEGER NOT NULL DEFAULT 0,
    shares_count  INTEGER NOT NULL DEFAULT 0,
    created_at    TEXT NOT NULL DEFAULT (datetime('now')),
    updated_at    TEXT NOT NULL DEFAULT (datetime('now')),
    UNIQUE (blog_id, slug)
);
CREATE INDEX IF NOT EXISTS idx_blog_posts_blog ON blog_posts (blog_id, status, publish_at);
CREATE INDEX IF NOT EXISTS idx_blog_posts_cat  ON blog_posts (category_id);

CREATE TABLE IF NOT EXISTS blog_categories (
    id          INTEGER PRIMARY KEY AUTOINCREMENT,
    blog_id     INTEGER NOT NULL,
    name        TEXT NOT NULL,
    description TEXT DEFAULT NULL,
    color       TEXT DEFAULT NULL
);
CREATE INDEX IF NOT EXISTS idx_blog_categories_blog ON blog_categories (blog_id);

CREATE TABLE IF NOT EXISTS blog_tags (
    id      INTEGER PRIMARY KEY AUTOINCREMENT,
    blog_id INTEGER NOT NULL,
    name    TEXT NOT NULL
);
CREATE INDEX IF NOT EXISTS idx_blog_tags_blog ON blog_tags (blog_id);

CREATE TABLE IF NOT EXISTS blog_post_tags (
    post_id INTEGER NOT NULL,
    tag_id  INTEGER NOT NULL,
    PRIMARY KEY (post_id, tag_id)
);

CREATE TABLE IF NOT EXISTS blog_events (
    id          INTEGER PRIMARY KEY AUTOINCREMENT,
    blog_id     INTEGER NOT NULL,
    post_id     INTEGER DEFAULT NULL,
    type        TEXT NOT NULL,
    channel     TEXT DEFAULT NULL,
    fingerprint TEXT DEFAULT NULL,
    created_at  TEXT NOT NULL DEFAULT (datetime('now'))
);
CREATE INDEX IF NOT EXISTS idx_blog_events_blog ON blog_events (blog_id, created_at);
CREATE INDEX IF NOT EXISTS idx_blog_events_post ON blog_events (post_id, type);

CREATE TABLE IF NOT EXISTS blog_post_history (
    id         INTEGER PRIMARY KEY AUTOINCREMENT,
    post_id    INTEGER NOT NULL,
    user_name  TEXT DEFAULT NULL,
    summary    TEXT NOT NULL,
    created_at TEXT NOT NULL DEFAULT (datetime('now'))
);
CREATE INDEX IF NOT EXISTS idx_blog_post_history_post ON blog_post_history (post_id);
