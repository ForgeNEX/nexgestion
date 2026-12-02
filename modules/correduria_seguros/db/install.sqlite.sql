-- ============================================================================
-- CORREDURÍA DE SEGUROS · CRM — install (SQLite)
-- 20 módulos interconectados sobre prefijo cs_. Idempotente (IF NOT EXISTS).
-- ============================================================================

-- ── Infraestructura compartida ──────────────────────────────────────────────

CREATE TABLE IF NOT EXISTS cs_settings (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    setting_key TEXT NOT NULL UNIQUE,
    setting_value TEXT NULL,
    setting_group TEXT NOT NULL DEFAULT 'general',
    label TEXT NULL,
    type TEXT NOT NULL DEFAULT 'text',
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS cs_notifications (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER NOT NULL,
    type TEXT NOT NULL DEFAULT 'info',
    title TEXT NOT NULL,
    message TEXT NULL,
    link TEXT NULL,
    is_read INTEGER NOT NULL DEFAULT 0,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_cs_notif_user ON cs_notifications(user_id, is_read);

CREATE TABLE IF NOT EXISTS cs_audit_log (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    module TEXT NOT NULL,
    record_id INTEGER NOT NULL,
    user_id INTEGER NULL,
    action TEXT NOT NULL,
    field_name TEXT NULL,
    old_value TEXT NULL,
    new_value TEXT NULL,
    ip_address TEXT NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_cs_audit_rec ON cs_audit_log(module, record_id);

CREATE TABLE IF NOT EXISTS cs_modules (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    slug TEXT NOT NULL UNIQUE,
    name TEXT NOT NULL,
    version TEXT NOT NULL DEFAULT '1.0.0',
    installed_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    is_active INTEGER NOT NULL DEFAULT 1
);

CREATE TABLE IF NOT EXISTS cs_files (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    module TEXT NOT NULL,
    record_id INTEGER NULL,
    file_type TEXT NULL,
    original_name TEXT NOT NULL,
    stored_name TEXT NOT NULL,
    mime_type TEXT NULL,
    size_kb INTEGER NOT NULL DEFAULT 0,
    is_client_visible INTEGER NOT NULL DEFAULT 0,
    uploaded_by INTEGER NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_cs_files_rec ON cs_files(module, record_id);

-- ── MOD-13 · Compañías aseguradoras ─────────────────────────────────────────

CREATE TABLE IF NOT EXISTS cs_companies (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    name TEXT NOT NULL UNIQUE,
    short_name TEXT NULL,
    cif TEXT NULL,
    phone TEXT NULL,
    email TEXT NULL,
    website TEXT NULL,
    address TEXT NULL,
    city TEXT NULL,
    logo TEXT NULL,
    delegate_name TEXT NULL,
    delegate_phone TEXT NULL,
    delegate_email TEXT NULL,
    products TEXT NULL,
    payment_terms TEXT NULL,
    is_active INTEGER NOT NULL DEFAULT 1,
    notes TEXT NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    deleted_at TEXT NULL
);

-- ── MOD-14 · Agentes / equipo comercial ─────────────────────────────────────

CREATE TABLE IF NOT EXISTS cs_agents (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER NULL,
    first_name TEXT NOT NULL,
    last_name TEXT NOT NULL,
    email TEXT NULL,
    phone TEXT NULL,
    photo TEXT NULL,
    nif TEXT NULL,
    social_security TEXT NULL,
    hire_date TEXT NULL,
    contract_type TEXT NULL,
    license_number TEXT NULL,
    license_expiry TEXT NULL,
    status TEXT NOT NULL DEFAULT 'activo',
    commission_profile TEXT NULL,
    monthly_target REAL NULL,
    notes TEXT NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    deleted_at TEXT NULL
);
CREATE INDEX IF NOT EXISTS idx_cs_agents_status ON cs_agents(status);

-- ── MOD-02 · Clientes (cartera de asegurados) ───────────────────────────────

CREATE TABLE IF NOT EXISTS cs_clients (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    client_type TEXT NOT NULL DEFAULT 'particular',
    first_name TEXT NULL,
    last_name TEXT NULL,
    company_name TEXT NULL,
    nif TEXT NULL,
    email TEXT NULL,
    phone_mobile TEXT NULL,
    phone_landline TEXT NULL,
    address TEXT NULL,
    city TEXT NULL,
    province TEXT NULL,
    postal_code TEXT NULL,
    birth_date TEXT NULL,
    occupation TEXT NULL,
    status TEXT NOT NULL DEFAULT 'activo',
    origin TEXT NOT NULL DEFAULT 'manual',
    agent_id INTEGER NULL,
    notes TEXT NULL,
    gdpr_consent INTEGER NOT NULL DEFAULT 0,
    gdpr_consent_date TEXT NULL,
    portal_access INTEGER NOT NULL DEFAULT 0,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    deleted_at TEXT NULL
);
CREATE INDEX IF NOT EXISTS idx_cs_clients_nif    ON cs_clients(nif);
CREATE INDEX IF NOT EXISTS idx_cs_clients_status ON cs_clients(status);
CREATE INDEX IF NOT EXISTS idx_cs_clients_agent  ON cs_clients(agent_id);

-- ── MOD-03 · Pólizas ────────────────────────────────────────────────────────

CREATE TABLE IF NOT EXISTS cs_polizas (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    policy_number TEXT NOT NULL,
    insurance_type TEXT NOT NULL DEFAULT 'otros',
    insurance_ramo TEXT NULL,
    company_id INTEGER NULL,
    company_name_cache TEXT NULL,
    client_id INTEGER NULL,
    client_name_cache TEXT NULL,
    agent_id INTEGER NULL,
    agent_name_cache TEXT NULL,
    start_date TEXT NULL,
    end_date TEXT NULL,
    premium_annual REAL NULL,
    premium_amount REAL NULL,
    payment_frequency TEXT NOT NULL DEFAULT 'anual',
    payment_method TEXT NULL,
    status TEXT NOT NULL DEFAULT 'activa',
    coverages TEXT NULL,
    insured_capital REAL NULL,
    deductible REAL NULL,
    beneficiary TEXT NULL,
    insured_object TEXT NULL,
    notes TEXT NULL,
    source_quote_id INTEGER NULL,
    source_prospect_id INTEGER NULL,
    renewal_alert_days INTEGER NOT NULL DEFAULT 30,
    commission_rate REAL NULL,
    origin TEXT NOT NULL DEFAULT 'manual',
    created_by INTEGER NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    deleted_at TEXT NULL
);
CREATE INDEX IF NOT EXISTS idx_cs_pol_client  ON cs_polizas(client_id);
CREATE INDEX IF NOT EXISTS idx_cs_pol_company ON cs_polizas(company_id);
CREATE INDEX IF NOT EXISTS idx_cs_pol_agent   ON cs_polizas(agent_id);
CREATE INDEX IF NOT EXISTS idx_cs_pol_status  ON cs_polizas(status);
CREATE INDEX IF NOT EXISTS idx_cs_pol_end     ON cs_polizas(end_date);

-- ── MOD-04 · Renovaciones ───────────────────────────────────────────────────

CREATE TABLE IF NOT EXISTS cs_renovaciones (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    policy_id INTEGER NOT NULL,
    client_id INTEGER NULL,
    client_name_cache TEXT NULL,
    policy_number_cache TEXT NULL,
    insurance_type_cache TEXT NULL,
    company_name_cache TEXT NULL,
    agent_id INTEGER NULL,
    expiry_date TEXT NULL,
    days_to_expiry INTEGER NULL,
    alert_sent_at TEXT NULL,
    status TEXT NOT NULL DEFAULT 'pendiente',
    risk_level TEXT NOT NULL DEFAULT 'medio',
    previous_premium REAL NULL,
    new_premium REAL NULL,
    renewal_notes TEXT NULL,
    renewed_at TEXT NULL,
    cancelled_at TEXT NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_cs_ren_policy ON cs_renovaciones(policy_id);
CREATE INDEX IF NOT EXISTS idx_cs_ren_status ON cs_renovaciones(status);
CREATE INDEX IF NOT EXISTS idx_cs_ren_expiry ON cs_renovaciones(expiry_date);

-- ── MOD-05 · Multicotización ────────────────────────────────────────────────

CREATE TABLE IF NOT EXISTS cs_cotizaciones (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    quote_number TEXT NOT NULL UNIQUE,
    client_id INTEGER NULL,
    client_name_cache TEXT NULL,
    agent_id INTEGER NULL,
    prospect_id INTEGER NULL,
    renewal_policy_id INTEGER NULL,
    insurance_type TEXT NOT NULL DEFAULT 'otros',
    risk_description TEXT NULL,
    insured_object TEXT NULL,
    insured_capital REAL NULL,
    status TEXT NOT NULL DEFAULT 'borrador',
    valid_until TEXT NULL,
    sent_at TEXT NULL,
    notes TEXT NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    deleted_at TEXT NULL
);
CREATE INDEX IF NOT EXISTS idx_cs_cot_client ON cs_cotizaciones(client_id);
CREATE INDEX IF NOT EXISTS idx_cs_cot_status ON cs_cotizaciones(status);

CREATE TABLE IF NOT EXISTS cs_cotizacion_opciones (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    cotizacion_id INTEGER NOT NULL,
    company_id INTEGER NULL,
    company_name_cache TEXT NULL,
    product_name TEXT NULL,
    premium_annual REAL NULL,
    premium_monthly REAL NULL,
    coverages TEXT NULL,
    exclusions TEXT NULL,
    deductible REAL NULL,
    is_recommended INTEGER NOT NULL DEFAULT 0,
    is_selected INTEGER NOT NULL DEFAULT 0,
    notes TEXT NULL,
    sort_order INTEGER NOT NULL DEFAULT 0
);
CREATE INDEX IF NOT EXISTS idx_cs_cotop_cot ON cs_cotizacion_opciones(cotizacion_id);

-- ── MOD-06 · Siniestros ─────────────────────────────────────────────────────

CREATE TABLE IF NOT EXISTS cs_siniestros (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    claim_number TEXT NOT NULL UNIQUE,
    company_claim_number TEXT NULL,
    policy_id INTEGER NULL,
    client_id INTEGER NULL,
    client_name_cache TEXT NULL,
    policy_number_cache TEXT NULL,
    company_name_cache TEXT NULL,
    agent_id INTEGER NULL,
    type TEXT NOT NULL DEFAULT 'otros',
    incident_date TEXT NULL,
    report_date TEXT NULL,
    description TEXT NULL,
    location TEXT NULL,
    status TEXT NOT NULL DEFAULT 'abierto',
    priority TEXT NOT NULL DEFAULT 'media',
    origin TEXT NOT NULL DEFAULT 'manual',
    adjuster_name TEXT NULL,
    adjuster_phone TEXT NULL,
    adjuster_company TEXT NULL,
    adjuster_assigned_at TEXT NULL,
    estimated_amount REAL NULL,
    settled_amount REAL NULL,
    settled_at TEXT NULL,
    resolution_notes TEXT NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    deleted_at TEXT NULL
);
CREATE INDEX IF NOT EXISTS idx_cs_sin_policy ON cs_siniestros(policy_id);
CREATE INDEX IF NOT EXISTS idx_cs_sin_client ON cs_siniestros(client_id);
CREATE INDEX IF NOT EXISTS idx_cs_sin_status ON cs_siniestros(status);

CREATE TABLE IF NOT EXISTS cs_siniestro_gestiones (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    siniestro_id INTEGER NOT NULL,
    user_id INTEGER NULL,
    action_type TEXT NOT NULL DEFAULT 'nota',
    description TEXT NULL,
    date TEXT NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_cs_singest_sin ON cs_siniestro_gestiones(siniestro_id);

-- ── MOD-07 · Comisiones ─────────────────────────────────────────────────────

CREATE TABLE IF NOT EXISTS cs_commission_structures (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    company_id INTEGER NOT NULL,
    insurance_type TEXT NOT NULL,
    structure_type TEXT NOT NULL DEFAULT 'porcentaje',
    rate REAL NULL,
    tiers TEXT NULL,
    payment_timing TEXT NOT NULL DEFAULT 'al_emitir',
    is_active INTEGER NOT NULL DEFAULT 1
);
CREATE INDEX IF NOT EXISTS idx_cs_comstr_cia ON cs_commission_structures(company_id, insurance_type);

CREATE TABLE IF NOT EXISTS cs_comisiones (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    policy_id INTEGER NOT NULL,
    agent_id INTEGER NULL,
    agent_name_cache TEXT NULL,
    company_id INTEGER NULL,
    company_name_cache TEXT NULL,
    client_name_cache TEXT NULL,
    policy_number_cache TEXT NULL,
    insurance_type TEXT NULL,
    period_month INTEGER NOT NULL,
    period_year INTEGER NOT NULL,
    premium_amount REAL NULL,
    commission_rate REAL NULL,
    commission_amount REAL NULL,
    status TEXT NOT NULL DEFAULT 'pendiente',
    paid_at TEXT NULL,
    notes TEXT NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_cs_com_agent  ON cs_comisiones(agent_id, period_year, period_month);
CREATE INDEX IF NOT EXISTS idx_cs_com_policy ON cs_comisiones(policy_id);
CREATE INDEX IF NOT EXISTS idx_cs_com_status ON cs_comisiones(status);

-- ── MOD-08 · Prospectos / pipeline ──────────────────────────────────────────

CREATE TABLE IF NOT EXISTS cs_prospectos (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    lead_number TEXT NOT NULL UNIQUE,
    first_name TEXT NULL,
    last_name TEXT NULL,
    company_name TEXT NULL,
    email TEXT NULL,
    phone TEXT NULL,
    origin TEXT NOT NULL DEFAULT 'web',
    insurance_type TEXT NULL,
    estimated_premium REAL NULL,
    stage TEXT NOT NULL DEFAULT 'lead',
    stage_changed_at TEXT NULL,
    probability INTEGER NOT NULL DEFAULT 0,
    score INTEGER NOT NULL DEFAULT 0,
    agent_id INTEGER NULL,
    expected_close_date TEXT NULL,
    lost_reason TEXT NULL,
    won_client_id INTEGER NULL,
    won_policy_id INTEGER NULL,
    first_contact_at TEXT NULL,
    notes TEXT NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    deleted_at TEXT NULL
);
CREATE INDEX IF NOT EXISTS idx_cs_pro_stage ON cs_prospectos(stage);
CREATE INDEX IF NOT EXISTS idx_cs_pro_agent ON cs_prospectos(agent_id);

-- ── MOD-09 · Gestión documental ─────────────────────────────────────────────

CREATE TABLE IF NOT EXISTS cs_documents (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    file_id INTEGER NOT NULL,
    document_type TEXT NOT NULL DEFAULT 'otro',
    client_id INTEGER NULL,
    policy_id INTEGER NULL,
    siniestro_id INTEGER NULL,
    version INTEGER NOT NULL DEFAULT 1,
    parent_document_id INTEGER NULL,
    expiry_date TEXT NULL,
    notes TEXT NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    deleted_at TEXT NULL
);
CREATE INDEX IF NOT EXISTS idx_cs_doc_client ON cs_documents(client_id);
CREATE INDEX IF NOT EXISTS idx_cs_doc_policy ON cs_documents(policy_id);
CREATE INDEX IF NOT EXISTS idx_cs_doc_sin    ON cs_documents(siniestro_id);
CREATE INDEX IF NOT EXISTS idx_cs_doc_expiry ON cs_documents(expiry_date);

-- ── MOD-10 · Comunicaciones y automatizaciones ──────────────────────────────

CREATE TABLE IF NOT EXISTS cs_communications (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    client_id INTEGER NULL,
    policy_id INTEGER NULL,
    siniestro_id INTEGER NULL,
    prospect_id INTEGER NULL,
    agent_id INTEGER NULL,
    channel TEXT NOT NULL DEFAULT 'llamada',
    direction TEXT NOT NULL DEFAULT 'saliente',
    subject TEXT NULL,
    body TEXT NULL,
    outcome TEXT NULL,
    duration_minutes INTEGER NULL,
    scheduled_at TEXT NULL,
    completed_at TEXT NULL,
    status TEXT NOT NULL DEFAULT 'completada',
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_cs_comm_client ON cs_communications(client_id);
CREATE INDEX IF NOT EXISTS idx_cs_comm_status ON cs_communications(status);

CREATE TABLE IF NOT EXISTS cs_communication_templates (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    name TEXT NOT NULL,
    trigger_event TEXT NOT NULL DEFAULT 'manual',
    channel TEXT NOT NULL DEFAULT 'email',
    subject TEXT NULL,
    body TEXT NOT NULL,
    is_active INTEGER NOT NULL DEFAULT 1,
    days_before INTEGER NULL,
    sent_count INTEGER NOT NULL DEFAULT 0,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS cs_automation_rules (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    name TEXT NOT NULL,
    trigger_event TEXT NOT NULL,
    conditions TEXT NULL,
    template_id INTEGER NULL,
    is_active INTEGER NOT NULL DEFAULT 1,
    execution_log TEXT NULL
);

CREATE TABLE IF NOT EXISTS cs_automation_log (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    rule_id INTEGER NULL,
    template_id INTEGER NULL,
    recipient TEXT NULL,
    client_id INTEGER NULL,
    subject TEXT NULL,
    status TEXT NOT NULL DEFAULT 'enviado',
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

-- ── MOD-11 · Calendario y tareas ────────────────────────────────────────────

CREATE TABLE IF NOT EXISTS cs_tasks (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    title TEXT NOT NULL,
    description TEXT NULL,
    task_type TEXT NOT NULL DEFAULT 'gestion',
    priority TEXT NOT NULL DEFAULT 'media',
    status TEXT NOT NULL DEFAULT 'pendiente',
    assigned_to INTEGER NULL,
    created_by INTEGER NULL,
    client_id INTEGER NULL,
    policy_id INTEGER NULL,
    siniestro_id INTEGER NULL,
    prospect_id INTEGER NULL,
    due_date TEXT NULL,
    due_time TEXT NULL,
    completed_at TEXT NULL,
    reminder_at TEXT NULL,
    recurrence TEXT NOT NULL DEFAULT 'none',
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_cs_task_assigned ON cs_tasks(assigned_to, status);
CREATE INDEX IF NOT EXISTS idx_cs_task_due      ON cs_tasks(due_date);

-- ── MOD-12 · Facturación y cobros ───────────────────────────────────────────

CREATE TABLE IF NOT EXISTS cs_facturas (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    invoice_number TEXT NOT NULL UNIQUE,
    invoice_type TEXT NOT NULL DEFAULT 'recibo_prima',
    client_id INTEGER NULL,
    client_name_cache TEXT NULL,
    policy_id INTEGER NULL,
    policy_number_cache TEXT NULL,
    agent_id INTEGER NULL,
    issue_date TEXT NULL,
    due_date TEXT NULL,
    period_from TEXT NULL,
    period_to TEXT NULL,
    concept TEXT NULL,
    subtotal REAL NOT NULL DEFAULT 0,
    tax_rate REAL NOT NULL DEFAULT 0,
    tax_amount REAL NOT NULL DEFAULT 0,
    total REAL NOT NULL DEFAULT 0,
    payment_method TEXT NULL,
    status TEXT NOT NULL DEFAULT 'pendiente',
    paid_at TEXT NULL,
    payment_reference TEXT NULL,
    notes TEXT NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    deleted_at TEXT NULL
);
CREATE INDEX IF NOT EXISTS idx_cs_fac_client ON cs_facturas(client_id);
CREATE INDEX IF NOT EXISTS idx_cs_fac_status ON cs_facturas(status);
CREATE INDEX IF NOT EXISTS idx_cs_fac_due    ON cs_facturas(due_date);

CREATE TABLE IF NOT EXISTS cs_factura_pagos (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    factura_id INTEGER NOT NULL,
    installment_number INTEGER NOT NULL DEFAULT 1,
    amount REAL NOT NULL DEFAULT 0,
    due_date TEXT NULL,
    paid_at TEXT NULL,
    status TEXT NOT NULL DEFAULT 'pendiente'
);
CREATE INDEX IF NOT EXISTS idx_cs_facpag_fac ON cs_factura_pagos(factura_id);

-- ── MOD-16 · Cumplimiento normativo ─────────────────────────────────────────

CREATE TABLE IF NOT EXISTS cs_compliance_docs (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    client_id INTEGER NOT NULL,
    client_name_cache TEXT NULL,
    policy_id INTEGER NULL,
    doc_type TEXT NOT NULL DEFAULT 'otros',
    status TEXT NOT NULL DEFAULT 'pendiente',
    issued_date TEXT NULL,
    signed_date TEXT NULL,
    expiry_date TEXT NULL,
    file_id INTEGER NULL,
    notes TEXT NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_cs_cum_client ON cs_compliance_docs(client_id);
CREATE INDEX IF NOT EXISTS idx_cs_cum_status ON cs_compliance_docs(status);

-- ── MOD-17 · Tickets de atención al cliente ─────────────────────────────────

CREATE TABLE IF NOT EXISTS cs_tickets (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    ticket_number TEXT NOT NULL UNIQUE,
    title TEXT NOT NULL,
    category TEXT NOT NULL DEFAULT 'consulta_poliza',
    priority TEXT NOT NULL DEFAULT 'media',
    status TEXT NOT NULL DEFAULT 'abierto',
    client_id INTEGER NULL,
    client_name_cache TEXT NULL,
    policy_id INTEGER NULL,
    siniestro_id INTEGER NULL,
    agent_id INTEGER NULL,
    origin TEXT NOT NULL DEFAULT 'agente',
    description TEXT NULL,
    resolution_notes TEXT NULL,
    opened_at TEXT NULL,
    first_response_at TEXT NULL,
    resolved_at TEXT NULL,
    closed_at TEXT NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_cs_tik_status ON cs_tickets(status);
CREATE INDEX IF NOT EXISTS idx_cs_tik_client ON cs_tickets(client_id);

CREATE TABLE IF NOT EXISTS cs_ticket_responses (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    ticket_id INTEGER NOT NULL,
    user_id INTEGER NULL,
    author_name TEXT NULL,
    is_client_visible INTEGER NOT NULL DEFAULT 1,
    message TEXT NOT NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_cs_tikresp_tik ON cs_ticket_responses(ticket_id);

-- ── MOD-18 · Campañas ───────────────────────────────────────────────────────

CREATE TABLE IF NOT EXISTS cs_campaigns (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    name TEXT NOT NULL,
    type TEXT NOT NULL DEFAULT 'email',
    status TEXT NOT NULL DEFAULT 'borrador',
    template_id INTEGER NULL,
    subject TEXT NULL,
    body TEXT NULL,
    segment_type TEXT NOT NULL DEFAULT 'todos',
    segment_filters TEXT NULL,
    scheduled_at TEXT NULL,
    sent_at TEXT NULL,
    recipient_count INTEGER NOT NULL DEFAULT 0,
    opened_count INTEGER NOT NULL DEFAULT 0,
    clicked_count INTEGER NOT NULL DEFAULT 0,
    bounced_count INTEGER NOT NULL DEFAULT 0,
    created_by INTEGER NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS cs_campaign_recipients (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    campaign_id INTEGER NOT NULL,
    client_id INTEGER NULL,
    email TEXT NULL,
    status TEXT NOT NULL DEFAULT 'pendiente',
    sent_at TEXT NULL,
    opened_at TEXT NULL,
    clicked_at TEXT NULL
);
CREATE INDEX IF NOT EXISTS idx_cs_camprec_cam ON cs_campaign_recipients(campaign_id);

-- ── MOD-19 · Portal del cliente ─────────────────────────────────────────────

CREATE TABLE IF NOT EXISTS cs_portal_users (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    client_id INTEGER NOT NULL UNIQUE,
    email TEXT NOT NULL UNIQUE,
    password TEXT NOT NULL DEFAULT '',
    status TEXT NOT NULL DEFAULT 'pendiente_activacion',
    activation_token TEXT NULL,
    last_login TEXT NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

-- ── MOD-20 · Importación / exportación ──────────────────────────────────────

CREATE TABLE IF NOT EXISTS cs_import_logs (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    import_type TEXT NOT NULL,
    user_id INTEGER NULL,
    file_name TEXT NULL,
    total_rows INTEGER NOT NULL DEFAULT 0,
    imported_rows INTEGER NOT NULL DEFAULT 0,
    error_rows INTEGER NOT NULL DEFAULT 0,
    duplicate_rows INTEGER NOT NULL DEFAULT 0,
    status TEXT NOT NULL DEFAULT 'completado',
    report TEXT NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
