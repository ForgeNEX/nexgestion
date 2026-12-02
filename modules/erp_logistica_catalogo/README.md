# ERP · Catalogo Maestro

## Rol en la familia ERP
Aunque el slug historico sea `erp_logistica_catalogo`, este modulo debe tratarse
como catalogo transversal del ERP universal, no como una pieza exclusiva de
"logistica".

La propiedad de tablas y las fronteras de escritura de toda la familia están
definidas en `../ERP_DATA_CONTRACT.md` y verificadas contra el código.
La semántica realmente soportada por productos, tipos, snapshots y consumidores
se publica en `../ERP_CATALOG_CONTRACT.md` y
`../ERP_CATALOG_CONTRACT.json`.

Es la base comun para:
- ventas
- almacenes
- compras
- recepcion
- POS
- verticales como `taller_reparaciones`

## Objetivo
Centralizar el catalogo maestro de productos y servicios del ERP:
- productos
- categorias
- marcas
- tipos
- atributos
- etiquetas
- precios
- packs

## Estado actual certificado en ERP-300C

Este módulo es una pieza estructural del ERP, pero una entidad o vista existente
no equivale por sí sola a una capacidad transversal completa.

- `erp_products` es el maestro compartido y SKU/slug son únicos.
- categorías y marcas son taxonomías planas.
- `is_stock_managed` separa la política de stock del tipo comercial. Los
  productos inventariables recorren el ciclo físico; los no inventariables se
  venden, cobran, compran, reciben y devuelven sin reservas ni movimientos.
- Ventas y Compras fotografían la política en sus líneas, por lo que una
  modificación posterior del maestro no cambia documentos emitidos.
- `simple`, `service` y `pack` no implican por sí solos una política. El alta de
  producto la pide explícitamente y los datos legacy conservan el valor `1`.
- atributos y etiquetas son definiciones sin valores ni asignaciones.
- las tarifas auxiliares no participan aún en el precio resuelto por
  Ventas/POS/Compras.
- los packs guardan composición, pero sus componentes no se explotan en venta o
  stock.
- cada producto tiene unidad base y precisión de cantidad; todavía no hay
  conversiones, variantes ni identificadores alternativos.

## ERP-300C — unidad base y precisión

`erp_units_of_measure` es el registro propietario de unidades del catálogo. El
producto conserva `base_unit_id` (sin FK física para mantener la convergencia
legacy entre drivers) y cada unidad declara `quantity_precision` entre 0 y 4.
El catálogo instala de forma idempotente `unit` (por defecto, precisión 2),
`piece` (0), `kg`/`l`/`m` (3) y `h` (2).

El alta de producto exige una unidad activa. El helper público
`erp_catalog_normalize_quantity()` rechaza valores negativos, ceros no
permitidos, formatos no numéricos y cantidades con más decimales que la unidad;
no redondea silenciosamente y limita cada cantidad operativa a
`99.999.999,9999`. El `DECIMAL(18,4)` conserva margen de almacenamiento, pero
no amplía ese rango seguro del runtime. Los documentos consumidores obtienen el contexto
mediante `erp_catalog_fetch_product_quantity_context()` y fotografían unidad y
precisión en ventas, devoluciones, compras, recepciones, expediciones y
albaranes.

Las métricas que abarcan productos distintos se agrupan por unidad o usan
conteos de líneas; no se publican sumas escalares de kg, piezas, litros u horas.

Esta entrega no implementa conversiones, cambios de unidad, variantes,
identificadores alternativos, tarifas, explosión de packs ni importadores. La
cantidad de componentes de packs conserva deliberadamente su esquema actual
como definición legacy, fuera del contrato de cantidades operativas.

Las instalaciones nuevas y las bases legacy convergen mediante los pares de
migración `db/migrations/mysql/20260809_000002_add_base_units.sql` y
`db/migrations/sqlite/20260809_000002_add_base_units.sql`.

La navegación se deriva de las vistas `menu: true` del manifiesto y del
ClickUp Show del core; el módulo no mantiene sidebars PHP paralelos. Sus
actions staff solo se ejecutan mediante `router.php?view=...&action=...` y
fallan cerradas ante una invocación física.

## Encaje arquitectonico
`erp_logistica_catalogo` es la fuente de verdad de producto para la familia
`erp_*`.

No debe duplicarse catalogo equivalente en:
- `inventory_sat`
- `taller_reparaciones`
- otros verticales

Los verticales pueden ampliar metadata o UX, pero el producto ERP debe vivir
aqui.

## Modulos relacionados
- Requerido por: `erp_logistica_almacenes`
- Consumido por: `erp_logistica_compras`, `erp_logistica_ventas`, `erp_logistica_pos`
- Consumidor vertical previsto: `taller_reparaciones`

## Vistas funcionales esperadas
- Productos
- Packs
- Gestion de precios
- Atributos
- Categorias
- Marcas
- Tipos de producto
- Etiquetas

## Reglas de diseño
Debe respetar el contrato UI del core:
- tablas homologadas del core
- `data-core-select`
- `data-core-filepond` cuando haya adjuntos/imports
- `window.CorePines.openContextMenu(...)`
- `window.CorePines.openSlideover(...)`

## Proximos pasos recomendados
1. Proponer `ERP-300D` como una fase exclusiva de identificadores alternativos
   y códigos de barras, con alcance de unicidad y resolución explícitos.
2. Mantener `product_id` como referencia de verticales y evitar maestros
   paralelos.
3. Exigir migraciones MySQL/SQLite y escenarios fresh/legacy a cada ampliación
   de esquema.

## UIX y acceso a Productos (2026-09-25)

- `views/productos.php` usa `module_hero.php`, `ui_field_classes()`,
  `ui_button_classes()`, `ui_badge_classes()`, CoreChoice para los ocho
  toggles de columnas y CoreSelect nativo para los selectores cortos.
- La vista permite `ver` y `gestionar`; el CTA y el formulario de alta solo se
  renderizan con `erp_log_cat_productos.gestionar`, igual que el POST
  `erp_logistica_catalogo_save_product`. El parámetro `open_create` no elude ese
  permiso. Preview standalone sin runtime core conserva el fallback de lectura
  y gestión.
- Se mantienen los nombres de los diez campos, action/método POST, destino
  `#main-content`, swap `innerHTML`, URL visible y sincronización HTMX.
- La tabla sigue como legado: usa toolbar/filtros/columnas/footer parciales del
  core, pero mantiene su render y filtrado/paginación cliente en esta vista.
  No declarar CoreList v2 adopted hasta migrar el estado y navegación sin
  perder las capacidades actuales. La prueba de render/permisos/primitivas es
  `tools/productos_uix_contract_test.php`.
