ALTER TABLE tasks
    ADD COLUMN media_id BIGINT UNSIGNED NULL AFTER client_id,
    ADD CONSTRAINT fk_tasks_media FOREIGN KEY (media_id) REFERENCES core_media(id) ON DELETE SET NULL,
    ADD INDEX idx_tasks_media_id (media_id);

ALTER TABLE core_notes
    ADD COLUMN media_id BIGINT UNSIGNED NULL AFTER task_id,
    ADD CONSTRAINT fk_core_notes_media FOREIGN KEY (media_id) REFERENCES core_media(id) ON DELETE SET NULL,
    ADD INDEX idx_core_notes_media_id (media_id);

ALTER TABLE client_notes
    ADD COLUMN media_id BIGINT UNSIGNED NULL AFTER note,
    ADD CONSTRAINT fk_client_notes_media FOREIGN KEY (media_id) REFERENCES core_media(id) ON DELETE SET NULL,
    ADD INDEX idx_client_notes_media_id (media_id);
