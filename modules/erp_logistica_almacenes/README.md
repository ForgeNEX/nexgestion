# ERP · Almacenes y Stock

## Rol en la familia ERP
Aunque el slug historico sea `erp_logistica_almacenes`, este modulo debe
tratarse como el nucleo universal de stock del ERP.

La propiedad de tablas y las fronteras de escritura de toda la familia están
definidas en `../ERP_DATA_CONTRACT.md` y verificadas contra el código.

Es el modulo responsable de:
- almacenes
- balances
- movimientos
- ubicaciones
- transferencias
- reubicaciones

## Objetivo
Gestionar stock real y trazabilidad interna del ERP para cualquier tipo de
negocio:
- distribucion
- retail
- SAT
- taller
- negocio mixto producto/servicio

## Estado actual
Este modulo ya es una base funcional seria del ERP.

Capacidades disponibles o estructuralmente presentes:
- almacenes ERP
- balances por producto/almacen
- entradas y salidas
- movimientos de stock
- transferencias entre almacenes
- ubicaciones internas
- reubicaciones y stock por ubicacion

Las cantidades respetan la precisión `0..4` de la unidad base del producto y
se almacenan en MySQL con cuatro decimales. Las operaciones manuales rechazan
fracciones incompatibles sin redondearlas ni dejar movimientos parciales.

La navegación se deriva de las vistas `menu: true` del manifiesto y del
ClickUp Show del core; el módulo no mantiene sidebars PHP paralelos. Sus
actions staff solo se ejecutan mediante `router.php?view=...&action=...` y
fallan cerradas ante una invocación física.

## Encaje arquitectonico
`erp_logistica_almacenes` es la fuente de verdad de stock para la familia
`erp_*`.

No debe duplicarse inventario universal equivalente en:
- `inventory_sat`
- `taller_reparaciones`

Los verticales deben consumirlo mediante:
- consulta de stock
- reservas
- consumo
- compras y recepcion

## Modulos relacionados
- Depende de: `erp_logistica_catalogo`
- Alimentado por: `erp_logistica_compras`, `erp_logistica_recepcion`
- Consumido por: `erp_logistica_envios`, `taller_reparaciones`

## Vistas funcionales esperadas
- Stock
- Inventario
- Ubicaciones
- Entradas
- Salidas
- Transferencias
- Movimientos
- Reubicaciones

## Reglas de diseño
Debe mantener la homogeneidad del core:
- tablas estandar del core
- filtros y toolbars consistentes
- `data-core-select`
- contexto y slideover con `CorePines`

### UIX — vista Stock (2026-09-25)

- Las acciones del CoreHero y los formularios requieren `erp_log_alm_stock.gestionar`; el permiso `ver` conserva la tabla y no abre paneles aunque se fuerce `open_create`.
- Etiquetas y campos consumen `ui_field_label_classes()` / `ui_field_classes()`; los selects cortos usan CoreSelect nativo y las cinco opciones de columnas CoreChoice.
- Las acciones usan `ui_button_classes()`. El SKU consume `ui_badge_classes()` y el feedback usa la piel semántica de badges, conservando `data-action-feedback` como fuente del toast global.
- Se preservan manifest, guards de servidor, consultas, campos POST, filtros, listeners, rutas y targets/URL/swap/sync HTMX. `tools/stock_uix_contract_test.php` verifica render, permisos y estos contratos.
- **CoreList: `legacy` en esta vista.** La tabla todavía compone toolbar/filtros/columnas/pie con partials separados y mantiene su búsqueda, orden y paginación client-side bajo una raíz local. No se declara adopción v2; migrarla a `core_list_complete.php` requiere un lote específico que conserve el comportamiento del listado.

## Proximos pasos recomendados
1. Añadir reservas y consumo por documento/orden.
2. Exponer widgets para dashboard ERP.
3. Conectar verticales como `taller_reparaciones` con stock real.
4. Preparar alertas de bajo stock y aprovisionamiento.

## Evolución de esquema

El instalador representa el esquema final y `db/migrations/{mysql,sqlite}`
converge instalaciones anteriores mediante `GestorModulos`. `ensure_schema`
permanece como fallback runtime, no como proceso de actualización.
