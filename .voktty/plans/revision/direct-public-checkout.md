# Alta pública directa de tenants

## Objetivo

Separar la cortesía administrativa de las ventas directas y ofrecer un onboarding público con prueba de 14 días, módulos y Checkout Stripe, tanto por invitación como embebido en landings autorizadas.

## Tareas

- [x] Mantener el flujo partner actual y el alta manual `admin_courtesy`; retirar el Checkout del formulario directo de administración. → Verificado por compilación y pruebas de facturación.
- [x] Crear el contrato de venta pública directa: token de invitación opcional, origen `direct_public`, tarifa CRM publicada de canal `direct`, módulos directos y cero descuentos partner. → Verificado mediante prueba de catálogo directo y contrato sin descuento.
- [x] Añadir la pantalla pública de onboarding para enlace de email y la variante iframe; validar Turnstile/honeypot, slug y disponibilidad antes del Checkout. → Validación de servidor implementada; queda comprobación real de Stripe en producción.
- [x] Restringir el embebido a `nexgestion.es` y `forgenex.com`, incluidos sus subdominios, mediante CSP; devolver el Checkout a la ventana superior. → Cabecera CSP cubierta por prueba unitaria.
- [x] Adaptar webhook, facturación y provisioning para que la venta directa pública mantenga 14 días de prueba, cargue los módulos de pago único en la primera factura y luego renueve solo CRM. → Reutiliza el webhook contractual existente, cubierto por pruebas de factura de módulos.
- [x] Entregar un fragmento HTML autocontenido de integración y documentar las nuevas rutas, variables CSP y los cuatro flujos. → Fragmento y documentación incluidos.

## Hecho cuando

- Partner, admin-cortesía, invitación directa y iframe son flujos distinguibles y auditables.
- Ningún flujo público recibe descuentos ni puede provisionar antes de Checkout confirmado.
- El iframe solo funciona desde los dominios autorizados y Stripe nunca queda atrapado dentro de un frame.
