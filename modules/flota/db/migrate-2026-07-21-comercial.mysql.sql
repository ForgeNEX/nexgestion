-- FLOTA · Migración 21-jul-2026: comercial asignado + % de comisión.
-- Ejecutar UNA VEZ en producción (MySQL/MariaDB) antes de desplegar el módulo
-- actualizado: vehiculo_save escribe estas columnas en cada guardado y sin
-- ellas la acción devuelve 500.
-- (La columna precio_adquisicion, unificada en precio_compra, se deja en la
--  tabla: queda huérfana e inofensiva.)

ALTER TABLE fl_vehiculos
    ADD COLUMN comercial_id INT NULL AFTER fecha_adquisicion,
    ADD COLUMN comision_pct DECIMAL(5,2) NULL AFTER comercial_id;

-- Limpieza del bug de importación (origen_texto duplicaba la fuente):
UPDATE fl_vehiculos SET origen_texto = NULL
 WHERE origen_texto IN (SELECT nombre FROM fl_fuentes);
