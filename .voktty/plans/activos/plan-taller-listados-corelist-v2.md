# Plan: listados UIX v2 para `taller_reparaciones`

<!-- auditoria-planes:2026-09-08 -->
> **AUDITORIA DE PLANES - 2026-09-08**
>
> ESTADO AUDITADO 2026-09-08: **CUMPLIDO EN PARTE**. Solo queda `TR-LIST-150`.
> Evidencia: los seis listados existen y son literalmente seis, todos con
> `new ListDefinition(` + `contractVersion: 'v2'` + `core_list_complete.php` y modo
> `columns` (`activos.php:288`, `historial.php:131`, `pedidos.php:194`, `config.php:194`,
> `pedido_proveedor.php:230` y :267). Cero apariciones de `<table` manual en las cinco vistas.
> La prueba del modulo no comprueba presencia sino CONTEO EXACTO
> (`substr_count(...) === $expectedLists`, `tools/uix_v2_contract_test.php:26-31`), lo que
> impide migrar cinco listados y dejarse el sexto; ademas aserta el dominio por accion
> concreta (:39-40 filtros de Activos, :43 borrado solo en Historial, :46 `update_part_supply`).
> FALTA: el smoke autenticado en escritorio y tableta de los seis listados
> (NO EVALUABLE estaticamente), y que la prueba focal deje de depender de que alguien
> la recuerde: no esta en `composer.json`.
> SIGUIENTE PASO EXACTO: registrar `php modules/taller_reparaciones/tools/uix_v2_contract_test.php`
> como script de `composer.json` y despues ejecutar el smoke TR-LIST-150.
> TAMANO: muy pequeno. Una linea de composer y una sesion de smoke.
<!-- /auditoria-planes -->

Estado: activo — `TR-LIST-100` a `TR-LIST-140` implementados; pendiente
verificación visual autenticada.

## Objetivo

Completar la adopción del contrato `CoreList` v2 en todas las superficies
tabulares del módulo de taller, manteniendo la semántica del dominio y haciendo
visibles filtros, búsqueda, orden, paginación, badges y acciones de fila.

## Alcance y límites

- Superficies: `activos.php`, `historial.php`, `pedidos.php`, `config.php` y
  `pedido_proveedor.php`.
- Seis listados quedan compuestos por `core_list_complete.php` en modo
  `columns`; las consultas, permisos, parámetros, endpoints y respuestas
  HTMX siguen siendo responsabilidad del módulo.
- Se reutilizan `ListDefinition`, `ListColumn`, `ListFilter`, `ListAction`,
  `ListSearch`, `ListSort`, `ListPagination`, `ListNavigation`, `ui_render_badge`,
  `CoreSelect` y los fallbacks HTML existentes.
- Quedan fuera de este lote las vistas especializadas `kanban`, `agenda`, la
  ficha de orden y cualquier cambio en `src/`, `router.php`, `admin.php` o
  acciones no necesario para completar los listados.

## Evidencia y contratos preservados

- Antes de editar se localizaron cinco superficies manuales o v1; ninguna
  declaraba el compositor v2 completo.
- No se inventa borrado para órdenes activas, proveedores o piezas: sólo se
  conserva el borrado de órdenes entregadas ya autorizado por `delete_order`.
- Se mantienen `#main-content`, `router.php` como endpoint HTMX, `admin.php` como
  fallback navegable, `HX-Push-Url`, permisos, nombres de campos y payloads.
- Los filtros server-side de órdenes y aprovisionamiento reflejan su estado en
  la URL; los formularios de tracking conservan sus acciones existentes.

## Trabajo

- [x] TR-LIST-100 — inventariar tablas, rutas, permisos, acciones y primitivas
  reutilizables.
- [x] TR-LIST-110 — migrar órdenes activas e historial a CoreList v2 con
  filtros, búsqueda, orden, paginación, badges y acciones autorizadas.
- [x] TR-LIST-120 — migrar pedidos de piezas y sus estados de suministro,
  incluyendo el formulario inline de tracking.
- [x] TR-LIST-130 — migrar proveedores y los dos listados de pedido a proveedor,
  con filtros declarativos y acciones con fallback.
- [x] TR-LIST-140 — añadir regresión focal del módulo, actualizar README,
  changelog e índice de planes.
- [ ] TR-LIST-150 — ejecutar smoke autenticado de cada listado en escritorio y
  tablet: búsqueda, filtros combinados, orden, columnas, paginación, hover,
  foco, Editar, Ver, estado y confirmación de Eliminar donde aplique.

## Terminado cuando

- Ninguna vista tabular del alcance contiene `<table>` manual, `CoreList v1` ni
  toolbar/footer duplicados.
- Cada listado declara su estado de búsqueda, filtros, orden y paginación; si
  una capacidad no aplica, la definición documenta el motivo.
- Las celdas de estado usan badges semánticos y las acciones usan `ListAction`
  con botón, hover, foco, fallback y confirmación destructiva cuando corresponde.
- La prueba focal, los contratos core, los lint y las auditorías pasan; los
  smokes que exigen sesión autenticada quedan registrados como siguiente paso.
