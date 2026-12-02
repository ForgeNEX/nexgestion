CREATE TABLE IF NOT EXISTS booking_services (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    legacy_service_id INTEGER NULL,
    profile_code TEXT NOT NULL DEFAULT 'generic',
    name TEXT NOT NULL,
    description TEXT NULL,
    duration_minutes INTEGER NOT NULL DEFAULT 30,
    price REAL NOT NULL DEFAULT 0.00,
    is_active INTEGER NOT NULL DEFAULT 1,
    sort_order INTEGER NOT NULL DEFAULT 100,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (legacy_service_id) REFERENCES mod_booking_services(id) ON DELETE SET NULL
);

CREATE UNIQUE INDEX IF NOT EXISTS uq_booking_services_legacy_service ON booking_services(legacy_service_id);
CREATE INDEX IF NOT EXISTS idx_booking_services_profile ON booking_services(profile_code);

CREATE TABLE IF NOT EXISTS booking_reservations (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    legacy_appointment_id INTEGER NULL,
    profile_code TEXT NOT NULL DEFAULT 'generic',
    service_id INTEGER NULL,
    calendar_event_id INTEGER NULL,
    client_id INTEGER NULL,
    prospect_id INTEGER NULL,
    status TEXT NOT NULL DEFAULT 'pending',
    title TEXT NOT NULL,
    notes TEXT NULL,
    starts_at TEXT NOT NULL,
    ends_at TEXT NOT NULL,
    timezone TEXT NOT NULL DEFAULT 'Europe/Madrid',
    party_size INTEGER NOT NULL DEFAULT 1,
    guest_name TEXT NOT NULL,
    guest_email TEXT NOT NULL,
    guest_phone TEXT NULL,
    source_channel TEXT NOT NULL DEFAULT 'legacy_booking',
    source_ref TEXT NULL,
    created_by_user_id INTEGER NULL,
    updated_by_user_id INTEGER NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (legacy_appointment_id) REFERENCES mod_booking_appointments(id) ON DELETE SET NULL,
    FOREIGN KEY (service_id) REFERENCES booking_services(id) ON DELETE SET NULL,
    FOREIGN KEY (calendar_event_id) REFERENCES core_calendar_events(id) ON DELETE SET NULL,
    FOREIGN KEY (client_id) REFERENCES clients(id) ON DELETE SET NULL,
    FOREIGN KEY (prospect_id) REFERENCES prospects(id) ON DELETE SET NULL,
    FOREIGN KEY (created_by_user_id) REFERENCES users(id) ON DELETE SET NULL,
    FOREIGN KEY (updated_by_user_id) REFERENCES users(id) ON DELETE SET NULL
);

CREATE UNIQUE INDEX IF NOT EXISTS uq_booking_reservations_legacy_appointment ON booking_reservations(legacy_appointment_id);
CREATE INDEX IF NOT EXISTS idx_booking_reservations_profile ON booking_reservations(profile_code);
CREATE INDEX IF NOT EXISTS idx_booking_reservations_service ON booking_reservations(service_id);
CREATE INDEX IF NOT EXISTS idx_booking_reservations_calendar ON booking_reservations(calendar_event_id);
CREATE INDEX IF NOT EXISTS idx_booking_reservations_client ON booking_reservations(client_id);
CREATE INDEX IF NOT EXISTS idx_booking_reservations_prospect ON booking_reservations(prospect_id);
CREATE INDEX IF NOT EXISTS idx_booking_reservations_range ON booking_reservations(starts_at, ends_at);
CREATE INDEX IF NOT EXISTS idx_booking_reservations_status ON booking_reservations(status);

CREATE TABLE IF NOT EXISTS booking_reservation_meta (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    reservation_id INTEGER NOT NULL,
    meta_key TEXT NOT NULL,
    meta_value TEXT NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (reservation_id) REFERENCES booking_reservations(id) ON DELETE CASCADE
);

CREATE UNIQUE INDEX IF NOT EXISTS uq_booking_reservation_meta_key ON booking_reservation_meta(reservation_id, meta_key);
CREATE INDEX IF NOT EXISTS idx_booking_reservation_meta_key ON booking_reservation_meta(meta_key);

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
    COALESCE(NULLIF(s.name, ''), 'Cita') || ' · ' || COALESCE(NULLIF(a.guest_name, ''), 'Invitado'),
    a.notes,
    a.appointment_date || ' ' || a.appointment_time,
    datetime(a.appointment_date || ' ' || a.appointment_time, '+' || CASE WHEN IFNULL(a.duration_minutes, 30) < 5 THEN 5 ELSE IFNULL(a.duration_minutes, 30) END || ' minutes'),
    'Europe/Madrid',
    1,
    a.guest_name,
    a.guest_email,
    a.guest_phone,
    'legacy_booking',
    'legacy:booking_appointment:' || a.id,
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
    COALESCE(NULLIF(s.name, ''), 'Cita') || ' · ' || COALESCE(NULLIF(a.guest_name, ''), 'Invitado'),
    trim(
        CASE WHEN COALESCE(NULLIF(s.name, ''), '') <> '' THEN 'Servicio: ' || s.name ELSE '' END ||
        CASE WHEN COALESCE(NULLIF(a.guest_name, ''), '') <> '' THEN char(10) || 'Invitado: ' || a.guest_name ELSE '' END ||
        CASE WHEN COALESCE(NULLIF(a.guest_email, ''), '') <> '' THEN char(10) || 'Email: ' || a.guest_email ELSE '' END ||
        CASE WHEN COALESCE(NULLIF(a.guest_phone, ''), '') <> '' THEN char(10) || 'Teléfono: ' || a.guest_phone ELSE '' END ||
        CASE WHEN COALESCE(NULLIF(a.notes, ''), '') <> '' THEN char(10) || 'Notas: ' || a.notes ELSE '' END
    ),
    NULL,
    a.appointment_date || ' ' || a.appointment_time,
    datetime(a.appointment_date || ' ' || a.appointment_time, '+' || CASE WHEN IFNULL(a.duration_minutes, 30) < 5 THEN 5 ELSE IFNULL(a.duration_minutes, 30) END || ' minutes'),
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

UPDATE booking_reservations
SET calendar_event_id = (
    SELECT e.id
    FROM core_calendar_events e
    WHERE e.event_type = 'booking'
      AND e.context = 'module'
      AND e.context_id = booking_reservations.legacy_appointment_id
    ORDER BY e.id DESC
    LIMIT 1
)
WHERE calendar_event_id IS NULL
  AND legacy_appointment_id IS NOT NULL;

INSERT INTO booking_reservation_meta (
    reservation_id, meta_key, meta_value, created_at, updated_at
)
SELECT
    br.id,
    'legacy_booking_appointment_id',
    CAST(br.legacy_appointment_id AS TEXT),
    br.created_at,
    CURRENT_TIMESTAMP
FROM booking_reservations br
LEFT JOIN booking_reservation_meta meta
    ON meta.reservation_id = br.id
   AND meta.meta_key = 'legacy_booking_appointment_id'
WHERE br.legacy_appointment_id IS NOT NULL
  AND meta.id IS NULL;
