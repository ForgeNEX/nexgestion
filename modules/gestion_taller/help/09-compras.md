---
id: gestion_taller.compras
title: Compras a proveedor
module: Gestión de Taller
route: router.php?view=gtcmp_pedidos
keywords: [taller, compras, pedido, proveedor, recepción, albarán, factura proveedor, devolución, garantía, casco, reposición]
audience: [staff]
status: published
---

# Compras a proveedor

## Cómo se crean los pedidos

- **Piezas de órdenes**: desde «Pedidos de piezas», botón «Generar pedido a proveedor». El pedido aparece en Compras como enviado.
- **Reposición de almacén**: desde Almacén › Alertas, o con «Crear borrador» en Compras.

## Ciclo del pedido

- **Borrador**:
  - Añade, edita o quita líneas.
  - El coste propuesto es la tarifa del proveedor.
- **Marcar como enviado**:
  - Puede mandarse por email al proveedor; si su ficha no tiene email, se avisa.
  - También hay «Imprimir / PDF».
- **Recepción**:
  - Indica lo que ha llegado y el nº de albarán. Puede ser parcial.
  - La reposición entra al almacén.
  - Las piezas de órdenes quedan «Recibida» en su orden y se avisa al cliente.
- **Factura del proveedor**: anótala para ver la diferencia con el pedido.
- **Cancelar**: solo si no se ha recibido nada. Las piezas de órdenes vuelven a «Pendiente de pedir».

## Proveedores y devoluciones

- **Proveedores**: CIF, dirección, email de pedidos, condiciones de pago, plazo de entrega, sus pedidos y sus tarifas.
- **Devoluciones**:
  - Registra garantías, errores, sobrantes o cascos.
  - Si sacas la pieza del almacén y el proveedor la rechaza, vuelve sola al stock.
