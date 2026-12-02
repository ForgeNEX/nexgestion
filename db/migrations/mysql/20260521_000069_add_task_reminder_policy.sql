ALTER TABLE tasks
    ADD COLUMN reminder_policy VARCHAR(20) NOT NULL DEFAULT 'inherit' AFTER due_at,
    ADD COLUMN reminder_windows VARCHAR(120) NULL AFTER reminder_policy,
    ADD COLUMN reminder_targets VARCHAR(120) NULL AFTER reminder_windows;

CREATE INDEX idx_tasks_reminder_policy_due_at ON tasks(reminder_policy, due_at);
