# Coaching · módulo externo

MVP de coaching personal y empresarial no clínico para convertir visión en
objetivos, sesiones y progreso. El módulo no crea un CRM paralelo: usa clientes,
prospectos, permisos, agenda/calendario, formularios, medios, informes y UI del
framework NEXGestion.

## Estado

- versión: `0.3.0`
- estado: MVP visualizable
- slug: `coaching`
- tablas propias: `coaching_engagements`, `coaching_goals`, `coaching_sessions`, `coaching_checkins`

## Qué funciona en el MVP

- dashboard con KPIs de expedientes, progreso, sesiones y bloqueos;
- dashboard básico con acciones rápidas y alta de acompañamiento en modal
  CorePines;
- alta de acompañamientos personal, empresarial o de equipo;
- vinculación opcional con un cliente del CRM;
- ficha de expediente diferenciada, con objetivos y agenda como espacio de
  trabajo operativo;
- alta de objetivos y sesiones mediante modales CorePines, manteniendo el
  expediente en lectura por defecto;
- edición del progreso, estado, indicador y fecha de los objetivos mediante el
  modal CorePines reutilizable;
- compromisos y acciones vinculados a objetivos, sesiones y responsables;
- creación opcional de la tarea equivalente en el core mediante `TaskService`,
  con relación a cliente/prospecto y procedencia `coaching_action`;
- registro operativo de sesiones con asistencia, agenda, notas privadas,
  resumen compartible, decisiones, próximos pasos y valoración;
- dashboard de ejecución con pendientes, vencimientos y bloqueos;
- alta y actualización de objetivos y progreso;
- programación de sesiones;
- check-ins creados sobre formularios publicados del core, con enlaces públicos
  por acompañamiento y lectura de respuestas por `public_link_id`;
- notas de bitácora mediante `actions/notas/upsert_external.php` y documentos
  registrados en `core_media` mediante `app_media()`;
- proyección de sesiones mediante `calendar.providers`;
- informe `coaching.evolucion` mediante `reports.catalog`, con exportación y
  detalle navegable;
- comparación de check-ins sobre respuestas numéricas, conservando la versión
  y snapshot del formulario del core;
- mount en sidebar, dashboard y ficha de cliente;
- hooks de contexto IA para cliente y prospecto;
- recorrido de datos de ejemplo cargable una única vez desde un módulo vacío.

## Contratos que consume

- `crm_core.clients`, `crm_core.prospects`, `crm_core.calendar`,
  `crm_core.notifications`, `crm_core.tasks`, `crm_core.forms`, `crm_core.media`,
  `crm_core.notes` y `crm_core.ai.context`;
- `views/partials/module_hero.php` / `data-ds-component="module-hero"`;
- CoreList mediante `views/partials/core_table.php`;
- `CoreSelect`, `CoreDatepicker`, `CoreFilePond` y `CRMECharts` cuando se
  incorporen formularios, documentos y evaluaciones;
- CorePines y el layout GridStack del dashboard mediante el shell del CRM.
- CoreField (`ui_field_classes`) y CoreButton (`ui_button_classes`) para
  controles convencionales, combinados con los hooks estructurales CorePines.
- `CoreFilePond` en la carga de documentos, montado mediante
  `window.CoreFilePond.mount()` y con el submit multipart existente.

## UIX

| Familia | Estado | Evidencia |
| --- | --- | --- |
| Formularios y acciones | `adopted` | Panel y ficha consumen CoreField/CoreButton, CoreSelect, CoreDatepicker y CorePines; `tools/coaching_engagement_uix_contract_test.js` verifica los seis payloads y mounts. |
| Upload | `adopted` | CoreFilePond preserva el input `coaching_media`, multipart y límite backend de 12 MB; test focal de runtime. |
| Estados, badges, progreso y paleta | `adopted` | Panel, ficha y mounts declaran CoreStates/Theme V2; `php scripts/audit_module_ui_primitives.php coaching --limit=0` da 0 desviaciones estrictas. |
| Tablas | `adopted` | CoreList mediante `views/partials/core_table.php`. |

No se rebaselineó el auditor. El smoke visual autenticado sigue pendiente.

No se crean tareas, calendarios, formularios, gestores documentales, roles o
primitives visuales paralelos.

## Rutas staff

- `router.php?view=coaching_panel`
- `router.php?view=coaching_engagement&id=<id>`
- El panel es la vista de resumen; la ficha es la vista operativa. La ficha
  nace en lectura y sus acciones de alta/edición usan `CorePines.openModal()` y
  `data-core-pines-modal-root="1"`.
- Las acciones de ejecución pertenecen al dominio coaching, pero la tarea
  operativa se crea por `App\Application\Service\TaskService`; no existe una
  tabla paralela de tareas.
- El módulo mantiene sus hooks y mounts de cliente/prospecto; los informes se
  publican por `reports.catalog` y el calendario por `calendar.providers`.
- acciones declaradas en `manifest.json`, todas protegidas por
  `actions/_guard.php`.

## Próxima ampliación

Selección de participantes, recordatorios, visibilidad más granular de la
bitácora, indicadores versionados y el modelo empresarial de participantes,
sponsors, 360 y reporting agregado.

## Instalación y validación

El instalador del CRM ejecuta los SQL del manifest. Para una validación aislada:

```bash
php -l views/panel.php
php -l views/engagement.php
php -l actions/_guard.php
php -l actions/engagement_save.php
php -l actions/goal_save.php
php -l actions/session_save.php
php -l actions/demo_seed.php
php scripts/validate_module_manifests.php
php scripts/audit_public_endpoints.php
php scripts/audit_public_aliases.php
php scripts/audit_public_dispatchers.php
```
