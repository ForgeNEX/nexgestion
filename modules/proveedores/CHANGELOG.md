# Changelog · proveedores

## Sin cambio de versión — 2026-09-24 · historial de precios en catálogo

- `views/productos.php` codifica el historial JSON para contexto `<script>` y
  renderiza fecha, usuario, moneda y variación mediante DOM/textContent.
- Los tonos de subida/bajada de precio se declaran como acentos Theme V2
  (`danger`/`success`) en vez de colores locales.
- Sus modales de historial y actualización de precio adoptan CorePines. Se
  preservan `_hist_pp`, `update_precio`, campos, `#main-content`, filtros y
  reapertura post-HTMX desde `sessionStorage`.
- Tests de render SQLite y JSDOM con fixture hostil verifican ausencia de
  ejecución, Escape, foco/retorno, beforeSwap y handoff post-actualización.

## Sin cambio de versión — 2026-09-24 · historial y precio en perfil

- Los modales de historial y actualización de precio de `views/perfil.php`
  adoptan CorePines. El render dinámico del historial usa nodos y `textContent`;
  datos embebidos se codifican para contexto `<script>` y los argumentos inline
  para contexto JavaScript/HTML.
- Se preservan acción y payload, `#main-content`, permisos y refresco tras POST.
  Test JSDOM ejecuta el HTML SQLite real con nombre, moneda y usuario hostiles;
  render contractual y PHP lint pasan.
- Los call sites equivalentes en `views/productos.php` ya usan argumentos JSON
  seguros. Queda pendiente su propio historial precargado/renderizado y modal.

## Sin cambio de versión — 2026-09-24 · Core UI en perfil

- `views/perfil.php` normaliza campos, botones, selects, elecciones y la carga
  documental con primitivas oficiales; el input `archivo` conserva el límite de
  20 MB, la acción y el envío multipart por HTMX.
- Test contractual renderizado cubre las nueve pestañas y controles dinámicos.
  No quedan hallazgos estrictos de campos ni botones manuales en el perfil.
- Los overlays de email, edición de contacto y carga documental adoptan Modal
  CorePines. Pruebas JSDOM montan HTML real renderizado y cubren portal, foco,
  cierre explícito/Escape, retorno de foco, HTMX `beforeSwap` y conservación del input
  FilePond. Se preservan `send_email`, `update_contacto`, `upload_documento`,
  payloads, `#main-content`, `after-request` y encoding multipart.
- Pendiente revisar el historial precargado/renderizado de `views/productos.php`,
  pestaña seleccionada y tonos/insignias sin alterar estados de negocio.



## Sin cambio de versión — 2026-09-11 · tercera pasada (resto de piel, insignias y guards)

- **Piel: 169 controles de `views/` y `mounts/` migrados en total** a las primitivas del core (dos pasadas: cadenas exactas y conversor por señales de clase: variante por fondo/borde, escalón por `py-*`, ancho `auto` si no había `w-full`, familia `mono`; la geometría se conserva en el marcado; se excluyen los controles con clase condicional en PHP o Alpine y los que usan clases propias del módulo). Quedan **129** con piel a mano por esas exclusiones: deuda bajo el trinquete, no aumentar.

## Sin cambio de versión — 2026-09-11 · segunda pasada de alineación con el core

Corrección de las desviaciones que la primera pasada dejó documentadas. Sin cambios funcionales.

- **Piel: 113 controles de `views/` y `mounts/` migrados** a `ui_field_classes()` / `ui_button_classes()` / `ui_field_label_classes()` (cadenas de clases exactas → primitiva; la geometría —`mt-1`, `flex-1`, `hidden`— se queda en el marcado). Quedan **202** controles con piel a mano (tipos y variantes no mapeables mecánicamente): deuda bajo el trinquete, no aumentar.
- **13 `<script>` inline marcados con `data-fragment-script`** (patrón HTMX-safe de STACK_CORE_UI.md) en `views/` y `mounts/`.
- **Sin `window.confirm()`:** las confirmaciones pasan por `nxConfirm()` (modal `role="alertdialog"` con promesa, foco atrapado, Escape cancela) en `views/panel.php`, `views/productos.php`, `includes/ui_toolbar.php`. Los manejadores delegados usan el patrón «confirmar y reproducir el clic» (`dataset.nxConfirmed`) para no reescribir su lógica.

## Sin cambio de versión — 2026-09-11 · alineación con el contrato del core

Barrido de conformidad con la documentación del core revisada el 10-sep-2026 (EXTERNAL_DEV_GUIDE §2.1, §3.1, §6.2, §7 y checklist §8). Sin cambios funcionales.

- Guard común (`actions/_guard.php`): obtiene el gestor con `GestorModulos::compartido($pdo, $raiz)` cuando el core lo expone (instancia compartida de la petición, sin reescanear el registro) y cae a `new GestorModulos(...)` en cores anteriores. Sin cambio funcional.
- Endpoints públicos autocontenidos (`public/status.php`): el bootstrap busca primero `<raíz>/db.php` del core real y solo después `modules/db.php`, que el core define como harness legado de preview y no como bootstrap válido. Al entrar por `router.php` no cambia nada.
- README: nueva sección «Alineación con el contrato del core» con lo verificado y las desviaciones pendientes, y declaración de adopción UIX por familia.
