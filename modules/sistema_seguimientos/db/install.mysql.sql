-- ┌──────────────────────────────────────────────────────────────────────────┐
-- │ Módulo: gestion_prospectos_clientes                                      │
-- │ Esquema MySQL (idempotente)                                              │
-- │ Prefijo de tablas: mod_gpc_                                              │
-- └──────────────────────────────────────────────────────────────────────────┘

CREATE TABLE IF NOT EXISTS mod_gpc_sectors (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    parent_id   INT UNSIGNED NULL,
    name        VARCHAR(120) NOT NULL,
    slug        VARCHAR(120) NOT NULL,
    color       VARCHAR(16)  NOT NULL DEFAULT '#6366f1',
    order_pos   INT UNSIGNED NOT NULL DEFAULT 0,
    created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_gpc_sector_parent_slug (parent_id, slug),
    KEY idx_gpc_sectors_parent (parent_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mod_gpc_tags (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name        VARCHAR(120) NOT NULL,
    color       VARCHAR(16)  NOT NULL DEFAULT '#3B82F6',
    created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_gpc_tag_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mod_gpc_kanban_stages (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    sector_id   INT UNSIGNED NULL,
    slug        VARCHAR(80)  NOT NULL,
    name        VARCHAR(120) NOT NULL,
    color       VARCHAR(32)  NOT NULL DEFAULT 'indigo',
    order_pos   INT UNSIGNED NOT NULL DEFAULT 0,
    is_first    TINYINT(1)   NOT NULL DEFAULT 0,
    is_final    TINYINT(1)   NOT NULL DEFAULT 0,
    created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_gpc_kstage (sector_id, slug),
    KEY idx_gpc_kstage_sector (sector_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mod_gpc_followup_stages (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    slug        VARCHAR(80)  NOT NULL,
    name        VARCHAR(120) NOT NULL,
    color       VARCHAR(32)  NOT NULL DEFAULT 'amber',
    order_pos   INT UNSIGNED NOT NULL DEFAULT 0,
    is_system   TINYINT(1)   NOT NULL DEFAULT 0,
    created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_gpc_fstage_slug (slug)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mod_gpc_prospects (
    id                INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    type              VARCHAR(16)  NOT NULL DEFAULT 'COMPANY',
    name              VARCHAR(190) NOT NULL,
    company_name      VARCHAR(190) NULL,
    mobile_phone      VARCHAR(40)  NULL,
    landline_phone    VARCHAR(40)  NULL,
    email             VARCHAR(190) NULL,
    address           VARCHAR(255) NULL,
    province          VARCHAR(120) NULL,
    website           VARCHAR(255) NULL,
    sector_id         INT UNSIGNED NULL,
    subsector_id      INT UNSIGNED NULL,
    latitude          DECIMAL(10,7) NULL,
    longitude         DECIMAL(10,7) NULL,
    section           VARCHAR(24)  NOT NULL DEFAULT 'PROSPECTS',
    kanban_stage_id   INT UNSIGNED NULL,
    followup_stage_id INT UNSIGNED NULL,
    status            VARCHAR(40)  NOT NULL DEFAULT 'NUEVO',
    source            VARCHAR(40)  NULL,
    lead_score        VARCHAR(16)  NOT NULL DEFAULT 'cold',
    next_action_date  DATE NULL,
    notes             TEXT NULL,
    lang              VARCHAR(8)   NULL,
    default_message   TEXT NULL,
    last_contact_method VARCHAR(24) NULL,
    probability_pct   INT NULL,
    estimated_amount  DECIMAL(14,2) NULL,
    created_by        INT UNSIGNED NULL,
    created_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    last_contact_at   DATETIME NULL,
    KEY idx_gpc_prospects_section  (section),
    KEY idx_gpc_prospects_sector   (sector_id),
    KEY idx_gpc_prospects_status   (status),
    KEY idx_gpc_prospects_email    (email),
    KEY idx_gpc_prospects_mobile   (mobile_phone),
    KEY idx_gpc_prospects_kanban   (kanban_stage_id),
    KEY idx_gpc_prospects_followup (followup_stage_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mod_gpc_prospect_tags (
    prospect_id INT UNSIGNED NOT NULL,
    tag_id      INT UNSIGNED NOT NULL,
    PRIMARY KEY (prospect_id, tag_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mod_gpc_custom_fields (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    field_key   VARCHAR(80)  NOT NULL,
    field_label VARCHAR(190) NOT NULL,
    field_type  VARCHAR(24)  NOT NULL DEFAULT 'text',
    options     TEXT NULL,
    required    TINYINT(1)   NOT NULL DEFAULT 0,
    visible     TINYINT(1)   NOT NULL DEFAULT 1,
    order_pos   INT UNSIGNED NOT NULL DEFAULT 0,
    created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_gpc_cf_key (field_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mod_gpc_custom_values (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    prospect_id INT UNSIGNED NOT NULL,
    field_id    INT UNSIGNED NOT NULL,
    valor       TEXT NULL,
    UNIQUE KEY uq_gpc_cv (prospect_id, field_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mod_gpc_history (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    prospect_id INT UNSIGNED NOT NULL,
    event_type  VARCHAR(40)  NOT NULL,
    message     TEXT NULL,
    meta        TEXT NULL,
    created_by  INT UNSIGNED NULL,
    created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_gpc_history_prospect (prospect_id),
    KEY idx_gpc_history_type     (event_type)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mod_gpc_templates (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    kind        VARCHAR(24)  NOT NULL,
    name        VARCHAR(190) NOT NULL,
    subject     VARCHAR(255) NULL,
    body        TEXT NOT NULL,
    body_json   TEXT NULL,
    sector_id   INT UNSIGNED NULL,
    lang        VARCHAR(16)  NOT NULL DEFAULT 'es',
    is_default  TINYINT(1)   NOT NULL DEFAULT 0,
    created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_gpc_templates_kind   (kind),
    KEY idx_gpc_templates_sector (sector_id),
    KEY idx_gpc_templates_lang   (lang)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mod_gpc_clients (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    prospect_id   INT UNSIGNED NULL,
    name          VARCHAR(190) NOT NULL,
    company       VARCHAR(190) NULL,
    email         VARCHAR(190) NULL,
    phone         VARCHAR(40)  NULL,
    address       VARCHAR(255) NULL,
    province      VARCHAR(120) NULL,
    sector_id     INT UNSIGNED NULL,
    notes         TEXT NULL,
    registered_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    created_by    INT UNSIGNED NULL,
    KEY idx_gpc_clients_prospect (prospect_id),
    KEY idx_gpc_clients_sector   (sector_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mod_gpc_segments (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name        VARCHAR(190) NOT NULL,
    filter_json TEXT NOT NULL,
    description VARCHAR(255) NULL,
    created_by  INT UNSIGNED NULL,
    created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mod_gpc_rules (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name            VARCHAR(190) NOT NULL,
    conditions_json TEXT NOT NULL,
    actions_json    TEXT NOT NULL,
    enabled         TINYINT(1) NOT NULL DEFAULT 1,
    created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mod_gpc_notifications (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    prospect_id INT UNSIGNED NULL,
    kind        VARCHAR(40)  NOT NULL,
    title       VARCHAR(190) NOT NULL,
    body        TEXT NULL,
    severity    VARCHAR(16)  NOT NULL DEFAULT 'info',
    read_at     DATETIME NULL,
    created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_gpc_notif_prospect (prospect_id),
    KEY idx_gpc_notif_read     (read_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mod_gpc_settings (
    id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    clave      VARCHAR(120) NOT NULL,
    valor      TEXT NULL,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_gpc_setting_clave (clave)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── Personas de contacto dentro de cada prospecto ─────────────────────────
CREATE TABLE IF NOT EXISTS mod_gpc_prospect_contacts (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    prospect_id INT UNSIGNED NOT NULL,
    name        VARCHAR(190) NOT NULL,
    role        VARCHAR(120) NULL,
    phone       VARCHAR(40)  NULL,
    email       VARCHAR(190) NULL,
    notes       TEXT NULL,
    is_primary  TINYINT(1) NOT NULL DEFAULT 0,
    created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_gpc_pcontacts_prospect (prospect_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── Asignaciones de prospectos a usuarios ─────────────────────────────────
CREATE TABLE IF NOT EXISTS mod_gpc_assignments (
    prospect_id INT UNSIGNED NOT NULL,
    user_id     INT UNSIGNED NOT NULL,
    role        VARCHAR(24)  NOT NULL DEFAULT 'owner',
    assigned_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (prospect_id, user_id),
    KEY idx_gpc_assign_user (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── Productos / catálogo ──────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS mod_gpc_products (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name        VARCHAR(255) NOT NULL,
    sku         VARCHAR(120) NULL,
    category    VARCHAR(120) NULL,
    price       DECIMAL(10,2) NOT NULL DEFAULT 0,
    currency    VARCHAR(16) NOT NULL DEFAULT 'EUR',
    description TEXT NULL,
    is_active   TINYINT(1)  NOT NULL DEFAULT 1,
    created_at  DATETIME    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_gpc_products_active (is_active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mod_gpc_prospect_products (
    id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    prospect_id  INT UNSIGNED NOT NULL,
    product_id   INT UNSIGNED NOT NULL,
    qty          DECIMAL(10,2) NOT NULL DEFAULT 1,
    unit_price   DECIMAL(10,2) NOT NULL DEFAULT 0,
    discount_pct DECIMAL(5,2)  NOT NULL DEFAULT 0,
    notes        TEXT NULL,
    created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_gpc_pprod_prospect (prospect_id),
    KEY idx_gpc_pprod_product  (product_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── Snapshots de pipeline para forecast ───────────────────────────────────
CREATE TABLE IF NOT EXISTS mod_gpc_pipeline_snapshots (
    id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    snapshot_date  DATE NOT NULL,
    section        VARCHAR(24) NOT NULL,
    sector_id      INT UNSIGNED NULL,
    total_value    DECIMAL(14,2) NOT NULL DEFAULT 0,
    prospect_count INT UNSIGNED NOT NULL DEFAULT 0,
    created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_gpc_psnap_date (snapshot_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── Archivo comprimido de prospectos ──────────────────────────────────────
CREATE TABLE IF NOT EXISTS mod_gpc_prospects_archive (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    original_id     INT UNSIGNED NOT NULL,
    name            VARCHAR(255) NOT NULL,
    data_compressed LONGTEXT NOT NULL,
    size_original   INT UNSIGNED NOT NULL DEFAULT 0,
    size_compressed INT UNSIGNED NOT NULL DEFAULT 0,
    archived_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    archived_by     INT UNSIGNED NULL,
    reason          VARCHAR(255) NULL,
    KEY idx_gpc_parch_original (original_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── Respuestas a notas del historial ──────────────────────────────────────
CREATE TABLE IF NOT EXISTS mod_gpc_note_replies (
    id                INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    parent_history_id INT UNSIGNED NOT NULL,
    prospect_id       INT UNSIGNED NOT NULL,
    body              TEXT NOT NULL,
    created_by        INT UNSIGNED NULL,
    created_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_gpc_nrep_parent (parent_history_id),
    KEY idx_gpc_nrep_prospect (prospect_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── Historial de cambios en plantillas ────────────────────────────────────
CREATE TABLE IF NOT EXISTS mod_gpc_template_history (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    template_id INT UNSIGNED NOT NULL,
    kind        VARCHAR(24)  NOT NULL,
    name        VARCHAR(255) NOT NULL,
    subject     VARCHAR(255) NULL,
    body        TEXT NOT NULL,
    body_json   TEXT NULL,
    sector_id   INT UNSIGNED NULL,
    lang        VARCHAR(16)  NOT NULL DEFAULT 'es',
    change_type VARCHAR(24)  NOT NULL DEFAULT 'updated',
    changed_by  INT UNSIGNED NULL,
    changed_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_gpc_thist_tpl (template_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── Variantes A/B de plantillas ───────────────────────────────────────────
CREATE TABLE IF NOT EXISTS mod_gpc_template_variants (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    template_id INT UNSIGNED NOT NULL,
    label       VARCHAR(255) NOT NULL,
    body        TEXT NOT NULL,
    weight      INT UNSIGNED NOT NULL DEFAULT 1,
    created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_gpc_tvar_tpl (template_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── Reglas SLA por sector/sección ─────────────────────────────────────────
CREATE TABLE IF NOT EXISTS mod_gpc_sla_rules (
    id                 INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    sector_id          INT UNSIGNED NULL,
    section            VARCHAR(24)  NOT NULL,
    max_hours_response INT UNSIGNED NOT NULL DEFAULT 24,
    max_hours_resolve  INT UNSIGNED NULL,
    created_at         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_gpc_sla_sector (sector_id),
    KEY idx_gpc_sla_section (section)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── Concesiones de acceso por sector a usuarios ───────────────────────────
CREATE TABLE IF NOT EXISTS mod_gpc_sector_grants (
    user_id    INT UNSIGNED NOT NULL,
    sector_id  INT UNSIGNED NOT NULL,
    role       VARCHAR(16)  NOT NULL DEFAULT 'edit',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id, sector_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── Campañas multi-paso ───────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS mod_gpc_campaigns (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name        VARCHAR(255) NOT NULL,
    segment_id  INT UNSIGNED NULL,
    status      VARCHAR(24)  NOT NULL DEFAULT 'draft',
    created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_gpc_camp_segment (segment_id),
    KEY idx_gpc_camp_status  (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mod_gpc_campaign_steps (
    id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    campaign_id    INT UNSIGNED NOT NULL,
    step_order     INT UNSIGNED NOT NULL DEFAULT 1,
    delay_days     INT UNSIGNED NOT NULL DEFAULT 0,
    template_id    INT UNSIGNED NULL,
    condition_json TEXT NULL,
    created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_gpc_cstep_camp (campaign_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mod_gpc_campaign_runs (
    id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    campaign_id  INT UNSIGNED NOT NULL,
    prospect_id  INT UNSIGNED NOT NULL,
    current_step INT UNSIGNED NOT NULL DEFAULT 0,
    last_run_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    status       VARCHAR(24)  NOT NULL DEFAULT 'pending',
    started_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_gpc_crun_camp     (campaign_id),
    KEY idx_gpc_crun_prospect (prospect_id),
    KEY idx_gpc_crun_status   (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── Reglas de scoring por evento ──────────────────────────────────────────
CREATE TABLE IF NOT EXISTS mod_gpc_score_rules (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name        VARCHAR(255) NOT NULL,
    event_type  VARCHAR(40)  NOT NULL,
    days_window INT UNSIGNED NOT NULL DEFAULT 30,
    min_count   INT UNSIGNED NOT NULL DEFAULT 1,
    points      INT NOT NULL DEFAULT 0,
    enabled     TINYINT(1) NOT NULL DEFAULT 1,
    created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_gpc_score_event (event_type)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── Webhooks externos ─────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS mod_gpc_webhooks (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    url         VARCHAR(255) NOT NULL,
    events_json TEXT NOT NULL,
    secret      VARCHAR(120) NULL,
    enabled     TINYINT(1) NOT NULL DEFAULT 1,
    last_status VARCHAR(40) NULL,
    last_at     DATETIME NULL,
    created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mod_gpc_webhook_queue (
    id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    webhook_id   INT UNSIGNED NOT NULL,
    event        VARCHAR(120) NOT NULL,
    payload      TEXT NOT NULL,
    attempts     INT UNSIGNED NOT NULL DEFAULT 0,
    next_try_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    status       VARCHAR(24)  NOT NULL DEFAULT 'pending',
    last_response TEXT NULL,
    created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_gpc_wqueue_status (status),
    KEY idx_gpc_wqueue_hook   (webhook_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── Tickets vinculados a prospectos ───────────────────────────────────────
CREATE TABLE IF NOT EXISTS mod_gpc_ticket_links (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    prospect_id INT UNSIGNED NOT NULL,
    external_id INT UNSIGNED NULL,
    title       VARCHAR(255) NOT NULL,
    status      VARCHAR(24)  NOT NULL DEFAULT 'open',
    priority    VARCHAR(16)  NOT NULL DEFAULT 'normal',
    body        TEXT NULL,
    created_by  INT UNSIGNED NULL,
    created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_gpc_tlink_prospect (prospect_id),
    KEY idx_gpc_tlink_status   (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── Lotes de importación persistentes ────────────────────────────────────
CREATE TABLE IF NOT EXISTS mod_gpc_import_batches (
    id          INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    token       VARCHAR(32) NOT NULL UNIQUE,
    user_id     INT UNSIGNED NULL,
    rows_json   MEDIUMTEXT NOT NULL,
    sources_json TEXT NULL,
    row_count   INT NOT NULL DEFAULT 0,
    created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── Seed de etapas Kanban globales (idempotente por slug) ─────────────────
INSERT INTO mod_gpc_kanban_stages (sector_id, slug, name, color, order_pos, is_first, is_final)
SELECT NULL, 'first_contact', 'Primer contacto', 'indigo', 10, 1, 0
  FROM dual WHERE NOT EXISTS (SELECT 1 FROM mod_gpc_kanban_stages WHERE sector_id IS NULL AND slug = 'first_contact');
INSERT INTO mod_gpc_kanban_stages (sector_id, slug, name, color, order_pos, is_first, is_final)
SELECT NULL, 'contactado', 'Contactado', 'emerald', 15, 0, 0
  FROM dual WHERE NOT EXISTS (SELECT 1 FROM mod_gpc_kanban_stages WHERE sector_id IS NULL AND slug = 'contactado');
INSERT INTO mod_gpc_kanban_stages (sector_id, slug, name, color, order_pos, is_first, is_final)
SELECT NULL, 'info_enviada', 'Info enviada', 'blue', 20, 0, 0
  FROM dual WHERE NOT EXISTS (SELECT 1 FROM mod_gpc_kanban_stages WHERE sector_id IS NULL AND slug = 'info_enviada');
INSERT INTO mod_gpc_kanban_stages (sector_id, slug, name, color, order_pos, is_first, is_final)
SELECT NULL, 'llamada_hecha', 'Llamada hecha', 'violet', 30, 0, 0
  FROM dual WHERE NOT EXISTS (SELECT 1 FROM mod_gpc_kanban_stages WHERE sector_id IS NULL AND slug = 'llamada_hecha');
INSERT INTO mod_gpc_kanban_stages (sector_id, slug, name, color, order_pos, is_first, is_final)
SELECT NULL, 'propuesta', 'Propuesta enviada', 'amber', 40, 0, 0
  FROM dual WHERE NOT EXISTS (SELECT 1 FROM mod_gpc_kanban_stages WHERE sector_id IS NULL AND slug = 'propuesta');
INSERT INTO mod_gpc_kanban_stages (sector_id, slug, name, color, order_pos, is_first, is_final)
SELECT NULL, 'negociacion', 'Negociación', 'orange', 50, 0, 0
  FROM dual WHERE NOT EXISTS (SELECT 1 FROM mod_gpc_kanban_stages WHERE sector_id IS NULL AND slug = 'negociacion');
INSERT INTO mod_gpc_kanban_stages (sector_id, slug, name, color, order_pos, is_first, is_final)
SELECT NULL, 'ganado', 'Ganado', 'emerald', 60, 0, 1
  FROM dual WHERE NOT EXISTS (SELECT 1 FROM mod_gpc_kanban_stages WHERE sector_id IS NULL AND slug = 'ganado');
INSERT INTO mod_gpc_kanban_stages (sector_id, slug, name, color, order_pos, is_first, is_final)
SELECT NULL, 'perdido', 'Perdido', 'slate', 70, 0, 1
  FROM dual WHERE NOT EXISTS (SELECT 1 FROM mod_gpc_kanban_stages WHERE sector_id IS NULL AND slug = 'perdido');
