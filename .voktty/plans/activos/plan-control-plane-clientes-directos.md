# Plan: Control Plane como área de cliente directo

<!-- auditoria-planes:2026-09-08 -->
> **AUDITORIA DE PLANES - 2026-09-08**
>
> ESTADO AUDITADO 2026-09-08: **CUMPLIDO EN PARTE**. Codigo entregado; queda operacion.
> Evidencia: `docker/control_plane/migrations/mysql/20260812_0026_customer_accounts_and_tenant_ownership.sql:25`
> crea `tenant_account_memberships`; el area de cliente existe en
> `docker/control_plane/app.py:6775` (`GET /account`), :7027 (onboarding), :6951, :6986, :7236;
> las fichas administrativas en :7784, :7985, :8120, :8186, :8312, con
> `tests/test_admin_entity_profiles.py` (20 pruebas); politica de 14 dias en :1076 y
> conversion cortesia->prueba en :2609; `tests/test_google_control_auth.py` con 40 pruebas.
> FALTA: el smoke autenticado de punta a punta (Google nuevo -> alta -> cola -> CRM ->
> vencimiento -> Checkout -> reactivacion) y la seccion de despliegue/rollback, que hoy no
> existe en `docker/control_plane/README.md`.
> BLOQUEO DURO: acceso al host, cliente OAuth Google verificado y claves Stripe live.
> NO EVALUABLE desde el repositorio.
> SIGUIENTE PASO EXACTO: ejecutar el smoke en staging y volcar el resultado como seccion
> "Despliegue y smoke de venta directa" en `docker/control_plane/README.md`.
<!-- /auditoria-planes -->

## Estado

Activo. Aprobado el 2026-08-12.

## Objetivo

Convertir el área de cuenta de plataforma en el espacio para compradores
directos: identidad Google/contraseña, uno o varios tenants propios,
onboarding, prueba, facturación y seguimiento de provisioning.

## Decisiones cerradas

- Una cuenta puede acumular capacidades `customer`, `partner` y administración;
  partner es atribución comercial, no la identidad propietaria.
- Una identidad Google nueva crea una cuenta cliente activa y comienza el
  onboarding; ser partner requiere promoción explícita de Administración.
- Primer tenant directo: prueba de 14 días sin tarjeta. Una cuenta con algún
  tenant pagado puede crear tenants adicionales de 24 horas. Una cuenta que
  sólo agotó pruebas queda pendiente de revisión.
- La propiedad de tenant, su cuenta facturable y la atribución a partner se
  persisten por separado. Reasignar partner queda auditado y no reescribe
  comisiones históricas.

## Entregas

- [x] Modelo de cuenta/capacidades y membresía propietaria de tenant, con
  migración compatible y pruebas.
- [x] Google nuevo → cuenta cliente → onboarding autenticado; el registro
  partner queda separado.
- [x] Creación de solicitud directa desde onboarding, política 14d/24h/pending
  y proyección de progreso de la cola existente.
- [x] Bootstrap Google de un uso para el administrador inicial, comprobado por
  propiedad de tenant y sin emparejamiento staff por correo.
- [x] Área cliente multi-tenant, administración de atribución partner y
  reasignación comercial auditada.
- [x] Onboarding mínimo, seguimiento visual de provisioning, cuenta atrás de
  trial y checkout de continuidad sobre el mismo tenant.
- [x] Administración escalable por fichas: índices compactos para tenants,
  cuentas y actividad; Cuentas unifica cliente, partner y administración, y
  compone el perfil comercial opcional sin fusionar identidad con canal.
- [ ] Smoke de OAuth, trials, provisioning, billing y documentación final.

## Invariantes

- No se entregan tokens Google a tenants ni se enlaza staff por correo.
- Stripe, `tenant_requests`, `tenants`, la cola y el ciclo de retención se
  extienden; no se sustituyen.
- Los clientes de Portal dentro de cada CRM no son cuentas del Control Plane.

## Siguiente paso exacto

Desplegar el Control Plane y ejecutar el smoke autenticado Google nuevo → alta
con nombre/slug → progreso de cola → acceso al CRM → vencimiento controlado →
Checkout Stripe → reactivación, antes de abrir la venta directa públicamente.
