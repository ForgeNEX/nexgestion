-- FLOTA · Migración 2026-07-29 · compatibilidad 1:1 con Captación de vehículos
-- ---------------------------------------------------------------------------
-- En instalaciones ya existentes el install NO se vuelve a ejecutar: estas
-- columnas se añaden con este fichero. Mismos nombres y semántica que en
-- cv_captaciones para que «Pasar a inventario» vuelque campo a campo (antes,
-- todo lo que no tenía columna propia se apelotonaba como texto en notas).
-- Ejecutar una sola vez:  mysql <base> < migrate-2026-07-29-captacion.mysql.sql
-- (si alguna columna ya existe, MySQL avisa con «Duplicate column name»: es
-- inofensivo, esa columna ya estaba migrada).

ALTER TABLE fl_vehiculos
    ADD COLUMN fecha_matriculacion DATE NULL,
    ADD COLUMN cilindrada INT NULL,
    ADD COLUMN etiqueta_dgt VARCHAR(20) NULL,
    ADD COLUMN itv_vigente TINYINT(1) NOT NULL DEFAULT 0,
    ADD COLUMN itv_caducidad DATE NULL,
    ADD COLUMN num_propietarios INT NULL,
    ADD COLUMN uso_anterior VARCHAR(30) NULL,
    ADD COLUMN tiene_cargas TINYINT(1) NOT NULL DEFAULT 0,
    ADD COLUMN cargas_importe DECIMAL(12,2) NULL,
    ADD COLUMN cargas_entidad VARCHAR(190) NULL,
    ADD COLUMN embargos TINYINT(1) NOT NULL DEFAULT 0,
    ADD COLUMN impuesto_al_dia TINYINT(1) NOT NULL DEFAULT 0,
    ADD COLUMN siniestros TINYINT(1) NOT NULL DEFAULT 0,
    ADD COLUMN siniestros_desc TEXT NULL,
    ADD COLUMN num_llaves VARCHAR(10) NULL,
    ADD COLUMN mando_adicional TINYINT(1) NOT NULL DEFAULT 0,
    ADD COLUMN manuales TINYINT(1) NOT NULL DEFAULT 0,
    ADD COLUMN rueda_repuesto VARCHAR(20) NULL,
    ADD COLUMN gato_herramientas TINYINT(1) NOT NULL DEFAULT 0,
    ADD COLUMN alfombrillas TINYINT(1) NOT NULL DEFAULT 0,
    ADD COLUMN chaleco_triangulos TINYINT(1) NOT NULL DEFAULT 0,
    ADD COLUMN extras TEXT NULL,
    ADD COLUMN estado_carroceria VARCHAR(20) NULL,
    ADD COLUMN danos_desc TEXT NULL,
    ADD COLUMN estado_pintura VARCHAR(20) NULL,
    ADD COLUMN estado_tapiceria VARCHAR(20) NULL,
    ADD COLUMN estado_neumaticos VARCHAR(20) NULL,
    ADD COLUMN correa_cambiada TINYINT(1) NOT NULL DEFAULT 0,
    ADD COLUMN correa_km INT NULL,
    ADD COLUMN testigos TINYINT(1) NOT NULL DEFAULT 0,
    ADD COLUMN testigos_desc TEXT NULL,
    ADD COLUMN arranca_ok TINYINT(1) NOT NULL DEFAULT 1,
    ADD COLUMN averias TEXT NULL,
    ADD COLUMN obs_mecanicas TEXT NULL,
    ADD COLUMN captacion_id INT NULL;

ALTER TABLE fl_vehiculos ADD KEY idx_fl_veh_captacion (captacion_id);
