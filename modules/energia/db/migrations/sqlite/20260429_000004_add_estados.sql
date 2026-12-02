CREATE TABLE IF NOT EXISTS mod_energia_estados (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  clave TEXT NOT NULL UNIQUE,
  nombre TEXT NOT NULL,
  color TEXT DEFAULT NULL,
  orden INTEGER NOT NULL DEFAULT 100,
  activo INTEGER NOT NULL DEFAULT 1
);
CREATE INDEX IF NOT EXISTS idx_mod_energia_estados_orden ON mod_energia_estados(orden);
CREATE INDEX IF NOT EXISTS idx_mod_energia_estados_activo ON mod_energia_estados(activo);

INSERT OR IGNORE INTO mod_energia_estados (clave, nombre, orden, activo) VALUES
('borrador','Borrador',10,1),
('pendiente','Pendiente',20,1),
('validacion','Validacion',30,1),
('activo','Activo',40,1),
('rechazado','Rechazado',50,1),
('cancelado','Cancelado',60,1);
