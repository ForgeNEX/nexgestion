-- Diferencia las invitaciones comerciales directas de las invitaciones de partners.
ALTER TABLE tenant_invitations
    ADD COLUMN IF NOT EXISTS invitation_kind VARCHAR(40) NOT NULL DEFAULT 'partner' AFTER partner_id;

CREATE INDEX idx_tenant_invitations_kind_status_expires
    ON tenant_invitations (invitation_kind, status, expires_at);
