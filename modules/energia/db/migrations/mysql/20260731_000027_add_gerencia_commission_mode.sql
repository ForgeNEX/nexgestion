-- Conserva el modo de comisión propio de la gerencia Iberlux, separado del tipo de pago.
ALTER TABLE mod_energia_gerencias ADD COLUMN modo_comision VARCHAR(50) NULL AFTER tipo_pago;
