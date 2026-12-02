ALTER TABLE mod_energia_liquidaciones ADD COLUMN total_venta_propia_gerente NUMERIC NOT NULL DEFAULT 0;
ALTER TABLE mod_energia_liquidaciones ADD COLUMN total_equipo_gerente NUMERIC NOT NULL DEFAULT 0;

ALTER TABLE mod_energia_liquidacion_items ADD COLUMN gerente_scope TEXT NOT NULL DEFAULT 'sin_gerente';
ALTER TABLE mod_energia_liquidacion_items ADD COLUMN importe_gerente_venta_propia NUMERIC NOT NULL DEFAULT 0;
ALTER TABLE mod_energia_liquidacion_items ADD COLUMN importe_gerente_equipo NUMERIC NOT NULL DEFAULT 0;

UPDATE mod_energia_liquidacion_items
SET gerente_scope = CASE
        WHEN manager_user_id IS NULL THEN 'sin_gerente'
        WHEN owner_user_id IS NOT NULL AND owner_user_id = manager_user_id THEN 'venta_propia'
        ELSE 'equipo'
    END,
    importe_gerente_venta_propia = CASE
        WHEN manager_user_id IS NOT NULL AND owner_user_id IS NOT NULL AND owner_user_id = manager_user_id THEN importe_gerente
        ELSE 0
    END,
    importe_gerente_equipo = CASE
        WHEN manager_user_id IS NOT NULL AND (owner_user_id IS NULL OR owner_user_id <> manager_user_id) THEN importe_gerente
        ELSE 0
    END;

UPDATE mod_energia_liquidaciones
SET total_venta_propia_gerente = COALESCE((
        SELECT SUM(importe_gerente_venta_propia)
        FROM mod_energia_liquidacion_items i
        WHERE i.liquidacion_id = mod_energia_liquidaciones.id
    ), 0),
    total_equipo_gerente = COALESCE((
        SELECT SUM(importe_gerente_equipo)
        FROM mod_energia_liquidacion_items i
        WHERE i.liquidacion_id = mod_energia_liquidaciones.id
    ), 0);
