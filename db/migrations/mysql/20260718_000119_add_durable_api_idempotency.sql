CREATE TABLE IF NOT EXISTS api_idempotency_records (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    api_key_id INT NOT NULL,
    request_method VARCHAR(10) NOT NULL,
    request_path VARCHAR(255) NOT NULL,
    idempotency_key VARCHAR(190) NOT NULL,
    request_fingerprint CHAR(64) NOT NULL,
    client_operation_id VARCHAR(100) NULL,
    response_status SMALLINT NULL,
    response_body LONGTEXT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    finalized_at DATETIME NULL,
    UNIQUE KEY uq_api_idempotency_request (api_key_id, request_method, request_path, idempotency_key),
    KEY idx_api_idempotency_finalized (finalized_at),
    KEY idx_api_idempotency_client_operation (client_operation_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
