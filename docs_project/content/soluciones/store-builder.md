# Tienda Online Integrada (`store_builder`)

El módulo **Store Builder** permite montar un portal de comercio electrónico (E-commerce) sincronizado en tiempo real con el CRM y el catálogo de productos.

---

## Funcionalidades Clave

- **Catálogo Web**: Exposición pública de productos con fotos, categorías, precios y variantes.
- **Carrito y Pasarela de Pago**: Proceso de pago integrado mediante Stripe, PayPal o TPV Virtual.
- **Gestión de Pedidos**: Los pedidos completados en la web entran directamente al CRM para su preparación y expedición.

---

## Guía Operativa

### 1. Activar Productos en la Tienda
1. En el catálogo de productos, marca la casilla **Visible en la Tienda Online**.
2. Añade la descripción pública, imágenes y precio web.
3. Al recibir una compra en la web, se generará la venta y se descontará el stock de almacén.
