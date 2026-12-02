-- Iberlux gestiona Alarmas como contrato propio, no solo como tarifa.
ALTER TABLE mod_energia_contratos
  MODIFY COLUMN servicio ENUM('electricidad','gas','caes','movil','fibra','alarmas','mixto') NOT NULL DEFAULT 'electricidad';
