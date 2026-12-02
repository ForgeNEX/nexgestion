ALTER TABLE mod_energia_liquidaciones
  ADD COLUMN total_directores DECIMAL(14,2) NOT NULL DEFAULT 0 AFTER total_gerencias,
  ADD COLUMN total_gerentes DECIMAL(14,2) NOT NULL DEFAULT 0 AFTER total_directores,
  ADD COLUMN total_recuperaciones DECIMAL(14,2) NOT NULL DEFAULT 0 AFTER total_comerciales;

ALTER TABLE mod_energia_liquidacion_items
  ADD COLUMN director_user_id INT NULL AFTER gerencia_id,
  ADD COLUMN manager_user_id INT NULL AFTER director_user_id,
  ADD COLUMN tipo_linea ENUM('comision','recuperacion') NOT NULL DEFAULT 'comision' AFTER owner_user_id,
  ADD COLUMN motivo_ajuste VARCHAR(255) NULL AFTER tipo_linea,
  ADD COLUMN importe_director DECIMAL(12,2) NOT NULL DEFAULT 0 AFTER importe_gerencia,
  ADD COLUMN importe_gerente DECIMAL(12,2) NOT NULL DEFAULT 0 AFTER importe_director,
  ADD KEY idx_mod_energia_liq_items_tipo (tipo_linea);
