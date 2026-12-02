CREATE TABLE IF NOT EXISTS mod_booking_settings (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    work_days TEXT NOT NULL DEFAULT '1,2,3,4,5',
    start_time TEXT NOT NULL DEFAULT '09:00:00',
    end_time TEXT NOT NULL DEFAULT '18:00:00',
    timezone TEXT NOT NULL DEFAULT 'Europe/Madrid',
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS mod_booking_services (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    name TEXT NOT NULL,
    description TEXT NULL,
    duration_minutes INTEGER NOT NULL DEFAULT 30,
    price REAL NOT NULL DEFAULT 0.00,
    is_active INTEGER NOT NULL DEFAULT 1,
    sort_order INTEGER NOT NULL DEFAULT 100,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS mod_booking_appointments (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    service_id INTEGER NOT NULL,
    client_id INTEGER NULL,
    guest_name TEXT NOT NULL,
    guest_email TEXT NOT NULL,
    guest_phone TEXT NULL,
    appointment_date TEXT NOT NULL,
    appointment_time TEXT NOT NULL,
    duration_minutes INTEGER NOT NULL,
    status TEXT NOT NULL DEFAULT 'pending',
    notes TEXT NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (service_id) REFERENCES mod_booking_services(id),
    FOREIGN KEY (client_id) REFERENCES clients(id) ON DELETE SET NULL
);

CREATE INDEX IF NOT EXISTS idx_booking_apt_date ON mod_booking_appointments(appointment_date);
CREATE INDEX IF NOT EXISTS idx_booking_apt_status ON mod_booking_appointments(status);
CREATE INDEX IF NOT EXISTS idx_booking_apt_client ON mod_booking_appointments(client_id);

INSERT INTO mod_booking_settings (work_days, start_time, end_time)
SELECT '1,2,3,4,5', '09:00:00', '18:00:00'
WHERE NOT EXISTS (SELECT 1 FROM mod_booking_settings);

INSERT INTO mod_booking_services (name, description, duration_minutes, price)
SELECT 'Consultoría Inicial (Demo)', 'Reunión por videollamada para analizar necesidades.', 30, 0.00
WHERE NOT EXISTS (SELECT 1 FROM mod_booking_services);
