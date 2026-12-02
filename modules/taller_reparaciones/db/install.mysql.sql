CREATE TABLE IF NOT EXISTS mod_tr_vehicles (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    client_id INT UNSIGNED NOT NULL,
    plate VARCHAR(20) NOT NULL,
    vin VARCHAR(40) NULL,
    brand VARCHAR(80) NULL,
    model VARCHAR(120) NULL,
    model_year SMALLINT NULL,
    color VARCHAR(40) NULL,
    mileage INT UNSIGNED NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_mod_tr_plate (plate),
    KEY idx_mod_tr_vehicles_client (client_id),
    CONSTRAINT fk_mod_tr_vehicles_client FOREIGN KEY (client_id) REFERENCES clients(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS mod_tr_work_orders (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    client_id INT UNSIGNED NOT NULL,
    vehicle_id INT UNSIGNED NOT NULL,
    public_code VARCHAR(32) NOT NULL,
    security_lastname VARCHAR(160) NOT NULL,
    status VARCHAR(40) NOT NULL DEFAULT 'recibido',
    order_type VARCHAR(40) NOT NULL DEFAULT 'reparacion',
    priority VARCHAR(20) NOT NULL DEFAULT 'media',
    breakdown_reason TEXT NULL,
    general_notes TEXT NULL,
    assigned_user_id INT UNSIGNED NULL,
    promised_delivery_at DATETIME NULL,
    intake_fuel_level VARCHAR(40) NULL,
    intake_key_count INT UNSIGNED NULL,
    intake_warning_lights TEXT NULL,
    intake_visible_damage TEXT NULL,
    intake_accessories TEXT NULL,
    intake_checklist_json LONGTEXT NULL,
    intake_signature_data LONGTEXT NULL,
    payment_status VARCHAR(40) NOT NULL DEFAULT 'pending',
    payment_method VARCHAR(80) NULL,
    payment_due_at DATETIME NULL,
    paid_at DATETIME NULL,
    paid_amount DECIMAL(10,2) NULL,
    payment_notes TEXT NULL,
    opened_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    closed_at DATETIME NULL,
    created_by_user_id INT UNSIGNED NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_mod_tr_public_code (public_code),
    KEY idx_mod_tr_work_orders_client (client_id),
    KEY idx_mod_tr_work_orders_vehicle (vehicle_id),
    KEY idx_mod_tr_work_orders_status (status),
    KEY idx_mod_tr_work_orders_priority (priority),
    CONSTRAINT fk_mod_tr_work_orders_client FOREIGN KEY (client_id) REFERENCES clients(id) ON DELETE CASCADE,
    CONSTRAINT fk_mod_tr_work_orders_vehicle FOREIGN KEY (vehicle_id) REFERENCES mod_tr_vehicles(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS mod_tr_work_order_findings (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    work_order_id INT UNSIGNED NOT NULL,
    component_key VARCHAR(80) NOT NULL,
    severity VARCHAR(20) NOT NULL DEFAULT 'medium',
    status VARCHAR(30) NOT NULL DEFAULT 'open',
    title VARCHAR(180) NOT NULL,
    description TEXT NULL,
    created_by_user_id INT UNSIGNED NULL,
    resolved_by_user_id INT UNSIGNED NULL,
    resolved_at DATETIME NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_mod_tr_findings_order_component (work_order_id, component_key),
    KEY idx_mod_tr_findings_order_status (work_order_id, status),
    CONSTRAINT fk_mod_tr_findings_order FOREIGN KEY (work_order_id) REFERENCES mod_tr_work_orders(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS mod_tr_work_order_events (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    work_order_id INT UNSIGNED NOT NULL,
    event_type VARCHAR(50) NOT NULL DEFAULT 'note',
    title VARCHAR(180) NOT NULL,
    description TEXT NULL,
    is_public TINYINT(1) NOT NULL DEFAULT 0,
    event_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    created_by_user_id INT UNSIGNED NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    KEY idx_mod_tr_events_order (work_order_id),
    KEY idx_mod_tr_events_public (is_public),
    CONSTRAINT fk_mod_tr_events_order FOREIGN KEY (work_order_id) REFERENCES mod_tr_work_orders(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mod_tr_parts_used (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    work_order_id INT UNSIGNED NOT NULL,
    part_name VARCHAR(180) NOT NULL,
    erp_product_id INT UNSIGNED NULL,
    erp_product_sku VARCHAR(120) NULL,
    erp_supplier_id INT UNSIGNED NULL,
    erp_purchase_order_id INT UNSIGNED NULL,
    erp_purchase_order_line_id INT UNSIGNED NULL,
    quantity DECIMAL(10,2) NOT NULL DEFAULT 1.00,
    unit_cost DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    unit_price DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    supplier_id INT UNSIGNED NULL,
    supplier_name VARCHAR(180) NULL,
    supplier_reference VARCHAR(120) NULL,
    supply_status VARCHAR(40) NOT NULL DEFAULT 'stock',
    expected_at DATETIME NULL,
    ordered_at DATETIME NULL,
    received_at DATETIME NULL,
    installed_at DATETIME NULL,
    supply_notes TEXT NULL,
    is_public TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    KEY idx_mod_tr_parts_order (work_order_id),
    CONSTRAINT fk_mod_tr_parts_order FOREIGN KEY (work_order_id) REFERENCES mod_tr_work_orders(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mod_tr_suppliers (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(180) NOT NULL,
    email VARCHAR(190) NULL,
    phone VARCHAR(80) NULL,
    contact_name VARCHAR(180) NULL,
    notes TEXT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_mod_tr_suppliers_active (is_active),
    KEY idx_mod_tr_suppliers_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mod_tr_supplier_orders (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    supplier_id INT UNSIGNED NULL,
    supplier_name VARCHAR(180) NOT NULL,
    public_code VARCHAR(32) NOT NULL,
    status VARCHAR(40) NOT NULL DEFAULT 'draft',
    notes TEXT NULL,
    total_cost DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    created_by_user_id INT UNSIGNED NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    sent_at DATETIME NULL,
    received_at DATETIME NULL,
    UNIQUE KEY uq_mod_tr_supplier_orders_code (public_code),
    KEY idx_mod_tr_supplier_orders_supplier (supplier_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mod_tr_supplier_order_items (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    supplier_order_id INT UNSIGNED NOT NULL,
    work_order_id INT UNSIGNED NOT NULL,
    part_id INT UNSIGNED NOT NULL,
    part_name VARCHAR(180) NOT NULL,
    quantity DECIMAL(10,2) NOT NULL DEFAULT 1.00,
    unit_cost DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    supplier_reference VARCHAR(120) NULL,
    expected_at DATETIME NULL,
    supply_status VARCHAR(40) NOT NULL DEFAULT 'to_order',
    line_total DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    KEY idx_mod_tr_supplier_order_items_order (supplier_order_id),
    KEY idx_mod_tr_supplier_order_items_part (part_id),
    CONSTRAINT fk_mod_tr_supplier_order_items_order FOREIGN KEY (supplier_order_id) REFERENCES mod_tr_supplier_orders(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mod_tr_labor_entries (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    work_order_id INT UNSIGNED NOT NULL,
    concept VARCHAR(180) NOT NULL,
    minutes INT UNSIGNED NOT NULL DEFAULT 0,
    hourly_rate DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    is_public TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    KEY idx_mod_tr_labor_order (work_order_id),
    CONSTRAINT fk_mod_tr_labor_order FOREIGN KEY (work_order_id) REFERENCES mod_tr_work_orders(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mod_tr_estimates (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    work_order_id INT UNSIGNED NOT NULL,
    crm_budget_id INT UNSIGNED NULL,
    status VARCHAR(40) NOT NULL DEFAULT 'draft',
    notes TEXT NULL,
    total_parts DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    total_labor DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    total_tax DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    total_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    approved_at DATETIME NULL,
    approved_by_client_id INT UNSIGNED NULL,
    approval_note VARCHAR(255) NULL,
    approval_ip VARCHAR(64) NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_mod_tr_estimate_order (work_order_id),
    CONSTRAINT fk_mod_tr_estimate_order FOREIGN KEY (work_order_id) REFERENCES mod_tr_work_orders(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mod_tr_work_order_media (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    work_order_id INT UNSIGNED NOT NULL,
    media_id INT UNSIGNED NOT NULL,
    uploaded_by_user_id INT UNSIGNED NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_mod_tr_order_media (work_order_id, media_id),
    KEY idx_mod_tr_order_media_order (work_order_id),
    KEY idx_mod_tr_order_media_media (media_id),
    CONSTRAINT fk_mod_tr_order_media_order FOREIGN KEY (work_order_id) REFERENCES mod_tr_work_orders(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mod_tr_settings (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    settings_json LONGTEXT NOT NULL,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
