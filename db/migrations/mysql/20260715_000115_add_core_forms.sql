CREATE TABLE IF NOT EXISTS mod_forms (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(180) NOT NULL,
    slug VARCHAR(190) NOT NULL UNIQUE,
    description TEXT NULL,
    status VARCHAR(32) NOT NULL DEFAULT 'draft',
    owner_user_id INT NULL,
    created_by INT NULL,
    updated_by INT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    deleted_at DATETIME NULL,
    KEY idx_mod_forms_owner (owner_user_id),
    KEY idx_mod_forms_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mod_form_versions (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    form_id INT UNSIGNED NOT NULL,
    version_number INT NOT NULL DEFAULT 1,
    schema_json LONGTEXT NOT NULL,
    is_published TINYINT(1) NOT NULL DEFAULT 0,
    published_at DATETIME NULL,
    created_by INT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_mod_form_versions_form FOREIGN KEY (form_id) REFERENCES mod_forms(id) ON DELETE CASCADE,
    UNIQUE KEY uniq_mod_form_versions_form_version (form_id, version_number),
    KEY idx_mod_form_versions_published (form_id, is_published)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mod_form_public_links (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    form_id INT UNSIGNED NOT NULL,
    form_version_id INT UNSIGNED NOT NULL,
    token VARCHAR(96) NOT NULL UNIQUE,
    status VARCHAR(32) NOT NULL DEFAULT 'active',
    source_label VARCHAR(180) NULL,
    expires_at DATETIME NULL,
    max_submissions INT NULL,
    submission_count INT NOT NULL DEFAULT 0,
    created_by INT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_mod_form_public_links_form FOREIGN KEY (form_id) REFERENCES mod_forms(id) ON DELETE CASCADE,
    CONSTRAINT fk_mod_form_public_links_version FOREIGN KEY (form_version_id) REFERENCES mod_form_versions(id) ON DELETE CASCADE,
    KEY idx_mod_form_public_links_status (status),
    KEY idx_mod_form_public_links_expires (expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mod_form_submissions (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    form_id INT UNSIGNED NOT NULL,
    form_version_id INT UNSIGNED NOT NULL,
    public_link_id INT UNSIGNED NULL,
    schema_snapshot_json LONGTEXT NOT NULL,
    answers_json LONGTEXT NOT NULL,
    summary_json LONGTEXT NULL,
    submitter_name VARCHAR(180) NULL,
    submitter_email VARCHAR(190) NULL,
    submitter_phone VARCHAR(80) NULL,
    client_id INT NULL,
    prospect_id INT NULL,
    assigned_user_id INT NULL,
    calendar_event_id INT NULL,
    relation_status VARCHAR(32) NOT NULL DEFAULT 'unmatched',
    source_label VARCHAR(180) NULL,
    referrer_url TEXT NULL,
    landing_url TEXT NULL,
    user_agent TEXT NULL,
    ip_hash VARCHAR(128) NULL,
    status VARCHAR(32) NOT NULL DEFAULT 'received',
    pdf_path VARCHAR(500) NULL,
    pdf_generated_at DATETIME NULL,
    submitted_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NULL,
    deleted_at DATETIME NULL,
    CONSTRAINT fk_mod_form_submissions_form FOREIGN KEY (form_id) REFERENCES mod_forms(id) ON DELETE RESTRICT,
    CONSTRAINT fk_mod_form_submissions_version FOREIGN KEY (form_version_id) REFERENCES mod_form_versions(id) ON DELETE RESTRICT,
    CONSTRAINT fk_mod_form_submissions_link FOREIGN KEY (public_link_id) REFERENCES mod_form_public_links(id) ON DELETE SET NULL,
    INDEX idx_mod_form_submissions_email (submitter_email),
    INDEX idx_mod_form_submissions_client (client_id),
    INDEX idx_mod_form_submissions_prospect (prospect_id),
    INDEX idx_mod_form_submissions_assigned_user (assigned_user_id),
    INDEX idx_mod_form_submissions_status (status),
    INDEX idx_mod_form_submissions_submitted_at (submitted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mod_form_templates (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(180) NOT NULL,
    slug VARCHAR(190) NOT NULL UNIQUE,
    description TEXT NULL,
    schema_json LONGTEXT NOT NULL,
    is_system TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mod_form_submission_statuses (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    status_key VARCHAR(64) NOT NULL UNIQUE,
    label VARCHAR(120) NOT NULL,
    color VARCHAR(24) NOT NULL DEFAULT '#0ea5e9',
    sort_order INT NOT NULL DEFAULT 100,
    is_default TINYINT(1) NOT NULL DEFAULT 0,
    is_system TINYINT(1) NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_mod_form_submission_statuses_sort (sort_order)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mod_form_automation_rules (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    form_id INT UNSIGNED NOT NULL,
    link_existing_client TINYINT(1) NOT NULL DEFAULT 1,
    link_existing_prospect TINYINT(1) NOT NULL DEFAULT 1,
    create_prospect_if_missing TINYINT(1) NOT NULL DEFAULT 1,
    default_assigned_user_id INT NULL,
    default_status_key VARCHAR(64) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_mod_form_automation_rules_form FOREIGN KEY (form_id) REFERENCES mod_forms(id) ON DELETE CASCADE,
    UNIQUE KEY uniq_mod_form_automation_rules_form (form_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE mod_forms
    ADD COLUMN IF NOT EXISTS owner_user_id INT NULL AFTER status;

ALTER TABLE mod_form_submissions
    ADD COLUMN IF NOT EXISTS assigned_user_id INT NULL AFTER prospect_id,
    ADD COLUMN IF NOT EXISTS updated_at DATETIME NULL AFTER submitted_at,
    ADD COLUMN IF NOT EXISTS calendar_event_id INT NULL AFTER assigned_user_id,
    ADD COLUMN IF NOT EXISTS pdf_path VARCHAR(500) NULL AFTER status,
    ADD COLUMN IF NOT EXISTS pdf_generated_at DATETIME NULL AFTER pdf_path;

UPDATE mod_form_submissions
SET updated_at = submitted_at
WHERE updated_at IS NULL;
