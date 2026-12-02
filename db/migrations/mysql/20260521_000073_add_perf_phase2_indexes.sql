-- Performance indexes phase 2 (MySQL/MariaDB)
-- Applied once by migration runner.

SET @sql = IF (
    EXISTS (
        SELECT 1 FROM information_schema.statistics
        WHERE table_schema = DATABASE()
          AND table_name = 'notifications'
          AND index_name = 'idx_notif_user_read_created_id'
    ),
    'SELECT 1',
    'CREATE INDEX idx_notif_user_read_created_id ON notifications (user_id, is_read, created_at, id)'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = IF (
    EXISTS (
        SELECT 1 FROM information_schema.statistics
        WHERE table_schema = DATABASE()
          AND table_name = 'crm_interactions'
          AND index_name = 'idx_crm_interactions_prospect_next_step'
    ),
    'SELECT 1',
    'CREATE INDEX idx_crm_interactions_prospect_next_step ON crm_interactions (prospect_id, next_step_at)'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = IF (
    EXISTS (
        SELECT 1 FROM information_schema.statistics
        WHERE table_schema = DATABASE()
          AND table_name = 'crm_interactions'
          AND index_name = 'idx_crm_interactions_source_prospect_created'
    ),
    'SELECT 1',
    'CREATE INDEX idx_crm_interactions_source_prospect_created ON crm_interactions (source, prospect_id, created_at)'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = IF (
    EXISTS (
        SELECT 1 FROM information_schema.statistics
        WHERE table_schema = DATABASE()
          AND table_name = 'tasks'
          AND index_name = 'idx_tasks_prospect_due_id'
    ),
    'SELECT 1',
    'CREATE INDEX idx_tasks_prospect_due_id ON tasks (prospect_id, due_at, id)'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = IF (
    EXISTS (
        SELECT 1 FROM information_schema.statistics
        WHERE table_schema = DATABASE()
          AND table_name = 'tasks'
          AND index_name = 'idx_tasks_client_due_id'
    ),
    'SELECT 1',
    'CREATE INDEX idx_tasks_client_due_id ON tasks (client_id, due_at, id)'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = IF (
    EXISTS (
        SELECT 1 FROM information_schema.statistics
        WHERE table_schema = DATABASE()
          AND table_name = 'tasks'
          AND index_name = 'idx_tasks_status_due_id'
    ),
    'SELECT 1',
    'CREATE INDEX idx_tasks_status_due_id ON tasks (status, due_at, id)'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = IF (
    EXISTS (
        SELECT 1 FROM information_schema.statistics
        WHERE table_schema = DATABASE()
          AND table_name = 'core_notes'
          AND index_name = 'idx_core_notes_source_created_id'
    ),
    'SELECT 1',
    'CREATE INDEX idx_core_notes_source_created_id ON core_notes (source_type, created_at, id)'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = IF (
    EXISTS (
        SELECT 1 FROM information_schema.statistics
        WHERE table_schema = DATABASE()
          AND table_name = 'core_notes'
          AND index_name = 'idx_core_notes_client_created_id'
    ),
    'SELECT 1',
    'CREATE INDEX idx_core_notes_client_created_id ON core_notes (client_id, created_at, id)'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = IF (
    EXISTS (
        SELECT 1 FROM information_schema.statistics
        WHERE table_schema = DATABASE()
          AND table_name = 'core_notes'
          AND index_name = 'idx_core_notes_prospect_created_id'
    ),
    'SELECT 1',
    'CREATE INDEX idx_core_notes_prospect_created_id ON core_notes (prospect_id, created_at, id)'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = IF (
    EXISTS (
        SELECT 1 FROM information_schema.statistics
        WHERE table_schema = DATABASE()
          AND table_name = 'core_notes'
          AND index_name = 'idx_core_notes_task_created_id'
    ),
    'SELECT 1',
    'CREATE INDEX idx_core_notes_task_created_id ON core_notes (task_id, created_at, id)'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = IF (
    EXISTS (
        SELECT 1 FROM information_schema.statistics
        WHERE table_schema = DATABASE()
          AND table_name = 'core_note_assignments'
          AND index_name = 'idx_core_note_assignments_user_note'
    ),
    'SELECT 1',
    'CREATE INDEX idx_core_note_assignments_user_note ON core_note_assignments (user_id, note_id)'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = IF (
    EXISTS (
        SELECT 1 FROM information_schema.statistics
        WHERE table_schema = DATABASE()
          AND table_name = 'task_thread_messages'
          AND index_name = 'idx_task_thread_task_created_id'
    ),
    'SELECT 1',
    'CREATE INDEX idx_task_thread_task_created_id ON task_thread_messages (task_id, created_at, id)'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
