# ERP · POS / Kiosko

## Rol en la familia ERP
Este modulo debe representar la capa de punto de venta del ERP, reutilizable en
distintos tipos de negocio.

La propiedad de tablas y las fronteras de escritura de toda la familia están
definidas en `../ERP_DATA_CONTRACT.md` y verificadas contra el código.

## Objetivo
Gestionar ventas rapidas y escenarios de mostrador/autoventa apoyados en:
- catalogo ERP
- precios ERP
- stock ERP
- ciclo comercial ERP

## Estado actual
MVP operativo de TPV y kiosko.

Las ventas rápidas requieren una caja abierta por usuario y almacén, registran
el medio de pago, crean el pedido operativo, consumen stock físico y dejan el
movimiento asociado a la sesión de caja. El cierre compara el efectivo esperado
con el contado y conserva la diferencia como auditoría operativa.

Pedido, consumo de stock y pago forman una única transacción: si el registro
del pago falla, la venta no deja pedido, movimiento ni saldo parcial.

TPV y kiosko reutilizan la validación de Ventas: una pieza no admite fracciones
y una unidad fraccionaria conserva la precisión declarada por Catálogo.

La navegación se deriva de las vistas `menu: true` del manifiesto y del
ClickUp Show del core; el módulo no mantiene sidebars PHP paralelos. Sus
actions staff solo se ejecutan mediante `router.php?view=...&action=...` y
fallan cerradas ante una invocación física.

## Alcance previsto
- TPV de mostrador
- kiosko/autoservicio
- seleccion rapida de producto
- cobro rapido
- impacto en stock y ventas ERP

## Encaje arquitectonico
Debe apoyarse en:
- `erp_logistica_catalogo`
- `erp_logistica_ventas`
- `erp_logistica_almacenes`

`erp_logistica_almacenes` es una dependencia dura: TPV usa sus almacenes y
descuenta existencias a través de Ventas, sin mantener stock propio.

No debe construir su propio catalogo ni su propio stock paralelo.

## Modulos relacionados
- Requiere funcionalmente: `erp_logistica_catalogo`
- Se complementa con: `erp_logistica_ventas`

## Reglas de diseño
Cuando se evolucione:
- respetar tablas y toolbar del core donde aplique
- aprovechar primitives del core
- usar componentes del stack solo donde aporten de verdad

## Límites y próximos pasos
1. Integrar terminales de pago y conciliación bancaria cuando se incorporen.
2. Añadir impresión de tickets y devoluciones desde mostrador.
3. Añadir permisos de supervisión para cierres y diferencias de caja.
4. Mantener el TPV separado de la emisión fiscal: una factura se emite siempre
   desde Finanzas core y su flujo Verifactu.

## Evolución de esquema

El instalador representa el esquema final y `db/migrations/{mysql,sqlite}`
converge índices operativos mediante `GestorModulos`. `ensure_schema` queda como
fallback de compatibilidad.
