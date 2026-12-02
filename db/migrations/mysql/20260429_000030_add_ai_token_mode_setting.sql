INSERT INTO settings (`key`, `value`)
SELECT 'ai_token_mode', 'standard'
WHERE NOT EXISTS (SELECT 1 FROM settings WHERE `key` = 'ai_token_mode');

