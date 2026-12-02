ALTER TABLE core_intranet_posts
    ADD COLUMN tags_json LONGTEXT NULL AFTER content_json;
