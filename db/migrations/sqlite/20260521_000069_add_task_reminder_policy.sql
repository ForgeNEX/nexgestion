ALTER TABLE tasks ADD COLUMN reminder_policy TEXT NOT NULL DEFAULT 'inherit';
ALTER TABLE tasks ADD COLUMN reminder_windows TEXT NULL;
ALTER TABLE tasks ADD COLUMN reminder_targets TEXT NULL;

CREATE INDEX IF NOT EXISTS idx_tasks_reminder_policy_due_at ON tasks(reminder_policy, due_at);
