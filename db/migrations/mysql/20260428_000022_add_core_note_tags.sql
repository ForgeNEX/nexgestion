CREATE TABLE IF NOT EXISTS core_note_tags (
    id INT AUTO_INCREMENT PRIMARY KEY,
    note_id INT NOT NULL,
    tag VARCHAR(60) NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_core_note_tags_note (note_id),
    INDEX idx_core_note_tags_tag (tag),
    UNIQUE KEY uq_core_note_tags_note_tag (note_id, tag)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

