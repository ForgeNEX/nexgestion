ALTER TABLE clients
    ADD COLUMN IF NOT EXISTS avatar_style VARCHAR(40) NULL AFTER email,
    ADD COLUMN IF NOT EXISTS avatar_seed VARCHAR(120) NULL AFTER avatar_style,
    ADD COLUMN IF NOT EXISTS avatar_media_id BIGINT UNSIGNED NULL AFTER avatar_seed;

ALTER TABLE prospects
    ADD COLUMN IF NOT EXISTS avatar_style VARCHAR(40) NULL AFTER email,
    ADD COLUMN IF NOT EXISTS avatar_seed VARCHAR(120) NULL AFTER avatar_style,
    ADD COLUMN IF NOT EXISTS avatar_media_id BIGINT UNSIGNED NULL AFTER avatar_seed;

UPDATE clients
SET avatar_style = COALESCE(NULLIF(avatar_style, ''), 'initials'),
    avatar_seed = COALESCE(NULLIF(avatar_seed, ''), CONCAT('client:', id, ':', COALESCE(NULLIF(name, ''), 'Cliente')))
WHERE avatar_style IS NULL OR avatar_style = '' OR avatar_seed IS NULL OR avatar_seed = '';

UPDATE prospects
SET avatar_style = COALESCE(NULLIF(avatar_style, ''), 'initials'),
    avatar_seed = COALESCE(NULLIF(avatar_seed, ''), CONCAT('prospect:', id, ':', COALESCE(NULLIF(name, ''), 'Prospecto')))
WHERE avatar_style IS NULL OR avatar_style = '' OR avatar_seed IS NULL OR avatar_seed = '';
