ALTER TABLE mod_water_sessions ADD COLUMN teacher_user_id INTEGER NULL;
CREATE INDEX IF NOT EXISTS idx_water_session_teacher ON mod_water_sessions (teacher_user_id, starts_at);
UPDATE mod_water_sessions
SET teacher_user_id = (SELECT teacher_user_id FROM mod_water_groups g WHERE g.id = mod_water_sessions.group_id)
WHERE teacher_user_id IS NULL;
