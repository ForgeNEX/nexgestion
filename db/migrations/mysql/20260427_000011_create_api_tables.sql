-- api_keys: credenciales de acceso a la REST API
CREATE TABLE IF NOT EXISTS api_keys (
    id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name         VARCHAR(100)  NOT NULL,
    key_prefix   CHAR(8)       NOT NULL,
    key_hash     CHAR(64)      NOT NULL,
    scopes       JSON          NOT NULL,
    user_id      INT UNSIGNED  NOT NULL,
    is_active    TINYINT(1)    NOT NULL DEFAULT 1,
    last_used_at DATETIME      NULL,
    expires_at   DATETIME      NULL,
    created_at   DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE INDEX uq_api_key (key_prefix, key_hash),
    INDEX idx_api_keys_user (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- webhook_endpoints: URLs externas suscritas a eventos del CRM
CREATE TABLE IF NOT EXISTS webhook_endpoints (
    id                INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name              VARCHAR(100) NOT NULL,
    url               VARCHAR(500) NOT NULL,
    secret            CHAR(64)     NOT NULL,
    events            JSON         NOT NULL,
    is_active         TINYINT(1)   NOT NULL DEFAULT 1,
    created_by        INT UNSIGNED NOT NULL,
    created_at        DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    last_triggered_at DATETIME     NULL,
    INDEX idx_wh_active (is_active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- webhook_deliveries: historial de entregas de eventos
CREATE TABLE IF NOT EXISTS webhook_deliveries (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    endpoint_id   INT UNSIGNED  NOT NULL,
    event         VARCHAR(100)  NOT NULL,
    payload       LONGTEXT      NOT NULL,
    status        ENUM('pending','sent','failed') NOT NULL DEFAULT 'pending',
    response_code SMALLINT UNSIGNED NULL,
    response_body TEXT          NULL,
    attempts      TINYINT UNSIGNED NOT NULL DEFAULT 0,
    next_retry_at DATETIME      NULL,
    created_at    DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_wd_endpoint (endpoint_id),
    INDEX idx_wd_status_retry (status, next_retry_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
