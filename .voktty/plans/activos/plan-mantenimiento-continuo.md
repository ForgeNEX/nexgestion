# Plan activo: mantenimiento continuo por lotes

<!-- auditoria-planes:2026-09-08 -->
> **AUDITORIA DE PLANES - 2026-09-08**
>
> ESTADO AUDITADO 2026-09-08: **CUMPLIDO EN PARTE**. Los cuatro ciclos estan realmente
> cerrados en codigo, pero el programa esta PARADO, no terminado.
> Verificado uno a uno: `MNT-20260809-001` a `017` y `MNT-20260810-001` estan todos
> `COMPLETED` y sus efectos existen. Ejemplos: el XSS de etiquetas sigue corregido
> (`views/prospectos.php:4203` serializa con `JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT`)
> PESE al gran refactor `MD4-200` de septiembre; la distincion error/vacio sigue viva
> (:165, :346, :3574); los seis overlays migrados conservan `data-core-pines-modal-root`;
> la guarda CSS de `MNT-20260810-001` sigue en `assets/css/core-pines.css:1072,1419`;
> Usuarios sigue en CoreList (`views/usuarios.php:289`).
> LO QUE EL PLAN APARCO Y SIGUE ROTO: el importador CSV de Tareas.
> `views/tareas.php:3051` es todavia un overlay vanilla y :3064 cierra el modal con
> `hx-on::after-request` SIN comprobar `event.detail.successful`: se cierra igual aunque la
> importacion falle. Es exactamente el candidato que el documento describe y nunca recibio ID.
> DESAJUSTE DE GOBIERNO: este plan gobierna Prospectos y Usuarios, pero `MD4-200` reescribio
> `views/prospectos.php` y borro `views/partials/clientes/panel.php` sin pasar por ningun
> lote MNT. La cola no registra ese trabajo.
> SIGUIENTE PASO EXACTO: abrir `MNT-20260908-018` con un unico alcance: exigir respuesta 2xx
> antes de cerrar `#tasks-import-modal` en `views/tareas.php:3064` y migrarlo a CorePines.
> ESTADO DE LA COLA: 18 lotes cerrados, 4 ciclos, 0 lotes abiertos, 3 candidatos sin ID.
<!-- /auditoria-planes -->

## Estado

- Programa: `ACTIVE`
- Ciclo: `CYCLE-20260810-001`
- Estado del ciclo: `COMPLETED`
- Lote activo: ninguno
- Hallazgo activo: ninguno
- Escritor activo: ninguno
- Última actualización: 2026-08-10

Este documento conserva sólo la cola finita y el checkpoint operativo. El
protocolo vive en `../../goal_de_mantenimiento.txt`; los hallazgos viven en
`registro-hallazgos-mantenimiento.md`.

## Alcance del ciclo actual

Objetivo: convertir el barrido ya iniciado en mantenimiento controlado del
framework, cerrando primero fronteras críticas y recorridos visibles sin abrir
una extracción masiva de monolitos.

Incluye:

- estabilidad y errores propios del CRM;
- seguridad, permisos, tenant y datos;
- UI/UX, accesibilidad y navegación HTMX/SPA;
- modularidad y centralización en capacidades core;
- caracterización de monolitos sólo cuando exista un lote explícito.

Excluye:

- upgrades o correcciones de Composer/NPM (`RPR-20260809-003/004`), reservados
  para una auditoría de dependencias futura;
- producción, tenants reales, credenciales, migraciones o acciones destructivas
  sin autorización;
- rediseños visuales y refactors masivos no ligados a un hallazgo reproducido.

## Cola finita de arranque

La cola no se amplía durante el ciclo. Los problemas nuevos se registran para
el ciclo siguiente.

| Orden | Lote | Superficie | Límite | Estado |
| --- | --- | --- | --- | --- |
| 1 | `MNT-20260809-001` | Reconciliar pendientes y seleccionar una frontera con evidencia | `RPR-011/019/020`; diagnóstico y triage, sin mutar runtime | `COMPLETED` |
| 2 | `MNT-20260809-002` | Perfil de Usuarios: eliminar el sink DOM inseguro | sólo `RPR-20260809-019`; prueba de regresión + permisos existentes | `COMPLETED` |
| 3 | `MNT-20260809-003` | Usuarios: primera adopción CorePines restante | sólo invitación; no migrar perfil y eliminación en el mismo lote | `COMPLETED` |
| 4 | `MNT-20260809-004` | Usuarios: caracterizar listado y controles inertes frente a CoreList | `RPR-20260809-020`; no reescribir toda la superficie | `COMPLETED` |

Los lotes 2–4 pueden terminar `DEFERRED` si la evidencia no justifica actuar en
esa dimensión. En particular, no se toca un monolito sin una causa funcional,
de seguridad o de mantenibilidad demostrada. No inventar trabajo cuenta como un
cierre válido y verificable.

`RPR-20260809-010` queda fuera de este ciclo. La evidencia actual permite cerrar
primero una superficie pequeña con riesgo real sin iniciar la reducción de
`GestorModulos` ni de ninguna vista monolítica.

## Compuerta aplicada al primer lote

1. Se leyó `barrido-reparaciones-2026-08-09.md` y se reconciliaron sus estados
   con el registro de hallazgos, sin duplicar IDs.
2. Se consultaron Graphify y los contratos de la frontera candidata.
3. Se eligió una sola superficie, Usuarios, por la combinación demostrada de
   datos persistidos, permisos, interacción visible y duplicación de UI core.
4. Se registraron paths permitidos, cambios sucios a preservar, pruebas y
   modelo.
5. `MNT-20260809-001` pasó por `IN_PROGRESS` y se cerró `COMPLETED` sin cambios
   de runtime.

La salida del primer lote es una selección sustentada y una cola de tres
hallazgos. No se corrigieron dentro del diagnóstico porque el prioritario activa
la compuerta de seguridad alta del Goal.

## Checkpoint cerrado

### MNT-20260809-001 — Reconciliación y selección de Usuarios

- **Status:** `COMPLETED`.
- **Surface/domain:** `views/usuarios.php`, acciones directas y contratos core
  de permisos/UI.
- **Goal:** reconciliar `RPR-001–018`, descartar falsos positivos y seleccionar
  como máximo tres hallazgos relacionados con evidencia vigente.
- **Stop condition:** ledger actualizado, frontera y siguientes lotes finitos,
  sin mutar runtime ni iniciar monolitos.
- **Findings:** `RPR-20260809-019`, `RPR-20260809-011` y
  `RPR-20260809-020`.
- **Model:** `gpt-5.6-sol`, razonamiento `high`.
- **Allowed paths:** documentación de mantenimiento y lectura de
  `views/usuarios.php`, `actions/usuarios/*`, `actions/_http_gate.php`, `db.php`,
  contratos/primitives y pruebas relacionadas.
- **Dirty paths preserved:** las eliminaciones previas
  `.voktty/plans/revision/erp-funcional-hardening.md` y
  `.voktty/plans/revision/erp-logistica-finanzas-core.md`; no se restauraron ni
  modificaron. También se conservaron los cambios documentales del Goal.
- **Contracts/capabilities:** puerta HTTP central de permisos, CorePines Modal,
  CoreList, CoreSelect, feedback HTMX y patrones UI del framework.
- **Framework decision:** `REUTILIZAR` la puerta de permisos, CorePines y
  CoreList; `COMPONER` DOM seguro con nodos/control `textContent`; no crear un
  sanitizador local ni otra primitive.
- **Approval gate:** `RPR-20260809-019` es `HIGH` y queda `NEEDS_REVIEW`; no se
  modifica hasta iniciar explícitamente `MNT-20260809-002`.
- **Evidence baseline:** `HEAD 3bd276b`; endpoint protegido correctamente por
  `actions/_http_gate.php`, pero `renderProfile()` interpola datos persistidos en
  `innerHTML`. Quedan tres overlays vanilla y la lista expone búsqueda/paginado
  sin conducta sobre una consulta sin límite.
- **Analyzed:** barrido completo, continuidad, dominio Core, registro de
  capacidades, contrato CorePines, vista/acciones/pruebas de Usuarios y runtime
  de permisos directos.
- **Modified:** sólo documentos canónicos de mantenimiento y continuidad.
- **Tests executed:** reproducción estática focalizada del sink `[FAIL]
  esperado`; `core_runtime_regressions_test.php` PASS;
  `usuarios_modal_contract_test.php` 6/6 PASS;
  `permissions_contract_test.php` PASS.
- **Rollback:** revertir únicamente el checkpoint documental; no existe cambio
  de aplicación o datos.
- **Next exact action:** después de guardar este lote en un commit, aprobar y
  ejecutar sólo `MNT-20260809-002` con Sol `high`.

### MNT-20260809-002 — Renderer seguro del perfil de Usuarios

- **Status:** `COMPLETED`.
- **Surface/domain:** perfil operativo de Usuarios staff/configuración.
- **Goal:** cerrar únicamente `RPR-20260809-019` sin alterar el endpoint, sus
  permisos, la forma JSON ni otros componentes de la vista.
- **Stop condition:** ningún dato persistido llega a `innerHTML`, regresión
  focalizada GREEN y contratos relacionados intactos.
- **Finding:** `RPR-20260809-019`.
- **Model:** `gpt-5.6-sol`, razonamiento `high`.
- **Allowed paths:** `views/usuarios.php`,
  `tests/usuarios_profile_xss_contract_test.php` y documentación canónica del
  lote/seguridad.
- **Dirty paths preserved:** toda la familia ERP y su trabajo concurrente,
  incluidas rutas `modules/erp_*`, pruebas `tests/erp_*`, planes ERP y la entrada
  ERP añadida por el otro agente a la bitácora. No se leyó ni modificó su código.
- **Contracts/capabilities:** puerta HTTP central, JSON de
  `actions/usuarios/profile.php`, plantilla estática, DOM `textContent`,
  CalHeatmap, estados vacío/carga/error y ambos shells de Usuarios.
- **Framework decision:** `COMPONER` con `<template>` estático y APIs DOM
  seguras. No se creó helper global, sanitizador, primitive, endpoint o permiso.
- **Evidence baseline:** la regresión nueva comenzó RED con 5 fallos; el sink
  interpolaba datos de usuario, historial, timeline y mensajes de error.
- **Modified:** `views/usuarios.php` y la regresión focalizada; documentación de
  mantenimiento, impacto y continuidad.
- **Tests executed:** nueva regresión 6/6 PASS; contrato Modal Usuarios 6/6
  PASS; `core_runtime_regressions_test.php` PASS; PHP lint de vista/prueba PASS;
  búsqueda focalizada confirma ausencia de `profileContent.innerHTML`.
- **Not executed:** smoke visual autenticado con CalHeatmap por no disponer de
  una sesión/URL autorizada en este lote. No se presenta como PASS.
- **Rollback:** revertir plantilla/renderer y su prueba; no hay migración,
  cambio de datos ni contrato externo.
- **Next exact action:** guardar el lote cerrado y ejecutar después únicamente
  `MNT-20260809-003` con Terra `high`, migrando sólo el modal de invitación a
  CorePines.

### MNT-20260809-003 — Modal CorePines para invitación de Usuarios

- **Status:** `COMPLETED`.
- **Surface/domain:** invitación de Usuarios staff/configuración.
- **Goal:** migrar únicamente `#user-invite-modal` al contrato Modal de
  CorePines, conservando formulario, permiso, CoreSelect y flujo HTMX.
- **Stop condition:** apertura, foco, Escape, backdrop, scroll-lock, retorno de
  foco y cierre tras HTMX delegados en CorePines; regresión focalizada GREEN.
- **Finding:** adopción parcial de `RPR-20260809-011`.
- **Model:** `gpt-5.6-terra`, razonamiento `high`.
- **Allowed paths:** `views/usuarios.php`, prueba contractual focalizada y
  documentación de estado del lote.
- **Excluded:** perfil, eliminación, listado/CoreList, monolitos, dependencias y
  toda la familia ERP.
- **Framework decision:** `REUTILIZAR` CorePines Modal y CoreSelect; no crear
  runtime, primitive, endpoint, permiso ni feedback paralelo.
- **Evidence baseline:** el formulario usa el endpoint y CoreSelect correctos,
  pero el overlay, backdrop y ciclo de apertura/cierre son vanilla.
- **Modified:** `views/usuarios.php`, regresión contractual focalizada y
  documentación de mantenimiento/continuidad.
- **Tests executed:** la prueba nueva comenzó RED con 5 fallos y terminó 6/6
  PASS; Modal Usuarios 6/6, perfil XSS 6/6, regresiones core, permisos, lint PHP,
  `node --check` y `git diff --check` PASS.
- **Not executed:** smoke visual autenticado en escritorio/móvil. No se presenta
  como PASS.
- **Historical remaining finding:** al cerrar este lote,
  `RPR-20260809-011` continuaba `OPEN` por perfil y eliminación, que no
  pertenecían a `MNT-003`. Los lotes posteriores `MNT-007/008` lo resolvieron.
- **Rollback:** restaurar sólo la carcasa/evento de invitación y retirar su
  prueba; no hay migración, cambio de datos, endpoint o permiso.
- **Next exact action:** guardar este lote y ejecutar únicamente
  `MNT-20260809-004` con Terra `high` para caracterizar listado, búsqueda y
  paginación frente a CoreList, sin reescribir todavía la superficie.

### MNT-20260809-004 — Caracterización del listado de Usuarios

- **Status:** `COMPLETED`.
- **Surface/domain:** listado compartido por Usuarios y Configuración >
  Usuarios.
- **Goal:** reproducir y congelar la conducta real de consulta, búsqueda,
  orden, columnas, paginación, estados y permisos frente a CoreList, sin mutar
  runtime.
- **Stop condition:** prueba de caracterización GREEN, matriz de brechas y lote
  de reparación posterior finito o cierre justificado sin reescritura.
- **Finding:** `RPR-20260809-020`.
- **Model:** `gpt-5.6-terra`, razonamiento `high`.
- **Allowed paths:** pruebas focalizadas y documentación de mantenimiento; la
  vista, consulta, router y contratos son sólo lectura.
- **Excluded:** implementar CoreList, cambiar SQL, endpoints o permisos;
  perfil, eliminación, monolitos, dependencias y toda la familia ERP.
- **Framework decision:** `REUTILIZAR` CoreList en una fase posterior sólo si
  la caracterización permite conservar ambos shells, acciones y preferencias.
- **Evidence baseline:** consulta completa con `fetchAll()`, orden/columnas
  locales funcionales, búsqueda sin campo/handler, paginación decorativa y
  ausencia de raíz CoreList.
- **Modified:** sólo `tests/usuarios_list_characterization_test.php` y
  documentación de mantenimiento/continuidad; runtime en sólo lectura.
- **Characterization:** 13 aserciones separan orden, columnas, preferencias,
  permisos y ambos shells funcionales de búsqueda/paginación inertes, consulta
  completa, error indistinguible de vacío y duplicación frente a CoreList.
- **Tests executed:** caracterización 13/13 PASS; contratos CoreList renderer,
  partials y vistas PASS; Modal, invitación y perfil XSS de Usuarios 6/6 cada
  uno; lint PHP y `git diff --check` PASS.
- **Not executed:** smoke visual autenticado ni prueba de volumen con datos de
  tenant. No se presentan como PASS.
- **Runtime impact:** ninguno; la fase demuestra el defecto y fija la frontera
  de compatibilidad antes de mutar SQL o UI.
- **Rollback:** retirar la prueba y el checkpoint documental; no hay código de
  aplicación, datos, endpoint o permiso que revertir.
- **Next exact action:** guardar el ciclo cerrado. Tras una nueva aprobación,
  ejecutar `MNT-20260809-005` con Terra `high`: búsqueda, paginación servidor y
  estado de error, conservando tabla/acciones/shells; CoreList queda para
  `MNT-20260809-006` después de validar ese comportamiento.

## Plantilla de lote

```markdown
### MNT-AAAAMMDD-NNN — Título finito

Status: PENDING|IN_PROGRESS|DEFERRED|NEEDS_REVIEW|BLOCKED|COMPLETED
Surface/domain:
Goal:
Stop condition:
Findings (max 3):
Model:
Allowed paths:
Dirty paths to preserve:
Contracts/capabilities:
Framework decision: REUTILIZAR|COMPONER|EXTRAER|CREAR|EXCEPCION_JUSTIFICADA
Approval gate:
Evidence baseline:
Analyzed:
Modified:
Pending:
Tests executed:
Rollback:
Next exact action:
```

## Política de pausa

- Checkpoint tras cada hallazgo atómico.
- Pausa inmediata ante una compuerta `NEEDS_REVIEW`.
- Pausa segura antes de mutar si no caben implementación y verificación.
- Parada obligatoria al completar un lote; no iniciar el siguiente en la misma
  invocación.
- Sólo un lote y un hallazgo pueden quedar `IN_PROGRESS`.

## Definición de cierre del ciclo

El ciclo se cierra cuando los cuatro lotes están `COMPLETED`, `DEFERRED` o
`NEEDS_REVIEW`, cada cambio está verificado y la bitácora deja el siguiente paso
exacto. Los hallazgos descubiertos fuera de alcance forman una cola nueva y no
impiden terminar este ciclo.

**Ciclo 1:** `COMPLETED` el 2026-08-09. Los cuatro lotes están cerrados y no
queda ningún escritor activo. Al cerrar ese checkpoint,
`RPR-20260809-011` y `RPR-20260809-020` continuaban abiertos como cola
explícita; los lotes posteriores los resolvieron.

## Ciclo 2 — reparación incremental de `RPR-20260809-020`

1. `MNT-20260809-005` — `COMPLETED` — Terra `high`: hacer funcionales
   búsqueda, orden y paginación servidor, limitar consulta y distinguir error
   de vacío sin sustituir aún la tabla ni los listeners de columnas.
2. `MNT-20260809-006` — `COMPLETED` — Terra `high`: adopta
   `core_list_surface`, toolbar, footer y toggles CoreList; retirar únicamente el
   armazón/listeners locales ahora que `MNT-005` está validado.

Perfil/eliminación (`RPR-011`), monolitos, ERP y dependencias permanecen fuera
de ambos lotes.

### MNT-20260809-005 — Consulta y navegación funcional de Usuarios

- **Status:** `COMPLETED`.
- **Surface/domain:** listado compartido por Usuarios y Configuración >
  Usuarios.
- **Goal:** implementar búsqueda, orden y paginación servidor, limitar el
  conjunto materializado y distinguir fallo de consulta de resultado vacío.
- **Stop condition:** integración SQLite y contratos de ambos shells GREEN;
  navegación GET/HTMX conserva acciones, permisos, targets y preferencias.
- **Finding:** reparación parcial de `RPR-20260809-020`.
- **Model:** `gpt-5.6-terra`, razonamiento `high`.
- **Allowed paths:** `actions/usuarios/list.php`, `views/usuarios.php`, pruebas
  focalizadas y documentación de estado/impacto.
- **Excluded:** adoptar CoreList o retirar todavía los toggles/listeners de
  columnas; perfil, eliminación, monolitos, dependencias y toda la familia ERP.
- **Framework decision:** `COMPONER` consulta preparada y navegación HTMX sobre
  la tabla actual; `REUTILIZAR` CoreList queda reservado a `MNT-006`.
- **Compatibility:** conservar ambos shells, permisos, acciones de fila,
  protección del administrador principal, `users_grid_view_v1` y CoreSelect.
- **Evidence baseline:** caracterización `MNT-004` 13/13 PASS demuestra la carga
  completa, controles inertes y error convertido en vacío.
- **Modified:** `actions/usuarios/list.php`, `views/usuarios.php`, nueva
  integración SQLite y caracterización actualizada; documentación de
  mantenimiento, impacto y continuidad.
- **Implemented:** resultado estructurado; búsqueda preparada y acotada a 160
  caracteres; sort whitelist; `LIMIT/OFFSET`, clamp y totales; formulario
  GET/HTMX accesible; navegación con fallback; error distinto de vacío y cero
  coincidencias distinto de instalación sin usuarios.
- **Compatibility verified:** ambos shells/targets, acciones y permisos,
  preferencias de columnas/orden, protección global del administrador
  principal y candidatos ligeros globales de transferencia.
- **Tests executed:** integración SQLite comenzó RED con 8 fallos y terminó
  11/11 PASS; caracterización 15/15; contratos CoreList, Modal/invitación/perfil,
  ciclo de eliminación y badges administrativos PASS; lint PHP,
  `node --check` y `git diff --check` PASS.
- **Not executed:** smoke autenticado/HTMX real ni volumen MySQL de tenant. No
  se presentan como PASS.
- **Historical remaining finding:** al cerrar `MNT-005`,
  `RPR-20260809-020` seguía `OPEN` sólo por la superficie/listeners de
  columnas locales. `MNT-006` lo resolvió sin volver a tocar la consulta ni los
  controles funcionales.
- **Rollback:** restaurar action/listado y sus dos pruebas; no hay migración,
  cambio de datos, permiso ni endpoint nuevo.
- **Next exact action at that checkpoint:** guardar `MNT-005`; después
  ejecutar `MNT-20260809-006` con Terra `high` para adoptar CoreList sin volver
  a tocar SQL, búsqueda, paginación o acciones. Esa acción quedó cerrada abajo.

### MNT-20260809-006 — Adopción estructural CoreList de Usuarios

- **Status:** `COMPLETED`.
- **Surface/domain:** listado compartido por Usuarios y Configuración > Usuarios.
- **Goal:** sustituir únicamente el armazón, panel y visibilidad local de
  columnas por CoreList, preservando la consulta, navegación, acciones, permisos
  y ambos shells ya validados en `MNT-005`.
- **Stop condition:** superficie CoreList v1 GREEN con toolbar, panel de
  columnas y footer compuestos por partials; sin `data-grid-col`, toggle ni
  listeners locales.
- **Finding:** cierre de `RPR-20260809-020`.
- **Model:** `gpt-5.6-terra`, razonamiento `high`.
- **Framework decision:** `REUTILIZAR` `core_list_surface.php`,
  `core_table_toolbar.php`, `core_table_columns_panel.php` y
  `core_table_footer.php`; no se creó una variante de lista.
- **Implemented:** raíz `data-core-list="usuarios"` v1 con preferencia
  `users_grid_view_v1`; slots buffered de toolbar/columnas/datos/footer;
  toggle `aria-controls`, cinco controles y diez marcas de columna CoreList.
  El runtime compartido toma la visibilidad; la persistencia de sort conserva el
  payload histórico de columnas sin listener DOM local.
- **Compatibility verified:** formulario GET/HTMX, targets de ambos shells,
  paginación fallback/HTMX, permisos, acciones, CoreSelect, modales, perfil y
  transferencia permanecen sin cambio funcional.
- **Tests executed:** contrato de adopción RED (5 fallos) y GREEN 6/6;
  caracterización 15/15; integración SQLite 11/11; contratos CoreList,
  modal/invitación/perfil, lint PHP, `node --check` y `git diff --check` PASS.
- **Not executed:** smoke autenticado/HTMX real ni volumen MySQL de tenant.
- **Remaining finding:** `RPR-20260809-020` queda `RESOLVED`.
- **Rollback:** revertir la vista y contratos focales; no hay migración, SQL,
  endpoint, permiso ni dato que revertir.
- **Next exact action at that checkpoint:** no continuar automáticamente;
  `RPR-20260809-011` (perfil/eliminación) permanecía como lote independiente si
  se aprobaba.

### MNT-20260809-007 — Modal CorePines para perfil de Usuarios

- **Status:** `COMPLETED`.
- **Surface/domain:** perfil operativo de Usuarios staff/configuración.
- **Goal:** migrar sólo `#user-profile-modal` a Modal CorePines sin alterar el
  endpoint, renderer seguro, CalHeatmap, permisos ni el modal de eliminación.
- **Finding:** avance atómico de `RPR-20260809-011`.
- **Model:** `gpt-5.6-terra`, razonamiento `high`.
- **Framework decision:** `REUTILIZAR` Modal CorePines `settings/wide`; su
  fachada gobierna foco, Escape, backdrop, portal, scroll-lock y retorno de
  foco del perfil.
- **Implemented:** raíz declarativa, diálogo accesible, título/cierre y apertura
  `openModal()` con foco inicial; se retiraron el backdrop, `closeProfileModal`
  y clases/listeners vanilla sólo del perfil. Carga, error, plantilla DOM
  segura, `textContent`, `replaceChildren()`, GET con `same-origin` y
  CalHeatmap se conservan.
- **Compatibility verified:** `#user-delete-modal`, `openDeleteModal` y
  `closeDeleteModal` permanecen vanilla e intactos para `MNT-008`.
- **Tests executed:** contrato nuevo RED 4/6 y GREEN 6/6; perfil XSS, modal e
  invitación 6/6; CoreList/adopción/caracterización, integración SQLite,
  lifecycle y badges PASS; lint PHP, `node --check` y `git diff --check` PASS.
- **Not executed:** smoke visual autenticado/HTMX real ni volumen MySQL de
  tenant.
- **Historical remaining finding:** al cerrar este lote,
  `RPR-20260809-011` seguía `OPEN` sólo por eliminación. `MNT-008` lo resolvió.
- **Rollback:** revertir la carcasa/apertura del perfil y su contrato; no hay
  migración, datos, endpoint ni permiso que revertir.
- **Next exact action:** proponer `MNT-20260809-008` separado para migrar sólo
  `#user-delete-modal`; no iniciarlo sin aprobación.

### MNT-20260809-008 — Modal CorePines para eliminación de Usuarios

- **Status:** `COMPLETED`.
- **Surface/domain:** transferencia y eliminación de Usuarios staff/configuración.
- **Goal:** migrar sólo `#user-delete-modal` a Modal CorePines, preservando
  formulario, candidatos globales, gates y la transferencia backend.
- **Finding:** cierre de `RPR-20260809-011`.
- **Model:** `gpt-5.6-terra`, razonamiento `high`.
- **Framework decision:** `REUTILIZAR` Modal CorePines `settings` y CoreSelect;
  no se cambió el submit destructivo, endpoint, servicio ni permiso.
- **Implemented:** raíz/backdrop/diálogo/cierres declarativos y apertura
  `openModal()` con foco en cancelar. Antes de abrir se conserva la preparación
  del origen, nombre mediante `textContent`, reset de cada opción, exclusión del
  origen y selección del primer candidato válido; CoreSelect se remonta en RAF.
- **Compatibility verified:** el formulario HTMX `action=delete`, id oculto,
  select requerido, `transferCandidates`, guard de administrador principal y
  autoeliminación, actor y `UserLifecycleService` permanecen sin cambio.
- **Tests executed:** contrato nuevo RED 4/6 y GREEN 6/6; perfil/perfil XSS,
  modal/invitación, lifecycle, CoreList/adopción/caracterización e integración
  SQLite PASS; lint PHP, `node --check` y `git diff --check` PASS.
- **Not executed:** smoke visual autenticado/HTMX real ni volumen MySQL de
  tenant.
- **Remaining finding:** `RPR-20260809-011` queda `RESOLVED`.
- **Rollback:** revertir sólo la carcasa/apertura y el contrato de eliminación;
  no hay migración, datos, endpoint, permiso o transferencia que revertir.
- **Next exact action:** no iniciar otro lote automáticamente.

## Siguiente acción propuesta tras MNT-20260809-010

`MNT-20260809-008` y `RPR-20260809-011` están cerrados. No extender ese lote
hacia ERP, dependencias o la lista recién adoptada.

## Ciclo 3 — selección de Prospectos

### MNT-20260809-009 — Diagnóstico y frontera siguiente

- **Status:** `COMPLETED`.
- **Surface/domain:** etiquetas, listado y overlays de `views/prospectos.php`.
- **Goal:** seleccionar una sola superficie no-ERP con un máximo de tres
  defectos reproducibles, sin modificar runtime.
- **Findings:** `RPR-20260809-021`, `RPR-20260809-022` y
  `RPR-20260809-023`.
- **Model:** coordinación `gpt-5.6-sol high`; radar pequeño de rutas con
  `gpt-5.6-luna high`; contraste UI con `gpt-5.6-terra high`.
- **Framework decision:** `COMPONER` DOM seguro para etiquetas y
  `REUTILIZAR` estado de error CoreList/CorePines Modal; no crear escape local,
  otro grid ni runtime de overlays.
- **Evidence:** un nombre persistido `</script><img src=x onerror=alert(1)>`
  conserva `</script>` al pasar por el `json_encode()` usado dentro del script;
  el mismo catálogo alcanza después `btn.innerHTML`. La consulta primaria
  captura `PDOException` y la convierte en `[]`/total cero sin estado visible.
  Se inventariaron seis overlays `fixed inset-0`, ciclos `classList` locales y
  cero raíces Modal CorePines en la vista.
- **Checks executed:** contratos focales de Configuración, Dashboard, Grupos,
  SPA/Espacios, scroll, rutas de conversión y Modal CorePines PASS; auditor de
  selectores acotado a `views/`; reproducciones estáticas focales del sink,
  error y overlays. No se ejecutó tenant, Docker, ERP ni dependencias.
- **Runtime modified:** ninguno.
- **Candidates not activated:** el enlace `view=correo` del sidebar carece de
  registro GET y cae en `view_not_found`; el importador CSV de Tareas cierra su
  overlay también ante respuestas fallidas. Se conservan para otra selección y
  no amplían la frontera Prospectos.
- **Stop condition:** diagnóstico documentado y pausa antes de cualquier fix.

## Siguiente acción propuesta tras MNT-20260809-009

No iniciar varios hallazgos en paralelo. Tras aprobación, ejecutar sólo
`MNT-20260809-010` con `gpt-5.6-sol high` para cerrar
`RPR-20260809-021`: eliminar el breakout del script y los `innerHTML` que
reciben nombres de etiquetas persistidos, con regresión hostil. Listado,
modales, SQL, rutas, permisos y ERP quedan fuera de ese lote. El usuario aprobó
esta fase con `continua` y el cierre queda registrado a continuación.

### MNT-20260809-010 — Frontera DOM segura para etiquetas de Prospectos

- **Status:** `COMPLETED`.
- **Surface/domain:** catálogo y editores/asignadores de etiquetas en
  `views/prospectos.php`.
- **Goal:** cerrar exclusivamente `RPR-20260809-021`, preservando CRUD,
  asignación, permisos, filtros, CoreList y overlays existentes.
- **Model:** coordinación e implementación `gpt-5.6-sol high`; revisión
  independiente focal `gpt-5.6-luna high`.
- **Framework decision:** `COMPONER` nodos DOM seguros y `REUTILIZAR`
  `$labels_payload`, que ya normaliza el color hexadecimal. No se creó un
  `escapeHtml()` local, sanitizador, primitive o catálogo alternativo.
- **Implemented:** el JSON inline usa `JSON_HEX_TAG`, `JSON_HEX_AMP`,
  `JSON_HEX_APOS` y `JSON_HEX_QUOT`; los editores y botones de asignación se
  construyen mediante nodos controlados, con nombres en `value`/`textContent`
  y colores mediante `style.backgroundColor` tras la normalización existente.
- **Compatibility verified:** se conservan `create_label`/`update_label`, las
  actions de persistencia, sus mappings de permisos, filtros, conversión,
  navegación, CoreList y los ciclos de modales.
- **Tests executed:** contrato nuevo RED 3/6 y GREEN 6/6; conversión de
  Prospectos, KPI Dashboard, CoreList (contrato, partials y vista), scroll y
  layering Modal PASS; lint PHP de vista/prueba, extracción del script con
  `node --check` y `git diff --check` PASS. Revisión independiente: PASS sin
  sink persistido restante en el flujo catalogado.
- **Not executed:** smoke autenticado en navegador con una fila hostil real de
  tenant; no se tocó tenant, Docker, dependencias ni ERP.
- **Remaining findings:** `RPR-20260809-021` queda `RESOLVED`;
  `RPR-20260809-022/023` permanecen `OPEN` y separados.
- **Rollback:** revertir la vista y el contrato focal; no hay migración, dato,
  action, permiso o endpoint que revertir.
- **Stop condition:** corrección y documentación GREEN; pausa antes del
  siguiente hallazgo.

## Siguiente acción propuesta tras MNT-20260809-011

No iniciar otro lote automáticamente. Si el usuario lo aprueba, ejecutar sólo
`MNT-20260809-011` con `gpt-5.6-terra high` para cerrar
`RPR-20260809-022`: distinguir error PDO de lista vacía mediante el patrón de
estado CoreList ya usado en Usuarios. Quedan fuera XSS, overlays, reescritura
SQL, router, permisos, acciones, dependencias y ERP. El usuario aprobó esta
fase con `adelante` y su cierre queda registrado a continuación.

### MNT-20260809-011 — Estado de error distinguible en Prospectos

- **Status:** `COMPLETED`.
- **Surface/domain:** consulta primaria y tabla CoreList de Prospectos.
- **Goal:** cerrar exclusivamente `RPR-20260809-022`, distinguiendo una
  incidencia PDO de una lista legítimamente vacía sin reescribir la consulta.
- **Model:** implementación `gpt-5.6-terra high`; coordinación
  `gpt-5.6-sol high`; revisión independiente `gpt-5.6-luna high`.
- **Framework decision:** `REUTILIZAR` el patrón error/vacío ya validado en el
  listado CoreList de Usuarios. No se creó helper, renderer, servicio ni
  primitive local.
- **Implemented:** `$prospectsListError` permanece `null` en carga válida y
  recibe un mensaje genérico en el `catch`; el detalle PDO sólo se registra.
  La tabla muestra primero un `role="alert"` accesible, conserva mensajes
  distintos para instalación vacía y filtros sin coincidencias, y oculta
  empty-by-columns, conteo y paginación cuando la consulta falla.
- **Compatibility verified:** SQL, parámetros, cursor/paginación normal,
  filtros, rutas, CoreList, CRUD, permisos, actions, etiquetas y modales no
  cambian. Los cambios seguros de `MNT-010` permanecen intactos.
- **Tests executed:** contrato focal RED con cinco fallos; guard adicional RED
  con un fallo; GREEN 10/10. El fixture SQLite ejecuta el bloque SQL real
  extraído de la vista y diferencia esquema válido vacío de tabla ausente.
  Prospectos/conversión, Dashboard KPI, CoreList (contrato, partials y vista),
  scroll, layering Modal y etiquetas XSS PASS; lint PHP, `node --check` y
  `git diff --check` PASS. Revisión Luna independiente: PASS.
- **Not executed:** render HTTP/HTMX autenticado ni tenant/MySQL real; el log
  del fixture muestra en stderr el error SQLite esperado.
- **Remaining findings:** `RPR-20260809-022` queda `RESOLVED`;
  `RPR-20260809-023` permanece `OPEN` y debe dividirse por modal.
- **Rollback:** revertir el estado/render de la vista y la prueba focal; no hay
  dato, migración, SQL, action, permiso o endpoint que revertir.
- **Stop condition:** error y vacíos diferenciados con evidencia ejecutable;
  pausa antes de migrar cualquier overlay.

## Siguiente acción propuesta tras MNT-20260809-012

No iniciar otro lote automáticamente. Si el usuario lo aprueba, ejecutar sólo
`MNT-20260809-012` con `gpt-5.6-terra high` sobre un único consumidor de
`RPR-20260809-023`: caracterizar y migrar `#prospects-tags-modal` a Modal
CorePines, preservando el CRUD de etiquetas y el DOM seguro de `MNT-010`.
Quedan fuera los otros cinco overlays, SQL, listado, router, actions, permisos,
dependencias, reducción del monolito y ERP. El usuario aprobó esta fase con
`continua`; el cierre queda registrado a continuación.

### MNT-20260809-012 — Modal CorePines para etiquetas de Prospectos

- **Status:** `COMPLETED`.
- **Surface/domain:** gestión de etiquetas desde el listado de Prospectos.
- **Goal:** migrar exclusivamente `#prospects-tags-modal` a CorePines sin
  alterar CRUD, catálogo, filtros, lista ni los otros cinco overlays.
- **Model:** implementación `gpt-5.6-terra high`; coordinación
  `gpt-5.6-sol high`; revisión independiente `gpt-5.6-luna high`.
- **Framework decision:** `REUTILIZAR` Modal CorePines `settings/wide`; la
  fachada gobierna portal, foco inicial/retorno, Tab, Escape, backdrop y
  scroll-lock. No se creó runtime, CSS, fallback vanilla o primitive paralela.
- **Implemented:** root/backdrop/viewport/diálogo accesibles, header y cierre
  contractuales, formulario etiquetado y lista scrollable. El disparador
  iconográfico y los controles dinámicos tienen nombre accesible y foco
  visible; nombres largos usan `min-w-0` y scroll contenido. La apertura usa
  `openModal()` con foco en Nombre y se retiró sólo el ciclo `classList` y
  backdrop local de este modal.
- **Compatibility verified:** `create_label`, `update_label`, `delete_label`,
  `postProspectAction`, `reloadList`, `open_tags`, `shouldOpenTagsOnLoad`, DOM
  seguro de `MNT-010` y estado de listado de `MNT-011` permanecen intactos.
- **Tests executed:** contrato focal RED con siete fallos y GREEN 9/9;
  microciclos accesibles RED 1+1 y auditoría final RED 3, GREEN final 10/10.
  Etiquetas XSS, error de listado, conversión, CorePines Modal/layering,
  CoreList (contrato, partials y vista), Dashboard KPI y scroll PASS; lint PHP,
  script extraído con `node --check` y `git diff --check` PASS. Revisión Luna
  final: PASS.
- **Not executed:** navegador/HTMX autenticado, móvil visual ni tenant real.
- **Remaining finding:** `RPR-20260809-023` sigue `OPEN`: uno de seis overlays
  está migrado y los otros cinco no se tocaron.
- **Rollback:** revertir sólo la carcasa/ciclo de etiquetas y su prueba; no hay
  dato, migración, action, permiso, endpoint o primitive que revertir.
- **Stop condition:** primer consumidor de la familia GREEN; pausa antes del
  siguiente overlay.

## Siguiente acción propuesta tras MNT-20260809-013

No iniciar otro lote automáticamente. Si el usuario lo aprueba, ejecutar sólo
`MNT-20260809-013` con `gpt-5.6-terra high`: caracterizar y migrar
`#prospect-quick-activity-modal` del modo Seguimiento a CorePines, preservando
`add_interaction`, CoreSelect, CoreDatepicker, HTMX y el prospecto seleccionado.
Quedan fuera rutas Kanban, alta/edición principal, representante, importación,
SQL, router, actions, permisos, dependencias, monolito y ERP.
El usuario aprobó esta fase con `hagamoslo`; el cierre queda registrado a
continuación.

### MNT-20260809-013 — Modal CorePines para actividad rápida de Prospectos

- **Status:** `COMPLETED`.
- **Surface/domain:** programación rápida de actividad en Seguimiento de
  Prospectos.
- **Goal:** migrar exclusivamente `#prospect-quick-activity-modal` a CorePines
  sin alterar el alta de interacción, el prospecto seleccionado, los campos ni
  el modal de rutas Kanban.
- **Model:** implementación `gpt-5.6-terra high`; coordinación
  `gpt-5.6-sol high`; revisión independiente `gpt-5.6-luna high`.
- **Framework decision:** `REUTILIZAR` Modal CorePines `settings/wide`; la
  fachada gobierna portal, foco inicial/retorno, Tab, Escape, backdrop y
  scroll-lock. CoreSelect y CoreDatepicker siguen siendo las primitives de los
  campos; no se creó runtime, CSS o fallback modal paralelo.
- **Implemented:** root/backdrop/viewport/diálogo accesibles, título,
  descripción, cierres declarativos y formulario etiquetado. El disparador
  iconográfico conserva `data-prospect-id`, tiene nombre y foco visibles, y
  `openQuick()` copia ese ID antes de abrir con foco en Resumen. Se retiró sólo
  el ciclo vanilla de visibilidad/cierre de este overlay.
- **Compatibility verified:** `add_interaction`, target/swap HTMX, hidden
  `prospect_id`, `interaction_type`, `outcome`, `summary`, `next_step`,
  `next_step_at` y todos los atributos CoreSelect/CoreDatepicker permanecen
  intactos. `#prospect-routes-modal` continúa sin cambios para otro lote.
- **Tests executed:** contrato focal RED con siete fallos y GREEN 10/10;
  etiquetas, XSS, error de listado, conversión, CorePines Modal/layering,
  CoreList (contrato, partials y vista), Dashboard KPI y scroll PASS; lint PHP,
  script real extraído con `node --check` y `git diff --check` PASS. Revisión
  Luna final: PASS, incluida la congelación explícita de `data-prospect-id`.
- **Not executed:** navegador/HTMX autenticado, móvil visual ni tenant real.
- **Remaining finding:** `RPR-20260809-023` sigue `OPEN`: dos de seis overlays
  están migrados y los otros cuatro no se tocaron.
- **Rollback:** revertir sólo la carcasa/ciclo de actividad rápida y su prueba;
  no hay dato, migración, action, permiso, endpoint o primitive que revertir.
- **Stop condition:** segundo consumidor de la familia GREEN; pausa antes del
  siguiente overlay.

## Siguiente acción propuesta tras MNT-20260809-014

No iniciar otro lote automáticamente. Si el usuario lo aprueba, ejecutar sólo
`MNT-20260809-014` con `gpt-5.6-terra high`: caracterizar y migrar
`#prospect-routes-modal` del modo Seguimiento a CorePines, preservando
`save_followup_routes`, `routes_json`, alta/edición/reordenación de rutas y
HTMX. Quedan fuera alta/edición principal, representante, importación, SQL,
router, actions, permisos, dependencias, monolito y ERP.
El usuario aprobó esta fase con `comienza`; el cierre queda registrado a
continuación.

### MNT-20260809-014 — Modal CorePines para rutas Kanban de Prospectos

- **Status:** `COMPLETED`.
- **Surface/domain:** configuración de estados del Kanban de Seguimiento de
  Prospectos.
- **Goal:** migrar exclusivamente `#prospect-routes-modal` a CorePines sin
  alterar persistencia, serialización, edición, alta, retirada o reordenación
  de rutas.
- **Model:** implementación `gpt-5.6-terra high`; coordinación
  `gpt-5.6-sol high`; revisión independiente `gpt-5.6-luna high`.
- **Framework decision:** `REUTILIZAR` Modal CorePines `settings/wide`; la
  fachada gobierna portal, foco inicial/retorno, Tab, Escape, backdrop y
  scroll-lock. No se creó runtime, CSS, fallback vanilla o primitive paralela.
- **Implemented:** root/backdrop/viewport/diálogo accesibles, título,
  descripción, cierres declarativos y formulario compuesto con body/footer.
  El trigger tiene foco visible y abre con foco inicial en Añadir estado. Los
  inputs repetidos tienen nombre accesible, la lista contiene nombres largos y
  scroll, y cada fila añade botones Subir/Bajar como alternativa de teclado al
  drag existente. Se retiró sólo el ciclo local de visibilidad/cierre de rutas.
- **Compatibility verified:** `save_followup_routes`, target/swap HTMX,
  `routes_json`, IDs/selectores, alta, edición, quitar, drag,
  `collectRoutesPayload`, submit y `htmx:configRequest` permanecen intactos.
  Actividad rápida y etiquetas continúan sobre CorePines; los otros overlays no
  se tocaron.
- **Tests executed:** contrato focal RED con siete fallos y GREEN 9/9. El
  contrato temporal de MNT-013 mostró un único RED esperado y se actualizó sólo
  para reconocer rutas CorePines, finalizando 10/10. Doce regresiones
  adicionales de Prospectos, CorePines, CoreList, Dashboard y scroll PASS;
  lint PHP, script real extraído con `node --check` y `git diff --check` PASS.
  Revisión Luna final: PASS.
- **Not executed:** navegador/HTMX autenticado, drag visual/táctil, móvil visual
  ni tenant real.
- **Remaining finding:** `RPR-20260809-023` sigue `OPEN`: tres de seis overlays
  están migrados y los otros tres no se tocaron.
- **Rollback:** revertir sólo la carcasa/ciclo de rutas, los controles de
  reordenado accesible y sus contratos; no hay dato, migración, action, permiso,
  endpoint o primitive que revertir.
- **Stop condition:** tercer consumidor de la familia GREEN; pausa antes del
  siguiente overlay.

## Siguiente acción exacta

No iniciar otro lote automáticamente. Si el usuario lo aprueba, ejecutar sólo
`MNT-20260809-015` con `gpt-5.6-terra high`: caracterizar y migrar
`#prospect-quick-representative-modal` a CorePines, preservando alta/asignación,
feedback, máscaras, CoreSelect y opciones del representante. Quedan fuera el
modal principal, importación, SQL, router, actions, permisos, dependencias,
monolito y ERP.
El usuario aprobó esta fase con `sigamos la proxima fase`; el cierre queda
registrado a continuación.

### MNT-20260809-015 — Modal CorePines para representante rápido de Prospectos

- **Status:** `COMPLETED`.
- **Surface/domain:** alta y asignación rápida de representantes desde el
  formulario de empresas en Prospectos.
- **Goal:** migrar exclusivamente `#prospect-quick-representative-modal` a
  CorePines sin alterar el endpoint, payload, creación, selección o
  sincronización del representante.
- **Model:** implementación `gpt-5.6-terra high`; coordinación
  `gpt-5.6-sol high`; revisión independiente `gpt-5.6-luna high`.
- **Framework decision:** `REUTILIZAR` Modal CorePines `settings/wide`,
  CoreSelect y CoreMask; la fachada gobierna portal, foco inicial/retorno, Tab,
  Escape, backdrop y scroll-lock. No se creó runtime, CSS, fallback modal o
  primitive paralela.
- **Implemented:** root/backdrop/viewport/diálogo accesibles y formulario HTML
  real, por lo que Enter envía. Labels/IDs, tipos y autocomplete quedan
  asociados; trigger, cierres y acciones tienen nombre/foco visibles; feedback
  usa `role=status`/`aria-live`, el cuerpo contiene scroll/overscroll y
  CoreSelect se remonta al abrir. El formulario se reinicia sólo tras éxito y
  conserva los datos en error; el submit muestra `Creando…` mientras espera.
- **Stability correction:** la respuesta ahora tolera JSON inválido, comprueba
  `res.ok` y conserva primero el mensaje seguro del backend antes del fallback
  genérico, evitando exponer errores técnicos de parseo ante respuestas 500.
- **Compatibility verified:** gate `empresa`, endpoint
  `create_representative&ajax=1`, POST FormData y los siete campos permanecen
  intactos. Inserción por `textContent`, selección, datasets, whitelist y
  sincronización Tagify conservan el representante creado. Máscaras DNI,
  teléfono y email y CoreSelect permanecen en el core. Modal principal e
  importación no se tocaron.
- **Tests executed:** contrato focal RED con ocho fallos y GREEN 10/10;
  microciclo de respuesta/error RED 1 y GREEN final 11/11. Rutas, actividad
  rápida, etiquetas/XSS, error de listado, conversión, CorePines
  Modal/layering, CoreList (contrato, partials y vista), Dashboard KPI y scroll
  PASS; lint PHP, script real con `node --check` y `git diff --check` PASS.
  Revisión Luna inicial y del microciclo: PASS.
- **Not executed:** navegador/HTMX autenticado, convivencia visual real de los
  dos modales, móvil visual ni tenant real.
- **Remaining finding:** `RPR-20260809-023` sigue `OPEN`: cuatro de seis
  overlays están migrados y quedan importación y modal principal.
- **Rollback:** revertir sólo la carcasa/flujo del representante rápido y su
  contrato; no hay dato, migración, action, permiso, endpoint o primitive que
  revertir.
- **Stop condition:** cuarto consumidor de la familia GREEN; pausa antes del
  siguiente overlay.

## Siguiente acción exacta

No iniciar otro lote automáticamente. Si el usuario lo aprueba, ejecutar sólo
`MNT-20260809-016` con `gpt-5.6-terra high`: caracterizar y migrar
`#prospects-import-modal` a CorePines, preservando multipart, endpoint,
CoreFilePond y feedback, y corregir su cierre para que ocurra sólo tras una
respuesta exitosa. Quedan fuera el modal principal, SQL, router, actions,
permisos, dependencias, monolito y ERP.

El usuario aprobó esta fase con `hagamoslo`; el cierre queda registrado a
continuación.

### MNT-20260809-016 — Modal CorePines para importación de Prospectos

- **Status:** `COMPLETED`.
- **Surface/domain:** importación CSV DataPort desde el listado de Prospectos.
- **Goal:** migrar exclusivamente `#prospects-import-modal` a CorePines y
  evitar que una respuesta HTTP correcta con errores de negocio cierre el
  diálogo como si la importación hubiera finalizado correctamente.
- **Model:** implementación `gpt-5.6-terra high`; coordinación
  `gpt-5.6-sol high`; revisión independiente `gpt-5.6-luna high`.
- **Framework decision:** `REUTILIZAR` Modal CorePines `settings/wide` y
  CoreFilePond. El partial DataPort compartido publica un marcador estable de
  resultado; no se añadió otro uploader, modal, endpoint o runtime paralelo.
- **Implemented:** trigger y estado live accesibles; raíz, backdrop, viewport,
  diálogo, header, form, body y footer CorePines; foco inicial estable en
  Cancelar y `CoreFilePond.remount()` en RAF al abrir. El submit queda
  bloqueado con estado `Importando…` durante HTMX y siempre se restaura.
- **Success invariant:** el modal sólo cierra si HTMX confirma respuesta 2xx y
  el HTML contiene `data-dataport-import-ok="1"`. Error HTTP, autorización,
  respuesta sin marcador o `results.errors` no vacío lo mantienen abierto.
  El partial compartido diferencia además éxito de incidencias mediante texto,
  icono y color coherentes.
- **Compatibility verified:** se conserva una sola URL
  `dataport_import&entity=prospects`, target/swap HTMX, multipart, `file`,
  tipos/tamaño y todos los atributos CoreFilePond. No cambian router, action,
  permisos, SQL ni datos.
- **Tests executed:** contrato focal RED con nueve fallos y GREEN 10/10;
  microciclo semántico del resultado RED 1 y GREEN 10/10. Catorce regresiones
  de Prospectos, CorePines, CoreList, Dashboard y scroll PASS; lint PHP,
  `node --check`, `git diff --check` y revisión Luna PASS.
- **Not executed:** navegador/HTMX/FilePond autenticado, importación con CSV
  real, móvil visual ni tenant real.
- **Remaining finding:** `RPR-20260809-023` sigue `OPEN`: cinco de seis
  overlays están migrados; sólo queda `#prospect-modal`.
- **Rollback:** revertir la carcasa/ciclo de importación, el marcador/semántica
  del partial y el contrato focal; no hay dato, migración, endpoint o permiso
  que revertir.
- **Stop condition:** quinto consumidor GREEN; pausa antes del modal principal.

## Siguiente acción exacta

No migrar todavía el modal principal. Si el usuario lo aprueba, ejecutar sólo
`MNT-20260809-017A` con `gpt-5.6-sol high`: caracterizar en modo read-only
`#prospect-modal`, sus estados alta/edición/lectura, campos, Tagify/editor,
acciones, foco, validaciones y dependencias. El entregable será un contrato RED
y un plan de partición por checkpoints; no se modificará runtime en 017A. Se
mantienen fuera SQL, router, actions, permisos, dependencias, monolito y ERP.

El usuario autorizó completar el último hallazgo. La caracterización y la
implementación se cerraron como un único lote con checkpoints TDD internos
porque la frontera de negocio ya estaba desacoplada del overlay.

### MNT-20260809-017 — Modal principal CorePines de Prospectos

- **Status:** `COMPLETED`.
- **Surface/domain:** alta, edición y lectura rápida de la ficha comercial de
  Prospectos.
- **Goal:** cerrar el último consumidor de `RPR-20260809-023` migrando sólo
  `#prospect-modal` y preservando estados, campos, relaciones, editor,
  primitives y endpoints.
- **Model:** implementación/coordinación `gpt-5.6-sol high`; revisión
  independiente `gpt-5.6-luna high`.
- **Framework decision:** `REUTILIZAR` Modal CorePines `settings/wide` y
  componer CoreSelect, CoreTagify, CoreRichEditor, CoreMask y autocompletado de
  dirección existentes. No se creó CSS, runtime, endpoint o helper modal.
- **Implemented:** root/backdrop/viewport/diálogo accesibles, header y cierres
  declarativos, form/body/footer settings, grid responsive de tres columnas y
  scroll contenido. Labels/IDs, tipos, autocomplete, triggers y foco visible se
  normalizaron. La apertura enfoca Tipo en alta/edición y Ver completo en
  lectura; CorePines gestiona portal, Tab, Escape, backdrop, scroll-lock y
  retorno de foco. Los controles ocultos quedan deshabilitados en lectura.
- **Functional correction:** el submit intercepta en captura la primera
  entrega, espera `CoreRichEditor.syncHidden()` y sólo entonces reemite el
  formulario a HTMX, evitando enviar notas desfasadas tras una edición
  inmediata.
- **Compatibility verified:** `create/update`, target/swap HTMX, dataset,
  persona/autónomo/empresa, relaciones, etiquetas, máscaras, CoreSelect,
  CoreTagify, CoreRichEditor, fallback, detalle 360 y modal anidado de
  representante permanecen intactos. No cambian router, actions, SQL,
  permisos, datos ni ERP.
- **Tests executed:** contrato focal RED con siete fallos y GREEN final 12/12;
  microciclos de foco oculto y sincronización async RED 1 → GREEN. Quince
  regresiones adicionales de Prospectos, CorePines, CoreList, Dashboard y
  scroll PASS; lint PHP, script real con `node --check`, `git diff --check` y
  revisión Luna PASS.
- **Not executed:** navegador autenticado, prueba visual móvil/escritorio,
  HTMX con EditorJS real ni tenant real.
- **Finding closed:** `RPR-20260809-023` queda `RESOLVED`; los seis overlays de
  Prospectos consumen Modal CorePines.
- **Rollback:** revertir sólo carcasa/ciclo del modal principal, asociaciones
  accesibles, guard async y contratos temporales; no hay dato, migración,
  endpoint o permiso que revertir.
- **Stop condition:** sexto consumidor GREEN, ledger reconciliado y
  `CYCLE-20260809-003` cerrado.

## Cierre del ciclo 3

`CYCLE-20260809-003` queda `COMPLETED`. `RPR-021`, `RPR-022` y `RPR-023`
están `RESOLVED`; no queda lote, hallazgo o escritor activo. Composer/NPM,
radar de staging, `view=correo`, importación de Tareas y reducción de monolitos
pertenecen a ciclos futuros y no son trabajo parcial de este ciclo.

## Ciclo 4 — ajuste de fecha de registro en Prospectos

`CYCLE-20260810-001` se abrió para un único defecto UX/funcional reproducible
en el modal principal de Prospectos. No reabre el ciclo anterior ni amplía la
migración de CorePines.

### MNT-20260810-001 — Fecha de registro sólo en consulta

- **Status:** `COMPLETED`.
- **Surface/domain:** `views/prospectos.php`, modal principal de alta/edición/lectura.
- **Finding:** `RPR-20260810-001`.
- **Goal:** ocultar `created_at` durante el alta y conservarlo como dato de
  consulta interna al editar o visualizar.
- **Framework decision:** `REUTILIZAR` el campo readonly y el `data-created-at`
  ya existentes; no crear campo POST, endpoint, helper ni primitive nueva.
- **Root cause:** la clase `hidden` y el atributo nativo `hidden` no
  prevalecían sobre el selector más específico
  `.core-pines-modal--settings .core-pines-modal__field`, que fija
  `display: grid`; por ello el campo seguía visible en el alta.
- **Implemented:** CorePines incorpora una guarda específica
  `.core-pines-modal--settings .core-pines-modal__field[hidden]` con
  `display: none !important`. El wrapper nace con `hidden`,
  `openEditOrView()` lo muestra mediante `hidden = false` y `openCreate()` lo
  mantiene oculto mediante `hidden = true`. El input sigue sin `name`, es
  `readonly` y la fecha se rellena desde `data-created-at`; la acción de alta
  conserva el `DEFAULT CURRENT_TIMESTAMP` de la tabla.
- **Compatibility:** no cambian endpoints HTMX, acciones create/update,
  permisos, SQL, datos, CorePines ni el comportamiento de edición/consulta.
- **Tests executed:** contratos de Prospectos, CoreList, CorePines y layering;
  PHP lint y `git diff --check` PASS.
- **Not executed:** navegador autenticado, smoke visual/HTMX real y tenant
  real.
- **Rollback:** revertir la guarda CSS, el atributo/property `hidden` y las
  aserciones contractuales; no hay
  migración ni datos que revertir.
- **Resolution and date:** resuelto el 2026-08-10.
- **Reference commit/diff:** working tree actual sobre `59d3282`.

## Cierre del ciclo 4

`CYCLE-20260810-001` queda `COMPLETED`; `RPR-20260810-001` queda `RESOLVED`.
No queda lote, hallazgo ni escritor activo. El siguiente cambio de Prospectos
debe abrir un lote independiente y conservar el alcance de migración CorePines
sin mezclar nuevas correcciones de dominio.
