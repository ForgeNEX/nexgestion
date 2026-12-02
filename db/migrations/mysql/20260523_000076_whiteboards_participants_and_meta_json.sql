CREATE TABLE IF NOT EXISTS core_whiteboard_participants (
    id INT AUTO_INCREMENT PRIMARY KEY,
    whiteboard_id INT UNSIGNED NOT NULL,
    user_id INT UNSIGNED NOT NULL,
    can_edit TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_whiteboard_user (whiteboard_id, user_id),
    KEY idx_whiteboard_participants_board (whiteboard_id),
    KEY idx_whiteboard_participants_user (user_id),
    CONSTRAINT fk_whiteboard_participants_board
        FOREIGN KEY (whiteboard_id) REFERENCES core_whiteboards(id)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
