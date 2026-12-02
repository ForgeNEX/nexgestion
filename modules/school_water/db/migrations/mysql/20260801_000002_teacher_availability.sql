CREATE TABLE IF NOT EXISTS mod_water_teacher_availability (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id INT NOT NULL, day_of_week TINYINT UNSIGNED NOT NULL,
    start_time TIME NOT NULL, end_time TIME NOT NULL,
    valid_from DATE NOT NULL, valid_until DATE NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1, created_by_user_id INT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    INDEX idx_water_teacher_availability_user (user_id, is_active),
    INDEX idx_water_teacher_availability_day (day_of_week, start_time, end_time)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
