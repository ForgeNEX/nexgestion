CREATE TABLE IF NOT EXISTS time_clock_absences (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id INT NOT NULL,
    absence_type ENUM('baja', 'ausencia', 'vacaciones', 'permiso') NOT NULL,
    start_date DATE NOT NULL,
    end_date DATE NOT NULL,
    notes VARCHAR(500) NULL,
    status ENUM('pending', 'approved', 'rejected') NOT NULL DEFAULT 'pending',
    reviewed_by INT NULL,
    reviewed_at DATETIME NULL,
    review_notes VARCHAR(500) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    INDEX idx_time_clock_absences_user_dates (user_id, start_date, end_date),
    INDEX idx_time_clock_absences_status (status)
);
ALTER TABLE time_clock_absences ADD COLUMN start_time VARCHAR(5) NULL;
ALTER TABLE time_clock_absences ADD COLUMN end_time VARCHAR(5) NULL;
