-- Invitaciones por correo a la ficha de inscripción (Matrículas › Invitar por correo).
-- El token solo viaja en el correo; aquí se guarda su SHA-256. La tabla también se crea en caliente si falta.

CREATE TABLE IF NOT EXISTS mod_swim_invitations (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    email VARCHAR(190) NOT NULL,
    invitee_name VARCHAR(160) NULL,
    period_id INT UNSIGNED NOT NULL,
    token_hash CHAR(64) NOT NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'enviada',
    expires_at DATETIME NOT NULL,
    sent_by_user_id INT NULL,
    student_id INT UNSIGNED NULL,
    used_at DATETIME NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_swim_invitations_token (token_hash),
    INDEX idx_swim_invitations_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
