# ERP · Ventas

## Rol en la familia ERP
Aunque el slug historico use `logistica`, este modulo debe tratarse como el
nucleo transversal de ventas/pedidos ERP.

La propiedad de tablas y las fronteras de escritura de toda la familia están
definidas en `../ERP_DATA_CONTRACT.md` y verificadas contra el código.

## Objetivo
Gestionar el ciclo comercial ERP apoyado en:
- clientes del core
- catalogo ERP
- documentos de venta
- devoluciones
- fidelizacion comercial

## Estado actual
MVP operativo de pedidos de venta.

Hoy cubre creación y edición de pedidos, reserva de stock al confirmar,
liberación al cancelar, expedición parcial o completa, cierre únicamente
cuando no quedan unidades pendientes y devoluciones trazables. Un pedido puede
crear un presupuesto borrador en Finanzas core sin duplicar su numeración ni
su ciclo fiscal.

La disponibilidad para reservar se valida agregada por producto, incluso si
el pedido contiene varias líneas del mismo producto; una confirmación sin
stock suficiente no deja reservas parciales.

Crear una devolución y cambiar su gestión son fronteras transaccionales
propias cuando el llamador no aporta una transacción: cabecera, líneas, entrada
de stock, movimiento, fidelización y contador derivado se confirman o revierten
juntos. `returned_quantity` se sincroniza desde devoluciones no rechazadas;
por ello rechazar no suma unidades y repetir el estado recibido no duplica
stock ni puntos.

Cada línea fotografía código, nombre, símbolo y precisión de la unidad base.
Ventas y POS validan la cantidad contra esa precisión; devoluciones y
expediciones consumen el snapshot histórico, no reinterpretan el documento
desde el catálogo actual.

La navegación se deriva de las vistas `menu: true` del manifiesto y del
ClickUp Show del core; el módulo no mantiene sidebars PHP paralelos. Sus
actions staff solo se ejecutan mediante `router.php?view=...&action=...` y
fallan cerradas ante una invocación física.

## Alcance previsto
- pedidos de venta
- devoluciones
- fidelizacion
- conexion con envios y stock
- puente explícito hacia Finanzas core

## Encaje arquitectonico
`erp_logistica_ventas` no debe duplicar CRM comercial ni clientes del core.

Debe apoyarse en:
- entidades core de clientes/contactos
- `erp_logistica_catalogo`
- `erp_logistica_almacenes`
- `erp_logistica_envios`

`erp_logistica_almacenes` es una dependencia dura: Ventas reserva y consume
stock físico mediante su contrato, sin inicializar inventario fuera de su
ciclo de instalación.

Los presupuestos, facturas, rectificativas y gastos pertenecen al core. Un
pedido ERP puede crear un presupuesto borrador mediante el puente documentado
en [ADR-001](../../docs/architecture/ADR-001-finanzas-core-como-unica-fuente.md),
pero este módulo no numera, emite ni modifica documentos financieros.

## Modulos relacionados
- Requiere funcionalmente: `erp_logistica_catalogo`
- Se complementa con: `erp_logistica_envios`
- Se complementa con: POS y Finanzas core

## Reglas de diseño
Cuando se evolucione:
- usar tablas homogeneas del core
- usar primitives UI oficiales
- no crear patrones UI paralelos

## Límites y próximos pasos
1. Añadir aprobaciones comerciales y reglas de descuento por perfil.
2. Ampliar analítica de margen con costes históricos por lote/proveedor.
3. Añadir automatizaciones de seguimiento comercial sobre pedidos abiertos.
4. Mantener las nuevas integraciones documentales dentro del contrato de
   Finanzas core, sin duplicar facturación.
5. Añadir una clave de idempotencia contractual antes de ofrecer reintento de
   creación ante respuestas HTTP ambiguas; hoy se garantiza el reintento tras
   rollback y la no duplicación de transiciones ya materializadas.

## Informes

La vista `erp_log_informes` conserva sus KPIs operativos y el módulo publica
además cuatro informes en el Centro de Informes core mediante
`mounts/reports_catalog.php`: Pedidos por estado, Ventas mensuales,
Devoluciones por estado y Movimientos de fidelización. La consulta se limita
al rango seleccionado y la exportación usa el permiso específico
`erp_log_informes.exportar`.

Pedidos, devoluciones y movimientos de fidelización muestran ahora cada
registro operativo con cliente, importe/puntos, fecha y acceso al detalle;
Ventas mensuales conserva la agregación por mes porque su unidad de lectura
es la evolución temporal.

## Evolución de esquema

Las cinco columnas y las dos tablas auxiliares heredadas se actualizan mediante
`db/migrations/{mysql,sqlite}`. Envíos incrementa `shipped_quantity` a través del
servicio propietario `erp_sales_increment_shipped_quantity_for_order_line()`;
no escribe directamente la tabla de líneas.
