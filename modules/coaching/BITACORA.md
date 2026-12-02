# Bitácora · Coaching

## Normalización UIX de ficha, panel y mounts — 2026-09-25

La ficha conserva los seis payloads y sus actions/permiso/HTMX, y adopta
CoreField/CoreButton/CoreSelect/CoreDatepicker/CoreFilePond/CorePines. El
upload sigue enviando `coaching_media` como multipart al action existente, con
límite de 12 MB. Panel y mounts de cliente, dashboard y sidebar consumen
CoreStates/Theme V2; se retiró `coaching_accent_classes()` tras eliminar todos
sus consumidores. No cambian rutas, permisos ni consultas.

`tools/coaching_engagement_uix_contract_test.js`, PHP lint, Node check, auditor
de primitivas y `git diff --check` pasan. La auditoría estricta del módulo da
0; no se rebaselineó.

Siguiente paso exacto: smoke visual autenticado de panel, ficha y mounts en
claro/oscuro y móvil, comprobando modales, estados/progreso y adjunto; después
tomar la siguiente medición global y elegir otro módulo sin cambios
concurrentes. Excluir `modules_lab/` y `docker/`.

## Normalización UIX del panel — 2026-09-25

Los seis controles del modal de alta combinan el hook estructural
`core-pines-modal__input` con CoreField; los cuatro CTA auditados usan
CoreButton sin retirar los alias CorePines. El test
`tools/coaching_panel_uix_contract_test.js` renderiza el formulario con los
helpers reales del core y valida nombres/orden, mounts, etiquetas, action,
permiso, HTMX y navegación. Auditoría `coaching` 121 → 111, con estrictos
86 → 76, sin rebaseline. PHP lint, test focal, guard global JS y diff-check
pasan; falta smoke visual autenticado.

Siguiente paso exacto: revisar `views/engagement.php` por bloques junto a sus
actions, manifest y mounts; separar controles convencionales de interacciones
con Alpine/CorePines y preservar payloads, permisos y HTMX antes de editar.

## Estado actual

La fase 0.3.0 está implementada y verificada: instalación/activación mediante
`GestorModulos`, dashboard, expediente, objetivos, compromisos, tareas core,
sesiones operativas, check-ins comparativos, datos de ejemplo, calendario,
informes y contratos del framework.

La interfaz 0.3.0 queda diferenciada en resumen y ficha operativa: las altas de
acompañamiento, objetivos y sesiones se abren mediante modales CorePines; la
ficha de objetivos nace en lectura y `Editar progreso` abre el mismo modal con
los valores precargados. La ficha también permite crear compromisos y registrar
el resultado de una sesión, además de crear
check-ins sobre Formularios publicados, notas externas y documentos en Medios.

## Siguiente paso exacto

Comprobar visualmente en navegador autenticado el ciclo completo de un
acompañamiento: crear compromiso con tarea core, registrar resultado de sesión,
consultar pendientes y comparar dos respuestas de check-in. Después abordar
participantes, recordatorios y visibilidad empresarial.

## Corrección de navegación — 2026-08-09

Las acciones HTMX del expediente ya conservan el `engagement_id` al volver a
renderizar la vista operativa. Los enlaces del panel y del contexto de cliente
actualizan también la URL mediante `hx-push-url`, evitando perder el expediente
al navegar o guardar objetivos y sesiones.

## Vista operativa de objetivos — 2026-08-09

Los accesos rápidos de revisión y mapa de avance del panel dejaron de ser
enlaces hash: ahora desplazan la vista con botones internos y no provocan una
navegación silenciosa al portal. Los objetivos del expediente se renderizan en
modo lectura; el botón `Editar progreso` abre el modal CorePines con el objetivo
seleccionado y sincroniza CoreSelect/CoreDatepicker antes de guardar. Verificado
con render SQLite, `node --check`, actualización de objetivo y `git diff
--check`.

Siguiente paso exacto: smoke visual autenticado de abrir/editar un objetivo y
confirmar que el expediente permanece en la misma URL tras guardar.

## Evolución funcional hasta check-ins comparativos — 2026-08-09

Se completaron las cinco superficies del objetivo: compromisos vinculados a
objetivos, sesiones operativas, tareas y bloqueos sobre capacidades core,
dashboard de ejecución e histórico comparativo de check-ins. Las tareas se
crean mediante `TaskService` con relación a cliente/prospecto y procedencia
`coaching_action`; las respuestas conservan el `form_version_id` y su snapshot
del core. También se añadió el proveedor `coaching.evolucion` en
`reports.catalog`.

Verificado con SQLite: migración compatible de instalaciones existentes,
creación de acción + tarea, registro de sesión, comparación de respuestas,
render operativo, sintaxis JavaScript y validadores de módulos. El siguiente
paso es exclusivamente smoke visual autenticado; el objetivo se detiene aquí
hasta que se solicite la siguiente fase.
