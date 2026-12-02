-- Estados observados en el preflight de Iberlux: se mantienen como claves
-- operativas, no como textos libres durante la importación.
INSERT OR IGNORE INTO mod_energia_estados (clave, nombre, color, orden, activo) VALUES
  ('no_firmado', 'No firmado', '#64748b', 32, 1),
  ('pendiente_firma', 'Pendiente de firma', '#38bdf8', 33, 1),
  ('contratado', 'Contratado', '#22c55e', 38, 1),
  ('contratado_cae', 'Contratado CAE', '#14b8a6', 39, 1),
  ('puente', 'Puente', '#94a3b8', 42, 1),
  ('pendiente_preevaluacion', 'Pendiente de preevaluación', '#f59e0b', 43, 1),
  ('viable', 'Viable', '#10b981', 44, 1),
  ('no_viable', 'No viable', '#ef4444', 48, 1),
  ('cortado', 'Cortado', '#dc2626', 70, 1),
  ('titular_incorrecto', 'Titular incorrecto', '#f43f5e', 71, 1),
  ('pendiente_verificacion', 'Pendiente de verificación', '#0ea5e9', 72, 1),
  ('pendiente_sms', 'Pendiente SMS', '#8b5cf6', 73, 1);
