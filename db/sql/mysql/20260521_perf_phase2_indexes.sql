-- Phase 2 SQL performance indexes (MySQL/MariaDB)
-- Objective: speed up hot paths in dashboard/list views (prospectos, tareas, notas, campana).
-- Safe to run multiple times on engines that support IF NOT EXISTS in ADD INDEX.

-- Notifications: bell dropdown + unread counters ordered by recency.
ALTER TABLE notifications
    ADD INDEX IF NOT EXISTS idx_notif_user_read_created_id (user_id, is_read, created_at, id);

-- CRM interactions: follow-up windows and ticket-source summaries in prospect dashboard.
ALTER TABLE crm_interactions
    ADD INDEX IF NOT EXISTS idx_crm_interactions_prospect_next_step (prospect_id, next_step_at),
    ADD INDEX IF NOT EXISTS idx_crm_interactions_source_prospect_created (source, prospect_id, created_at);

-- Tasks: open/overdue and due-date ordering in prospect/task views.
ALTER TABLE tasks
    ADD INDEX IF NOT EXISTS idx_tasks_prospect_due_id (prospect_id, due_at, id),
    ADD INDEX IF NOT EXISTS idx_tasks_client_due_id (client_id, due_at, id),
    ADD INDEX IF NOT EXISTS idx_tasks_status_due_id (status, due_at, id);

-- Notes: manual/automatic filters and entity-bound recency lists.
ALTER TABLE core_notes
    ADD INDEX IF NOT EXISTS idx_core_notes_source_created_id (source_type, created_at, id),
    ADD INDEX IF NOT EXISTS idx_core_notes_client_created_id (client_id, created_at, id),
    ADD INDEX IF NOT EXISTS idx_core_notes_prospect_created_id (prospect_id, created_at, id),
    ADD INDEX IF NOT EXISTS idx_core_notes_task_created_id (task_id, created_at, id);

-- Note assignees: filter by assignee in notes hub.
ALTER TABLE core_note_assignments
    ADD INDEX IF NOT EXISTS idx_core_note_assignments_user_note (user_id, note_id);

-- Thread recency in task detail.
ALTER TABLE task_thread_messages
    ADD INDEX IF NOT EXISTS idx_task_thread_task_created_id (task_id, created_at, id);
