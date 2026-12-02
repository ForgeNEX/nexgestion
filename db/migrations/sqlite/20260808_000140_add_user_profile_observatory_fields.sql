ALTER TABLE users ADD COLUMN department TEXT NULL;
ALTER TABLE users ADD COLUMN sex TEXT NULL;

CREATE INDEX IF NOT EXISTS idx_users_department
    ON users (department);
