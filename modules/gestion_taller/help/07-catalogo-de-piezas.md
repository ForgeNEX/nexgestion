---
id: gestion_taller.catalogo-piezas
title: Catálogo de piezas del taller
module: Gestión de Taller
route: router.php?view=gtcat_piezas
keywords: [taller, catálogo, piezas, recambios, referencia, precio, PVP, margen, importar, tarifa, proveedor, CSV, Excel]
audience: [staff]
status: published
---

# Catálogo de piezas del taller

El catálogo guarda cada recambio, consumible o servicio con su referencia,
precios, proveedor habitual y existencias.

- **Nueva pieza**:
  - Si dejas la referencia vacía, se asigna una automática (P-00001…).
  - Escribe el coste y el margen y el PVP se calcula solo. Si escribes el PVP, se recalcula el margen.
  - Marca «Es un servicio» para los trabajos que no llevan existencias.
- **Stock inicial**: al dar de alta la pieza puedes indicar lo que hay hoy. Queda como primera entrada del almacén.
- **Tarifas de proveedor**: la pestaña compara lo que cuesta la pieza en cada proveedor. Se rellena sola al recibir pedidos, y también puedes anotarla a mano.
- **Importar CSV**:
  - Sube la tarifa de tu proveedor o tu listado (en Excel: Guardar como › CSV).
  - Solo hace falta la columna referencia o la columna nombre.
  - Las piezas que ya existen se actualizan por referencia, sin tocar su stock.
- **En la orden**: al añadir una pieza, elige «Pieza del catálogo». Rellena el nombre, el precio, el proveedor y la referencia, y enlaza la pieza con el almacén.
- **Desactivar o borrar**: una pieza con historial no se borra: desactívala y dejará de salir en los desplegables.
