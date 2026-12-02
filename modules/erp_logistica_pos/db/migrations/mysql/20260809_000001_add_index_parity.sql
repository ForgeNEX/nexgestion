CREATE INDEX idx_erp_pos_cash_open
    ON erp_pos_cash_sessions (warehouse_id, opened_by_user_id, status);
CREATE INDEX idx_erp_pos_payment_session
    ON erp_pos_payments (cash_session_id);
