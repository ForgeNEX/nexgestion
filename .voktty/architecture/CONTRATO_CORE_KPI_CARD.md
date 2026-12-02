# CoreKpiCard / tarjetas métricas

Estado: contrato runtime general UIX-700 para los KPI del Dashboard CRM y Gastos, 2026-09-05.

## Objetivo

`CoreKpiCard` nombra la familia de tarjetas de lectura rápida que presentan un
indicador, métrica o mini-resumen dentro de dashboards, paneles operativos o
secciones de detalle. El contrato separa la semántica de una tarjeta métrica de
la cuadrícula que pueda contenerla. Su presentación es deliberadamente simple:
label, valor y una comparación visual opcional, sin tooltip, badge ni progreso
decorativo.

CoreDashboardGrid ya es el contrato estable para flujo, visibilidad,
personalización y persistencia; puede usar selección estándar o geometría
GridStack. No es responsable de decidir qué significa
un KPI, cómo se enlaza, qué tendencia muestra o qué dato calcula. Theme V2 ya
ofrece `component.dashboardGrid.kpi` y `component.card`; el primer runtime
`CoreKpiCard` consume esos tokens sin introducir colores físicos en el
consumidor.

## Frontera con CoreDashboardGrid y Theme V2

- CoreDashboardGrid gobierna `scope`, `layoutVersion`, `data-layout-item`,
  perfil, visibilidad, edición y persistencia. En modo geométrico gobierna
  además tamaño, `factoryGroup` y altura. No calcula métricas ni decide enlaces.
- Theme V2 gobierna superficie, borde, radio, sombra, label, valor y color de
  comparación mediante `component.dashboardGrid`, `component.card` y colores
  semánticos.
- CoreKpiCard debe gobernar la estructura de lectura: label, valor, unidad,
  tono semántico, comparación visual y enlace/fallback.
- El dominio conserva consulta, permisos, filtros aplicados, formato numérico,
  moneda, URL, `hx-*`, textos de negocio, cálculo de tendencia y estados de
  vacío/error.

## API mínima

La primitive recibe estos datos sin importar si vive dentro de un grid CSS,
GridStack o fuera de CoreDashboardGrid:

| Campo | Regla |
| --- | --- |
| `id` | Identidad estable de la métrica dentro de la superficie; no sustituye `data-layout-item`. |
| `label` | Texto corto visible; obligatorio. |
| `value` | Valor ya formateado por el dominio; obligatorio salvo estado vacío/error. |
| `unit` | Sufijo o unidad opcional, por ejemplo `%`, `€`, `clientes`. |
| `tone` | Intención semántica: `neutral`, `info`, `success`, `warning`, `attention`, `danger` o `special`. Se expresa como **acento lateral**, no coloreando la cifra (ver abajo). |
| `trend` | Comparación opcional calculada por el dominio: `direction` (`up`, `down`, `flat`), `tone`, `value`, `label` y hasta ocho puntos numéricos en `series`. Con serie se presenta una mini gráfica; sin serie, una flecha. |
| `href` / `hx` | Navegación autorizada o acción de lectura; conserva fallback HTML. `hx` admite `get`, `target`, `swap` y `pushUrl`. |
| `surface` | Activa la superficie Theme V2 cuando la tarjeta vive fuera de un contenedor que ya aporta borde, fondo y padding. |
| `hint` | Tercera línea opcional bajo el valor, SIN implicar tendencia: «de 7 grupos», «desde el 3 de marzo». No dibuja flecha ni sparkline; para una comparación real está `trend`. |
| `density` | `comfortable` (por defecto) o `compact`. Compacta reduce aire y cuerpo de la cifra sin tocar un solo color; es para rejillas de cuatro tarjetas dentro de un panel. |
| `emphasis` | El valor TOMA el acento en vez de quedarse en `content-primary`. Se pide sólo cuando el número es la señal -«0 activos» en gris y «3 activos» en color dicen cosas distintas de un vistazo-. |

## Como se expresa el tono

El `tone` viaja al DOM como `data-ds-accent`, que resuelve `--ds-accent` en el
propio nodo. Con la receta `recipes.dashboard.kpi = "accented"` el estado se
pinta como **barra lateral de 3 px** en el slot que contiene la tarjeta; el
valor numerico permanece siempre en tinta neutra.

La cifra no se colorea por tono. Cuatro bloques seguidos con numeros de colores
distintos dejan de ser comparables de un vistazo, el contraste de ambar y verde
sobre superficie clara u oscura no esta garantizado, y las maquetas de
referencia (`referencias/notas.html`, `referencias/tareas.html`) reservan el
color para la variacion, no para el valor. Quien necesite senalar una variacion
usa `trend.tone`.

Un tono `neutral` usa el borde sutil en lugar del gris de contenido secundario:
a 3 px resultaria mas pesado que un estado real.

El valor puede ser numérico, porcentaje, importe o texto corto. La primitive no
infiere moneda, signo, color de negocio, destino ni query. Los consumidores
runtime cubren `id`, `label`, `value`, `unit`, `tone`, `trend`, `surface`,
`href` y `hx.get`/`hx.target`/`hx.swap`/`hx.pushUrl`; una tarjeta informativa
puede omitir navegación y comparación.

`hx.pushUrl` (alias `hx.push_url`) emite `hx-push-url` y sólo se aplica cuando
el dominio ya declaró `hx.get`: sin petición HTMX no hay navegación que empujar
al historial y el atributo quedaría inerte. Existe porque un KPI que filtra un
listado debe dejar una URL compartible y compatible con Atrás/Adelante — la
misma garantía `HX-Push-Url` que conservan las vistas Core al filtrar. La
primitive no construye la URL: es el dominio quien decide qué estado merece
entrar en el historial. `description`, `meta` y `progress` no forman parte de
la presentación: las explicaciones extensas pertenecen a la pantalla o informe
que abre la tarjeta.

### La excepción declarada: `emphasis`

La regla de arriba -el tono no colorea la cifra- sigue siendo la norma y el
valor por defecto. `emphasis` es su única excepción y existe por una razón
medida: las 55 tarjetas de Configuración coloreaban su cifra para distinguir
«hay» de «no hay» de un vistazo, y sin esa capacidad la zona habría seguido
manteniendo una tarjeta paralela sólo por eso. Pedirla es explícito, y una
tarjeta que no la pide rinde exactamente igual que antes de que existiera.

## Superficies contrastadas

- Dashboard CRM (`views/dashboard.php`): sus once widgets `kind = kpi` consumen
  una sola definición `CoreKpiCard` dentro de CoreDashboardGrid en modo
  selección, con `layoutProfile = kpi`, `data-ds-widget-kind="kpi"`,
  `data-ds-accent` y enlaces HTMX hacia listas filtradas. Su composición
  recomendada es ocho métricas en 2 / 2 / 4 columnas (móvil / tablet / escritorio);
  `Conversión total` permanece disponible para intercambiarla desde el catálogo,
  pero no integra esa selección inicial. Cuando
  el read model entrega `trend.series`, la primitive dibuja un sparkline Canvas
  de CoreECharts sin ejes, leyenda ni tooltip; si no hay histórico, conserva la
  flecha, delta y contexto. Una métrica sin histórico no inventa tendencia.
- Intranet (`views/intranet.php`): agrupa cuatro KPI editoriales dentro de
  `kpi_resumen` y repite mini-métricas en paneles de gráficos. Usa
  `CoreDashboardGrid`, pero la superficie de tarjeta vive en CSS local
  `intranet-dashboard-card`.
- Mini dashboard de área (`views/partials/core_mini_dashboard.php`): sus cuatro
  slots reemplazables consumen la primitive dentro de CoreDashboardGrid en modo
  `capacity: 4` + `replaceOnly: true`. El partial aporta slot, borde, radio y
  padding; la tarjeta no declara superficie propia (`surface` queda desactivado)
  y la geometría de referencia — label 12 px, valor 30 px, pie 11 px y
  sparkline 80×32 — se ajusta con tokens locales de Theme V2, no con clases de
  la vista. Ver `docs/DASHBOARD_GRIDSTACK_CONTRACT.md`.
- Gastos (`modules/gastos/views/panel.php`): sus tres KPI financieros derivados
  del filtro actual consumen la misma primitive fuera de GridStack y conservan
  cálculo, signo, formato y filtros del módulo.

La repetición demuestra una familia reutilizable: label compacto, valor grande,
tono semántico, contexto de filtro/rango y navegación opcional. Dashboard CRM y
Gastos fijan la API runtime sin romper layout, filtros ni rutas; Intranet
delimita el caso agrupado que permanece fuera de esta adopción.

## Reglas de composición

1. Si la tarjeta vive dentro de CoreDashboardGrid, el `<section>` o widget conserva
   `data-layout-item`, `data-ds-widget-kind` y `data-ds-layout-profile`.
   CoreKpiCard sólo ocupa el contenido interno.
2. Si la tarjeta vive fuera de CoreDashboardGrid, no debe inventar un grid editable ni
   persistencia; sólo compone la tarjeta o grupo de tarjetas.
3. Para una tarjeta navegable se usa `<a>` cuando hay `href` documental; si se
   necesita botón HTMX sin destino documental, el dominio debe justificarlo.
4. El valor usa color de contenido principal. El tono se reserva para la
   comparación visual y no convierte el número en un badge coloreado.
5. Label y valor pueden envolver o reducir su escala dentro de la tarjeta; el
   contenedor usa `min-width: 0`, corte exterior y altura por contenido, nunca
   una región de scroll propia.
6. Un KPI no muestra tooltip, badge, barra de progreso ni texto explicativo
   dentro de la tarjeta. La comparación breve se muestra como texto normal.
7. Los grupos de KPI no sustituyen CoreDashboardGrid. Sólo ordenan tarjetas
   dentro de una región o widget ya declarado.

## Antipatrones

- Crear una tarjeta con clases locales de color, borde, sombra o radio cuando
  ya esté adoptada por CoreKpiCard.
- Usar CoreDashboardGrid para conseguir apariencia de card en una superficie que
  no necesita persistencia ni editor.
- Calcular KPIs dentro de una primitive, inferir permisos o construir SQL desde
  el core.
- Reutilizar `data-layout-item` como identidad de negocio fuera de un dashboard
  persistente.
- Presentar importes, porcentajes o tendencias sin indicar rango/filtro cuando
  el dato dependa del estado actual.
- Reservar una altura fija mayor que el contenido, habilitar `overflow: auto` o
  truncar un label porque la tarjeta no puede crecer.
- Dibujar una subida o bajada sin una comparación calculada por el dominio.

## Verificacion

Para cambios de este contrato y del piloto runtime se verifican referencias,
render, adopción y consistencia de diff:

```bash
composer test:core-kpi:render
composer test:core-kpi:contract
composer test:core-kpi:gastos
composer test:mini-dashboard
rg -n "CONTRATO_CORE_KPI_CARD|CoreKpiCard|KPI, cards|tarjetas métricas" PROMPTS
git diff --check
```

El primer piloto añade la prueba de render, un consumidor real y la regresión
de Theme V2 por contrato; cada nuevo consumidor debe mantener la misma frontera
y ejecutar `graphify update .`.
