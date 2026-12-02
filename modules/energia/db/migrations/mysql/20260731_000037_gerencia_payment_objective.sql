ALTER TABLE mod_energia_gerencias
  MODIFY COLUMN tipo_pago ENUM('fijo','variable','mixto','por_objetivo') NOT NULL DEFAULT 'fijo';
