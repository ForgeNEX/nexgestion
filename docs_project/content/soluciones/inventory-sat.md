# Gestión de Repuestos y Stock SAT (`inventory_sat`)

El módulo **Inventory SAT** permite controlar el stock de repuestos, componentes y piezas de recambio específicas para talleres y servicios de asistencia técnica.

---

## Funcionalidades Principales

- **Catálogo de Repuestos**: Registro de piezas por referencia, marca, modelo compatible y precio de coste/PVP.
- **Asignación a Órdenes de Trabajo**: Reserva e imputación de piezas directamente a las órdenes de reparación.
- **Stock Mínimo y Alertas**: Avisos automáticos cuando el stock de una pieza crítica cae por debajo del umbral de seguridad.
- **Pedidos a Proveedores**: Creación de solicitudes de pedido de piezas faltantes.

---

## Guía de Uso para el Personal de Taller

### 1. Consultar Stock de Repuestos
1. Ve a **SAT → Stock de Repuestos**.
2. Busca la pieza por código, referencia del fabricante o nombre (ej. *Filtro de Aceite*, *Pantalla OLED*, *Rodamiento*).
3. Comprueba las unidades disponibles en el taller.

### 2. Imputar Piezas a una Reparación
1. Desde la Orden de Trabajo activa, haz clic en **Añadir Repuesto**.
2. Selecciona la pieza del catálogo y la cantidad utilizada.
3. El sistema descontará automáticamente la unidad del inventario del taller y actualizará el importe de la orden.

### 3. Gestionar Pedidos de Repuestos Faltantes
Si una reparación requiere una pieza que no está disponible:
1. Marca la pieza como **Pendiente de pedido** en la orden de trabajo.
2. El estado de la orden pasará automáticamente a **Esperando piezas**.
3. Al recibir la pieza del proveedor, confírmala para reanudar el trabajo de reparación.
