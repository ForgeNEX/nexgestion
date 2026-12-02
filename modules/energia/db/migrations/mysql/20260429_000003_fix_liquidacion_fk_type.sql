SET @schema_name := DATABASE();

SET @has_items := (
    SELECT COUNT(*)
    FROM information_schema.TABLES
    WHERE TABLE_SCHEMA = @schema_name
      AND TABLE_NAME = 'mod_energia_liquidacion_items'
);

SET @has_fk := (
    SELECT COUNT(*)
    FROM information_schema.TABLE_CONSTRAINTS
    WHERE TABLE_SCHEMA = @schema_name
      AND TABLE_NAME = 'mod_energia_liquidacion_items'
      AND CONSTRAINT_TYPE = 'FOREIGN KEY'
      AND CONSTRAINT_NAME = 'fk_mod_energia_liq_items_liq'
);

SET @sql := IF(@has_items > 0 AND @has_fk > 0,
    'ALTER TABLE mod_energia_liquidacion_items DROP FOREIGN KEY fk_mod_energia_liq_items_liq',
    'SELECT 1'
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @sql := IF(@has_items > 0,
    'ALTER TABLE mod_energia_liquidacion_items MODIFY liquidacion_id INT NOT NULL',
    'SELECT 1'
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @has_liq := (
    SELECT COUNT(*)
    FROM information_schema.TABLES
    WHERE TABLE_SCHEMA = @schema_name
      AND TABLE_NAME = 'mod_energia_liquidaciones'
);

SET @has_fk_after := (
    SELECT COUNT(*)
    FROM information_schema.TABLE_CONSTRAINTS
    WHERE TABLE_SCHEMA = @schema_name
      AND TABLE_NAME = 'mod_energia_liquidacion_items'
      AND CONSTRAINT_TYPE = 'FOREIGN KEY'
      AND CONSTRAINT_NAME = 'fk_mod_energia_liq_items_liq'
);

SET @sql := IF(@has_items > 0 AND @has_liq > 0 AND @has_fk_after = 0,
    'ALTER TABLE mod_energia_liquidacion_items ADD CONSTRAINT fk_mod_energia_liq_items_liq FOREIGN KEY (liquidacion_id) REFERENCES mod_energia_liquidaciones(id) ON DELETE CASCADE',
    'SELECT 1'
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
