# Changelog — ERP Logística · Catálogo

## Sin cambio de versión — 2026-09-25 · Productos bajo contrato UIX

- `views/productos.php` adopta primitivas core para campos, botones, badge SKU,
  toggles CoreChoice y selects CoreSelect nativos; la vista emite el encabezado
  `Productos` con markup íntegro.
- El alta requiere `erp_log_cat_productos.gestionar` tanto al abrir el CTA como
  al procesar `open_create`; lectura del catálogo y filtros siguen disponibles
  con `ver`.
- Se conservan los campos POST, `save_product`, method POST y todos los
  atributos HTMX. Prueba de contrato SQLite añadida en `tools/`.
