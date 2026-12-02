# Contrato de datos de la familia ERP

Este documento es la referencia distribuible para los siete módulos
`erp_logistica_*`. El inventario verificable vive en
`ERP_DATA_CONTRACT.json`; no debe reconstruirse por convenciones de nombre.

## Aislamiento y propiedad

- Cada cliente opera en su propio despliegue Docker y su propia base. Las tablas
  ERP no usan `tenant_id`.
- Cada tabla posee un único módulo propietario. Ese módulo define el esquema,
  las invariantes y la API de mutación.
- Leer una tabla ajena para componer una operación no transfiere su propiedad.
- Otro módulo debe mutar el dato mediante una función del propietario y dentro
  de la misma transacción de negocio.
- Una escritura SQL directa fuera del propietario es una excepción temporal,
  debe aparecer en `direct_cross_write_exceptions` y tener fase de retirada.

## Mapa de propietarios

| Propietario | Tablas de dominio | Meta de instalación |
| --- | ---: | ---: |
| `erp_logistica_catalogo` | 10 | 1 |
| `erp_logistica_almacenes` | 7 | 1 |
| `erp_logistica_ventas` | 8 | 1 |
| `erp_logistica_envios` | 5 | 1 |
| `erp_logistica_compras` | 4 | 0 |
| `erp_logistica_recepcion` | 2 | 0 |
| `erp_logistica_pos` | 2 | 1 |
| **Total** | **38** | **5** |

Las tablas `module_erp_logistica_*_meta` son marcadores históricos del
instalador. No contienen estado de negocio ni tienen escritores runtime.

## Fronteras de mutación vigentes

- Compras ingresa existencias con `erp_warehouse_apply_entry()`.
- Recepción actualiza la compra con `erp_purchases_receive_line()`; Compras
  delega el movimiento físico a Almacenes.
- Ventas usa `erp_warehouse_apply_exit()` y
  `erp_warehouse_register_movement()` para ventas de mostrador y devoluciones.
- Envíos consume ubicaciones y registra movimientos mediante Almacenes; consume
  reservas, incrementa la cantidad expedida y cambia el pedido mediante
  servicios de Ventas.
- POS crea y completa pedidos mediante Ventas. POS sólo escribe directamente
  sus sesiones y pagos.

No quedan excepciones SQL cruzadas. Envíos registra `shipped_quantity` mediante
`erp_sales_increment_shipped_quantity_for_order_line()`, que pertenece a Ventas
y rechaza atómicamente incrementos que superarían la cantidad pedida.

## Evolución de esquema: estado real

Los siete módulos publican el mismo historial inmutable en
`db/migrations/mysql` y `db/migrations/sqlite`. Catálogo añadió su primera
migración real en `ERP-300B` para la política inventariable y la amplió en
`ERP-300C` con unidad base y precisión; `GestorModulos` es la vía de upgrade
administrada y `ensure_schema` queda sólo como fallback de compatibilidad para
accesos runtime anteriores. Los lectores operativos no ejecutan DDL dentro de
transacciones MySQL.

Las migraciones de Catálogo, Ventas y Compras materializan la política en el
maestro y en los snapshots documentales. Las migraciones previas de Ventas
materializan sus cinco columnas legacy y dos tablas
auxiliares. Envíos incorpora `source_location_id`, sus FKs, las cinco FKs de
albaranes y elimina la unicidad histórica de `erp_shipments.order_id` sin perder
el índice que sostiene su FK. Los instaladores SQLite incluyen los índices
operativos equivalentes a MySQL.

`tests/erp_schema_convergence_test.php` compara las 43 tablas entre fresh-install
y legacy-update sobre SQLite, con datos centinela. La certificación MySQL opt-in
repite la comparación contra una segunda base efímera y además ejecuta el ciclo
funcional. En ambos drivers se verifican columnas, FKs, uniques, índices y
preservación de datos sin invocar `ensure_schema`. Los timestamps conservan la
semántica nativa de cada driver: SQLite no emula el `ON UPDATE` de MySQL.

### Unidad base y precisión de cantidad

`erp_units_of_measure` pertenece a Catálogo. `erp_products.base_unit_id` es una
referencia lógica validada por el servicio propietario y no una FK física: una
reconstrucción SQLite para añadirla después de la instalación afectaría tablas
referenciadoras propiedad de otros módulos. El valor legacy estable es
`unit` (`id=1`) con precisión 2.

Ventas, Compras, Recepción y Envíos son propietarios de sus snapshots de
unidad. Las líneas directas copian código, nombre, símbolo y precisión desde el
producto; devolución, recepción, expedición y albarán los copian desde su línea
origen. Las cantidades operativas MySQL usan `DECIMAL(18,4)` y SQLite
`NUMERIC`; importes monetarios e impuestos conservan su escala independiente.
No se realizan conversiones ni se reinterpreta stock histórico.

## Extensión por verticales

Un vertical puede referenciar estas entidades o guardar metadatos propios, pero
no crear maestros alternativos de producto, almacén, stock, pedido, recepción,
expedición, caja o pago POS. Si necesita una nueva mutación transversal, primero
se amplía el servicio del módulo propietario y después se consume desde el
vertical.
