-- Add structured payload for block editors in core notes.
SET @sql = IF (
    EXISTS (
        SELECT 1 FROM information_schema.columns
        WHERE table_schema = DATABASE()
          AND table_name = 'core_notes'
          AND column_name = 'content_json'
    ),
    'SELECT 1',
    'ALTER TABLE core_notes ADD COLUMN content_json LONGTEXT NULL AFTER content'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
