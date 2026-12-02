# Changelog — Transfers

## 0.1.0 — MVP auditable

- Añadido módulo externo activable por tenant.
- Añadidas tablas propias de rutas, vehículos, reservas y bloqueos con catálogo inicial de Mallorca.
- Añadida landing pública Alpine con cotización y reserva.
- Añadida gestión staff, estados, disponibilidad y calendario FullCalendar.
- Añadida proyección al calendario global del CRM.

## 0.2.0 — Paridad básica de trayecto

- Añadidos viajes de ida y vuelta con precio doble y dos intervalos de disponibilidad.
- Añadidas referencias textuales para puntos no aeroportuarios.
- Añadida proyección de ambos tramos en el calendario y migración compatible para instalaciones existentes.

## 0.3.0 — Payments Core y catálogo staff

- Añadida gestión staff mínima de rutas/tarifas y vehículos.
- Añadida selección pública de pago a la llegada, tarjeta o Bizum.
- Los pagos online crean órdenes idempotentes en Payments Core con `source_module=transfers`.
- La reserva conserva el estado operativo separado de `payment_status` y sincroniza el estado de la orden Core al abrir el panel o la landing de retorno.

Pendiente fuera de este bloque: conciliación avanzada, reembolsos, importación histórica, reglas avanzadas de precio, SEO, emails/cron y operación de conductores.

## 0.3.1 — Corrección de feed de calendario

- Corregido el guard de acciones para pasar la conexión PDO requerida por el contrato actual de autenticación.
- El feed `calendar_feed` vuelve a responder JSON válido para FullCalendar en sesiones autenticadas.
