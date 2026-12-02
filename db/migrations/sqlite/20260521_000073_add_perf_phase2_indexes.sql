-- Performance indexes phase 2 (SQLite)
-- Applied once by migration runner.

CREATE INDEX IF NOT EXISTS idx_notif_user_read_created_id
    ON notifications (user_id, is_read, created_at, id);

CREATE INDEX IF NOT EXISTS idx_crm_interactions_prospect_next_step
    ON crm_interactions (prospect_id, next_step_at);

CREATE INDEX IF NOT EXISTS idx_crm_interactions_source_prospect_created
    ON crm_interactions (source, prospect_id, created_at);

CREATE INDEX IF NOT EXISTS idx_tasks_prospect_due_id
    ON tasks (prospect_id, due_at, id);

CREATE INDEX IF NOT EXISTS idx_tasks_client_due_id
    ON tasks (client_id, due_at, id);

CREATE INDEX IF NOT EXISTS idx_tasks_status_due_id
    ON tasks (status, due_at, id);

CREATE INDEX IF NOT EXISTS idx_core_notes_source_created_id
    ON core_notes (source_type, created_at, id);

CREATE INDEX IF NOT EXISTS idx_core_notes_client_created_id
    ON core_notes (client_id, created_at, id);

CREATE INDEX IF NOT EXISTS idx_core_notes_prospect_created_id
    ON core_notes (prospect_id, created_at, id);

CREATE INDEX IF NOT EXISTS idx_core_notes_task_created_id
    ON core_notes (task_id, created_at, id);

CREATE INDEX IF NOT EXISTS idx_core_note_assignments_user_note
    ON core_note_assignments (user_id, note_id);

CREATE INDEX IF NOT EXISTS idx_task_thread_task_created_id
    ON task_thread_messages (task_id, created_at, id);
