-- Módulo: Proveedores — Uninstall MySQL
-- Eliminar en orden inverso de dependencias

SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS prov_view_preferences;
DROP TABLE IF EXISTS prov_saved_filters;
DROP TABLE IF EXISTS prov_column_config;
DROP TABLE IF EXISTS prov_section_config;
DROP TABLE IF EXISTS prov_custom_field_values;
DROP TABLE IF EXISTS prov_custom_fields;
DROP TABLE IF EXISTS prov_pedido_historial_estados;
DROP TABLE IF EXISTS prov_pedido_lineas;
DROP TABLE IF EXISTS prov_pedidos;
DROP TABLE IF EXISTS prov_incidencias;
DROP TABLE IF EXISTS prov_evaluaciones;
DROP TABLE IF EXISTS prov_notas;
DROP TABLE IF EXISTS prov_documentos;
DROP TABLE IF EXISTS prov_historial_precios;
DROP TABLE IF EXISTS prov_descuentos_volumen;
DROP TABLE IF EXISTS prov_scf_item_vals;
DROP TABLE IF EXISTS prov_section_cfv;
DROP TABLE IF EXISTS prov_section_cf;
DROP TABLE IF EXISTS prov_section_settings;
DROP TABLE IF EXISTS prov_profile_sections;
DROP TABLE IF EXISTS prov_module_settings;
DROP TABLE IF EXISTS prov_proveedor_etiquetas;
DROP TABLE IF EXISTS prov_etiquetas;
DROP TABLE IF EXISTS prov_estados;
DROP TABLE IF EXISTS prov_proveedor_producto;
DROP TABLE IF EXISTS prov_productos;
DROP TABLE IF EXISTS prov_contactos;
DROP TABLE IF EXISTS prov_proveedores;
SET FOREIGN_KEY_CHECKS = 1;
