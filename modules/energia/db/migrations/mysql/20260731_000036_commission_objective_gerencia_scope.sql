ALTER TABLE mod_energia_comisiones_objetivos
  ADD COLUMN gerencia_id INT NULL AFTER contratos_hasta,
  ADD INDEX idx_mod_energia_com_obj_gerencia (gerencia_id),
  ADD CONSTRAINT fk_mod_energia_com_obj_gerencia FOREIGN KEY (gerencia_id) REFERENCES mod_energia_gerencias(id) ON DELETE SET NULL;
