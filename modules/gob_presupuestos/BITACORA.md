# Bitácora · gob_presupuestos

## Relevo 2026-09-24 — overlays CorePines del banco de precios

- Los tres overlays de `views/banco_precios.php` (formulario, histórico e importación) adoptan el contrato CorePines: raíz portalizable con `Object.create($data)`, diálogo accesible, foco inicial para alta/importación, Escape, botón de cierre y backdrop no descartable.
- Se preservan handlers, campos, acciones `gobp_banco_save`/`gobp_banco_import`, destino y swap HTMX, así como la URL GET del histórico. La prueba runtime detectó que el resultado asíncrono del histórico no se propagaba al scope del modal ya portalizado; ahora se sincroniza en el estado Alpine del diálogo.
- Pasan test de render SQLite, runtime Alpine/CorePines JSDOM, tests PHP del módulo, runtime del preview vecino, guard JS/Alpine, lint y `git diff --check`. Auditor focal 297 → 291: esta vista no tiene hallazgos estrictos; el total restante está en insignias/tonos de otras vistas. Sin rebaseline ni smoke autenticado/visual.
- Siguiente paso exacto: consultar el estado vigente de auditoría UI y auditar/normalizar el módulo externo con mayor deuda estricta, empezando por sus contratos/callers y preservando permisos/HTMX. Excluir `modules_lab/` y `docker/`.

## Relevo 2026-09-24 — separación de autorización crear/editar

- El formulario usa `gobp_pre_create` para altas y conserva `gobp_pre_save` para actualización. `manifest.actions[].permission` aplica `.crear`/`.editar` de forma exacta; cada wrapper rechaza el tipo de ID ajeno y ambos consumen la persistencia transaccional común `actions/_pre_save_handler.php`.
- El listado exige permiso de acción y permiso de vista (`gobp_presupuesto_form.crear` / `.editar`) antes de mostrar cada enlace. Se preservan campos POST, target/swap y `HX-Redirect`.
- `tools/presupuesto_save_handler_test.php` ejercita alta y actualización contra SQLite real en memoria; el contrato del listado prueba crear-only, editar-only y falta del permiso de vista. Todas las pruebas PHP del módulo, sintaxis y JSON del manifiesto pasan. Validador global: error ajeno por `crm_gestion_obras` sin baseline; ningún error de `gob_presupuestos`. Falta smoke autenticado/visual.
- Siguiente paso completado en el relevo superior: los tres overlays de banco migraron a CorePines; el siguiente trabajo es el módulo con mayor deuda estricta según la auditoría vigente.

## Relevo 2026-09-24 — campos Core UI de banco de precios

- `views/banco_precios.php` convierte filtros, CRUD e importación a CoreForm/CoreSelect. Los campos quedan asociados a labels o con nombre accesible; se mantienen los nombres/payloads, filtros y targets/swaps HTMX.
- `tools/banco_precios_uix_contract_test.php`, PHP lint y auditoría focal pasan. El banco queda en cero hallazgos estrictos de campos; módulo 302 → 297 sin rebaseline. Smoke autenticado/visual pendiente.
- En ese momento, el dispatcher confirmaba que `gobp_pre_save` usaba `editar` incluso con `id=0`; la corrección quedó en el relevo superior.
- Siguiente paso resuelto en la continuación superior: separar acciones del asistente y probar ambos permisos. Continúa migrando los overlays de banco a CorePines; excluir `modules_lab/` y `docker/`.

## Relevo 2026-09-24 — listado, permisos y preview CorePines

- Hecho: `views/presupuestos.php` normaliza filtros/selección con CoreForm/CoreChoice/CoreSelect/CoreDatepicker, labels e IDs; acciones y selección quedan condicionadas por los permisos declarados en handlers/manifiesto. El preview adopta CorePines (`Object.create($data)`), foco/Escape/cierre explícito y no se descarta al pulsar el fondo.
- Export masivo conserva `format=csv`, `period=all` e `ids[]`, pero construye campos hidden con DOM (sin `innerHTML`). Filtros, parámetros, ordenación, targets/swaps/push URL y guards no cambian.
- Test `tools/presupuestos_uix_contract_test.php`, runtime Alpine/CorePines, PHP lint y auditor focal pasan; listado en cero hallazgos estrictos y módulo 330 → 302 sin rebaseline. Smoke autenticado/visual pendiente.
- Riesgo abierto confirmado: el manifest de `gobp_presupuesto_form` contempla `crear`, pero `gobp_pre_save`/su guard requieren `gobp_presupuestos.editar` también para una alta (id=0). El CTA se muestra sólo si dispone de ambos permisos; no cambié el guard ni el router.
- Siguiente paso exacto: seguir el submit de `views/presupuesto_form.php` hasta el dispatcher, `manifest.json` y `actions/gobp_pre_save.php`; diseñar la separación `crear`/`editar` con handlers de acción exactos y pruebas de alta/edición, preservando payload y HX-Redirect. Después continuar con `views/banco_precios.php` (8 campos estrictos). Excluir `modules_lab/` y `docker/`.

## Relevo 2026-09-24 — catálogo Core UI/CorePines y permisos

- Hecho: `views/catalogo.php` normaliza filtros/campos con CoreForm/CoreSelect, asocia labels y migra cuatro diálogos a CorePines con estado Alpine portado correctamente. Acciones visibles se filtran por su permiso del manifest; gestión de categorías exige `gob_compras` activo.
- Se mantienen endpoints, métodos, parámetros, `FormData`, filtros, destinos y swaps HTMX; no se altera lógica de precios. Test contractual SQLite, runtime modal Alpine/CorePines, lint y auditoría focal pasan; catálogo en cero hallazgos estrictos, módulo 368 → 330 sin rebaseline. Smoke visual/autenticado pendiente.
- Siguiente paso exacto: inspeccionar callers y contratos de `modules/gob_presupuestos/views/presupuestos.php` (9 campos estrictos actuales), luego sus acciones/permisos y estados antes de migrar; preservar filtros, operación de presupuestos y HTMX. Excluir `modules_lab/` y `docker/`.

## Relevo 2026-09-24 — plantillas Core UI/CorePines

- Hecho: `views/plantillas.php` adopta CoreForm/CoreSelect en quince controles, CoreButton/CoreBadge y `aria-pressed` en el control de favorito. Labels asociados por `for`/`id`.
- Los tres diálogos usan CorePines con `Object.create($data)`, foco inicial y cierres explícitos. Se preservan actions/permisos, nombres de campos, payloads, target y swap HTMX. `tools/plantillas_uix_contract_test.php` renderiza un fixture SQLite y verifica controles, labels, selects y modales.
- Verificado: test contractual y PHP lint; auditoría estricta de la vista en cero, módulo 404 → 368 sin rebaseline. Smoke autenticado/visual pendiente.
- Siguiente paso exacto: revisar `modules/gob_presupuestos/views/catalogo.php` (14 campos estrictos en auditoría actual), callers, acciones/permisos y overlays antes de cambiar; mantener los contratos de precios y selección. Excluir `modules_lab/` y `docker/`.

## Relevo 2026-09-24 — detalle y ciclo CorePines

- Hecho: `views/presupuesto_detalle.php` adopta CoreForm/CoreSelect/CoreButton/CoreSelectable en sus controles, acciones y navegación por versiones. Los labels de edición quedaron asociados por `for`/`id`.
- Los siete overlays ahora son Modal CorePines, con diálogo etiquetado, body scrollable, cierre explícito/Escape, foco inicial y retorno. `Object.create($data)` conserva el prototipo reactivo del componente host al portalizar; `tools/pines_alpine_portal_runtime_test.js` lo prueba sobre Alpine real en JSDOM. El backdrop no descarta formularios.
- Se conservan endpoints y payloads de capítulo/partida, simulación, comparación, banco y preview de envío, además de target `#main-content`/swap `innerHTML`. Render de contrato SQLite, runtime modal, guardas JS/Alpine y auditoría focal pasan; detalle sin hallazgos estrictos y módulo 448 → 404, sin rebaseline. Falta smoke autenticado/visual.
- Continuación aplicada en `plantillas.php`; véase el relevo superior para el resultado y el siguiente objetivo.

## Relevo 2026-09-24 — formulario principal UIX

- Hecho: `views/presupuesto_form.php` normaliza campos visibles, botones y paso activo con CoreForm/CoreSelect/CoreButton/CoreSelectable. Clientes es buscable; enums y unidades conservan un select nativo. No se tocaron acciones, permisos ni backend.
- Contrato: se preservan los hidden (`id`, `client_id`, `tipo_obra`, `origen`, `valido_hasta`, `plantilla_id`, `superficie_m2`, `notas`, porcentajes, `estado`, `estructura`) y `gobp_pre_save` con target `#main-content`/swap `innerHTML`.
- Verificación: test de contrato, PHP lint, guardas de JS/Alpine y auditor focal pasan; vista en cero campos/botones/seleccionados estrictos. Total módulo 521 → 448, sin rebaseline. Falta smoke visual/autenticado.
- Límite: la calculadora y el precio IA siguen como overlays locales. CorePines mueve la raíz a `body`, lo que pierde el contexto Alpine heredado de `goPreForm`; no migrarlos sin separar/teleportar estado de forma probada.
- Siguiente paso exacto: releer índice/contrato y revisar `modules/gob_presupuestos/views/presupuesto_detalle.php` (19 hallazgos estrictos según el auditor), empezando por sus campos/acciones y modales, preservando operaciones, permisos, nombres, targets/swap y colores con significado de procedencia. Excluir `modules_lab/` y `docker/`.


## Relevo 2026-09-21 — Alpine en fragmentos HTMX

- Hecho: llamada a `gobAlpine()` en las vistas con `x-data`: banco_precios, catalogo, plantillas, presupuesto_detalle, presupuesto_form.
- Límite: probado con arnés (render de vistas + arnés de `gobAlpine` en Node con DOM/Alpine simulados); falta confirmarlo a ojo en el CRM real.
- Siguiente paso exacto: abrir las vistas afectadas en el CRM y comprobar que la consola queda limpia y los modales abren.

## Relevo 2026-09-11 — alineación con el core (segunda pasada hecha)

- Hecho: barrido de conformidad (guard, endpoints públicos, hooks IA, manifiesto, docs) y segunda pasada (piel a primitivas del core, `data-fragment-script`, `nxConfirm()`, carpetas de negocio fuera del paquete); detalle en `CHANGELOG.md` y en la sección «Alineación con el contrato del core» de `README.md`.
- Siguiente paso exacto: **comprobar a ojo en el CRM real** que botones, campos y etiquetas migrados a las primitivas se ven bien (mismo alto que los del core; si un campo sale a ancho completo donde antes era estrecho, pedir `width = 'auto'`), y ejecutar desde la raíz del core `php scripts/validate_module_manifests.php` y `php scripts/audit_module_ui_primitives.php gob_presupuestos`; el techo de UI no debe subir. Después, atacar las desviaciones listadas en el README por tipo y fichero.
