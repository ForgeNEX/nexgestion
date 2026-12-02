# Work Reports: tareas en ruta, ejecución móvil y bandeja CRM

## Objetivo

El encargado crea en CRM una tarea en ruta para una fecha, con equipo,
itinerario y formularios. Los trabajadores asignados sólo la consultan y
ejecutan desde la app: ven el mapa y el orden, abren la navegación en Google
Maps, rellenan los partes exigidos y entregan la ejecución. El CRM recibe una
bandeja clara de completados, pendientes y devueltos.

La tarea es intencionadamente genérica: puede representar una entrega, una
reparación, una asistencia in situ o cualquier otro servicio. La plantilla
asignada define qué se debe acreditar, no un tipo rígido de tarea.

## Diagnóstico actual

- Ya hay una base aprovechable: planificador Leaflet, puntos ordenados,
  asignación de un técnico por punto, plantillas con texto/check/foto/documento
  y listado de partes.
- No existe todavía la tarea asignable: un plan es único por fecha, no tiene
  miembros múltiples ni formularios vinculados. El trabajador puede elegir
  cualquier plantilla al crear un parte.
- Un parte con `plan_point_id` completa el punto sin comprobar pertenencia al
  técnico ni que se hayan cumplido formularios requeridos. Las transiciones de
  ruta están protegidas para gestión, no para operación de campo.
- El historial de partes no es una bandeja de entregas: no filtra ni organiza
  revisión por tarea, punto, trabajador y estado.

## Reglas de entrega

- Un formulario general acredita la tarea, pero no completa por sí mismo sus
  puntos.
- Un formulario exigido en un punto, enviado desde ese punto, lo marca como
  completado y deja autor, fecha y evidencias. Si hay más de un formulario
  obligatorio, se completa al entregar el último.
- El trabajador puede informar que está en ruta/en curso, bloquear con motivo o
  solicitar reprogramación. Bloquear, reprogramar o cancelar exige comentario;
  el encargado decide la acción posterior desde CRM.
- Los borradores son privados de la ejecución asignada y recuperables por el
  equipo asignado; no contaminan la plantilla ni otra tarea que use el mismo
  formulario.

## Plan

- [ ] Definir el ciclo de una tarea: borrador → asignada → en ejecución →
  entregada → revisada/devuelta → cerrada, y los estados derivados de cada
  punto. Incluir desenlaces de ejecución: completada, completada con
  seguimiento, bloqueada/no realizada, reprogramada y cancelada. → Verificar
  una matriz de transiciones, actor autorizado, evidencia obligatoria y mensaje
  de usuario por cada acción.

- [ ] Evolucionar `work_route_plans` para admitir varias tareas el mismo día e
  introducir miembros de tarea, formularios asignados y su alcance: general de
  tarea o específico de punto. Una misma plantilla podrá reutilizarse en muchas
  tareas; cada asignación conservará su instantánea para que cambios posteriores
  no alteren trabajos ya programados. → Verificar migraciones MySQL/SQLite y
  compatibilidad con los planes/partes ya existentes.

- [ ] Modelar cada entrega como cumplimiento de un formulario asignado, ligado
  a tarea, punto opcional y trabajador. La entrega compartida por equipo tendrá
  un autor identificado; su borrador pertenecerá a esa ejecución concreta, nunca
  a la plantilla global. Impedir completar una tarea/punto hasta que sus
  entregas obligatorias estén realizadas o exista un desenlace alternativo
  justificado. → Verificar que un usuario ajeno, una plantilla no asignada o un
  punto ajeno no puedan cerrar nada.

- [ ] Renovar el CRM de planificación: crear tarea con fecha, miembros,
  itinerario/puntos y formularios; permitir asociar formularios generales y por
  punto; mostrar progreso real de entregas. Reutilizar `module_hero`, listas y
  feedback del core, conservando el mapa y las rutas de Google. → Verificar una
  asignación completa a dos trabajadores con formularios de ambos alcances.

- [ ] Crear la bandeja CRM de ejecuciones: filtros por fecha, tarea, cliente,
  punto, trabajador, plantilla y estado; detalle legible de respuestas y
  evidencias; acciones de aprobar, devolver con comentario y cerrar. →
  Verificar que el encargado encuentre y revise una entrega sin leer JSON.

- [ ] Publicar `work_reports` en Staff Mobile mediante su adaptador local:
  “mis tareas”, detalle de tarea, puntos y formularios pendientes, siempre
  filtrados por el trabajador autenticado y por módulo activo del tenant. →
  Verificar contrato API con trabajador asignado, no asignado y responsable.

- [ ] Construir la experiencia Flutter de ejecución: lectura de tarea, mapa
  sólo de consulta con puntos numerados, lista ordenada, apertura de la ruta o
  destino en Google Maps, contactos accionables y formularios dinámicos de la
  tarea. No habrá edición de rutas, plantillas ni asignaciones en móvil. →
  Verificar ruta de varios puntos, navegación externa y los cuatro tipos de
  campo hoy soportados (texto, check, foto y documento).

- [ ] Cerrar la ejecución móvil: guardar/recuperar borradores si hay mala
  conexión, subir evidencias, enviar formularios o declarar un desenlace
  alternativo con motivo y actualizar el progreso sin exponer IDs ni estados
  técnicos. → Verificar reintento tras fallo de red y que una entrega enviada,
  bloqueada o reprogramada aparezca en la bandeja CRM asociada correctamente.

- [ ] Validar el ciclo completo y actualizar la documentación local del módulo:
  encargado crea/asigna; técnico realiza; encargado revisa o devuelve; técnico
  corrige; encargado cierra. → Verificar permisos backend, contratos móviles,
  PHP/Flutter y recorrido manual CRM + Android.

## Decisiones cerradas

- Un formulario general se entrega una vez por el equipo y conserva quién lo
  entregó; los formularios por punto se exigen en cada punto configurado.
- El trabajador puede marcar la tarea en curso, comunicar bloqueo y entregar el
  formulario final desde móvil.
- Una devolución reabre solamente el formulario devuelto, no todo el punto ni
  la tarea.
- Los formularios son reutilizables y configurables en CRM. Su asignación a una
  tarea crea una ejecución independiente con borrador recuperable.

## Fuera de alcance de esta fase

Configuración móvil, edición de plantillas/rutas, planificación de personal,
analítica avanzada, presupuestos y Taller Reparaciones. Taller reutilizará este
patrón de asignación/ejecución una vez aceptado Work Reports.
