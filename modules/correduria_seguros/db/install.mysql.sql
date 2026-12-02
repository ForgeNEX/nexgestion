-- ============================================================================
-- CORREDURÍA DE SEGUROS · CRM — install (MySQL / producción)
-- Generado a partir del esquema SQLite; mismas tablas y columnas.
-- ============================================================================

CREATE TABLE IF NOT EXISTS cs_settings (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    setting_key VARCHAR(191) NOT NULL UNIQUE,
    setting_value TEXT NULL,
    setting_group VARCHAR(255) NOT NULL DEFAULT 'general',
    label VARCHAR(255) NULL,
    type VARCHAR(255) NOT NULL DEFAULT 'text',
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS cs_notifications (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    type VARCHAR(255) NOT NULL DEFAULT 'info',
    title VARCHAR(255) NOT NULL,
    message TEXT NULL,
    link VARCHAR(255) NULL,
    is_read INT NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_cs_notif_user (user_id, is_read)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS cs_audit_log (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    module VARCHAR(255) NOT NULL,
    record_id INT NOT NULL,
    user_id INT NULL,
    action VARCHAR(255) NOT NULL,
    field_name VARCHAR(255) NULL,
    old_value TEXT NULL,
    new_value TEXT NULL,
    ip_address VARCHAR(255) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_cs_audit_rec (module, record_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS cs_modules (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    slug VARCHAR(191) NOT NULL UNIQUE,
    name VARCHAR(255) NOT NULL,
    version VARCHAR(255) NOT NULL DEFAULT '1.0.0',
    installed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    is_active INT NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS cs_files (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    module VARCHAR(255) NOT NULL,
    record_id INT NULL,
    file_type VARCHAR(255) NULL,
    original_name VARCHAR(255) NOT NULL,
    stored_name VARCHAR(255) NOT NULL,
    mime_type VARCHAR(255) NULL,
    size_kb INT NOT NULL DEFAULT 0,
    is_client_visible INT NOT NULL DEFAULT 0,
    uploaded_by INT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_cs_files_rec (module, record_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS cs_companies (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(191) NOT NULL UNIQUE,
    short_name VARCHAR(255) NULL,
    cif VARCHAR(255) NULL,
    phone VARCHAR(255) NULL,
    email VARCHAR(255) NULL,
    website VARCHAR(255) NULL,
    address VARCHAR(255) NULL,
    city VARCHAR(255) NULL,
    logo VARCHAR(255) NULL,
    delegate_name VARCHAR(255) NULL,
    delegate_phone VARCHAR(255) NULL,
    delegate_email VARCHAR(255) NULL,
    products TEXT NULL,
    payment_terms TEXT NULL,
    is_active INT NOT NULL DEFAULT 1,
    notes TEXT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    deleted_at DATETIME NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS cs_agents (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT NULL,
    first_name VARCHAR(255) NOT NULL,
    last_name VARCHAR(255) NOT NULL,
    email VARCHAR(255) NULL,
    phone VARCHAR(255) NULL,
    photo VARCHAR(255) NULL,
    nif VARCHAR(255) NULL,
    social_security VARCHAR(255) NULL,
    hire_date DATE NULL,
    contract_type VARCHAR(255) NULL,
    license_number VARCHAR(255) NULL,
    license_expiry VARCHAR(255) NULL,
    status VARCHAR(255) NOT NULL DEFAULT 'activo',
    commission_profile VARCHAR(255) NULL,
    monthly_target DECIMAL(12,2) NULL,
    notes TEXT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    deleted_at DATETIME NULL,
    INDEX idx_cs_agents_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS cs_clients (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    client_type VARCHAR(255) NOT NULL DEFAULT 'particular',
    first_name VARCHAR(255) NULL,
    last_name VARCHAR(255) NULL,
    company_name VARCHAR(255) NULL,
    nif VARCHAR(255) NULL,
    email VARCHAR(255) NULL,
    phone_mobile VARCHAR(255) NULL,
    phone_landline VARCHAR(255) NULL,
    address VARCHAR(255) NULL,
    city VARCHAR(255) NULL,
    province VARCHAR(255) NULL,
    postal_code VARCHAR(255) NULL,
    birth_date DATE NULL,
    occupation VARCHAR(255) NULL,
    status VARCHAR(255) NOT NULL DEFAULT 'activo',
    origin VARCHAR(255) NOT NULL DEFAULT 'manual',
    agent_id INT NULL,
    notes TEXT NULL,
    gdpr_consent INT NOT NULL DEFAULT 0,
    gdpr_consent_date DATE NULL,
    portal_access INT NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    deleted_at DATETIME NULL,
    INDEX idx_cs_clients_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS cs_polizas (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    policy_number VARCHAR(255) NOT NULL,
    insurance_type VARCHAR(255) NOT NULL DEFAULT 'otros',
    insurance_ramo VARCHAR(255) NULL,
    company_id INT NULL,
    company_name_cache VARCHAR(255) NULL,
    client_id INT NULL,
    client_name_cache VARCHAR(255) NULL,
    agent_id INT NULL,
    agent_name_cache VARCHAR(255) NULL,
    start_date DATE NULL,
    end_date DATE NULL,
    premium_annual DECIMAL(12,2) NULL,
    premium_amount DECIMAL(12,2) NULL,
    payment_frequency VARCHAR(255) NOT NULL DEFAULT 'anual',
    payment_method VARCHAR(255) NULL,
    status VARCHAR(255) NOT NULL DEFAULT 'activa',
    coverages TEXT NULL,
    insured_capital DECIMAL(12,2) NULL,
    deductible DECIMAL(12,2) NULL,
    beneficiary VARCHAR(255) NULL,
    insured_object VARCHAR(255) NULL,
    notes TEXT NULL,
    source_quote_id INT NULL,
    source_prospect_id INT NULL,
    renewal_alert_days INT NOT NULL DEFAULT 30,
    commission_rate DECIMAL(12,2) NULL,
    origin VARCHAR(255) NOT NULL DEFAULT 'manual',
    created_by INT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    deleted_at DATETIME NULL,
    INDEX idx_cs_pol_company (company_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS cs_renovaciones (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    policy_id INT NOT NULL,
    client_id INT NULL,
    client_name_cache VARCHAR(255) NULL,
    policy_number_cache VARCHAR(255) NULL,
    insurance_type_cache VARCHAR(255) NULL,
    company_name_cache VARCHAR(255) NULL,
    agent_id INT NULL,
    expiry_date DATE NULL,
    days_to_expiry INT NULL,
    alert_sent_at DATETIME NULL,
    status VARCHAR(255) NOT NULL DEFAULT 'pendiente',
    risk_level VARCHAR(255) NOT NULL DEFAULT 'medio',
    previous_premium DECIMAL(12,2) NULL,
    new_premium DECIMAL(12,2) NULL,
    renewal_notes TEXT NULL,
    renewed_at DATETIME NULL,
    cancelled_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_cs_ren_policy (policy_id),
    INDEX idx_cs_ren_status (status),
    INDEX idx_cs_ren_expiry (expiry_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS cs_cotizaciones (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    quote_number VARCHAR(191) NOT NULL UNIQUE,
    client_id INT NULL,
    client_name_cache VARCHAR(255) NULL,
    agent_id INT NULL,
    prospect_id INT NULL,
    renewal_policy_id INT NULL,
    insurance_type VARCHAR(255) NOT NULL DEFAULT 'otros',
    risk_description TEXT NULL,
    insured_object VARCHAR(255) NULL,
    insured_capital DECIMAL(12,2) NULL,
    status VARCHAR(255) NOT NULL DEFAULT 'borrador',
    valid_until VARCHAR(255) NULL,
    sent_at DATETIME NULL,
    notes TEXT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    deleted_at DATETIME NULL,
    INDEX idx_cs_cot_client (client_id),
    INDEX idx_cs_cot_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS cs_cotizacion_opciones (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    cotizacion_id INT NOT NULL,
    company_id INT NULL,
    company_name_cache VARCHAR(255) NULL,
    product_name VARCHAR(255) NULL,
    premium_annual DECIMAL(12,2) NULL,
    premium_monthly DECIMAL(12,2) NULL,
    coverages TEXT NULL,
    exclusions TEXT NULL,
    deductible DECIMAL(12,2) NULL,
    is_recommended INT NOT NULL DEFAULT 0,
    is_selected INT NOT NULL DEFAULT 0,
    notes TEXT NULL,
    sort_order INT NOT NULL DEFAULT 0,
    INDEX idx_cs_cotop_cot (cotizacion_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS cs_siniestros (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    claim_number VARCHAR(191) NOT NULL UNIQUE,
    company_claim_number VARCHAR(255) NULL,
    policy_id INT NULL,
    client_id INT NULL,
    client_name_cache VARCHAR(255) NULL,
    policy_number_cache VARCHAR(255) NULL,
    company_name_cache VARCHAR(255) NULL,
    agent_id INT NULL,
    type VARCHAR(255) NOT NULL DEFAULT 'otros',
    incident_date DATE NULL,
    report_date DATE NULL,
    description TEXT NULL,
    location VARCHAR(255) NULL,
    status VARCHAR(255) NOT NULL DEFAULT 'abierto',
    priority VARCHAR(255) NOT NULL DEFAULT 'media',
    origin VARCHAR(255) NOT NULL DEFAULT 'manual',
    adjuster_name VARCHAR(255) NULL,
    adjuster_phone VARCHAR(255) NULL,
    adjuster_company VARCHAR(255) NULL,
    adjuster_assigned_at DATETIME NULL,
    estimated_amount DECIMAL(12,2) NULL,
    settled_amount DECIMAL(12,2) NULL,
    settled_at DATETIME NULL,
    resolution_notes TEXT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    deleted_at DATETIME NULL,
    INDEX idx_cs_sin_policy (policy_id),
    INDEX idx_cs_sin_client (client_id),
    INDEX idx_cs_sin_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS cs_siniestro_gestiones (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    siniestro_id INT NOT NULL,
    user_id INT NULL,
    action_type VARCHAR(255) NOT NULL DEFAULT 'nota',
    description TEXT NULL,
    date DATE NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_cs_singest_sin (siniestro_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS cs_commission_structures (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    company_id INT NOT NULL,
    insurance_type VARCHAR(255) NOT NULL,
    structure_type VARCHAR(255) NOT NULL DEFAULT 'porcentaje',
    rate DECIMAL(12,2) NULL,
    tiers TEXT NULL,
    payment_timing VARCHAR(255) NOT NULL DEFAULT 'al_emitir',
    is_active INT NOT NULL DEFAULT 1,
    INDEX idx_cs_comstr_cia (company_id, insurance_type)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS cs_comisiones (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    policy_id INT NOT NULL,
    agent_id INT NULL,
    agent_name_cache VARCHAR(255) NULL,
    company_id INT NULL,
    company_name_cache VARCHAR(255) NULL,
    client_name_cache VARCHAR(255) NULL,
    policy_number_cache VARCHAR(255) NULL,
    insurance_type VARCHAR(255) NULL,
    period_month INT NOT NULL,
    period_year INT NOT NULL,
    premium_amount DECIMAL(12,2) NULL,
    commission_rate DECIMAL(12,2) NULL,
    commission_amount DECIMAL(12,2) NULL,
    status VARCHAR(255) NOT NULL DEFAULT 'pendiente',
    paid_at DATETIME NULL,
    notes TEXT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_cs_com_policy (policy_id),
    INDEX idx_cs_com_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS cs_prospectos (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    lead_number VARCHAR(191) NOT NULL UNIQUE,
    first_name VARCHAR(255) NULL,
    last_name VARCHAR(255) NULL,
    company_name VARCHAR(255) NULL,
    email VARCHAR(255) NULL,
    phone VARCHAR(255) NULL,
    origin VARCHAR(255) NOT NULL DEFAULT 'web',
    insurance_type VARCHAR(255) NULL,
    estimated_premium DECIMAL(12,2) NULL,
    stage VARCHAR(255) NOT NULL DEFAULT 'lead',
    stage_changed_at DATETIME NULL,
    probability INT NOT NULL DEFAULT 0,
    score INT NOT NULL DEFAULT 0,
    agent_id INT NULL,
    expected_close_date DATE NULL,
    lost_reason VARCHAR(255) NULL,
    won_client_id INT NULL,
    won_policy_id INT NULL,
    first_contact_at DATETIME NULL,
    notes TEXT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    deleted_at DATETIME NULL,
    INDEX idx_cs_pro_stage (stage),
    INDEX idx_cs_pro_agent (agent_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS cs_documents (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    file_id INT NOT NULL,
    document_type VARCHAR(255) NOT NULL DEFAULT 'otro',
    client_id INT NULL,
    policy_id INT NULL,
    siniestro_id INT NULL,
    version INT NOT NULL DEFAULT 1,
    parent_document_id INT NULL,
    expiry_date DATE NULL,
    notes TEXT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    deleted_at DATETIME NULL,
    INDEX idx_cs_doc_client (client_id),
    INDEX idx_cs_doc_policy (policy_id),
    INDEX idx_cs_doc_expiry (expiry_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS cs_communications (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    client_id INT NULL,
    policy_id INT NULL,
    siniestro_id INT NULL,
    prospect_id INT NULL,
    agent_id INT NULL,
    channel VARCHAR(255) NOT NULL DEFAULT 'llamada',
    direction VARCHAR(255) NOT NULL DEFAULT 'saliente',
    subject VARCHAR(255) NULL,
    body TEXT NULL,
    outcome TEXT NULL,
    duration_minutes INT NULL,
    scheduled_at DATETIME NULL,
    completed_at DATETIME NULL,
    status VARCHAR(255) NOT NULL DEFAULT 'completada',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_cs_comm_client (client_id),
    INDEX idx_cs_comm_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS cs_communication_templates (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(255) NOT NULL,
    trigger_event VARCHAR(255) NOT NULL DEFAULT 'manual',
    channel VARCHAR(255) NOT NULL DEFAULT 'email',
    subject VARCHAR(255) NULL,
    body TEXT NOT NULL,
    is_active INT NOT NULL DEFAULT 1,
    days_before INT NULL,
    sent_count INT NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS cs_automation_rules (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(255) NOT NULL,
    trigger_event VARCHAR(255) NOT NULL,
    conditions TEXT NULL,
    template_id INT NULL,
    is_active INT NOT NULL DEFAULT 1,
    execution_log TEXT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS cs_automation_log (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    rule_id INT NULL,
    template_id INT NULL,
    recipient VARCHAR(255) NULL,
    client_id INT NULL,
    subject VARCHAR(255) NULL,
    status VARCHAR(255) NOT NULL DEFAULT 'enviado',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS cs_tasks (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(255) NOT NULL,
    description TEXT NULL,
    task_type VARCHAR(255) NOT NULL DEFAULT 'gestion',
    priority VARCHAR(255) NOT NULL DEFAULT 'media',
    status VARCHAR(255) NOT NULL DEFAULT 'pendiente',
    assigned_to INT NULL,
    created_by INT NULL,
    client_id INT NULL,
    policy_id INT NULL,
    siniestro_id INT NULL,
    prospect_id INT NULL,
    due_date DATE NULL,
    due_time TIME NULL,
    completed_at DATETIME NULL,
    reminder_at DATETIME NULL,
    recurrence VARCHAR(255) NOT NULL DEFAULT 'none',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_cs_task_assigned (assigned_to, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS cs_facturas (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    invoice_number VARCHAR(191) NOT NULL UNIQUE,
    invoice_type VARCHAR(255) NOT NULL DEFAULT 'recibo_prima',
    client_id INT NULL,
    client_name_cache VARCHAR(255) NULL,
    policy_id INT NULL,
    policy_number_cache VARCHAR(255) NULL,
    agent_id INT NULL,
    issue_date DATE NULL,
    due_date DATE NULL,
    period_from VARCHAR(255) NULL,
    period_to VARCHAR(255) NULL,
    concept TEXT NULL,
    subtotal DECIMAL(12,2) NOT NULL DEFAULT 0,
    tax_rate DECIMAL(12,2) NOT NULL DEFAULT 0,
    tax_amount DECIMAL(12,2) NOT NULL DEFAULT 0,
    total DECIMAL(12,2) NOT NULL DEFAULT 0,
    payment_method VARCHAR(255) NULL,
    status VARCHAR(255) NOT NULL DEFAULT 'pendiente',
    paid_at DATETIME NULL,
    payment_reference VARCHAR(255) NULL,
    notes TEXT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    deleted_at DATETIME NULL,
    INDEX idx_cs_fac_client (client_id),
    INDEX idx_cs_fac_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS cs_factura_pagos (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    factura_id INT NOT NULL,
    installment_number INT NOT NULL DEFAULT 1,
    amount DECIMAL(12,2) NOT NULL DEFAULT 0,
    due_date DATE NULL,
    paid_at DATETIME NULL,
    status VARCHAR(255) NOT NULL DEFAULT 'pendiente',
    INDEX idx_cs_facpag_fac (factura_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS cs_compliance_docs (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    client_id INT NOT NULL,
    client_name_cache VARCHAR(255) NULL,
    policy_id INT NULL,
    doc_type VARCHAR(255) NOT NULL DEFAULT 'otros',
    status VARCHAR(255) NOT NULL DEFAULT 'pendiente',
    issued_date DATE NULL,
    signed_date DATE NULL,
    expiry_date DATE NULL,
    file_id INT NULL,
    notes TEXT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_cs_cum_client (client_id),
    INDEX idx_cs_cum_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS cs_tickets (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    ticket_number VARCHAR(191) NOT NULL UNIQUE,
    title VARCHAR(255) NOT NULL,
    category VARCHAR(255) NOT NULL DEFAULT 'consulta_poliza',
    priority VARCHAR(255) NOT NULL DEFAULT 'media',
    status VARCHAR(255) NOT NULL DEFAULT 'abierto',
    client_id INT NULL,
    client_name_cache VARCHAR(255) NULL,
    policy_id INT NULL,
    siniestro_id INT NULL,
    agent_id INT NULL,
    origin VARCHAR(255) NOT NULL DEFAULT 'agente',
    description TEXT NULL,
    resolution_notes TEXT NULL,
    opened_at DATETIME NULL,
    first_response_at DATETIME NULL,
    resolved_at DATETIME NULL,
    closed_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_cs_tik_status (status),
    INDEX idx_cs_tik_client (client_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS cs_ticket_responses (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    ticket_id INT NOT NULL,
    user_id INT NULL,
    author_name VARCHAR(255) NULL,
    is_client_visible INT NOT NULL DEFAULT 1,
    message TEXT NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_cs_tikresp_tik (ticket_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS cs_campaigns (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(255) NOT NULL,
    type VARCHAR(255) NOT NULL DEFAULT 'email',
    status VARCHAR(255) NOT NULL DEFAULT 'borrador',
    template_id INT NULL,
    subject VARCHAR(255) NULL,
    body TEXT NULL,
    segment_type VARCHAR(255) NOT NULL DEFAULT 'todos',
    segment_filters TEXT NULL,
    scheduled_at DATETIME NULL,
    sent_at DATETIME NULL,
    recipient_count INT NOT NULL DEFAULT 0,
    opened_count INT NOT NULL DEFAULT 0,
    clicked_count INT NOT NULL DEFAULT 0,
    bounced_count INT NOT NULL DEFAULT 0,
    created_by INT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS cs_campaign_recipients (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    campaign_id INT NOT NULL,
    client_id INT NULL,
    email VARCHAR(255) NULL,
    status VARCHAR(255) NOT NULL DEFAULT 'pendiente',
    sent_at DATETIME NULL,
    opened_at DATETIME NULL,
    clicked_at DATETIME NULL,
    INDEX idx_cs_camprec_cam (campaign_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS cs_portal_users (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    client_id INT NOT NULL UNIQUE,
    email VARCHAR(191) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL DEFAULT '',
    status VARCHAR(255) NOT NULL DEFAULT 'pendiente_activacion',
    activation_token VARCHAR(255) NULL,
    last_login VARCHAR(255) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS cs_import_logs (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    import_type VARCHAR(255) NOT NULL,
    user_id INT NULL,
    file_name VARCHAR(255) NULL,
    total_rows INT NOT NULL DEFAULT 0,
    imported_rows INT NOT NULL DEFAULT 0,
    error_rows INT NOT NULL DEFAULT 0,
    duplicate_rows INT NOT NULL DEFAULT 0,
    status VARCHAR(255) NOT NULL DEFAULT 'completado',
    report TEXT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

