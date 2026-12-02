CREATE TABLE IF NOT EXISTS mod_tr_work_order_findings (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    work_order_id INTEGER NOT NULL,
    component_key TEXT NOT NULL,
    severity TEXT NOT NULL DEFAULT 'medium',
    status TEXT NOT NULL DEFAULT 'open',
    title TEXT NOT NULL,
    description TEXT,
    created_by_user_id INTEGER,
    resolved_by_user_id INTEGER,
    resolved_at DATETIME,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (work_order_id) REFERENCES mod_tr_work_orders(id) ON DELETE CASCADE
);

CREATE INDEX IF NOT EXISTS idx_mod_tr_findings_order_component
    ON mod_tr_work_order_findings(work_order_id, component_key);

CREATE INDEX IF NOT EXISTS idx_mod_tr_findings_order_status
    ON mod_tr_work_order_findings(work_order_id, status);
