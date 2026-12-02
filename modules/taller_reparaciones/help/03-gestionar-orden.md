---
id: taller_reparaciones.gestionar-orden
title: Gestionar una orden de trabajo
module: Taller de Reparaciones
route: router.php?view=tr_activos
keywords: [taller, orden de trabajo, activos, cliente, vehículo, mapa técnico, incidencias, timeline, piezas, mano de obra, medios, planificación, prioridad]
audience: [staff]
status: published
---

# Gestionar una orden de trabajo

1. Entra en **Órdenes Activas** y busca por matrícula, cliente, código de seguimiento o motivo de avería.
2. También puedes abrirla desde **Estado Taller** en el kanban.
3. Usa **Ver ficha** para consultar el perfil completo o **Editar orden** para
   abrir el modal contextual de datos operativos sin salir de la lista.

En la ficha puedes revisar y mantener:

- datos del cliente, vehículo, responsable, prioridad y entrega prometida;
- tiempo transcurrido en la etapa y aviso **Sin avance** cuando supera el límite configurado;
- recepción, checklist, firma y daños visibles;
- blueprint 2D superior del turismo, con leyenda sincronizada e incidencias por zona, severidad y estado;
- timeline de eventos;
- piezas utilizadas y su estado de aprovisionamiento;
- mano de obra registrada por concepto y minutos, sin definir tarifas en el taller;
- fotos y documentos desde el botón superior **Medios**.

## Actualizar la planificación

Desde **Órdenes Activas**, **Editar orden** permite actualizar motivo de avería,
tipo de orden, notas internas, responsable, prioridad y entrega prometida. El
cambio se guarda por HTMX y queda registrado en el timeline; **Ver ficha** se
reserva para abrir el perfil operativo completo.

En **Planificación de la orden** puedes cambiar responsable, prioridad y entrega prometida. Al guardar:

- el cambio queda registrado como evento interno del timeline;
- una nueva asignación genera una notificación para el responsable mediante la campana del CRM;
- no se altera el estado técnico de la reparación.

La prioridad no sustituye el estado: indica qué trabajo debe atenderse antes dentro de una misma etapa.

Las piezas y las líneas de mano de obra se muestran como tarjetas compactas. Usa
el botón **Añadir** para abrir el alta en un modal y las acciones de editar o
borrar de cada tarjeta para mantener la lista manejable cuando haya muchas
líneas. La edición se realiza en un modal CorePines y conserva los permisos y
validaciones de las acciones existentes.

## Mapa técnico e incidencias

En **Blueprint técnico del vehículo** activa una zona desde la leyenda para
filtrar sus incidencias y resaltarla en el dibujo. El dibujo no cambia la
selección al hacer clic. Una incidencia nueva se abre
desde **Registrar incidencia** y necesita zona, severidad, estado y título; la
descripción permite guardar síntomas, comprobaciones y recomendaciones.
En **Recepción**, el selector **Color de carrocería** se guarda en el vehículo y
se refleja en la carrocería del blueprint cuando se abre la orden.
Las incidencias pueden editarse, marcarse como **Resuelta** o **No reproducible**
y eliminarse mientras la orden siga abierta. Si el dispositivo no permite Canvas,
la leyenda de zonas e incidencias sigue disponible.

Las órdenes en estado **Entregado** quedan bloqueadas para edición. Se consultan desde **Historial** y solo pueden eliminarse explícitamente desde allí.
