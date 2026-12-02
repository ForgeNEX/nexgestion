# Changelog · docinmo



## Sin cambio de versión — 2026-09-11 · tercera pasada (resto de piel, insignias y guards)

- **Piel: 84 controles de `views/` y `mounts/` migrados en total** a las primitivas del core (dos pasadas: cadenas exactas y conversor por señales de clase: variante por fondo/borde, escalón por `py-*`, ancho `auto` si no había `w-full`, familia `mono`; la geometría se conserva en el marcado; se excluyen los controles con clase condicional en PHP o Alpine y los que usan clases propias del módulo). Quedan **115** con piel a mano por esas exclusiones: deuda bajo el trinquete, no aumentar.
- **Guard con degradación controlada fuera del core:** si no existen `<raíz>/db.php` ni `auth.php` (harness de preview) solo valida el método HTTP; en producción el bloque no se ejecuta.

## Sin cambio de versión — 2026-09-11 · segunda pasada de alineación con el core

Corrección de las desviaciones que la primera pasada dejó documentadas. Sin cambios funcionales.

- **Piel: 52 controles de `views/` y `mounts/` migrados** a `ui_field_classes()` / `ui_button_classes()` / `ui_field_label_classes()` (cadenas de clases exactas → primitiva; la geometría —`mt-1`, `flex-1`, `hidden`— se queda en el marcado). Quedan **153** controles con piel a mano (tipos y variantes no mapeables mecánicamente): deuda bajo el trinquete, no aumentar.

## Sin cambio de versión — 2026-09-11 · alineación con el contrato del core

Barrido de conformidad con la documentación del core revisada el 10-sep-2026 (EXTERNAL_DEV_GUIDE §2.1, §3.1, §6.2, §7 y checklist §8). Sin cambios funcionales.

- Guard común (`actions/_guard.php`): obtiene el gestor con `GestorModulos::compartido($pdo, $raiz)` cuando el core lo expone (instancia compartida de la petición, sin reescanear el registro) y cae a `new GestorModulos(...)` en cores anteriores. Sin cambio funcional.
- README: nueva sección «Alineación con el contrato del core» con lo verificado y las desviaciones pendientes, y declaración de adopción UIX por familia.

## Sin cambio de versión — 2026-09-24 · expediente UIX/CorePines

- `views/expediente.php` adopta primitivas CoreForm/CoreChoice/CoreSelect,
  CoreButton, CoreBadge/Theme V2 y CoreSelectable para navegación por pestañas.
- El diálogo de cambio de fase pasa a CorePines Modal. Se elimina el listener
  global que quedaba asociado al fragmento retirado tras un swap HTMX; CoreSelect
  y CorePines montan idempotentemente en el fragmento nuevo.
- Se conservan actions, permisos, nombres de campos, parciales, hidden `0` de
  booleanos y parámetros `tab`. Añadida prueba contractual focal. La vista queda
  en cero desvíos estrictos; censo DocuInmo 295 → 211, sin rebaseline. Smoke
  visual autenticado pendiente.

## Sin cambio de versión — 2026-09-24 · ajustes UIX y despacho

- `views/ajustes.php` adopta CoreForm/CoreChoice/CoreSelect, botones e
  insignias core, tonos semánticos y montaje CoreSelect acotado al fragmento.
  La configuración queda en solo lectura si el grupo no tiene
  `docuinmo_ajustes.gestionar`; no se muestran controles de mutación.
- Se corrigieron dos formularios que despachaban actions declaradas bajo
  `docuinmo_admin` desde `docuinmo_ajustes`: se declaran aliases POST en el
  manifiesto y se preserva `docuinmo_admin.gestionar` sin ampliar permisos.
- La prueba SQLite focal verifica render normal, edición y lectura, rutas y
  permisos de actions, nombres/scopes, primitives, HTMX y orden del hidden
  `obligatorio=0`. Auditor de la vista sin hallazgos estrictos; censo del
  módulo 211 → 130, sin rebaseline. Smoke visual autenticado pendiente.

## Sin cambio de versión — 2026-09-24 · panel UIX, permisos y filtros

- `views/panel.php` adopta CoreForm/CoreSelect nativo, CoreButton,
  CoreSelectable, CoreBadge/Theme V2 y CoreStates para listas vacías,
  actividad y errores. Los accesos a crear/configurar y el drag-and-drop se
  limitan por permisos; la consulta mantiene navegación fallback y filtros.
- El movimiento Kanban envía a la ruta `docuinmo_expediente/advance_phase`
  declarada en el manifiesto. El filtro de antigüedad ahora compara umbrales
  numéricos correctamente en SQLite y MySQL. Errores técnicos quedan en el
  log del servidor y la respuesta no revela trazas.
- `tests/docuinmo_panel_ui_contract_test.php` valida 32 contratos en SQLite
  in-memory. PHP lint, pruebas vecinas de DocuInmo, contratos de CoreForm/
  CoreField, runtime CoreSelect, guarda de JS de fragmentos y `git diff
  --check` pasan. Panel sin desvíos estrictos de campo/botón/insignia;
  auditor del paquete 88, sin rebaseline. Smoke visual autenticado pendiente.

## Sin cambio de versión — 2026-09-24 · administración de plantillas

- `views/admin.php` declara CoreChoice para `obligatorio` (manteniendo el
  `hidden=0` previo), CoreSelect nativo para tipo/fase, CoreButton y tonos
  semánticos de estado. El listener existente conserva su guard de init y
  monta CoreSelect acotado a la raíz del módulo.
- Solo los grupos con `docuinmo_admin.gestionar` ven el formulario de alta y
  el borrado; usuarios con permiso `ver` siguen consultando la plantilla. No
  se modifican manifest, handler, permiso de action, ruta ni payload.
- `tests/docuinmo_admin_ui_contract_test.php` pasa 15 contratos en SQLite
  in-memory. Lint PHP, prueba focal y diff-check pasan; auditor sin hallazgos
  estrictos en la vista y 74 en el paquete actual, sin rebaseline. Smoke visual
  autenticado pendiente.

## Sin cambio de versión — 2026-09-24 · alta de expediente y CoreSelect

- `views/nuevo.php` adopta CoreButton, CoreSelect en sus seis selectores y
  acentos Theme V2 para feedback/permisos. Los catálogos de clientes y
  responsables usan el umbral PineUI adaptativo; el enum de tamaño es nativo.
- La fase dependiente usa `CoreSelect.setOptions()` tras cambiar el tipo de
  operación; el mount queda acotado a la raíz del fragmento y conserva el guard
  de inicialización. El JSON de fases aplica `JSON_HEX_*` para impedir cerrar
  el bloque `application/json` con etiquetas de dominio almacenadas.
- El formulario y sus catálogos solo se muestran a grupos con el permiso
  existente `docuinmo_panel.gestionar`; se mantienen el permiso del manifest,
  `create_expediente`, los fields/payloads y el destino HTMX.
- Pruebas focales: 18 contratos SQLite y 6 casos runtime JSDOM; también pasan
  CoreSelect live-element, guard JS/Alpine, lint y `git diff --check`. Vista sin
  hallazgos estrictos; censo actual del módulo 67, sin rebaseline. Smoke visual
  autenticado pendiente.
