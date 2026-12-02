-- Invitaciones por correo a la ficha de inscripción (Matrículas › Invitar por correo).
-- El token solo viaja en el correo; aquí se guarda su SHA-256. La tabla también se crea en caliente si falta.

CREATE TABLE IF NOT EXISTS mod_swim_invitations (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    email TEXT NOT NULL,
    invitee_name TEXT NULL,
    period_id INTEGER NOT NULL,
    token_hash TEXT NOT NULL UNIQUE,
    status TEXT NOT NULL DEFAULT 'enviada',
    expires_at TEXT NOT NULL,
    sent_by_user_id INTEGER NULL,
    student_id INTEGER NULL,
    used_at TEXT NULL,
    created_at TEXT NOT NULL,
    updated_at TEXT NOT NULL
);
CREATE INDEX IF NOT EXISTS idx_swim_invitations_created ON mod_swim_invitations (created_at);
