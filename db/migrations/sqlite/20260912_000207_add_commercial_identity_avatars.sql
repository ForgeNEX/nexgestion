ALTER TABLE clients ADD COLUMN avatar_style TEXT NULL;
ALTER TABLE clients ADD COLUMN avatar_seed TEXT NULL;
ALTER TABLE clients ADD COLUMN avatar_media_id INTEGER NULL;
ALTER TABLE prospects ADD COLUMN avatar_style TEXT NULL;
ALTER TABLE prospects ADD COLUMN avatar_seed TEXT NULL;
ALTER TABLE prospects ADD COLUMN avatar_media_id INTEGER NULL;

UPDATE clients
SET avatar_style = COALESCE(NULLIF(avatar_style, ''), 'initials'),
    avatar_seed = COALESCE(NULLIF(avatar_seed, ''), 'client:' || id || ':' || COALESCE(NULLIF(name, ''), 'Cliente'))
WHERE avatar_style IS NULL OR avatar_style = '' OR avatar_seed IS NULL OR avatar_seed = '';

UPDATE prospects
SET avatar_style = COALESCE(NULLIF(avatar_style, ''), 'initials'),
    avatar_seed = COALESCE(NULLIF(avatar_seed, ''), 'prospect:' || id || ':' || COALESCE(NULLIF(name, ''), 'Prospecto'))
WHERE avatar_style IS NULL OR avatar_style = '' OR avatar_seed IS NULL OR avatar_seed = '';
