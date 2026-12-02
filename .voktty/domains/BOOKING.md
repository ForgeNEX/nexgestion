# BOOKING ENGINE

## Objetivo
Definir la evolucion de `booking` desde citas basicas a motor core de reservas extensible, manteniendo una sola agenda central y un solo perfil avanzado activo a la vez.

## Decision de arquitectura
- `booking` deja de entenderse como "modulo de citas" y pasa a ser motor core de reservas.
- El comportamiento base siempre existe:
  - crear/editar/cancelar reservas genericas,
  - gestion de disponibilidad minima,
  - proyeccion obligatoria al calendario general del CRM,
  - API unificada para staff, agentes y automatizaciones externas.
- Solo puede existir un perfil avanzado activo a la vez.
- Si no hay perfil activo, el sistema opera en modo `generic`.

## Modelo operativo
- Capa 1: `Booking Core`
  - reserva generica,
  - recurso reservable,
  - participante,
  - reglas de disponibilidad,
  - estados,
  - sincronizacion con calendario core.
- Capa 2: `Booking Profile`
  - activa capacidades extra segun vertical,
  - altera validaciones, campos, vistas y reglas,
  - nunca sustituye el motor base ni crea otro calendario paralelo.

## Restriccion intencional
- Solo un perfil avanzado puede estar activo al mismo tiempo.
- Objetivo:
  - evitar mezclar verticales incompatibles,
  - simplificar UI, datos y API,
  - mantener predecible el comportamiento agentico.

## Modos previstos
- `generic`
  - citas simples por servicio/duracion.
- `restaurant`
  - mesas, zonas, turnos, covers, diary por recurso y plano.
- `vehicle_workshop`
  - boxes, tecnicos, vehiculo, matricula, entrega estimada.
- `room_stay`
  - check-in/check-out, noches, bloqueos y ocupacion.
- `custom`
  - reserva vertical futura soportada por perfil dedicado.

## Regla canonica de calendario
- Toda reserva debe verse en el calendario general del CRM.
- Ningun perfil crea su propia agenda aislada como fuente de verdad.
- El calendario core sigue siendo la superficie comun para:
  - visualizacion transversal,
  - automatizaciones,
  - agentes externos,
  - widgets y recordatorios.
- Las vistas especializadas son superficies derivadas:
  - diary,
  - floor map,
  - dashboard,
  - reports.

## Modelo de datos objetivo
Base comun:
- `booking_settings`
  - configuracion global del motor.
- `booking_profiles`
  - catalogo de perfiles soportados.
- `booking_resources`
  - recursos reservables genericos.
- `booking_resource_groups`
  - agrupaciones visuales/operativas de recursos.
- `booking_services`
  - servicios o plantillas de reserva.
- `booking_reservations`
  - entidad canonica de reserva.
- `booking_reservation_attendees`
  - asistentes, invitados o participantes.
- `booking_availability_rules`
  - horarios, buffers, cierres, excepciones.
- `booking_reservation_meta`
  - metadata flexible por perfil.
- `booking_layouts`
  - planos o layouts de recursos.
- `booking_layout_items`
  - elementos posicionados dentro del plano.

Extension por perfil cuando haga falta:
- `booking_restaurant_tables`
- `booking_restaurant_turns`
- `booking_restaurant_table_links`
- `booking_vehicle_assets`
- `booking_room_units`

## Propuesta de compatibilidad con el esquema actual
Tablas actuales:
- `mod_booking_settings`
- `mod_booking_services`
- `mod_booking_appointments`

Direccion recomendada:
1. Mantenerlas operativas en una primera fase para no romper la UI ni la API actual.
2. Introducir nuevas tablas core con naming neutral (`booking_*`) y migracion de datos.
3. Dejar `mod_booking_appointments` como origen legacy temporal hasta completar la migracion.
4. Sustituir lecturas/escrituras gradualmente desde `BookingService`.

## Las dos tablas de servicios numeran por su cuenta (2026-09)

`mod_booking_services` (legacy) y `booking_services` (nueva) tienen cada una
su propio autoincremento, y lo unico que las une es `legacy_service_id`. **El
numero 3 de una no tiene nada que ver con el numero 3 de la otra.**

Esto costo un fallo de perdida de datos: al borrar un servicio del catalogo
nuevo que no tenia pareja legacy -los crea asi el perfil de restaurante, una
migracion o la API-, el codigo ejecutaba
`DELETE FROM mod_booking_services WHERE id = <id del catalogo nuevo>`, que
casi siempre acertaba con OTRO servicio. Respondia «eliminado», el servicio
pedido seguia en la lista y otro desaparecia sin que nadie se enterara.

Reglas a partir de aqui:

- Nunca interpretar el id de una tabla como id de la otra. Si un servicio del
  catalogo nuevo no tiene `legacy_service_id`, **no tiene pareja**: se edita y
  se borra en su propia tabla.
- Una reserva referencia SIEMPRE el id del catalogo nuevo
  (`booking_reservations.service_id`); el proyector lo traduce al proyectar la
  cita legacy.
- Reservar en publico exige las dos filas -la cita vive en la tabla legacy-,
  asi que un servicio sin pareja responde «Servicio no disponible» en vez de
  colarse con el id de otro.
- Borrar un servicio solo lo impide una cita POR DELANTE: pendiente o
  confirmada Y con fecha futura. Todo lo pasado -incluida una solicitud
  pendiente que nadie contesto- es historia y se queda con
  `service_id = NULL`, sin bloquear nada.
- El motivo de exigir que sea futura: **la agenda arranca filtrada desde hace
  siete dias**. Una cita vieja que bloqueara el borrado no aparece en ninguna
  pantalla, y el usuario se queda con un «no puedo borrar» sin nada que
  cancelar. Por la misma razon el aviso dice cuantas citas hay y cuando cae
  la primera.

Lo fija `tests/booking_service_catalog_test.php`, que lo ejerce contra sqlite
en memoria con el esquema real.

## Entidad de reserva canonica
Campos minimos recomendados en `booking_reservations`:
- `id`
- `profile_code`
- `resource_id`
- `service_id`
- `calendar_event_id`
- `client_id`
- `prospect_id`
- `status`
- `title`
- `notes`
- `starts_at`
- `ends_at`
- `timezone`
- `party_size`
- `source_channel`
- `source_ref`
- `created_by_user_id`
- `updated_by_user_id`
- `created_at`
- `updated_at`

Notas:
- `client_id` y `prospect_id` deben ser opcionales para soportar reservas externas o captacion previa a conversion.
- `calendar_event_id` enlaza la proyeccion oficial al calendario core.
- `profile_code` evita forks de tabla por vertical.

## Estados canonicos
Estados base propuestos:
- `pending`
- `confirmed`
- `rejected`
- `in_progress`
- `completed`
- `cancelled`
- `no_show`

Cada perfil puede mapear estados UI adicionales, pero el almacenamiento canonico debe normalizarse a este conjunto o a uno compatible versionado.

Regla operativa del alta pública:
- un hueco que el motor publica como disponible se reserva directamente en `confirmed`;
- `pending` se conserva únicamente por compatibilidad e histórico y no forma parte del flujo normal ni requiere aprobación manual;
- las cancelaciones y cambios de estado posteriores siguen pasando por el servicio de booking.

### Vinculación comercial de reservas públicas

La creación automática de prospectos es una capacidad del dominio Booking/CRM y no una responsabilidad de `CoreList` ni de `Hover Card`. `BookingCommercialLinker` resuelve el vínculo al crear o actualizar una reserva y el proyector conserva el resultado al reconstruir la proyección legacy.

Contrato:

1. Una reserva con email perteneciente a un cliente conserva prioridad de `client_id` y no crea otro prospecto.
2. Sin cliente, un único prospecto coincidente por email normalizado se enlaza mediante `booking_reservations.prospect_id`.
3. Sin coincidencias se crea un prospecto `persona`, estado `nuevo` y origen `Reservas online`, sin inferir consentimiento de marketing.
4. Coincidencias ambiguas no crean ni enlazan automáticamente; quedan identificadas para revisión y no generan duplicados silenciosos.
5. El vínculo debe sobrevivir a `BookingReservationProjector::syncLegacyAppointment()` y proyectarse también al evento de calendario.
6. Agenda puede entonces componer enlace y `CorePines Hover Card` para cliente o prospecto, manteniendo la reserva como entidad de negocio.

La capa es idempotente por reserva y correo normalizado. Las FK de
`booking_reservations` mantienen `ON DELETE SET NULL`; Agenda compone los
enlaces y Hover Card sólo cuando existe la relación. La fecha de cada fila abre
el Calendario central en su día. Cambiar y cancelar son mutaciones del servicio
que avisan al invitado mediante el correo transaccional existente; eliminar sólo
se permite desde estados no activos y no sustituye una cancelación. El borrado
es transaccional: elimina reserva canónica, metadata y evento proyectado antes
de la fila legacy; si una instalación contiene un espejo huérfano sin esa fila
legacy, lo sanea como una eliminación válida y no deja una cita fantasma.
Las filas heredadas incompletas que carezcan de `legacy_appointment_id` se
eliminan por su `booking_reservations.id` canónico; ese identificador sólo se
acepta como fallback interno de Agenda y no cambia el contrato agentic legacy.

## Recursos
El recurso es la abstraccion central que permite que el mismo motor sirva para distintos negocios.

Ejemplos:
- `generic`: agenda general o profesional asignado.
- `restaurant`: mesa.
- `vehicle_workshop`: box o tecnico.
- `room_stay`: habitacion o unidad.

Campos recomendados en `booking_resources`:
- `id`
- `profile_code`
- `group_id`
- `name`
- `slug`
- `capacity`
- `status`
- `color`
- `sort_order`
- `is_active`
- `meta_json`

## Perfiles
Contrato PHP recomendado:
- `BookingProfileInterface`
  - `getCode(): string`
  - `getLabel(): string`
  - `getCapabilities(): array`
  - `validateReservationPayload(array $payload, array $context = []): array`
  - `normalizeReservationPayload(array $payload, array $context = []): array`
  - `validateAvailability(array $reservation, array $context = []): array`
  - `decorateCalendarPayload(array $reservation, array $context = []): array`
  - `getUiConfig(): array`

Servicios recomendados:
- `BookingEngine`
  - CRUD canonico y reglas base.
- `BookingProfileManager`
  - resuelve perfil activo.
- `BookingCalendarProjector`
  - traduce reserva a `core_calendar_events`.
- `BookingAvailabilityService`
  - calcula huecos, cierres y conflictos.
- `BookingResourceService`
  - maneja recursos y grupos.

## Perfil activo unico
Configuracion recomendada:
- `settings.key = booking_engine_config_v1`

Payload sugerido:
```json
{
  "enabled": true,
  "profile": "generic",
  "timezone": "Europe/Madrid",
  "calendar_projection": "core_calendar_events",
  "features": {
    "public_booking": true,
    "resource_layouts": false,
    "advanced_reports": false
  }
}
```

Reglas:
- Si `profile` no esta definido, se asume `generic`.
- Si se activa un perfil nuevo, el anterior debe desactivarse de forma explicita.
- Las capacidades visibles en UI/API deben derivarse del perfil activo y no de condicionales dispersos.

## Integracion con calendario core
Direccion recomendada:
- `booking_reservations` es la entidad de negocio.
- `core_calendar_events` es la proyeccion operativa compartida.

Contrato de proyeccion:
- una reserva crea o actualiza un evento core;
- el evento core conserva:
  - `event_type` normalizado,
  - `title`,
  - `start_at`,
  - `end_at`,
  - `client_id` o `prospect_id` cuando existan,
  - metadata compacta del perfil/reserva;
- la reserva guarda `calendar_event_id` para sincronizacion directa.

Regla de diseño:
- no duplicar la logica de agenda en cada perfil;
- la visualizacion especializada debe derivarse de la reserva y/o del calendario, no crear otra fuente de verdad.
- una reserva `confirmed` crea o actualiza su evento; una reserva legacy `pending` no se proyecta hasta que un operador la resuelva explícitamente. Rechazar o cancelar elimina esa proyección.

### Disponibilidad y bloqueos

- Los horarios semanales (`booking_schedules`) definen la disponibilidad recurrente.
- Las excepciones se persisten como `core_calendar_events.event_type = 'booking_block'` y el motor las descuenta de los huecos públicos.
- El panel `admin.php?view=booking_panel` ofrece alta y baja rápida de bloqueos por franja, día completo o rango; no existe una tabla paralela de cierres.

### Videollamada y recordatorios

- `meeting_link` y `meeting_channel` pueden definirse por servicio y sobrescribirse por cita; solo se aceptan URLs `http`/`https`.
- La proyección al calendario conserva el enlace y lo incluye en la descripción operativa sin exponerlo fuera de las superficies autorizadas.
- Las citas confirmadas usan por defecto ventanas `1d,1h` y destinatarios `booking_staff,guest`; `ReminderCron` envía el correo a usuarios activos con `booking_panel.gestionar` y al email del agendado, con deduplicación por evento y ventana.
- La confirmación y los cambios de enlace incluyen la URL escrita y un CTA de videollamada cuando existe; sin enlace no se muestra CTA.

## API objetivo
La API actual de booking debe evolucionar desde citas/servicios hacia un contrato neutral.

Fase de compatibilidad:
- mantener:
  - `GET /api/v1/booking/services`
  - `GET /api/v1/booking/appointments`
  - `POST /api/v1/booking/appointments`
  - `POST /api/v1/booking/appointments/{id}/move`
  - `POST /api/v1/booking/appointments/{id}/resize`
  - `GET /api/v1/booking/slots`

Fase objetivo:
- `GET /api/v1/booking/profile`
- `GET /api/v1/booking/capabilities`
- `GET|POST /api/v1/booking/resources`
- `GET|POST /api/v1/booking/reservations`
- `GET|PATCH|DELETE /api/v1/booking/reservations/{id}`
- `POST /api/v1/booking/reservations/{id}/move`
- `POST /api/v1/booking/reservations/{id}/resize`
- `POST /api/v1/booking/reservations/{id}/status`
- `GET /api/v1/booking/availability`
- `GET /api/v1/booking/layouts`

Regla para agentes y n8n:
- la API debe exponer el perfil activo y sus capacidades antes de aceptar operaciones especializadas;
- un agente no debe adivinar si existen mesas, boxes o habitaciones.

## UI objetivo
Modo `generic`:
- formulario simple,
- tabla/lista de reservas,
- calendario general.

Modo `restaurant`:
- dashboard de KPIs,
- diary por mesas y horas,
- plano/sala,
- turnos,
- lista de espera,
- reports de ocupacion, no-show y covers.

Modo `vehicle_workshop`:
- agenda por box/tecnico,
- ficha de vehiculo,
- estado de trabajo,
- hora estimada de entrega.

## Referencias visuales actuales
La carpeta `PROMPTS/tablas` aporta cuatro superficies utiles como guia:
- dashboard resumen de reservas,
- diary/timeline por recurso,
- plano de sala,
- informes.

Eso encaja especialmente bien con `restaurant`, pero tambien valida que el motor debe soportar:
- recursos jerarquicos,
- timeline por franja,
- overlays visuales,
- KPIs de operacion.

## Fases de implementacion recomendadas
### Fase 1
- consolidar `booking` actual como motor generico de citas;
- introducir configuracion `profile=generic`;
- no romper endpoints ni UI existente.

### Fase 2
- crear tablas core `booking_*`;
- migrar datos desde `mod_booking_*`;
- anadir `calendar_event_id` y proyeccion formal al calendario core.

Estado actual:
- fase base ya aterrizada con:
  - `booking_services`
  - `booking_reservations`
  - `booking_reservation_meta`
- la proyeccion `legacy appointment -> booking_reservation -> core_calendar_event` ya existe como puente de compatibilidad.
- el siguiente salto ya no es estructural, sino de evolucion de dominio:
  - mover lectura/escritura primaria desde legacy a `booking_*`,
  - introducir recursos genericos,
  - abrir perfil avanzado `restaurant`.

### Fase 3
- introducir `BookingProfileInterface` y `BookingProfileManager`;
- mover la logica actual a `GenericBookingProfile`.

### Fase 4
- exponer API neutral de reservas/recursos/disponibilidad;
- mantener aliases legacy de `appointments`.

### Fase 5
- implementar `RestaurantBookingProfile`;
- recursos tipo mesa,
- grupos por zona,
- turnos,
- diary,
- layout/plano,
- capacidades y reportes.

### Fase 6
- habilitar perfiles adicionales como `vehicle_workshop` reutilizando el mismo contrato.

## Riesgos a evitar
- meter logica de restaurante directamente en `BookingService`;
- seguir nombrando todo como `appointment` una vez exista mas de un vertical;
- crear un calendario separado para perfiles avanzados;
- soportar multiples perfiles avanzados simultaneos sin una necesidad real;
- acoplar UI avanzada a tablas legacy `mod_booking_*`.

## Recomendacion de ejecucion
La siguiente implementacion deberia cubrir solo:
1. configuracion de perfil activo unico;
2. perfil `generic` como wrapper del booking actual;
3. nueva capa de contratos para perfiles;
4. plan de migracion de datos a `booking_*`.

`restaurant` deberia entrar solo despues de cerrar esos cuatro puntos.
