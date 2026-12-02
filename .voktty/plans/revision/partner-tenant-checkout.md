# Pedido de tenant partner con trial

## Goal
Unificar la venta partner en un asistente modal que bloquea precio, descuento y módulos antes de iniciar una prueba sin cargos.

## Tasks
- [x] Persistir reglas de descuento y líneas comerciales inmutables del pedido.
- [x] Crear el asistente modal: datos, oferta, módulos y resumen del contrato.
- [x] Crear Checkout de prueba solo para CRM base y método de pago del partner.
- [x] Cobrar módulos únicamente en la primera factura tras el trial y consolidar derechos.
- [x] Impedir Checkouts duplicados, cancelar correctamente antes del cobro y mantener precios históricos.
- [x] Validar rutas, esquema y contratos Stripe con pruebas locales.

## Done When
- [x] Un partner no puede provisionar sin Checkout completado.
- [x] Hoy se cobra 0 €; el día 15 se factura CRM y módulos seleccionados con descuentos congelados.
- [x] Los precios posteriores del catálogo no cambian pedidos ni suscripciones existentes.
