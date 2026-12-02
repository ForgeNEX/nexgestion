# Matriz de Integraciones de Módulos Externos

Fecha: 2026-04-30

Objetivo: cerrar brecha entre módulos externos y capacidades nuevas del core:
- manifiesto declarativo (`provides`, `consumes`, `depends_on`, `suggests`, `integration_points`, `hooks`),
- IA central (histórica; retirada del core),
- pagos (`app_payments()`),
- integraciones externas (`app_integrations()` + `SecretVault`).

## Estado actual (resumen)

- Módulos externos con `provides/consumes` activos:
  - `inventory_sat` (`provides: sat.inventory.core`)
  - `taller_reparaciones` (`consumes: sat.inventory.core`, `integration_points` activo)
- Módulos con `hooks` declarados:
  - `tarjeta_presentacion`
- Módulos con `public_endpoints`:
  - `booking`, `horeca`, `proposals`, `real_estate`, `taller_reparaciones`, `wp_connector`, `tarjeta_presentacion`
- Adopción IA: el antiguo `app_ai()` está retirado; los módulos no deben depender del IA Core legacy.
- Adopción pagos (`app_payments()`): activa en `horeca` (demo funcional).

---

## Matriz módulo -> integración recomendada

## 1) `energia`
- `provides` recomendado:
  - `energy.contracts.pipeline`
  - `energy.liquidations.core`
- `consumes` recomendado:
- No consumir IA Core legacy; usar capacidades agenticas externas si el caso lo requiere.
  - `crm.payments.core` (opcional: cobros de servicios/altas premium)
- IA: fuera del alcance del módulo hasta definir una capacidad agentica externa con contrato propio.
- Integraciones externas:
  - validación de datos de suministro/tarifas por proveedor vía `app_integrations()`.

## 2) `broker_hipotecario`
- `provides`:
  - `broker.pipeline.core`
- `consumes`:
  - `crm.ai.core`
  - `crm.payments.core`
- IA:
  - resumen de expediente,
  - alertas de riesgo documental,
  - propuesta de ruta de cierre.
- Pagos:
  - señal o fee de estudio desde `app_payments()`.

## 3) `real_estate`
- `provides`:
  - `realestate.listings.core`
- `consumes`:
  - `crm.ai.core`
  - `crm.payments.core`
- IA:
  - descripción comercial automática por inmueble,
  - resumen de lead + inmueble.
- Pagos:
  - reserva de visita o señal.

## 4) `contracts`
- `provides`:
  - `contracts.documents.core`
- `consumes`:
  - `crm.ai.core`
  - `crm.payments.core`
- IA:
  - resumen contractual para comercial,
  - checklist de faltantes.
- Pagos:
  - cobro ligado a firma/activación.

## 5) `booking`
- `provides`:
  - `booking.availability.core`
- `consumes`:
  - `crm.ai.core` (opcional)
- IA:
  - clasificación automática de motivo de cita,
  - sugerencia de hueco óptimo.
- Integración ya presente:
  - proveedor de `calendar.providers`.

## 6) `chat_interno`
- `provides`:
  - `chat.activity.core`
- `consumes`:
  - `crm.ai.core`
- IA:
  - resumen diario por canal,
  - extracción de tareas/acuerdos desde anuncios/hilos.

## 7) `servicios_recurrentes`
- `provides`:
  - `recurring.services.core`
- `consumes`:
  - `crm.ai.core` (resumen de renovaciones vencidas)
  - `crm.payments.core` (cobros recurrentes manuales guiados)

## 8) `proposals`
- `provides`:
  - `sales.proposals.core`
- `consumes`:
  - `crm.ai.core`
  - `crm.payments.core`
- IA:
  - borrador de propuesta desde contexto de cliente/prospecto.
- Pagos:
  - enlace de pago al aceptar propuesta.

## 9) `taller_reparaciones`
- Estado:
  - ya consume `sat.inventory.core`.
- Recomendado:
  - `provides: workshop.orders.core` (ya existe),
  - `consumes: crm.ai.core, crm.payments.core`.
- IA:
  - resumen técnico para cliente,
  - priorización de órdenes.
- Pagos:
  - cobro de presupuesto aprobado.

## 10) `inventory_sat`
- Estado:
  - ya provee `sat.inventory.core`.
- Recomendado:
  - IA opcional para recomendaciones de stock mínimo y rotación.

## 11) `horeca`
- Estado:
  - usa `app_payments()` (correcto).
- Recomendado:
  - `provides: horeca.menu.core`,
  - `consumes: crm.ai.core` para copy de carta y upsell.

## 12) `hestiacp`
- `provides`:
  - `hosting.accounts.core`
- `consumes`:
  - `crm.ai.core` (resumen incidencias por cliente)
  - `crm.integrations.core` (ya parcialmente alineado por naturaleza)

## 13) `wp_connector`
- `provides`:
  - `wp.sync.core`
- `consumes`:
  - `crm.integrations.core`
- Integración prioritaria:
  - migrar llamadas a `app_integrations()` + secretos en `SecretVault`.

## 14) `gastos`
- `provides`:
  - `finance.expenses.core`
- `consumes`:
  - `crm.ai.core` (resumen de gasto anómalo)

## 15) `time_tracker`
- `provides`:
  - `time.tracking.core`
- `consumes`:
  - `crm.ai.core` (resumen semanal por usuario/cliente)

## 16) `work_reports`
- `provides`:
  - `reports.worklogs.core`
- `consumes`:
  - `crm.ai.core` (resumen automático para cliente)

## 17) `fichador`
- `provides`:
  - `attendance.clock.core`
- `consumes`:
  - `crm.ai.core` (alertas de desvío horario, opcional)

## 18) `elearning`
- `provides`:
  - `learning.courses.core`
- `consumes`:
  - `crm.ai.core` (resúmenes y objetivos de formación)

## 19) `tarjeta_presentacion`
- Estado:
  - usa hook en `user_profile_cards` y endpoint público.
- Recomendado:
  - `provides: profile.card.public`
  - `consumes: crm.ai.core` (asistente de redacción de bio/links)

---

## Campos de manifest base recomendados (plantilla)

```json
{
  "provides": ["dominio.capacidad.core"],
  "consumes": ["crm.ai.core", "crm.payments.core"],
  "suggests": ["modulo_relacionado"],
  "depends_on": [],
  "integration_points": []
}
```

Notas:
- usar `depends_on` solo cuando sin ese módulo el flujo rompe.
- usar `suggests` para acoplamientos blandos.

---

## Sprint propuesto (ejecutable)

## Sprint A (rápido, 1-2 días)
- Actualizar manifests de:
  - `energia`, `broker_hipotecario`, `real_estate`, `contracts`, `proposals`,
  - `servicios_recurrentes`, `wp_connector`, `time_tracker`.
- Objetivo: declarar `provides/consumes/suggests` sin cambiar lógica.

## Sprint B (IA Core legacy, cancelado)
- No integrar `app_ai()` en módulos externos: el runtime y su configuración han sido retirados.
- Cualquier futura capacidad IA deberá declararse como contrato agentico independiente, con scopes, auditoría y política de privacidad.

## Sprint C (pagos core, 2-3 días)
- Integrar `app_payments()` en:
  - `contracts`,
  - `real_estate`,
  - `taller_reparaciones` (cobro presupuesto).

## Sprint D (integraciones externas, 2-3 días)
- Migrar conectores HTTP a:
  - `app_integrations()->dispatchExternalCall/Batch`,
  - secretos en `SecretVault`.
- Prioridad:
  - `wp_connector`,
  - `hestiacp`,
  - posibles proveedores en `energia`.

---

## Criterio de cierre por módulo

Un módulo queda "alineado con integraciones core" si cumple:
1. Tiene `provides/consumes` declarados cuando aplica.
2. Si usa pagos: solo `app_payments()`.
3. Si usa APIs externas: solo `app_integrations()` + `SecretVault`.
4. Si requiere IA: usar una capacidad agentica externa declarada; nunca `app_ai()` ni settings del IA Core legacy.
5. Pasa `php scripts/validate_module_manifests.php`.
