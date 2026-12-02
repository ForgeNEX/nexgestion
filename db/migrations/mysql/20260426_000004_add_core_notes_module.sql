CREATE TABLE IF NOT EXISTS core_notes (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(220) NOT NULL,
    content LONGTEXT NOT NULL,
    category VARCHAR(120) NOT NULL DEFAULT 'General',
    source_type VARCHAR(30) NOT NULL DEFAULT 'manual',
    source_module VARCHAR(120) NULL,
    source_ref VARCHAR(190) NULL,
    is_editable TINYINT(1) NOT NULL DEFAULT 1,
    client_id INT UNSIGNED NULL,
    prospect_id INT UNSIGNED NULL,
    task_id INT UNSIGNED NULL,
    created_by_user_id INT UNSIGNED NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_core_notes_client FOREIGN KEY (client_id) REFERENCES clients(id) ON DELETE SET NULL,
    CONSTRAINT fk_core_notes_prospect FOREIGN KEY (prospect_id) REFERENCES prospects(id) ON DELETE SET NULL,
    CONSTRAINT fk_core_notes_task FOREIGN KEY (task_id) REFERENCES tasks(id) ON DELETE SET NULL,
    CONSTRAINT fk_core_notes_user FOREIGN KEY (created_by_user_id) REFERENCES users(id) ON DELETE SET NULL,
    INDEX idx_core_notes_created_at (created_at),
    INDEX idx_core_notes_category (category),
    INDEX idx_core_notes_source (source_type, source_module),
    INDEX idx_core_notes_client (client_id),
    INDEX idx_core_notes_prospect (prospect_id),
    INDEX idx_core_notes_task (task_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS core_note_assignments (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    note_id INT UNSIGNED NOT NULL,
    user_id INT UNSIGNED NOT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT uq_core_note_user UNIQUE (note_id, user_id),
    CONSTRAINT fk_core_note_assignments_note FOREIGN KEY (note_id) REFERENCES core_notes(id) ON DELETE CASCADE,
    CONSTRAINT fk_core_note_assignments_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_core_note_assignments_user (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
