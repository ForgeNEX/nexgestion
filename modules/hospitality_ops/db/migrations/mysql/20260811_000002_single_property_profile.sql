ALTER TABLE res_properties
    ADD COLUMN star_rating TINYINT UNSIGNED NOT NULL DEFAULT 0 AFTER country,
    ADD COLUMN latitude DECIMAL(10,7) NULL AFTER star_rating,
    ADD COLUMN longitude DECIMAL(10,7) NULL AFTER latitude;
