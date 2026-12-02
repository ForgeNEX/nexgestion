CREATE TABLE IF NOT EXISTS res_reservation_guests (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    reservation_id BIGINT UNSIGNED NOT NULL,
    client_id BIGINT UNSIGNED NOT NULL,
    is_primary TINYINT(1) NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_res_reservation_guests_reservation_client (reservation_id, client_id),
    INDEX idx_res_reservation_guests_reservation (reservation_id, is_primary),
    INDEX idx_res_reservation_guests_client (client_id),
    CONSTRAINT fk_res_reservation_guests_reservation FOREIGN KEY (reservation_id) REFERENCES res_reservations(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
