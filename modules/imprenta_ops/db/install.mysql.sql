CREATE TABLE IF NOT EXISTS mod_print_jobs (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    client_id INT UNSIGNED NULL,
    prospect_id INT UNSIGNED NULL,
    proposal_id INT UNSIGNED NULL,
    title VARCHAR(190) NOT NULL,
    job_type VARCHAR(80) NOT NULL DEFAULT 'general',
    status VARCHAR(40) NOT NULL DEFAULT 'draft',
    quantity INT NOT NULL DEFAULT 0,
    technical_notes TEXT NULL,
    cost_snapshot_json LONGTEXT NULL,
    created_by_user_id INT UNSIGNED NULL,
    created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_mod_print_jobs_status (status),
    KEY idx_mod_print_jobs_client (client_id),
    KEY idx_mod_print_jobs_prospect (prospect_id),
    KEY idx_mod_print_jobs_proposal (proposal_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS mod_print_job_components (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    job_id INT UNSIGNED NOT NULL,
    name VARCHAR(190) NOT NULL,
    component_type VARCHAR(80) NOT NULL DEFAULT 'print_piece',
    width_mm DECIMAL(10,2) NULL,
    height_mm DECIMAL(10,2) NULL,
    pages INT NOT NULL DEFAULT 1,
    colors_spec VARCHAR(40) NULL,
    material_id INT UNSIGNED NULL,
    machine_id INT UNSIGNED NULL,
    quantity INT NOT NULL DEFAULT 0,
    setup_json LONGTEXT NULL,
    created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_mod_print_job_components_job (job_id),
    CONSTRAINT fk_mod_print_job_components_job FOREIGN KEY (job_id) REFERENCES mod_print_jobs (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS mod_print_work_orders (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    job_id INT UNSIGNED NOT NULL,
    order_number VARCHAR(60) NOT NULL,
    status VARCHAR(40) NOT NULL DEFAULT 'draft',
    planned_start_at DATETIME NULL,
    planned_end_at DATETIME NULL,
    actual_start_at DATETIME NULL,
    actual_end_at DATETIME NULL,
    production_notes TEXT NULL,
    actuals_json LONGTEXT NULL,
    created_by_user_id INT UNSIGNED NULL,
    created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_mod_print_work_orders_number (order_number),
    KEY idx_mod_print_work_orders_job (job_id),
    KEY idx_mod_print_work_orders_status (status),
    CONSTRAINT fk_mod_print_work_orders_job FOREIGN KEY (job_id) REFERENCES mod_print_jobs (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS mod_print_machines (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name VARCHAR(190) NOT NULL,
    machine_type VARCHAR(80) NOT NULL DEFAULT 'digital_sheet',
    status VARCHAR(40) NOT NULL DEFAULT 'active',
    max_width_mm DECIMAL(10,2) NULL,
    max_height_mm DECIMAL(10,2) NULL,
    cost_hour DECIMAL(10,4) NOT NULL DEFAULT 0,
    setup_cost DECIMAL(10,4) NOT NULL DEFAULT 0,
    speed_units_hour DECIMAL(10,2) NOT NULL DEFAULT 0,
    maintenance_counter_threshold INT NOT NULL DEFAULT 0,
    total_counter INT NOT NULL DEFAULT 0,
    meta_json LONGTEXT NULL,
    created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_mod_print_machines_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS mod_print_materials (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name VARCHAR(190) NOT NULL,
    material_type VARCHAR(80) NOT NULL DEFAULT 'paper',
    sku VARCHAR(80) NULL,
    unit_code VARCHAR(20) NOT NULL DEFAULT 'sheet',
    stock_qty DECIMAL(12,3) NOT NULL DEFAULT 0,
    min_stock_qty DECIMAL(12,3) NOT NULL DEFAULT 0,
    cost_unit DECIMAL(12,4) NOT NULL DEFAULT 0,
    width_mm DECIMAL(10,2) NULL,
    height_mm DECIMAL(10,2) NULL,
    gsm DECIMAL(10,2) NULL,
    meta_json LONGTEXT NULL,
    created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_mod_print_materials_type (material_type),
    KEY idx_mod_print_materials_stock (stock_qty, min_stock_qty)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS mod_print_operations (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name VARCHAR(190) NOT NULL,
    phase VARCHAR(80) NOT NULL DEFAULT 'postpress',
    pricing_mode VARCHAR(40) NOT NULL DEFAULT 'manual',
    unit_code VARCHAR(20) NOT NULL DEFAULT 'unit',
    cost_unit DECIMAL(12,4) NOT NULL DEFAULT 0,
    setup_cost DECIMAL(12,4) NOT NULL DEFAULT 0,
    min_cost DECIMAL(12,4) NOT NULL DEFAULT 0,
    meta_json LONGTEXT NULL,
    created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS mod_print_inks (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name VARCHAR(190) NOT NULL,
    color_hex VARCHAR(20) NULL,
    stock_qty DECIMAL(12,3) NOT NULL DEFAULT 0,
    min_stock_qty DECIMAL(12,3) NOT NULL DEFAULT 0,
    cost_unit DECIMAL(12,4) NOT NULL DEFAULT 0,
    unit_code VARCHAR(20) NOT NULL DEFAULT 'ml',
    meta_json LONGTEXT NULL,
    created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_mod_print_inks_stock (stock_qty, min_stock_qty)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS mod_print_machine_inks (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    machine_id INT UNSIGNED NOT NULL,
    ink_id INT UNSIGNED NOT NULL,
    consumption_rate DECIMAL(12,6) NOT NULL DEFAULT 0,
    created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_mod_print_machine_inks_machine (machine_id),
    KEY idx_mod_print_machine_inks_ink (ink_id),
    CONSTRAINT fk_mod_print_machine_inks_machine FOREIGN KEY (machine_id) REFERENCES mod_print_machines (id) ON DELETE CASCADE,
    CONSTRAINT fk_mod_print_machine_inks_ink FOREIGN KEY (ink_id) REFERENCES mod_print_inks (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS mod_print_consumables (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name VARCHAR(190) NOT NULL,
    consumable_type VARCHAR(80) NOT NULL DEFAULT 'head',
    cost DECIMAL(12,4) NOT NULL DEFAULT 0,
    meta_json LONGTEXT NULL,
    created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS mod_print_machine_consumables (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    machine_id INT UNSIGNED NOT NULL,
    consumable_id INT UNSIGNED NOT NULL,
    expected_lifespan INT NOT NULL DEFAULT 0,
    current_usage INT NOT NULL DEFAULT 0,
    created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_mod_print_machine_consumables_machine (machine_id),
    KEY idx_mod_print_machine_consumables_consumable (consumable_id),
    CONSTRAINT fk_mod_print_machine_consumables_machine FOREIGN KEY (machine_id) REFERENCES mod_print_machines (id) ON DELETE CASCADE,
    CONSTRAINT fk_mod_print_machine_consumables_consumable FOREIGN KEY (consumable_id) REFERENCES mod_print_consumables (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
