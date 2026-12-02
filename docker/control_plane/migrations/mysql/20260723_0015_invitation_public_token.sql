-- Permite copiar el enlace público de invitaciones sin depender del email.
ALTER TABLE tenant_invitations
    ADD COLUMN IF NOT EXISTS public_token VARCHAR(190) NULL AFTER token_hash;
