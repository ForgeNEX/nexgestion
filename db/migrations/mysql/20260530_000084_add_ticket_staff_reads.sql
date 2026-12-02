CREATE TABLE IF NOT EXISTS ticket_staff_reads (
    ticket_id INT UNSIGNED NOT NULL,
    user_id INT UNSIGNED NOT NULL,
    read_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (ticket_id, user_id),
    KEY idx_ticket_staff_reads_user (user_id),
    CONSTRAINT fk_ticket_staff_reads_ticket FOREIGN KEY (ticket_id) REFERENCES mod_tickets(id) ON DELETE CASCADE,
    CONSTRAINT fk_ticket_staff_reads_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
