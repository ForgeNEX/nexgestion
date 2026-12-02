CREATE TABLE IF NOT EXISTS mod_booking_settings (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    work_days VARCHAR(50) NOT NULL DEFAULT '1,2,3,4,5' COMMENT '1=Lun, 7=Dom',
    start_time TIME NOT NULL DEFAULT '09:00:00',
    end_time TIME NOT NULL DEFAULT '18:00:00',
    timezone VARCHAR(100) NOT NULL DEFAULT 'Europe/Madrid',
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mod_booking_services (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(200) NOT NULL,
    description TEXT NULL,
    duration_minutes INT NOT NULL DEFAULT 30,
    price DECIMAL(10, 2) NOT NULL DEFAULT 0.00,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    sort_order INT NOT NULL DEFAULT 100,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mod_booking_appointments (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    service_id INT UNSIGNED NOT NULL,
    client_id INT UNSIGNED NULL COMMENT 'Si coincide con un cliente del CRM',
    guest_name VARCHAR(255) NOT NULL,
    guest_email VARCHAR(255) NOT NULL,
    guest_phone VARCHAR(50) NULL,
    appointment_date DATE NOT NULL,
    appointment_time TIME NOT NULL,
    duration_minutes INT NOT NULL,
    status ENUM('pending', 'confirmed', 'completed', 'cancelled') NOT NULL DEFAULT 'pending',
    notes TEXT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_booking_apt_date (appointment_date),
    KEY idx_booking_apt_status (status),
    KEY idx_booking_apt_client (client_id),
    CONSTRAINT fk_booking_apt_srv FOREIGN KEY (service_id) REFERENCES mod_booking_services(id),
    CONSTRAINT fk_booking_apt_client FOREIGN KEY (client_id) REFERENCES clients(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO mod_booking_settings (work_days, start_time, end_time)
SELECT '1,2,3,4,5', '09:00:00', '18:00:00'
WHERE NOT EXISTS (SELECT 1 FROM mod_booking_settings);

INSERT INTO mod_booking_services (name, description, duration_minutes, price)
SELECT 'Consultoría Inicial (Demo)', 'Reunión por videollamada para analizar necesidades.', 30, 0.00
WHERE NOT EXISTS (SELECT 1 FROM mod_booking_services);
