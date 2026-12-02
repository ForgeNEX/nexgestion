CREATE TABLE IF NOT EXISTS mod_print_consumables (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name VARCHAR(190) NOT NULL,
    consumable_type VARCHAR(80) NOT NULL DEFAULT 'head', /* head, fuser, drum, belt, etc */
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
    expected_lifespan INT NOT NULL DEFAULT 0, /* e.g. 50000 impressions */
    current_usage INT NOT NULL DEFAULT 0,
    created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_mod_print_machine_consumables_machine (machine_id),
    KEY idx_mod_print_machine_consumables_consumable (consumable_id),
    CONSTRAINT fk_mod_print_machine_consumables_machine FOREIGN KEY (machine_id) REFERENCES mod_print_machines (id) ON DELETE CASCADE,
    CONSTRAINT fk_mod_print_machine_consumables_consumable FOREIGN KEY (consumable_id) REFERENCES mod_print_consumables (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
