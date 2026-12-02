CREATE TABLE IF NOT EXISTS res_reservation_guests (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    reservation_id INTEGER NOT NULL,
    client_id INTEGER NOT NULL,
    is_primary INTEGER NOT NULL DEFAULT 0,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE(reservation_id, client_id),
    FOREIGN KEY (reservation_id) REFERENCES res_reservations(id) ON DELETE CASCADE
);
CREATE INDEX IF NOT EXISTS idx_res_reservation_guests_reservation ON res_reservation_guests(reservation_id, is_primary);
CREATE INDEX IF NOT EXISTS idx_res_reservation_guests_client ON res_reservation_guests(client_id);
