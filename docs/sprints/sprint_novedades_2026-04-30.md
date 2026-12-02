# Sprint de Novedades (Cronológico)

Fecha de corte: 2026-04-30  
Ámbito: core + módulos actuales instalables en `modules/`

## 2026-04-30

### Plataforma (Core)
- Nuevo centro `Ayuda y Novedades` dentro del CRM.
- Soporte para ayuda funcional y changelog por módulo desde archivos locales:
  - `help/help.json`
  - `help/changelog.json`
  - `modules/<slug>/help/help.json`
  - `modules/<slug>/help/changelog.json`
- Acceso rápido a ayuda desde topbar (uso ocasional, no intrusivo).

### Módulo Energía
- Alta rápida: acceso a `Nuevo contrato` desde botón `+` superior.
- Mejora de autocompletado postal:
  - sugerencia completa para validar,
  - guardado limpio por campos (calle/CP/ciudad/provincia).
- Configuración de países para autocompletado desde administración del módulo.
- Formulario de contrato más robusto:
  - validación previa al guardado,
  - marcado visual de errores,
  - bloquea envío si faltan obligatorios.
- Formulario dinámico por tipo de contrato (`luz/gas/móvil/fibra/mixto`).
- Campos técnicos configurables por servicio (JSON editable en admin).
- Métricas de informes por servicio (incluye completitud de ficha).
- CRUD mejorado de comercializadoras y gerencias en vistas dedicadas.
- Nueva base de gerencias tipo centro de control:
  - detalle por gerencia,
  - miembros con rol líder/miembro,
  - rendimiento por miembro,
  - distribución y comercializadoras permitidas.

## 2026-04-29

### Módulo HORECA
- Integración de demo de pagos core en flujo de compra/checkout.
- Acción para generar checkout y redirigir al pago.

### Módulo Broker Hipotecario
- Migraciones de normalización de gastos base y compatibilidad legacy.
- Backfill de honorarios de expediente desde simulación.

## Novedades previas activas en el stack actual

### Taller Reparaciones
- Kanban operativo, orden de trabajo completa, timeline y adjuntos.
- Seguimiento público y aprobación/rechazo de presupuesto por cliente.
- Notificaciones internas y correo en eventos clave.

### WP Connector
- Pull incremental de clientes/pedidos WooCommerce.
- Webhooks firmados con idempotencia y cola de eventos.
- Job scheduler integrado en cola general.

---

## Riesgos/observaciones para siguiente sprint
- Unificar estilo visual entre módulos nuevos y legacy.
- Añadir editor visual para campos técnicos de Energía (evitar JSON manual).
- Extender el centro de ayuda con publicación de “Qué hay nuevo” por release.
- Añadir trazabilidad de cambios por entorno (staging/producción).
