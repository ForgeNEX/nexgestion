ALTER TABLE res_units ADD COLUMN bed_count INTEGER NOT NULL DEFAULT 1;
ALTER TABLE res_units ADD COLUMN has_air_conditioning INTEGER NOT NULL DEFAULT 0;
ALTER TABLE res_units ADD COLUMN has_tv INTEGER NOT NULL DEFAULT 0;
ALTER TABLE res_units ADD COLUMN has_heating INTEGER NOT NULL DEFAULT 0;
ALTER TABLE res_units ADD COLUMN has_cold_water INTEGER NOT NULL DEFAULT 1;
ALTER TABLE res_units ADD COLUMN has_hot_water INTEGER NOT NULL DEFAULT 1;
UPDATE res_unit_types
SET name = 'Habitación', description = 'Habitación o estancia estándar'
WHERE code = 'doble';
