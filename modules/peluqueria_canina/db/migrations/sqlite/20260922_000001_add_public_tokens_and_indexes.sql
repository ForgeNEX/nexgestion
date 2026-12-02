-- Converge instalaciones anteriores a la URL pública por mascota y a los
-- índices de las pantallas operativas. El runner ignora con seguridad la
-- columna ya existente al actualizar una instalación nueva.
ALTER TABLE peluqueria_canina_perros ADD COLUMN public_token TEXT NULL;

CREATE INDEX IF NOT EXISTS idx_pc_perros_cliente
    ON peluqueria_canina_perros(cliente_id);
CREATE INDEX IF NOT EXISTS idx_pc_perros_shop
    ON peluqueria_canina_perros(en_peluqueria, estado);
CREATE UNIQUE INDEX IF NOT EXISTS uk_pc_perros_public_token
    ON peluqueria_canina_perros(public_token);
CREATE INDEX IF NOT EXISTS idx_pc_productos_activo
    ON peluqueria_canina_productos(activo);
