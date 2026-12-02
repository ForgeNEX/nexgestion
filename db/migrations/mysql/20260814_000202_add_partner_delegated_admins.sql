CREATE TABLE IF NOT EXISTS partner_delegated_admins (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    control_plane_partner_id BIGINT UNSIGNED NOT NULL,
    control_plane_user_id BIGINT UNSIGNED NOT NULL,
    user_id BIGINT UNSIGNED NOT NULL,
    email VARCHAR(190) NOT NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'active',
    granted_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    revoked_at DATETIME NULL,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_partner_delegated_admins_cp_user (control_plane_user_id),
    UNIQUE KEY uq_partner_delegated_admins_user (user_id),
    KEY idx_partner_delegated_admins_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
