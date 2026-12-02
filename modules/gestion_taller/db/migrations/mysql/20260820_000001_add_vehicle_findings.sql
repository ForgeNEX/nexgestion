CREATE TABLE IF NOT EXISTS mod_gt_work_order_findings (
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
    KEY idx_mod_gt_findings_order_component (work_order_id, component_key),
    KEY idx_mod_gt_findings_order_status (work_order_id, status),
    CONSTRAINT fk_mod_gt_findings_order FOREIGN KEY (work_order_id) REFERENCES mod_gt_work_orders(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
