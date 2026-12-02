ALTER TABLE mod_booking_services ADD COLUMN meeting_channel TEXT NULL;
ALTER TABLE mod_booking_services ADD COLUMN meeting_link TEXT NULL;
ALTER TABLE booking_services ADD COLUMN meeting_channel TEXT NULL;
ALTER TABLE booking_services ADD COLUMN meeting_link TEXT NULL;

ALTER TABLE mod_booking_appointments ADD COLUMN meeting_channel TEXT NULL;
ALTER TABLE mod_booking_appointments ADD COLUMN meeting_link TEXT NULL;
ALTER TABLE mod_booking_appointments ADD COLUMN reminder_windows TEXT NULL;
ALTER TABLE mod_booking_appointments ADD COLUMN reminder_targets TEXT NULL;

ALTER TABLE booking_reservations ADD COLUMN meeting_channel TEXT NULL;
ALTER TABLE booking_reservations ADD COLUMN meeting_link TEXT NULL;
ALTER TABLE booking_reservations ADD COLUMN reminder_windows TEXT NULL;
ALTER TABLE booking_reservations ADD COLUMN reminder_targets TEXT NULL;

UPDATE mod_booking_appointments
SET reminder_windows = COALESCE(NULLIF(reminder_windows, ''), '1d,1h'),
    reminder_targets = COALESCE(NULLIF(reminder_targets, ''), 'booking_staff,guest')
WHERE status = 'confirmed';

UPDATE booking_reservations
SET reminder_windows = COALESCE(NULLIF(reminder_windows, ''), '1d,1h'),
    reminder_targets = COALESCE(NULLIF(reminder_targets, ''), 'booking_staff,guest')
WHERE status = 'confirmed';
