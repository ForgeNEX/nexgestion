ALTER TABLE active_sessions
    ADD COLUMN client_type VARCHAR(20) NULL AFTER user_agent,
    ADD KEY idx_active_sessions_client_type (client_type);
