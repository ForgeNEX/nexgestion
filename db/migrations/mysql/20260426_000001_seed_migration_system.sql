INSERT INTO settings (`key`, `value`)
SELECT 'core_migrations_enabled', '1'
WHERE NOT EXISTS (
    SELECT 1
    FROM settings
    WHERE `key` = 'core_migrations_enabled'
);

