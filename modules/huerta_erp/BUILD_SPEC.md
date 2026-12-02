# Grupo Huerta ERP (`huerta_erp`) — BUILD_SPEC (contrato de construcción)

> Lee esto ENTERO antes de tocar nada. Es el contrato común de todos los agentes.
> `/workspace` ES PRODUCCIÓN VIVA (el CRM sirve estos ficheros). El módulo aún no está
> publicado: su manifiesto vive en `manifest.draft.json` (el core ignora la carpeta mientras
> no exista `manifest.json`). **No crees `manifest.json`** — lo publica el coordinador al final.
> **No toques ninguna otra carpeta de /workspace** (en particular `crm_gestion_obras`,
> `recursos_humanos`, `transfers`, `gob_*`): se LEEN como referencia, jamás se modifican.

## 1. Cliente y alcance

Instalaciones y Mantenimientos Huerta SLU (Tarragona). Empresa colaboradora de operadoras:
instala fibra óptica. Sin software previo (Excel + papel). Organigrama del cliente
(`docs/referencias/organigrama_grupo_huerta.png`):

```
                    GRUPO HUERTA ERP
   FIBRA                REFORMAS              ADMINISTRACIÓN
   Teleco / Obremo      Clientes              RRHH
   Técnicos             Obras                 Nóminas
   Producción           Materiales            PRL/EPI
                 ↓ CONTABILIDAD → FACTURACIÓN (core) → COBROS → RENTABILIDAD
```

Fases del documento: (2) Técnicos: trabajadores+horarios+producción+puntos+costes;
(3) Fibra: API Teleco + API Obremo + producción automática; (4) Reformas: obras+partidas+
materiales+costes+margen; (5) Almacén y vehículos: materiales+herramientas+EPI+vehículos+
combustible (fichador con geolocalización = EL DEL CORE); (6) Dashboard gerencial:
rentabilidad por cliente, técnico, actividad, obra y mes (`docs/referencias/objetivo_rentabilidad.png`).
**Facturación NO se desarrolla: la aporta el core** (enlazar a ella, nunca duplicarla).

Necesidades literales de la clienta:
- **Una sola pantalla a las 8:00**: los ~15 técnicos en un mapa, dónde está cada uno, su zona y
  las órdenes de cada uno ese día; después ver casi en tiempo real cómo se cierran.
- Las operadoras asignan las órdenes directamente a cada técnico en su portal
  (`docs/referencias`: el portal "Planificación" muestra por orden: franja
  `09:00 (09:00 - 12:00)` › ID `PP80062623231` › comercializadora `PEPEPHONE`, nombre,
  dirección, CP, teléfono, email, tipo (`Alta Solo Datos`, `Averia`) y estado (`Realizado`)).
  La empresa guarda usuario/contraseña de cada técnico y hoy entra técnico por técnico.
  Han pedido API a Teleco y Obremo; **plan B: volcar el Excel que reciben por correo**.
- Productividad: llega a mes vencido (~10 días) en Excel editable (formato de
  `plantillas/liquidacion_masorange_2026_08.csv`: Periodo, Operadora, Tipo Mov, Contrata, Centro,
  ID Servicio, Descripción Servicio, Cantidad, Extra Fest. Altas, Cant. Total) + la hoja física
  "PRODUCCION ORANGE" por técnico (`plantillas/hoja_produccion_orange.csv`, columnas FECHA, ID,
  ALTA, ALTA 80, MONT, POSTE 20-60, POSTE 80-220, POSTE 400, POSTE MONT, AVERIA POSTE, REP WIFI,
  DECO EQUIPO, AVERIA, POST VENTA, AVERIA GUARDIA SAB, AVERIA GUARDIA DOM). Ideal: cerradas del día
  anterior hasta las 16:00-18:00.
- **App móvil del técnico (vista `tec_mi_jornada`) con DOS funciones principales**:
  (1) registrar producción rellenando SOLO **ID de orden + tipo** (sin cliente, ubicación ni
  tiempo); (2) **traspasarse equipos/material entre compañeros en campo**. Lo demás es secundario.
- Almacén: cada furgoneta es un subalmacén del principal. Cada equipo localizado siempre:
  instalado en cliente, con el técnico que lo sacó, pasado a un compañero, devuelto (p. ej. averiado).
- Reformas: nuevo proyecto con Teleco y Endesa para averías, funciona igual que fibra (órdenes
  asignadas por la operadora) + obras de reforma para clientes.

## 2. Arquitectura del paquete

Un solo módulo externo `huerta_erp`. Dos familias de código conviven:

| Familia | Prefijo vistas | Prefijo tablas | Funciones | Kit UI | Origen |
|---|---|---|---|---|---|
| Técnicos / Fibra / Almacén / Vehículos / Rentabilidad / Mi jornada | `tec_*` | `tec_*` | `tec_*` (`includes/tec_lib.php`) | `includes/tec_ui.php` | nuevo |
| Reformas-obras / Compras / RRHH / Finanzas (fork de `crm_gestion_obras`) | `hue_*` | `hue_*` | `hue_*` (`includes/helpers.php`, `ui.php`, `engine.php`, `export.php`, `hubs.php`, `permissions.php`, `jobs.php`) | `includes/ui.php` | copia renombrada `go_→hue_`, `obras_→hue_`, `crm_gestion_obras→huerta_erp` |
| Nuevas de administración y flujo (`hue_flujo`, `hue_rrhh`, `hue_nominas`, `hue_contabilidad`) | `hue_*` | `hue_*` | `hue_*` en `includes/<area>.php` propio | `includes/ui.php` (fork) | nuevo, portando código de `recursos_humanos` |

`data-module-root="huerta_erp"` en todas las raíces. Guards: `actions/_guard.php` →
`tec_action_bootstrap([permisos],[métodos])` (acciones tec_* y nuevas) y
`actions/_guard_obras.php` → `huerta_erp_action_bootstrap(__FILE__, [permisos], [métodos])`
(acciones del fork). Ambos degradan a modo preview sin core.

Documentación del fork: `docs/OBRAS_BUILD_SPEC.md` y `docs/OBRAS_PATTERNS.md` (inventario de
helpers `hue_*`, esqueletos de vista/acción). Úsalos para pantallas `hue_*`.

## 3. Reglas del core (fallan en silencio si no se cumplen)

1. Ids de vista y claves de permiso: SOLO `[a-z_]` (sin dígitos). Acción: `id` `[a-z_]`.
2. El core resuelve acciones por el **PAR (view, action)**: una acción posteada desde otra vista
   necesita su entrada duplicada en el manifiesto (+ ese permiso en el guard de la acción).
3. La acción **devuelve un array** `['ok'=>true,'message'=>…]` / `['ok'=>false,'error'=>…]` y **no hace
   echo**. Excepción: exportaciones/descargas que emiten su cuerpo → `hue_export_emit(...)` y
   luego `exit;`. Los fetch JS a acciones llevan `&ajax=1` (`tecPost`/`tecGet` lo añaden).
4. `$pdo` en acciones: `$pdo = ($pdo ?? null) instanceof PDO ? $pdo : ($GLOBALS['pdo'] ?? null);`
   justo tras el guard (el core incluye la acción dentro de una función).
5. PDO: **un placeholder con nombre por aparición** (`:q1`, `:q2`…; MySQL nativo rechaza `:q`
   repetido) o posicionales `?`. Nada de `NOW()`, `DATE_SUB`, `strftime`, `IFNULL` exóticos:
   fechas calculadas en PHP (`tec_now()`, `tec_today()`), SQL portable SQLite/MySQL. Nada de
   `INSERT OR IGNORE`/`ON CONFLICT` sin rama MySQL. Cuidado con `GROUP BY` estricto (ONLY_FULL_GROUP_BY):
   toda columna no agregada del SELECT debe ir en el GROUP BY.
6. Navegación: todo `<a>`/`<form>` a `router.php` lleva `hx-get`/`hx-post` + `hx-target="#main-content"`
   `hx-swap="innerHTML"` (`tec_nav_attrs($url)` lo hace) o `hx-boost="false"` explícito
   (descargas `target="_blank"`, forms gobernados por JS). Nunca `window.location` a router.php
   (usa `tecGo(url)` / `tecReload()` o los equivalentes del fork `hueGo…`).
7. JS inline en `<script data-fragment-script="huerta-<vista>">`, idempotente (guards por nodo
   `dataset.init`), listeners delegados en `document`. Alpine: nada de `x-data="fn()"` con `fn`
   definida más abajo en el mismo fragmento (el shell ejecuta los scripts DESPUÉS de montar Alpine);
   preferir JS vanilla.
8. Nada de `confirm()`/`alert()` nativos: `tecConfirm(msg,{tone})` (promesa) o `data-tec-confirm`;
   en vistas del fork `hueConfirm`.
9. Modales/overlays propios: se ocultan con `hidden`; el kit ya fuerza
   `[data-module-root="huerta_erp"] [hidden]{display:none!important}`.
10. **Piel con primitivas del core** (paquete nuevo = techo cero en el auditor de UI): botones
    `tec_btn()`/`ui_button_classes()`, campos `tec_field()`/`ui_field_classes()` (+`tec_label()`,
    `tec_help()`), insignias `tec_badge($label,$tone)`, pestañas `ui_selectable_classes('segment')` +
    `ui_selected_attribute()`. NO escribas a mano `bg-blue-500`, `border rounded px-3` en controles.
    Clases propias `.tec-*` solo para maquetación de superficies (tarjetas, mapa, tablero).
11. Mapas: `await window.CRMAssetLoader.load('geo')` y luego `window.L` / `window.CoreGeoMap`.
    Calendario: `await window.CRMAssetLoader.load('fullCalendar')` → `window.FullCalendar`.
    Gráficas: `<div data-crm-chart="echarts" data-chart-config='{"chart":{"type":"bar"},"series":[…],"xaxis":{"categories":[…]}}'>`
    (o `await CRMAssetLoader.load('echarts')` + `window.echarts`). Sin CDNs propios.
12. Subidas: `tec_guardar_subida($_FILES['x'], '<area>', [mimes])` → guarda en
    `app_module_upload_dir('huerta_erp', area)`; se sirven por una acción GET que valida con
    `tec_ruta_subida()`. Nunca dentro de la carpeta del módulo.
13. Avisos al equipo: `core_notify($userId, $msg, 'info'|'warning', $href, ['module'=>'huerta_erp',…])`
    solo si `function_exists('core_notify')`.
14. `php -l` tras CADA edición (producción viva). Exportes Excel = XLSX real vía
    `hue_export_emit('xlsx', …)` de `includes/export.php` (nunca HTML disfrazado de .xls).

## 4. Fichador (core) — solo lectura

El fichaje lo hace el **fichador del core** (vista `fichador_panel`, tablas `time_clock_*`,
enlace por `user_id`). `includes/tec_fichador.php`:
`tec_fichador_activo`, `tec_fichador_estado_hoy($pdo,[user_ids])` (trabajando/pausa/fuera + hora
entrada + lat/lng del último fichaje, columnas geo autodetectadas), `tec_fichador_resumen` (minutos
trabajados/extra por día desde `time_clock_daily_summary`), `tec_fichador_minutos_desde_entradas`,
`tec_fichador_ausencias`, `tec_fichador_volcar_posiciones`, `tec_fichador_url`. **Prohibido escribir
en `time_clock_*`** y prohibido reimplementar fichajes. En el fork, la vista `hue_fichajes` y la
tabla `hue_fichajes` quedan fuera: partes/costes de mano de obra deben leer horas del fichador
del core cuando el trabajador tenga `user_id`.

## 5. Modelo de datos (ver `tools/gen_sql.py`; SQL generado en `db/install.*.sql`)

`db/install.*.sql` se GENERA: `python3 /workspace/huerta_erp/tools/gen_sql.py`. Tablas `tec_*`
definidas en el generador (propiedad del coordinador); tablas del fork en
`db/parts/obras.install.*.sql`. **Si necesitas tablas/columnas nuevas**, crea TU fichero
`db/parts/<tu_area>.install.sqlite.sql` + `.mysql.sql` + `db/parts/<tu_area>.uninstall.{sqlite,mysql}.sql`
(CREATE TABLE IF NOT EXISTS; para añadir columnas a tablas existentes pide al coordinador en tu
informe final — NO uses ALTER en install) y regenera. Paridad estricta entre drivers.

Tablas `tec_*` clave:
- `tec_operadoras` (Teleco, Obremo, Endesa; `linea` fibra|reformas|ambas; `conector`
  manual|excel|api_rest|webhook; config API cifrada), `tec_comercializadoras` (Pepephone,
  Yoigo, Marblanca…; `prefijos` del ID de orden para autodetección).
- `tec_tecnicos` (ficha operativa: `user_id` CRM ↔ fichador, `trabajador_id` ↔ `hue_trabajadores`,
  zona, vehículo, `linea`, gremios, coste mensual/hora, modalidad pago, última posición),
  `tec_credenciales` (usuario + contraseña cifrada AES-GCM por técnico×operadora).
- `tec_actividades` (baremo: código MOI…, descripción, grupo, `columna_hoja` de la hoja física,
  puntos, precio_cents operadora, precio_festivo, pago_tecnico), `tec_mapeo_tipos` (texto tipo de
  la operadora → actividad).
- `tec_ordenes` (orden de operadora; `linea` fibra|reformas; técnico, comercializadora, tipo,
  fecha, franja, cliente final, dirección, lat/lng, zona, estado, cierre, SLA/cita/gremio/cobertura/
  presupuesto/conformidad/firma/totales para reformas; `UNIQUE(operadora_id, codigo_externo)`),
  `tec_orden_visitas`, `tec_orden_partidas`, `tec_orden_adjuntos`.
- `tec_produccion` (técnico, fecha, ID orden, actividad, cantidad, festivo, snapshot puntos/importe/
  pago, origen app|manual|api|excel|webhook|orden, estado pendiente|validado|rechazado).
- `tec_importaciones`, `tec_liquidacion_lineas` (Excel mensual de la operadora).
- `tec_turnos` (cuadrante y guardias), `tec_posiciones` (pings GPS de la app + fichajes).
- `tec_almacenes` (principal + una furgoneta por vehículo), `tec_articulos` (equipo|material|
  herramienta|epi; serializado; propiedad empresa|operadora), `tec_stock`, `tec_equipos` (nº serie,
  estado en_almacen|en_furgoneta|transito|instalado|averiado|devuelto_operadora|baja, almacén,
  técnico, orden), `tec_movimientos` (todo movimiento; traspasos entre técnicos con estado
  pendiente→confirmado|rechazado), `tec_asignaciones` (herramientas/EPI entregados con caducidad).
- `tec_vehiculos`, `tec_vehiculo_bloqueos` (taller/ITV… con control de solapes, patrón `transfers`),
  `tec_vehiculo_asignaciones` (furgoneta↔técnico por rango, patrón reservas de `transfers`),
  `tec_vehiculo_jornadas` (parte diario km inicio/fin ligado a la jornada fichada),
  `tec_combustible`, `tec_gastos`.
- `tec_zonas` (CPs con comodín `432*`), `tec_sync_log`, `tec_geocache`, `tec_log`, `tec_ajustes`.

Helpers ya hechos en `includes/tec_lib.php` (úsalos, no los reescribas): vocabularios
(`tec_estados_orden`, `tec_prioridades`, `tec_gremios`, `tec_turno_tipos`, `tec_equipo_estados`,
`tec_movimiento_tipos`, `tec_bloqueo_motivos`, …), fechas/dinero (`tec_now`, `tec_today`,
`tec_date`, `tec_time`, `tec_periodo`, `tec_periodo_rango`, `tec_money`, `tec_cents`, `tec_num`),
ajustes (`tec_ajuste`, `tec_ajuste_set`, `tec_token`), cifrado (`tec_encrypt/decrypt`), permisos
(`tec_puede('vista.permiso')`, `tec_user_id`), catálogos (`tec_tecnicos`, `tec_tecnico`,
`tec_tecnico_actual`, `tec_tecnico_contexto`, `tec_operadoras`, `tec_comercializadoras`,
`tec_comercializadora_detectar`, `tec_zonas`, `tec_zona_por_cp`, `tec_actividades`,
`tec_actividad_por_codigo`, `tec_actividad_por_texto`), negocio (`tec_produccion_insertar`,
`tec_orden_upsert` (idempotente; autodetecta comercializadora, zona y actividad; al cerrar genera
producción), `tec_orden_generar_produccion`, `tec_orden_sla`, `tec_orden_recalcular`,
`tec_posicion_registrar`, `tec_log`), ficheros (`tec_guardar_subida`, `tec_ruta_subida`,
`tec_guardar_dataurl`), `tec_schema_ready`. `includes/tec_import.php`: lector XLSX/CSV
(`tec_tabla_leer`, `tec_tabla_con_cabecera`, `tec_tabla_indices`, `tec_celda`, `tec_norm`).
Si necesitas helpers de dominio nuevos, créalos en TU fichero `includes/tec_<area>.php` (o
`includes/<area>.php` para hue_*), no en `tec_lib.php`. Si detectas un bug en `tec_lib.php`,
repórtalo en tu informe (puedes aplicar un arreglo mínimo con `php -l`).

## 6. UI de vistas `tec_*`

```php
<?php
require_once __DIR__ . '/../includes/tec_ui.php';   // arrastra tec_lib.php
$pdo = ($pdo ?? null) instanceof PDO ? $pdo : $GLOBALS['pdo'];
if (tec_guard_schema($pdo)) { return; }
tec_shell_open('tec_xxx', 'Título', 'Descripción', $accionesHtml, $module_action_result ?? null);
// … contenido: .tec-card, .tec-kpis/.tec-kpi, table.tec-table dentro de .tec-table-wrap, modales .tec-modal …
tec_shell_close();
```
Formularios que guardan sin recargar la vista: `<form data-tec-ajax hx-boost="false" method="post"
action="<?= s(tec_action_url('tec_xxx','accion')) ?>">` → al OK toast + `tecReload()` (o
`data-tec-after="none"|"keep"`). Modales: `<div class="tec-modal" id="m-x" hidden><div class="tec-modal__dialog">…`
+ botón `data-tec-open="m-x"`, cierre `data-tec-close`. Confirmación: `data-tec-confirm="¿…?"`.
La barra de secciones de `tec_shell_open` enlaza todas las vistas tec_*.

Estilo del cliente: tarjeta de orden como el portal (`.tec-orden` con `--tec-orden-color` = color de
la comercializadora, línea `09:00 (09:00 - 12:00) › PP800… › PEPEPHONE`, clase `.tec-brand`). Todo
responsive (el móvil es crítico en `tec_mi_jornada`), español de España, fechas dd/mm/aaaa, € con coma.

## 7. Manifiesto

Base generada por `tools/gen_manifest2.py` (vistas/acciones de técnicos + fork + nuevas). **No
edites `manifest.draft.json` a mano.** Para declarar vistas/acciones/mounts NUEVOS (o pares
duplicados vista-acción), crea `manifest.parts/<tu_area>.json` con
`{"views":[…],"actions":[…],"mounts":[…]}` (solo altas) y ejecuta
`python3 /workspace/huerta_erp/tools/gen_manifest2.py` (valida ids, permisos y pares). Para ELIMINAR
entradas del fork, edita la lista `EXCL` (vistas) o añade un filtro en `gen_manifest2.py` SOLO si
eres el agente del fork. Cada acción declarada debe existir como `actions/<id>.php`.

## 8. Harness de pruebas (obligatorio)

Fakeroot SQLite con core simulado, fichador simulado (`time_clock_*` con latitude/longitude) y
datos demo (15 técnicos en Tarragona, ~1400 órdenes, producción, equipos, vehículos, obras del fork):

```sh
H=/tmp/claude-1000/-workspace/9671f045-9db6-450e-83a9-3b682cb0c003/scratchpad/fakeroot
R=$($H/newroot.sh <tu_nombre>)          # copia aislada con su propia test.db (re-ejecútalo tras cambios de SQL)
cd $R && ./sync.sh                      # re-copia el módulo tras editar (la BD se conserva)
php check.php [vista ...]               # renderiza vistas y detecta warnings/fatales
php run.php 'view=tec_x&action=y&ajax=1' '{"campo":"valor"}' [fichero_subida [campo]]   # ejecuta acción
TEC_DB=$R/test.db php -S 127.0.0.1:<puerto> server.php   # navegador; o ./shot.sh 'view=tec_x' out.png 1600 1000 <puerto>
```
Puertos: usa 8130 + tu número de agente. `server.php` sirve Tailwind CDN + htmx + stubs de
`CRMAssetLoader` (Leaflet/FullCalendar/ECharts reales desde jsdelivr). Chromium headless:
`chromium --headless=new --no-sandbox …` (ver shot.sh). Para consola JS usa Playwright global
(`/usr/lib/node_modules/playwright`) si lo necesitas. Verifica: 0 warnings en `check.php` de tus
vistas, todas tus acciones con payload válido y con payload vacío (sin fatales, error controlado),
captura de pantalla revisada visualmente (desktop y, para mi jornada, 390×844).

## 9. Entrega de cada agente

Al terminar: `php -l` de todo lo tuyo, `check.php` limpio, y un informe breve: ficheros creados,
acciones, decisiones, pendientes, y peticiones al coordinador (columnas nuevas, cambios en
tec_lib.php). No escribas README/CHANGELOG (los hace el coordinador).
