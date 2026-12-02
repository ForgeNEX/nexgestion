ALTER TABLE mod_water_sessions ADD COLUMN IF NOT EXISTS teacher_user_id INT NULL AFTER group_id;
CREATE INDEX idx_water_session_teacher ON mod_water_sessions (teacher_user_id, starts_at);
UPDATE mod_water_sessions s
INNER JOIN mod_water_groups g ON g.id = s.group_id
SET s.teacher_user_id = g.teacher_user_id
WHERE s.teacher_user_id IS NULL;
