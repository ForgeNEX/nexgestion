# Bitácora · crm_gestion_obras

## Continuación 2026-09-24 — pedidos de compra UIX/CorePines

`views/pedidos.php` adopta CorePines Modal, CoreButton y Theme V2; filtra
alta, borrado, PDF y exportación por sus guards efectivos. El número se
serializa con `JSON_HEX_*`, la búsqueda elimina un padding inline que competía
con el control oficial, y los errores del formulario usan estados semánticos.
Se conservan el ciclo de pedido, acciones, filtros, enlaces, alta seguida de
detalle y los contratos HTMX.

`pedidos_uix_render_contract_test.php` cubre datos hostiles, estados/permisos,
modal, render parcial y manifest. PHP lint, auditor UIX, UI field, render del
detalle, CorePines contract/runtime y guard JS/Alpine pasan. La vista baja 25 →
0; módulo 363 → 338 sin rebaseline. `graphify update .` deja 159631 nodos,
181160 aristas y 14319 comunidades; no genera `graph.html` por superar el
límite de 5000. Smoke visual autenticado pendiente.

`ped_save` requiere `editar` también para alta pese al permiso `crear` declarado;
se conserva el guard actual. Siguiente paso exacto: inspeccionar
`views/fichajes.php` (23 hallazgos), sus acciones, guards y contratos HTMX.
Excluir `modules_lab/` y `docker/`.

## Continuación 2026-09-24 — partes diarios UIX/CorePines

`views/partes.php` migra su formulario a CorePines Modal, las acciones a
CoreButton y las superficies a Theme V2. La vista filtra alta/sync/validación/
edición por `editar`, borrado por `eliminar` y exportación por `exportar`; los
guards, filtros, rutas, validación, coste/fichaje y sync idempotente permanecen
iguales. El handler inline recibe únicamente los campos de edición y el JSON
escapa caracteres HTML.

El contrato SQLite cubre HTML hostil, estados, permisos independientes,
modal, filtros/parcial y manifest. PHP lint, auditoría UIX, UI field, CorePines
contract/runtime y guard JS/Alpine pasan. La vista baja 26 → 0; el paquete 389
→ 363 sin rebaseline. `graphify update .` deja 159619 nodos, 181149 aristas y
14273 comunidades; no se regenera `graph.html` por superar el límite de 5000.
Smoke visual autenticado pendiente.

Discrepancia preservada: `parte_save` requiere permiso `editar` al crear pese a
que la vista declara `crear`; no se cambian guards ni manifest.

Siguiente paso exacto: inspeccionar `views/pedidos.php` (25 hallazgos), sus
acciones/permisos y contratos HTMX. Excluir `modules_lab/` y `docker/`.

## Continuación 2026-09-24 — catálogo de precios UIX/CorePines

`views/catalogo.php` adopta CoreButton/Theme V2 y los tres overlays CorePines.
Cada estado Alpine necesario sobrevive dentro de la raíz portalizada; los
controles de partida/categoría, borrar, importar y exportar reflejan los guards
reales. Los códigos/etiquetas se serializan con `JSON_HEX_*` y se escapan al
componer confirmaciones. Se conservan colores de categorías como dato, fuente
prioridad 2 del motor, filtros, acciones, importación idempotente y HTMX.

Render SQLite focal cubre partidas/categorías, modales accesibles, dato hostil,
permisos y filtros/parcial. PHP lint, UI field contract, CorePines
contract/runtime y guarda JS/Alpine pasan.
Vista 26 → 0; módulo 415 → 389 sin rebaseline. `graphify update .` deja 159588
nodos, 181100 aristas y 14256 comunidades; no se genera `graph.html` por el
límite de 5000. Smoke visual autenticado pendiente.

Discrepancia documentada sin cambio de permiso/ruta: `cat_save` permite alta y
edición con `obras_catalogo.editar`, aunque la vista declare `crear`; el botón
de nueva partida sigue el guard efectivo.

Siguiente paso exacto: inspeccionar `views/partes.php` (26 hallazgos), actions y
contrato HTMX. Excluir `modules_lab/` y `docker/`.

## Continuación 2026-09-24 — trabajadores UIX/CorePines

`views/trabajadores.php` adopta CorePines Modal, CoreButton y Theme V2. La UI
respeta `editar` para alta/edición, `eliminar` para borrado, `exportar` para
exportar y `bulk` para selección/estado múltiple; se preservan los guards,
campos, rutas y acciones. La edición serializa solo los campos consumidos por
el formulario con `JSON_HEX_*`; el nombre de borrado se serializa y escapa para
la confirmación.

El test SQLite cubre dato con apóstrofe/markup, diálogo accesible, permisos
read-only/parciales, filtros HTMX, contratos de acción y manifest. PHP lint,
UI field contract, CorePines contract/runtime y guarda JS/Alpine pasan. Vista
27 → 0; módulo 442 → 415 sin rebaseline. Smoke visual autenticado pendiente.

Discrepancia registrada sin alterar contrato: `trab_save` inserta y actualiza
bajo `obras_trabajadores.editar`, aunque la vista declara `crear`; por eso
«Nuevo trabajador» requiere el permiso efectivo de edición.

Siguiente paso exacto: seleccionar la siguiente vista con más hallazgos UIX,
leer acciones y contratos antes de editar. Excluir `modules_lab/` y `docker/`.

## Continuación 2026-09-24 — facturación UIX/CoreButton

`views/facturas.php` adopta Theme V2 y CoreButton en superficie, tabla, estado
pagado y acciones; PDF, cobro/pago, edición, rectificación y borrado tienen
nombres accesibles y visibilidad ligada a los guards efectivos. Número de
factura viaja como literal JSON (`JSON_HEX_*`) y se escapa antes de insertarlo
en confirmaciones. Se conservan filtros, pagos/costes, rectificativas, rutas,
acciones, HTMX y cálculos.

El render SQLite cubre ambas direcciones, estados abiertos/cerrados,
rectificativa, dato hostil, sólo lectura, permiso parcial, parcial HTMX y
manifest. PHP lint, UI field contract, CorePines contract/runtime y guard
JS/Alpine pasan. Vista 27 → 0; módulo 469 → 442 sin rebaseline.
`graphify update .` deja 159573 nodos, 181082 aristas y 14287 comunidades; no
se genera `graph.html` por superar el límite de 5000. Smoke visual autenticado
pendiente.

Discrepancia de permiso documentada, sin tocar contrato: `fac_save` está
declarada para `obras_facturas` y `obras_factura_form`, pero exige `editar`
también para alta pese al permiso `crear` de la vista; «Nueva factura» refleja
por ahora el guard real. Decidir por separado si se separa create/save.

Siguiente paso exacto: inspeccionar `views/trabajadores.php` (27 hallazgos),
acciones/permisos y contratos de navegación. Excluir `modules_lab/` y `docker/`.

## Continuación 2026-09-24 — clientes UIX/CorePines

`views/clientes.php` adopta CoreButton, Theme V2 y CorePines Modal; el panel de
filtros conserva sus checkboxes Alpine/nativos y añade `aria-expanded`,
`aria-pressed`, relación por `aria-controls` y cierre por Escape. Los nombres
van como literales `JSON_HEX_*` a editar, borrar y reactivar. La vista oculta
edición, borrado, exportación y reactivación según el permiso exacto de cada
guard; el backend no cambia.

El render contractual SQLite cubre cliente activo/inactivo, obra, filtros,
acciones especiales, modal, sólo lectura, permiso parcial, navegación HTMX y
manifest. Pasan PHP lint, UI field contract, CorePines contract/runtime y guard
JS/Alpine. Vista 28 → 0; módulo 497 → 469, sin rebaseline. `graphify update .`
reconstruye el índice (159568 nodos, 181078 aristas, 14301 comunidades); no
genera `graph.html` por superar el límite de 5000 nodos. El validador global
de manifests sigue fallando por baseline ausente. Smoke visual autenticado
pendiente.

Discrepancia abierta sin cambio de ruta: `cliente_save` inserta y actualiza,
pero su guard y manifest exigen `obras_clientes.editar`; la vista también
declara `crear`. Para separar permisos haría falta cambiar el contrato de
acción, fuera de este lote.

Siguiente paso exacto: inspeccionar `views/facturas.php` (27 hallazgos), sus
acciones y permisos; conservar rutas, cálculos y semántica HTMX. Excluir
`modules_lab/` y `docker/`.

## Continuación 2026-09-24 — facturas de proveedor UIX/CorePines

`views/facturas_proveedor.php` adopta CorePines Modal (foco inicial, Escape y
cierre oficial), CoreButton, Theme V2 y errores accesibles. La vista refleja
los permisos declarados al mostrar alta, edición/pago, borrado y exportación;
los guards del servidor siguen siendo la autoridad. Los números de factura se
publican como literales JSON `JSON_HEX_*` en sus handlers. No cambian las
acciones financieras: `facp_estado` sigue fijando el pago y registrando
tesorería/coste sin duplicar el coste de un pedido recibido.

La prueba contractual SQLite cubre factura ligada, pagada, modal, handlers,
permisos (incluido sólo lectura) y rutas. Pasan también UI field contract, CorePines contract/runtime,
guard JS/Alpine y PHP lint. La vista baja 30 → 0 y el paquete 527 → 497, sin
rebaseline. El validador global de manifests falla por la ausencia de baseline
de `crm_gestion_obras`; no se regenera. Smoke visual autenticado pendiente.

Siguiente paso exacto: inspeccionar `views/clientes.php` (28 hallazgos), sus
acciones/permisos y contratos de navegación; preservar estados de dominio y
semántica HTMX. Excluir `modules_lab/` y `docker/`.

## Continuación 2026-09-24 — proveedores UIX/CorePines

`views/proveedores.php` reemplaza los cuatro KPI manuales por CoreKpiCard, las
estrellas de puntualidad/calidad por CorePines Rating y el overlay alta/edición
por un modal CorePines con foco inicial, Escape y cierres oficiales. Tabla,
estados, búsqueda, bulk y errores adoptan CoreButton/Theme V2; se preservan
filtros, escalas 0–5, formulario, campos, acciones `prov_*` y transporte HTMX.

Hallazgo de seguridad confirmado durante la inspección: el nombre para
`goProvDelete()` se interpolaba en una cadena JavaScript con comillas simples;
ahora se emite como literal JSON con `JSON_HEX_*`, cubierto por un proveedor de
prueba cuyo nombre contiene apóstrofe. El render contractual SQLite, PHP lint,
UI field, CoreKpiCard, contrato de la ficha de proveedor, CorePines runtime,
guard JS/Alpine y auditoría focal pasan. La vista baja 32 → 0 y el módulo
559 → 527, sin rebaseline. Smoke visual autenticado pendiente.

Siguiente paso exacto: inspeccionar `views/facturas_proveedor.php` (30 hallazgos
actuales), sus permisos/acciones, filtros, pagos y factura ligada; separar
estados financieros/datos de negocio de la piel antes de editar. Excluir
`modules_lab/` y `docker/`.

## Continuación 2026-09-24 — helper UI compartido/CoreKpiCard

`includes/ui.php` delega `go_kpis()` en el partial oficial CoreKpiCard para sus
22 llamadores, manteniendo etiquetas, valores/hints, fallback `href`, HTMX,
target/swap y URL push condicional. Los argumentos legacy `color` e `icon` se
siguen aceptando para evitar romper vistas, pero ya no alteran la piel. La
paleta `go_color_classes()` se conserva para colores que son datos de dominio.

Tabs y páginas seleccionadas, filtros removibles, paneles, errores y marcadores
de requerido adoptan primitives/tokens core. `goConfirm()` ahora construye un
CorePines Modal desde DOM, permite únicamente `<strong>` como formato de mensaje
y deja título/label y cualquier otro contenido como texto. `goIcons()` delega
en `CoreIcons.mount()`; el helper ya no duplica `htmx:responseError`.

Pasaron el contrato PHP del helper, JSDOM real con CorePines, CoreKpiCard,
campos, Pipeline, paneles IA, Tesorería y guard JS/Alpine/HTMX. Auditoría:
helper 33 hallazgos de piel retirados; módulo 592 → 559 sin rebaseline. Persiste
una advertencia de drift de migración en el bootstrap SQLite de algunos tests,
no relacionada con el helper.

Siguiente paso exacto: escoger la vista con más hallazgos estrictos restante en
`crm_gestion_obras`, leer sus acciones/callers y separar estados o colores de
dominio de la piel antes de editar. No bajar baselines; excluir `modules_lab/`
y `docker/`.

## Continuación 2026-09-24 — configuración UIX y permiso de gestión

`views/config.php` adopta Theme V2 para la piel de aplicación y `ui_button_classes()`
para guardar. Se respeta el permission boundary existente: los tres formularios
son editables sólo con `obras_config.gestionar`; quien tiene sólo `ver` conserva
valores y pestañas, pero recibe controles deshabilitados y no ve submitters. Se
mantienen acciones, ajustes, nombres/payload, pestañas con URL push y semántica
HTMX. La vista previa del PDF conserva sus colores de documento intencionales.

`tools/config_uix_render_contract_test.php` renderiza las tres pestañas en
SQLite, con y sin gestionar, y verifica campos, preview, navegación, POST,
permisos y excepción visual documental. PHP lint y render pasan; auditoría de
la vista 33 → 0 y del módulo 625 → 592, sin rebaseline. Sigue pendiente el
smoke visual autenticado.

Siguiente paso exacto: inspeccionar callers y colores de dominio en
`includes/ui.php` (33 detecciones) y normalizar sólo piel, preservando tonos
semánticos y paletas de negocio. Excluir `modules_lab/` y `docker/`.

## Continuación 2026-09-24 — calendario de ausencias y permisos UIX

`views/ausencias.php` adopta CoreKpiCard neutral, CoreButton, Theme V2 y
CorePines Modal. Los controles de alta, edición, borrado y exportación sólo se
presentan con el permiso granular correspondiente. Los tipos del calendario
conservan su diferenciación visual con acentos Theme V2 y etiqueta accesible.

Hallazgo contractual corregido: `aus_save` manejaba altas y actualizaciones
bajo un único permiso `editar`, aunque la vista declara `crear` independiente.
Ahora `aus_create` exige `obras_ausencias.crear` e ID cero; `aus_save` exige
`obras_ausencias.editar` e ID existente. Ambos delegan a un único handler de
persistencia. La exportación y el borrado mantienen sus permisos y contratos.

`tools/ausencias_uix_render_contract_test.php` cubre calendario y tabla SQLite,
CoreKpiCard/Modal, tonos, navegación HTMX, payload y roles de permisos; ejecuta
la persistencia compartida para alta y actualización. PHP lint, UI field
contract, runtime/contrato CorePines, guard JS/Alpine y manifest JSON pasan.
Auditoría: vista 33 → 0 y módulo 658 → 625, sin rebaseline. La validación
global de manifests detecta deuda preexistente: `crm_gestion_obras` no tiene
línea base y permanece fuera del trinquete; no se cambia ese baseline. Smoke
visual autenticado pendiente.

Siguiente paso exacto: inspeccionar callers, contrato, acciones y pruebas de
`views/config.php` (33 detecciones, nueva mayor deuda del módulo), preservando
los ajustes y subpestañas funcionales. Excluir `modules_lab/` y `docker/`.

## Continuación 2026-09-24 — ficha de proveedor UIX/CorePines

`views/proveedor_detalle.php` adopta CoreKpiCard para los cuatro agregados,
CorePines Tabs para las cuatro vistas, CorePines Rating con las estrellas
marcadas en el HTML del servidor y CorePines Modal para editar. Superficies,
iconos y cambios de precio expresan Theme V2, manteniendo estados de proveedor,
preferencia, aumentos/disminuciones y pagos con su significado de dominio.

El render SQLite verifica tarifas, historial, pedidos y facturas, importes,
estrellas 0–5, dirección de variaciones, selección y contrato HTMX de pestañas,
campos/modal y permisos/método del manifest. Se preservan `prov_save`, payload,
rutas, permisos y target/swap/push URL. PHP lint, render focal, UI field
contract, Rating/CoreKpiCard/CorePines y guard JS/Alpine pasan; auditoría de
vista 34 → 0 y módulo 692 → 658, sin rebaseline. Smoke visual autenticado
pendiente.

Siguiente paso exacto: inspeccionar callers, contrato, acciones y pruebas de
`views/ausencias.php` (33 detecciones, empatada con `views/config.php`); elegir
la primera vista no configurativa y separar colores de estados PRL de piel
antes de normalizar. Excluir `modules_lab/` y `docker/`.

## Continuación 2026-09-24 — PRL UIX/CorePines

`views/prl.php` cambia los cuatro KPI a CoreKpiCard con tonos semánticos de
vigencia/caducidad, superficies a Theme V2 y acciones a CoreButton; sus dos
formularios pasan a roots CorePines con foco, Escape y cierres canónicos. La
acción Editar deja de aplicar `ui_field_classes('select')` como botón. Se
mantienen etiquetas y significado de estados, cálculo/caducidad, filtros,
campos/fechas, acciones, permisos y respuestas HTMX. `go_badge()` y
`go_countdown_chip()` conservan la severidad de dominio ya semántica.

`tools/prl_uix_render_contract_test.php` verifica en SQLite las formaciones,
EPIs, filtros, KPI, campos, modal DOM, lifecycle, rutas y manifest. Pasan
`ui_field_contract_test`, render de trabajador, runtime CorePines, guard
JS/Alpine, lint y diff-check. Vista 35 → 0; módulo 727 → 692, sin rebaseline.
Smoke visual autenticado pendiente.

Siguiente paso exacto: revisar callers, acciones y tonos de
`views/proveedor_detalle.php` (34 hallazgos vigentes), distinguiendo superficies
de datos de proveedor y visualización de dominio antes de normalizar. Excluir
`modules_lab/` y `docker/`.

## Continuación 2026-09-24 — certificaciones UIX/CorePines

`views/certificaciones.php` compone sus KPI con CoreKpiCard, superficies con
Theme V2, acciones con CoreButton y el formulario con CorePines Modal. La barra
de avance incorpora semántica `progressbar`/ARIA y limita su ancho visual a
0–100 sin alterar el dato ni su etiqueta. Certificaciones `facturada` siguen
sin controles de emitir factura, editar o borrar; el enlace PDF permanece.

El render SQLite prueba ambas ramas, filtros, enlaces/acciones, campos/payload,
factura, PDF, respuesta parcial, límites de progreso y permisos/métodos del
manifest. `ui_field_contract_test`, render pipeline y presupuesto detalle,
runtime CorePines, guard JS/Alpine, lint y diff-check pasan. Vista 35 → 0;
módulo 762 → 727, sin rebaseline. Smoke visual autenticado pendiente.

Siguiente paso exacto: inspeccionar callers, contratos y pruebas de
`views/prl.php` (35 hallazgos, mayor deuda restante), separar las clases de piel
de los estados/datos propios de seguridad laboral y normalizar sólo los
incumplimientos confirmados. No tocar acciones, manifest ni esquema sin nueva
evidencia. Excluir `modules_lab/` y `docker/`.

## Relevo 2026-09-24 — plantillas UIX/Alpine/CorePines

- La lista maestro-detalle usa `ui_selectable_classes('row')` y
  `aria-current`; el contador aplica `ui_badge_classes()`. Los diálogos de
  plantilla y partida pasan a roots CorePines con viewport/dialog accesible y
  estado Alpine local al root que se porta. CorePines gestiona apertura/foco,
  Escape/cierre y el backdrop no descarta formularios.
- Render SQLite más parser DOM cubren ambas selecciones, plantilla sin partidas,
  capítulos, materiales, márgenes, forms, payload HTMX y permisos/métodos. Guard
  JS/Alpine, runtime CorePines, lint y diff-check pasan. Auditoría 39 → 0;
  módulo 801 → 762 sin rebaseline, cambios de acción o manifest.
- Siguiente paso exacto: inspeccionar callers, contratos y pruebas de
  `views/certificaciones.php` (35 hallazgos, empatada con PRL), clasificar
  estados de negocio antes de sustituir paleta física. Excluir `modules_lab/`
  y `docker/`.

## Relevo 2026-09-24 — tarifas/materiales UIX

- `views/tarifas.php` adopta CoreKpiCard, Theme V2, CoreButton/CoreBadge y dos
  modales CorePines con `viewport`/`dialog`, foco inicial, retorno y cierre
  explícito. Variaciones conservan el color semántico (subida >5% danger,
  subida hasta 5% warning, bajada success) y preferido warning.
- Render SQLite cubre ambas pestañas, tarifa, catálogo, variaciones, modales,
  filtros parciales, payload y manifest de permisos/métodos. Pasan `ui_field`
  contract, runtime modal, guard JS/Alpine, lint y diff-check. Vista 50 → 0;
  módulo 851 → 801 sin rebaseline ni cambios funcionales.
- Siguiente paso exacto: inspeccionar contratos y render de `views/plantillas.php`
  (39 hallazgos actuales) y preservar estructura/datos antes de normalizar.
  Excluir `modules_lab/` y `docker/`.

## Relevo 2026-09-24 — ficha 360 de cliente UIX

- `views/cliente_detalle.php` adopta CoreKpiCard para cuatro enlaces y conserva
  `hx-get`, `#main-content`, `innerHTML`, `hx-push-url` y rutas de pestaña.
  Interacciones mantienen tonos mediante `go_badge_tone()`/Theme V2; alerta
  >180 días y cuenta de incidencias usan semántica warning explícita. Progreso
  expone ARIA `progressbar`; copia del código del portal delega en CorePines.
- Test de render SQLite in-memory cubre las cinco pestañas, datos, inactividad
  activa/inactiva, valores/KPI, payload, acciones y manifest. Pasan lint, guards,
  CoreKpiCard/CorePines Copy runtime y diff-check. Auditoría 50 → 0; módulo
  901 → 851, sin rebaseline ni cambios de permisos/rutas/acciones.
- Siguiente paso exacto: inspeccionar callers, contratos y pruebas de
  `views/tarifas.php` (50 detecciones, mayor vista restante), preservar valores
  y color de dominio si corresponden; distinguirlos de piel antes de editar.
  Excluir `modules_lab/` y `docker/`.

## Relevo 2026-09-24 — Tesorería UIX/CorePines

- La vista migra cuatro métricas a CoreKpiCard; sólo el neto a 30 días expresa
  la condición existente (`>= 0`) como success/danger con énfasis. Los importes
  individuales quedan neutrales con signo explícito. Se mantienen los tonos de
  serie ECharts para distinguir realizado de previsto.
- Los dos overlays de movimiento y aval pasan a CorePines Modal; conserva Forms,
  callbacks, POST, campos, permisos y recarga completa. Botones, errores e
  iconos consumen Core UI/Theme V2. `tesoreria_uix_render_contract_test.php`,
  `ui_field_contract_test.php`, render de Pipeline, runtime modal, guard JS/
  Alpine, lint y diff-check pasan. Auditoría 51 → 0; módulo 952 → 901.
- Siguiente paso exacto: inspeccionar callers, contratos y pruebas de
  `views/cliente_detalle.php` (50 detecciones, empate de mayor deuda restante)
  antes de editar; preservar su historial/tabs y separar datos de negocio de piel.
  Excluir `modules_lab/` y `docker/`.

## Relevo 2026-09-24 — ficha de trabajador UIX

- `views/trabajador_detalle.php` adopta CoreKpiCard neutral para horas, coste y
  contacto; Theme V2 para superficies y acentos; CoreButton para borrar EPI/PRL,
  con etiquetas accesibles. Badges de dominio permanecen en `go_badge()`.
- `tools/trabajador_detalle_uix_contract_test.php` renderiza `resumen`,
  `ausencias`, `epis` y `prl` desde SQLite `:memory:` y protege datos, los cuatro
  KPI, manifest, permisos/métodos POST y feedback semántico. Pasa junto al lint
  PHP; auditoría focal 52 → 0, módulo 1004 → 952, sin rebaseline.
- Se mantienen consultas y cálculos, pestañas, rutas, formularios, acciones y
  semántica HTMX. Smoke autenticado/visual pendiente.
- Siguiente paso exacto: revisar callers, contratos UIX y pruebas de
  `modules/crm_gestion_obras/views/tesoreria.php` (51 hallazgos, mayor deuda de
  una vista en la auditoría actual), clasificar colores de dominio y luego
  normalizar sólo los hallazgos justificados. Excluir `modules_lab/` y `docker/`.

## Relevo 2026-09-23 — pipeline UIX

- Hecho: `views/pipeline.php` adopta Theme V2 y botones/campos del core en
  tarjetas, tabla, filtros, avisos y diálogos; el overlay dinámico compone
  primitivas oficiales. Se preservan drag-and-drop, acciones, datos, permisos,
  formularios y HTMX. La paleta elegible por etapa permanece como configuración
  de dominio, no piel general.
- Verificado: render SQLite in-memory con `pipeline_render_contract_test.php`,
  PHP lint, diff-check; auditoría focal 57 → 15 y módulo 1046 → 1004, sin
  rebaseline. Smoke autenticado/visual pendiente.
- Siguiente paso exacto: abordar el mayor ranking global restante, que ahora es
  `captacion_vehiculos` (1040); leer su contrato y callers y clasificar primero
  `views/config.php` (347 hallazgos) por ser la superficie de configuración
  dinámica. No editar hasta definir las variantes/campos y los bindings que
  deben preservarse. Excluir `modules_lab/` y `docker/`.

## Relevo 2026-09-23 — asistente de presupuesto UIX

- Hecho: `views/presupuesto_form.php` adopta botones oficiales, tokens Theme
  V2 y roles semánticos; los tonos dinámicos de fuente ya no emiten clases de
  paleta desde Alpine.
- Se preservan navegación de cinco pasos, estado Alpine, nombres de campos,
  `pre_save`, plantilla/memoria, permisos y el swap HTMX.
- Verificado: contratos estático y render SQLite in-memory, PHP lint,
  auditoría estricta focal 58 → 0 y módulo 1104 → 1046; baseline intacta.
  Render genérico bloqueado en bootstrap (`no such table: groups`); smoke
  autenticado pendiente.
- Siguiente paso exacto: revisar README, contrato UIX y callers de
  `recursos_humanos`; clasificar sus 293 hallazgos en
  `views/empleado_detalle.php` antes de editar. Excluir `modules_lab/` y
  `docker/`.

## Relevo 2026-09-23 — paneles IA y analítica

- Hecho: `views/ia_paneles.php` consume Theme V2 en KPIs, riesgos, mercado,
  sentimiento y comparador; los badges/progresos y acciones usan contratos
  oficiales. Rutas, acciones, filtros, partials y swaps quedan intactos.
- Verificado: contratos estático y render in-memory (cuatro pestañas y
  comparador), PHP lint y auditoría focal 62 → 0; módulo 1166 → 1104, sin
  rebaseline. Smoke autenticado pendiente.
- Siguiente paso exacto: atacar `google_bussines`, que lidera ahora el ranking
  global UIX con 1128 desviaciones; consultar su contrato/docs y escoger una
  vista limpia de mayor densidad. Excluir `modules_lab/` y `docker/`.

## Relevo 2026-09-23 — modales y paleta de Proyecto detalle

- Hecho: Certificación y Cierre adoptan el modal oficial CorePines (portal,
  semántica dialog, foco inicial/retorno, Escape y cierre explícito). El estado
  Alpine se retiró solo del padre de estos modales; las islas Alpine internas
  mantienen su estado. Se conservan endpoints, permisos, HTMX, campos,
  valores, advertencia condicional y cancelación.
- Los iconos y enlaces decorativos usan tokens Theme V2. Permanecen los colores
  funcionales de hitos, vencimientos, progreso, pago, evaluación y warning.
- Verificado: Proyecto detalle 33 → 15 marcas de paleta; auditoría del módulo
  1299 → 1281 (0 campos, botones y selección; 48 insignias, 1233 paletas),
  baseline intacta. Contrato focal, contratos/runtime CorePines, PHP lint y
  `git diff --check` pasan. Smoke visual autenticado pendiente.
- Siguiente paso exacto: elegir el siguiente módulo externo con mayor deuda UI
  estricta y migrar una superficie acotada tras clasificar sus primitives,
  bindings y consumidor; preservar su baseline y dejar `modules_lab/` y
  `docker/` fuera.

## Relevo 2026-09-23 — superficie de obra y acciones destructivas

- Hecho: Subcontratas, Documentos, Incidencias y Costes adoptan los tokens
  neutrales de Theme V2 en superficies, filas y metadatos; se conservan tonos
  funcionales de pago, riesgo y demora. Las cinco acciones de eliminación de
  Proyecto detalle usan `ui_button_classes('danger', 'sm', true)` y «Evaluar» /
  «Marcar pagado» usan las variantes secondary/primary oficiales. Se mantienen
  URLs, métodos, confirmaciones, HTMX, Alpine y payloads.
- Verificado: el hallazgo de paleta en Proyecto detalle baja de 101 a 33 y la
  auditoría estricta del módulo de 1367 a 1299 (0 campos, botones y seleccionados;
  48 insignias, 1251 paletas). Contrato focal, pruebas de primitives, lint y
  `git diff --check` pasan; baseline histórica intacta.
- Triage restante: tonos de hito/avance/vencimiento y finanzas, iconos aún
  coloreados, la franja de evaluación y dos overlays vanilla. Estos últimos
  requieren adoptar CorePines, no una sustitución ciega de clases.
- Siguiente paso exacto: leer el contrato CorePines/modal y mapear en los dos
  overlays sus aperturas Alpine, campos, cierres, acciones HTMX y foco; migrarlos
  a la primitive oficial con prueba de contrato antes de tocar sus tonos.

## Relevo 2026-09-23 — tokens estructurales de Proyecto

- Hecho: aliases de botones compactos delegan en `ui_button_classes()`;
  resumen, cronograma Gantt y tareas adoptan tokens de superficie/borde/texto,
  hover semántico y el contrato Theme V2 de progreso. Se preservan geometría,
  severidad/colores funcionales de hitos y retrasos, Alpine y swaps HTMX.
- Verificado: el detalle queda con 101 paletas detectadas (147 iniciales);
  auditoría total 1413 → 1367 (0 campos, botones y seleccionados, 48 insignias,
  1319 paletas). Contrato focal, PHP lint, guardas y `git diff --check` pasan;
  baseline intacta.
- Siguiente paso exacto: clasificar las 101 detecciones restantes de
  `views/proyecto_detalle.php`, comenzando por mensajes vacíos, colores de
  severidad/finanzas y clases físicas de Gantt; conservar únicamente las que
  tengan significado de dominio demostrado.

## Relevo 2026-09-23 — censo de campos UIX a cero

- Hecho: Banco de precios, Catálogo, Certificaciones, Comparador, Factura,
  Pedidos, Pipeline, Preventas, Proyecto, Tarifas y Tesorería normalizan los
  11 hallazgos restantes. Pipeline ahora declara como campo su filtro decimal;
  Tarifas usa `choice` para el proveedor preferido.
- También se estilizan con la primitiva, sin habilitarlos ni darles `name`, los
  importes calculados/solo lectura de Factura y Proyecto. Se conservaron
  bindings, filtros HTMX, tamaños, valores, fechas iniciales, errores y acciones.
- Verificado: auditoría del módulo en cero campos, botones y seleccionados;
  total 1413 (48 insignias, 1365 paletas). Contrato focal, PHP lint, guardas
  globales y `git diff --check` pasan. Baseline histórica intacta.
- Siguiente paso exacto: inspeccionar las 147 detecciones de paleta en
  `views/proyecto_detalle.php`, agruparlas por fuente/semántica y separar
  tokens visuales fijos de colores dinámicos de dominio antes de editar.

## Relevo 2026-09-23 — Finanzas, PRL y ficha de trabajador

- Hecho: se normalizaron seis controles: umbral y simulador de Finanzas, dos
  fechas de los modales PRL/EPI y las fechas de entrega/formación de la ficha.
- Preservado: anchos/alineación compactos, nombres, valores iniciales,
  `inputmode`, y acciones/payloads `prl_save`/`epi_save` y `goFin.umbral`/
  `goFin.simular`. También se conservaron los diffs previos de botones y
  navegación.
- Verificado: estas tres vistas ya no tienen hallazgos de campo. Auditoría
  estricta: 17 → 11 campos, total 1446 → 1434, insignias 48 y paletas 1375;
  contrato focal, PHP lint, guardas globales y `git diff --check` pasan.
- Siguiente paso exacto: clasificar los campos de
  `views/banco_precios.php:113` y `views/catalogo.php:129`, inspeccionando
  consumidores y bindings; mantener paletas dinámicas de dominio y excluir
  `modules_lab/` y `docker/`.

## Relevo 2026-09-23 — Garantías, IA y filtros de facturación

- Hecho: se adoptaron variantes oficiales en 10 controles de cinco vistas:
  búsqueda/choice/duración en `garantias.php`; umbral, comparador y búsqueda
  de sentimiento en `ia_paneles.php`; dos filtros Alpine en `clientes.php`;
  búsqueda de `facturas.php`; fecha de `facturas_proveedor.php`.
- Preservado: `x-model`, filtro `venc60`, tipo/value/validación de duración,
  locale y submit del umbral, evento `goIaMer.marcar`, debounce HTMX, iconos,
  fecha inicial y payloads.
- Verificado: las cinco vistas quedan en cero hallazgos de campo. Auditoría
  27 → 17 campos, total 1469 → 1446; prueba focal, lint PHP y
  `git diff --check` pasan.
- Siguiente paso exacto: inspeccionar diffs previos en `finanzas.php`, `prl.php`
  y `trabajador_detalle.php`, que conservan dos hallazgos cada una.

## Relevo 2026-09-23 — listados de Proyectos, Trabajadores y Proveedores

- Hecho: se normalizaron 12 controles de los tres listados: búsqueda y checks
  de `proyectos.php`, checks/selectores bulk de `trabajadores.php` y
  `proveedores.php`. Los checks usan la variante `choice`, incluida la casilla
  de filtro `retra`; los selectores bulk dejan de duplicar piel oscura local y
  usan la caja `select` oficial.
- Preservado: names/values, checked, IDs, búsqueda retrasada, filtro HTMX,
  selección masiva, payloads `obra_bulk`/`trab_bulk`/`prov_bulk` y sus permisos.
- Verificado: las tres vistas quedan en cero hallazgos. Auditoría del módulo:
  30 → 27 campos y 1475 → 1469 total; prueba focal, PHP lint y
  `git diff --check` pasan.
- Siguiente paso exacto: inspeccionar antes de editar los diffs existentes de
  `views/garantias.php` e `views/ia_paneles.php` (3 hallazgos cada una).

## Relevo 2026-09-23 — detalle de Postventa

- Hecho: los 7 controles de `views/postventa_detalle.php` usan los contratos
  oficiales: selects para estado/responsable/tipo, variantes de fecha y
  textarea, y `CoreFilePond` para evidencias múltiples. Se retiró el alias
  manual `$inputCls`.
- Preservado: `id`, nombres, valores, validación/errores, nota de cierre,
  permisos, acciones HTMX y codificación multipart.
- Verificado: auditoría 46 → 39 campos, total 1502 → 1493; la vista queda en
  cero hallazgos. Prueba focal, PHP lint y `git diff --check` pasan.
- Siguiente paso exacto: clasificar los 5 campos de `views/proyectos.php` y
  seguir sus consumidores antes de migrar.

## Relevo 2026-09-23 — detalle de obra y contrato FilePond

- Hecho: se normalizaron los 48 controles de `views/proyecto_detalle.php`: 45
  aplican la variante correcta de `ui_field_classes()` y tres uploads montan
  `CoreFilePond`. El input fuente no recibe estilo invisible; el ancho inline
  queda en el contenedor visible.
- Preservado: nombres, valores, eventos Alpine, multipart, rutas/acciones HTMX,
  permisos y validaciones; sin cambios en payloads. Postventa mantiene sus
  filtros, selección y guardado multipart.
- Contrato: la guarda común cuenta `data-core-filepond` como montaje
  especializado, pero sigue reportando inputs file nativos sin montaje.
- Verificado: auditoría 105 → 46 campos y 1576 → 1502 total; contratos
  sintéticos y del módulo, guardas, PHP lint y `git diff --check` pasan. El
  renderer local no puede hacer smoke autenticado: su BD carece de `groups`.
- Siguiente paso exacto: clasificar los 7 campos de
  `views/postventa_detalle.php` y mapear acciones/bindings antes de migrar.

## Relevo 2026-09-23 — controles de Postventa

- Hecho: los 11 campos pendientes de `views/postventa.php` consumen las
  primitives correctas, incluido `CoreFilePond` en evidencias. Filtros,
  nombres/valores, acciones bulk, permiso `ver`, validación y POST multipart
  permanecen sin cambios.
- Verificado: auditoría estricta 105 → 94 campos y 1576 → 1556 total;
  contrato focal, PHP lint y `git diff --check` pasan. Baseline intacta.
- Siguiente paso exacto: clasificar los 48 controles pendientes de
  `views/proyecto_detalle.php` y mapear sus formularios, HTMX, Alpine y acciones
  consumidoras antes de migrar lotes; conservar rutas, permisos, validaciones,
  nombres, bindings y anchos.

## Relevo 2026-09-23 — exportación, fichajes y presupuestos

- Hecho: `go_export_menu()` normaliza cinco controles y tres botones. Se
  mantienen POST a `_blank`, names/values, filtros y el toggle de periodo;
  la prueba local verifica además los cuatro rangos de `go_export_period()`.
- Hecho: Fichajes normaliza dos fechas de filtro y una fecha de alta. El
  formulario de presupuesto normaliza siete controles Alpine sin cambiar sus
  modelos, steps, eventos ni geometría de ancho. El listado adopta primitivas
  en selección, filtros, selector bulk y acciones; los tres valores del POST
  masivo se marcan `hidden` explícitamente.
- Verificado: auditoría total 1633 → 1576; campos 129 → 105, botones 0,
  insignias 48 y paleta 1423. Pasan PHP lint, prueba del helper exportador,
  adaptadores, primitivas y `git diff --check`. Baseline intacta; smoke CRM/
  staging pendiente.
- Siguiente paso exacto: clasificar los 11 controles restantes de
  `views/postventa.php`, siguiendo cada filtro y mutación asociado antes de
  migrar; preservar permisos, nombres, validación, bindings HTMX y anchos.

## Relevo 2026-09-23 — lote de campos del modal de ausencias

- Hecho: las dos fechas del modal (`fecha_inicio`, `fecha_fin`) usan la
  variante `text`, tamaño `sm` del core. Nombre, valor inicial, errores,
  validación y envío permanecen iguales.
- Verificado: auditoría 131 → 129 campos; `php -l`, prueba
  `tools/ui_field_contract_test.php`, contrato core de `ui_field_classes()` y
  `git diff --check` pasan. Baseline intacta.
- Siguiente paso exacto: clasificar los cinco controles generados por
  `go_export_menu()` en `includes/export.php` (select de periodo, mes, año y
  rango) y revisar sus botones de formato; es un helper compartido por muchas
  vistas, por lo que deben preservarse método POST, `name`/`value`, apertura de
  descarga y visibilidad condicional antes de migrarlos.

## Barrido completo 2026-09-21 (incluida la primera pasada en MySQL real)

- Hecho: prueba exhaustiva en **SQLite y MySQL real** (MariaDB 10.11 portable en el
  scratchpad, `EMULATE_PREPARES=false` + modo estricto). Defectos corregidos y
  cobertura completa en `CHANGELOG.md`.
- Los tres hallazgos de esta pasada: el **.xls no era un Excel** (tabla HTML con BOM
  → marcado literal en la celda A1; ahora XLSX OOXML real verificado con un lector
  independiente), **`go_diag` se saltaba el guard** (respondía sin sesión ni permiso
  y publicaba rutas del servidor) y los `gop_*()` del portal sin `function_exists`.
- El harness de MySQL hay que rehacerlo si desaparece el scratchpad (≈5 min): tarball
  de `archive.mariadb.org`, `mariadbd --no-defaults --datadir=… --port=33306
  --skip-grant-tables`, y PDO desde PHP (el cliente `mariadb` del tarball pide
  libncurses.so.5). El seed de preview es SQLite (`INSERT OR IGNORE`): para MySQL se
  copian los datos tabla a tabla desde el .db.
- Siguiente paso exacto: sigue pendiente lo único que no se puede probar aquí —
  **instalarlo en el CRM real y mirarlo a ojo**: menú de 9 entradas, alta de factura /
  presupuesto / obra desde sus formularios, «Aceptar presupuesto», ficha de obra sin
  500, portal con el código de un cliente, y **abrir un .xlsx exportado en Excel**.

## Navegación por mosaicos 2026-09-21

- Hecho: el menú pasa de 27 entradas planas a 9 (6 mosaicos por objetivo + Obras, IA y
  Configuración). Agrupación en `includes/hubs.php` como fuente única; 6 vistas nuevas
  de solo lectura sin acciones; las 24 pantallas agrupadas solo cambian `menu` a
  `false` en el manifest (id, fichero, acciones y permisos intactos); breadcrumb
  «← Volver a <mosaico>» resuelto dentro de `go_page_header()` para no tocar 23
  vistas. Detalle en `CHANGELOG.md`.
- Verificado tras el cambio: 244 PHP con `php -l` OK · manifest coherente (43 vistas,
  9 en menú, 191 acciones, 0 incoherencias) · 0 pares `(vista, acción)` rotos · 43/43
  vistas renderizan sin avisos · 191/191 acciones sin errores · flujo end-to-end sin
  fallos · mosaicos degradan bien contra una BD sin tablas.
- Para añadir una pantalla a un mosaico: declararla en el manifest con `"menu": false`
  y añadir su tarjeta al array de `go_hubs()`. Nada más.
- Siguiente paso exacto: en el CRM real, comprobar que el menú muestra las 9 entradas,
  que cada mosaico abre sus tarjetas y que el «← Volver a …» navega sin sacarte al
  Dashboard (el fallo clásico del `hx-boost` del shell).

## Revisión de código 2026-09-21 — fallos corregidos y verificación

- Hecho: barrido completo del módulo con harness propio (instalación + seed en SQLite,
  render de las 37 vistas con y sin id, ejecución de las 191 acciones con carga útil
  vacía y real, mounts, hooks, endpoints públicos, y un escenario end-to-end de 50+
  acciones encadenadas del lead al cierre de obra). Detalle de los arreglos en
  `CHANGELOG.md` (entrada del 21-09-2026).
- **Los tres fallos que impedían usar el módulo en producción** (invisibles en
  preview): 10 pares `(vista, acción)` que no existían en el manifest —entre ellos los
  tres formularios de alta y el botón «Aceptar presupuesto»—, un placeholder `:id`
  repetido en `proyecto_detalle.php` que revienta solo en MySQL con prepares nativas
  (500 al abrir cualquier obra) y `$pdo` sin tomar del global en 170 acciones.
- **Portal público:** entraba sin contraseña listando todos los clientes; ahora pide
  email + código por cliente (HMAC del ajuste `go_portal_secret`), con el modo demo
  detrás de la casilla `go_portal_demo` (desactivada por defecto).
- **No se ha tocado la versión del manifest** a propósito: subir `version` en un módulo
  ya instalado puede desregistrarlo (menú vacío y vuelta al Dashboard). Los cambios van
  documentados como «sin cambio de versión».
- Estado de la verificación: `php -l` OK en los 237 PHP · manifest coherente (37 vistas,
  191 acciones, 6 mounts, 2 hooks, 4 claves `install_sql_*`) · 48 tablas cuadran entre
  los cuatro ficheros SQL · 37/37 vistas renderizan sin un solo aviso de PHP · 191/191
  acciones sin errores PHP · flujo end-to-end sin fallos · 155 bloques JS renderizados
  válidos.
- Siguiente paso exacto: **instalar en el CRM real y comprobar a ojo** (1) que el menú
  del módulo aparece, (2) que se crea una factura, un presupuesto y una obra desde sus
  formularios —eran los tres rotos—, (3) que «Aceptar presupuesto» crea la obra, (4) que
  la ficha de una obra abre sin 500 en MySQL, y (5) el portal `obras/portal` con el
  código de un cliente. Después, ejecutar desde la raíz del core
  `php scripts/validate_module_manifests.php` y
  `php scripts/audit_module_ui_primitives.php crm_gestion_obras` (el techo de UI no
  debe subir).

## Relevo 2026-09-11 — alineación con el core (segunda pasada hecha)

- Hecho: barrido de conformidad (guard, endpoints públicos, hooks IA, manifiesto, docs) y segunda pasada (piel a primitivas del core, `data-fragment-script`, `nxConfirm()`, carpetas de negocio fuera del paquete); detalle en `CHANGELOG.md` y en la sección «Alineación con el contrato del core» de `README.md`.
- Siguiente paso exacto: **comprobar a ojo en el CRM real** que botones, campos y etiquetas migrados a las primitivas se ven bien (mismo alto que los del core; si un campo sale a ancho completo donde antes era estrecho, pedir `width = 'auto'`), y ejecutar desde la raíz del core `php scripts/validate_module_manifests.php` y `php scripts/audit_module_ui_primitives.php crm_gestion_obras`; el techo de UI no debe subir. Después, atacar las desviaciones listadas en el README por tipo y fichero.

## Restauración 2026-09-21 — `gestion_obras` → `crm_gestion_obras`

- El monolito v1.0.0 archivado en `/config/modules-archive/gestion_obras` vuelve a `/workspace/crm_gestion_obras` con el slug renombrado a `crm_gestion_obras` (287 ocurrencias: manifest, `provides`, guard, `tienePermiso`, `app_module_upload_dir`, `data-module-root`, docs).
- Separado por completo de la suite `gob_*`: 0 colisiones de tablas (`go_*` vs `gob_*`), ids de vistas/acciones/mounts/hooks, alias públicos y capacidades; sin `depends_on`/`consumes`/`conflicts_with` cruzados. Los módulos `gob_*` no se han tocado (sus únicas menciones a `gestion_obras` son comentarios de procedencia, sin efecto funcional).
- Verificado: `php -l` OK en los 237 PHP, manifest JSON válido (37 vistas, 181 acciones, 6 mounts, 2 hooks, 4 claves `install_sql_*`).
- Siguiente paso exacto: instalar en el CRM real y comprobar a ojo el menú y el portal público (`obras/portal`, `obras/status`).
