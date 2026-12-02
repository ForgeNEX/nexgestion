-- FLOTA · Migración 2026-07-29 · compatibilidad 1:1 con Captación de vehículos
-- ---------------------------------------------------------------------------
-- Espejo de migrate-2026-07-29-captacion.mysql.sql para instalaciones SQLite
-- (preview y core SQLite). SQLite no admite varios ADD COLUMN en un mismo
-- ALTER: una sentencia por columna. Si una columna ya existe, SQLite responde
-- «duplicate column name»: es inofensivo, esa columna ya estaba migrada.

ALTER TABLE fl_vehiculos ADD COLUMN fecha_matriculacion TEXT;
ALTER TABLE fl_vehiculos ADD COLUMN cilindrada INTEGER;
ALTER TABLE fl_vehiculos ADD COLUMN etiqueta_dgt VARCHAR(20);
ALTER TABLE fl_vehiculos ADD COLUMN itv_vigente INTEGER NOT NULL DEFAULT 0;
ALTER TABLE fl_vehiculos ADD COLUMN itv_caducidad TEXT;
ALTER TABLE fl_vehiculos ADD COLUMN num_propietarios INTEGER;
ALTER TABLE fl_vehiculos ADD COLUMN uso_anterior VARCHAR(30);
ALTER TABLE fl_vehiculos ADD COLUMN tiene_cargas INTEGER NOT NULL DEFAULT 0;
ALTER TABLE fl_vehiculos ADD COLUMN cargas_importe REAL;
ALTER TABLE fl_vehiculos ADD COLUMN cargas_entidad VARCHAR(190);
ALTER TABLE fl_vehiculos ADD COLUMN embargos INTEGER NOT NULL DEFAULT 0;
ALTER TABLE fl_vehiculos ADD COLUMN impuesto_al_dia INTEGER NOT NULL DEFAULT 0;
ALTER TABLE fl_vehiculos ADD COLUMN siniestros INTEGER NOT NULL DEFAULT 0;
ALTER TABLE fl_vehiculos ADD COLUMN siniestros_desc TEXT;
ALTER TABLE fl_vehiculos ADD COLUMN num_llaves VARCHAR(10);
ALTER TABLE fl_vehiculos ADD COLUMN mando_adicional INTEGER NOT NULL DEFAULT 0;
ALTER TABLE fl_vehiculos ADD COLUMN manuales INTEGER NOT NULL DEFAULT 0;
ALTER TABLE fl_vehiculos ADD COLUMN rueda_repuesto VARCHAR(20);
ALTER TABLE fl_vehiculos ADD COLUMN gato_herramientas INTEGER NOT NULL DEFAULT 0;
ALTER TABLE fl_vehiculos ADD COLUMN alfombrillas INTEGER NOT NULL DEFAULT 0;
ALTER TABLE fl_vehiculos ADD COLUMN chaleco_triangulos INTEGER NOT NULL DEFAULT 0;
ALTER TABLE fl_vehiculos ADD COLUMN extras TEXT;
ALTER TABLE fl_vehiculos ADD COLUMN estado_carroceria VARCHAR(20);
ALTER TABLE fl_vehiculos ADD COLUMN danos_desc TEXT;
ALTER TABLE fl_vehiculos ADD COLUMN estado_pintura VARCHAR(20);
ALTER TABLE fl_vehiculos ADD COLUMN estado_tapiceria VARCHAR(20);
ALTER TABLE fl_vehiculos ADD COLUMN estado_neumaticos VARCHAR(20);
ALTER TABLE fl_vehiculos ADD COLUMN correa_cambiada INTEGER NOT NULL DEFAULT 0;
ALTER TABLE fl_vehiculos ADD COLUMN correa_km INTEGER;
ALTER TABLE fl_vehiculos ADD COLUMN testigos INTEGER NOT NULL DEFAULT 0;
ALTER TABLE fl_vehiculos ADD COLUMN testigos_desc TEXT;
ALTER TABLE fl_vehiculos ADD COLUMN arranca_ok INTEGER NOT NULL DEFAULT 1;
ALTER TABLE fl_vehiculos ADD COLUMN averias TEXT;
ALTER TABLE fl_vehiculos ADD COLUMN obs_mecanicas TEXT;
ALTER TABLE fl_vehiculos ADD COLUMN captacion_id INTEGER;

CREATE INDEX IF NOT EXISTS idx_fl_veh_captacion ON fl_vehiculos (captacion_id);
