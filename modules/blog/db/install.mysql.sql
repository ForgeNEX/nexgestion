-- blog · install (MySQL) — idempotente
CREATE TABLE IF NOT EXISTS blog_blogs (
    id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name         VARCHAR(190) NOT NULL,
    site_url     VARCHAR(500) DEFAULT NULL,
    description  TEXT DEFAULT NULL,
    status       VARCHAR(20) NOT NULL DEFAULT 'active',
    embed_token  VARCHAR(64) NOT NULL,
    theme_json   MEDIUMTEXT DEFAULT NULL,
    layout_json  MEDIUMTEXT DEFAULT NULL,
    created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_blog_blogs_token (embed_token)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS blog_posts (
    id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
    blog_id       INT UNSIGNED NOT NULL,
    title         VARCHAR(300) NOT NULL,
    slug          VARCHAR(300) NOT NULL,
    cover_image   VARCHAR(600) DEFAULT NULL,
    gallery_json  MEDIUMTEXT DEFAULT NULL,
    content_html  MEDIUMTEXT DEFAULT NULL,
    excerpt       TEXT DEFAULT NULL,
    hashtags      TEXT DEFAULT NULL,
    show_title    TINYINT(1) NOT NULL DEFAULT 1,
    show_excerpt  TINYINT(1) NOT NULL DEFAULT 1,
    show_hashtags TINYINT(1) NOT NULL DEFAULT 1,
    category_id   INT UNSIGNED DEFAULT NULL,
    author        VARCHAR(190) DEFAULT NULL,
    status        VARCHAR(20) NOT NULL DEFAULT 'draft',
    publish_at    DATETIME DEFAULT NULL,
    likes_count   INT UNSIGNED NOT NULL DEFAULT 0,
    views_count   INT UNSIGNED NOT NULL DEFAULT 0,
    shares_count  INT UNSIGNED NOT NULL DEFAULT 0,
    created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_blog_posts_slug (blog_id, slug(190)),
    KEY idx_blog_posts_blog (blog_id, status, publish_at),
    KEY idx_blog_posts_cat (category_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS blog_categories (
    id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    blog_id     INT UNSIGNED NOT NULL,
    name        VARCHAR(190) NOT NULL,
    description TEXT DEFAULT NULL,
    color       VARCHAR(20) DEFAULT NULL,
    PRIMARY KEY (id),
    KEY idx_blog_categories_blog (blog_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS blog_tags (
    id      INT UNSIGNED NOT NULL AUTO_INCREMENT,
    blog_id INT UNSIGNED NOT NULL,
    name    VARCHAR(190) NOT NULL,
    PRIMARY KEY (id),
    KEY idx_blog_tags_blog (blog_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS blog_post_tags (
    post_id INT UNSIGNED NOT NULL,
    tag_id  INT UNSIGNED NOT NULL,
    PRIMARY KEY (post_id, tag_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS blog_events (
    id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    blog_id     INT UNSIGNED NOT NULL,
    post_id     INT UNSIGNED DEFAULT NULL,
    type        VARCHAR(20) NOT NULL,
    channel     VARCHAR(40) DEFAULT NULL,
    fingerprint VARCHAR(64) DEFAULT NULL,
    created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_blog_events_blog (blog_id, created_at),
    KEY idx_blog_events_post (post_id, type)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS blog_post_history (
    id         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    post_id    INT UNSIGNED NOT NULL,
    user_name  VARCHAR(190) DEFAULT NULL,
    summary    VARCHAR(500) NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_blog_post_history_post (post_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
