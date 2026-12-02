CREATE TABLE IF NOT EXISTS core_trigger_runs (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    execution_id VARCHAR(64) NOT NULL,
    event_name VARCHAR(120) NOT NULL,
    trigger_id INT NULL,
    action_name VARCHAR(80) NULL,
    status VARCHAR(32) NOT NULL DEFAULT 'executed',
    message VARCHAR(500) NULL,
    depth INT NOT NULL DEFAULT 0,
    context_json JSON NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_trigger_runs_execution (execution_id),
    INDEX idx_trigger_runs_event_created (event_name, created_at),
    INDEX idx_trigger_runs_status_created (status, created_at)
);
