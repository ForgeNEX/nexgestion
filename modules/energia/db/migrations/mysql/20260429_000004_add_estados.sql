CREATE TABLE IF NOT EXISTS mod_energia_estados (
  id INT AUTO_INCREMENT PRIMARY KEY,
  clave VARCHAR(50) NOT NULL,
  nombre VARCHAR(120) NOT NULL,
  color VARCHAR(20) NULL,
  orden INT NOT NULL DEFAULT 100,
  activo TINYINT(1) NOT NULL DEFAULT 1,
  UNIQUE KEY uq_mod_energia_estados_clave (clave),
  INDEX idx_mod_energia_estados_orden (orden),
  INDEX idx_mod_energia_estados_activo (activo)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO mod_energia_estados (clave, nombre, orden, activo) VALUES
('borrador','Borrador',10,1),
('pendiente','Pendiente',20,1),
('validacion','Validacion',30,1),
('activo','Activo',40,1),
('rechazado','Rechazado',50,1),
('cancelado','Cancelado',60,1);
