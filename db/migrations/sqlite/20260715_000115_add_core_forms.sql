CREATE TABLE IF NOT EXISTS mod_forms (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    name TEXT NOT NULL,
    slug TEXT NOT NULL UNIQUE,
    description TEXT NULL,
    status TEXT NOT NULL DEFAULT 'draft',
    owner_user_id INTEGER NULL,
    created_by INTEGER NULL,
    updated_by INTEGER NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    deleted_at TEXT NULL
);

CREATE INDEX IF NOT EXISTS idx_mod_forms_owner ON mod_forms (owner_user_id);
CREATE INDEX IF NOT EXISTS idx_mod_forms_status ON mod_forms (status);

CREATE TABLE IF NOT EXISTS mod_form_versions (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    form_id INTEGER NOT NULL,
    version_number INTEGER NOT NULL DEFAULT 1,
    schema_json TEXT NOT NULL,
    is_published INTEGER NOT NULL DEFAULT 0,
    published_at TEXT NULL,
    created_by INTEGER NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE (form_id, version_number),
    FOREIGN KEY (form_id) REFERENCES mod_forms(id) ON DELETE CASCADE
);

CREATE INDEX IF NOT EXISTS idx_mod_form_versions_published ON mod_form_versions (form_id, is_published);

CREATE TABLE IF NOT EXISTS mod_form_public_links (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    form_id INTEGER NOT NULL,
    form_version_id INTEGER NOT NULL,
    token TEXT NOT NULL UNIQUE,
    status TEXT NOT NULL DEFAULT 'active',
    source_label TEXT NULL,
    expires_at TEXT NULL,
    max_submissions INTEGER NULL,
    submission_count INTEGER NOT NULL DEFAULT 0,
    created_by INTEGER NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (form_id) REFERENCES mod_forms(id) ON DELETE CASCADE,
    FOREIGN KEY (form_version_id) REFERENCES mod_form_versions(id) ON DELETE CASCADE
);

CREATE INDEX IF NOT EXISTS idx_mod_form_public_links_status ON mod_form_public_links (status);
CREATE INDEX IF NOT EXISTS idx_mod_form_public_links_expires ON mod_form_public_links (expires_at);

CREATE TABLE IF NOT EXISTS mod_form_submissions (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    form_id INTEGER NOT NULL,
    form_version_id INTEGER NOT NULL,
    public_link_id INTEGER NULL,
    schema_snapshot_json TEXT NOT NULL,
    answers_json TEXT NOT NULL,
    summary_json TEXT NULL,
    submitter_name TEXT NULL,
    submitter_email TEXT NULL,
    submitter_phone TEXT NULL,
    client_id INTEGER NULL,
    prospect_id INTEGER NULL,
    assigned_user_id INTEGER NULL,
    calendar_event_id INTEGER NULL,
    relation_status TEXT NOT NULL DEFAULT 'unmatched',
    source_label TEXT NULL,
    referrer_url TEXT NULL,
    landing_url TEXT NULL,
    user_agent TEXT NULL,
    ip_hash TEXT NULL,
    status TEXT NOT NULL DEFAULT 'received',
    pdf_path TEXT NULL,
    pdf_generated_at TEXT NULL,
    submitted_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NULL,
    deleted_at TEXT NULL,
    FOREIGN KEY (form_id) REFERENCES mod_forms(id) ON DELETE RESTRICT,
    FOREIGN KEY (form_version_id) REFERENCES mod_form_versions(id) ON DELETE RESTRICT,
    FOREIGN KEY (public_link_id) REFERENCES mod_form_public_links(id) ON DELETE SET NULL
);

CREATE INDEX IF NOT EXISTS idx_mod_form_submissions_email ON mod_form_submissions (submitter_email);
CREATE INDEX IF NOT EXISTS idx_mod_form_submissions_client ON mod_form_submissions (client_id);
CREATE INDEX IF NOT EXISTS idx_mod_form_submissions_prospect ON mod_form_submissions (prospect_id);
CREATE INDEX IF NOT EXISTS idx_mod_form_submissions_assigned_user ON mod_form_submissions (assigned_user_id);
CREATE INDEX IF NOT EXISTS idx_mod_form_submissions_status ON mod_form_submissions (status);
CREATE INDEX IF NOT EXISTS idx_mod_form_submissions_submitted_at ON mod_form_submissions (submitted_at);

CREATE TABLE IF NOT EXISTS mod_form_templates (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    name TEXT NOT NULL,
    slug TEXT NOT NULL UNIQUE,
    description TEXT NULL,
    schema_json TEXT NOT NULL,
    is_system INTEGER NOT NULL DEFAULT 1,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS mod_form_submission_statuses (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    status_key TEXT NOT NULL UNIQUE,
    label TEXT NOT NULL,
    color TEXT NOT NULL DEFAULT '#0ea5e9',
    sort_order INTEGER NOT NULL DEFAULT 100,
    is_default INTEGER NOT NULL DEFAULT 0,
    is_system INTEGER NOT NULL DEFAULT 0,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_mod_form_submission_statuses_sort ON mod_form_submission_statuses (sort_order);

CREATE TABLE IF NOT EXISTS mod_form_automation_rules (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    form_id INTEGER NOT NULL UNIQUE,
    link_existing_client INTEGER NOT NULL DEFAULT 1,
    link_existing_prospect INTEGER NOT NULL DEFAULT 1,
    create_prospect_if_missing INTEGER NOT NULL DEFAULT 1,
    default_assigned_user_id INTEGER NULL,
    default_status_key TEXT NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (form_id) REFERENCES mod_forms(id) ON DELETE CASCADE
);
