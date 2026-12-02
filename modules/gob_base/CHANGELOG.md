# Changelog · gob_base


## Sin cambio de versión — 2026-09-25 · Navegación UIX de catálogos

- Los enlaces de listas y etapas marcan la ubicación actual mediante
  `ui_selectable_classes('row')` y `ui_selected_attribute(..., 'current')`.
- Exportar CSV usa `ui_button_classes('secondary', 'sm')`.
- Se conservan destinos y endpoint POST; test focal en
  `tools/config_catalog_uix_contract_test.php`.




## Sin cambio de versión — 2026-09-21 · 5 fallos del informe de pruebas (GOB_JS 1.2.7)

- **Recargas en cola (`gobReload` + nuevo `gobAjaxSeq`)**: varias acciones seguidas
  (promocionar precios al banco, añadir widgets…) lanzaban recargas en paralelo
  sobre la misma región; la 2ª pintaba sobre un nodo ya retirado →
  `htmx:swapError` «Cannot read properties of null (reading 'querySelector')»
  aunque el dato se guardaba. Ahora una en vuelo por destino y las demás se
  funden en una. Reproducido con htmx 1.9 real y verificado (0 errores).
- **Fechas tecleadas en el selector del core (flatpickr)**: lo escrito en la
  casilla visible no llegaba al campo real → «La fecha de inicio es obligatoria».
  Se vuelca al campo real al salir de la casilla y en captura del submit (y en
  `htmx:configRequest`); la casilla deja de ser solo lectura en escritorio.
- **`gob_saved_toast()` no sale si la respuesta trae error** (`gob_flash_toast`
  lo marca): se acabó el «Guardado correctamente» sobre un formulario rechazado.
- **`hx-boost="false"` en los 39 formularios gobernados por JS** (`onsubmit=`) de
  la suite: con el boost del core htmx los enviaba también por su cuenta y
  repintaba la vista (Certificaciones: modal cerrado, sin toast y lista sin
  refrescar). Sin cambio visual.

## Sin cambio de versión — 2026-09-21 · Un icono en el carril por cada módulo gob_*

- **Síntoma:** con los 12 módulos activos, el carril lateral del core solo pintaba
  6 (los 6 primeros por nombre: Base, Clientes 360°, Compras, Control financiero,
  Estudios de precios, IA). Obras, Postventa, Presupuestos, Reservas, RRHH y
  Seguimientos no tenían icono, y el «≡» no abría nada.
- **Causa:** del core (tope de módulos en el carril; su JS no es accesible desde
  aquí). Los 12 manifests son equivalentes y sin colisiones.
- **Arreglo:** `mounts/sidebar_link.php` añade un script `data-gob-rail-extra`
  que, por cada módulo gob_* activo (su enlace de sidebar está en el DOM) sin
  botón del core, clona un botón existente del carril (mismo aspecto), le pone
  su icono Lucide, nombre y `module:<slug>`, y lo coloca en su sitio por nombre.
  Al pulsarlo navega a la vista principal del módulo. Si el core pinta el
  módulo, el clon se retira (nunca hay dos). Idempotente; se resincroniza tras
  cada navegación HTMX.

## Sin cambio de versión — 2026-09-21 · Alpine sin errores en consola: raíces con `x-ignore` (GOB_JS 1.2.6)

- **Síntoma:** aun con `gobAlpine()` reparando el componente, la consola seguía
  mostrando `gobmEstUI is not defined` + la cascada de `form`/`formOpen` (la
  reparación llegaba después de que Alpine evaluara las expresiones).
- **Arreglo:** las 10 raíces (`gob_presupuestos` ×5, `gob_mercado_precios` ×4,
  `gob_obras/proyectos`) llevan `x-ignore x-data="fn()"`. Alpine no evalúa nada
  bajo `x-ignore`; `gobAlpine()` lo retira y monta el componente con
  `Alpine.initTree()` cuando la fábrica ya existe. Escucha también
  `alpine:initialized` por si Alpine carga más tarde.
- **Verificado:** chromium headless con Alpine 3 real, simulando el shell: antes
  los mismos errores del informe; ahora 0 errores y los modales abren.

## Sin cambio de versión — 2026-09-21 · Alpine en fragmentos HTMX: `gobAlpine()` (GOB_JS 1.2.5)

- **Síntoma:** `Uncaught ReferenceError: goBancoUI is not defined` y, a
  continuación, una cascada de `formOpen is not defined` / `form is not defined`
  en la misma vista. Los modales no abrían y los botones quedaban muertos.
- **Causa:** las vistas con `x-data="miUI()"` definen `miUI()` en un `<script
  data-fragment-script>` del propio fragmento. El shell ejecuta esos scripts
  **después** de insertar el HTML, así que Alpine ya había evaluado el `x-data`,
  no encontraba la función y —comportamiento de Alpine 3— montaba el componente
  con **datos vacíos**: a partir de ahí toda expresión de esa vista falla igual.
- **Arreglo:** `gob_shared_js()` (GOB_JS `1.2.4` → `1.2.5`) publica
  `window.gobAlpine(nombre, fábrica)`: registra la fábrica (`Alpine.data()`) y
  **repara** los componentes que quedaron vacíos (`destroyTree` + `initTree`),
  en tres pasadas (inmediata, microtarea y 250 ms). Es idempotente: no toca un
  componente sano ni uno que Alpine todavía no ha montado.
- Las 10 vistas afectadas de la suite llaman a `gobAlpine('<fábrica>')` al final
  de su script, fuera del guard `__xxInit` (para que la reparación corra también
  al volver a entrar en la vista).

## Sin cambio de versión — 2026-09-20 · `gob_require()` deja de denegar vistas (causa del 403)

- **`gob_require()` pasa a ser un NO-OP.** Repreguntaba a `GestorModulos::tienePermiso()`
  el mismo permiso que el router del core ya había validado antes de incluir la
  vista. Esa función devuelve `false` cuando la clave de permiso todavía no tiene
  fila en `module_group_permissions` —el caso de toda clave recién creada o
  renombrada— y no aplica la excepción del grupo Administrador, que el core
  resuelve en una capa anterior. Resultado: **HTTP 403 «Sin permiso para esta
  vista»** sobre vistas que el core acababa de autorizar, incluso a un
  administrador. Reportado en `view=gobcl_clientes`, `gobm_mercado`,
  `gobm_fuentes` y `gobm_precios`: son los módulos con las claves más nuevas
  (`gobcl_*` renombradas el 11-sep, `gob_mercado_precios` de agosto).
- La función se conserva porque **las 42 vistas de la suite la invocan**; solo
  deja de denegar. El permiso granular de las **acciones** sigue comprobándose en
  `actions/_guard.php` de cada módulo, como exige EXTERNAL_DEV_GUIDE §2.1.
  `modules/` no es alcanzable por HTTP, así que no hay forma de renderizar una
  vista sin pasar por el router del core.
- Sin cambios de manifest: **no se sube la versión** (un bump puede desregistrar
  un módulo vivo).
- Verificado: 42/42 vistas de los 12 módulos renderizan; instalación desde cero
  en SQLite = 68 tablas, 0 errores, idempotente.

## Sin cambio de versión — 2026-09-20 · red de seguridad del carril lateral (`mounts/sidebar_link.php`)

- **Bug del core, tapado desde el módulo.** El shell pinta los iconos del carril
  como `<button data-clickup-rail-group="module:<slug>">` con
  `@click="setSidebarGroup(…)"` y `:class="{'is-active': isSidebarGroup(…)}"`,
  pero el script del core que define esas dos funciones no llega a ejecutarse:
  Alpine lanza `ReferenceError: isSidebarGroup is not defined` en **cada** botón
  del carril, incluido el grupo `crm`, que no es de ningún módulo.
- El mount define las dos funciones **solo si faltan**; en cuanto el core las
  aporte, el bloque se aparta solo.
- **Además completa la navegación que al core le falta.** Marcar `is-active` no
  cambia de vista: el botón no es un `<a href>`, así que el clic solo resaltaba
  el icono —sin petición a `router.php`, sin spinner y sin error— y parecía que
  se quedaba colgado. Ahora, ante un grupo `module:<slug>`, se busca el enlace
  que el propio módulo aporta al sidebar (`a[data-module-root="<slug>"][hx-get]`)
  y se dispara su clic, que htmx ya sabe resolver.
- La navegación va en un listener delegado, **no** dentro de `setSidebarGroup()`,
  para que una llamada programática del shell no navegue sin que el usuario lo
  pida; y solo se engancha cuando hemos tenido que suplir al core, así que no hay
  doble navegación si el core se recupera. Los grupos que no son `module:` y los
  módulos ajenos a la suite (sin enlace `data-module-root`) se dejan intactos.
- Verificado con un arnés de DOM en Node: 9/9 casos (navega, no navega en `crm`,
  no rompe con módulos ajenos, la llamada programática solo pinta, persistencia
  en `localStorage`).

## Sin cambio de versión — 2026-09-11 · tercera pasada (resto de piel, insignias y guards)

- **Piel: 8 controles de `views/` y `mounts/` migrados en total** a las primitivas del core (dos pasadas: cadenas exactas y conversor por señales de clase: variante por fondo/borde, escalón por `py-*`, ancho `auto` si no había `w-full`, familia `mono`; la geometría se conserva en el marcado; se excluyen los controles con clase condicional en PHP o Alpine y los que usan clases propias del módulo). Quedan **48** con piel a mano por esas exclusiones: deuda bajo el trinquete, no aumentar.
- **Insignias por tono semántico:** `xx_badge()` y `xx_countdown_chip()` del kit traducen el token de color del catálogo (`emerald`, `amber`, `red`, `indigo`…) a `ui_badge_classes('success'|'warning'|'danger'|'info'|'special'|'neutral', 'soft', 'sm')` mediante `xx_badge_tone()`; el punto de estado hereda el color (`bg-current`). Los catálogos no cambian.

## Sin cambio de versión — 2026-09-11 · segunda pasada de alineación con el core

Corrección de las desviaciones que la primera pasada dejó documentadas. Sin cambios funcionales.

- **Piel: kit compartido migrado a las primitivas del core.** `includes/ui.php` (`gob_btn`, `gob_submit`, `gob_input_cls`, `gob_label`; lo consume toda la suite gob_*) ahora delega en `ui_button_classes()`, `ui_field_classes()` y `ui_field_label_classes()`. El fichero lleva un bloque de *shims* (`if (!function_exists('ui_button_classes'))`) que solo se ejecuta fuera del core (harness de preview) y reproduce la piel anterior; en producción gana la primitiva real.
- **Piel: 5 controles de `views/` y `mounts/` migrados** a `ui_field_classes()` / `ui_button_classes()` / `ui_field_label_classes()` (cadenas de clases exactas → primitiva; la geometría —`mt-1`, `flex-1`, `hidden`— se queda en el marcado). Quedan **40** controles con piel a mano (tipos y variantes no mapeables mecánicamente): deuda bajo el trinquete, no aumentar.
- `hooks/dashboard_hook.php` devuelve ahora el callable que exige el core con anclaje `dashboard_widgets` (antes devolvía un array y el core lo ignoraba); si el widget del mount ya está activo no se repite.

## Sin cambio de versión — 2026-09-11 · alineación con el contrato del core

Barrido de conformidad con la documentación del core revisada el 10-sep-2026 (EXTERNAL_DEV_GUIDE §2.1, §3.1, §6.2, §7 y checklist §8). Sin cambios funcionales.

- Guard común (`actions/_guard.php`): obtiene el gestor con `GestorModulos::compartido($pdo, $raiz)` cuando el core lo expone (instancia compartida de la petición, sin reescanear el registro) y cae a `new GestorModulos(...)` en cores anteriores. Sin cambio funcional.
- Endpoints públicos autocontenidos (`public/portal.php`, `public/status.php`): el bootstrap busca primero `<raíz>/db.php` del core real y solo después `modules/db.php`, que el core define como harness legado de preview y no como bootstrap válido. Al entrar por `router.php` no cambia nada.
- `gob_suite_map()` reconoce el prefijo nuevo `gobcl_` de `gob_clientes360` (se conserva `gob360_` para sus ids de acción).
- README: nueva sección «Alineación con el contrato del core» con lo verificado y las desviaciones pendientes, y declaración de adopción UIX por familia.

## 1.2.6 — 2026-07-28

- Registrado en `gob_catalog_registry()` el catálogo `seguimientos.motivos_perdida`
  (añadido hoy en gob_seguimientos): ya se podía personalizar por BD, pero no
  aparecía en Configuración › Catálogos y listas.

## 1.2.5 — 2026-07-28

- Corregido (raíz del desfase de fechas): el servidor tiene
  `date.timezone = UTC` en php.ini, dos horas por detrás de la hora peninsular,
  así que pasada la medianoche española PHP seguía en el día anterior y el
  «hoy» propuesto por los formularios salía desfasado un día. Nuevo
  `gob_tz_init()` que fija una zona EXPLÍCITA para toda la suite
  (`Europe/Madrid` por defecto, personalizable con el ajuste `gob_timezone`) y
  se ejecuta al cargar la lib, antes de que ninguna vista llame a `date()`.

## 1.2.4 — 2026-07-28

- Corregido: desfase de un día en las fechas del sistema. `gob_sql_now()`,
  `gob_sql_today()` y los `gob_sql_*_add_*()` delegaban en el reloj del MOTOR
  (`NOW()`/`CURDATE()` en MySQL, `datetime('now')` en SQLite —que además
  devuelve siempre UTC—), mientras que el «hoy» por defecto de los formularios
  lo pone PHP con `date()`. Sin alinear zonas horarias, una factura creada el
  27 se registraba como «28». Ahora estos helpers devuelven literales
  calculados en PHP: formularios, escrituras y filtros usan el mismo reloj.
  Pendiente de servidor: las columnas `DEFAULT CURRENT_TIMESTAMP` (`created_at`
  cuando el INSERT no lo pasa) las sigue poniendo el motor con SU zona, así que
  para alinearlas del todo hay que igualar la zona horaria de MySQL con la de
  PHP (configuración del servidor: afecta también al core, no solo a la suite).
- Nuevo helper `gob_now()` (instante actual de PHP en formato SQL).

## 1.2.3 — 2026-07-28

- Corregido (transversal): `gobReload()` y el refresco de Catálogos recargaban
  desde `window.location.href`, que en producción es una URL de **admin.php**
  (el shell completo del core). htmx inyectaba la página ENTERA —sidebar,
  cabecera, otro `#main-content` y una segunda copia de modales y formularios
  con los MISMOS `id`— dentro del área de contenido; con ids duplicados,
  `getElementById` devolvía el elemento equivocado y los formularios enviaban
  sus valores por defecto en vez de lo tecleado. Ahora se recarga siempre el
  FRAGMENTO por `router.php` conservando los filtros de la URL.

## 1.2.2 — 2026-07-27

- Retirado: el buscador global de la suite (botón flotante + Ctrl/Cmd+K)
  introducido en 1.2.1. Causaba un overlay que quedaba abierto de forma
  permanente y bloqueaba toda la interfaz (bug de especificidad CSS: un
  `display:flex` puesto inline ganaba siempre a la clase `hidden`, así que
  nunca se podía cerrar). Eliminados `gob_base/actions/gobc_buscar_global.php`,
  su entrada en `manifest.json` y el bloque correspondiente de
  `gob_shared_js()` (que además limpia cualquier resto ya inyectado en una
  pestaña con la versión anterior cargada).

## 1.2.1 — 2026-07-27

- Nuevo: buscador global de la suite (botón flotante + Ctrl/Cmd+K, inyectado
  una sola vez por `gob_shared_js()` en todas las páginas). Atraviesa obras,
  presupuestos, preventas, oportunidades/leads, clientes, facturas,
  proveedores y trabajadores en una sola caja de texto en vez de buscar
  módulo a módulo. Acción nueva `gobc_buscar_global` (GET, solo lectura,
  permiso `gobc_config.ver`, siempre despachada como `view=gobc_config`
  independientemente de la página actual); cada bloque usa
  `gob_table_exists` y se omite sin romper la búsqueda si el módulo
  correspondiente no está instalado o su esquema difiere del esperado.
  **RETIRADO en 1.2.2, ver arriba.**

## 1.2.0 — 2026-07-27

- Nuevo: reordenar catálogos por arrastrar y soltar. Tabla de valores del
  catálogo activo con filas `draggable` (HTML5 drag&drop nativo, sin
  dependencias nuevas — no hay SortableJS vendorizado en este workspace) y
  nueva acción `gobc_cat_item_reorder` que persiste el orden completo en
  `gob_catalogos.orden` (crea el override si la clave de serie no tenía fila
  todavía, igual que `gobc_cat_item_save`).
- Nuevo: buscador en cliente (sin round-trip al servidor) tanto en el índice
  "Listas de la suite" como en la tabla de valores del catálogo activo,
  visible solo cuando hay más de 8 elementos.
- Nuevo: import/export CSV masivo por catálogo («Exportar CSV» / «Importar
  CSV» en el panel del catálogo). Formato `clave;label;color;orden`.
  `gobc_cat_export` reutiliza `gob_export_emit('csv', …)`; `gobc_cat_import`
  parsea el CSV subido, valida la cabecera y hace upsert de overrides en
  `gob_catalogos`, reportando creadas/actualizadas/ignoradas en el `msg`.
  Pensado para que una empresa nueva cargue su configuración de golpe.
- Nuevo: unificación real del editor de "Etapas del pipeline" dentro de
  Configuración > Catálogos y listas (antes solo había un enlace cruzado al
  Kanban). Entrada nueva en el índice de catálogos (visible solo si
  `gob_module_active('gob_seguimientos')`) que muestra en el panel derecho
  una UI equivalente al modal del Kanban (nombre/color/icono/orden con
  arrastre) — llama a las MISMAS acciones ya existentes de gob_seguimientos
  (`gobs_etapa_save`/`gobs_etapa_delete`, vía `view=gobs_pipeline`): no se
  duplica la lógica de guardado en gob_base, solo la UI. Se mantiene también
  el enlace directo al Kanban para reordenar arrastrando las columnas ahí.
- Nuevo: sub-bloque "Historial de cambios" en la pestaña "Parámetros del
  motor", con los últimos 100 cambios de `gob_gg_pct_def` / `gob_bi_pct_def`
  / `gob_indirectos_pct_def` / `gob_umbral_desviacion` / `gob_iva_def` /
  `gob_dias_alerta` (fecha, usuario, campo, valor anterior → nuevo), leídos
  de `gob_auditoria`. La auditoría por campo cambiado en
  `gobc_cfg_params_save` ya existía (comparación contra `gob_setting_get`
  antes de sobrescribir); este historial es la vista de lectura que faltaba.

## 1.1.3 — 2026-07-27

- Fix (crítico, intermitente): las 7 acciones de Configuración
  (`gobc_cfg_empresa_save`, `gobc_cfg_params_save`, `gobc_cfg_marca_save`,
  `gobc_cat_item_save`, `gobc_cat_item_delete`, `gobc_oficio_save`,
  `gobc_oficio_delete`) no declaraban `"methods"` en el manifest — a
  diferencia de TODAS las demás acciones de la suite gob_*, que siempre lo
  declaran explícito. Sin él, el enrutado del método quedaba indefinido y el
  guard (que exige POST) fallaba de forma intermitente con 404/405 según cómo
  resolviera el core el método por defecto — el síntoma reportado era
  "guardar un estado de Catálogos da 404 la primera vez, la segunda sí
  funciona" y "Restaurar no hace nada". Añadido `"methods": ["POST"]` a las 7.

## 1.1.2 — 2026-07-27

- Fix (crítico, producción): el botón «Personalizar listas» (`gob_catalog_gear`),
  el enlace del sidebar/config, las cabeceras de vista (`gob_page_header`),
  `gob_btn`, los KPIs clicables, las pestañas (`gob_tabs`), los chips de filtro y
  las cabeceras ordenables dejaban `router.php?view=…` como `href`. En preview
  eso da igual (router.php sirve la página completa), pero en producción el shell
  staff envuelve la navegación con `hx-boost`: cualquier clic real, recarga,
  «volver» del navegador o «abrir en pestaña nueva» entraba por `router.php`
  SIN el shell y el core devolvía al usuario al Panel/Dashboard general — el
  destino "existía" pero el enlace usaba la ruta equivocada. Nuevo par
  `gob_admin_url()` / `gob_nav_attrs()` en includes/ui.php: todo enlace de
  navegación lleva ya `href="admin.php?…"` (navegable) + `hx-get="router.php?…"`
  (fragmento htmx) + `hx-push-url` apuntando también a `admin.php`. Las acciones,
  exportaciones y endpoints públicos (`action=`/`public=`/`partial=`) se excluyen
  a propósito: esos SIEMPRE van por router.php. Aplicado a gob_base y replicado
  en los mounts de sidebar de toda la suite gob_* (gob_compras, gob_obras,
  gob_finanzas, gob_rrhh, gob_postventa, gob_reservas, gob_ia, gob_clientes360,
  gob_seguimientos, gob_presupuestos) y a las anclas de detalle de gob_compras.
  Se añade también `htmx:beforeHistoryUpdate` en el JS compartido para reescribir
  a `admin.php` la URL que empujan los formularios GET de filtro con
  `hx-push-url="true"` (p. ej. el selector de material del comparador de
  gob_compras), que no pasan por `gob_nav_attrs()` al no ser un `<a>`.
- Fix: validación de «Parámetros del motor» bloqueada también EN CLIENTE (no solo
  en servidor). Antes, con un valor fuera de rango, el navegador podía enviar el
  formulario igualmente; el servidor ya respondía `ok:false` (fix de 1.1.1), pero
  para reforzarlo se añade `gobValidateForm()` en el JS compartido: campos con
  `data-gob-num`/`data-gob-min`/`data-gob-max` (acepta coma decimal es-ES) se
  validan en un listener de `submit` en FASE DE CAPTURA que corta el envío antes
  de que htmx lo despache, con el mismo mensaje de rango que el servidor.
- Fix: los mensajes de error de campo (`gob_field_error`) se quedaban en pantalla
  aunque el usuario ya hubiera corregido el valor — solo se limpiaban al
  reenviar. El JS compartido ahora escucha `input` en fase de captura y oculta
  el error de ese campo en cuanto cambia.
- Fix: los campos `type="email"` no daban ningún aviso visible con un formato
  inválido (dependía del bubble nativo del navegador, inconsistente entre
  navegadores/idiomas). Nuevo `gobValidateEmails()` + `novalidate` en los
  formularios de proveedor de gob_compras: mensaje propio "Formato de email no
  válido" con el mismo estilo que el resto de errores de campo.
- Fix: el desplegable «Exportar ▾» (`gob_export_menu`) se veía traslúcido y se
  solapaba con las tarjetas de KPI del fondo — el `bg-white`/`z-50` de Tailwind
  no bastaba con el CSS compilado de producción. Fondo y z-index ahora también
  en línea (`style="background:#fff;z-index:340"`).
- Fix: en listas con controles de filtro fuera de la región recargada (selects
  de estado, checkboxes…), tras aplicar un filtro por KPI/chip/orden los
  controles se quedaban mostrando el valor anterior — desfase entre lo
  seleccionado y el filtro realmente aplicado, y en algún caso el salto directo
  "Todos → Activo" no se reflejaba a la primera. Nuevo `data-gob-filters="#region"`
  en el `<form>` de filtros: tras cada `htmx:afterSwap` sus controles se
  releen desde la URL real de la región (`data-url`) en vez de fiarse del último
  valor tecleado.
- Guard del JS compartido ahora VERSIONADO (`GOB_JS`, con teardown de listeners
  antiguos vía `on()`): el shell no recarga al navegar, así que sin versión la
  primera generación del script cargada en la sesión se quedaba viva para
  siempre y las correcciones de este mismo cambio no habrían llegado a las
  pestañas ya abiertas.

## 1.1.1 — 2026-07-27

- Fix (crítico): el botón de «Añadir valor nuevo» de Catálogos era un enlace
  `hx-get="Guardar"` (se llamaba a `gob_btn()`, que es un `<a>` de navegación, con
  los argumentos cambiados) → 404 y ningún valor se añadía. Nuevo helper
  `gob_submit()` en includes/ui.php que emite un `<button type="submit">` real;
  aplicado también al formulario de oficios, que tenía el mismo fallo latente.
- Fix: la pestaña «Catálogos y listas» pintaba encima el bloque completo de «Marca
  en documentos» (la cadena de pestañas terminaba en un `else` que capturaba
  también `catalogos`); ahora es `elseif ($tab === 'marca')`.
- Fix: al fallar la validación de «Datos de empresa», «Parámetros del motor» y
  «Marca en documentos» la acción devolvía `['errors','old']` sin `ok`, y el core
  lo tomaba por éxito → toast «Guardado correctamente» junto a los errores. Todas
  las salidas de validación devuelven ya `ok:false` + mensaje de error.
- UX: los botones dicen «Añadir» y pasan a «Guardar cambios» al editar; los campos
  obligatorios de catálogos y oficios validan en cliente (required + pattern con
  title) y el formulario de catálogos se repuebla tras un error de validación.

## 1.1.0 — 2026-07-25

- Catálogos configurables por empresa: tabla gob_catalogos + gob_catalog() en la lib.
  Los 42 catálogos de la suite (estados, tipos, canales, unidades…) admiten renombrar,
  recolorear, reordenar, ocultar y añadir valores propios desde Configuración →
  Catálogos y listas. Las claves de serie no se borran (se ocultan o restauran).
- Gestión de oficios (gob_categorias) en la misma pestaña: alta/edición/borrado con
  bloqueo si el oficio está en uso (trabajadores o partidas).
- Botón «Personalizar listas» en la vista principal de cada módulo (gob_catalog_gear).

## 1.0.0 — 2026-07-24

- Primera versión: módulo base de la suite NEX Obras (troceo del monolito CORECONS).
- lib.php compartida (portabilidad SQL, formato, settings, numeración, notificaciones,
  auditoría, permisos, probes de degradación, contratos cross-módulo, UI y export/PDF).
- Vista de configuración en 3 pestañas (empresa, parámetros del motor, marca en documentos).
- Esquema: gob_settings, gob_numeracion, gob_notificaciones, gob_auditoria, gob_categorias
  (con 8 oficios de convenio sembrados en el install, SQLite y MySQL).
- Mounts: sidebar, botón de configuración y widget de dashboard con KPIs por probes.
- Endpoint público gob/status con detección de módulos hermanos.
