CREATE TABLE IF NOT EXISTS core_triggers (
    id                 INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name               VARCHAR(160) NOT NULL,
    event              VARCHAR(80)  NOT NULL,
    condition_json     JSON         NULL,
    action             VARCHAR(50)  NOT NULL,
    action_params_json JSON         NULL,
    priority           INT          NOT NULL DEFAULT 10,
    is_system          TINYINT(1)   NOT NULL DEFAULT 0,
    is_active          TINYINT(1)   NOT NULL DEFAULT 1,
    created_at         DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at         DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_triggers_event_active (event, is_active),
    INDEX idx_triggers_priority (priority)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
