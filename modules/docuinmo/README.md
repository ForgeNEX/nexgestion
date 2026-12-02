# DocuInmo (Módulo Externo) · v0.3.0

## 1) Objetivo
`DocuInmo` es un módulo portable de gestión documental inmobiliaria basado en **expedientes por cliente**, organizados por **tipos de operación configurables**, cada uno con su **flujo de fases** y un **checklist por fase** con ítems obligatorios u opcionales.

Regla central del módulo: **un expediente no puede avanzar de fase hasta que todos los ítems obligatorios del checklist de su fase actual (y de las fases intermedias que salte) estén validados**. Retroceder de fase es libre.

Alcance funcional:
- Tipos de operación: 5 base (Compra, Venta, Inquilino, Propietario, Inversión Holders) + **flujos personalizados ilimitados** creados desde Ajustes (con fases copiadas de un flujo existente, un set básico o vacías).
- Fases por tipo: crear, renombrar, color, reordenar (↑/↓), eliminar (las de sistema no). Fase final (`is_final`) → el expediente pasa a COMPLETADO automáticamente; salir de ella lo reactiva.
- Checklist de plantilla por (tipo, fase) con ítems **obligatorios/opcionales**, editable inline desde Ajustes; se materializa al crear el expediente y se puede re-sincronizar después.
- Ficha de expediente con 14 pestañas funcionales: Estado (KPIs), Checklist (con documentos adjuntos por ítem y vencimientos), Resumen (inmueble, cliente, honorarios, arras/notaría, exclusividad, valoración, campos personalizados editables, notas), Visitas, Firmas (con ciclo de estado), Documentos, Colaboradores, Galería, Alertas, Timeline, Vinculados, Financiero (simulador + gráfico), Notificaciones, Historial.
- Panel con Lista + Kanban (drag & drop con validación server-side del bloqueo de checklist), búsqueda avanzada y actividad.
- Kanban «Todos los tipos»: columnas = fases genéricas (`operacion_tipo='ALL'`, configurables) o fallback a las de Compra; los expedientes cuya fase no coincide con ninguna columna aparecen en la columna capturadora **«Otras fases»** (nunca se ocultan).
- Integración en ficha de cliente y proveedor de eventos de calendario por vencimientos.

---

## 2) Estructura del módulo
Ruta base: `modules/docuinmo`

- `manifest.json` — vistas, acciones, mounts, permisos.
- `actions/` — 33 acciones POST (contrato abajo).
- `db/` — install/uninstall MySQL y SQLite (idempotentes).
- `mounts/` — panel en ficha cliente + proveedor de calendario.
- `views/` — panel, expediente, nuevo, ajustes, admin + `_helpers.php`.

Archivos clave:
- `views/_helpers.php`: bootstrap idempotente de esquema (MySQL+SQLite), migración de datos legacy, catálogos, helpers de fases/plantillas/ajustes.
- `actions/_common.php`: validadores y helpers POST.
- `actions/advance_phase.php`: la regla de bloqueo por checklist (leer primero).
- `views/ajustes.php`: sección «Tipos de operación, fases y checklist» = centro de configuración.

---

## 3) Dependencias mínimas
- `$pdo` (PDO) provisto por el router del core (`router.php?view=...&action=...`).
- Tablas del core: `clients` (obligatoria), `users` (opcional), `core_media` (para adjuntos).
- HTMX en las vistas (`hx-get`, `hx-post`, `hx-target="#main-content"`).
- Función `s()` para escape (se define en `_helpers.php` si falta).
- Contrato de acciones: la acción **devuelve un array** `['ok'=>bool,'message'|'error'=>string]` sin echar nada al body. Con `HX-Request`/`Accept: text/html` el router lo usa como flash y re-renderiza la vista; si no, lo emite como JSON (así trabaja el drag & drop del kanban).

---

## 4) Modelo de datos
Todas las tablas se auto-crean/actualizan en runtime desde `views/_helpers.php` (`di_bootstrap_schema`) además de los SQL de instalación.

| Tabla | Contenido |
|---|---|
| `mod_docuinmo_expedientes` | Expediente: cliente, tipo, tamaño, estado (`ACTIVO/PAUSADO/BLOQUEADO/COMPLETADO`), `current_phase`, datos de inmueble, comisiones, hipoteca, arras, notaría, valoración, exclusividad, responsables. |
| `mod_docuinmo_phases` | Fases por `operacion_tipo` (slug, label, color, orden, `is_final`, `is_system`, `visible`). Las genéricas usan `operacion_tipo='ALL'`. |
| `mod_docuinmo_custom_flows` | Tipos de operación personalizados (slug, label, orden, visible). |
| `mod_docuinmo_templates` | Checklist de plantilla por (tipo, fase, item_key) con `obligatorio`. |
| `mod_docuinmo_expediente_items` | Ítems materializados por expediente (fase, obligatorio, `estado_item`: pendiente/entregado/validado/rechazado, vencimiento, observaciones). |
| `mod_docuinmo_item_media_links` | N:M ítem ↔ `core_media`. |
| `mod_docuinmo_phase_history` | Auditoría de cambios de fase (from/to, decision, notas, usuario). |
| `mod_docuinmo_visitas` / `mod_docuinmo_firmas` / `mod_docuinmo_notas` | Visitas, procesos de firma (estado + firmantes JSON), notas/alertas. |
| `mod_docuinmo_settings` / `mod_docuinmo_sections` / `mod_docuinmo_custom_fields` / `mod_docuinmo_custom_values` | Ajustes clave-valor, secciones del Resumen, campos personalizados y sus valores por expediente. |

---

## 5) Regla de negocio central: bloqueo de fase
Implementada en `actions/advance_phase.php`:

1. La fase destino debe pertenecer al flujo del tipo del expediente **o** ser genérica (`ALL`).
2. **Avance dentro del flujo** (índice destino > actual): exige `estado_item='validado'` en todos los ítems `obligatorio=1` de la fase actual **y** de las fases intermedias que se salten. El error devuelve los nombres de los ítems pendientes.
3. **Retroceso** dentro del flujo: libre (corrección de errores).
4. Movimiento hacia/desde una fase genérica: exige completar la fase actual.
5. Fase final (`is_final=1`) → `estado='COMPLETADO'`; salir de una final → `estado='ACTIVO'`.
6. Todo cambio queda en `mod_docuinmo_phase_history`.

El mismo camino se usa desde el modal «Cambiar fase» de la ficha y desde el drag & drop del kanban (que revierte la card y muestra el error si el servidor rechaza).

---

## 6) Configuración (vista `docuinmo_ajustes`)
1. **Tipos de operación, fases y checklist** (sección principal):
   - «+ Añadir tipo» crea un flujo personalizado eligiendo sus fases iniciales (copiar de un flujo base, set básico de 6 fases, o vacío).
   - Cada tipo es un acordeón: visibilidad, renombrar/eliminar (solo personalizados), «+ Fase».
   - Cada fase es un sub-acordeón: editar label/color, reordenar, eliminar, y su **editor de checklist** (añadir/editar/eliminar ítems, marcar obligatorio/opcional, orden).
   - Eliminar una fase o un flujo limpia también sus plantillas (y se bloquea si hay expedientes usándolos).
2. **Fases genéricas del Kanban**: columnas compartidas para la vista «Todos los tipos» (crear, editar, reordenar por drag, visibilidad).
3. **Preferencias**: vista por defecto (kanban/lista).
4. **Campos personalizados**: por entidad (expediente/cliente/inmueble) y tipo (texto, número, fecha, select…); se rellenan en el Resumen del expediente.
5. **Pestañas** del panel y de la ficha (visibilidad).
6. **Secciones** de la pestaña Resumen (visibilidad + secciones propias).

La vista `docuinmo_admin` (Plantillas checklist) se mantiene como acceso clásico de consulta con selector de fase dependiente del tipo.

---

## 7) Contrato de acciones (POST, resumen)
Todas devuelven `['ok'=>true,'message'=>…]` o `['ok'=>false,'error'=>…]`.

| Acción | Entrada principal |
|---|---|
| `create_expediente` | `client_id*`, `operacion_tipo*`, `current_phase` (se valida contra el flujo; si no pertenece se usa la primera), datos inmueble, responsables, `notas`. Redirige a la ficha creada. |
| `update_expediente` | `id*` + whitelist de columnas (inmueble, comisiones, hipoteca, arras, notaría, valoración, exclusividad, notas, responsables). Solo actualiza campos presentes en el POST — los checkboxes llevan hidden `value="0"`. |
| `update_expediente_status` | `id*`, `estado*` (ACTIVO/PAUSADO/BLOQUEADO/COMPLETADO). |
| `delete_expediente` | `id*`. Borra en cascada y re-renderiza el panel. |
| `advance_phase` | `id*`, `current_phase*` (destino), `notas`, `decision`. Aplica la regla de bloqueo (§5). |
| `create_check_item` / `toggle_check_item` / `delete_check_item` | Ítems del expediente. `toggle_check_item` actualiza los campos presentes: `estado_item`, `vencimiento_at`, `obligatorio`, `observaciones`. |
| `sync_template_items` | `expediente_id*`. Añade los ítems de plantilla que falten (idempotente). |
| `item_media_add` | `item_id*`, `file_name*`. Alta en `core_media` + vínculo. |
| `attach_media_to_item` / `detach_media_from_item` | `item_id*`, `media_id*`. Valida existencia; SQL portable. |
| `custom_value_save` | `expediente_id*`, `cf[<field_id>]=valor`. |
| `visita_save` / `visita_delete` | Visitas (fecha, visitante, interés LOW/MID/HIGH, feedback). |
| `firma_save` / `firma_delete` | Firmas. `firma_save` con `op=status` cambia el estado (`PENDIENTE→ENVIADO→COMPLETADO/RECHAZADO→PENDIENTE`). Firmantes: una línea `Nombre <email>, ROL`. |
| `nota_save` | `expediente_id*`, `tipo` (nota/alerta/aviso), `body*`. |
| `flow_save` | create (`label*`, `copy_from`), `op=update|toggle_visibility|delete`. Al crear siembra fases; al borrar limpia fases+plantillas y exige que no haya expedientes. |
| `phase_save` / `phase_delete` | create/update/move_up/move_down por (tipo, fase); delete limpia plantillas y exige que no haya expedientes en la fase. |
| `generic_phase_save` | Fases `ALL`: create/update/toggle_visibility/reorder(ids)/delete. |
| `save_template_item` / `delete_template_item` | Plantilla de checklist; `item_key` se deriva de la etiqueta si no se envía. |
| `operation_visibility_save` | `operacion_tipo*`, `visible`. Afecta a filtros y al alta de expediente. |
| `settings_view_save` / `settings_tabs_save` / `section_*` / `custom_field_*` | Preferencias, pestañas, secciones y campos personalizados. |

---

## 8) Mounts
- `client.profile.panels` → `mounts/client_panel.php`: últimos 8 expedientes del cliente con progreso + 5 próximos vencimientos.
- `calendar.providers` → `mounts/calendar_provider.php`: un evento all-day ámbar por cada ítem con `vencimiento_at` no validado dentro del mes.

---

## 9) Instalación / desinstalación
Mecanismo estándar de módulos (lee `manifest.json`):
- Install: `db/install.mysql.sql` / `db/install.sqlite.sql`.
- Uninstall: `db/uninstall.*.sql` (borra todas las tablas `mod_docuinmo_*`).
Además, `views/_helpers.php` auto-crea/actualiza el esquema en caliente (columnas nuevas, tabla `custom_flows`, ensanchado de ENUM/VARCHAR en MySQL y migración de valores legacy).

---

## 10) Pruebas funcionales (verificadas en preview)
1. Crear tipo personalizado con fases copiadas → aparece en alta de expediente y kanban.
2. Añadir checklist por fase (obligatorio/opcional) desde Ajustes.
3. Crear expediente → checklist materializado, fase inicial válida del flujo.
4. Avanzar con obligatorio pendiente → **rechazado** con nombres de ítems; validar y avanzar → OK; opcionales no bloquean.
5. Saltar fases → exige también los obligatorios intermedios. Retroceder → libre.
6. Fase final → COMPLETADO automático; salir → ACTIVO.
7. Drag & drop kanban → mismo bloqueo; card revierte con alerta si el servidor rechaza.
8. Adjuntar/desvincular documentos por ítem; galería y pestaña Documentos los muestran.
9. Campos personalizados editables; sync de plantilla; firmas con ciclo de estado; eliminar expediente vuelve al panel.
10. Ocultar un tipo de operación lo quita de filtros y alta.

---

## 11) Guía rápida para otra IA
Orden de lectura: `manifest.json` → `db/install.sqlite.sql` → `views/_helpers.php` (esquema+helpers) → `actions/advance_phase.php` (regla central) → `views/ajustes.php` (configuración) → `views/expediente.php` y `views/panel.php`.

Checklist de no-rotura:
- Mantener el contrato array de acciones (nada de `echo` en acciones: rompe el JSON del core).
- No usar `INSERT OR IGNORE`/sintaxis solo-SQLite en acciones (deben correr en MySQL).
- Conservar la regla de bloqueo de `advance_phase` y la columna capturadora «Otras fases» del kanban.
- Checkboxes de formularios de guardado parcial siempre con hidden `value="0"` delante (evita resetear booleanos de otros bloques).
- Formularios de pestañas del expediente: llevar `&tab=<tab>` en la URL de la acción para no rebotar al dashboard.
- Los scripts de vista usan guards (`dataset.diInit`/`window.__…`) porque HTMX re-inyecta fragmentos.

## Adopción UIX

Según `modules/STACK_CORE_UI.md` (estados `adopted` / `compatible` / `legacy` / `exception`):

- CoreHero: adopted (`views/partials/module_hero.php`).
- Primitivas de campo, elección, acción e insignia: adoptadas en las vistas `expediente.php`, `ajustes.php`, `panel.php`, `admin.php` y `nuevo.php` con `ui_field_classes()`, el parcial oficial `views/partials/core_form_choice.php`, `ui_button_classes()` y `ui_badge_classes()`/Theme V2.
- Selectores: las vistas de DocuInmo adoptan CoreSelect sobre el `<select>` fuente; enums cortos usan motor nativo y catálogos grandes de clientes/responsables conservan la búsqueda PineUI adaptativa. En `nuevo.php`, los flujos dependientes actualizan fases mediante `CoreSelect.setOptions()`.
- Overlays: el cambio de fase en `views/expediente.php` usa CorePines Modal, montaje idempotente tras swaps, foco inicial y cierre contractual; otras vistas quedan pendientes.
- Estados e insignias: `views/panel.php` adopta CoreStates; `expediente.php`, `ajustes.php`, `admin.php` y `nuevo.php` consumen acentos semánticos Theme V2 para estados de dominio y feedback.
- Excepciones: gráficas (ECharts vía `CRMECharts`), arrastrar y soltar.

`views/ajustes.php` usa CoreSelect montado de forma idempotente en su fragmento HTMX.
La edición conserva operaciones, names, scopes, hidden `obligatorio=0` y payload
de drag-and-drop. Las dos acciones de checklist de `docuinmo_admin` tienen
alias POST declarados para la vista de Ajustes, sin relajar el permiso
`docuinmo_admin.gestionar`. Las acciones de configuración se ocultan para el
grupo con acceso de solo lectura; se muestra la configuración como texto.

`views/panel.php` también adopta CoreSelect nativo, CoreForm, CoreButton,
CoreSelectable, CoreBadge/Theme V2 y CoreStates. Las acciones visibles respetan
los permisos granulares de Crear, Ajustes y avance de fase; los perfiles de
consulta no reciben cards arrastrables ni el listener de movimiento. El fetch
de avance usa el par `view=docuinmo_expediente&action=advance_phase` que declara
el manifiesto. El Kanban drag-and-drop sigue siendo excepción de dominio. La
lista híbrida conserva su contrato actual, sin migración a CoreList v2 ni
cambios de orden/paginación.

Los filtros de antigüedad tienen expresiones por motor y castean explícitamente
el umbral numérico para la comparación SQLite/MySQL. Las excepciones se
registran en servidor y se presentan con un estado genérico CoreStates, sin
exponer ruta, SQL ni stack trace.

Auditor UIX de `docuinmo` después de normalizar `views/expediente.php` y
`views/ajustes.php`: 130 hallazgos en el paquete; ambas vistas quedan sin
desvíos estrictos y mantienen deuda cromática de dominio/legacy. No se
actualizó la baseline.

Auditor después de normalizar también `views/panel.php`: 88 hallazgos actuales
del paquete, sin desvíos estrictos de campo/botón/insignia/selección en esa
vista. Persisten dos avisos de interpolación del auditor sobre clases completas
de cursor condicionales del Kanban y deuda estricta en `views/admin.php` y
`views/nuevo.php`; no se rebaselineó. La prueba
`tests/docuinmo_panel_ui_contract_test.php` cubre 32 contratos en SQLite
in-memory, incluidos permisos, filtros, route/action del drag, primitivas y
errores seguros. Smoke autenticado/visual pendiente.

Continuación: `views/admin.php` ya usa CoreChoice, CoreSelect nativo,
CoreButton, CoreBadge semántico y feedback accesible. El modo de consulta sigue
mostrando plantillas, pero solo `docuinmo_admin.gestionar` ve acciones de alta
y borrado, como exige el permiso de las actions; rutas y payloads no cambian.
`tests/docuinmo_admin_ui_contract_test.php` valida 15 contratos SQLite. En la
auditoría actual esa vista no tiene hallazgos estrictos; el paquete marca 74
hallazgos totales y `views/nuevo.php` conserva los tres botones estrictos. Sin
rebaseline ni smoke autenticado/visual.

`views/nuevo.php` también adopta CoreButton, CoreSelect y Theme V2. La vista
exige el permiso existente `docuinmo_panel.gestionar` antes de consultar
clientes/usuarios o mostrar el formulario, aunque el manifiesto admita acceso
de vista `ver`; el servidor mantiene su autorización original. Los catálogos
dependientes de fase se actualizan con `CoreSelect.setOptions()`, las opciones
se serializan con flags `JSON_HEX_*` y se conservan names, selección inicial y
destino HTMX. Sus pruebas de contrato (18) y runtime (6) pasan; vista sin
hallazgos estrictos. Auditor actual del paquete: 67, baseline intacta.

## Alineación con el contrato del core (2026-09-11)

Barrido contra `modules/EXTERNAL_DEV_GUIDE.md`, `modules/README.md`, `modules/INICIAR_IA.md`, `modules/CORE_CAPABILITIES.md` y `modules/STACK_CORE_UI.md` (revisión del 10-sep-2026). Sin cambios funcionales: solo lo que el core exige o recomienda.

**Verificado y conforme:** `manifest.json` (slug, `install_sql_*`/`uninstall_sql_*` por motor, ids de vista `[a-z_]` sin dígitos, `permissions` no vacíos, claves de permiso `vista.permiso` sin dígitos, `methods` en cada acción, rutas relativas a su superficie y `public_endpoints[].file` con prefijo `public/`), guard común en todas las acciones staff (método HTTP, Same-Origin en mutaciones, sesión real, módulo habilitado, acceso del grupo y permiso granular, con el slug del manifiesto), `php -l` limpio, sin rutas legacy `?module=`, sin routers ni dispatchers propios y sin aliases reservados del core.

**Cambios aplicados en este barrido:**

- Guard común (`actions/_guard.php`): obtiene el gestor con `GestorModulos::compartido($pdo, $raiz)` cuando el core lo expone (instancia compartida de la petición, sin reescanear el registro) y cae a `new GestorModulos(...)` en cores anteriores. Sin cambio funcional.


**Segunda pasada (2026-09-11) — desviaciones corregidas:**



**Tercera pasada (2026-09-11) — resto de piel, insignias y guards:**

- **Piel: 84 controles de `views/` y `mounts/` migrados en total** a las primitivas del core (dos pasadas: cadenas exactas y conversor por señales de clase: variante por fondo/borde, escalón por `py-*`, ancho `auto` si no había `w-full`, familia `mono`; la geometría se conserva en el marcado; se excluyen los controles con clase condicional en PHP o Alpine y los que usan clases propias del módulo). Quedan **115** con piel a mano por esas exclusiones: deuda bajo el trinquete, no aumentar.
- **Guard con degradación controlada fuera del core:** si no existen `<raíz>/db.php` ni `auth.php` (harness de preview) solo valida el método HTTP; en producción el bloque no se ejecuta.

**Desviaciones conocidas (documentadas, no corregidas para no alterar el módulo):**

- Marcado staff con piel escrita a mano que aún queda (ver «Segunda pasada»): deuda bajo el trinquete de UI del core; **no aumentar** la cifra de `php scripts/audit_module_ui_primitives.php docinmo`.

**Validación antes de entregar** (desde la raíz del core): `php scripts/validate_module_manifests.php`, `php scripts/audit_public_endpoints.php`, `php scripts/audit_public_aliases.php`, `php scripts/audit_public_dispatchers.php` y `php scripts/audit_module_ui_primitives.php docinmo`.
