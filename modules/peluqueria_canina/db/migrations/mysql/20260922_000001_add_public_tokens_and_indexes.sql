-- Converge instalaciones anteriores a la URL pública por mascota y a los
-- índices de las pantallas operativas. El runner ignora los duplicados al
-- actualizar una instalación que ya tiene este contrato.
ALTER TABLE peluqueria_canina_perros ADD COLUMN public_token VARCHAR(80) NULL;
ALTER TABLE peluqueria_canina_perros ADD INDEX idx_pc_perros_cliente (cliente_id);
ALTER TABLE peluqueria_canina_perros ADD INDEX idx_pc_perros_shop (en_peluqueria, estado);
ALTER TABLE peluqueria_canina_perros ADD UNIQUE KEY uk_pc_perros_public_token (public_token);
ALTER TABLE peluqueria_canina_productos ADD INDEX idx_pc_productos_activo (activo);
