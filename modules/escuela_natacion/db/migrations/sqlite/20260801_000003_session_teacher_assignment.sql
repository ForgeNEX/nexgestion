ALTER TABLE mod_swim_sessions ADD COLUMN teacher_user_id INTEGER NULL;
CREATE INDEX IF NOT EXISTS idx_swim_session_teacher ON mod_swim_sessions (teacher_user_id, starts_at);
UPDATE mod_swim_sessions
SET teacher_user_id = (SELECT teacher_user_id FROM mod_swim_groups g WHERE g.id = mod_swim_sessions.group_id)
WHERE teacher_user_id IS NULL;
