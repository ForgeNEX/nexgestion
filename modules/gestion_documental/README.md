# Gestión Documental (Módulo Externo) · v1.0.0

## 1) Objetivo
`Gestión Documental` (slug `gestdoc`) es un módulo portable de gestión documental **genérico multi-negocio**, basado en **expedientes por cliente**, organizados por **tipos de operación configurables**, cada uno con su **flujo de fases** y un **checklist por fase** con ítems obligatorios u opcionales.

Regla central del módulo: **un expediente no puede avanzar de fase hasta que todos los ítems obligatorios del checklist de su fase actual (y de las fases intermedias que salte) estén validados**. Retroceder de fase es libre.

Alcance funcional:
- Tipos de operación: 1 flujo base **General** (Apertura → En curso → Revisión → Cerrado) + **flujos personalizados ilimitados** creados desde Ajustes (con fases copiadas de un flujo existente, un set básico o vacías). Esto permite adaptar el módulo a cualquier sector (gestoría, despacho, taller, distribución, consultoría…) sin tocar código.
- Fases por tipo: crear, renombrar, color, reordenar (↑/↓), eliminar (las de sistema no). Fase final (`is_final`) → el expediente pasa a COMPLETADO automáticamente; salir de ella lo reactiva.
- Checklist de plantilla por (tipo, fase) con ítems **obligatorios/opcionales**, editable inline desde Ajustes; se materializa al crear el expediente y se puede re-sincronizar después.
- Ficha de expediente con 14 pestañas funcionales: Estado (KPIs), Checklist (con documentos adjuntos por ítem y vencimientos), Resumen (asunto, cliente, honorarios, anticipo/formalización, exclusividad, valoración estimada, campos personalizados editables, notas), Visitas (citas/reuniones/entregas), Firmas (con ciclo de estado), Documentos, Colaboradores, Galería, Alertas, Timeline, Vinculados, Financiero (simulador + gráfico), Notificaciones, Historial.
- Panel con Lista + Kanban (drag & drop con validación server-side del bloqueo de checklist), búsqueda avanzada y actividad.
- Kanban «Todos los tipos»: columnas = fases genéricas (`operacion_tipo='ALL'`, configurables) o fallback a las de General; los expedientes cuya fase no coincide con ninguna columna aparecen en la columna capturadora **«Otras fases»** (nunca se ocultan).
- Integración en ficha de cliente y proveedor de eventos de calendario por vencimientos.

---

## 2) Estructura del módulo
Ruta base: `modules/gestdoc`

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
Todas las tablas se auto-crean/actualizan en runtime desde `views/_helpers.php` (`gd_bootstrap_schema`) además de los SQL de instalación.

| Tabla | Contenido |
|---|---|
| `mod_gestdoc_expedientes` | Expediente: cliente, tipo, tamaño, estado (`ACTIVO/PAUSADO/BLOQUEADO/COMPLETADO`), `current_phase`, datos del asunto, honorarios, anticipo, formalización, valoración estimada, exclusividad, responsables. |
| `mod_gestdoc_phases` | Fases por `operacion_tipo` (slug, label, color, orden, `is_final`, `is_system`, `visible`). Las genéricas usan `operacion_tipo='ALL'`. |
| `mod_gestdoc_custom_flows` | Tipos de operación personalizados (slug, label, orden, visible). |
| `mod_gestdoc_templates` | Checklist de plantilla por (tipo, fase, item_key) con `obligatorio`. |
| `mod_gestdoc_expediente_items` | Ítems materializados por expediente (fase, obligatorio, `estado_item`: pendiente/entregado/validado/rechazado, vencimiento, observaciones). |
| `mod_gestdoc_item_media_links` | N:M ítem ↔ `core_media`. |
| `mod_gestdoc_phase_history` | Auditoría de cambios de fase (from/to, decision, notas, usuario). |
| `mod_gestdoc_visitas` / `mod_gestdoc_firmas` / `mod_gestdoc_notas` | Visitas/citas, procesos de firma (estado + firmantes JSON), notas/alertas. |
| `mod_gestdoc_settings` / `mod_gestdoc_sections` / `mod_gestdoc_custom_fields` / `mod_gestdoc_custom_values` | Ajustes clave-valor, secciones del Resumen, campos personalizados y sus valores por expediente. |

### Columnas de `mod_gestdoc_expedientes` tras la generalización (v1.0.0)

| Columna nueva | Columna anterior (DocuInmo) | Notas |
|---|---|---|
| `asunto_ubicacion` | `property_address` | Ubicación/referencia del objeto del expediente (ya no exclusivo de inmuebles). |
| `asunto_localidad` | `property_city` | |
| `asunto_ref` | `property_ref` | Referencia externa libre. |
| `asunto_valor` | `property_price` | Importe/valor del asunto. |
| — (eliminada) | `property_catastral` | Referencia catastral: específica de inmuebles, eliminada. |
| — (eliminada) | `property_m2`, `property_rooms`, `property_baths`, `property_year`, `property_orientation`, `property_status`, `property_parking`, `property_storage` | Campos fijos de vivienda: eliminados. Úsense **campos personalizados** (`mod_gestdoc_custom_fields`) si un negocio concreto los necesita. |
| `commission_percent`, `commission_fixed`, `commission_invoiced`, `commission_paid` | (sin cambio) | Honorarios: genérico, aplica a cualquier negocio de servicios. |
| — (eliminada) | `mortgage_status`, `mortgage_entity` | Hipoteca: no generaliza a otros negocios, eliminada. |
| `anticipo_amount` | `arras_amount` | Anticipo/depósito/señal — concepto ampliamente aplicable (no solo compraventa). |
| `anticipo_deadline` | `arras_deadline` | |
| `formalizacion_responsable` | `notary_name` | Responsable de la formalización/cierre (notario, gestor, responsable interno…). |
| `formalizacion_lugar` | `notary_address` | Lugar de formalización. |
| `formalizacion_fecha` | `notary_date` | Fecha de formalización/cierre. |
| `valuation_estimated`, `valuation_notes` | (sin cambio de nombre) | Solo cambia el label visible: «Valoración estimada» (antes «Valoración de mercado»). |
| `exclusivity_start`, `exclusivity_end`, `exclusivity_months` | (sin cambio) | Exclusividad: genérica (proveedores, distribución, representación…). |
| `notas`, `responsable_*_user_id`, `created_by`, `created_at`, `updated_at` | (sin cambio) | |

La sección del Resumen antes llamada **«Arras y Notaría»** (slug `arras`) pasa a **«Anticipo y formalización»** (slug `anticipo`). La sección **«Datos del inmueble»** (slug `datos`) pasa a **«Datos del asunto»**.

---

## 5) Regla de negocio central: bloqueo de fase
Implementada en `actions/advance_phase.php` (sin cambios de lógica respecto a la versión anterior, solo renombrado mecánico de prefijos):

1. La fase destino debe pertenecer al flujo del tipo del expediente **o** ser genérica (`ALL`).
2. **Avance dentro del flujo** (índice destino > actual): exige `estado_item='validado'` en todos los ítems `obligatorio=1` de la fase actual **y** de las fases intermedias que se salten. El error devuelve los nombres de los ítems pendientes.
3. **Retroceso** dentro del flujo: libre (corrección de errores).
4. Movimiento hacia/desde una fase genérica: exige completar la fase actual.
5. Fase final (`is_final=1`) → `estado='COMPLETADO'`; salir de una final → `estado='ACTIVO'`.
6. Todo cambio queda en `mod_gestdoc_phase_history`.

El mismo camino se usa desde el modal «Cambiar fase» de la ficha y desde el drag & drop del kanban (que revierte la card y muestra el error si el servidor rechaza).

---

## 6) Configuración (vista `gestdoc_ajustes`)
1. **Tipos de operación, fases y checklist** (sección principal):
   - «+ Añadir tipo» crea un flujo personalizado eligiendo sus fases iniciales (copiar de un flujo base, set básico de 4 fases, o vacío).
   - Cada tipo es un acordeón: visibilidad, renombrar/eliminar (solo personalizados), «+ Fase».
   - Cada fase es un sub-acordeón: editar label/color, reordenar, eliminar, y su **editor de checklist** (añadir/editar/eliminar ítems, marcar obligatorio/opcional, orden).
   - Eliminar una fase o un flujo limpia también sus plantillas (y se bloquea si hay expedientes usándolos).
2. **Fases genéricas del Kanban**: columnas compartidas para la vista «Todos los tipos» (crear, editar, reordenar por drag, visibilidad).
3. **Preferencias**: vista por defecto (kanban/lista).
4. **Campos personalizados**: por entidad (expediente/cliente/asunto) y tipo (texto, número, fecha, select…); se rellenan en el Resumen del expediente.
5. **Pestañas** del panel y de la ficha (visibilidad).
6. **Secciones** de la pestaña Resumen (visibilidad + secciones propias).

La vista `gestdoc_admin` (Plantillas checklist) se mantiene como acceso clásico de consulta con selector de fase dependiente del tipo; alta y borrado de ítems se presentan solo al permiso exacto `gestdoc_admin.gestionar`.

---

## 7) Contrato de acciones (POST, resumen)
Todas devuelven `['ok'=>true,'message'=>…]` o `['ok'=>false,'error'=>…]`.

| Acción | Entrada principal |
|---|---|
| `create_expediente` | `client_id*`, `operacion_tipo*`, `current_phase` (se valida contra el flujo; si no pertenece se usa la primera), datos del asunto, responsables, `notas`. Redirige a la ficha creada. |
| `update_expediente` | `id*` + whitelist de columnas (asunto, honorarios, anticipo, formalización, valoración, exclusividad, notas, responsables). Solo actualiza campos presentes en el POST — los checkboxes llevan hidden `value="0"`. |
| `update_expediente_status` | `id*`, `estado*` (ACTIVO/PAUSADO/BLOQUEADO/COMPLETADO). |
| `delete_expediente` | `id*`. Borra en cascada y re-renderiza el panel. |
| `advance_phase` | `id*`, `current_phase*` (destino), `notas`, `decision`. Aplica la regla de bloqueo (§5). |
| `create_check_item` / `toggle_check_item` / `delete_check_item` | Ítems del expediente. `toggle_check_item` actualiza los campos presentes: `estado_item`, `vencimiento_at`, `obligatorio`, `observaciones`. |
| `sync_template_items` | `expediente_id*`. Añade los ítems de plantilla que falten (idempotente). |
| `item_media_add` | `item_id*`, `file_name*`. Alta en `core_media` + vínculo. |
| `attach_media_to_item` / `detach_media_from_item` | `item_id*`, `media_id*`. Valida existencia; SQL portable. |
| `custom_value_save` | `expediente_id*`, `cf[<field_id>]=valor`. |
| `visita_save` / `visita_delete` | Visitas/citas (fecha, visitante, interés LOW/MID/HIGH, feedback). |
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
- Uninstall: `db/uninstall.*.sql` (borra todas las tablas `mod_gestdoc_*`).

Además, `views/_helpers.php` auto-crea/actualiza el esquema en caliente (columnas nuevas, tabla `custom_flows`, ensanchado de VARCHAR en MySQL) y siembra por defecto:
- El flujo **`GENERAL`** ("General") con 4 fases: `APERTURA` → `EN_CURSO` → `REVISION` → `CERRADO` (`is_final=1`).
- Un checklist de plantilla neutro para `GENERAL`:
  - Apertura: «Documento identificativo del cliente» (obligatorio), «Contrato/acuerdo firmado» (obligatorio).
  - En curso: «Documentación de soporte» (opcional).
  - Revisión: «Validación interna» (obligatorio).
  - Cerrado: «Documento de cierre / factura final» (obligatorio).

El motor de "tipos de operación personalizados" (custom_flows) permite crear tantos tipos como se quiera desde Ajustes — el flujo `GENERAL` es solo el punto de partida sembrado en la instalación.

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

> Nota: estas pruebas se verificaron funcionalmente sobre la versión anterior (DocuInmo); tras la generalización a v1.0.0 se ha verificado `php -l` en todos los ficheros y una revisión manual del flujo de creación/edición, pero no hay entorno de navegador cableado en este preview para repetir la prueba end-to-end (el módulo no está registrado en el `router.php` de este workspace).

---

## 11) Guía rápida para otra IA
Orden de lectura: `manifest.json` → `db/install.sqlite.sql` → `views/_helpers.php` (esquema+helpers) → `actions/advance_phase.php` (regla central) → `views/ajustes.php` (configuración) → `views/expediente.php` y `views/panel.php`.

Checklist de no-rotura:
- Mantener el contrato array de acciones (nada de `echo` en acciones: rompe el JSON del core).
- No usar `INSERT OR IGNORE`/sintaxis solo-SQLite en acciones (deben correr en MySQL).
- Conservar la regla de bloqueo de `advance_phase` y la columna capturadora «Otras fases» del kanban.
- Checkboxes de formularios de guardado parcial siempre con hidden `value="0"` delante (evita resetear booleanos de otros bloques).
- Formularios de pestañas del expediente: llevar `&tab=<tab>` en la URL de la acción para no rebotar al dashboard.
- Los scripts de vista usan guards (`dataset.gdInit`/`window.__gestdoc…`) porque HTMX re-inyecta fragmentos.
- El módulo es intencionalmente genérico: al añadir contenido de ejemplo, evita vocabulario específico de un sector (inmobiliaria, notaría, hipoteca…); usa los campos/secciones genéricos existentes o **campos personalizados** para especializar por negocio.

## Adopción UIX

Según `modules/STACK_CORE_UI.md` (estados `adopted` / `compatible` / `legacy` / `exception`):

- CoreHero: adopted (`views/partials/module_hero.php`).
- Primitivas de piel (`ui_button_classes()`, `ui_field_classes()`, `ui_field_label_classes()`): adopted en 81 controles de vistas y en los kits compartidos (migración del 2026-09-11); `views/admin.php` adoptó 4 más el 2026-09-25; quedan 94 controles heredados bajo el trinquete de `scripts/module_ui_primitives_baseline.json`: no aumentar ni rebaselinear.
- CoreSelect: adopted en `views/admin.php` con motor nativo para sus dos enums dependientes.
- Selectores: compatible — `<select>` nativo con clases del shell.
- Overlays y confirmaciones: compatible — modales propios HTMX-safe; sin `window.confirm()`.
- Estados e insignias: compatible con Theme V2 (tonos por clase propia).
- Excepciones: gráficas (ECharts vía `CRMECharts`), arrastrar y soltar.

## Alineación con el contrato del core (2026-09-11)

Barrido contra `modules/EXTERNAL_DEV_GUIDE.md`, `modules/README.md`, `modules/INICIAR_IA.md`, `modules/CORE_CAPABILITIES.md` y `modules/STACK_CORE_UI.md` (revisión del 10-sep-2026). Sin cambios funcionales: solo lo que el core exige o recomienda.

**Verificado y conforme:** `manifest.json` (slug, `install_sql_*`/`uninstall_sql_*` por motor, ids de vista `[a-z_]` sin dígitos, `permissions` no vacíos, claves de permiso `vista.permiso` sin dígitos, `methods` en cada acción, rutas relativas a su superficie y `public_endpoints[].file` con prefijo `public/`), guard común en todas las acciones staff (método HTTP, Same-Origin en mutaciones, sesión real, módulo habilitado, acceso del grupo y permiso granular, con el slug del manifiesto), `php -l` limpio, sin rutas legacy `?module=`, sin routers ni dispatchers propios y sin aliases reservados del core.

**Cambios aplicados en este barrido:**

- Guard común (`actions/_guard.php`): obtiene el gestor con `GestorModulos::compartido($pdo, $raiz)` cuando el core lo expone (instancia compartida de la petición, sin reescanear el registro) y cae a `new GestorModulos(...)` en cores anteriores. Sin cambio funcional.


**Segunda pasada (2026-09-11) — desviaciones corregidas:**



**Tercera pasada (2026-09-11) — resto de piel, insignias y guards:**

- **Piel: 85 controles de `views/` y `mounts/` migrados en total** a las primitivas del core; se conservan las exclusiones restantes (clase condicional en PHP/Alpine o clases propias del módulo). Quedan **94** con piel a mano: deuda bajo el trinquete, no aumentar ni rebaselinear.

## Normalización UIX — plantillas de checklist (2026-09-25)

`views/admin.php` deja la consulta disponible en `.ver` y presenta los
formularios de alta/borrado solo con `gestdoc_admin.gestionar`, coincidente con
manifest y guards. Adopta CoreChoice, CoreButton y CoreSelect nativo, montado
dentro de la raíz del módulo; las rutas, fields, payloads y `hx-target` no
cambian. El test SQLite aislado es
`tools/admin_uix_contract_test.php`; auditor estricto de esta vista: 4 → 0 y
paquete 286 → 279, sin rebaseline. Smoke autenticado/visual pendiente.

**Desviaciones conocidas (documentadas, no corregidas para no alterar el módulo):**

- Marcado staff con piel escrita a mano que aún queda (ver «Segunda pasada»): deuda bajo el trinquete de UI del core; **no aumentar** la cifra de `php scripts/audit_module_ui_primitives.php gestdoc`.

**Validación antes de entregar** (desde la raíz del core): `php scripts/validate_module_manifests.php`, `php scripts/audit_public_endpoints.php`, `php scripts/audit_public_aliases.php`, `php scripts/audit_public_dispatchers.php` y `php scripts/audit_module_ui_primitives.php gestdoc`.
