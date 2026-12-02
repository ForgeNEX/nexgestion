# Derechos de módulos por tenant

## Goal
Conceder módulos sólo tras una adquisición, incluso cuando su precio es cero.

## Tasks
- [x] Persistir derechos de módulo idempotentes en Control Plane.
- [x] Conceder un módulo al completar un pago o una alta gratuita.
- [x] Propagar los derechos al tenant como `MODULES_ALLOWED`.
- [x] Hacer que el CRM consulte exclusivamente esos derechos en producción.
- [x] Mantener los derechos efectivos en `tenant_owned_modules` y sincronizar
  el lifecycle del módulo dentro del contenedor vivo, sin `docker compose up`.
- [x] Conectar la tienda interna al endpoint de adquisición del Panel.
- [x] Verificar el Checkout unitariamente y la sintaxis de los flujos.

## Done When
- [ ] Un módulo gratuito no aparece como propio hasta adquirirse y un derecho ya emitido sobrevive a un cambio de precio.
