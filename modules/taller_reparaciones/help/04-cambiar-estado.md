---
id: taller_reparaciones.cambiar-estado
title: Cambiar el estado de una reparación
module: Taller de Reparaciones
route: router.php?view=tr_kanban
keywords: [taller, estado, kanban, reparación, diagnóstico, aprobación, piezas, entrega, filtros, sin avance]
audience: [staff]
status: published
---

# Cambiar el estado de una reparación

1. Abre **Estado Taller**.
2. Si lo necesitas, filtra por responsable, prioridad o atención: compromiso vencido, entrega hoy, sin avance, sin responsable o alta/urgente.
3. Localiza la orden en su columna actual. La tarjeta muestra la prioridad y el tiempo transcurrido en esa etapa.
4. Arrástrala a la siguiente columna. En teclado o pantalla táctil, abre la tarjeta, elige la nueva etapa en **Cambio de etapa** y pulsa **Actualizar estado**.
5. Comprueba que la orden aparece en la nueva etapa y que el timeline registra el cambio.

El flujo de estados disponible es:

1. **Recibido**
2. **Diagnóstico**
3. **Esperando aprobación**
4. **Esperando piezas**
5. **Reparando**
6. **Control de calidad**
7. **Listo para entrega**
8. **Entregado**

Al pasar a **Entregado**, la orden sale de activas, entra en el historial y queda bloqueada para edición.

## Señal Sin avance

Cada etapa puede tener un límite de horas definido en **Configuración Taller**. Cuando la orden alcanza ese límite sin cambiar de estado, aparece **Sin avance**. El contador vuelve a empezar al mover la orden porque el cambio crea un nuevo evento de estado. Un límite de `0` desactiva la señal para esa etapa.
