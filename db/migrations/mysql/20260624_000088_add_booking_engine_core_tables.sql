CREATE TABLE IF NOT EXISTS booking_services (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    legacy_service_id INT UNSIGNED NULL,
    profile_code VARCHAR(64) NOT NULL DEFAULT 'generic',
    name VARCHAR(200) NOT NULL,
    description TEXT NULL,
    duration_minutes INT NOT NULL DEFAULT 30,
    price DECIMAL(10, 2) NOT NULL DEFAULT 0.00,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    sort_order INT NOT NULL DEFAULT 100,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_booking_services_legacy_service (legacy_service_id),
    KEY idx_booking_services_profile (profile_code),
    CONSTRAINT fk_booking_services_legacy_service FOREIGN KEY (legacy_service_id) REFERENCES mod_booking_services(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS booking_reservations (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    legacy_appointment_id INT UNSIGNED NULL,
    profile_code VARCHAR(64) NOT NULL DEFAULT 'generic',
    service_id INT UNSIGNED NULL,
    calendar_event_id INT UNSIGNED NULL,
    client_id INT UNSIGNED NULL,
    prospect_id INT UNSIGNED NULL,
    status VARCHAR(32) NOT NULL DEFAULT 'pending',
    title VARCHAR(255) NOT NULL,
    notes TEXT NULL,
    starts_at DATETIME NOT NULL,
    ends_at DATETIME NOT NULL,
    timezone VARCHAR(100) NOT NULL DEFAULT 'Europe/Madrid',
    party_size INT NOT NULL DEFAULT 1,
    guest_name VARCHAR(255) NOT NULL,
    guest_email VARCHAR(255) NOT NULL,
    guest_phone VARCHAR(50) NULL,
    source_channel VARCHAR(64) NOT NULL DEFAULT 'legacy_booking',
    source_ref VARCHAR(190) NULL,
    created_by_user_id INT UNSIGNED NULL,
    updated_by_user_id INT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_booking_reservations_legacy_appointment (legacy_appointment_id),
    KEY idx_booking_reservations_profile (profile_code),
    KEY idx_booking_reservations_service (service_id),
    KEY idx_booking_reservations_calendar (calendar_event_id),
    KEY idx_booking_reservations_client (client_id),
    KEY idx_booking_reservations_prospect (prospect_id),
    KEY idx_booking_reservations_range (starts_at, ends_at),
    KEY idx_booking_reservations_status (status),
    CONSTRAINT fk_booking_reservations_legacy_appointment FOREIGN KEY (legacy_appointment_id) REFERENCES mod_booking_appointments(id) ON DELETE SET NULL,
    CONSTRAINT fk_booking_reservations_service FOREIGN KEY (service_id) REFERENCES booking_services(id) ON DELETE SET NULL,
    CONSTRAINT fk_booking_reservations_calendar_event FOREIGN KEY (calendar_event_id) REFERENCES core_calendar_events(id) ON DELETE SET NULL,
    CONSTRAINT fk_booking_reservations_client FOREIGN KEY (client_id) REFERENCES clients(id) ON DELETE SET NULL,
    CONSTRAINT fk_booking_reservations_prospect FOREIGN KEY (prospect_id) REFERENCES prospects(id) ON DELETE SET NULL,
    CONSTRAINT fk_booking_reservations_created_by FOREIGN KEY (created_by_user_id) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT fk_booking_reservations_updated_by FOREIGN KEY (updated_by_user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS booking_reservation_meta (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    reservation_id INT UNSIGNED NOT NULL,
    meta_key VARCHAR(120) NOT NULL,
    meta_value LONGTEXT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_booking_reservation_meta_key (reservation_id, meta_key),
    KEY idx_booking_reservation_meta_key (meta_key),
    CONSTRAINT fk_booking_reservation_meta_reservation FOREIGN KEY (reservation_id) REFERENCES booking_reservations(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO booking_services (
    legacy_service_id, profile_code, name, description, duration_minutes, price,
    is_active, sort_order, created_at, updated_at
)
SELECT
    s.id,
    'generic',
    s.name,
    s.description,
    s.duration_minutes,
    s.price,
    s.is_active,
    s.sort_order,
    s.created_at,
    CURRENT_TIMESTAMP
FROM mod_booking_services s
LEFT JOIN booking_services bs ON bs.legacy_service_id = s.id
WHERE bs.id IS NULL;

INSERT INTO booking_reservations (
    legacy_appointment_id, profile_code, service_id, calendar_event_id, client_id, prospect_id,
    status, title, notes, starts_at, ends_at, timezone, party_size, guest_name, guest_email,
    guest_phone, source_channel, source_ref, created_at, updated_at
)
SELECT
    a.id,
    'generic',
    bs.id,
    NULL,
    a.client_id,
    NULL,
    a.status,
    CONCAT(COALESCE(NULLIF(s.name, ''), 'Cita'), ' · ', COALESCE(NULLIF(a.guest_name, ''), 'Invitado')),
    a.notes,
    CONCAT(a.appointment_date, ' ', a.appointment_time),
    DATE_ADD(CONCAT(a.appointment_date, ' ', a.appointment_time), INTERVAL GREATEST(IFNULL(a.duration_minutes, 30), 5) MINUTE),
    'Europe/Madrid',
    1,
    a.guest_name,
    a.guest_email,
    a.guest_phone,
    'legacy_booking',
    CONCAT('legacy:booking_appointment:', a.id),
    a.created_at,
    a.updated_at
FROM mod_booking_appointments a
LEFT JOIN mod_booking_services s ON s.id = a.service_id
LEFT JOIN booking_services bs ON bs.legacy_service_id = a.service_id
LEFT JOIN booking_reservations br ON br.legacy_appointment_id = a.id
WHERE br.id IS NULL;

INSERT INTO core_calendar_events (
    event_type, title, description, location, start_at, end_at, all_day, color, status,
    client_id, prospect_id, owner_user_id, context, context_id, created_at, updated_at
)
SELECT
    'booking',
    CONCAT(COALESCE(NULLIF(s.name, ''), 'Cita'), ' · ', COALESCE(NULLIF(a.guest_name, ''), 'Invitado')),
    TRIM(CONCAT(
        CASE WHEN COALESCE(NULLIF(s.name, ''), '') <> '' THEN CONCAT('Servicio: ', s.name) ELSE '' END,
        CASE WHEN COALESCE(NULLIF(a.guest_name, ''), '') <> '' THEN CONCAT('\nInvitado: ', a.guest_name) ELSE '' END,
        CASE WHEN COALESCE(NULLIF(a.guest_email, ''), '') <> '' THEN CONCAT('\nEmail: ', a.guest_email) ELSE '' END,
        CASE WHEN COALESCE(NULLIF(a.guest_phone, ''), '') <> '' THEN CONCAT('\nTeléfono: ', a.guest_phone) ELSE '' END,
        CASE WHEN COALESCE(NULLIF(a.notes, ''), '') <> '' THEN CONCAT('\nNotas: ', a.notes) ELSE '' END
    )),
    NULL,
    CONCAT(a.appointment_date, ' ', a.appointment_time),
    DATE_ADD(CONCAT(a.appointment_date, ' ', a.appointment_time), INTERVAL GREATEST(IFNULL(a.duration_minutes, 30), 5) MINUTE),
    0,
    CASE
        WHEN a.status = 'completed' THEN 'emerald'
        WHEN a.status = 'confirmed' THEN 'blue'
        WHEN a.status = 'cancelled' THEN 'slate'
        ELSE 'amber'
    END,
    CASE
        WHEN a.status = 'cancelled' THEN 'cancelled'
        ELSE 'active'
    END,
    a.client_id,
    NULL,
    NULL,
    'module',
    a.id,
    a.created_at,
    a.updated_at
FROM mod_booking_appointments a
LEFT JOIN mod_booking_services s ON s.id = a.service_id
LEFT JOIN core_calendar_events e
    ON e.event_type = 'booking'
   AND e.context = 'module'
   AND e.context_id = a.id
WHERE e.id IS NULL;

UPDATE booking_reservations br
INNER JOIN core_calendar_events e
    ON e.event_type = 'booking'
   AND e.context = 'module'
   AND e.context_id = br.legacy_appointment_id
SET br.calendar_event_id = e.id
WHERE br.calendar_event_id IS NULL
  AND br.legacy_appointment_id IS NOT NULL;

INSERT INTO booking_reservation_meta (
    reservation_id, meta_key, meta_value, created_at, updated_at
)
SELECT
    br.id,
    'legacy_booking_appointment_id',
    CAST(br.legacy_appointment_id AS CHAR),
    br.created_at,
    CURRENT_TIMESTAMP
FROM booking_reservations br
LEFT JOIN booking_reservation_meta meta
    ON meta.reservation_id = br.id
   AND meta.meta_key = 'legacy_booking_appointment_id'
WHERE br.legacy_appointment_id IS NOT NULL
  AND meta.id IS NULL;
