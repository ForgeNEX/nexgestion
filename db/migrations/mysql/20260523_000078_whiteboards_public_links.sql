CREATE TABLE IF NOT EXISTS core_whiteboard_public_links (
    id INT AUTO_INCREMENT PRIMARY KEY,
    whiteboard_id INT UNSIGNED NOT NULL,
    token VARCHAR(96) NOT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_by_user_id INT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    revoked_at DATETIME NULL,
    UNIQUE KEY uq_whiteboard_public_token (token),
    KEY idx_whiteboard_public_board (whiteboard_id),
    CONSTRAINT fk_whiteboard_public_board
      FOREIGN KEY (whiteboard_id) REFERENCES core_whiteboards(id)
      ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
