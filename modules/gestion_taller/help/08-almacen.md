---
id: gestion_taller.almacen
title: Almacén del taller
module: Gestión de Taller
route: router.php?view=gtalm_almacen
keywords: [taller, almacén, stock, existencias, inventario, recuento, mínimo, reposición, movimiento, valoración, coste medio]
audience: [staff]
status: published
---

# Almacén del taller

## Cuándo se mueve el stock

- **Montar una pieza «de almacén»**: una pieza del catálogo añadida a la orden como «En stock» se descuenta al marcarla «Montada». Vale desde la ficha de la orden, la orden de trabajo («consumida») o la app del personal.
- **Deshacer el montaje**: si la pieza se desmonta, se cancela o se borra de la orden, vuelve al almacén.
- **Piezas pedidas para una orden**: una pieza que pasa por «Pendiente de pedir» / «Pedida» va directa al vehículo y **no** toca el stock.
- **Recibir un pedido de reposición** (en Compras) da entrada al stock al coste del pedido.
- **Movimiento manual**: entrada, salida o «regularizar a…» desde la pestaña Existencias o desde la ficha de la pieza.

## Pestañas

- **Existencias**: stock, apartado en órdenes (todavía sin montar), disponible, lo ya pedido al proveedor y valor a coste medio.
- **Alertas y reposición**:
  - Muestra las piezas en su mínimo o por debajo.
  - Marca las que quieras y crea el pedido de reposición del proveedor: la cantidad sugerida llega hasta el máximo.
- **Inventario**:
  - Empieza un recuento y anota lo contado. Puedes guardar a medias.
  - Al cerrarlo se regulariza solo la diferencia; lo no contado no se toca.
- **Ajustes**: descontar al montar (encendido) y permitir stock negativo (apagado: sin existencias no se puede montar y sale un aviso claro).
