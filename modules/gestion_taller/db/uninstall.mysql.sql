-- Cobros de la orden
DROP TABLE IF EXISTS mod_gt_tiempos;
DROP TABLE IF EXISTS mod_gt_movimientos;
DROP TABLE IF EXISTS mod_gt_etiquetas;
DROP TABLE IF EXISTS mod_gt_cobros;

-- Catálogo de piezas, almacén y compras
DROP TABLE IF EXISTS mod_gt_cmp_documentos;
DROP TABLE IF EXISTS mod_gt_cmp_devoluciones;
DROP TABLE IF EXISTS mod_gt_cmp_recepcion_lineas;
DROP TABLE IF EXISTS mod_gt_cmp_recepciones;
DROP TABLE IF EXISTS mod_gt_alm_recuento_lineas;
DROP TABLE IF EXISTS mod_gt_alm_recuentos;
DROP TABLE IF EXISTS mod_gt_alm_movimientos;
DROP TABLE IF EXISTS mod_gt_cat_precios;
DROP TABLE IF EXISTS mod_gt_cat_piezas;

-- Permisos por rol
DROP TABLE IF EXISTS mod_gt_perm_ajustes;

-- Numeración, facturación, recomendaciones y trabajos habituales
DROP TABLE IF EXISTS mod_gt_fact_ordenes;
DROP TABLE IF EXISTS mod_gt_fact_ajustes;
DROP TABLE IF EXISTS mod_gt_num_ordenes;
DROP TABLE IF EXISTS mod_gt_veh_recomendaciones;
DROP TABLE IF EXISTS mod_gt_trabajos_tipo;

-- Ficha del vehículo e historial
DROP TABLE IF EXISTS mod_gt_veh_historial;
DROP TABLE IF EXISTS mod_gt_veh_km;
DROP TABLE IF EXISTS mod_gt_veh_documentos;
DROP TABLE IF EXISTS mod_gt_veh_conductores;
DROP TABLE IF EXISTS mod_gt_veh_propietarios;
DROP TABLE IF EXISTS mod_gt_veh_ficha;

-- Orden de trabajo y flujo operativo
DROP TABLE IF EXISTS mod_gt_ot_ajustes;
DROP TABLE IF EXISTS mod_gt_ot_documentos;
DROP TABLE IF EXISTS mod_gt_ot_checklist;
DROP TABLE IF EXISTS mod_gt_ot_comunicaciones;
DROP TABLE IF EXISTS mod_gt_ot_materiales;
DROP TABLE IF EXISTS mod_gt_ot_presupuesto_versiones;
DROP TABLE IF EXISTS mod_gt_ot_presupuesto_lineas;
DROP TABLE IF EXISTS mod_gt_ot_autorizaciones;
DROP TABLE IF EXISTS mod_gt_ot_tareas;
DROP TABLE IF EXISTS mod_gt_ot_historial;
DROP TABLE IF EXISTS mod_gt_ot_ordenes;
DROP TABLE IF EXISTS mod_gt_ot_fases;

DROP TABLE IF EXISTS mod_gt_settings;
DROP TABLE IF EXISTS mod_gt_work_order_findings;
DROP TABLE IF EXISTS mod_gt_work_order_media;
DROP TABLE IF EXISTS mod_gt_estimates;
DROP TABLE IF EXISTS mod_gt_labor_entries;
DROP TABLE IF EXISTS mod_gt_supplier_order_items;
DROP TABLE IF EXISTS mod_gt_supplier_orders;
DROP TABLE IF EXISTS mod_gt_suppliers;
DROP TABLE IF EXISTS mod_gt_parts_used;
DROP TABLE IF EXISTS mod_gt_work_order_events;
DROP TABLE IF EXISTS mod_gt_work_orders;
DROP TABLE IF EXISTS mod_gt_vehicles;

-- ===== Lista de espera de vehículos (integrada desde lista_espera_vehiculos 1.0.0) =====
-- Lista de espera de vehículos · desinstalación MySQL/MariaDB.
DROP TABLE IF EXISTS gtlev_adjuntos;
DROP TABLE IF EXISTS gtlev_entradas;
DROP TABLE IF EXISTS gtlev_ajustes;

-- Sustitución coche
DROP TABLE IF EXISTS mod_gt_sust_ajustes;
DROP TABLE IF EXISTS mod_gt_sust_cesiones;
