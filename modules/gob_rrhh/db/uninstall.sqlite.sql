-- gob_rrhh · uninstall sqlite: SOLO las tablas propias.
-- gob_categorias es de gob_base y gob_costes de gob_obras: NO se tocan.
DROP TABLE IF EXISTS gob_rrhh_documentos;
DROP TABLE IF EXISTS gob_coste_hora_trabajador;
DROP TABLE IF EXISTS gob_coste_hora_historico;
DROP TABLE IF EXISTS gob_prl;
DROP TABLE IF EXISTS gob_epis;
DROP TABLE IF EXISTS gob_ausencias;
DROP TABLE IF EXISTS gob_partes;
DROP TABLE IF EXISTS gob_fichajes;
DROP TABLE IF EXISTS gob_trabajadores;
