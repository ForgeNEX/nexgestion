# Contrato semántico del catálogo ERP

`ERP_CATALOG_CONTRACT.json` es el contrato machine-readable del maestro de
producto compartido por la familia ERP. Describe lo que el código garantiza al
cierre de `ERP-300C`, incluidas sus ausencias y límites.

No sustituye ni repite el ownership de tablas. Esa responsabilidad pertenece a
`ERP_DATA_CONTRACT.json`; ambos contratos se relacionan por referencia.

## Garantías actuales

- `erp_products.id` / `product_id` es la identidad estable entre módulos.
- SKU y slug son obligatorios y únicos en el despliegue aislado del cliente.
- `erp_products.is_stock_managed` expresa la política logística sin inferirla
  de `product_type`: `1` gestiona existencias y `0` no genera stock.
- Las líneas de venta y compra fotografían esa política. Cambiar el maestro no
  altera la semántica de un documento ya emitido.
- Un no inventariable se vende, cobra, compra, recibe y devuelve como hecho
  comercial, pero no reserva, no se expide y no crea saldos ni movimientos.
- Almacenes rechaza cualquier mutación de un no inventariable y sus lecturas,
  API e informes físicos excluyen residuos históricos de ese tipo.
- `simple`, `service`, `pack` y tipos personalizados siguen siendo una
  clasificación comercial independiente. Un `service` no se vuelve no
  inventariable hasta guardar explícitamente la política `0`.
- Las líneas comerciales y logísticas conservan los snapshots enumerados en el
  JSON aunque continúen referenciando el producto.
- `erp_units_of_measure` registra unidades base estables y cada producto
  referencia una. La precisión admitida pertenece a la unidad y queda acotada
  entre 0 y 4 decimales.
- Las seis líneas documentales fotografían código, nombre, símbolo y precisión
  de unidad. Devolución, recepción, expedición y albarán copian el snapshot de
  su línea origen, no vuelven a interpretar el maestro.
- Las cantidades operativas MySQL usan `DECIMAL(18,4)`; SQLite conserva
  `NUMERIC`. Una entrada con más decimales que los declarados se rechaza sin
  redondeo silencioso. El máximo operativo es `99.999.999,9999`: el almacenamiento
  dispone de margen adicional para agregaciones y evolución, pero los writers
  rechazan magnitudes superiores antes de convertirlas al runtime numérico.
- Las fronteras HTTP conservan la cantidad como texto hasta validar su escala.
  Los floats ya internos admiten únicamente el error de representación
  IEEE-754 necesario para poder revalidar una cantidad normalizada.
- Dashboard, API y listados no publican una suma escalar de cantidades con
  unidades diferentes: agrupan por unidad o muestran conteos de líneas.
- Los verticales amplían el producto mediante `product_id` y tablas propias; no
  crean otro maestro ni escriben directamente las tablas del catálogo.

## Límites deliberadamente visibles

- Un pack conserva composición, pero Ventas, POS y Almacenes lo tratan como un
  producto atómico inventariable por defecto y no explotan componentes.
  `erp_product_pack_items.quantity` sigue siendo una definición legacy fuera
  del contrato de cantidades operativas hasta abordar la explosión de packs.
- Tarifas, atributos y etiquetas existen como definiciones; no hay un resolver
  comercial, valores de atributos ni asignaciones de etiquetas.
- No hay conversiones entre unidades, unidades alternativas de compra/venta,
  variantes ni identificadores alternativos como EAN/GTIN/código de barras.
- Los agregados legacy que mezclan cantidades de distintas unidades no se
  publican como una magnitud comparable; su normalización analítica queda fuera
  de esta fase.
- Los productos legacy conservan `is_stock_managed=1`; la migración no
  reclasifica silenciosamente filas cuyo tipo histórico sea `service` ni borra
  balances o movimientos existentes.

## Regla de evolución

Cambiar una capacidad de `not_supported` o `definitions_only` a soportada exige
una semántica transversal, migraciones emparejadas MySQL/SQLite cuando aplique,
convergencia fresh/legacy y escenarios funcionales positivos y negativos.
`ERP-300B` cumplió esa compuerta para la política inventariable. `ERP-300C` la
cumple para unidad base, precisión y snapshots, manteniendo `ensure_schema`
sólo como fallback de compatibilidad.

La fase siguiente debe elegirse manualmente desde la deuda ordenada en el JSON,
sin agrupar conversiones, variantes, códigos, tarifas, packs e imports en una
sola entrega.
