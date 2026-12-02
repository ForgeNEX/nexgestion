-- Módulo: Colaboradores v1.2.0 — Desinstalación MySQL
SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS col_profile_sections;
DROP TABLE IF EXISTS col_custom_field_values;
DROP TABLE IF EXISTS col_custom_fields;
DROP TABLE IF EXISTS col_section_settings;
DROP TABLE IF EXISTS col_estados;
DROP TABLE IF EXISTS col_tipos;
DROP TABLE IF EXISTS col_clientes_rel;
DROP TABLE IF EXISTS col_facturas;
DROP TABLE IF EXISTS col_pagos;
DROP TABLE IF EXISTS col_incidencias;
DROP TABLE IF EXISTS col_hitos;
DROP TABLE IF EXISTS col_evaluaciones;
DROP TABLE IF EXISTS col_contratos;
DROP TABLE IF EXISTS col_rol_funciones;
DROP TABLE IF EXISTS col_colaboradores;
DROP TABLE IF EXISTS col_empresas;
SET FOREIGN_KEY_CHECKS = 1;
