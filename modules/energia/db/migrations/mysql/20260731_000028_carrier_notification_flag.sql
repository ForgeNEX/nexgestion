ALTER TABLE mod_energia_comercializadoras
  ADD COLUMN notificacion_email_activa TINYINT(1) NOT NULL DEFAULT 0 AFTER email_requerido_contratos;
