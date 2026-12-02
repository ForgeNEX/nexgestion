<?php
/** Guía de esta sección · Piezas y almacén: catálogo, almacén, compras, proveedores, devoluciones y pedidos de piezas de las órdenes (ver lib/guia.php). Mantener al día al tocar botones/secciones. */
return [
    'gtpa_piezas' => [
        ['sel' => '[data-guia="gtpa-tarjetas"]', 'titulo' => 'Piezas y almacén', 'texto' => 'Aquí se reúne todo lo de las piezas: qué piezas tiene el taller, cuántas hay en la estantería, qué se compra a los proveedores y qué piezas esperan las órdenes. Cada recuadro abre una sección.'],
        ['sel' => '[data-guia="gtpa-pestanas"]', 'titulo' => 'Pestañas de la sección', 'texto' => 'Estas pestañas salen arriba en todas las pantallas de piezas. Sirven para saltar de una a otra sin volver al menú.'],
        ['sel' => '[data-testid="gtpa-tarjeta-gtcat_piezas"]', 'titulo' => 'Catálogo de piezas', 'texto' => 'La lista de recambios, consumibles y servicios del taller, con su referencia, precio de compra y de venta, proveedor y vehículos compatibles. Las piezas se dan de alta aquí una vez y luego se eligen en las órdenes.'],
        ['sel' => '[data-testid="gtpa-tarjeta-gtalm_almacen"]', 'titulo' => 'Almacén', 'texto' => 'Lo que hay en la estantería. Una pieza «de almacén» se descuenta sola al marcarla montada en una orden; una pieza «bajo pedido» se compra para esa orden y no engorda el almacén. Aquí también se hacen los recuentos y se ven las piezas bajo mínimo.'],
        ['sel' => '[data-testid="gtpa-tarjeta-gtcmp_pedidos"]', 'titulo' => 'Compras', 'texto' => 'Los pedidos a proveedor: se crean en borrador, se envían (por email o impreso) y se reciben con el albarán. Desde aquí también se llevan los proveedores, sus facturas y las devoluciones.'],
        ['sel' => '[data-testid="gtpa-tarjeta-gt_pedidos"]', 'titulo' => 'Pedidos de piezas', 'texto' => 'Las piezas que las órdenes necesitan y no hay en el almacén: pendientes de pedir, pedidas, recibidas y montadas. Desde aquí se prepara el pedido de compra de cada proveedor.'],
        ['sel' => '[data-guia="gtpa-tarjetas"]', 'titulo' => 'El camino de una pieza', 'texto' => 'Lo normal es: la pieza está en el Catálogo, se añade a la orden, si falta se prepara el pedido en Pedidos de piezas, se envía y se recibe en Compras, y al llegar se monta. Empieza por la sección que necesites.'],
    ],

    'gtcat_piezas' => [
        ['sel' => '[data-guia="gtpa-pestanas"]', 'titulo' => 'Catálogo de piezas', 'texto' => 'Es la lista de todas las piezas, consumibles y servicios del taller. Lo que des de alta aquí se puede elegir luego en las órdenes, en los pedidos y en el almacén.'],
        ['sel' => '[data-guia="cat-nueva"]', 'titulo' => 'Nueva pieza', 'texto' => 'Abre la ficha vacía para dar de alta una pieza o un servicio (mano de obra, diagnosis…). Si la referencia la dejas vacía, se pone una automática.'],
        ['sel' => '[data-guia="cat-importar"]', 'titulo' => 'Importar CSV', 'texto' => 'Carga muchas piezas de golpe desde la tarifa del proveedor o desde una hoja de Excel guardada como CSV.'],
        ['sel' => '[data-guia="cat-buscar"]', 'titulo' => 'Buscar una pieza', 'texto' => 'Escribe la referencia, el nombre, la marca, el código de barras, la referencia del proveedor o el vehículo compatible. Puedes limitar por familia y pulsar Buscar; «Limpiar» quita los filtros.'],
        ['sel' => '[data-guia="cat-kpis"]', 'titulo' => 'Recuadros de stock', 'texto' => 'Cuentan las piezas activas, las que están bajo su mínimo y las que no tienen stock. Pulsa uno para ver solo esas. El valor del almacén solo lo ve quien tiene permiso para ver costes.'],
        ['sel' => '[data-guia="cat-filtros"]', 'titulo' => 'Filtros rápidos', 'texto' => '«Con existencias» deja solo las piezas que se guardan en el almacén y «Servicios» solo los trabajos sin stock. A la derecha eliges ver las activas, las desactivadas o todas.'],
        ['sel' => '[data-guia="cat-tabla"]', 'titulo' => 'La lista', 'texto' => 'Pulsa la referencia o el nombre para abrir la ficha. El stock sale en verde, ámbar si está bajo mínimo o rojo si no queda; «En órdenes» es lo apartado para órdenes abiertas. Coste y margen solo se ven con permiso de costes.'],
        ['sel' => '[data-testid="gtpa-pestana-gtalm_almacen"]', 'titulo' => 'Siguiente paso', 'texto' => 'Con las piezas dadas de alta, el stock se lleva en Almacén y las compras al proveedor en Compras. Usa estas pestañas para ir a cada una.'],
    ],

    'gtcat_ficha' => [
        ['sel' => '[data-guia="ficha-datos"]', 'titulo' => 'Ficha de la pieza', 'texto' => 'Aquí se dan de alta y se cambian los datos de una pieza: cómo se llama, cuánto cuesta, a quién se compra y cuánto hay. Solo el nombre es obligatorio.'],
        ['sel' => '[data-guia="ficha-pestanas"]', 'titulo' => 'Pestañas de la ficha', 'texto' => 'En una pieza ya creada: Datos, Stock y movimientos, Tarifas de proveedor y Uso en órdenes. Los servicios no tienen pestaña de stock.'],
        ['sel' => '[data-guia="ficha-servicio"]', 'titulo' => 'Pieza o servicio', 'texto' => 'Márcalo en la mano de obra y trabajos (diagnosis, ITV…). Un servicio no lleva existencias: ni se descuenta ni se compra.'],
        ['sel' => '[data-guia="ficha-precios"]', 'titulo' => 'Precios', 'texto' => 'Coste de compra, margen, PVP sin IVA e IVA. Si dejas el PVP vacío se calcula con el margen sobre el coste; si escribes el PVP, el margen se recalcula solo. Coste y margen solo los ve quien tiene permiso de costes.'],
        ['sel' => '[data-guia="ficha-stock-datos"]', 'titulo' => 'Proveedor y stock', 'texto' => 'Proveedor habitual y su referencia, stock mínimo (0 = sin aviso) y máximo para reponer. Al dar de alta, «Stock inicial» es lo que hay hoy en la estantería.'],
        ['sel' => '[data-guia="ficha-compat"]', 'titulo' => 'Compatibilidad y notas', 'texto' => 'Marca los tipos de vehículo en los que vale (sin marcar = todos) y escribe marcas, modelos o motores compatibles: se busca por ese texto. Las notas son internas.'],
        ['sel' => '[data-guia="ficha-guardar"]', 'titulo' => 'Guardar', 'texto' => '«Dar de alta» crea la pieza; en una pieza existente, «Guardar cambios» guarda lo que hayas tocado.'],
        ['sel' => '[data-guia="ficha-estado"]', 'titulo' => 'Desactivar o borrar', 'texto' => '«Desactivar» la esconde de las listas sin perder su historial («Reactivar» la recupera). «Borrar» solo funciona si la pieza nunca se ha movido ni usado.'],
        ['sel' => '[data-guia="ficha-movimiento"]', 'titulo' => 'Stock y movimientos', 'texto' => 'En esta pestaña ves lo que hay, lo apartado en órdenes, lo disponible y lo pedido. Registra aquí una entrada suelta, una salida (rotura, uso interno) o regulariza a la cantidad real; debajo queda el historial.'],
        ['sel' => '[data-guia="ficha-tarifas"]', 'titulo' => 'Tarifas de proveedor', 'texto' => 'Compara lo que cuesta la pieza en cada proveedor; el más barato sale marcado. Se actualiza sola al recibir pedidos y también puedes anotar una tarifa a mano.'],
        ['sel' => '[data-guia="ficha-usos"]', 'titulo' => 'Uso en órdenes y después', 'texto' => 'Lista las órdenes donde se ha usado la pieza y si se descontó del almacén. Para comprarla, ve a Compras; para ver todo el stock, a Almacén.'],
    ],

    'gtcat_importar' => [
        ['sel' => '[data-guia="imp-ayuda"]', 'titulo' => 'Importar catálogo', 'texto' => 'Sirve para cargar muchas piezas de una vez desde un CSV. Las referencias nuevas se crean y las que ya existen se actualizan. Lee aquí cómo debe ser el fichero.'],
        ['sel' => '[data-guia="imp-plantilla"]', 'titulo' => 'Descargar plantilla', 'texto' => 'Baja un CSV de ejemplo con las columnas que se reconocen. Ábrelo en Excel, rellénalo y guárdalo como CSV.'],
        ['sel' => '[data-guia="imp-fichero"]', 'titulo' => 'Fichero o texto pegado', 'texto' => 'Elige el fichero CSV o, si lo prefieres, pega las filas (con la cabecera) en el recuadro de texto de debajo.'],
        ['sel' => '[data-guia="imp-modo"]', 'titulo' => 'Si la referencia ya existe', 'texto' => '«Actualizar sus datos» cambia precios y datos de las piezas que ya tienes; «Dejarla como está» solo añade las nuevas. El stock de piezas existentes no se toca: para eso se hace un recuento.'],
        ['sel' => '[data-guia="imp-proveedor"]', 'titulo' => 'Tarifa del proveedor', 'texto' => 'Si el fichero es la tarifa de un proveedor, elígelo: el coste queda como su tarifa y como proveedor habitual de las piezas que no tengan otro.'],
        ['sel' => '[data-guia="imp-importar"]', 'titulo' => 'Importar y después', 'texto' => 'Pulsa Importar y verás cuántas piezas se crearon o actualizaron. Después revisa el resultado en el catálogo con «Volver al catálogo».'],
    ],

    'gtalm_almacen' => [
        ['sel' => '[data-guia="alm-pestanas"]', 'titulo' => 'Almacén', 'texto' => 'Lo que hay en la estantería del taller. Las pestañas separan existencias, movimientos, alertas de reposición, inventario, valoración (solo con permiso de costes) y ajustes.'],
        ['sel' => '[data-guia="alm-kpis"]', 'titulo' => 'Recuadros de stock', 'texto' => 'Referencias activas, bajo mínimo y sin stock: pulsa uno para filtrar la lista. El valor a coste medio abre la valoración.'],
        ['sel' => '[data-guia="alm-buscar"]', 'titulo' => 'Buscar', 'texto' => 'Busca por referencia, nombre, marca o código de barras y limita por familia. Aquí solo salen piezas con existencias, no servicios.'],
        ['sel' => '[data-guia="alm-existencias"]', 'titulo' => 'Existencias', 'texto' => 'Stock, apartado en órdenes y disponible de cada pieza, con su mínimo y máximo y lo que ya está pedido. Una pieza «de almacén» se descuenta sola al marcarla montada en una orden; las «bajo pedido» no pasan por aquí.'],
        ['sel' => '[data-guia="alm-movimiento"]', 'titulo' => 'Movimiento manual', 'texto' => 'Para compras sueltas, roturas, uso interno o corregir una cantidad. Las entradas de proveedor se registran mejor recibiendo el pedido en Compras.'],
        ['sel' => '[data-guia="alm-historial"]', 'titulo' => 'Movimientos', 'texto' => 'En esta pestaña está el historial de entradas y salidas, filtrable por pieza, tipo y fechas. Cada línea enlaza a su origen: la orden, el pedido, el recuento o la devolución.'],
        ['sel' => '[data-guia="alm-alertas"]', 'titulo' => 'Alertas y reposición', 'texto' => 'Salen las piezas cuyo disponible está en su mínimo o por debajo, agrupadas por proveedor, con una cantidad sugerida que ya descuenta lo pedido. Marca las que quieras y ajusta la cantidad.'],
        ['sel' => '[data-guia="alm-reposicion"]', 'titulo' => 'Crear pedido de reposición', 'texto' => 'Crea un pedido en borrador para ese proveedor. Se revisa, se envía y se recibe en Compras; al recibirlo, la mercancía entra al almacén.'],
        ['sel' => '[data-guia="alm-recuento"]', 'titulo' => 'Inventario', 'texto' => '«Empezar recuento» toma una foto del stock de todo el almacén o de una familia. Luego se cuenta en su hoja y al cerrarlo se corrige solo la diferencia. Debajo está la lista de recuentos.'],
        ['sel' => '[data-guia="alm-valoracion"]', 'titulo' => 'Valoración', 'texto' => 'Cuánto vale el almacén a coste medio y a PVP, por familias. Puedes exportarlo a CSV o imprimirlo. Solo lo ve quien tiene permiso de costes.'],
        ['sel' => '[data-guia="alm-ajustes"]', 'titulo' => 'Ajustes y después', 'texto' => 'Decide si se descuenta al montar y si se permite stock negativo. Para comprar lo que falta, ve a Compras; para dar de alta piezas, al Catálogo.'],
    ],

    'gtalm_recuento' => [
        ['sel' => '[data-guia="rec-resumen"]', 'titulo' => 'Recuento de inventario', 'texto' => 'Hoja para contar lo que hay de verdad en la estantería. Arriba ves cuántas piezas entran, cuántas llevas contadas, cuántas tienen diferencia y, con permiso de costes, lo que vale esa diferencia.'],
        ['sel' => '[data-guia="rec-imprimir"]', 'titulo' => 'Imprimir hoja', 'texto' => 'Imprime la lista ordenada por ubicación para contar en papel y pasarlo luego.'],
        ['sel' => '[data-guia="rec-hoja"]', 'titulo' => 'Anotar lo contado', 'texto' => 'Escribe en «Contado» lo que hay de cada pieza; la diferencia con el teórico sale al lado. Deja vacía la casilla de lo que no hayas contado: esas piezas no se tocan.'],
        ['sel' => '[data-guia="rec-botones"]', 'titulo' => 'Guardar o cerrar', 'texto' => '«Guardar y seguir contando» guarda a medias. «Cerrar y regularizar» corrige el stock con lo contado (respeta lo que se haya movido mientras contabas) y el recuento queda cerrado.'],
        ['sel' => '[data-guia="rec-anular"]', 'titulo' => 'Anular y volver', 'texto' => '«Anular recuento» lo descarta sin tocar el stock. «Volver» lleva al Almacén, pestaña Inventario, donde están todos los recuentos.'],
    ],

    'gtcmp_pedidos' => [
        ['sel' => '[data-guia="gtpa-pestanas"]', 'titulo' => 'Compras', 'texto' => 'Aquí están todos los pedidos a proveedor: los de piezas de órdenes y los de reposición del almacén. Cada pedido pasa por borrador, enviado y recibido (total o parcial).'],
        ['sel' => '[data-guia="cmp-kpis"]', 'titulo' => 'Recuadros', 'texto' => 'Borradores sin enviar, pedidos pendientes de recibir, recibidos este mes y los que aún no tienen la factura del proveedor. Pulsa uno para ver solo esos.'],
        ['sel' => '[data-guia="cmp-nuevo"]', 'titulo' => 'Nuevo pedido de reposición', 'texto' => 'Elige el proveedor y pulsa «Crear borrador» para pedir piezas para el almacén. Los pedidos de piezas de órdenes no se crean aquí: se preparan en Pedidos de piezas y llegan en borrador.'],
        ['sel' => '[data-guia="cmp-buscar"]', 'titulo' => 'Buscar y filtrar', 'texto' => 'Busca por código, proveedor, notas o nº de factura, y filtra por proveedor o por origen (piezas de órdenes o reposición).'],
        ['sel' => '[data-guia="cmp-estados"]', 'titulo' => 'Estados', 'texto' => '«Abiertos» son los que aún esperan algo (borrador, enviado o recibido parcial). También puedes ver solo un estado o todos.'],
        ['sel' => '[data-guia="cmp-lista"]', 'titulo' => 'La lista', 'texto' => 'Pulsa el código del pedido para abrirlo. La entrega prevista sale en rojo si va con retraso y «Factura» muestra el nº de la factura del proveedor.'],
        ['sel' => '[data-guia="cmp-reponer"]', 'titulo' => 'Reponer bajo mínimo', 'texto' => 'Lleva a las alertas del almacén, donde se crean pedidos de reposición con la cantidad sugerida.'],
        ['sel' => '[data-guia="cmp-piezas-ordenes"]', 'titulo' => 'Piezas pendientes de órdenes', 'texto' => 'Abre Pedidos de piezas, donde se agrupan por proveedor las piezas que piden las órdenes y se prepara su pedido.'],
        ['sel' => '[data-guia="cmp-devoluciones"]', 'titulo' => 'Proveedores y devoluciones', 'texto' => '«Proveedores» abre sus fichas y condiciones; «Devoluciones» lleva las garantías y piezas devueltas. Lo siguiente es abrir un pedido para enviarlo o recibirlo.'],
    ],

    'gtcmp_pedido' => [
        ['sel' => '[data-guia="pc-resumen"]', 'titulo' => 'Ficha del pedido', 'texto' => 'Todo el pedido a un proveedor: estado, a quién va, cuándo se envió, cuánto falta por recibir y su factura.'],
        ['sel' => '[data-guia="pc-enviar"]', 'titulo' => 'Enviar el borrador', 'texto' => 'Un pedido nuevo es un borrador. Revisa las líneas y pulsa «Marcar como enviado» (con la casilla de email se manda al proveedor si tiene email). Al enviarlo, las piezas de órdenes pasan a «Pedida».'],
        ['sel' => '[data-guia="pc-lineas"]', 'titulo' => 'Líneas del pedido', 'texto' => 'Qué se pide, para qué orden o para el almacén, cuánto se ha recibido y el importe. Mientras es borrador puedes editar cantidad, coste y referencia o quitar una línea.'],
        ['sel' => '[data-guia="pc-anadir"]', 'titulo' => 'Añadir línea', 'texto' => 'En borrador, añade una pieza del catálogo o una descripción libre con su cantidad. Si dejas el coste vacío, se usa la tarifa del proveedor.'],
        ['sel' => '[data-guia="pc-imprimir"]', 'titulo' => 'Imprimir o email', 'texto' => '«Imprimir / PDF» saca la hoja del pedido para mandarla o guardarla. En un pedido enviado, «Enviar por email» o «Reenviar email» se lo manda al proveedor.'],
        ['sel' => '[data-guia="pc-recibir"]', 'titulo' => 'Recibir mercancía', 'texto' => 'Cuando llegue, anota el nº de albarán y la fecha y pon lo que ha llegado (por defecto, todo lo pendiente). Lo de reposición entra al almacén; las piezas de órdenes quedan «Recibida» en su orden y se avisa al cliente.'],
        ['sel' => '[data-guia="pc-entrega"]', 'titulo' => 'Entrega y observaciones', 'texto' => 'La fecha de entrega prevista sirve para ver retrasos en la lista; las observaciones salen en la hoja para el proveedor.'],
        ['sel' => '[data-guia="pc-factura"]', 'titulo' => 'Factura del proveedor', 'texto' => 'Anota su nº, fecha e importe sin IVA: se compara con el total del pedido y se avisa si no cuadra. Solo lo ve quien tiene permiso de costes.'],
        ['sel' => '[data-guia="pc-documentos"]', 'titulo' => 'Factura y albaranes del proveedor', 'texto' => 'Adjunta el PDF o una foto de la factura o del albarán que manda el proveedor: queda en el pedido para abrirlo cuando haga falta. La factura solo la ve quien tiene permiso de costes.'],
        ['sel' => '[data-guia="pc-cancelar"]', 'titulo' => 'Cancelar o borrar', 'texto' => '«Cancelar pedido» (antes de recibir nada) devuelve las piezas de órdenes a «Pendiente de pedir». «Borrar» elimina un borrador.'],
        ['sel' => '[data-guia="pc-recepciones"]', 'titulo' => 'Recepciones y devoluciones', 'texto' => 'Queda cada recepción con su albarán y unidades. Si algo llegó mal, el enlace «Registrar una devolución» abre Devoluciones con este pedido ya puesto.'],
    ],

    'gtcmp_proveedores' => [
        ['sel' => '[data-guia="gtpa-pestanas"]', 'titulo' => 'Proveedores', 'texto' => 'La lista de proveedores del taller (los mismos de Config Taller), con sus datos, condiciones y cuánto se les compra.'],
        ['sel' => '[data-guia="prov-nuevo"]', 'titulo' => 'Nuevo proveedor', 'texto' => 'Abre la ficha vacía para dar de alta un proveedor.'],
        ['sel' => '[data-guia="prov-buscar"]', 'titulo' => 'Buscar', 'texto' => 'Busca por nombre, CIF, email, teléfono o ciudad. Marca «Incluir inactivos» para ver también los que ya no se usan.'],
        ['sel' => '[data-guia="prov-lista"]', 'titulo' => 'La lista', 'texto' => 'Pulsa el nombre para abrir su ficha. Ves su plazo de entrega, cuántos pedidos tiene, cuántos siguen abiertos y la fecha del último.'],
        ['sel' => '[data-guia="prov-compras"]', 'titulo' => 'Siguiente paso', 'texto' => '«Compras» vuelve a la lista de pedidos, donde se crean, envían y reciben.'],
    ],

    'gtcmp_proveedor' => [
        ['sel' => '[data-guia="provf-datos"]', 'titulo' => 'Ficha del proveedor', 'texto' => 'Datos fiscales, dirección, contacto y condiciones del proveedor. Solo el nombre es obligatorio.'],
        ['sel' => '[data-guia="provf-email"]', 'titulo' => 'Email para pedidos', 'texto' => 'A este email se mandan los pedidos al marcarlos como enviados. Sin email, el pedido se imprime o se manda a mano.'],
        ['sel' => '[data-guia="provf-activo"]', 'titulo' => 'Activo', 'texto' => 'Desmárcalo si ya no le compras: deja de salir para pedidos nuevos, pero se guarda su historial. Pulsa «Crear proveedor» o «Guardar» para guardar los cambios.'],
        ['sel' => '[data-guia="provf-kpis"]', 'titulo' => 'Su actividad', 'texto' => 'Pedidos, pedidos abiertos, lo comprado este año (con permiso de costes) y devoluciones. Pulsa un recuadro para ver esa lista.'],
        ['sel' => '[data-guia="provf-pedido"]', 'titulo' => 'Nuevo pedido', 'texto' => 'Crea un pedido en borrador a este proveedor y lo abre para añadir las líneas.'],
        ['sel' => '[data-guia="provf-pedidos"]', 'titulo' => 'Últimos pedidos', 'texto' => 'Sus pedidos más recientes con estado, fecha, importe y factura. Pulsa el código para abrir uno.'],
        ['sel' => '[data-guia="provf-tarifas"]', 'titulo' => 'Piezas que suministra', 'texto' => 'Las piezas con tarifa de este proveedor, su referencia, coste y stock. Se rellena al recibir pedidos o desde la ficha de cada pieza.'],
        ['sel' => '[data-guia="provf-volver"]', 'titulo' => 'Volver', 'texto' => 'Vuelve a la lista de proveedores.'],
    ],

    'gtcmp_devoluciones' => [
        ['sel' => '[data-guia="gtpa-pestanas"]', 'titulo' => 'Devoluciones a proveedor', 'texto' => 'Aquí se lleva lo que se devuelve al proveedor: garantías, piezas defectuosas, errores de pedido, sobrantes y cascos, y si ya está abonado.'],
        ['sel' => '[data-guia="dev-nueva"]', 'titulo' => 'Registrar devolución', 'texto' => 'Elige el proveedor, la pieza del catálogo (o descríbela si no está) y la cantidad. En la nota pon el nº de RMA o el defecto observado.'],
        ['sel' => '[data-guia="dev-motivo"]', 'titulo' => 'Motivo', 'texto' => 'Garantía, error de pedido o envío, sobrante o casco. Sirve para saber después por qué se devolvió.'],
        ['sel' => '[data-guia="dev-descontar"]', 'titulo' => 'Sacarla del almacén', 'texto' => 'Marcado, la pieza se descuenta del stock mientras está devuelta; si el proveedor la rechaza, vuelve sola al almacén. Desmárcalo si ya estaba montada o no contaba en el stock.'],
        ['sel' => '[data-guia="dev-estados"]', 'titulo' => 'Filtrar por estado', 'texto' => 'Pendiente de enviar, enviada al proveedor, abonada o rechazada. «Todas» quita el filtro.'],
        ['sel' => '[data-guia="dev-lista"]', 'titulo' => 'La lista', 'texto' => 'Cada devolución con su proveedor, pieza, motivo, estado y abono. Si se registró desde un pedido, enlaza a él.'],
        ['sel' => '[data-guia="dev-cambiar"]', 'titulo' => 'Cambiar el estado', 'texto' => 'Elige Enviada, Abonada (con el importe abonado) o Rechazada y pulsa «Cambiar». Una pendiente se puede borrar. Cuando queda abonada o rechazada, la devolución se cierra.'],
    ],

    'gt_pedidos' => [
        ['sel' => '[data-guia="gtpa-pestanas"]', 'titulo' => 'Pedidos de piezas', 'texto' => 'Las piezas que piden las órdenes y no salen del almacén: por pedir, pedidas, recibidas y montadas. Las piezas «de almacén» no salen aquí.'],
        ['sel' => '[data-guia="ped-contadores"]', 'titulo' => 'Contadores', 'texto' => 'Pendientes de pedir, pedidas, recibidas y retrasadas (con fecha prevista ya pasada). Pulsa uno para ver solo esas.'],
        ['sel' => '[data-guia="ped-grupos"]', 'titulo' => 'Pedidos por proveedor', 'texto' => 'Las piezas agrupadas por proveedor: cuántas faltan por pedir, cuántas están pedidas y el coste aproximado. Si alguna ya está en un borrador, el aviso lleva a Compras para enviarlo.'],
        ['sel' => '[data-guia="ped-preparar"]', 'titulo' => 'Pedir a un proveedor', 'texto' => 'El botón de cada proveedor abre sus piezas pendientes; allí, «Crear pedido de compra» crea el borrador en Compras. Solo sale si hay piezas por pedir.'],
        ['sel' => '[data-guia="ped-filtros"]', 'titulo' => 'Buscar y filtrar', 'texto' => 'Busca por pieza, proveedor, matrícula o código de orden y filtra por proveedor, estado o solo las retrasadas.'],
        ['sel' => '[data-guia="ped-lista"]', 'titulo' => 'La lista', 'texto' => 'Cada pieza con su orden y vehículo, su estado y las fechas de prevista, pedida, recibida y montada. Si ya está en un pedido de compra, sale su código enlazado.'],
        ['sel' => '[data-guia="ped-seguimiento"]', 'titulo' => 'Seguimiento', 'texto' => 'Cambia el proveedor, la fecha prevista, la referencia o las notas y pulsa «Actualizar». Pedida y Recibida las marca Compras al enviar y recibir el pedido; si la pieza ya está en un pedido, su estado y proveedor los lleva ese pedido.'],
        ['sel' => '[data-guia="ped-proveedores"]', 'titulo' => 'Siguiente paso', 'texto' => '«Gestionar proveedores» abre la lista de proveedores y «Órdenes activas» el listado de órdenes abiertas. Los pedidos creados se envían y se reciben en Compras.'],
    ],

    'gt_pedido_proveedor' => [
        ['sel' => '[data-guia="pp-resumen"]', 'titulo' => 'Pedido para un proveedor', 'texto' => 'Reúne las piezas «Pendiente de pedir» de este proveedor que aún no están en ningún pedido de compra, con el nº de líneas y el coste aproximado.'],
        ['sel' => '[data-guia="pp-lineas"]', 'titulo' => 'Piezas que se van a pedir', 'texto' => 'Cada pieza con su referencia, cantidad, coste, fecha prevista, orden y vehículo. El lápiz abre la orden en su pestaña de materiales para corregir algo.'],
        ['sel' => '[data-guia="pp-crear"]', 'titulo' => 'Crear pedido de compra', 'texto' => 'Añade una nota interna si hace falta y pulsa «Crear pedido de compra». Se crea un BORRADOR en Compras: allí se envía (o se manda por email) y luego se recibe con el albarán.'],
        ['sel' => '[data-guia="pp-imprimir"]', 'titulo' => 'Imprimir o PDF', 'texto' => '«Imprimir» y «Exportar PDF» sacan la lista de piezas para consultarla o enviarla.'],
        ['sel' => '[data-guia="pp-historial"]', 'titulo' => 'Pedidos a este proveedor', 'texto' => 'Los últimos pedidos de compra a este proveedor con su estado. Pulsa el código para abrirlo en Compras.'],
        ['sel' => '[data-guia="pp-volver"]', 'titulo' => 'Siguiente paso', 'texto' => 'Tras crear el pedido, el aviso de arriba enlaza al borrador para enviarlo en Compras. «Volver» regresa a Pedidos de piezas.'],
    ],
];
