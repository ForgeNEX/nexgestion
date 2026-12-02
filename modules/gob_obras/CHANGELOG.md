# Changelog · gob_obras

## Sin cambio de versión — 2026-09-25 · primitivas UIX en detalle de obra

- `views/proyecto_detalle.php` normaliza campos select/choice/file, botones e insignias con primitivas oficiales del core. El adaptador `views/_ui.php` mantiene la clase de error local y pasa las variantes correctas a `ui_field_classes()`.
- Se preservan names, rutas/actions, permisos, HTMX, Alpine, multipart y valores. La vista queda en cero hallazgos estrictos de campo/botón/insignia; el auditor del módulo aún reporta 17 campos, 3 botones y 231 clases de paleta en otras vistas. Sin rebaseline.
- Verificación: `tools/view_uix_contract_test.php`, PHP lint focal, auditor UIX y `git diff --check`. Smoke autenticado/visual pendiente.




## Sin cambio de versión — 2026-09-21 · Alpine en fragmentos HTMX

- Las vistas con `x-data="<fn>()"` llaman ahora a `gobAlpine('<fn>')` al final de
  su script: el shell ejecuta los `data-fragment-script` después de insertar el
  fragmento, así que Alpine evaluaba el `x-data` antes de que existiera la
  fábrica (`ReferenceError: <fn> is not defined` + cascada de `form`,
  `formOpen`…) y montaba el componente con datos vacíos. Detalle y motor del
  arreglo en `gob_base` (`gob_shared_js`, GOB_JS 1.2.5).
- Vistas tocadas: proyectos.

## Sin cambio de versión — 2026-09-11 · tercera pasada (resto de piel, insignias y guards)

- **Piel: 8 controles de `views/` y `mounts/` migrados en total** a las primitivas del core (dos pasadas: cadenas exactas y conversor por señales de clase: variante por fondo/borde, escalón por `py-*`, ancho `auto` si no había `w-full`, familia `mono`; la geometría se conserva en el marcado; se excluyen los controles con clase condicional en PHP o Alpine y los que usan clases propias del módulo). Quedan **74** con piel a mano por esas exclusiones: deuda bajo el trinquete, no aumentar.

## Sin cambio de versión — 2026-09-11 · segunda pasada de alineación con el core

Corrección de las desviaciones que la primera pasada dejó documentadas. Sin cambios funcionales.

- **Piel: 4 controles de `views/` y `mounts/` migrados** a `ui_field_classes()` / `ui_button_classes()` / `ui_field_label_classes()` (cadenas de clases exactas → primitiva; la geometría —`mt-1`, `flex-1`, `hidden`— se queda en el marcado). Quedan **85** controles con piel a mano (tipos y variantes no mapeables mecánicamente): deuda bajo el trinquete, no aumentar.
- **Sin ficheros de negocio en el paquete:** `storage/ (vacía)` movida a `modules/_legacy_storage/gob_obras/` (reversible). El código ya escribía por `app_module_upload_dir('gob_obras', …)`; la carpeta era resto de seeds/pruebas.

## Sin cambio de versión — 2026-09-11 · alineación con el contrato del core

Barrido de conformidad con la documentación del core revisada el 10-sep-2026 (EXTERNAL_DEV_GUIDE §2.1, §3.1, §6.2, §7 y checklist §8). Sin cambios funcionales.

- Guard común (`actions/_guard.php`): obtiene el gestor con `GestorModulos::compartido($pdo, $raiz)` cuando el core lo expone (instancia compartida de la petición, sin reescanear el registro) y cae a `new GestorModulos(...)` en cores anteriores. Sin cambio funcional.
- Endpoints públicos autocontenidos (`public/status.php`): el bootstrap busca primero `<raíz>/db.php` del core real y solo después `modules/db.php`, que el core define como harness legado de preview y no como bootstrap válido. Al entrar por `router.php` no cambia nada.
- README: nueva sección «Alineación con el contrato del core» con lo verificado y las desviaciones pendientes, y declaración de adopción UIX por familia.

## 1.1.0 — 2026-07-28

- Nuevo (Geolocalización de la obra): enlace **«Ver en mapa»** junto al campo
  Geolocalización del formulario de obra y en la ficha de la obra. Se activa
  en cuanto hay coordenadas O dirección: con coordenadas abre el punto exacto
  en OpenStreetMap, y si solo hay dirección abre la búsqueda. Siempre en
  pestaña nueva (`target="_blank"` + `hx-boost="false"`, para que el shell no
  intente cargarlo dentro del CRM). Se ofrece también el mismo enlace en
  Google Maps. En el formulario se recalcula en cliente al escribir, sin
  ninguna petición de red.
- Nuevo: botón **«Localizar dirección»** (geocodificación BAJO DEMANDA). Nunca
  se geocodifica al teclear: cada clic hace como mucho UNA petición saliente.
  Acción `gobo_obra_geocode` (POST, vista `gobo_proyecto_form`) → helper
  `gobo_geocode()` en `lib.php`, que consulta **Nominatim de OpenStreetMap**
  (gratuito y **sin clave API**; Google exige clave y facturación y no se puede
  configurar por el usuario). Cumple la política de uso de Nominatim:
  `User-Agent` identificativo, **máximo 1 petición/segundo** en toda la
  instalación (throttle server-side con el ajuste `gob_geocoding_last_call`) y
  **caché de resultados** en la nueva tabla `gob_geocache` (dirección
  consultada + coordenadas + nombre devuelto), de modo que una dirección ya
  localizada no vuelve a llamar al servicio. Timeout de 5 s (curl o
  `file_get_contents`), y degradación explícita: si no hay red, el servicio
  falla, devuelve algo no válido o no hay coincidencias, se muestra un mensaje
  claro y el formulario sigue editable — **nunca se inventan coordenadas ni se
  guarda nada en caché**.
- Nuevo ajuste `gob_geocoding_enabled` (**activado por defecto**): permite a
  empresas que no quieran llamadas salientes desactivar la geocodificación.
  Con el ajuste a 0 desaparece el botón «Localizar dirección» y las
  coordenadas se escriben a mano (el enlace a mapa y el mapa embebido siguen
  funcionando: son del navegador del usuario, no del servidor). Se cambia
  desde el propio formulario con la nueva acción `gobo_geo_config`.
- Nuevo: **mapa embebido de solo lectura** cuando hay coordenadas válidas
  (iframe `openstreetmap.org/export/embed.html` con marcador), tanto en el
  formulario —se actualiza al localizar la dirección o al teclear coordenadas—
  como en el bloque «Datos de la obra» de la ficha. Sin librerías JS nuevas ni
  dependencias vendorizadas (no hay Leaflet en el workspace).
- Nuevos helpers en `lib.php`: `gobo_geo_parse()` (valida "lat,lon" con rangos;
  el campo sigue admitiendo referencias textuales, que no producen mapa),
  `gobo_geo_format()`, `gobo_map_url()`, `gobo_map_url_google()`,
  `gobo_map_embed_url()`, `gobo_geocode()`, `gobo_geocoding_enabled()`,
  `gobo_geocache_ensure_schema()` (idempotente: crea `gob_geocache` en runtime
  en instalaciones anteriores a esta versión) y `gobo_geo_cache_key()`.
- Cambio de contrato: `gobo_obra_geocode` pasa de GET bajo `gobo_proyectos` a
  **POST bajo `gobo_proyecto_form`** (la vista desde la que se postea), con
  permiso `gobo_proyecto_form.editar`. La versión anterior geocodificaba
  automáticamente mientras se tecleaba la dirección, lo que bombardeaba el
  servicio público con una petición por pausa de escritura.
- Esquema: nueva tabla `gob_geocache` en `db/install.sqlite.sql`,
  `db/install.mysql.sql` y los dos `uninstall`. `public/status.php` cuenta ya
  10 tablas propias.

## 1.0.2 — 2026-07-27

- Nuevo: botón "Plazos próximos a vencer" en la cabecera del listado de obras
  (`gobo_proyectos`). Abre un modal (Alpine, patrón del comparador de
  proveedores de `gob_presupuestos`) con las obras cuya `fecha_fin_prevista`
  cae en los próximos N días (N = `gob_setting_get('gob_dias_alerta', 30)`,
  el mismo parámetro de Configuración > Parámetros del motor de `gob_base`;
  no se ha creado ningún ajuste nuevo), incluidas las ya vencidas. Excluye
  `terminada`/`entregada`, mismo criterio que el badge "retrasada" y el KPI
  "Retrasadas" del propio listado. Cada fila: número, nombre, cliente, fecha
  fin prevista, días restantes (negativos si vencida), progreso y enlace
  directo a la ficha. Nueva acción GET `gobo_obra_alertas` (bajo la vista
  `gobo_proyectos`, permiso `gobo_proyectos.ver`, no persiste nada).

## 1.0.1 — 2026-07-27

- Fix (crítico): no se podía crear ninguna obra. `gobo_obra_save` estaba
  declarada en el manifest bajo la vista `gobo_proyectos`, pero el formulario
  postea desde `gobo_proyecto_form` — el core no encuentra la acción bajo esa
  vista, no ejecuta nada y re-renderiza el formulario en blanco con 200 OK y
  sin ningún aviso (parecía que "no pasaba nada"). Reasignada a
  `gobo_proyecto_form` (permiso `gobo_proyecto_form.crear|editar`). Mismo
  desajuste vista/acción en `gobo_obra_estado` y `gobo_obra_cerrar` (declaradas
  bajo `gobo_proyectos` pero solo se postean desde `gobo_proyecto_detalle`):
  reasignadas también.
- Fix: 23 acciones usaban `$pdo` sin tomarlo de `$GLOBALS['pdo']` (el guard lo
  deja ahí, pero el core incluye cada acción en su propio ámbito, no hereda el
  `$pdo` de la vista) → `Call to a member function prepare() on null` en
  cuanto el guard pasaba. Añadido `$pdo = $GLOBALS['pdo'];` tras el require de
  lib.php en las 23 acciones afectadas.
- Fix: los errores de validación de `gobo_obra_save` no llevaban `msg`, así que
  el formulario se repoblaba con los campos en rojo pero sin ningún toast — de
  cara al usuario, indistinguible del fallo de persistencia de arriba. Ahora
  siempre hay un toast de error explícito. Éxito → `saved=creada|editada` con
  toast propio en la ficha ("Obra creada correctamente" / "Cambios guardados").
- Fix: enlaces de navegación con `href="router.php?…"` en bruto (fuera de
  `gob_nav_attrs()`/`gob_btn()`, así que el barrido de la 1.1.2 de gob_base no
  los tocó): «Editar» en el listado y los enlaces cruzados a presupuesto,
  pedidos y fichajes desde la ficha de obra. En producción el `hx-boost` del
  shell los interceptaba y devolvía al usuario al Dashboard general (o
  necesitaba un segundo clic). Reescritos con `gob_nav_attrs()` → `href`
  navegable a `admin.php` + fragmento htmx a `router.php`.
- Fix: el campo Geolocalización del formulario de obra no llevaba
  `autocomplete="off"` (Dirección sí) — el navegador autorrellenaba con
  direcciones/zonas anteriores del propio equipo, no del cliente actual.

## 1.0.0 — 2026-07-24

- Primera versión: troceo del dominio Obras del monolito CORECONS (gestion_obras intacto).
- 3 vistas, 25 acciones, 9 tablas propias (incl. libro mayor gob_costes con UNIQUE origen).
- Motor de coste real/desviación/progreso en lib.php; jobs diarios de desviaciones y progreso.
- Degradación por probes hacia finanzas/compras/presupuestos/RRHH/clientes360.
- Mounts: sidebar y panel de obras en la ficha de cliente del core.
