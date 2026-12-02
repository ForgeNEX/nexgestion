# ERP · Punto de Venta / TPV (`erp_logistica_pos`)

El módulo **ERP POS** gestiona la venta directa de mostrador, cajas registradoras y terminales de punto de venta (TPV) vinculados en tiempo real con el catálogo y stock de almacén del ERP.

---

## Flujo Operativo de Mostrador

### 1. Apertura de Caja
Al iniciar el turno:
1. Accede a **POS / TPV → Abrir Caja**.
2. Selecciona el almacén/tienda y declara el **Fondo de Caja inicial** en efectivo.
3. Inicia la sesión de venta.

---

### 2. Realizar Ventas Rápidas
1. Selecciona los productos mediante escáner de código de barras o búsqueda rápida en pantalla táctil.
2. Aplica descuentos o modifica cantidades si procede.
3. Elige la forma de pago (Efectivo, Tarjeta, Bizum, Cobro Mixto).
4. Confirma la venta. En una sola transacción:
   - Se emite el ticket de compra.
   - Se descuenta el stock físico del almacén.
   - Se registra el movimiento financiero en la caja abierta.

---

### 3. Cierre de Caja y Arqueo
Al finalizar la jornada:
1. Haz clic en **Cerrar Caja**.
2. Introduce el desglose de dinero contado en efectivo.
3. El sistema comparará el efectivo contado con el saldo esperado calculado por las ventas.
4. Genera el informe de arqueo de caja con el desglose por medio de pago y las diferencias registradas para auditoría.
