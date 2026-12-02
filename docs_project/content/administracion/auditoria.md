# Configuración: Auditoría (Activity Log)

## Propósito
Visibilidad y cumplimiento normativo. El sistema rastrea de forma silenciosa todas las operaciones `INSERT`, `UPDATE` y `DELETE` en tablas críticas.

## Qué se registra
- **Actor:** ¿Quién hizo el cambio? (ID del usuario o del sistema automatizado).
- **Acción:** Creación, Actualización, Eliminación.
- **Entidad:** ¿Qué tabla se modificó? (ej. `clients`, `invoices`).
- **Data (Payload):** El estado anterior (before) y el estado nuevo (after) en formato JSON, para ver exactamente qué campos cambiaron.
- **Fecha y Hora:** Timestamp exacto del suceso.

## Uso en Troubleshooting
Si un cliente desaparece o el precio de un pedido cambia misteriosamente, el administrador puede buscar en Auditoría por el ID del registro y ver la historia completa de alteraciones.
