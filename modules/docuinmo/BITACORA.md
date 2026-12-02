# Bitácora · docinmo

## Relevo 2026-09-11 — alineación con el core (segunda pasada hecha)

- Hecho: barrido de conformidad (guard, endpoints públicos, hooks IA, manifiesto, docs) y segunda pasada (piel a primitivas del core, `data-fragment-script`, `nxConfirm()`, carpetas de negocio fuera del paquete); detalle en `CHANGELOG.md` y en la sección «Alineación con el contrato del core» de `README.md`.
- Siguiente paso exacto: **comprobar a ojo en el CRM real** que botones, campos y etiquetas migrados a las primitivas se ven bien (mismo alto que los del core; si un campo sale a ancho completo donde antes era estrecho, pedir `width = 'auto'`), y ejecutar desde la raíz del core `php scripts/validate_module_manifests.php` y `php scripts/audit_module_ui_primitives.php docinmo`; el techo de UI no debe subir. Después, atacar las desviaciones listadas en el README por tipo y fichero.

## Relevo 2026-09-24 — Expediente UIX/CorePines

- `views/expediente.php` adopta CoreForm/CoreChoice, CoreSelect, CoreButton,
  CoreBadge/Theme V2, CoreSelectable y CorePines Modal. Se corrige el montaje
  del modal tras HTMX: ya no persiste un listener global vinculado al nodo viejo.
- Se preservan actions/permisos y todos los nombres POST, formularios parciales,
  campos ocultos `0`, `tab=...` y formatos CoreDatepicker. Los cambios de fase
  mantienen destino/notas; el modal gana foco inicial, Escape y limpieza core.
- La prueba focal verifica 19 contratos; PHP lint, runtime CorePines/CoreSelect,
  guarda JS/Alpine y diff-check pasan. El auditor deja cero desvíos estrictos
  en esta vista. Censo del módulo 295 → 211, sin tocar baseline. Deuda
  cromática aún pendiente; no hubo smoke autenticado/visual.

Siguiente paso exacto: inspeccionar permisos, acciones, campos y lifecycle de
`views/ajustes.php` (archivo limpio; auditor: 28 campos, 27 botones, 5
insignias y 21 cromáticos) antes de normalizarlo. Preservar otros cambios
concurrentes y no cambiar la línea base.

## Relevo 2026-09-24 — Ajustes UIX y despacho

`views/ajustes.php` adopta CoreForm/CoreChoice/CoreSelect, `ui_button_classes()`
y `ui_badge_classes()`/Theme V2. CoreSelect se monta dentro del fragmento tras
HTMX. Para grupos de solo lectura, la vista conserva los valores pero no ofrece
formularios ni controles de mutación.

Se verificó un defecto funcional: dos formularios enviaban
`docuinmo_ajustes/save_template_item` y `delete_template_item`, aunque el
manifiesto solo declaraba esas actions bajo `docuinmo_admin`; el router exacto
view/action las rechazaba. Se añaden aliases POST en Ajustes con el mismo
handler y permiso original `docuinmo_admin.gestionar`; no se cambian handlers
ni permisos.

`tests/docuinmo_ajustes_ui_contract_test.php` pasa en SQLite in-memory y cubre
modo normal, edición/drag, solo lectura, primitivas, payloads y despacho. El
auditor marca cero hallazgos estrictos en la vista y 130 en el módulo (211
antes), sin rebaseline. Sin smoke autenticado/visual.

Siguiente paso exacto: leer callers, permisos, contrato UIX y pruebas de
`modules/docuinmo/views/panel.php`, clasificar las detecciones del auditor y
normalizar solo incumplimientos confirmados. Preservar cambios concurrentes y
excluir `modules_lab/` y `docker/`.

## Relevo 2026-09-24 — Panel UIX, permisos y filtros

- `views/panel.php` adopta CoreForm/CoreSelect nativo, CoreButton,
  CoreSelectable, CoreBadge/Theme V2 y CoreStates; los perfiles de lectura no
  reciben acciones de mutación ni cards arrastrables. Se conserva la lista
  híbrida existente y su navegación por HTMX.
- El DnD ahora despacha `docuinmo_expediente/advance_phase`, declarado por el
  manifest, y se conserva el payload `id`/`current_phase`. Los filtros de edad
  usan expresiones MySQL/SQLite con casteo explícito del umbral; el bug quedó
  reproducido en SQLite, donde el binding string causaba comparación de tipos
  y resultados incorrectos. El catch registra detalles en servidor y muestra
  CoreStates genérico al usuario.
- `tests/docuinmo_panel_ui_contract_test.php`: 32 contratos sobre SQLite
  in-memory. Lint, pruebas DocuInmo vecinas, CoreForm/CoreField, CoreSelect,
  guard JS de fragmentos y diff-check pasan. Auditor focal: sin hallazgos
  estrictos de campo/botón/insignia; auditor total 88, sin rebaseline. No hubo
  smoke autenticado/visual.

Siguiente paso exacto: inspeccionar callers, permisos y markup de
`modules/docuinmo/views/admin.php` (un campo y tres botones estrictos restantes
según el auditor) y normalizar únicamente esas desviaciones confirmadas.
Preservar manifiesto, consultas y nombres de campos; excluir `modules_lab/` y
`docker/`.

## Relevo 2026-09-24 — Administración de plantillas

`views/admin.php` adopta CoreChoice para `obligatorio`, CoreSelect nativo para
operación/fase, CoreButton y CoreBadge semántico; mantiene hidden `0` antes de
checkbox, y el listener de fases con guard idempotente. El acceso de consulta
sigue mostrando plantillas; alta/borrado aparecen solo con
`docuinmo_admin.gestionar`, el permiso que ya protegen las actions. Sin cambios
en rutas, manifest, handlers ni payloads.

`tests/docuinmo_admin_ui_contract_test.php` pasa 15 contratos en SQLite
in-memory. PHP lint, prueba focal, auditor estricto y diff-check pasan. La vista
queda sin hallazgos estrictos; el censo total actual es 74, sin rebaseline.
Smoke visual autenticado pendiente.

Siguiente paso exacto: inspeccionar callers, actions, permisos y markup de
`modules/docuinmo/views/nuevo.php` (tres botones estrictos restantes según el
auditor) y corregir solo desviaciones confirmadas. Preservar `create_expediente`,
su permiso, fields, payload, navegación HTMX y formularios; excluir
`modules_lab/` y `docker/`.

## Relevo 2026-09-24 — Alta de expediente / CoreSelect

`views/nuevo.php` adopta CoreButton, CoreSelect en los seis selects y feedback
Theme V2 accesible. Clientes y responsables usan búsqueda PineUI adaptativa;
el enum corto de tamaño fuerza motor nativo. El selector dependiente de fase
actualiza mediante `CoreSelect.setOptions()` y conserva el select nativo como
fuente de `FormData`. El montaje y el listener permanecen ligados al fragmento,
con guard de inicialización. La serialización JSON de flujos usa `JSON_HEX_*`.

El formulario y los catálogos solo aparecen con `docuinmo_panel.gestionar`;
vista, action, permiso, fields, payload y destino HTMX permanecen iguales. Las
pruebas `docuinmo_nuevo_ui_contract_test.php` (18 contratos) y
`docuinmo_nuevo_runtime_test.js` (6 casos) pasan junto con CoreSelect runtime y
guard JS/Alpine. La vista queda en cero hallazgos estrictos y el censo del
módulo es 67, sin rebaseline. Sin smoke visual autenticado.

Siguiente paso exacto: reauditar el ranking global de primitivas, cruzarlo con
los archivos modificados del worktree y elegir el mayor lote estricto que esté
limpio en Git. Inspeccionar sus callers/acciones/contratos antes de editar;
preservar todo trabajo concurrente y excluir `modules_lab/` y `docker/`.
