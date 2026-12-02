# CoreToolbar / toolbars fuera de tabla

Estado: contrato de frontera en observacion, UIX-600, 2026-08-16.

## Objetivo

`CoreToolbar` nombra la familia de barras de control que operan sobre una
superficie sin ser la cabecera de identidad ni la tabla CoreList. Este contrato
existe para evitar dos errores: subir filtros al hero o extraer una primitive
runtime especulativa antes de demostrar consumidores no tabulares equivalentes.

La unica toolbar estable hoy es la de CoreList: `core_list_complete.php`
compone `core_table_toolbar.php` con buscador persistente, utilidades de
dominio, filtros, orden, columnas y restablecer. Fuera de una tabla, las barras
siguen siendo de dominio hasta que dos superficies reales compartan la misma
responsabilidad, regiones y lifecycle.

## Frontera con contratos existentes

- CoreHero presenta identidad, descripcion, navegacion contextual de superficie,
  utilidades globales y accion primaria. No aloja busqueda, filtros, orden,
  paginacion ni controles de panel.
- CoreList gobierna listas/tablas: buscador, filtros declarativos, orden,
  columnas, reset, datos, footer, URL y remount HTMX. Una tabla nueva debe usar
  CoreList v2, no una toolbar externa.
- CoreToolbar fuera de tabla queda reservado para controles que transforman un
  panel o coleccion no tabular ya visible: ventana temporal, modo de vista,
  filtro de proveedor, leyenda accionable, compactar/restablecer layout o
  utilidades de edicion del panel.
- CorePines, CoreSelect, CoreDatepicker, FullCalendar y otros adaptadores
  conservan su valor, foco, portal, teclado y lifecycle. La toolbar no crea
  widgets alternativos.
- El dominio conserva rutas, permisos, endpoints, parametros GET/POST, payload,
  textos de negocio, HTMX targets, fallback HTML y consultas.

## Regiones candidatas

Cuando se autorice una primitive futura, su API minima debe separar estas
regiones. Mientras tanto son una guia documental para revisar nuevas barras:

| Region | Contenido | Dueño |
| --- | --- | --- |
| `context` | etiqueta corta del panel, rango activo o resumen de alcance | dominio |
| `primary-controls` | busqueda/filtro/mutador principal del panel no tabular | dominio + primitive del control |
| `secondary-controls` | filtros adicionales, cambio de modo, fechas o vista | dominio + CoreSelect/CoreDatepicker cuando aplique |
| `utilities` | exportar, sincronizar, compactar, resetear layout o refrescar | dominio autorizado |
| `primary-action` | crear entidad o abrir configuracion principal de esa superficie | dominio autorizado |
| `feedback` | estado de carga/error propio del panel | contrato de estados cuando exista |

La separacion es semantica. No autoriza copiar clases visuales ni crear un
partial nuevo sin adopcion real.

## Consumidores contrastados

- CoreList v2: `views/partials/core_list_complete.php` y
  `views/partials/core_table_toolbar.php` son la referencia estable para listas.
  Sus regiones son `leading` y `actions`, con `data-core-list-toolbar` y
  lifecycle de `assets/js/core-list.js`.
- DashboardGrid: `views/partials/core_dashboard_grid_editor.php`,
  `views/dashboard.php` y `views/notas.php` usan un editor portalizado con
  breakpoint, reset y guardado. Es una utilidad de layout, no una busqueda ni
  filtro de datos; puede vivir en el slot de acciones del hero o como control
  local del dashboard hasta que exista una toolbar de dashboard.
- Hospitality dashboard: `modules/hospitality_ops/views/dashboard.php` contiene
  una agenda operativa con navegacion de 14 dias, `Hoy` y `Alojamiento` dentro
  del header del panel `data-hospitality-room-calendar`. Sus enlaces conservan
  `href`, `hx-get`, `hx-target`, `hx-swap` y `hx-push-url`; no son columnas,
  filtros CoreList ni acciones globales del modulo.
- Calendarios FullCalendar: `views/calendario_fullcalendar.php` y
  `modules/hospitality_ops/views/calendario.php` mezclan acciones de hero,
  filtros de fecha y toolbar propia del proveedor. La toolbar de FullCalendar
  pertenece al adaptador `component.calendar`; no se reemplaza por CoreToolbar
  sin un contrato especifico de calendario.

Estos consumidores demuestran la necesidad de una frontera, pero no una API
comun cerrada. Las responsabilidades no son equivalentes todavia.

## Regla de decision

Usar este orden:

1. Si la superficie es una tabla/lista, usar CoreList v2 y su toolbar.
2. Si el control identifica la pagina o navega entre secciones hermanas, usar
   CoreHero o subnavegacion bajo el hero.
3. Si el control pertenece a un calendario/proveedor, usar el adaptador
   existente y sus tokens.
4. Si el control transforma un panel no tabular y aparece igual en dos
   consumidores reales, documentar ambos y proponer una API minima.
5. Crear partial/runtime solo con adopcion real y prueba focal; nunca como
   limpieza visual aislada.

## Antipatrones

- Incluir `core_table_toolbar.php` en una superficie que no sea lista/tabla para
  obtener clases o espaciado.
- Mover filtros de datos al hero porque hay espacio en `$moduleHeroActionsHtml`.
- Reimplementar buscador, filtros, datepickers, selects o popovers cuando ya
  existen CoreList, CoreSelect, CoreDatepicker o CorePines.
- Cambiar `HX-Target`, `HX-Push-Url`, parametros, permisos o fallback HTML para
  que una barra encaje visualmente.
- Crear una guarda global que busque la palabra `toolbar`; hay proveedores,
  dashboards y legacy legitimos.

## Verificacion

UIX-600 es documental. Para cambios de este contrato basta con verificar
referencias y consistencia de diff:

```bash
rg -n "CONTRATO_CORE_TOOLBAR|CoreToolbar|Toolbar y filtros|toolbar fuera de tabla" PROMPTS
git diff --check
```

Una futura implementacion runtime debera añadir prueba focal del partial o
runtime, dos consumidores declarados y `graphify update .`.
