ALTER TABLE res_units
    ADD COLUMN bed_count INT NOT NULL DEFAULT 1 AFTER capacity_max,
    ADD COLUMN has_air_conditioning TINYINT(1) NOT NULL DEFAULT 0 AFTER bed_count,
    ADD COLUMN has_tv TINYINT(1) NOT NULL DEFAULT 0 AFTER has_air_conditioning,
    ADD COLUMN has_heating TINYINT(1) NOT NULL DEFAULT 0 AFTER has_tv,
    ADD COLUMN has_cold_water TINYINT(1) NOT NULL DEFAULT 1 AFTER has_heating,
    ADD COLUMN has_hot_water TINYINT(1) NOT NULL DEFAULT 1 AFTER has_cold_water;
UPDATE res_unit_types
SET name = 'Habitación', description = 'Habitación o estancia estándar'
WHERE code = 'doble';
