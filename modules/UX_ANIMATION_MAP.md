# Mapa UX de Animaciones (Core + Módulos Externos)

Objetivo: mejorar percepción de fluidez sin degradar rendimiento ni meter dependencias remotas.

Librerías autoalojadas activas en el shell staff:

- `AutoAnimate` (listas HTMX dinámicas)
- `Motion One` (micro-interacciones puntuales)
- `canvas-confetti` (feedback celebratorio en eventos de negocio)

Wrappers core disponibles:

- `window.CoreAutoAnimate`
- `window.CoreMotion`
- `window.CoreConfetti`

## Reglas de rendimiento (no negociables)

1. Animar solo cambios de estado importantes, no todo.
2. Nunca animar tablas grandes completas (>150 filas visibles).
3. No encadenar más de 2 animaciones por interacción.
4. Respeta `prefers-reduced-motion` y flags:
   - `localStorage.crm_ui_motion_enabled = "0"` desactiva movimiento.
   - `localStorage.crm_ui_confetti_enabled = "0"` desactiva confetti.
5. En vistas con alto volumen de datos, priorizar velocidad sobre “efecto”.

## Matriz por área

## 1) Dashboard

- `AutoAnimate`: sí, en bloques de actividad/alertas y listas cortas.
- `Motion One`: sí, en CTA principal y cards KPI al entrar.
- `Confetti`: no por defecto.
- Límite: máximo 8-10 elementos animados por bloque.

## 2) Clientes / Prospectos

- `AutoAnimate`: sí, en timeline, notas recientes, chips de etiquetas.
- `Motion One`: sí, en botones de acciones rápidas.
- `Confetti`: opcional solo en conversiones (prospecto -> cliente).
- Límite: no animar grillas/tablas principales con dataset grande.

## 3) Tickets / Soporte

- `AutoAnimate`: sí, en feed de comentarios, cambios de estado y checklist.
- `Motion One`: sí, en transiciones de panel lateral y acciones “resolver”.
- `Confetti`: sí, mínimo y atómico al cerrar ticket crítico/alto valor.
- Límite: una sola ráfaga de confetti por cierre exitoso.

## 4) Calendario

- `AutoAnimate`: limitado, solo en paneles auxiliares (agenda lateral, filtros).
- `Motion One`: sí, en apertura de modal/detalle de evento.
- `Confetti`: no.
- Límite: no animar el canvas principal del calendario en cada navegación.

## 5) Ventas / Oportunidades

- `AutoAnimate`: sí, en cambios de etapa/pipeline y listas de actividad.
- `Motion One`: sí, en drag/drop confirmado y botones de avance de etapa.
- `Confetti`: sí, al marcar oportunidad como ganada.
- Límite: disparo único por operación, sin repetición en recargas HTMX.

## 6) Módulos externos (regla general)

- Si el módulo es CRUD pesado: usar solo `AutoAnimate` en listas pequeñas.
- Si el módulo es operativo (kanban/agenda): combinar `AutoAnimate + Motion`.
- Si tiene hitos de negocio claros: añadir `Confetti` solo en hitos.

## Patrones de uso (sin tocar core)

## AutoAnimate en contenedores HTMX

```html
<div id="mi-lista" data-auto-animate="1">
  <!-- filas/cards dinámicas -->
</div>
```

No requiere JS extra si el contenedor ya está en el DOM tras swap.

## Motion One en botones/elementos clave

```html
<button class="btn" data-motion-pop="1">Guardar</button>
<section data-motion-reveal="1">...</section>
```

## Confetti controlado por evento

```js
document.dispatchEvent(new CustomEvent('crm:celebrate'));
```

Para evitar repeticiones en HTML devuelto por HTMX:

```html
<div data-confetti-once="1"></div>
```

## Checklist antes de publicar un módulo

1. ¿La pantalla sigue fluida en móvil con datos reales?
2. ¿Se evita animar listas/tablas grandes?
3. ¿Confetti solo en eventos de negocio relevantes?
4. ¿Sin nuevas librerías si ya existe wrapper core?
5. ¿Accesibilidad OK con `prefers-reduced-motion`?

## Política de adopción

- Fase 1 (rápida): `AutoAnimate` en listas HTMX con más salto visual.
- Fase 2 (controlada): `Motion One` en CTAs y paneles de detalle.
- Fase 3 (negocio): `Confetti` solo en conversiones/cierres exitosos.

Esta secuencia mantiene el CRM ágil y evita convertir la UI en una capa de animación costosa.
