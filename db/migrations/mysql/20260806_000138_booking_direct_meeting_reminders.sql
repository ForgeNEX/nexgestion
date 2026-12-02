ALTER TABLE mod_booking_services
    ADD COLUMN meeting_channel VARCHAR(32) NULL AFTER sort_order,
    ADD COLUMN meeting_link VARCHAR(500) NULL AFTER meeting_channel;

ALTER TABLE booking_services
    ADD COLUMN meeting_channel VARCHAR(32) NULL AFTER sort_order,
    ADD COLUMN meeting_link VARCHAR(500) NULL AFTER meeting_channel;

ALTER TABLE mod_booking_appointments
    ADD COLUMN meeting_channel VARCHAR(32) NULL AFTER notes,
    ADD COLUMN meeting_link VARCHAR(500) NULL AFTER meeting_channel,
    ADD COLUMN reminder_windows VARCHAR(120) NULL AFTER meeting_link,
    ADD COLUMN reminder_targets VARCHAR(120) NULL AFTER reminder_windows;

ALTER TABLE booking_reservations
    ADD COLUMN meeting_channel VARCHAR(32) NULL AFTER guest_phone,
    ADD COLUMN meeting_link VARCHAR(500) NULL AFTER meeting_channel,
    ADD COLUMN reminder_windows VARCHAR(120) NULL AFTER meeting_link,
    ADD COLUMN reminder_targets VARCHAR(120) NULL AFTER reminder_windows;

UPDATE mod_booking_appointments
SET reminder_windows = COALESCE(NULLIF(reminder_windows, ''), '1d,1h'),
    reminder_targets = COALESCE(NULLIF(reminder_targets, ''), 'booking_staff,guest')
WHERE status = 'confirmed';

UPDATE booking_reservations
SET reminder_windows = COALESCE(NULLIF(reminder_windows, ''), '1d,1h'),
    reminder_targets = COALESCE(NULLIF(reminder_targets, ''), 'booking_staff,guest')
WHERE status = 'confirmed';
