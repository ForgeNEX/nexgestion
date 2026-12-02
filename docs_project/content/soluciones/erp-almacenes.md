# ERP · Almacenes y Control de Stock (`erp_logistica_almacenes`)

El módulo **ERP Almacenes** es el motor central de gestión de inventario, existencias por almacén, transferencias de mercancía y ubicaciones físicas internas.

---

## Funcionalidades Clave

- **Existencias por Almacén**: Consulta de stock real y disponible en cada almacén o delegación.
- **Ubicaciones Internas**: Organización de mercancía por pasillos, estanterías y baldas.
- **Transferencias entre Almacenes**: Movimientos guiados de stock entre distintas sedes o talleres.
- **Trazabilidad y Movimientos**: Historial detallado de entradas, salidas, traspasos y regularizaciones de inventario.

---

## Guía de Uso

### 1. Consultar el Stock Disponible
1. Accede a **Almacenes → Stock de Productos**.
2. Filtra por almacén o producto.
3. Visualiza las unidades físicas, reservadas y disponibles.

---

### 2. Traspaso entre Almacenes
Para mover mercancía de un almacén central a una tienda/taller:
1. Ve a **Almacenes → Transferencias → Nueva Transferencia**.
2. Selecciona el **Almacén Origen** y el **Almacén Destino**.
3. Añade los productos y las cantidades a traspasar.
4. Confirma el envío. El stock del almacén origen quedará en tránsito hasta que el almacén destino confirme la recepción.

---

### 3. Ajustes e Inventario Físico
1. Al realizar un recuento de inventario, selecciona **Nuevo Registro de Inventario**.
2. Introduce las cantidades reales contadas en las estanterías.
3. El sistema registrará el ajuste de inventario (positivo o negativo) de forma auditada para mantener descuadrada cero la contabilidad de existencias.
