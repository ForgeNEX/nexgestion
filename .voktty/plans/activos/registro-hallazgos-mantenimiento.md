# Registro persistente de hallazgos de mantenimiento

<!-- auditoria-planes:2026-09-08 -->
> **AUDITORIA DE PLANES - 2026-09-08**
>
> ESTADO AUDITADO 2026-09-08: **CUMPLIDO EN PARTE**. El ledger es integro y NO miente:
> verifique sus ocho fichas contra el codigo y las ocho estan realmente resueltas.
> Ejemplos verificados: `RPR-20260809-005` resuelto
> (`src/Cache/SerializedCachePayload.php:17` -> `unserialize($payload, ['allowed_classes' => false])`);
> `RPR-20260809-001/002` resueltos (`scratch_test.php` y `run_sql.php` ya no estan en la raiz
> y existen los smokes que los sustituyeron).
> PERO LOS DOS `DEFERRED` SIGUEN VIVOS Y UNO HA EMPEORADO:
> - `RPR-20260809-003`: `composer.lock` conserva EXACTAMENTE las mismas versiones un mes
>   despues: `dompdf/dompdf v2.0.8`, `aws/aws-sdk-php 3.300.0`, `phpoffice/phpspreadsheet 5.7.0`,
>   `web-token/jwt-library 4.1.6`, `guzzlehttp/psr7 2.9.0`, `mtdowling/jmespath.php 2.8.0`.
>   Ninguna se ha movido.
> - `RPR-20260809-010` EMPEORO: medía `GestorModulos` en 7.528 lineas; hoy son **7.826**.
>   `views/prospectos.php` paso de 5.785 a **5.837** y `views/tareas.php` de 5.189 a **5.244**.
>   Los monolitos crecieron ~400 lineas desde su propio diagnostico.
> - `.voktty/plans/revision/REFACTOR_MONOLITOS.md`, que este hallazgo enlaza, sigue fechado
>   el 2026-05-07, cita "~3.658 LOC" para `GestorModulos` y referencia
>   `views/gestion_facturacion.php`, un fichero QUE YA NO EXISTE.
> DESAJUSTE: el ledger no recibe hallazgos desde el 2026-08-10 pese a 30+ commits; el trabajo
> `CRMUI-*`/`MD4-*` se registra solo en `BITACORA_SESION.md`, fuera del ledger canonico.
> SIGUIENTE PASO EXACTO: registrar `RPR-20260908-024` para el cierre incondicional del
> importador de Tareas (`views/tareas.php:3064`) y reabrir `RPR-20260809-010` con los conteos
> reales 7.826 / 5.837 / 5.244.
<!-- /auditoria-planes -->

## Propósito

Este es el ledger canónico y append-only de hallazgos del programa definido en
`../../goal_de_mantenimiento.txt`. El plan activo guarda lotes/checkpoints; los
contratos de arquitectura y dominio siguen siendo dueños de las decisiones del
framework.

No borrar hallazgos cerrados, renumerar IDs ni copiar aquí listas especulativas
de coincidencias. Un patrón encontrado por búsqueda sólo se convierte en
hallazgo cuando existe evidencia, impacto y alcance reproducible.

## Estados y severidad

- Estados: `OPEN`, `IN_PROGRESS`, `RESOLVED`, `DEFERRED`, `NEEDS_REVIEW`,
  `BLOCKED`, `REQUIRES_REAUDIT`.
- Severidad: `CRITICAL`, `HIGH`, `MEDIUM`, `LOW`.
- IDs: conservar los `RPR-AAAAMMDD-NNN` del protocolo de reparaciones.

## Línea base importada

Los hallazgos `RPR-20260809-001` a `RPR-20260809-018` se originaron antes de
este ledger y conservan como fuente histórica
`barrido-reparaciones-2026-08-09.md`. `MNT-20260809-001` ya los reconcilió y
materializó aquí sólo los abiertos, diferidos o que requieren decisión; los
resueltos permanecen como resumen, sin duplicar su detalle histórico.

Decisión vigente conocida:

| IDs | Estado | Regla |
| --- | --- | --- |
| `RPR-20260809-003/004` | `DEFERRED` | Composer/NPM; auditoría futura separada, sin upgrades globales automáticos |
| `RPR-20260809-010` | `DEFERRED` | inventario de monolitos; reabrir en otro ciclo tras cerrar la superficie Usuarios, sin extracción masiva |

El resto debe confirmarse contra la fuente durante la reconciliación; no se
infiere su estado desde memoria conversacional.

## Plantilla obligatoria

```markdown
## RPR-AAAAMMDD-NNN — Título

- Status:
- Severity:
- Batch:
- Domain/surface:
- Type: stability|functional|security|data|ux-ui|accessibility|framework|modularity|performance
- Model / reasoning:
- Owner:

Problem:

Expected / actual:

Evidence and reproduction:

Root cause:

Framework decision:
- Decision: REUTILIZAR|COMPONER|EXTRAER|CREAR|EXCEPCION_JUSTIFICADA
- Existing capability/contract:
- Permission and tenant owner:

Allowed paths:

Contracts and compatibility:

Proposed resolution:

Tests required:

Verification executed:

Rollback:

Approval or external dependency:

Resolution and date:

Reference commit/diff:
```

## Reglas de cierre

- `RESOLVED` requiere causa demostrada y verificación ejecutada por el
  coordinador.
- `DEFERRED` requiere motivo, condición de reapertura y ausencia de cambio
  parcial inseguro.
- `NEEDS_REVIEW` identifica una decisión concreta; no permite mutar la zona.
- `BLOCKED` identifica una dependencia externa concreta y una forma de saber
  cuándo desapareció.
- `REQUIRES_REAUDIT` identifica qué path/contrato cambió desde qué referencia.
- Si una corrección crea o modifica una capacidad transversal, enlazar aquí el
  registro y contrato canónicos actualizados.

## Hallazgos reconciliados

| IDs | Estado tras `MNT-20260809-001` |
| --- | --- |
| `RPR-20260809-001/002` | `RESOLVED` |
| `RPR-20260809-003/004` | `DEFERRED` |
| `RPR-20260809-005–009` | `RESOLVED` |
| `RPR-20260809-010` | `DEFERRED` |
| `RPR-20260809-011` | `RESOLVED` |
| `RPR-20260809-012–018` | `RESOLVED` |
| `RPR-20260809-019` | `RESOLVED` |
| `RPR-20260809-020` | `RESOLVED` |
| `RPR-20260809-021` | `RESOLVED` |
| `RPR-20260809-022` | `RESOLVED` |
| `RPR-20260809-023` | `RESOLVED` |

## RPR-20260809-011 — adopción CorePines de modales de Usuarios

- **Status:** `RESOLVED`.
- **Severity:** `MEDIUM`.
- **Batch:** diagnosticado en `MNT-20260809-001`; invitación completada en
  `MNT-20260809-003`, perfil en `MNT-20260809-007` y eliminación en
  `MNT-20260809-008`.
- **Domain/surface:** Usuarios staff/configuración.
- **Type:** `ux-ui|accessibility|framework|modularity`.
- **Model / reasoning:** `gpt-5.6-terra`, `high`.
- **Owner:** adopción cerrada por los lotes atómicos `MNT-003/007/008`.

**Problem:** el hallazgo original quedó parcialmente obsoleto. Los diálogos de
crear/editar/ver, invitación y perfil ya usaban CorePines; eliminación mantenía
el último overlay `fixed inset-0`, backdrop y ciclo de apertura/cierre local.

**Expected / actual:** cada diálogo debe delegar foco, Escape, backdrop,
scroll-lock, portal y retorno de foco en la fachada CorePines. Actualmente
`#user-modal`, `#user-invite-modal` y `#user-profile-modal` cumplen el
contrato; `MNT-008` completó eliminación y cerró el hallazgo.

**Evidence and reproduction:** la reproducción previa identificó
`#user-delete-modal` con markup y `classList` vanilla; el contrato nuevo exige
su raíz, diálogo, cierres y apertura CorePines, y la ausencia de ese ciclo.
`usuarios_modal_contract_test.php` cubre `#user-modal` y
`usuarios_invite_modal_contract_test.php` cubre invitación; ambos pasan 6/6.

**Root cause:** las adopciones anteriores migraron el formulario principal y la
invitación, pero el inventario original no dividió los overlays restantes en
lotes atómicos.

**Framework decision:** `REUTILIZAR` CorePines Modal y CoreSelect. Invitación y
perfil se cerraron en lotes atómicos; `MNT-008` cerró eliminación. Permisos y
persistencia permanecen en el router y guards existentes.

**Allowed paths:** `views/usuarios.php`, prueba focalizada y documentación de
estado cuando se active el lote.

**Tests required:** contrato Modal, `node --check`, permisos, HTMX, foco/Escape,
smoke visual escritorio/móvil y `git diff --check`.

**Progress `MNT-20260809-003`:** `#user-invite-modal` ya consume Modal CorePines
`settings`; apertura, foco, Escape, backdrop, scroll-lock, retorno de foco y
cierre HTMX quedan delegados en la fachada. Se conservaron endpoint, campos,
permiso y CoreSelect. La regresión comenzó RED con cinco fallos y terminó 6/6
PASS; contratos relacionados, permisos, lint y sintaxis JavaScript pasan. El
smoke visual autenticado no se ejecutó. Perfil y eliminación seguían pendientes,
por lo que el hallazgo no se marca resuelto.

**Progress `MNT-20260809-007`:** `#user-profile-modal` ya consume Modal
CorePines `settings/wide`; apertura, foco, Escape, backdrop, scroll-lock y
retorno de foco quedan delegados en la fachada. Se conservaron GET
`actions/usuarios/profile.php`, credenciales `same-origin`, plantilla segura,
`textContent`, `replaceChildren()` y CalHeatmap. La regresión nueva comenzó RED
4/6 y terminó GREEN 6/6; perfil XSS, modales, listado/CoreList, lifecycle y
badges pasan. En ese checkpoint, `#user-delete-modal`, `openDeleteModal` y
`closeDeleteModal` seguían vanilla de forma intencional para `MNT-008`. El
smoke visual autenticado no se ejecutó.

**Progress `MNT-20260809-008`:** `#user-delete-modal` ya consume Modal
CorePines `settings`; backdrop, foco, Escape, portal, scroll-lock y retorno de
foco delegan en la fachada. Se preservaron formulario HTMX, id oculto,
`transferCandidates`, CoreSelect, gates de administrador/usuario actual, nombre
con `textContent`, actor y `UserLifecycleService`. La regresión comenzó RED 4/6
y terminó GREEN 6/6; contratos focales, lifecycle, listado/CoreList, lint y
sintaxis JavaScript pasan. No se ejecutó smoke visual autenticado. El hallazgo
queda `RESOLVED` el 2026-08-09.

**Rollback:** restaurar sólo la carcasa/apertura del modal correspondiente; no
tocar endpoint, campos, permisos ni transferencia backend.

**Resolution and date:** resuelto el 2026-08-09 por `MNT-20260809-008`.

**Reference commit/diff:** reauditoría sobre `3bd276b`.

## RPR-20260809-019 — datos persistidos llegan a `innerHTML` en perfil de Usuario

- **Status:** `RESOLVED`.
- **Severity:** `HIGH`.
- **Batch:** descubierto en `MNT-20260809-001`; corrección propuesta en
  `MNT-20260809-002`.
- **Domain/surface:** perfil operativo de Usuarios.
- **Type:** `security|ux-ui`.
- **Model / reasoning:** `gpt-5.6-sol`, `high`.
- **Owner:** Sol tras aprobación del lote.

**Problem:** `renderProfile()` compone un template asignado a
`profileContent.innerHTML` e interpola directamente nombre, email, grupo,
departamento, descripciones y títulos de timeline devueltos por JSON.

**Expected / actual:** el contenido persistido debe insertarse como texto o HTML
servidor confiable. `String(value)` sólo convierte el tipo y no codifica HTML,
por lo que una etiqueta/event handler persistida puede convertirse en markup al
abrir el perfil.

**Evidence and reproduction:** la comprobación focalizada que exige ausencia
del patrón falla. El origen es persistente: altas/ediciones guardan strings sin
codificación HTML —correcto para el modelo de datos— y títulos de tareas/notas
entran en el timeline; el sink está en `views/usuarios.php`. No se encontró una
CSP que convierta este sink en una defensa suficiente.

**Root cause:** una respuesta JSON correctamente autorizada se trata como HTML
confiable en vez de aplicar codificación contextual en el punto de salida.

**Framework decision:** `COMPONER` el layout con DOM estático y asignar datos
mediante `textContent`, o usar un fragmento servidor escapado si resulta más
pequeño. No crear `escapeHtml()` local ni hacer que CorePines absorba datos o
permisos. La puerta central `actions/_http_gate.php` ya exige
`usuarios.ver|configuracion_usuarios.ver` y debe preservarse.

**Allowed paths:** `views/usuarios.php`, una regresión focalizada de seguridad y
documentación de cierre. `actions/_http_gate.php` y permisos son sólo lectura
salvo evidencia nueva.

**Contracts and compatibility:** conservar CalHeatmap, estados vacío/carga/error,
JSON del endpoint, ambos contextos de Usuarios, tema, móvil y montaje HTMX.

**Proposed resolution:** eliminar las interpolaciones no confiables del sink y
demostrar que un payload con etiquetas se representa literalmente sin romper la
estructura estática.

**Tests required:** regresión con payload hostil, contrato de Usuarios,
permisos/puerta HTTP, `node --check`, smoke visual y `git diff --check`.

**Verification executed:** la regresión comenzó RED con cinco fallos y terminó
6/6 PASS. Modal Usuarios 6/6 PASS, regresiones core PASS, lint PHP de vista y
prueba PASS y ausencia focalizada de `profileContent.innerHTML` confirmada. El
smoke autenticado con CalHeatmap queda explícitamente no ejecutado.

**Rollback:** revertir renderer y prueba del lote; no hay migración ni datos.

**Approval or external dependency:** compuerta previa por seguridad `HIGH`
aprobada por el usuario al ordenar continuar; ERP quedó explícitamente fuera.

**Resolution and date:** resuelto el 2026-08-09. El renderer clona una plantilla
estática, asigna escalares mediante `textContent`, crea historial/timeline con
nodos controlados y usa `replaceChildren()` también para carga y errores. Se
preservaron JSON, autorización, CalHeatmap y los dos contextos de Usuarios.

**Reference commit/diff:** evidencia sobre `3bd276b`.

## RPR-20260810-001 — Fecha de registro visible durante el alta de Prospectos

- **Status:** `RESOLVED`.
- **Severity:** `LOW`.
- **Batch:** `MNT-20260810-001`.
- **Domain/surface:** modal principal de Prospectos, alta/edición/lectura.
- **Type:** `functional|ux-ui|framework`.
- **Model / reasoning:** `Codex`, `high`.
- **Owner:** Core Prospectos.

**Problem:** el campo `Fecha de registro` es informativo y no debe aparecer ni
recibir entrada manual durante la creación de un prospecto.

**Expected / actual:** debía permanecer oculto en alta y mostrarse con la fecha
real al editar o consultar. El HTML inicial sólo usaba la clase `hidden`, pero
el campo seguía visible dentro del modal.

**Evidence and reproduction:** la captura del alta mostró el campo visible.
`views/prospectos.php` aplicaba `classList.add('hidden')`, pero
`assets/css/core-pines.css` declara `display: grid` en
`.core-pines-modal--settings .core-pines-modal__field`, con mayor
especificidad que la utilidad `.hidden`. El input no tenía `name`, y
`actions/prospectos/create.php` no incluye `created_at` en el `INSERT`, por lo
que la base de datos ya era la fuente de verdad correcta.

**Root cause:** la utilidad `.hidden` y el atributo nativo `hidden` eran
anulados por la regla específica de los campos settings de CorePines, que
fija `display: grid`; el HTML necesitaba además una guarda CSS con prioridad.

**Framework decision:**
- **Decision:** `REUTILIZAR`.
- **Existing capability/contract:** campo readonly, `data-created-at` y
  modal CorePines existentes.
- **Permission and tenant owner:** sin cambio; permanece en Prospectos/core.

**Allowed paths:** `views/prospectos.php`, su contrato focal y documentación
canónica del lote.

**Contracts and compatibility:** conservar `create/update`, HTMX, CorePines,
fecha `created_at`, permisos y la consulta interna de la ficha.

**Proposed resolution:** declarar el wrapper con el atributo nativo `hidden`
desde el HTML, añadir en CorePines la regla
`.core-pines-modal--settings .core-pines-modal__field[hidden]` con
`display: none !important`, y alternar la propiedad sólo en
`openEditOrView()` y `openCreate()`.

**Tests required:** contrato del modal, PHP lint, regresiones Prospectos/CorePines,
`git diff --check` y smoke visual autenticado.

**Verification executed:** contrato focal y regresiones relacionadas PASS; PHP
lint y `git diff --check` PASS; `graphify update .` completado. El smoke
autenticado no se ejecutó.

**Rollback:** revertir la guarda CSS, el atributo/property `hidden` y las
aserciones de contrato; no hay
datos, migraciones, permisos ni endpoints que revertir.

**Approval or external dependency:** solicitud directa del usuario; sin
dependencia externa para el cambio de código.

**Resolution and date:** resuelto el 2026-08-10.

**Reference commit/diff:** working tree actual sobre `59d3282`.

## RPR-20260809-021 — etiquetas persistidas rompen la frontera HTML/JavaScript de Prospectos

- **Status:** `RESOLVED`.
- **Severity:** `HIGH`.
- **Batch:** descubierto en `MNT-20260809-009`; corregido en
  `MNT-20260809-010`.
- **Domain/surface:** etiquetas del listado de Prospectos.
- **Type:** `security|functional|ux-ui`.
- **Model / reasoning:** `gpt-5.6-sol`, `high`.
- **Owner:** cerrado por Sol en `MNT-20260809-010`, con revisión independiente
  Luna `high`.

**Problem:** `prospect_labels.name` es contenido persistido legítimo, pero la
vista lo serializa dentro de un `<script>` con `JSON_UNESCAPED_SLASHES` y luego
lo inserta en botones mediante un template asignado a `innerHTML`.

**Expected / actual:** el nombre debe representarse como texto. Un valor con
`</script>` conserva el terminador al serializarse y puede cerrar el bloque
ejecutable; valores con markup también llegan a `btn.innerHTML` al abrir el
asignador de etiquetas.

**Evidence and reproduction:** `actions/prospectos_etiquetas/create.php` y
`update.php` persisten el nombre sin codificación de salida, como corresponde al
modelo. La reproducción con
`</script><img src=x onerror=alert(1)>` produjo literalmente ese terminador con
los flags actuales. `views/prospectos.php` construye `prospectLabelsCatalog` en
script inline y `renderProspectTagAssignList()` interpola `tag.name` en
`btn.innerHTML`.

**Root cause:** se confunde JSON válido con JSON seguro dentro de HTML y se
vuelve a tratar un campo persistido como markup confiable.

**Framework decision:** `COMPONER` la UI con nodos estáticos y `textContent`, y
aplicar codificación contextual segura al JSON inline. No crear `escapeHtml()`
local ni sanitizar destructivamente el dato almacenado.

**Allowed paths:** `views/prospectos.php`, una regresión focal de seguridad y
documentación de cierre. Actions, router, esquema, permisos, listado, overlays
y ERP quedan en sólo lectura salvo evidencia nueva.

**Contracts and compatibility:** conservar CRUD/asignación de etiquetas,
colores hex, feedback local, filtros, CoreList y HTMX.

**Proposed resolution:** codificar el catálogo para contexto script y construir
inputs/botones/chips mediante DOM controlado, asignando nombre con
`textContent` y color validado mediante propiedad.

**Tests required:** RED/GREEN con terminador `</script>`, markup/event handler,
contratos Prospectos/CoreList, lint PHP, `node --check` y smoke autenticado.

**Verification executed:** el contrato focal comenzó RED con tres fallos y
terminó GREEN 6/6. Pasan además conversión de Prospectos, KPI Dashboard,
contratos CoreList/partials/vista, scroll, layering Modal, lint PHP, sintaxis
del script con `node --check` y `git diff --check`. La revisión independiente
confirmó la codificación de `</script>`, la normalización del color y la
ausencia de un sink persistido restante en los usos del catálogo. No se ejecutó
un smoke autenticado en navegador con una fila hostil de tenant.

**Rollback:** revertir `views/prospectos.php` y la regresión focal; no hay datos,
migraciones, actions, permisos ni endpoints que revertir.

**Approval or external dependency:** aprobado por el usuario mediante
`continua`; sin dependencia externa.

**Resolution and date:** resuelto el 2026-08-09. El catálogo reutiliza
`$labels_payload` y codificación `JSON_HEX_*` para contexto script; editor y
asignador construyen nodos DOM y asignan nombres mediante `value` o
`textContent`, sin modificar persistencia ni permisos.

**Reference commit/diff:** evidencia sobre `3bd276b`.

## RPR-20260809-022 — fallo de consulta de Prospectos se presenta como lista vacía

- **Status:** `RESOLVED`.
- **Severity:** `MEDIUM`.
- **Batch:** descubierto en `MNT-20260809-009`; corregido en
  `MNT-20260809-011`.
- **Domain/surface:** listado de Prospectos.
- **Type:** `stability|functional|data|ux-ui`.
- **Model / reasoning:** `gpt-5.6-terra`, `high`.
- **Owner:** cerrado por Terra `high` en `MNT-20260809-011`, coordinado por Sol
  y revisado por Luna `high`.

**Problem:** la consulta principal captura `PDOException`, registra el detalle y
asigna `$prospects = []` y `$prospectsTotal = 0`.

**Expected / actual:** una incidencia de datos debe mostrar un estado genérico
de error distinto de una instalación sin prospectos. Actualmente ambas rutas
renderizan el mismo vacío, ocultando fallos que pueden preceder a un 500.

**Evidence and reproduction:** el bloque `Error al listar prospectos` no
establece ningún estado de error consumido por la vista; la comprobación focal
confirmó `primary_query_collapsed_to_empty=yes` y
`explicit_error_state=no`.

**Root cause:** la vista monolítica usa arrays vacíos como fallback y como
estado de dominio sin preservar el tipo de resultado.

**Framework decision:** `REUTILIZAR` el patrón de error/vacío distinguible de
CoreList ya adoptado en Usuarios. No extraer todavía todo el SQL ni crear otro
renderer de lista.

**Allowed paths:** vista, caracterización/integración aislada y documentación;
sin cambiar esquema, router, permisos, acciones o ERP.

**Proposed resolution:** conservar un estado de carga estructurado, renderizar
mensaje genérico sin detalle PDO y mantener por separado cero resultados.

**Tests required:** fixture SQLite que fuerce error, vacío real, filtros sin
coincidencias, CoreList y `git diff --check`.

**Verification executed:** la regresión comenzó RED con cinco fallos; un guard
adicional de empty-by-columns comenzó RED con un fallo; GREEN terminó 10/10.
El fixture SQLite extrae y ejecuta el bloque primario real de la vista: un
esquema válido sin filas conserva `error=null`, mientras una base sin la tabla
`prospects` activa el mensaje genérico. Pasan conversión de Prospectos,
Dashboard KPI, CoreList/partials/vista, scroll, layering Modal, etiquetas XSS,
lint PHP, sintaxis JavaScript y `git diff --check`. La revisión independiente
Luna confirmó que no existe fuga PDO ni cambio de SQL, rutas, permisos,
actions, CoreList o JavaScript. No se ejecutó navegador/HTMX autenticado ni
tenant MySQL.

**Rollback:** revertir el estado/render de `views/prospectos.php` y la prueba
focal; no hay datos, migraciones, SQL, actions, permisos o endpoints que
revertir.

**Approval or external dependency:** aprobado por el usuario mediante
`adelante`; sin dependencia externa.

**Resolution and date:** resuelto el 2026-08-09. La consulta conserva un estado
de error explícito y genérico; el detalle PDO permanece sólo en log. La tabla
distingue error, filtros sin coincidencias e instalación vacía, y no presenta
conteos o paginación ficticios durante el fallo.

**Reference commit/diff:** evidencia sobre `3bd276b`.

## RPR-20260809-023 — familia de overlays vanilla en Prospectos

- **Status:** `RESOLVED`.
- **Severity:** `MEDIUM`.
- **Batch:** descubierto en `MNT-20260809-009`; consumidores migrados en
  `MNT-20260809-012/013/014/015/016/017`.
- **Domain/surface:** alta, etiquetas, importación, representante y seguimiento
  de Prospectos.
- **Type:** `ux-ui|accessibility|framework|modularity`.
- **Model / reasoning:** `gpt-5.6-terra`, `high`.
- **Owner:** Terra `high` en los lotes medios y Sol `high` en el modal principal;
  todos cerrados con revisión Luna `high`.

**Problem:** la vista contiene seis overlays `fixed inset-0` con apertura/cierre
`classList` local y no declara ninguna raíz Modal CorePines.

**Expected / actual:** los diálogos deben delegar portal, foco, Tab, Escape,
backdrop, scroll-lock y retorno de foco en la fachada. Los flujos actuales
repiten parcialmente ese ciclo con z-index propios.

**Evidence and reproduction:** se inventariaron
`prospect-quick-activity-modal`, `prospect-routes-modal`,
`prospects-tags-modal`, `prospect-modal`,
`prospect-quick-representative-modal` y `prospects-import-modal`, además de sus
listeners locales. El conteo inicial de raíces CorePines era cero;
`MNT-20260809-012` migró `prospects-tags-modal` y `MNT-20260809-013` migró
`prospect-quick-activity-modal`; `MNT-20260809-014` migró
`prospect-routes-modal` y `MNT-20260809-015` migró
`prospect-quick-representative-modal`; `MNT-20260809-016` migró importación y
`MNT-20260809-017` cerró el modal principal. No queda overlay vanilla en esta
familia.

**Root cause:** Prospectos evolucionó antes del contrato Modal CorePines y sus
flujos se acumularon dentro de la misma vista.

**Framework decision:** `REUTILIZAR` CorePines Modal y mantener CoreSelect,
CoreFilePond, endpoints, permisos y datos en Prospectos. Dividir un modal por
lote; no migrar la familia completa ni reducir el monolito simultáneamente.

**Allowed paths:** una carcasa modal de `views/prospectos.php`, prueba focal y
documentación por lote; sin SQL, router, acciones, permisos o ERP.

**Proposed resolution:** caracterizar primero cada flujo y migrar por riesgo,
empezando por un único modal sólo después de cerrar `RPR-021/022`.

**Tests required:** contrato CorePines, foco/Escape/backdrop, HTMX, primitive de
campo correspondiente, smoke escritorio/móvil, lint y sintaxis JavaScript.

**Progress `MNT-20260809-012`:** `#prospects-tags-modal` usa ahora Modal
CorePines `settings/wide`; portal, foco, Tab, Escape, backdrop, scroll-lock y
retorno de foco delegan en la fachada. Se conservaron CRUD, endpoints,
`reloadList`, `open_tags`, catálogo y DOM seguro. El contrato comenzó RED con
siete fallos y terminó 10/10 tras microciclos de accesibilidad; contratos
CorePines/CoreList/Prospectos, lint PHP, sintaxis JavaScript y diff check pasan.
La revisión independiente fue PASS. No se ejecutó navegador autenticado.

**Progress `MNT-20260809-013`:** `#prospect-quick-activity-modal` usa ahora
Modal CorePines `settings/wide`; la fachada gobierna foco, teclado, backdrop,
portal y scroll-lock. El formulario conserva `add_interaction`, HTMX, el
prospecto seleccionado y todos los campos/atributos CoreSelect y
CoreDatepicker. El trigger queda etiquetado y `openQuick()` copia
`data-prospect-id` antes de delegar la apertura. Se retiró sólo el ciclo
vanilla de este overlay; rutas Kanban permanece intacto. El contrato comenzó
RED con siete fallos y terminó GREEN 10/10; regresiones, lint PHP, sintaxis
JavaScript, diff check y revisión independiente pasan. No se ejecutó navegador
autenticado.

**Progress `MNT-20260809-014`:** `#prospect-routes-modal` usa ahora Modal
CorePines `settings/wide`; la fachada gobierna foco, teclado, backdrop, portal
y scroll-lock. Se conservaron `save_followup_routes`, HTMX, `routes_json`,
selectores, payload, submit/configRequest, alta, edición, quitar y drag. Las
filas estáticas y dinámicas incorporan nombre accesible y controles
Subir/Bajar, de modo que el reordenado ya no depende sólo del puntero. El
contrato comenzó RED con siete fallos y terminó GREEN 9/9; la única expectativa
temporal de MNT-013 se actualizó de vanilla a CorePines y terminó 10/10.
Regresiones, lint PHP, sintaxis JavaScript, diff check y revisión independiente
pasan. No se ejecutó navegador autenticado ni drag visual/táctil.

**Progress `MNT-20260809-015`:** `#prospect-quick-representative-modal` usa
ahora Modal CorePines `settings/wide`; la fachada gobierna foco, teclado,
backdrop, portal y scroll-lock. Se conservaron gate empresa, endpoint, POST
FormData, siete campos, selección segura, datasets, whitelist y sincronización
Tagify, CoreSelect y CoreMask. El formulario semántico permite Enter, anuncia
feedback y sólo limpia/cierra tras éxito; HTTP no-2xx o JSON inválido usan el
mensaje de dominio y mantienen los datos. El contrato comenzó RED con ocho
fallos, terminó GREEN 10/10 y el microciclo de respuesta quedó RED 1 → GREEN
11/11. Regresiones, lint PHP, sintaxis JavaScript, diff check y dos revisiones
independientes pasan. No se ejecutó navegador autenticado ni convivencia visual
real con el modal principal.

**Progress `MNT-20260809-016`:** `#prospects-import-modal` usa ahora Modal
CorePines `settings/wide`; la fachada gobierna foco, teclado, backdrop, portal
y scroll-lock, y CoreFilePond se remonta mediante su API compartida. Se
conservaron endpoint, multipart, campo y atributos del uploader. El cierre
requiere éxito HTTP y marcador DataPort positivo; los errores de negocio 2xx
permanecen visibles dentro del diálogo. El partial compartido diferencia éxito
de incidencias con semántica visual coherente. El contrato comenzó RED con
nueve fallos, terminó GREEN 10/10 y añadió un microciclo RED 1 → GREEN 10/10;
regresiones, lint PHP, sintaxis JavaScript, diff check y revisión independiente
pasan. No se ejecutó navegador autenticado ni una importación CSV real.

**Progress `MNT-20260809-017`:** `#prospect-modal` usa ahora Modal CorePines
`settings/wide` con composición accesible, grid de tres columnas y scroll
contenido. Se preservan alta/edición/lectura, create/update HTMX, relaciones,
CoreSelect, CoreTagify, CoreRichEditor, CoreMask, fallback y detalle 360. El
foco inicial cambia por modo, los controles ocultos salen del ciclo Tab y el
submit espera la sincronización del editor antes de entregar a HTMX. Contrato
focal RED 7 → GREEN final 12/12; quince regresiones, lint PHP, sintaxis
JavaScript, diff check y revisión independiente PASS. No se ejecutó navegador
autenticado ni EditorJS/HTMX real.

**Verification executed:** inventario inicial más seis consumidores GREEN. Los
seis roots declaran Modal CorePines; contratos focales y transversales, lint,
sintaxis JavaScript y revisión independiente pasan.

**Rollback:** por lote, revertir sólo la carcasa/ciclo del modal y su prueba;
no tocar datos, endpoints, permisos ni primitives.

**Resolution and date:** resuelto el 2026-08-09 por
`MNT-20260809-012/013/014/015/016/017`. Portal, foco, teclado, backdrop,
scroll-lock y retorno de foco quedan centralizados sin cambiar contratos de
dominio.

**Reference commit/diff:** evidencia sobre `3bd276b`.

## RPR-20260809-020 — listado de Usuarios aún duplica la superficie CoreList

- **Status:** `RESOLVED`.
- **Severity:** `MEDIUM`.
- **Batch:** descubierto en `MNT-20260809-001`; caracterizado en
  `MNT-20260809-004`; búsqueda/paginación reparadas en `MNT-20260809-005` y
  superficie adoptada en `MNT-20260809-006`.
- **Domain/surface:** listado staff/configuración de Usuarios.
- **Type:** `functional|ux-ui|framework|modularity|performance`.
- **Model / reasoning:** `gpt-5.6-terra`, `high`.
- **Owner:** cerrado por `MNT-20260809-006`.

**Problem:** búsqueda, orden y paginación ya son funcionales y limitadas en
servidor, pero el panel/visibilidad de columnas y el armazón de tabla siguen
implementados con atributos y listeners locales. La vista aún no consume
CoreList pese a ser una lista staff cubierta por el registro de capacidades.

**Expected / actual:** los controles visibles y la consulta ya cumplen la parte
funcional; queda delegar superficie, panel, toggles, columnas y footer en
CoreList, manteniendo SQL, acciones, permisos y ambos shells en el dominio.

**Resolution and date:** resuelto el 2026-08-09. La vista declara
`data-core-list="usuarios"` v1 con preferencia estable, compone toolbar, panel
de columnas, datos y footer mediante los partials CoreList y delega toggles y
visibilidad al runtime compartido. Se retiraron `data-col-toggle`,
`data-grid-col` y listeners/aplicación local, sin modificar la action SQL,
permisos, rutas, acciones ni ambos shells.

**Root cause:** la vista evolucionó antes del contrato CoreList. `MNT-005`
retiró la conducta funcional incompleta, pero preservó deliberadamente el
armazón local para no mezclar SQL/HTMX con la migración estructural.

**Framework decision:** `REUTILIZAR` CoreList/core_table y mantener consulta,
permisos, badges y acciones en Usuarios. No crear un tercer grid ni copiar la
superficie de otra vista.

**Allowed paths:** `MNT-006` debe limitarse a la vista, pruebas contractuales y
documentación; action SQL, router, permisos y endpoints quedan en sólo lectura.

**Verification executed:** contrato de adopción comenzó RED con cinco fallos y
terminó 6/6 PASS; caracterización 15/15 e integración SQLite 11/11 PASS;
contratos CoreList, modal, invitación y perfil PASS. Lint PHP, `node --check` y
`git diff --check` PASS. Smoke autenticado/HTMX y volumen MySQL no se ejecutaron.

**Verification after `MNT-005`:** integración SQLite 11/11 y caracterización
15/15 PASS; contratos CoreList, Modal, invitación, perfil seguro, ciclo de
eliminación y badges administrativos PASS. No se ejecutaron smoke autenticado ni
volumen MySQL de tenant.

**Rollback:** revertir la vista y contratos de `MNT-006`; no hay migración,
datos, permiso, endpoint ni cambio SQL.

**Reference commit/diff:** evidencia sobre `3bd276b`.
