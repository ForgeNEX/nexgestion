ALTER TABLE mod_energia_liquidaciones
  ADD COLUMN total_venta_propia_gerente DECIMAL(14,2) NOT NULL DEFAULT 0 AFTER total_gerentes,
  ADD COLUMN total_equipo_gerente DECIMAL(14,2) NOT NULL DEFAULT 0 AFTER total_venta_propia_gerente;

ALTER TABLE mod_energia_liquidacion_items
  ADD COLUMN gerente_scope ENUM('sin_gerente','venta_propia','equipo') NOT NULL DEFAULT 'sin_gerente' AFTER importe_gerente,
  ADD COLUMN importe_gerente_venta_propia DECIMAL(12,2) NOT NULL DEFAULT 0 AFTER gerente_scope,
  ADD COLUMN importe_gerente_equipo DECIMAL(12,2) NOT NULL DEFAULT 0 AFTER importe_gerente_venta_propia;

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

UPDATE mod_energia_liquidaciones l
LEFT JOIN (
    SELECT liquidacion_id,
           SUM(importe_gerente_venta_propia) AS total_venta_propia_gerente,
           SUM(importe_gerente_equipo) AS total_equipo_gerente
    FROM mod_energia_liquidacion_items
    GROUP BY liquidacion_id
) x ON x.liquidacion_id = l.id
SET l.total_venta_propia_gerente = COALESCE(x.total_venta_propia_gerente, 0),
    l.total_equipo_gerente = COALESCE(x.total_equipo_gerente, 0);
