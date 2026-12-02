# Booking: agenda directa, bloqueos y comunicaciones de cita

<!-- auditoria-planes:2026-09-08 -->
> **AUDITORIA DE PLANES - 2026-09-08**
>
> ESTADO AUDITADO 2026-09-08: **CUMPLIDO EN PARTE**. El flujo esta entregado; la tarea 10
> esta al 0% y la 9 necesita una herramienta que no existe.
> Evidencia: reserva directa confirmada (`actions/booking/public_book.php:88` envia
> `'status' => 'confirmed'`; `src/Application/Service/BookingService.php:619` proyecta al
> calendario solo si es publica y confirmada); Aceptar/Rechazar retirados, sin
> `actions/booking/accept*.php` ni `reject*.php`; bloqueos gestionados desde el panel
> (`views/booking_panel.php:783-834` con `create_block.php` y `delete_block.php`);
> videollamada por servicio y por cita (`BookingService.php:89-119`, :751-774) con CTA en
> correo (:2106, :2138, :2141, :2166); recordatorios `1d,1h` con deduplicacion real
> (`src/Automation/ReminderCron.php:283-303`, :392, :734-755); prueba en
> `tests/booking_direct_agenda_contract_test.php:85-89`; documentacion viva en
> `.voktty/domains/BOOKING.md:147,255-268`.
> FALTA:
> - `BOOKING-LEAD-100` al 0%: la columna `booking_reservations.prospect_id` existe desde
>   `db/migrations/mysql/20260624_000088_...:25`, pero el proyector escribe siempre `NULL`
>   (`src/Booking/BookingReservationProjector.php:253`). No hay resolucion por correo ni
>   Hover Card de prospecto en Agenda. El propio plan lo bloquea hasta cerrar `CL-500`.
> - No existe ningun script que informe de las solicitudes `pending` historicas. Depurarlas
>   es tarea de datos y exige base viva, pero el INFORME de solo lectura que la habilita
>   si es codigo y no esta escrito.
> SIGUIENTE PASO EXACTO: escribir `bin/audit_booking_pending_reservations.php` de solo
> lectura, con el mismo patron que `bin/audit_automated_task_duplicates.php`, que liste las
> reservas `pending` con hueco aun disponible y las que estan en conflicto.
<!-- /auditoria-planes -->

## Objetivo

Convertir el flujo público de `booking_panel` en una agenda de reserva directa: si un hueco aparece disponible, la cita queda confirmada sin aceptación manual; los días/horas no atendidos se gestionan mediante bloqueos explícitos; cada cita puede tener un enlace opcional de videollamada; y la confirmación y los recordatorios llegan por correo al agendado y al staff correspondiente.

## Diagnóstico comprobado

- `views/booking_panel.php` muestra las reservas `pending` con acciones de aceptar y rechazar.
- `BookingService::createAppointment(..., true)` crea las reservas públicas como `pending`, mientras `availableSlots()` ya excluye reservas activas y eventos `core_calendar_events.event_type = 'booking_block'`.
- El calendario general ya permite crear bloqueos de citas de día completo o por franja mediante `booking_block`; no debe crearse otra tabla de bloqueos ni otra agenda.
- `core_calendar_events` ya tiene `meeting_channel`, `meeting_link`, `reminder_policy`, `reminder_windows` y `reminder_targets`.
- `ReminderCron` ya deduplica ventanas por evento y envía correos al staff; para cumplir este plan debe cubrir también el correo del agendado, con la misma clave de idempotencia.
- Las confirmaciones actuales usan `system_mail_render()` y `smtp_mailer_transactional_send()`, por lo que la nueva comunicación debe extender ese runtime.
- La documentación de `.voktty/domains/BOOKING.md` fija `booking_reservations` como entidad de negocio y el calendario core como proyección única.

## Decisiones funcionales de partida

1. Las nuevas reservas públicas se crean directamente como `confirmed` si el hueco sigue disponible en la transacción; una carrera de disponibilidad devuelve error y no crea una cita parcialmente confirmada.
2. El estado `pending` deja de formar parte del flujo normal y desaparecen las acciones de aceptar/rechazar del panel. Los estados históricos se tratarán en una migración o comando explícito, sin reinterpretar citas antiguas automáticamente hasta medirlas.
3. Los bloqueos seguirán siendo eventos `booking_block` del calendario core, con soporte para día completo, rango de días y franja horaria. El panel de booking ofrecerá un acceso rápido y un listado/gestión de bloqueos, reutilizando la mutación y la proyección del calendario.
4. El enlace de videollamada será opcional, validado como URL, y se guardará asociado a la reserva y a su evento de calendario. El panel permitirá editarlo en la cita; se evaluará además un enlace predeterminado por servicio para que esté disponible desde la confirmación inicial.
5. Una cita confirmada con enlace incluirá un CTA a la llamada y la URL escrita en el correo de confirmación; el mismo dato aparecerá en los recordatorios y en la invitación/ICS si la superficie común lo admite.
6. Los recordatorios serán obligatorios para citas confirmadas: correo al agendado y a los responsables/staff de booking, con deduplicación por cita y ventana. La política no podrá quedar en `none` para este tipo de reserva.

## Plan de trabajo

- [x] 1. Cerrar el contrato de estados y compatibilidad: las altas públicas nuevas usan `confirmed`; `pending` queda solo para históricos/compatibilidad.
- [x] 2. Hacer directa la reserva en `BookingService`: la disponibilidad se valida dentro de la transacción de creación y la proyección confirmada se mantiene en calendario core.
- [x] 3. Limpiar `views/booking_panel.php` y sus actions: se retiran aceptar/rechazar y se añade edición del enlace/canal.
- [x] 4. Componer una gestión de disponibilidad basada en bloqueos: alta rápida, listado y baja de eventos `booking_block` desde el panel.
- [x] 5. Integrar la videollamada en servicio, cita, reserva y proyección; se validan URLs y se conserva el dato en calendario y correo.
- [x] 6. Unificar confirmación y actualización de comunicaciones con el runtime transaccional común.
- [x] 7. Completar recordatorios obligatorios para `booking_staff` y `guest`, con ventanas `1d,1h` y deduplicación por evento/ventana.
- [x] 8. Actualizar contratos y documentación viva del dominio, rutas, mapa técnico y correo.
- [ ] 9. Ejecutar verificación transversal final en entornos SQLite/MySQL y completar la revisión de solicitudes `pending` históricas.
- [ ] 10. **BOOKING-LEAD-100 — lote posterior a CoreList CL-500:** vincular cada reserva pública primero con cliente, después con un único prospecto por email y, si no existe ninguno, crear un prospecto de origen `Reservas online`. Preservar `prospect_id` en proyector/calendario y mostrar el Hover Card correspondiente en Agenda. No mezclarlo con la migración de chrome CoreList.

## Criterios de cierre

- Una reserva pública disponible queda confirmada y visible en el calendario sin intervención del staff.
- Los bloqueos de días y horas son más fáciles de crear desde la agenda y afectan al cálculo público de huecos.
- El enlace de videollamada es opcional, está vinculado a la cita y aparece como CTA y URL escrita en los correos cuando existe.
- El agendado y el staff reciben confirmación y recordatorios por correo, con deduplicación y sin avisos para citas canceladas.
- No existe un calendario, tabla de bloqueos, cron o runtime de correo paralelo.
- SQLite y MySQL conservan semántica equivalente y las superficies legacy siguen siendo compatibles.

## Decisiones cerradas y pendientes operativas

1. **Ventanas de recordatorio — cerrado:** `1d` y `1h` por defecto; el servicio acepta solo tokens válidos y nunca deja una cita confirmada sin ventana.
2. **Enlace predeterminado — cerrado:** se permite por servicio y override por cita; solo URLs `http`/`https`.
3. **Solicitudes `pending` existentes — pendiente operativo:** preparar informe/conversión solo de las que sigan disponibles y tengan datos válidos; las que entren en conflicto quedan para revisión manual, sin borrar ni enviar confirmaciones retroactivas automáticamente.
4. **Destinatarios de staff — cerrado:** todos los usuarios activos con permiso `booking_panel.gestionar`, manteniendo la regla de no duplicar el correo del agendado si coincide con un miembro del staff.

## Límites

- No tocar `admin.php` ni crear rutas físicas nuevas: el contrato sigue siendo `router.php?view=booking_panel` y sus actions declaradas en el core.
- No crear una entidad o calendario paralelo para bloqueos, videollamadas o recordatorios.
- No convertir este plan en una migración general de `mod_booking_*` a `booking_*`; solo se tocará lo necesario para el flujo directo y sus comunicaciones.
- No eliminar históricos ni cambiar estados existentes hasta que el informe de compatibilidad esté aprobado.
- No ejecutar `BOOKING-LEAD-100` hasta cerrar Agenda, Tickets y Extracciones como pilotos CoreList v2; requiere pruebas propias de deduplicación y consentimiento comercial.
