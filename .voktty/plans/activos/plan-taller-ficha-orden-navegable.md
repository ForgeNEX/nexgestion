# Plan: ficha de orden navegable para `taller_reparaciones`

<!-- auditoria-planes:2026-09-08 -->
> **AUDITORIA DE PLANES - 2026-09-08**
>
> ESTADO AUDITADO 2026-09-08: **SUPERADO**. El modulo hace algo distinto y mejor de lo
> que el plan describe; el plan es el unico documento desactualizado.
> DIVERGENCIAS REALES:
> - `TR-ORDER-110` prometia OCHO pestanas; hay SEIS (`views/orden.php:218-223`, whitelist
>   :159-165). No es un olvido: `modules/taller_reparaciones/CHANGELOG.md` 0.3.7 (2026-08-21)
>   documenta que Cobro se difiere al modulo comercial del CRM. Los alias antiguos
>   (`finanzas`, `cobro`, `medios`) se reconducen sin romper enlaces en :168-169.
> - `TR-ORDER-120` es hoy literalmente falso en dos de sus tres promesas: el visor NO es 3D
>   ni carga Three.js (0 apariciones), y no esta a la derecha: es la columna IZQUIERDA de un
>   `grid lg:grid-cols-2` (:392-395).
> - Lo que si se cumple, y por encima de lo pedido: carga perezosa real del renderer al
>   abrir Diagnostico (:1000-1002) y persistencia de pestana a traves de HTMX inyectando
>   `order_tab` en `htmx:configRequest` (:1017-1032), un mecanismo que el plan nunca pidio.
> - `README.md:52-56` ya documenta las seis pestanas reales.
> FALTA: reescribir TR-ORDER-110 y TR-ORDER-120 contra el codigo, y el smoke TR-ORDER-140
> (NO EVALUABLE sin sesion). `views/orden.php` conserva 15 usos de `core-pines-tabs`.
> SIGUIENTE PASO EXACTO: actualizar TR-ORDER-110/120 contra `views/orden.php:159-223` y el
> CHANGELOG 0.3.7 antes de ejecutar el smoke, para no smokear una lista que ya no describe
> la pantalla.
<!-- /auditoria-planes -->

Estado: activo — `TR-ORDER-100` a `TR-ORDER-130` implementados; pendiente
smoke visual autenticado.

## Objetivo

Reducir el desplazamiento vertical de `tr_orden` agrupando la información por
tipo en pestañas CorePines, manteniendo acciones y formularios en sus paneles y
presentando el visor 3D como apoyo compacto lateral del diagnóstico.

## Alcance y límites

- Se modifica la ficha `modules/taller_reparaciones/views/orden.php` y el
  renderer 3D local para admitir un canvas compacto.
- Se reutiliza `CorePines Tabs`; no se crea navegación, router, endpoint ni
  estado global nuevo.
- Se preservan rutas, permisos, nombres de campos, payloads, respuestas HTMX,
  feedback, bloqueo de órdenes entregadas, media picker y acciones existentes.
- Quedan fuera las vistas de listado ya migradas, la app móvil y cualquier
  cambio en el core salvo el consumo de sus primitives.

## Trabajo

- [x] TR-ORDER-100 — auditar bloques actuales, primitives de tabs y lifecycle
  HTMX del visor.
- [x] TR-ORDER-110 — componer pestañas para Resumen, Operativa, Diagnóstico,
  Piezas, Mano de obra, Presupuesto y cobro, Medios e Historial.
- [x] TR-ORDER-120 — compactar el visor 3D, alinearlo a la derecha en
  Diagnóstico y cargar Three.js al abrir esa sección.
- [x] TR-ORDER-130 — ampliar regresión, README, changelog, manifest e índice.
- [ ] TR-ORDER-140 — smoke autenticado en escritorio y tablet: teclado de tabs,
  cambio de sección, formularios HTMX, modal Medios, visor/fallback WebGL y
  orden entregada.

## Terminado cuando

- La carga inicial muestra un resumen corto y ninguna sección operativa larga
  aparece simultáneamente.
- Cada botón activa un único panel accesible con `aria-selected`, `hidden` y
  navegación Left/Right/Home/End provista por CorePines.
- El visor ocupa una columna lateral compacta, conserva rotación, selección,
  color, incidencias y fallback sin WebGL.
- Los contratos y regresiones pasan y el smoke manual pendiente queda trazado.
