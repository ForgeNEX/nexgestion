CREATE TABLE IF NOT EXISTS core_whiteboard_group_permissions (
    id INT AUTO_INCREMENT PRIMARY KEY,
    whiteboard_id INT UNSIGNED NOT NULL,
    group_id INT UNSIGNED NOT NULL,
    can_edit TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_whiteboard_group (whiteboard_id, group_id),
    KEY idx_whiteboard_group_permissions_board (whiteboard_id),
    KEY idx_whiteboard_group_permissions_group (group_id),
    CONSTRAINT fk_whiteboard_group_permissions_board
        FOREIGN KEY (whiteboard_id) REFERENCES core_whiteboards(id)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
