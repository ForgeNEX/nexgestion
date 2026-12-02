ALTER TABLE users
    ADD COLUMN IF NOT EXISTS department VARCHAR(120) NULL AFTER address,
    ADD COLUMN IF NOT EXISTS sex VARCHAR(20) NULL AFTER department,
    ADD KEY IF NOT EXISTS idx_users_department (department);
