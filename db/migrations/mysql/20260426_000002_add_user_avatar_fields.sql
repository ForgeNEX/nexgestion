ALTER TABLE users
    ADD COLUMN avatar_style VARCHAR(40) NULL AFTER address,
    ADD COLUMN avatar_seed VARCHAR(120) NULL AFTER avatar_style;
