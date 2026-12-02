-- ============================================================
-- Módulo: broker_hipotecario — Uninstall MySQL
-- Orden: hijas primero, luego padres
-- ============================================================

SET FOREIGN_KEY_CHECKS = 0;

DROP TABLE IF EXISTS broker_tareas_expediente;
DROP TABLE IF EXISTS broker_notas_expediente;
DROP TABLE IF EXISTS broker_documentos;
DROP TABLE IF EXISTS broker_hitos_expediente;
DROP TABLE IF EXISTS broker_ofertas_bancarias;
DROP TABLE IF EXISTS broker_expedientes;
DROP TABLE IF EXISTS broker_deudas;
DROP TABLE IF EXISTS broker_ingresos;
DROP TABLE IF EXISTS broker_simulacion_clientes;
DROP TABLE IF EXISTS broker_simulaciones;
DROP TABLE IF EXISTS broker_inmuebles;
DROP TABLE IF EXISTS broker_colaboradores;
DROP TABLE IF EXISTS broker_gastos_predefinidos;
DROP TABLE IF EXISTS broker_notarias;
DROP TABLE IF EXISTS broker_bancos;

SET FOREIGN_KEY_CHECKS = 1;
