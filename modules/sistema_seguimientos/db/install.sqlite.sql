-- ┌──────────────────────────────────────────────────────────────────────────┐
-- │ Módulo: gestion_prospectos_clientes                                      │
-- │ Esquema SQLite (idempotente)                                             │
-- │ Prefijo de tablas: mod_gpc_                                              │
-- └──────────────────────────────────────────────────────────────────────────┘

-- ── Sectores y subsectores (mismo modelo, parent_id NULL = sector raíz) ─────
CREATE TABLE IF NOT EXISTS mod_gpc_sectors (
    id           INTEGER PRIMARY KEY AUTOINCREMENT,
    parent_id    INTEGER NULL,
    name         TEXT    NOT NULL,
    slug         TEXT    NOT NULL,
    color        TEXT    NOT NULL DEFAULT '#6366f1',
    order_pos    INTEGER NOT NULL DEFAULT 0,
    created_at   TEXT    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE (parent_id, slug)
);
CREATE INDEX IF NOT EXISTS idx_gpc_sectors_parent ON mod_gpc_sectors(parent_id);

-- ── Tags (etiquetas libres) ─────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS mod_gpc_tags (
    id           INTEGER PRIMARY KEY AUTOINCREMENT,
    name         TEXT    NOT NULL UNIQUE,
    color        TEXT    NOT NULL DEFAULT '#3B82F6',
    created_at   TEXT    NOT NULL DEFAULT CURRENT_TIMESTAMP
);

-- ── Etapas de Kanban ────────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS mod_gpc_kanban_stages (
    id           INTEGER PRIMARY KEY AUTOINCREMENT,
    sector_id    INTEGER NULL,                       -- NULL = etapa global
    slug         TEXT    NOT NULL,
    name         TEXT    NOT NULL,
    color        TEXT    NOT NULL DEFAULT 'indigo',
    order_pos    INTEGER NOT NULL DEFAULT 0,
    is_first     INTEGER NOT NULL DEFAULT 0,
    is_final     INTEGER NOT NULL DEFAULT 0,
    created_at   TEXT    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE (sector_id, slug)
);
CREATE INDEX IF NOT EXISTS idx_gpc_kanban_sector ON mod_gpc_kanban_stages(sector_id);

-- ── Etapas de Seguimiento ───────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS mod_gpc_followup_stages (
    id           INTEGER PRIMARY KEY AUTOINCREMENT,
    slug         TEXT    NOT NULL UNIQUE,
    name         TEXT    NOT NULL,
    color        TEXT    NOT NULL DEFAULT 'amber',
    order_pos    INTEGER NOT NULL DEFAULT 0,
    is_system    INTEGER NOT NULL DEFAULT 0,
    created_at   TEXT    NOT NULL DEFAULT CURRENT_TIMESTAMP
);

-- ── Prospectos ──────────────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS mod_gpc_prospects (
    id                 INTEGER PRIMARY KEY AUTOINCREMENT,
    type               TEXT    NOT NULL DEFAULT 'COMPANY',     -- COMPANY | PERSON | FREELANCER
    name               TEXT    NOT NULL,
    company_name       TEXT    NULL,
    mobile_phone       TEXT    NULL,
    landline_phone     TEXT    NULL,
    email              TEXT    NULL,
    address            TEXT    NULL,
    province           TEXT    NULL,
    website            TEXT    NULL,
    sector_id          INTEGER NULL,
    subsector_id       INTEGER NULL,
    latitude           REAL    NULL,
    longitude          REAL    NULL,
    section            TEXT    NOT NULL DEFAULT 'PROSPECTS',
    kanban_stage_id    INTEGER NULL,
    followup_stage_id  INTEGER NULL,
    status             TEXT    NOT NULL DEFAULT 'NUEVO',
    source             TEXT    NULL,
    lead_score         TEXT    NOT NULL DEFAULT 'cold',
    next_action_date   TEXT    NULL,
    notes              TEXT    NULL,
    lang               TEXT    NULL,
    default_message    TEXT    NULL,
    last_contact_method TEXT   NULL,
    probability_pct    INTEGER NULL,
    estimated_amount   REAL    NULL,
    created_by         INTEGER NULL,
    created_at         TEXT    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at         TEXT    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    last_contact_at    TEXT    NULL
);
CREATE INDEX IF NOT EXISTS idx_gpc_prospects_section  ON mod_gpc_prospects(section);
CREATE INDEX IF NOT EXISTS idx_gpc_prospects_sector   ON mod_gpc_prospects(sector_id);
CREATE INDEX IF NOT EXISTS idx_gpc_prospects_status   ON mod_gpc_prospects(status);
CREATE INDEX IF NOT EXISTS idx_gpc_prospects_email    ON mod_gpc_prospects(email);
CREATE INDEX IF NOT EXISTS idx_gpc_prospects_mobile   ON mod_gpc_prospects(mobile_phone);
CREATE INDEX IF NOT EXISTS idx_gpc_prospects_kanban   ON mod_gpc_prospects(kanban_stage_id);
CREATE INDEX IF NOT EXISTS idx_gpc_prospects_followup ON mod_gpc_prospects(followup_stage_id);

-- ── Relación prospecto ↔ tag ────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS mod_gpc_prospect_tags (
    prospect_id  INTEGER NOT NULL,
    tag_id       INTEGER NOT NULL,
    PRIMARY KEY (prospect_id, tag_id)
);

-- ── Campos personalizados ───────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS mod_gpc_custom_fields (
    id           INTEGER PRIMARY KEY AUTOINCREMENT,
    field_key    TEXT    NOT NULL UNIQUE,
    field_label  TEXT    NOT NULL,
    field_type   TEXT    NOT NULL DEFAULT 'text',
    options      TEXT    NULL,
    required     INTEGER NOT NULL DEFAULT 0,
    visible      INTEGER NOT NULL DEFAULT 1,
    order_pos    INTEGER NOT NULL DEFAULT 0,
    created_at   TEXT    NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE TABLE IF NOT EXISTS mod_gpc_custom_values (
    id            INTEGER PRIMARY KEY AUTOINCREMENT,
    prospect_id   INTEGER NOT NULL,
    field_id      INTEGER NOT NULL,
    valor         TEXT    NULL,
    UNIQUE (prospect_id, field_id)
);

-- ── Historial / timeline por prospecto ──────────────────────────────────────
CREATE TABLE IF NOT EXISTS mod_gpc_history (
    id            INTEGER PRIMARY KEY AUTOINCREMENT,
    prospect_id   INTEGER NOT NULL,
    event_type    TEXT    NOT NULL,
    message       TEXT    NULL,
    meta          TEXT    NULL,
    created_by    INTEGER NULL,
    created_at    TEXT    NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_gpc_history_prospect ON mod_gpc_history(prospect_id);
CREATE INDEX IF NOT EXISTS idx_gpc_history_type     ON mod_gpc_history(event_type);

-- ── Plantillas de mensaje (WhatsApp / Email / Call script) ─────────────────
CREATE TABLE IF NOT EXISTS mod_gpc_templates (
    id           INTEGER PRIMARY KEY AUTOINCREMENT,
    kind         TEXT    NOT NULL,
    name         TEXT    NOT NULL,
    subject      TEXT    NULL,
    body         TEXT    NOT NULL,
    body_json    TEXT    NULL,
    sector_id    INTEGER NULL,
    lang         TEXT    NOT NULL DEFAULT 'es',
    is_default   INTEGER NOT NULL DEFAULT 0,
    created_at   TEXT    NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_gpc_templates_kind   ON mod_gpc_templates(kind);
CREATE INDEX IF NOT EXISTS idx_gpc_templates_sector ON mod_gpc_templates(sector_id);
CREATE INDEX IF NOT EXISTS idx_gpc_templates_lang   ON mod_gpc_templates(lang);

-- ── Clientes (portfolio cerrado) ────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS mod_gpc_clients (
    id            INTEGER PRIMARY KEY AUTOINCREMENT,
    prospect_id   INTEGER NULL,
    name          TEXT    NOT NULL,
    company       TEXT    NULL,
    email         TEXT    NULL,
    phone         TEXT    NULL,
    address       TEXT    NULL,
    province      TEXT    NULL,
    sector_id     INTEGER NULL,
    notes         TEXT    NULL,
    registered_at TEXT    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    created_by    INTEGER NULL
);
CREATE INDEX IF NOT EXISTS idx_gpc_clients_prospect ON mod_gpc_clients(prospect_id);
CREATE INDEX IF NOT EXISTS idx_gpc_clients_sector   ON mod_gpc_clients(sector_id);

-- ── Segmentos guardados (filtros para campañas) ────────────────────────────
CREATE TABLE IF NOT EXISTS mod_gpc_segments (
    id           INTEGER PRIMARY KEY AUTOINCREMENT,
    name         TEXT    NOT NULL,
    filter_json  TEXT    NOT NULL,
    description  TEXT    NULL,
    created_by   INTEGER NULL,
    created_at   TEXT    NOT NULL DEFAULT CURRENT_TIMESTAMP
);

-- ── Reglas de automatización ───────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS mod_gpc_rules (
    id              INTEGER PRIMARY KEY AUTOINCREMENT,
    name            TEXT    NOT NULL,
    conditions_json TEXT    NOT NULL,
    actions_json    TEXT    NOT NULL,
    enabled         INTEGER NOT NULL DEFAULT 1,
    created_at      TEXT    NOT NULL DEFAULT CURRENT_TIMESTAMP
);

-- ── Notificaciones del módulo (read_at NULL hasta que se marca leída) ─────
CREATE TABLE IF NOT EXISTS mod_gpc_notifications (
    id           INTEGER PRIMARY KEY AUTOINCREMENT,
    prospect_id  INTEGER NULL,
    kind         TEXT    NOT NULL,
    title        TEXT    NOT NULL,
    body         TEXT    NULL,
    severity     TEXT    NOT NULL DEFAULT 'info',
    read_at      TEXT    NULL,
    created_at   TEXT    NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_gpc_notif_prospect ON mod_gpc_notifications(prospect_id);
CREATE INDEX IF NOT EXISTS idx_gpc_notif_read     ON mod_gpc_notifications(read_at);

-- ── Settings clave/valor ───────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS mod_gpc_settings (
    id          INTEGER PRIMARY KEY AUTOINCREMENT,
    clave       TEXT    NOT NULL UNIQUE,
    valor       TEXT    NULL,
    updated_at  TEXT    NOT NULL DEFAULT CURRENT_TIMESTAMP
);

-- ── Personas de contacto dentro de cada prospecto ─────────────────────────
CREATE TABLE IF NOT EXISTS mod_gpc_prospect_contacts (
    id          INTEGER PRIMARY KEY AUTOINCREMENT,
    prospect_id INTEGER NOT NULL,
    name        TEXT    NOT NULL,
    role        TEXT    NULL,
    phone       TEXT    NULL,
    email       TEXT    NULL,
    notes       TEXT    NULL,
    is_primary  INTEGER NOT NULL DEFAULT 0,
    created_at  TEXT    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at  TEXT    NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_gpc_pcontacts_prospect ON mod_gpc_prospect_contacts(prospect_id);

-- ── Asignaciones de prospectos a usuarios ─────────────────────────────────
CREATE TABLE IF NOT EXISTS mod_gpc_assignments (
    prospect_id INTEGER NOT NULL,
    user_id     INTEGER NOT NULL,
    role        TEXT    NOT NULL DEFAULT 'owner',
    assigned_at TEXT    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (prospect_id, user_id)
);
CREATE INDEX IF NOT EXISTS idx_gpc_assign_user ON mod_gpc_assignments(user_id);

-- ── Productos / catálogo ──────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS mod_gpc_products (
    id          INTEGER PRIMARY KEY AUTOINCREMENT,
    name        TEXT    NOT NULL,
    sku         TEXT    NULL,
    category    TEXT    NULL,
    price       REAL    NOT NULL DEFAULT 0,
    currency    TEXT    NOT NULL DEFAULT 'EUR',
    description TEXT    NULL,
    is_active   INTEGER NOT NULL DEFAULT 1,
    created_at  TEXT    NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_gpc_products_active ON mod_gpc_products(is_active);

CREATE TABLE IF NOT EXISTS mod_gpc_prospect_products (
    id           INTEGER PRIMARY KEY AUTOINCREMENT,
    prospect_id  INTEGER NOT NULL,
    product_id   INTEGER NOT NULL,
    qty          REAL    NOT NULL DEFAULT 1,
    unit_price   REAL    NOT NULL DEFAULT 0,
    discount_pct REAL    NOT NULL DEFAULT 0,
    notes        TEXT    NULL,
    created_at   TEXT    NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_gpc_pprod_prospect ON mod_gpc_prospect_products(prospect_id);
CREATE INDEX IF NOT EXISTS idx_gpc_pprod_product  ON mod_gpc_prospect_products(product_id);

-- ── Snapshots de pipeline para forecast ───────────────────────────────────
CREATE TABLE IF NOT EXISTS mod_gpc_pipeline_snapshots (
    id             INTEGER PRIMARY KEY AUTOINCREMENT,
    snapshot_date  TEXT    NOT NULL,
    section        TEXT    NOT NULL,
    sector_id      INTEGER NULL,
    total_value    REAL    NOT NULL DEFAULT 0,
    prospect_count INTEGER NOT NULL DEFAULT 0,
    created_at     TEXT    NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_gpc_psnap_date ON mod_gpc_pipeline_snapshots(snapshot_date);

-- ── Archivo comprimido de prospectos ──────────────────────────────────────
CREATE TABLE IF NOT EXISTS mod_gpc_prospects_archive (
    id              INTEGER PRIMARY KEY AUTOINCREMENT,
    original_id     INTEGER NOT NULL,
    name            TEXT    NOT NULL,
    data_compressed TEXT    NOT NULL,
    size_original   INTEGER NOT NULL DEFAULT 0,
    size_compressed INTEGER NOT NULL DEFAULT 0,
    archived_at     TEXT    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    archived_by     INTEGER NULL,
    reason          TEXT    NULL
);
CREATE INDEX IF NOT EXISTS idx_gpc_parch_original ON mod_gpc_prospects_archive(original_id);

-- ── Respuestas a notas del historial ──────────────────────────────────────
CREATE TABLE IF NOT EXISTS mod_gpc_note_replies (
    id                INTEGER PRIMARY KEY AUTOINCREMENT,
    parent_history_id INTEGER NOT NULL,
    prospect_id       INTEGER NOT NULL,
    body              TEXT    NOT NULL,
    created_by        INTEGER NULL,
    created_at        TEXT    NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_gpc_nrep_parent   ON mod_gpc_note_replies(parent_history_id);
CREATE INDEX IF NOT EXISTS idx_gpc_nrep_prospect ON mod_gpc_note_replies(prospect_id);

-- ── Historial de cambios en plantillas ────────────────────────────────────
CREATE TABLE IF NOT EXISTS mod_gpc_template_history (
    id          INTEGER PRIMARY KEY AUTOINCREMENT,
    template_id INTEGER NOT NULL,
    kind        TEXT    NOT NULL,
    name        TEXT    NOT NULL,
    subject     TEXT    NULL,
    body        TEXT    NOT NULL,
    body_json   TEXT    NULL,
    sector_id   INTEGER NULL,
    lang        TEXT    NOT NULL DEFAULT 'es',
    change_type TEXT    NOT NULL DEFAULT 'updated',
    changed_by  INTEGER NULL,
    changed_at  TEXT    NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_gpc_thist_tpl ON mod_gpc_template_history(template_id);

-- ── Variantes A/B de plantillas ───────────────────────────────────────────
CREATE TABLE IF NOT EXISTS mod_gpc_template_variants (
    id          INTEGER PRIMARY KEY AUTOINCREMENT,
    template_id INTEGER NOT NULL,
    label       TEXT    NOT NULL,
    body        TEXT    NOT NULL,
    weight      INTEGER NOT NULL DEFAULT 1,
    created_at  TEXT    NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_gpc_tvar_tpl ON mod_gpc_template_variants(template_id);

-- ── Reglas SLA por sector/sección ─────────────────────────────────────────
CREATE TABLE IF NOT EXISTS mod_gpc_sla_rules (
    id                 INTEGER PRIMARY KEY AUTOINCREMENT,
    sector_id          INTEGER NULL,
    section            TEXT    NOT NULL,
    max_hours_response INTEGER NOT NULL DEFAULT 24,
    max_hours_resolve  INTEGER NULL,
    created_at         TEXT    NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_gpc_sla_sector  ON mod_gpc_sla_rules(sector_id);
CREATE INDEX IF NOT EXISTS idx_gpc_sla_section ON mod_gpc_sla_rules(section);

-- ── Concesiones de acceso por sector a usuarios ───────────────────────────
CREATE TABLE IF NOT EXISTS mod_gpc_sector_grants (
    user_id    INTEGER NOT NULL,
    sector_id  INTEGER NOT NULL,
    role       TEXT    NOT NULL DEFAULT 'edit',
    created_at TEXT    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id, sector_id)
);

-- ── Campañas multi-paso ───────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS mod_gpc_campaigns (
    id         INTEGER PRIMARY KEY AUTOINCREMENT,
    name       TEXT    NOT NULL,
    segment_id INTEGER NULL,
    status     TEXT    NOT NULL DEFAULT 'draft',
    created_at TEXT    NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_gpc_camp_segment ON mod_gpc_campaigns(segment_id);
CREATE INDEX IF NOT EXISTS idx_gpc_camp_status  ON mod_gpc_campaigns(status);

CREATE TABLE IF NOT EXISTS mod_gpc_campaign_steps (
    id             INTEGER PRIMARY KEY AUTOINCREMENT,
    campaign_id    INTEGER NOT NULL,
    step_order     INTEGER NOT NULL DEFAULT 1,
    delay_days     INTEGER NOT NULL DEFAULT 0,
    template_id    INTEGER NULL,
    condition_json TEXT    NULL,
    created_at     TEXT    NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_gpc_cstep_camp ON mod_gpc_campaign_steps(campaign_id);

CREATE TABLE IF NOT EXISTS mod_gpc_campaign_runs (
    id           INTEGER PRIMARY KEY AUTOINCREMENT,
    campaign_id  INTEGER NOT NULL,
    prospect_id  INTEGER NOT NULL,
    current_step INTEGER NOT NULL DEFAULT 0,
    last_run_at  TEXT    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    status       TEXT    NOT NULL DEFAULT 'pending',
    started_at   TEXT    NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_gpc_crun_camp     ON mod_gpc_campaign_runs(campaign_id);
CREATE INDEX IF NOT EXISTS idx_gpc_crun_prospect ON mod_gpc_campaign_runs(prospect_id);
CREATE INDEX IF NOT EXISTS idx_gpc_crun_status   ON mod_gpc_campaign_runs(status);

-- ── Reglas de scoring por evento ──────────────────────────────────────────
CREATE TABLE IF NOT EXISTS mod_gpc_score_rules (
    id          INTEGER PRIMARY KEY AUTOINCREMENT,
    name        TEXT    NOT NULL,
    event_type  TEXT    NOT NULL,
    days_window INTEGER NOT NULL DEFAULT 30,
    min_count   INTEGER NOT NULL DEFAULT 1,
    points      INTEGER NOT NULL DEFAULT 0,
    enabled     INTEGER NOT NULL DEFAULT 1,
    created_at  TEXT    NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_gpc_score_event ON mod_gpc_score_rules(event_type);

-- ── Webhooks externos ─────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS mod_gpc_webhooks (
    id          INTEGER PRIMARY KEY AUTOINCREMENT,
    url         TEXT    NOT NULL,
    events_json TEXT    NOT NULL,
    secret      TEXT    NULL,
    enabled     INTEGER NOT NULL DEFAULT 1,
    last_status TEXT    NULL,
    last_at     TEXT    NULL,
    created_at  TEXT    NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS mod_gpc_webhook_queue (
    id            INTEGER PRIMARY KEY AUTOINCREMENT,
    webhook_id    INTEGER NOT NULL,
    event         TEXT    NOT NULL,
    payload       TEXT    NOT NULL,
    attempts      INTEGER NOT NULL DEFAULT 0,
    next_try_at   TEXT    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    status        TEXT    NOT NULL DEFAULT 'pending',
    last_response TEXT    NULL,
    created_at    TEXT    NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_gpc_wqueue_status ON mod_gpc_webhook_queue(status);
CREATE INDEX IF NOT EXISTS idx_gpc_wqueue_hook   ON mod_gpc_webhook_queue(webhook_id);

-- ── Tickets vinculados a prospectos ───────────────────────────────────────
CREATE TABLE IF NOT EXISTS mod_gpc_ticket_links (
    id          INTEGER PRIMARY KEY AUTOINCREMENT,
    prospect_id INTEGER NOT NULL,
    external_id INTEGER NULL,
    title       TEXT    NOT NULL,
    status      TEXT    NOT NULL DEFAULT 'open',
    priority    TEXT    NOT NULL DEFAULT 'normal',
    body        TEXT    NULL,
    created_by  INTEGER NULL,
    created_at  TEXT    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at  TEXT    NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_gpc_tlink_prospect ON mod_gpc_ticket_links(prospect_id);
CREATE INDEX IF NOT EXISTS idx_gpc_tlink_status   ON mod_gpc_ticket_links(status);

-- ── Lotes de importación persistentes ────────────────────────────────────
CREATE TABLE IF NOT EXISTS mod_gpc_import_batches (
    id           INTEGER PRIMARY KEY AUTOINCREMENT,
    token        TEXT NOT NULL UNIQUE,
    user_id      INTEGER NULL,
    rows_json    TEXT NOT NULL,
    sources_json TEXT NULL,
    row_count    INTEGER NOT NULL DEFAULT 0,
    created_at   TEXT NOT NULL DEFAULT (datetime('now')),
    updated_at   TEXT NOT NULL DEFAULT (datetime('now'))
);

-- ── Seed de etapas Kanban globales (idempotente por slug) ─────────────────
INSERT INTO mod_gpc_kanban_stages (sector_id, slug, name, color, order_pos, is_first, is_final)
  SELECT NULL, 'first_contact', 'Primer contacto', 'indigo', 10, 1, 0
  WHERE NOT EXISTS (SELECT 1 FROM mod_gpc_kanban_stages WHERE sector_id IS NULL AND slug = 'first_contact');
INSERT INTO mod_gpc_kanban_stages (sector_id, slug, name, color, order_pos, is_first, is_final)
  SELECT NULL, 'contactado', 'Contactado', 'emerald', 15, 0, 0
  WHERE NOT EXISTS (SELECT 1 FROM mod_gpc_kanban_stages WHERE sector_id IS NULL AND slug = 'contactado');
INSERT INTO mod_gpc_kanban_stages (sector_id, slug, name, color, order_pos, is_first, is_final)
  SELECT NULL, 'info_enviada', 'Info enviada', 'blue', 20, 0, 0
  WHERE NOT EXISTS (SELECT 1 FROM mod_gpc_kanban_stages WHERE sector_id IS NULL AND slug = 'info_enviada');
INSERT INTO mod_gpc_kanban_stages (sector_id, slug, name, color, order_pos, is_first, is_final)
  SELECT NULL, 'llamada_hecha', 'Llamada hecha', 'violet', 30, 0, 0
  WHERE NOT EXISTS (SELECT 1 FROM mod_gpc_kanban_stages WHERE sector_id IS NULL AND slug = 'llamada_hecha');
INSERT INTO mod_gpc_kanban_stages (sector_id, slug, name, color, order_pos, is_first, is_final)
  SELECT NULL, 'propuesta', 'Propuesta enviada', 'amber', 40, 0, 0
  WHERE NOT EXISTS (SELECT 1 FROM mod_gpc_kanban_stages WHERE sector_id IS NULL AND slug = 'propuesta');
INSERT INTO mod_gpc_kanban_stages (sector_id, slug, name, color, order_pos, is_first, is_final)
  SELECT NULL, 'negociacion', 'Negociación', 'orange', 50, 0, 0
  WHERE NOT EXISTS (SELECT 1 FROM mod_gpc_kanban_stages WHERE sector_id IS NULL AND slug = 'negociacion');
INSERT INTO mod_gpc_kanban_stages (sector_id, slug, name, color, order_pos, is_first, is_final)
  SELECT NULL, 'ganado', 'Ganado', 'emerald', 60, 0, 1
  WHERE NOT EXISTS (SELECT 1 FROM mod_gpc_kanban_stages WHERE sector_id IS NULL AND slug = 'ganado');
INSERT INTO mod_gpc_kanban_stages (sector_id, slug, name, color, order_pos, is_first, is_final)
  SELECT NULL, 'perdido', 'Perdido', 'slate', 70, 0, 1
  WHERE NOT EXISTS (SELECT 1 FROM mod_gpc_kanban_stages WHERE sector_id IS NULL AND slug = 'perdido');
