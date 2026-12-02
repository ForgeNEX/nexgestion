ALTER TABLE mod_booking_appointments
    MODIFY COLUMN status ENUM('pending', 'confirmed', 'rejected', 'completed', 'cancelled') NOT NULL DEFAULT 'pending';
