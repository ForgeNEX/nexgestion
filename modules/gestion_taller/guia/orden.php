<?php
/**
 * Guía de esta sección · flujo de órdenes (tablero y ajustes de fases), Config Taller
 * y la ficha de la orden (una guía por pestaña: 'gtot_orden.<pestaña>'). Ver lib/guia.php.
 * Mantener al día al tocar botones/secciones de views/gtot_flujo.php, views/gtot_ajustes.php,
 * views/config.php, views/gtot_orden.php y los paneles incrustados de views/orden.php.
 *
 * Pasos condicionales (el motor centra el recuadro si el elemento no está en pantalla):
 * - [data-gtot-tarjeta]: solo con órdenes en el tablero.
 * - #gtot-btn-cambiar-fase / #gtot-btn-pausar: orden abierta y sin pausa; #gtot-btn-reanudar: en pausa.
 * - #gtot-btn-etiqueta, #gtot-btn-app: según permisos; #gtot-btn-facturar: listo para entregar o entregado.
 * - ot-requisitos: si la fase siguiente tiene requisitos. ot-reabrir: orden entregada y permiso «Reabrir».
 * - ot-cabecera-editar, ot-tarea-nueva, ot-aut-registrar, ot-diag-incidencia, ot-piezas-anadir,
 *   ot-mo-anadir, ot-ctrl-guardar, ot-ctrl-extra, ot-hist-nota: solo con la orden abierta.
 * - ot-tarea-editar, [data-gt-labor-card], [data-gt-part-card]: solo si hay tareas, mano de obra o piezas.
 * - ot-hist-personas: solo si hay actividad de la app móvil. ot-com-botones: si el cliente tiene teléfono o correo.
 * - [data-gtot-entregar]: orden abierta, sin pausa y con una fase final configurada.
 */
return [
    'gtot_flujo' => [
        ['sel' => '[data-guia="flujo-resumen"]', 'titulo' => 'Flujo de órdenes', 'texto' => 'Aquí ves todas las órdenes abiertas repartidas por fase. Cada casilla cuenta las órdenes de una fase; púlsala para ver solo esa fase y vuelve a pulsarla (o «Todas») para quitar el filtro.'],
        ['sel' => '[data-guia="flujo-pausa"]', 'titulo' => 'Órdenes en pausa', 'texto' => 'Cuenta las órdenes paradas (esperando una pieza, la respuesta del cliente, un servicio externo…). Púlsala para ver solo esas.'],
        ['sel' => '[data-guia="flujo-sinavance"]', 'titulo' => 'Órdenes sin avance', 'texto' => 'Órdenes que llevan en su etapa más horas de las permitidas. El límite de cada etapa se pone en Config Taller › Límites sin avance por etapa.'],
        ['sel' => '[data-guia="flujo-filtros"]', 'titulo' => 'Buscar y filtrar', 'texto' => 'Busca por matrícula, cliente, nº de orden, responsable o plaza, y filtra por responsable o prioridad. Marca «Mostrar entregadas» para ver también la columna final y pulsa «Filtrar».'],
        ['sel' => '[data-guia="flujo-tablero"]', 'titulo' => 'El tablero', 'texto' => 'Una columna por fase, en el orden que tiene tu taller. Las fases y su orden se cambian en «Configurar fases».'],
        ['sel' => '[data-gtot-tarjeta]', 'titulo' => 'Tarjeta de la orden', 'texto' => 'Muestra matrícula, prioridad, cliente, nº de orden, responsable, plaza, tiempo en la fase y fecha de entrega. Borde amarillo: en pausa; borde rojo: sin avance. Púlsala para abrir la ficha de la orden.'],
        ['sel' => '[data-guia="flujo-tablero"]', 'titulo' => 'Arrastrar a otra fase', 'texto' => 'Arrastra una tarjeta a una fase posterior para avanzarla: se comprueban las mismas reglas que en la ficha y, si falta algo (por ejemplo la autorización del cliente), vuelve a su sitio con el aviso. Las órdenes en pausa no se arrastran.'],
        ['sel' => '[data-guia="flujo-tablero"]', 'titulo' => 'Lo que no se hace arrastrando', 'texto' => 'Para volver a una fase anterior abre la orden y usa «Cambiar fase» indicando el motivo. La entrega se hace en la orden › Entrega, con «Guardar y entregar».'],
        ['sel' => '[data-guia="flujo-nueva"]', 'titulo' => 'Nueva recepción', 'texto' => 'Abre la recepción para registrar la entrada de un vehículo. La orden nueva aparece sola en la primera fase del tablero.'],
        ['sel' => '[data-guia="flujo-configurar"]', 'titulo' => 'Configurar fases', 'texto' => 'Desde aquí se cambian los nombres, el orden y las reglas de las fases. Para trabajar una orden, pulsa su tarjeta y sigue la guía de su ficha.'],
    ],

    'gtot_ajustes' => [
        ['sel' => '[data-guia="ajustes-fases"]', 'titulo' => 'Fases de tu taller', 'texto' => 'Aquí adaptas el flujo a tu forma de trabajar: cambia nombres, añade o borra fases, reordénalas y decide qué exige cada una. Al lado de cada fase ves su estado del taller, sus reglas y cuántas órdenes activas tiene.'],
        ['sel' => '[data-guia="ajustes-mover"]', 'titulo' => 'Reordenar', 'texto' => 'Las flechas suben o bajan la fase. El orden es el de las columnas del tablero y el de la barra de fases de cada orden.'],
        ['sel' => '[data-guia="ajustes-editar"]', 'titulo' => 'Editar o borrar una fase', 'texto' => 'Despliega «Editar o borrar» para cambiar nombre, descripción, estado del taller, icono y reglas, y pulsa «Guardar fase». Para borrarla elige a qué fase pasan las órdenes que estén en ella.'],
        ['sel' => '[data-guia="ajustes-anadir"] [data-guia="ajustes-estado"]', 'titulo' => 'Estado del taller', 'texto' => 'Cada fase va ligada a un estado del taller: es el que ven Órdenes activas, el seguimiento público del cliente y los avisos. La fase ligada a «Entregado» es la final: sin ella no se pueden cerrar órdenes.'],
        ['sel' => '[data-guia="ajustes-anadir"] [data-guia="ajustes-reglas"]', 'titulo' => 'Reglas de la fase', 'texto' => 'Marca lo que exige entrar en la fase: autorización del cliente, trabajo terminado (sin tareas abiertas, piezas pendientes ni checklist sin revisar) o factura o motivo de cierre sin factura. Se comprueban al avanzar, aunque se salten varias fases de golpe.'],
        ['sel' => '[data-guia="ajustes-anadir"]', 'titulo' => 'Añadir fase', 'texto' => 'Rellena nombre, estado del taller y reglas, elige la posición (al principio, al final o detrás de otra fase) y pulsa «Añadir fase».'],
        ['sel' => '[data-guia="ajustes-valores"]', 'titulo' => 'Valores por defecto', 'texto' => 'Impuesto por defecto del presupuesto y tarifa por hora con la que se imputan las tareas a la mano de obra.'],
        ['sel' => '[data-guia="ajustes-globales"]', 'titulo' => 'Reglas en todo el taller', 'texto' => 'Encendido, Órdenes activas, la ficha de la orden y la app del personal tampoco pueden saltarse las reglas de las fases. Déjalo apagado si el taller no trabaja con el flujo.'],
        ['sel' => '#gtot-aj-check', 'titulo' => 'Checklist de control final', 'texto' => 'Un punto por línea. Es la lista que se revisa en la pestaña «Control final» de cada orden; pulsa «Guardar valores». Se usa en las órdenes que aún no tienen su checklist creado.'],
        ['sel' => '[data-guia="ajustes-restablecer"]', 'titulo' => 'Restablecer fases de partida', 'texto' => 'Vuelve a las 8 fases de serie. Se pierden tus cambios del flujo y las órdenes se recolocan según su estado.'],
        ['sel' => '[data-guia="ajustes-volver"]', 'titulo' => 'Volver al flujo', 'texto' => 'Cuando termines, vuelve al tablero: las columnas ya salen con tus fases y sus reglas se aplican desde ese momento.'],
    ],

    'gt_config' => [
        ['sel' => '', 'titulo' => 'Config Taller', 'texto' => 'Aquí se personaliza el módulo del taller: textos, límites de control, tarifas, checklists, documentos, etiqueta QR, avisos al cliente y proveedores. Todo el bloque superior se guarda con un único botón al final.'],
        ['sel' => '[data-guia="cfg-textos"]', 'titulo' => 'Nombres y títulos', 'texto' => 'Nombre del módulo y títulos de las pantallas (kanban, activas, historial, seguimiento público, recepción y panel del cliente).'],
        ['sel' => '[data-guia="cfg-limites"]', 'titulo' => 'Límites sin avance', 'texto' => 'Horas máximas que una orden puede estar en cada estado antes de marcarse «Sin avance» en el tablero y el panel. Pon 0 para no vigilar esa etapa.'],
        ['sel' => '[data-guia="cfg-tarifas"]', 'titulo' => 'Tarifa por hora y coste', 'texto' => 'La tarifa general se propone al añadir mano de obra y al imputar tareas; puedes poner una distinta por tipo de orden. El coste interno por hora solo sirve para calcular márgenes.'],
        ['sel' => '[data-guia="cfg-checklist"]', 'titulo' => 'Checklist de entrada', 'texto' => 'Comprobaciones de la recepción para cada tipo de vehículo, una por línea. Si dejas una vacía se usa la lista de serie.'],
        ['sel' => '[data-guia="cfg-documentos"]', 'titulo' => 'Presupuesto y hojas imprimibles', 'texto' => 'Validez del presupuesto (mínimo 12 días hábiles), pie, nº de registro industrial, garantía, aviso de hojas de reclamaciones, protección de datos y condiciones del presupuesto. Revísalo con tu asesoría: lo ve el cliente.'],
        ['sel' => '[data-guia="cfg-etiqueta"]', 'titulo' => 'Etiqueta QR del vehículo', 'texto' => 'Formato de impresora, medidas, copias, datos que lleva la etiqueta y dirección del CRM para el QR. Al escanearla se abre la orden en la app móvil del taller.'],
        ['sel' => '[data-guia="cfg-avisos"]', 'titulo' => 'Avisos al cliente y al equipo', 'texto' => 'Prefijo del asunto y textos de los correos de recepción, cambio de estado, presupuesto, pieza recibida y vehículo listo. Puedes usar las variables de la lista, como {placa} o {tracking_url}.'],
        ['sel' => '[data-guia="cfg-preview"]', 'titulo' => 'Previsualización', 'texto' => 'Elige un escenario para ver cómo quedan el asunto y los mensajes con datos de ejemplo antes de guardar.'],
        ['sel' => '[data-guia="cfg-estados"]', 'titulo' => 'Nombres de los estados', 'texto' => 'Cambia cómo se llama cada estado del taller en pantallas, avisos y seguimiento público. Debajo tienes la dirección pública del seguimiento.'],
        ['sel' => '[data-guia="cfg-guardar"]', 'titulo' => 'Guardar personalización', 'texto' => 'Guarda de una vez todo lo anterior. Si sales sin pulsarlo, los cambios se pierden.'],
        ['sel' => '[data-guia="cfg-proveedores"]', 'titulo' => 'Proveedores', 'texto' => 'Da de alta proveedores con contacto, correo y teléfono, y pulsa «Crear proveedor». En el listado de abajo los editas, los filtras por actividad o los desactivas; son los que se eligen al añadir piezas.'],
    ],

    'gtot_orden.resumen' => [
        ['sel' => '[data-guia="ot-tab-resumen"]', 'titulo' => 'Ficha de la orden · Resumen', 'texto' => 'La orden se trabaja en 7 pestañas, en el orden del trabajo: Resumen, Diagnosis, Presupuesto, Trabajo, Control final, Entrega e Historial. Resumen reúne los datos de la orden y lo que pide el cliente.'],
        ['sel' => '#gtot-barra-acciones', 'titulo' => 'Barra de acciones', 'texto' => 'Siempre a mano en todas las pestañas: cambiar de fase, pausar, imprimir, etiqueta QR, cliente, app móvil, archivos, pedidos de piezas y, cuando el coche está listo, facturar.'],
        ['sel' => '#gtot-btn-cambiar-fase', 'titulo' => 'Cambiar fase', 'texto' => 'Abre una ventana para elegir la nueva fase y ver sus requisitos. Para avanzar deben cumplirse las reglas de la fase; para volver atrás es obligatorio escribir el motivo.'],
        ['sel' => '#gtot-btn-pausar', 'titulo' => 'Pausar y reanudar', 'texto' => 'Pausa la orden indicando la causa (espera de pieza, respuesta del cliente, servicio externo, falta de capacidad…). «Espera de pieza» la pone en Espera Piezas y avisa al cliente. En pausa no se cambia de fase hasta pulsar «Reanudar».'],
        ['sel' => '#gtot-btn-hoja', 'titulo' => 'Resguardo de depósito', 'texto' => 'Imprime el resguardo que firma el cliente al dejar el vehículo; lo presenta para recogerlo. «Etiqueta QR» imprime la etiqueta que, escaneada, abre la orden en la app móvil.'],
        ['sel' => '#gtot-btn-archivos', 'titulo' => 'Cliente, app, archivos y pedidos', 'texto' => '«Cliente» abre su ficha, «App móvil» la orden en la app del personal, «Archivos» todas las fotos y documentos, y «Pedidos» las piezas de esta orden. «Facturar» aparece cuando la orden está lista para entregar.'],
        ['sel' => '[data-guia="ot-fases"]', 'titulo' => 'Fases de la orden', 'texto' => 'En verde las fases hechas, resaltada la actual y con candado las que aún no cumplen sus requisitos. Pasa el ratón por una fase para ver qué exige.'],
        ['sel' => '[data-guia="ot-requisitos"]', 'titulo' => 'Para pasar a la siguiente fase', 'texto' => 'Lista lo que pide la fase siguiente: en verde lo cumplido y en rojo lo que falta (por ejemplo, autorización del cliente antes de reparar). Resuelve lo que está en rojo antes de cambiar de fase.'],
        ['sel' => '[data-guia="ot-datos"]', 'titulo' => 'Datos de la orden', 'texto' => 'Número, cliente, lo firmado en la recepción, vehículo, km, fecha de entrada, prioridad, plaza y tiempo en la etapa. Si el cliente necesita coche de sustitución aparece aquí con el botón para dárselo.'],
        ['sel' => '[data-guia="ot-cabecera-editar"]', 'titulo' => 'Editar la cabecera', 'texto' => 'Cambia responsable, prioridad, plaza, km de entrada, entrega prometida y notas internas, y pulsa «Guardar cabecera». Son los mismos datos que ven el tablero, Órdenes activas y la app.'],
        ['sel' => '[data-guia="ot-solicitud"]', 'titulo' => 'Lo que pide el cliente', 'texto' => 'Motivo de la visita (el de la recepción), síntomas y trabajos solicitados, uno por línea. Pulsa «Guardar solicitud». Debajo tienes la ficha de entrada con el checklist y la firma de la recepción.'],
        ['sel' => '[data-guia="ot-tab-diagnosis"]', 'titulo' => 'Siguiente: Diagnosis', 'texto' => 'Con los datos revisados, pasa a la pestaña Diagnosis para registrar qué le pasa al vehículo.'],
    ],

    'gtot_orden.diagnosis' => [
        ['sel' => '[data-guia="ot-tab-diagnosis"]', 'titulo' => 'Diagnosis', 'texto' => 'Aquí el mecánico registra lo que ha encontrado: pruebas, mediciones, causa y las incidencias por zona del vehículo. Lo que se apunta desde la app móvil aparece también aquí.'],
        ['sel' => '[data-guia="ot-diag-registro"]', 'titulo' => 'Registro técnico', 'texto' => 'Códigos de avería, parámetros, pruebas realizadas, mediciones, hipótesis y causa confirmada. Pulsa «Guardar diagnosis» al terminar.'],
        ['sel' => '[data-guia="ot-diag-mapa"]', 'titulo' => 'Mapa del vehículo', 'texto' => 'Dibujo del vehículo según su tipo: en verde las zonas sin incidencias abiertas y en rojo las que tienen fallo. «Restablecer vista» vuelve a mostrar todas las zonas.'],
        ['sel' => '[data-guia="ot-diag-leyenda"]', 'titulo' => 'Zonas técnicas', 'texto' => 'Pulsa una zona de la leyenda para resaltarla en el mapa y ver solo sus incidencias.'],
        ['sel' => '[data-guia="ot-diag-incidencia"]', 'titulo' => 'Registrar incidencia', 'texto' => 'Abre una ventana para apuntar un fallo: zona técnica, severidad, estado, título y descripción técnica. Pulsa «Guardar incidencia».'],
        ['sel' => '[data-guia="ot-diag-lista"]', 'titulo' => 'Incidencias técnicas', 'texto' => 'Lista de incidencias de la orden. Despliega «Editar incidencia» para cambiar su estado (por ejemplo, resuelta) o elimínala con la papelera.'],
        ['sel' => '#gtot-doc-diagnosis', 'titulo' => 'Archivos de diagnosis', 'texto' => 'Sube aquí fotos, informes de la máquina de diagnosis o pruebas. Quedan también en «Archivos» de la orden.'],
        ['sel' => '#gtot-btn-cambiar-fase', 'titulo' => 'Avanzar la orden', 'texto' => 'Con la causa clara, usa «Cambiar fase» para pasar la orden a presupuesto.'],
        ['sel' => '[data-guia="ot-tab-presupuesto"]', 'titulo' => 'Siguiente: Presupuesto', 'texto' => 'Pasa a la pestaña Presupuesto para valorar la reparación y pedir la autorización del cliente.'],
    ],

    'gtot_orden.presupuesto' => [
        ['sel' => '[data-guia="ot-tab-presupuesto"]', 'titulo' => 'Presupuesto', 'texto' => 'Aquí se valora la reparación (mano de obra, piezas, servicios externos y descuentos), se envía al cliente y se registra su autorización. Sin autorización no se puede pasar a reparar.'],
        ['sel' => '[data-guia="ot-mo-anadir"]', 'titulo' => 'Añadir mano de obra', 'texto' => 'Apunta el trabajo con su concepto y minutos, y si lo ve el cliente. Se valora con la tarifa por hora de Config Taller.'],
        ['sel' => '[data-gt-labor-card]', 'titulo' => 'Líneas de mano de obra', 'texto' => 'Cada línea con su tiempo e importe. Con el lápiz cambias concepto, minutos, tarifa o descuento; con la papelera la quitas.'],
        ['sel' => '[data-guia="ot-pres-resumen"]', 'titulo' => 'Resumen del presupuesto', 'texto' => 'Suma mano de obra, piezas (de la pestaña Trabajo), servicios externos y descuentos, con base, impuestos y total. «Crear presupuesto del cliente» lo deja listo en el portal; si luego cambia el importe, pulsa «Actualizar presupuesto del cliente».'],
        ['sel' => '[data-guia="ot-pres-desglose"]', 'titulo' => 'Desglose', 'texto' => 'Todas las líneas del presupuesto. Abajo puedes añadir un servicio externo o un descuento; los precios solo los cambia quien tiene el permiso «Cambiar precios».'],
        ['sel' => '[data-guia="ot-pres-envio"]', 'titulo' => 'Enviar al cliente', 'texto' => 'Elige la validez (mínimo 12 días hábiles), deja marcado «Avisar al cliente con el enlace» y pulsa «Enviar al cliente». Verás si lo ha visto, hasta cuándo vale y sus preguntas; «Imprimir / PDF» saca la copia en papel.'],
        ['sel' => '[data-guia="ot-pres-versiones"]', 'titulo' => 'Versiones', 'texto' => 'Guarda una foto del presupuesto antes de enviarlo o cuando cambie, con una nota. Así queda constancia de lo que se ofreció en cada momento.'],
        ['sel' => '[data-guia="ot-aut-situacion"]', 'titulo' => 'Autorización: situación', 'texto' => 'Indica si la orden está autorizada y por qué. Si el cliente dejó trabajos preautorizados, márcalo y escribe qué trabajos y quién los autoriza.'],
        ['sel' => '[data-guia="ot-aut-registrar"]', 'titulo' => 'Registrar la respuesta del cliente', 'texto' => 'Resultado (aprobado, parcial o rechazado), canal, fecha, importe y alcance (obligatorio si es parcial), con la evidencia si la hay. Aprobar o rechazar actualiza también el presupuesto del portal.'],
        ['sel' => '[data-guia="ot-aut-registro"]', 'titulo' => 'Registro de autorizaciones', 'texto' => 'Todas las respuestas del cliente con fecha, canal, usuario y evidencia. Si el cliente aprobó otro importe, registra una autorización nueva.'],
        ['sel' => '[data-guia="ot-tab-trabajo"]', 'titulo' => 'Siguiente: Trabajo', 'texto' => 'Con el presupuesto autorizado, cambia la orden de fase y pasa a la pestaña Trabajo para repartir las tareas y preparar las piezas.'],
    ],

    'gtot_orden.trabajo' => [
        ['sel' => '[data-guia="ot-tab-trabajo"]', 'titulo' => 'Trabajo', 'texto' => 'Aquí se organiza la reparación: las tareas de cada mecánico y las piezas que hacen falta. El número de la pestaña cuenta tareas abiertas y piezas pendientes.'],
        ['sel' => '[data-guia="ot-tareas"]', 'titulo' => 'Tareas de la orden', 'texto' => 'Cada operación con su responsable y tiempo previsto y real. Cambia el estado en el desplegable (se guarda al momento) o bórrala con la papelera.'],
        ['sel' => '[data-guia="ot-tarea-editar"]', 'titulo' => 'Editar una tarea', 'texto' => 'Cambia operación, responsable, estado, minutos y observaciones. Marca «Imputar a mano de obra» para pasar el tiempo real de una tarea hecha al presupuesto.'],
        ['sel' => '[data-guia="ot-tarea-nueva"]', 'titulo' => 'Nueva tarea', 'texto' => 'Escribe la operación, asigna responsable y minutos previstos, y pulsa «Añadir tarea». El mecánico la ve también en la app móvil.'],
        ['sel' => '[data-guia="ot-piezas-anadir"]', 'titulo' => 'Añadir pieza', 'texto' => 'Elige la pieza del catálogo o escríbela, con cantidad, precio, proveedor, referencia, estado de suministro y llegada prevista. Las piezas suman en el presupuesto.'],
        ['sel' => '[data-gt-part-card]', 'titulo' => 'Piezas de la orden', 'texto' => 'Cada pieza con su proveedor, pedido y fechas (pedida, recibida, montada). Con el lápiz la editas y con la papelera la quitas.'],
        ['sel' => '[data-guia="ot-piezas-seguimiento"]', 'titulo' => 'Estado de cada pieza', 'texto' => 'Cada pieza tiene un solo estado, el mismo que ven Pedidos, Compras y la app. «Montada» descuenta del almacén. «Recibida» la marca Compras al recibir el pedido, y si la pieza está en un pedido de compra su estado lo lleva Compras.'],
        ['sel' => '[data-guia="ot-piezas-pedidos"]', 'titulo' => 'Pedidos de piezas', 'texto' => 'Abre la lista de piezas por pedir, pedidas y recibidas de todo el taller para hacer los pedidos a proveedores.'],
        ['sel' => '#gtot-btn-pausar', 'titulo' => 'Si falta una pieza', 'texto' => 'Pausa la orden con la causa «Espera de pieza»: pasa a Espera Piezas y se avisa al cliente. Reanúdala cuando llegue.'],
        ['sel' => '[data-guia="ot-tab-control"]', 'titulo' => 'Siguiente: Control final', 'texto' => 'Con todas las tareas hechas y las piezas montadas, pasa a Control final para revisar el vehículo antes de entregarlo.'],
    ],

    'gtot_orden.control' => [
        ['sel' => '[data-guia="ot-tab-control"]', 'titulo' => 'Control final', 'texto' => 'Revisión de salida antes de dar el trabajo por terminado. El número de la pestaña cuenta los puntos sin revisar.'],
        ['sel' => '[data-guia="ot-ctrl-estado"]', 'titulo' => 'Qué falta para terminar', 'texto' => 'En rojo lo que impide dar la orden por terminada: tareas abiertas, piezas pendientes, puntos sin revisar o marcados como incorrectos. En verde, todo listo.'],
        ['sel' => '[data-guia="ot-ctrl-lista"]', 'titulo' => 'Checklist de salida', 'texto' => 'Marca cada punto como Correcto, Incorrecto o No aplica y añade la medida u observación. La lista de serie se cambia en Ajustes del flujo.'],
        ['sel' => '#gtot-ctrl-notas', 'titulo' => 'Validación final', 'texto' => 'Escribe las observaciones finales de la revisión.'],
        ['sel' => '[data-guia="ot-ctrl-guardar"]', 'titulo' => 'Guardar control final', 'texto' => 'Guarda el checklist y las observaciones. Queda registrado quién revisó cada punto.'],
        ['sel' => '[data-guia="ot-ctrl-extra"]', 'titulo' => 'Puntos de esta orden', 'texto' => 'Añade un punto extra solo para esta orden o quita uno que no aplique.'],
        ['sel' => '#gtot-doc-control', 'titulo' => 'Archivos del control', 'texto' => 'Sube fotos o comprobantes de la revisión final.'],
        ['sel' => '[data-guia="ot-requisitos"]', 'titulo' => 'Requisitos de la fase siguiente', 'texto' => 'Comprueba que no queda nada en rojo antes de avanzar.'],
        ['sel' => '#gtot-btn-cambiar-fase', 'titulo' => 'Listo para entregar', 'texto' => 'Con el control completo, usa «Cambiar fase» para dejar la orden lista para entregar. Entonces aparece el botón «Facturar» en la barra.'],
        ['sel' => '[data-guia="ot-tab-entrega"]', 'titulo' => 'Siguiente: Entrega', 'texto' => 'Con el control final completo, pasa a Entrega para cobrar, registrar la factura y entregar el vehículo.'],
    ],

    'gtot_orden.entrega' => [
        ['sel' => '[data-guia="ot-tab-entrega"]', 'titulo' => 'Entrega', 'texto' => 'Último paso: cobrar, registrar la factura, recoger las firmas y entregar el vehículo.'],
        ['sel' => '[data-guia="ot-cobro-situacion"]', 'titulo' => 'Situación del cobro', 'texto' => 'Importe a cobrar (el total del presupuesto), anticipos, cobrado, pendiente y estado.'],
        ['sel' => '[data-guia="ot-cobro-registrar"]', 'titulo' => 'Registrar cobro', 'texto' => 'Elige el tipo (anticipo o señal, pago o devolución al cliente), el importe (se propone lo pendiente), la forma de pago y la referencia, y pulsa «Registrar».'],
        ['sel' => '[data-guia="ot-cobro-historial"]', 'titulo' => 'Historial de cobros', 'texto' => 'Todos los cobros con fecha, forma y quién los registró. Quien tiene permiso puede anular uno equivocado.'],
        ['sel' => '[data-guia="ot-cobro-sin"]', 'titulo' => 'Orden sin cobro', 'texto' => 'Para garantías, cortesías o trabajos internos: escribe el motivo y pulsa «Marcar sin cobro». La orden deja de figurar como pendiente de cobro.'],
        ['sel' => '[data-guia="ot-cierre-requisitos"]', 'titulo' => 'Requisitos para entregar', 'texto' => 'Lo que exige la fase final (por ejemplo, la factura registrada) y los avisos pendientes, como un cobro sin cerrar o un coche de sustitución sin devolver.'],
        ['sel' => '[data-gtot-antes-entregar]', 'titulo' => 'Antes de entregar', 'texto' => 'El cliente presenta el resguardo de depósito que firmó al dejar el vehículo; puedes reimprimirlo aquí. Si se llevó un coche de sustitución, registra su devolución antes de entregar.'],
        ['sel' => '[data-gtot-cierre-factura]', 'titulo' => 'Factura', 'texto' => 'La factura se registra en Facturación de la orden (enlace «Registrar en Facturación» o botón «Facturar»). Sin factura o motivo de cierre sin factura no se puede entregar.'],
        ['sel' => '#gtot-gar', 'titulo' => 'Garantía y datos de entrega', 'texto' => 'Garantía, recomendaciones, próxima revisión (fecha y km), a quién se entrega y cuándo. La próxima revisión pasa a la ficha del vehículo.'],
        ['sel' => '[data-gtot-firma]', 'titulo' => 'Firmas', 'texto' => 'El cliente y el taller firman con el dedo o el ratón; «Limpiar» borra la firma para repetirla.'],
        ['sel' => '[data-guia="ot-cierre-guardar"]', 'titulo' => 'Guardar cierre', 'texto' => 'Guarda los datos de entrega sin cerrar la orden, por ejemplo si el cliente aún no ha venido.'],
        ['sel' => '[data-gtot-entregar]', 'titulo' => 'Guardar y entregar', 'texto' => 'Guarda el cierre y pasa la orden a la fase final si se cumplen sus requisitos; si falta algo, avisa y no la entrega. Después la orden queda cerrada y su recorrido completo está en la pestaña Historial.'],
    ],

    'gtot_orden.historial' => [
        ['sel' => '[data-guia="ot-tab-historial"]', 'titulo' => 'Historial', 'texto' => 'Todo lo que ha pasado en la orden, con fecha, hora y quién, desde el escritorio, la app móvil y el portal del cliente. Aquí están también las comunicaciones con el cliente y los archivos.'],
        ['sel' => '[data-guia="ot-hist-nota"]', 'titulo' => 'Añadir nota', 'texto' => 'Escribe la nota y elige quién la ve: solo el taller o también el cliente en su seguimiento. Pulsa «Añadir».'],
        ['sel' => '[data-guia="ot-hist-personas"]', 'titulo' => 'Resumen por persona', 'texto' => 'Cuántas acciones y cuánto tiempo fichado lleva cada persona en esta orden, y su última actuación.'],
        ['sel' => '[data-guia="ot-hist-filtros"]', 'titulo' => 'Filtrar', 'texto' => 'Muestra todo o solo fases y pausas, notas y cliente, o trabajo.'],
        ['sel' => '[data-guia="ot-hist-lista"]', 'titulo' => 'Cronología', 'texto' => 'Lo más reciente arriba: cambios de fase con su motivo, pausas, autorizaciones, notas y trabajo hecho.'],
        ['sel' => '[data-guia="ot-com-botones"]', 'titulo' => 'Contactar con el cliente', 'texto' => 'Llamar, escribir por WhatsApp (con un mensaje ya preparado) o enviar un correo con los datos del cliente.'],
        ['sel' => '[data-guia="ot-com-registrar"]', 'titulo' => 'Registrar una comunicación', 'texto' => 'Apunta canal, sentido, fecha, contacto, asunto y resumen de lo hablado. Marca «Es un acuerdo con el cliente» si se acordó algo, y pulsa «Registrar».'],
        ['sel' => '[data-guia="ot-com-historial"]', 'titulo' => 'Comunicaciones', 'texto' => 'Lista de contactos con el cliente; los acuerdos salen en verde. Se puede borrar una equivocada.'],
        ['sel' => '[data-guia="ot-docs-subir"]', 'titulo' => 'Subir archivos', 'texto' => 'Elige el área (diagnosis, presupuesto, control, cierre…), el fichero y pulsa «Subir». Debajo salen todos los archivos de la orden agrupados por área.'],
        ['sel' => '#gt-open-media', 'titulo' => 'Añadir desde Medios', 'texto' => 'Añade a la orden imágenes que ya estén en la biblioteca de Medios del CRM.'],
        ['sel' => '[data-guia="ot-reabrir"]', 'titulo' => 'Orden entregada', 'texto' => 'Una orden entregada solo admite comunicaciones, documentos y datos de cierre. Quien tiene permiso puede reabrirla aquí indicando el motivo y la fase a la que vuelve.'],
    ],
];
