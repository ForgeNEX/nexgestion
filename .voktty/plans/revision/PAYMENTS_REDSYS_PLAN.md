# PLAN DE IMPLEMENTACION - PAYMENTS CORE + REDSYS/BIZUM

## Objetivo
Convertir `Payments Core` en una utilidad universal del CRM para:
- vender productos o servicios desde cualquier módulo,
- crear links de pago reutilizables,
- recibir confirmaciones de pago de forma consistente,
- soportar múltiples proveedores sin acoplar el negocio a Stripe.

El primer proveedor a endurecer es `Redsys`, incluyendo `tarjeta` y `Bizum`, usando como guía el plugin:
- `PROMPTS/woo-redsys-gateway-light`

## Estado actual del core
- Ya existe motor unificado:
  - `src/Payments/PaymentEngine.php`
  - `src/Payments/PaymentProviderInterface.php`
  - `src/Payments/PaymentProviderRegistry.php`
- Ya existen proveedores:
  - `StripeProvider`
  - `RedsysProvider`
  - `PayPalProvider`
- Ya existen endpoints internos:
  - `POST router.php?view=payments&action=create_order`
  - `POST router.php?view=payments&action=create_checkout`
- Ya existe webhook público:
  - `POST /payments_webhook.php?provider={provider}`
- Ya existe base de datos para:
  - órdenes,
  - intentos,
  - transacciones,
  - eventos webhook.

## Diagnóstico
El core de pagos no está mal planteado; el problema real es que:

1. `RedsysProvider` actual es una integración mínima.
2. El contrato del engine todavía piensa más en "checkout de Stripe" que en "motor universal".
3. Algunos módulos ya consumen `Payments Core`, pero siguen forzando `provider_code = stripe`.
4. La UI de configuración ya muestra Redsys, pero todavía no modela bien:
   - métodos de pago,
   - callbacks,
   - flujo retorno navegador vs notificación servidor,
   - validaciones y conciliación propias de Redsys.

## Decisiones técnicas

### 1. Bizum no será un proveedor top-level
Decisión:
- `provider_code = redsys`
- `payment_method = card | bizum`

Motivo:
- Bizum en este caso cuelga del TPV Redsys.
- Evita duplicar proveedor, webhook y conciliación.
- Encaja mejor con el `PaymentProviderRegistry` actual.

### 2. La verdad del pago será la notificación firmada, no el return del navegador
El flujo correcto para Redsys será:
- el usuario vuelve por `URLOK/URLKO`,
- el estado final se consolida con `merchantURL` / webhook firmado.

Motivo:
- el return del navegador no es fiable,
- el callback técnico sí permite conciliación real e idempotente.

### 3. No usar `data:` URL como checkout final de Redsys
El engine debe devolver una URL interna del CRM que renderice un formulario auto-submit hacia Redsys.

Motivo:
- más robusto para CSP, móviles y navegadores,
- mejor trazabilidad,
- más fácil de depurar.

### 4. Payments Core seguirá siendo la capa única para módulos
Los módulos no deben implementar Stripe/Redsys directamente.
Todos deben pasar por:
- creación de orden,
- generación de checkout/link,
- resolución de estado,
- conciliación central.

## Guía útil extraída del plugin WordPress

### Piezas reutilizables conceptualmente
- Firma y verificación Redsys:
  - `includes/class-redsysliteapi.php`
- Flujo tarjeta:
  - `classes/class-wc-gateway-redsys.php`
- Flujo Bizum:
  - `classes/class-wc-gateway-bizum-redsys.php`
- Códigos DS / errores:
  - `includes/data/dserrors.php`
  - `includes/data/dsresponse.php`

### Qué copiar conceptualmente y qué no
Sí reutilizar:
- algoritmo de firma,
- tratamiento de `Ds_MerchantParameters`,
- `DS_MERCHANT_PAYMETHODS`,
- validación de respuestas,
- catálogo de errores Redsys,
- distinción entre tarjeta y Bizum.

No copiar tal cual:
- estructura WooCommerce,
- objetos `WC_Order`,
- flujo de hooks WP,
- UI/blocks del checkout WordPress.

## Gaps concretos del CRM actual

### Gaps en `RedsysProvider`
- no expone `payment_method`,
- no usa `DS_MERCHANT_PAYMETHODS`,
- no normaliza bien todos los formatos de `Ds_MerchantParameters`,
- no valida importe/moneda/terminal al recibir callback,
- no distingue return de navegador vs webhook,
- no soporta refund,
- no tiene catálogo de errores Redsys,
- usa `data:text/html;base64,...` como salida de checkout.

### Gaps del engine
- no existe concepto explícito de `payment_method`,
- no existe "checkout bridge" interno,
- el contrato actual no cubre bien links de pago persistentes,
- no hay API pública `/api/v1/payments/*`,
- no hay helper de alto nivel para módulos.

### Gaps de configuración
- Redsys no permite hoy definir:
  - métodos permitidos,
  - estrategia retorno/callback,
  - labels por método,
  - canal tarjeta/Bizum,
  - políticas futuras de terminal/refund.

## Fases de implementación

## Fase 0 - Consolidación del contrato
Objetivo:
definir el contrato universal antes de tocar más proveedores.

Cambios previstos:
- ampliar `payment_orders` con:
  - `payment_method`
  - `return_url_ok`
  - `return_url_ko`
- ampliar `payment_attempts` con:
  - `provider_operation_type`
  - `external_status_code`
  - `external_auth_code`
  - `external_terminal`
- revisar `metadata_json` como canal de extensibilidad, no como vertedero.

Entregable:
- nueva migración core MySQL/SQLite,
- normalización del `PaymentEngine`.

## Fase 1 - Redsys helper real
Objetivo:
extraer una capa técnica propia de Redsys inspirada en el plugin.

Archivos objetivo:
- nuevo helper tipo:
  - `src/Payments/Redsys/RedsysSignature.php`
  - `src/Payments/Redsys/RedsysPayload.php`
  - `src/Payments/Redsys/RedsysResponse.php`

Responsabilidades:
- construir merchant parameters,
- firmar peticiones,
- verificar callbacks,
- decodificar parámetros,
- traducir `Ds_Response` a semántica interna.

## Fase 2 - RedsysProvider serio
Objetivo:
refactorizar `src/Payments/RedsysProvider.php` para que use esa capa técnica.

Cambios:
- soportar `payment_method = card|bizum`,
- mapear `DS_MERCHANT_PAYMETHODS`,
- soportar test/live,
- generar `external_reference` robusta,
- validar firma y payload de callback,
- devolver errores operativos más claros.

## Fase 3 - Checkout bridge interno
Objetivo:
dejar de devolver `data:` URL.

Nuevo flujo:
- `createCheckoutForOrder()` devuelve una URL interna del CRM,
- esa URL renderiza el formulario POST auto-submit hacia Redsys.

Posibles piezas:
- nueva vista/endpoint interno tipo:
  - `router.php?view=payments&action=checkout_bridge`
  - o `payments_checkout.php`

Resultado:
- una sola entrada de salida al TPV,
- más control de UX,
- más capacidad de auditoría.

## Fase 4 - Callback y conciliación Redsys
Objetivo:
hacer el flujo fiable en producción.

Cambios:
- distinguir:
  - callback técnico,
  - retorno de navegador,
  - cancelación.
- usar callback técnico como verdad final.
- endurecer `payments_webhook.php?provider=redsys`.

Validaciones obligatorias:
- firma,
- `Ds_Order`,
- importe,
- moneda,
- terminal si aplica,
- idempotencia por evento/intento.

## Fase 5 - Configuración avanzada de Redsys
Objetivo:
adaptar `views/configuracion_pagos.php` al modelo real.

Añadir:
- métodos activos:
  - tarjeta
  - Bizum
- nombre comercio,
- FUC,
- terminal,
- clave secreta,
- moneda numérica,
- modo test/live,
- endpoint de notificación visible,
- método por defecto dentro de Redsys.

## Fase 6 - Capa universal para módulos
Objetivo:
que cualquier módulo consuma pagos sin hablar de proveedor.

Nueva capa propuesta:
- helper/servicio de alto nivel en `src/Payments/*`, por ejemplo:
  - `createPaymentLink(...)`
  - `startPaymentCheckout(...)`
  - `getOrderStatus(...)`

Los módulos deberán pasar:
- `source_module`
- `source_ref`
- importe
- cliente
- metadata de negocio

pero no decidir cómo firma o responde cada proveedor.

## Fase 7 - Migración de consumidores actuales
Objetivo:
limpiar módulos que siguen forzando Stripe.

Casos ya detectados:
- `modules/horeca/actions/create_payment_checkout.php`
- revisar también `hospitality_ops` y otros módulos que creen links/cobros

Acción:
- dejar de fijar `provider_code = stripe`,
- respetar proveedor por defecto o hint explícito,
- permitir `payment_method` cuando el módulo lo necesite.

## Fase 8 - API pública de pagos
Objetivo:
hacer usable `Payments Core` desde agentes IA, n8n y automatizaciones.

Backlog propuesto:
- `POST /api/v1/payments/orders`
- `GET /api/v1/payments/orders/{id}`
- `POST /api/v1/payments/orders/{id}/checkout`
- `GET /api/v1/payments/orders/{id}/attempts`
- `GET /api/v1/payments/orders/{id}/transactions`

Scopes nuevos:
- `payments:read`
- `payments:write`

## Fase 9 - Refunds
Objetivo:
segunda pasada, no MVP inicial.

Alcance:
- refund desde admin,
- refund vía API,
- registro en `payment_transactions`,
- actualización de estado de orden.

Referencia conceptual:
- lógica de refund del plugin WordPress.

## Orden recomendado de ejecución
1. Fase 0 - contrato y migración
2. Fase 1 - helper Redsys
3. Fase 2 - refactor `RedsysProvider`
4. Fase 3 - checkout bridge
5. Fase 4 - callback y conciliación
6. Fase 5 - configuración avanzada
7. Fase 6 - helper universal para módulos
8. Fase 7 - migración de consumidores actuales
9. Fase 8 - API pública
10. Fase 9 - refunds

## Riesgos
- romper la conciliación actual Stripe si se toca el engine sin aislamiento,
- mezclar `provider_code` y `payment_method` sin migración limpia,
- confiar en retorno navegador de Redsys en vez de notificación,
- usar merchant order demasiado corto o ambiguo,
- no capturar bien los edge cases de base64/base64url y espacios en `Ds_MerchantParameters`.

## Criterios de aceptación del MVP Redsys
- se puede activar Redsys desde `Configuración > Pagos`,
- se puede elegir `tarjeta` o `Bizum`,
- un módulo puede crear orden y checkout sin conocer la firma Redsys,
- el usuario llega al TPV Redsys mediante bridge interno del CRM,
- el callback firmado marca la orden como pagada,
- los intentos y transacciones quedan trazados en tablas core,
- el mismo motor sigue funcionando con Stripe sin regresión.

## Siguiente paso recomendado
Abrir la primera pasada de implementación sobre:
- Fase 0
- Fase 1
- Fase 2

Es decir:
- migración mínima del modelo,
- helper técnico Redsys,
- refactor de `RedsysProvider` para soportar `card|bizum`.
