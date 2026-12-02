# Plan: módulo externo de coaching personal y empresarial

Estado: fases 1–5 implementadas y verificadas · siguiente decisión: smoke visual autenticado y, después, iniciar participantes, recordatorios y visibilidad empresarial.

## Objetivo

Crear un módulo externo instalable para coaches no clínicos que acompañan a
personas, empresas, equipos y negocios hacia objetivos medibles. El módulo debe
gestionar el expediente de acompañamiento completo —descubrimiento, objetivos,
sesiones, acciones, check-ins, documentos y resultados— sobre los contratos del
CRM, sin crear un CRM, calendario, agenda, formulario, gestor documental,
permisos ni sistema visual paralelo.

El enfoque de producto es transformación y ejecución: convertir una visión del
cliente en objetivos, hábitos, acciones, revisiones y evidencias de avance. No
representa terapia, diagnóstico ni historia clínica.

## Ficha de decisión

- **Alcance:** coaching personal y coaching empresarial desde el mismo modelo,
  con una primera UX centrada en el expediente individual y extensión posterior
  a sponsors, equipos, 360 y ROI.
- **Capacidad encontrada:** el core ya ofrece clientes, prospectos, tareas,
  calendario, formularios versionados y enlaces públicos, notas, medios,
  contratos, firmas, notificaciones, informes, permisos, GridStack, CorePines y
  la cabecera canónica `module_hero.php` (`data-ds-component="module-hero"`).
- **Decisión:** componer primero; crear solo las entidades propias del dominio
  coaching y sus adaptadores a los contratos del core.
- **No crear:** `coach_tasks`, calendario propio, agenda propia, constructor de
  formularios, gestor de archivos, portal visual paralelo, roles propios,
  componentes PineUI duplicados o una probabilidad opaca de éxito.
- **Documentación:** este plan es la fuente del trabajo multi-sesión. Cuando
  exista código, el contrato estable vivirá en `modules/coaching/README.md`,
  los hitos en `CHANGELOG.md` y el siguiente paso en `BITACORA.md`.

## Modelo funcional

### Expediente de acompañamiento

`coaching_engagements` representa la relación de coaching y se vincula de forma
explícita a un prospecto durante discovery o a un cliente durante la relación
activa. Debe guardar coach responsable, tipo de coaching, programa o paquete,
estado, fechas, cadencia, metodología, objetivo general y política de
confidencialidad. La conversión prospecto → cliente debe conservar el histórico
y evitar duplicar el expediente.

### Participantes

`coaching_participants` permite modelar coachee, sponsor, pagador, responsable
de RR. HH., manager, miembros de equipo y otros coaches. Cada participante debe
tener un rol y una visibilidad distinta; el sponsor recibe resultados acordados,
no notas privadas del coach.

### Objetivos y ejecución

El módulo tendrá objetivos SMART, indicadores con valor inicial/actual/objetivo,
acciones, responsables, fechas límite, hitos, bloqueos y revisiones. Las
acciones que requieran trabajo del staff se crearán mediante la tarea real del
CRM y se conservará el vínculo/idempotencia en el dominio del módulo.

### Sesiones

Una sesión tendrá preparación, asistencia, temas, nota privada, resumen
compartible, decisiones, acciones nuevas, valoración y próxima sesión. La
sesión se guardará como dato propio del expediente cuando necesite historial y
se proyectará a la agenda/calendario del CRM; no se almacenará la agenda en el
calendario como sustituto del dominio.

### Formularios y check-ins

El módulo consumirá el constructor de formularios del core. Mantendrá solamente
la asignación del formulario a un expediente, sesión, programa o participante,
además de la respuesta y versión recibidas cuando el contrato del core lo
requiera. Las plantillas iniciales serán:

- discovery y expectativas;
- consentimiento y acuerdo de coaching;
- situación inicial y valores;
- definición de objetivos;
- check-in periódico;
- preparación y feedback de sesión;
- revisión mensual;
- evaluación de cierre;
- evaluación 360 y revisión del sponsor para coaching empresarial.

### Documentos y privacidad

Los archivos usarán `core_media` y sus contratos de permisos. El módulo
distinguirá nota privada del coach, reflexión privada del cliente, documento
compartido, recurso educativo, contrato/consentimiento y documento visible para
el sponsor. La visibilidad será explícita, auditable y denegada por defecto.

La primera versión se limita a coaching no clínico. No se modelarán diagnósticos,
tratamientos ni historia médica. Cualquier ampliación hacia datos sanitarios o
psicológicos requerirá una decisión de cumplimiento independiente.

## Indicadores de transformación

La primera versión no presentará una probabilidad matemática de éxito. Publicará
indicadores explicables y separados:

1. **Progreso de resultados:** avance de objetivos e indicadores acordados.
2. **Salud del proceso:** asistencia, acciones completadas, check-ins y
   continuidad.
3. **Riesgos:** objetivos estancados, bloqueos, acciones vencidas, baja
   participación o falta de apoyo empresarial.

Cada cálculo debe guardar versión, factores, fecha y posibilidad de revisión
manual. No usará rasgos sensibles ni inferirá emociones o personalidad como
hechos. Una predicción futura solo podrá estudiarse con datos suficientes,
explicabilidad, gobierno del dato y revisión humana.

## Integración con el framework

| Necesidad | Contrato que debe consumirse |
| --- | --- |
| Cliente/prospecto | `crm_core.clients`, `crm_core.prospects`, perfiles y campos propios con ownership del módulo |
| Trabajo operativo | `crm_core.tasks` / `TaskService`; nunca tareas paralelas |
| Sesiones y hitos | calendario y `calendar.providers`; nunca agenda paralela |
| Formularios | builder, versiones, enlaces públicos, respuestas y relación CRM del core |
| Documentos | `core_media`, `app_media()`, `CoreFilePond` y elFinder del core cuando el contexto requiera explorar medios |
| Contratos y consentimiento | módulo/contrato `contracts` y `crm.signatures.core` cuando proceda |
| Avisos | `core_notify()` y correo común solo para comunicaciones justificadas |
| Informes | `reports.catalog`, CoreList y exportación común |
| UI | `module_hero.php`/`data-ds-component="module-hero"`, `CorePines`, `CoreList`, `CoreSelect`, `CoreDatepicker`, `CoreFilePond`, `CRMECharts`, GridStack, Theme V2 y feedback HTMX global |
| IA contextual | hooks `ai.context.customer` y `ai.context.prospect`, con bloques mínimos y no sensibles |
| Seguridad | permisos declarados en `manifest.json`, guard común del módulo y contratos de tenant/grupo del core |

Las vistas deben reutilizar el shell de espacios/dashboards y los patrones del
catálogo UI. No se incorporarán vendors nuevos mientras una primitive del core
resuelva la necesidad.

## Fases de ejecución

1. **Contrato y esqueleto:** confirmar slug, manifest, `depends_on/consumes`,
   permisos, mounts, límites de privacidad y estructura distribuible del módulo.
   → Verificar: validador de manifest y checklist de superficies sin rutas
   físicas ni contratos legacy.
2. **Expediente base:** migraciones MySQL/SQLite para expedientes,
   participantes, estados y auditoría; ficha principal y mount en perfil de
   cliente. → Verificar: alta desde prospecto/cliente, transición de conversión,
   aislamiento por tenant y permisos por acción.
3. **Objetivos y ejecución:** objetivos, indicadores, hitos, bloqueos y vínculo
   con tareas reales. → Verificar: una acción aparece en Tareas, conserva
   asignado/fecha y no duplica tareas al reintentar.
4. **Sesiones y agenda:** sesiones, notas privadas/compartidas, revisiones y
   proyección `calendar.providers`. → Verificar: rango de calendario acotado,
   enlace navegable al expediente y separación entre evento y tarea.
5. **Formularios y check-ins:** asignaciones, snapshots de versión, respuestas,
   recordatorios y plantillas de coaching sobre el builder del core. → Verificar:
   respuesta vinculada al participante/expediente y versión histórica intacta.
6. **Documentos y acuerdos:** medios, recursos, consentimientos, contratos y
   firma experimental solo mediante el contrato publicado. → Verificar:
   visibilidad privada/compartida/sponsor, trazabilidad, descarga autorizada y
   ausencia de escrituras bajo la carpeta del módulo.
7. **Dashboards e indicadores:** dashboard de coach, espacio del cliente,
   informes personales y panel empresarial agregado; layout configurable con
   GridStack y gráficas CoreECharts. → Verificar: progreso, salud y riesgos son
   reproducibles, explicables y filtrados por permisos.
8. **Empresarial, automatización e IA:** equipos, sponsor, 360, revisiones de
   impacto, recordatorios idempotentes, resúmenes y sugerencias con aprobación
   humana. → Verificar: separación de notas privadas y reporting empresarial,
   notificaciones accionables y hooks IA sin datos sensibles.
9. **Verificación transversal — siempre última:** lint PHP, validación de
   manifest, auditorías de endpoints/superficies/storage, migraciones MySQL y
   SQLite, pruebas de autorización, idempotencia, HTMX, calendario, medios,
   formularios y smoke visual responsive con CorePines y `module_hero`.

## Criterios de aceptación del MVP entregado

- El módulo se instala y activa desde `GestorModulos` con SQL MySQL/SQLite.
- Un coach puede crear un acompañamiento personal, empresarial o de equipo y
  vincularlo a un cliente CRM.
- Puede definir objetivos con indicador, fecha, estado y progreso; el progreso
  agregado se recalcula de forma explicable.
- Puede registrar sesiones y verlas en el calendario global mediante
  `calendar.providers`.
- Puede consultar un dashboard con expedientes, progreso, sesiones y bloqueos,
  además de la ficha del expediente.
- El recorrido de ejemplo permite visualizar el MVP sin datos previos.
- No existe duplicación de calendario, tablas, heroes, permisos ni primitives
  visuales del framework.

Las capacidades de participantes empresariales, sponsors, recordatorios,
visibilidad avanzada y reporting agregado quedan como fases siguientes. Las
tareas reales del CRM, formularios, documentos/notas, calendario, informes y
métricas comparativas ya tienen conexión funcional en la fase 0.3.0.

## Fuera de alcance inicial

- terapia, diagnóstico o historia clínica;
- probabilidad automática de éxito;
- videollamadas, chat o aplicación móvil propios;
- facturación, pagos, agenda o formularios paralelos;
- marketplace de coaches;
- análisis automático de emociones, personalidad o rasgos protegidos.

## Siguiente paso exacto

Instalar/activar `coaching` en el tenant de desarrollo, cargar el recorrido de
ejemplo y ejecutar el smoke visual del ciclo completo: compromiso con tarea
core, resultado de sesión y comparación de dos check-ins. Después iniciar
participantes, recordatorios y visibilidad empresarial.
