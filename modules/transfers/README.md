# Transfers

Módulo externo independiente para reservas de transfers de vehículos. Puede activarse en un tenant junto a `hospitality_ops` o cualquier otro módulo sin compartir tablas operativas.

## MVP auditable

- Landing pública Alpine en el alias `transfers`, con entrada limpia y flujo modal por pasos para cotización, vehículo, datos y confirmación.
- Referencias textuales de hotel/calle para lados que no son aeropuerto y disponibilidad validada para ambos tramos.
- Creación de reserva pública o manual desde el CRM.
- Vinculación oportunista con `clients` o `prospects` por email/teléfono, conservando siempre los datos de la reserva.
- Gestión staff de reservas y estados `pending`, `confirmed`, `in_progress`, `completed` y `cancelled`.
- Administración separada en vistas de Reservas, Calendario y Catálogo; rutas, tarifas y flota ya no se renderizan dentro de la bandeja operativa.
- Pago a la llegada o checkout online por tarjeta/Bizum mediante Payments Core cuando el tenant lo tiene habilitado; el estado económico permanece separado del operativo.
- Bloqueos globales o por vehículo y comprobación de solapes.
- Calendario FullCalendar especializado y proyección al calendario global mediante `calendar.providers`.

## Contratos

El módulo usa exclusivamente `mod_transfers_*` para su fuente operativa y declara sus vistas, acciones, endpoint público y mounts en `manifest.json`. La conciliación avanzada de pagos, migración histórica desde `PROMPTS/reservas`, SEO programático, notificaciones y automatizaciones son fases posteriores.

Instalación: usar el instalador de módulos del CRM con `db/install.mysql.sql` o `db/install.sqlite.sql`. Para la auditoría visual se puede abrir el enlace de landing del panel o `app_public_url('transfers')`.
