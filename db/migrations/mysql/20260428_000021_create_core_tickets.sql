CREATE TABLE IF NOT EXISTS mod_tickets (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    client_id INT UNSIGNED NULL,
    guest_name VARCHAR(255) NULL,
    guest_email VARCHAR(255) NULL,
    guest_phone VARCHAR(50) NULL,
    subject VARCHAR(255) NOT NULL,
    department VARCHAR(100) DEFAULT 'General',
    priority VARCHAR(50) DEFAULT 'normal',
    status ENUM('open', 'answered_customer', 'answered_staff', 'closed') NOT NULL DEFAULT 'open',
    source VARCHAR(100) DEFAULT 'CRM',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_mod_tickets_client (client_id),
    KEY idx_mod_tickets_status (status),
    CONSTRAINT fk_mod_tickets_client FOREIGN KEY (client_id) REFERENCES clients(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mod_ticket_messages (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    ticket_id INT UNSIGNED NOT NULL,
    user_id INT UNSIGNED NULL,
    message TEXT NOT NULL,
    is_staff_reply TINYINT(1) NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_mod_ticket_msgs_ticket (ticket_id),
    CONSTRAINT fk_mod_ticket_msgs_ticket FOREIGN KEY (ticket_id) REFERENCES mod_tickets(id) ON DELETE CASCADE,
    CONSTRAINT fk_mod_ticket_msgs_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
