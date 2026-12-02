CREATE TABLE IF NOT EXISTS notification_attention (
    id                INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id           INTEGER NOT NULL,
    attention_key     TEXT NOT NULL,
    entity_type       TEXT NOT NULL,
    entity_id         INTEGER NOT NULL,
    state             TEXT NOT NULL DEFAULT 'open',
    snoozed_until     DATETIME NULL,
    last_notified_at  DATETIME NULL,
    resolved_at       DATETIME NULL,
    notification_id   INTEGER NULL,
    revision          INTEGER NOT NULL DEFAULT 0,
    created_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE (user_id, attention_key)
);

CREATE INDEX IF NOT EXISTS idx_notification_attention_entity
    ON notification_attention (entity_type, entity_id, state);

CREATE INDEX IF NOT EXISTS idx_notification_attention_notification
    ON notification_attention (notification_id);

CREATE INDEX IF NOT EXISTS idx_notification_attention_snoozed
    ON notification_attention (state, snoozed_until);

-- Silencia avisos recurrentes históricos para que la nueva atención sea la
-- única fuente activa. El histórico no se borra y los avisos transaccionales
-- normales no se tocan.
UPDATE notifications
SET is_read = 1
WHERE is_read = 0
  AND (message LIKE 'Lead sin actividad 72h:%' OR message LIKE 'Tarea vencida:%');
