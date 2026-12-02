# Bitácora — Transfers

## 2026-08-11 — MVP básico

- Se analizó `PROMPTS/reservas` como referencia funcional y visual, sin copiar su almacenamiento ni su integración directa de Redsys.
- Se decidió mantener `transfers` como módulo vertical independiente y combinable con `hospitality_ops`.
- La fuente de verdad del MVP es `mod_transfers_reservations`; el calendario global solo recibe una proyección.
- Punto de parada acordado: después de verificar landing pública, creación de reserva, panel staff, bloqueo y calendario para auditoría visual.

## 2026-08-11 — Continuación autorizada

- Se amplió la reserva vertical con ida/vuelta, referencias de recogida/destino y solapes independientes por tramo.
- La misma fuente `mod_transfers_reservations` conserva ambos intervalos y el calendario proyecta cada tramo sin crear otra agenda.
- Se añadió la migración `20260811_000001_add_round_trip_fields.sql` para MySQL y SQLite.
- Se integró el checkout mínimo de Payments Core con `source_ref` idempotente por reserva y sincronización local del estado económico. No se creó webhook propio.

## Siguiente paso exacto

Ejecutar la instalación del módulo en el tenant de desarrollo y auditar visualmente las tres vistas staff, el modal público por pasos y los estados de confirmación. No ampliar el alcance hasta recibir esa auditoría.

## 2026-08-11 — Reorganización visual del MVP

- La administración queda dividida en `transfers_panel` (reservas), `transfers_calendario` (FullCalendar) y `transfers_catalogo` (rutas, tarifas y vehículos), con navegación interna común y permisos/actions alineados por vista.
- La landing deja de presentar todo el proceso en una única superficie: la página muestra la propuesta y un CTA, y el flujo de reserva se abre en un modal accesible Alpine con pasos de trayecto, vehículo/datos y confirmación.
- Se preservan los endpoints POST, la cotización, la disponibilidad, el pago interno y los campos de ida/vuelta; el cambio es de composición y navegación visual.

## Siguiente paso exacto

Instalar/activar el módulo en el tenant de desarrollo, abrir Reservas, Calendario, Catálogo y la landing pública en escritorio y móvil, y confirmar foco, cierre por Escape/backdrop, navegación entre pasos y retorno tras crear una reserva. Detenerse para auditoría del usuario.

## 2026-08-11 — Corrección de calendario

- El feed `transfers_calendario&action=calendar_feed` devolvía HTTP 500 porque su guard invocaba `auth_get_current_user()` sin el `PDO` obligatorio.
- Se ajustó la llamada al contrato real `auth_get_current_user($pdo)`; no cambian rutas, payloads ni permisos.
