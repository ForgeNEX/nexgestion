-- SQLite no restringe el valor de la columna estado; la transición queda cubierta por mod_energia_estados.
INSERT OR IGNORE INTO mod_energia_estados (clave, nombre, color, orden, activo) VALUES
  ('pendiente_comprobacion', 'Pendiente comprobación', '#f59e0b', 25, 1),
  ('scoring', 'Scoring', '#a855f7', 35, 1),
  ('incidencia', 'Incidencia', '#ef4444', 45, 1),
  ('en_tramite', 'En trámite', '#f59e0b', 55, 1),
  ('pendiente_documentacion', 'Pendiente documentación', '#0ea5e9', 65, 1),
  ('baja_anticipada', 'Baja anticipada', '#f97316', 75, 1);
