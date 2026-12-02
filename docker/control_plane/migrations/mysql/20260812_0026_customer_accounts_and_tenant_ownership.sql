CREATE TABLE IF NOT EXISTS control_plane_user_roles (
    user_id BIGINT UNSIGNED NOT NULL,
    role VARCHAR(40) NOT NULL,
    granted_by_user_id BIGINT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id, role),
    KEY idx_control_plane_user_roles_role (role),
    CONSTRAINT fk_control_plane_user_roles_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_control_plane_user_roles_granted_by FOREIGN KEY (granted_by_user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS control_plane_customer_profiles (
    user_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
    display_name VARCHAR(190) NOT NULL,
    phone VARCHAR(60) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_control_plane_customer_profiles_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE tenant_requests ADD COLUMN IF NOT EXISTS requester_user_id BIGINT UNSIGNED NULL AFTER partner_id;
ALTER TABLE tenant_requests ADD COLUMN IF NOT EXISTS requested_trial_hours SMALLINT UNSIGNED NULL AFTER trial_purge_at;
CREATE INDEX idx_tenant_requests_requester ON tenant_requests (requester_user_id, created_at);

CREATE TABLE IF NOT EXISTS tenant_account_memberships (
    tenant_id BIGINT UNSIGNED NOT NULL,
    user_id BIGINT UNSIGNED NOT NULL,
    membership_role VARCHAR(30) NOT NULL DEFAULT 'owner',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (tenant_id, user_id),
    KEY idx_tenant_account_memberships_user (user_id, tenant_id),
    CONSTRAINT fk_tenant_account_memberships_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
    CONSTRAINT fk_tenant_account_memberships_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO control_plane_user_roles (user_id, role)
SELECT id, role FROM users WHERE role IN ('superadmin', 'admin_global', 'partner');
