<?php
/** Guía de esta sección · App móvil del taller y etiqueta QR del vehículo (ver lib/guia.php). Mantener al día al tocar botones/secciones. */
return [
    // Una sola guía para el inicio de la app y para la orden abierta: los pasos de la
    // parte que no está en pantalla salen centrados (el motor centra lo que no se ve).
    // Cada bloque de la orden solo aparece si el grupo del usuario tiene su permiso.
    'gtm_movil' => [
        ['sel' => '[data-guia="movil-inicio"]', 'titulo' => 'App del taller: encontrar el vehículo', 'texto' => 'La app es para trabajar con el móvil junto al coche. Pulsa «Escanear etiqueta» y apunta al QR pegado en el vehículo, o escribe el código, el nº de orden o la matrícula y pulsa «Buscar».'],
        ['sel' => '[data-guia="movil-mis-ordenes"]', 'titulo' => 'Mis órdenes', 'texto' => 'Las órdenes abiertas que tienes asignadas, las urgentes primero, con su fase. Toca una para abrirla. Debajo, «Resto del taller» muestra las demás.'],
        ['sel' => '[data-guia="movil-acciones"]', 'titulo' => 'Tomar la orden y empezar', 'texto' => 'Con la orden abierta, «Tomar la orden» te pone de responsable. «Empezar trabajo» lleva a tu tiempo; si ya está en marcha, sale «Terminar trabajo». «Ficha completa» abre la orden entera del escritorio.'],
        ['sel' => '#gtm-sec-avance', 'titulo' => 'Avance y fase', 'texto' => 'Muestra en qué fase está la orden y qué falta para pasar a la siguiente. «Pasar a…» la avanza; también puedes elegir otra fase (para volver atrás hay que poner el motivo) o pausar la orden con su causa.'],
        ['sel' => '#gtm-sec-tiempo', 'titulo' => 'Mi tiempo de trabajo', 'texto' => 'Escribe qué vas a hacer, elige la tarea si la hay y pulsa «Empezar trabajo». Al acabar, «Terminar trabajo» para el reloj; según Config Taller el tiempo pasa a mano de obra y puedes dar la tarea por hecha. Con la orden ya lista para entregar (Facturación) o entregada no se ficha más tiempo.'],
        ['sel' => '#gtm-sec-tareas', 'titulo' => 'Tareas', 'texto' => 'La lista de trabajos de la orden. «Empezar» ficha tiempo con esa tarea; los botones la marcan en curso, hecha o pendiente. Abajo puedes añadir una tarea nueva con sus minutos previstos.'],
        ['sel' => '#gtm-sec-diagnosis', 'titulo' => 'Diagnosis y causa', 'texto' => 'Anota los códigos de avería, las pruebas, las mediciones, la hipótesis y la causa encontrada, y pulsa «Guardar diagnosis».'],
        ['sel' => '#gtm-sec-piezas', 'titulo' => 'Piezas', 'texto' => '«Montada» la marca puesta (si es de almacén, se descuenta del stock) y «No se usa / devolver» la quita de la orden. «Añadir pieza del almacén» usa una que hay; «Pedir una pieza que no hay» la deja pendiente de pedir para que la compre la oficina.'],
        ['sel' => '#gtm-sec-fotos', 'titulo' => 'Fotos y documentos', 'texto' => 'Pulsa «Hacer o elegir fotos», elige el apartado, añade qué se ve y pulsa «Subir». Quedan en la orden con tu nombre.'],
        ['sel' => '#gtm-sec-checklist', 'titulo' => 'Control final', 'texto' => 'Repasa cada punto antes de terminar: «Correcto», «No aplica» o «Mal». Para marcar «Mal» hay que escribir qué está mal.'],
        ['sel' => '#gtm-sec-notas', 'titulo' => 'Notas y lo que dice el cliente', 'texto' => 'En Notas guardas observaciones; marca la casilla si debe verla el cliente en su seguimiento. En «Lo que dice el cliente» anotas cómo y qué ha dicho; si es un acuerdo queda anotado, pero la autorización formal se registra en la ficha.'],
        ['sel' => '[data-guia="movil-ficha"]', 'titulo' => 'La entrega, en la ficha completa', 'texto' => 'Desde la app no se entrega el vehículo: la entrega lleva firmas y datos de entrega y se hace en Ficha completa › Cierre. El botón «Etiqueta», al final, vuelve a imprimir el QR.'],
    ],

    'gtm_etiqueta' => [
        ['sel' => '[data-guia="etq-cabecera"]', 'titulo' => 'Etiqueta del vehículo', 'texto' => 'Se imprime al recibir el vehículo y se pega en un sitio visible (parabrisas, llavero, cuadro). Al escanearla se abre la orden en la app del taller; fuera del taller no da acceso sin usuario.'],
        ['sel' => '[data-guia="etq-formato"]', 'titulo' => 'Impresora o formato', 'texto' => 'Elige el tamaño según la impresora: de etiquetas, de tickets u hoja A4 de etiquetas. Con «personalizado» pones el ancho y el alto en milímetros. El formato de serie se elige en Config Taller.'],
        ['sel' => '[data-guia="etq-copias"]', 'titulo' => 'Copias y hoja empezada', 'texto' => 'Pon cuántas etiquetas quieres. En hojas A4 aparece «Empezar en la etiqueta nº» para aprovechar una hoja ya empezada.'],
        ['sel' => '[data-guia="etq-campos"]', 'titulo' => 'Qué aparece', 'texto' => 'Marca los datos que salen en la etiqueta. Queda a la vista de cualquiera: no pongas el nombre del cliente salvo que el taller lo necesite.'],
        ['sel' => '[data-guia="etq-vista"]', 'titulo' => 'Vista previa', 'texto' => 'Así saldrá la etiqueta. Se actualiza sola al cambiar cualquier opción.'],
        ['sel' => '[data-guia="etq-imprimir"]', 'titulo' => 'Imprimir etiqueta', 'texto' => 'Abre el diálogo de impresión. Elige la impresora de etiquetas, el tamaño de papel indicado al lado, márgenes «ninguno» y escala 100 %.'],
        ['sel' => '[data-guia="etq-volver"]', 'titulo' => 'Después', 'texto' => 'Pega la etiqueta en el vehículo y vuelve a la orden (o a la app, si viniste desde el móvil) con este botón.'],
    ],
];
