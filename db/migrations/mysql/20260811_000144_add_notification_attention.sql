CREATE TABLE IF NOT EXISTS notification_attention (
    id                BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id           BIGINT UNSIGNED NOT NULL,
    attention_key     VARCHAR(190) NOT NULL,
    entity_type       VARCHAR(80) NOT NULL,
    entity_id         BIGINT UNSIGNED NOT NULL,
    state             VARCHAR(20) NOT NULL DEFAULT 'open',
    snoozed_until     DATETIME NULL,
    last_notified_at  DATETIME NULL,
    resolved_at       DATETIME NULL,
    notification_id   BIGINT UNSIGNED NULL,
    revision          INT UNSIGNED NOT NULL DEFAULT 0,
    created_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_notification_attention_user_key (user_id, attention_key),
    KEY idx_notification_attention_entity (entity_type, entity_id, state),
    KEY idx_notification_attention_notification (notification_id),
    KEY idx_notification_attention_snoozed (state, snoozed_until)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Silencia avisos recurrentes históricos para que la nueva atención sea la
-- única fuente activa. El histórico no se borra y los avisos transaccionales
-- normales no se tocan.
UPDATE notifications
SET is_read = 1
WHERE is_read = 0
  AND (message LIKE 'Lead sin actividad 72h:%' OR message LIKE 'Tarea vencida:%');
