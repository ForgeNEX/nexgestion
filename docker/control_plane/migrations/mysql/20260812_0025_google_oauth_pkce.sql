ALTER TABLE google_login_states
    ADD COLUMN IF NOT EXISTS code_verifier VARCHAR(255) NOT NULL DEFAULT '' AFTER state_token;

ALTER TABLE google_control_login_states
    ADD COLUMN IF NOT EXISTS code_verifier VARCHAR(255) NOT NULL DEFAULT '' AFTER state_token;
