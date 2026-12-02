ALTER TABLE mod_swim_sessions ADD COLUMN IF NOT EXISTS teacher_user_id INT NULL AFTER group_id;
CREATE INDEX idx_swim_session_teacher ON mod_swim_sessions (teacher_user_id, starts_at);
UPDATE mod_swim_sessions s
INNER JOIN mod_swim_groups g ON g.id = s.group_id
SET s.teacher_user_id = g.teacher_user_id
WHERE s.teacher_user_id IS NULL;
