---
id: whatsapp.bandeja
title: Trabajar la bandeja de WhatsApp
module: WhatsApp Cloud
route: router.php?view=wa_inbox
keywords: [whatsapp, bandeja, chats, responder, asignar, etiquetas, resolver, nota interna, 24 horas]
audience: [staff]
status: published
---

# Trabajar la bandeja de WhatsApp

La bandeja reproduce la pantalla de WhatsApp Business Web dentro del CRM: **lista de chats** a la izquierda, **hilo** en el centro y **ficha del contacto** a la derecha. Todo se actualiza sin recargar la página.

## Lista de chats

- Pestañas **Abiertas · Pendientes · Resueltas · Todas**, cada una con su contador.
- Filtros rápidos: **Mías**, **Sin asignar**, por etiqueta, por agente y **No leídas**.
- Cada fila muestra el avatar o la inicial, el nombre (o el teléfono), la vista previa del último mensaje, la hora (hoy → hora, ayer → «Ayer», antes → fecha), el globo verde con los no leídos, hasta dos etiquetas (+N), el agente asignado y el punto de estado (verde abierta, naranja pendiente, gris resuelta). El chip **⏱ 24h** avisa de que la ventana gratuita de respuesta ha caducado.
- El menú **⋯** de la fila permite asignar, marcar pendiente o resuelta, etiquetar, silenciar o archivar.

## Hilo de mensajes

- Los mensajes entrantes van a la izquierda y los salientes a la derecha, con separadores de fecha («Hoy», «Ayer», «12 de septiembre»).
- Estados de entrega en cada burbuja saliente: reloj, ✓, ✓✓ gris, ✓✓ azul y ⚠ rojo con el motivo y el botón **Reintentar**.
- Los mensajes de sistema (asignaciones, cambios de estado, etiquetas, formularios completados) aparecen centrados en gris. Las **notas internas** son burbujas amarillas que nunca se envían al contacto.
- Si estás leyendo más arriba cuando llega un mensaje, aparece el botón flotante **↓ N mensajes nuevos**.

## Redactor

- Pestaña **Responder** (se envía por WhatsApp) o **Nota interna** (solo el equipo).
- **Enter** envía y **Mayús+Enter** inserta un salto de línea. Botón de emojis y **Respuesta sugerida por IA**, siempre editable antes de enviar.
- Si han pasado más de 24 h desde el último mensaje del cliente, el redactor se bloquea y explica por qué.

## Resolver y reabrir

**Resolver** marca la conversación como resuelta y salta al siguiente chat abierto. Si el contacto vuelve a escribir, la conversación se reabre automáticamente y se avisa al último agente asignado.
