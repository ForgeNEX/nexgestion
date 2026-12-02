-- gob_compras · uninstall sqlite: SOLO las 8 tablas propias.
DROP TABLE IF EXISTS gob_proveedor_evaluaciones;
DROP TABLE IF EXISTS gob_pedido_lineas;
DROP TABLE IF EXISTS gob_pedidos;
DROP TABLE IF EXISTS gob_tarifa_historial;
DROP TABLE IF EXISTS gob_tarifas;
DROP TABLE IF EXISTS gob_materiales;
DROP TABLE IF EXISTS gob_categorias_material;
DROP TABLE IF EXISTS gob_proveedores;
