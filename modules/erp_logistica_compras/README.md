# ERP · Compras

## Rol en la familia ERP
Este modulo es transversal y no exclusivo de "logistica". Debe cubrir el
aprovisionamiento ERP comun para cualquier negocio que compre a proveedor.

La propiedad de tablas y las fronteras de escritura de toda la familia están
definidas en `../ERP_DATA_CONTRACT.md` y verificadas contra el código.

## Objetivo
Gestionar:
- proveedores ERP
- pedidos de compra
- lineas de compra
- estados del pedido
- recepcion parcial conectada a stock

## Estado actual
MVP funcional ya operativo.

Hoy cubre:
- gestion de proveedores ERP
- alta de pedidos de compra
- lineas de producto desde catalogo ERP
- estados:
  - `draft`
  - `sent`
  - `partial`
  - `received`
  - `cancelled`
- recepcion parcial por linea
- entrada automatica a stock al recibir
- registro de facturas de proveedor con comprobante obligatorio y creación de
  un gasto enlazado en Finanzas core

Cada línea de compra fotografía la unidad base y su precisión. Las cantidades
con una escala superior se rechazan sin redondeo, y Recepción copia ese
snapshot para conservar el significado del documento.

La navegación se deriva de las vistas `menu: true` del manifiesto y del
ClickUp Show del core; el módulo no mantiene sidebars PHP paralelos. Sus
actions staff solo se ejecutan mediante `router.php?view=...&action=...` y
fallan cerradas ante una invocación física.

## Encaje arquitectonico
`erp_logistica_compras` decide que se compra y a quien.

La recepcion fisica debe separarse en `erp_logistica_recepcion`.
El impacto de stock real lo resuelve `erp_logistica_almacenes`.

## Modulos relacionados
- Depende de: `erp_logistica_almacenes`
- Conectado a: `erp_logistica_recepcion`
- Consumidor vertical previsto: `taller_reparaciones`

## Casos de uso esperados
- compra general ERP
- aprovisionamiento por bajo stock
- compra originada desde una orden de taller
- pedido parcial y recepcion escalonada

## Reglas de diseño
Debe seguir las reglas del core:
- tablas homogeneas
- `data-core-select`
- no introducir UI vanilla si ya existe primitive del core
- no crear facturas ni gastos fiscales propios: la factura del proveedor se
  conserva como trazabilidad operativa y el gasto formal vive en Finanzas core

## Proximos pasos recomendados
1. Añadir reglas de aprobación y avisos de compra pendientes.
2. Añadir diferencias y backorders documentados por recepción.
3. Mejorar trazabilidad documental por línea y conciliación posterior.
4. Profundizar el puente con `taller_reparaciones`.

## Evolución de esquema

El instalador representa el esquema final y `db/migrations/{mysql,sqlite}`
converge índices operativos mediante `GestorModulos`. `ensure_schema` queda como
fallback de compatibilidad.
