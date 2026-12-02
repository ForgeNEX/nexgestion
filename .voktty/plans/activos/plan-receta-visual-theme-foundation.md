# Plan: receta visual Theme V2 para uso operativo sostenido

Estado: receta clara, pareja oscura y marco de escritorio implementados;
pendiente validación visual autenticada transversal.

## Objetivo

Dar a NEXGestion una apariencia profesional, clara y acogedora para jornadas
largas, sin convertir cada vista en una excepción visual. La fuente de verdad
es `nexo-foundation` y sus tokens Theme V2, no CSS específico de pantallas.

## Alcance y límites

- Incluido: paleta, tipografía, superficies, bordes, sombras, navegación y
  componentes que ya consumen Theme V2.
- Preservado: primitives, rutas, permisos, datos, acciones, HTMX, contratos
  de CoreHero, CoreForm, CoreList, CoreKpiCard y CoreDashboardGrid.
- Excluido: rediseño de markup de módulos, cambios de densidad por pantalla y
  una apariencia oscura improvisada sin tokens, contraste y prueba propios.

## Checkpoints

- [x] **THEMEVIS-010 — receta clara de trabajo:** `nexo-foundation` adopta un
  lienzo azul gris muy claro, tinta azul pizarra, rail azul marino y panel
  contextual blanco,
  acento azul contenido, bordes legibles y sombras cortas. Assistant se carga
  localmente como familia de interfaz para lectura prolongada. Los colores de
  estado permanecen semánticos e intactos. Verificado mediante contratos Theme
  V2, contraste WCAG de controles, runtime de shell y render de geometría. La
  hoja de fuentes locales se versiona por modificación para que el navegador
  no conserve una familia anterior desde caché.
- [ ] **THEMEVIS-020 — contraste autenticado:** revisar Dashboard, listados,
  formulario largo, modal, menú y una vista de módulo en 1600, 1280 y 1024 px.
  Confirmar foco, texto secundario, jerarquía, densidad y ausencia de tarjetas
  fusionadas. La evidencia no debe depender de una captura sin sesión.
- [x] **THEMEVIS-030 — receta oscura:** `nexo-foundation-dark` es la pareja
  explícita de la receta clara. La topbar usa sus metadatos `counterpart` para
  alternar luna/sol, persiste el `theme_slug` del usuario y `CoreThemeRuntime`
  aplica el payload sin recarga completa. No se invierten colores mediante CSS.
  Ajuste 2026-09-23: logo, pin activo y barras de desplazamiento consumen
  contrastes adecuados a sus superficies reales; sigue pendiente el recorrido
  visual autenticado de THEMEVIS-020.
- [x] **THEMEVIS-040 — marco Foundation:** ambas variantes optan por
  `layout.shell=framed-workspace`. El azul del rail envuelve la topbar, el panel
  contextual y el lienzo con radios de 24 px y márgenes de 16 px en escritorio.
  El panel conserva el colapso 280→56 px y el primer pintado existente; móvil,
  alto contraste y otras recetas mantienen su geometría. Verificación
  automatizada de render en Chromium y contratos de Theme V2/shell.
- [x] **THEMEVIS-050 — ajuste de encaje:** la unión panel/lienzo queda recta
  al expandir y el lienzo recupera sus radios izquierdos al colapsar. El scroll
  del lienzo toma pulgar gris sin pista azul; el logo del rail crece y pasa a
  blanco. La franja superior usa el hueco sobre el panel para tres mensajes
  rotativos sin destino, estáticos con movimiento reducido y ocultos donde no
  caben. Chromium comprueba ambos temas, anchos y estados del sidebar.
- [x] **THEMEVIS-060 — apertura y cápsula útil:** el panel crece dentro de su
  shell y el radio del lienzo acompaña la expansión, sin destello cuadrado.
  La cápsula rota consejos de uso y, con código postal empresarial, incorpora
  temperatura e icono con caché y atribución; sin ubicación conserva consejos.
  Prueba focal de primera trama en Chromium y servicio postal con proveedor
  simulado.

## Siguiente paso exacto

Con sesión autenticada, alternar ambos modos en Dashboard, listado, formulario
largo, modal y un módulo a 1600/1280/1024 px; abrir y cerrar el panel lateral
en cada ancho y revisar la unión con topbar, radios, scroll y marco. Comprobar
la rotación del bloque informativo y el clima configurado a 1600 px, móvil a
390 px, alto contraste, overlays y persistencia tras recarga. Ninguna vista
debe recibir CSS local para compensar una decisión de receta global.
