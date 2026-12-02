# Changelog — módulo flota

## Sin cambio de versión — 2026-09-24 · configuración bajo contrato UIX

- `views/config.php` compone `ui_field_classes()`, `ui_button_classes()`,
  `ui_badge_classes()`, CoreChoice y CoreSelect sin cambiar rutas, acciones ni
  payloads. Se preserva la paleta de color configurable como dato de dominio.
- La vista sigue disponible para `ver`, pero solo `flota_config.gestionar`
  publica controles de edición/alta/borrado en el CRM; los valores quedan
  visibles en modo lectura. Preview standalone conserva su fallback.
- Añadido `tools/config_uix_contract_test.php`: renderiza permisos, campos,
  acciones y primitivas sobre SQLite en memoria.




## Sin cambio de versión — 2026-09-13 · verificación contra MySQL real

- **Instalador verificado en MariaDB 10.11** (modo estricto, `EMULATE_PREPARES=false`): `db/install.mysql.sql` aplica sin errores y es idempotente en segunda pasada.
- **Vistas y acciones sin errores SQL** en un barrido completo contra MySQL con datos sembrados.
- **`fputcsv()` con `escape` explícito** en `actions/vehiculo_export.php`, `actions/import_template.php` e `includes/export.php`: en PHP 8.4 omitirlo emite un aviso de obsoleto que, con `display_errors` activo, se colaría dentro del CSV descargado. Mismo resultado byte a byte.
- **Exportación sin `format` en el POST:** la segunda lectura de `$_POST['format']` no llevaba `??`; daba aviso y dejaba el formato vacío en vez de `csv`. Ahora cae a `csv`.

## Sin cambio de versión — 2026-09-11 · tercera pasada (resto de piel, insignias y guards)

- **Piel: 11 controles de `views/` y `mounts/` migrados en total** a las primitivas del core (dos pasadas: cadenas exactas y conversor por señales de clase: variante por fondo/borde, escalón por `py-*`, ancho `auto` si no había `w-full`, familia `mono`; la geometría se conserva en el marcado; se excluyen los controles con clase condicional en PHP o Alpine y los que usan clases propias del módulo). Quedan **83** con piel a mano por esas exclusiones: deuda bajo el trinquete, no aumentar.
- **Insignias por tono semántico:** `xx_badge()` y `xx_countdown_chip()` del kit traducen el token de color del catálogo (`emerald`, `amber`, `red`, `indigo`…) a `ui_badge_classes('success'|'warning'|'danger'|'info'|'special'|'neutral', 'soft', 'sm')` mediante `xx_badge_tone()`; el punto de estado hereda el color (`bg-current`). Los catálogos no cambian.

## Sin cambio de versión — 2026-09-11 · segunda pasada de alineación con el core

Corrección de las desviaciones que la primera pasada dejó documentadas. Sin cambios funcionales.

- **Piel: kit compartido migrado a las primitivas del core.** `includes/ui.php` (`fl_btn`, `fl_input_cls`, `fl_label`) ahora delega en `ui_button_classes()`, `ui_field_classes()` y `ui_field_label_classes()`. El fichero lleva un bloque de *shims* (`if (!function_exists('ui_button_classes'))`) que solo se ejecuta fuera del core (harness de preview) y reproduce la piel anterior; en producción gana la primitiva real.
- **Piel: 6 controles de `views/` y `mounts/` migrados** a `ui_field_classes()` / `ui_button_classes()` / `ui_field_label_classes()` (cadenas de clases exactas → primitiva; la geometría —`mt-1`, `flex-1`, `hidden`— se queda en el marcado). Quedan **81** controles con piel a mano (tipos y variantes no mapeables mecánicamente): deuda bajo el trinquete, no aumentar.
- **Sin ficheros de negocio en el paquete:** `storage/fotos y storage/docs` movida a `modules/_legacy_storage/flota/` (reversible). El código ya escribía por `app_module_upload_dir('flota', …)`; la carpeta era resto de seeds/pruebas.
- `db/seed.preview.php` ya no escribe en `storage/` del módulo: usa `app_module_upload_dir()` o un temporal del sistema.

## Sin cambio de versión — 2026-09-11 · alineación con el contrato del core

Barrido de conformidad con la documentación del core revisada el 10-sep-2026 (EXTERNAL_DEV_GUIDE §2.1, §3.1, §6.2, §7 y checklist §8). Sin cambios funcionales.

- Guard común (`actions/_guard.php`): obtiene el gestor con `GestorModulos::compartido($pdo, $raiz)` cuando el core lo expone (instancia compartida de la petición, sin reescanear el registro) y cae a `new GestorModulos(...)` en cores anteriores. Sin cambio funcional.
- Endpoints públicos autocontenidos (`public/status.php`): el bootstrap busca primero `<raíz>/db.php` del core real y solo después `modules/db.php`, que el core define como harness legado de preview y no como bootstrap válido. Al entrar por `router.php` no cambia nada.
- Hooks IA (`hooks/ai_customer_context.php`): el callable acepta además `$collector` y registra el bloque con `addBlock()` cuando el core lo pasa; conserva el retorno de texto plano.
- README: nueva sección «Alineación con el contrato del core» con lo verificado y las desviaciones pendientes, y declaración de adopción UIX por familia.

## 1.1.1 — 2026-07-30

- **`fl_settings_ensure()` ya no mata transacciones abiertas.** Su
  `CREATE TABLE IF NOT EXISTS` en runtime provoca en MySQL un COMMIT implícito
  aunque la tabla ya exista; como `fl_now()` acaba pasando por ahí (zona
  horaria vía `fl_setting_get`), cualquier acción que llamara a `fl_now()`,
  `fl_fuente_touch()` o `fl_historial_log()` por primera vez DENTRO de una
  transacción la cerraba sin querer (falso «There is no active transaction» en
  el volcado desde Captación; las operaciones de reserva/venta tenían el mismo
  riesgo latente). Ahora la existencia de `fl_settings` se comprueba con un
  SELECT (sin DDL) y la tabla solo se crea fuera de transacción.

## 1.1.0 — 2026-07-29

- **Los datos de una captación llegan ahora COMPLETOS al inventario, cada uno a
  su campo.** Hasta ahora, «Pasar a inventario» copiaba a columnas propias solo
  la identificación y el precio; la fecha de matriculación, la cilindrada, la
  etiqueta medioambiental, la ITV, el número de propietarios, el uso anterior,
  el equipamiento y las llaves, el estado físico, las averías y las
  observaciones se apelotonaban como texto plano dentro de
  `fl_vehiculos.notas`, donde no se podían filtrar, editar ni exportar.
  `fl_vehiculos` incorpora **35 columnas nuevas** con los MISMOS nombres y
  semántica que `cv_captaciones` (`fecha_matriculacion`, `cilindrada`,
  `etiqueta_dgt`, `itv_vigente`, `itv_caducidad`, `num_propietarios`,
  `uso_anterior`, `tiene_cargas`, `cargas_importe`, `cargas_entidad`,
  `embargos`, `impuesto_al_dia`, `siniestros`, `siniestros_desc`, `num_llaves`,
  `mando_adicional`, `manuales`, `rueda_repuesto`, `gato_herramientas`,
  `alfombrillas`, `chaleco_triangulos`, `extras`, `estado_carroceria`,
  `danos_desc`, `estado_pintura`, `estado_tapiceria`, `estado_neumaticos`,
  `correa_cambiada`, `correa_km`, `testigos`, `testigos_desc`, `arranca_ok`,
  `averias`, `obs_mecanicas`) más el enlace inverso `captacion_id`.
  **Requiere la migración `db/migrate-2026-07-29-captacion.{mysql,sqlite}.sql`**
  (en instalaciones existentes el install no se vuelve a ejecutar). `notas`
  queda para las notas internas de la captación y nada más.
- **La ficha del vehículo muestra esos datos**: tres secciones nuevas —
  «Situación legal y administrativa» (ITV y caducidad, propietarios, uso
  anterior, impuesto, cargas con importe y entidad, embargos, siniestros),
  «Equipamiento y llaves» y «Estado físico y mecánico» (carrocería, pintura,
  tapicería, neumáticos, correa, testigos, daños, averías y observaciones), con
  chips de color y Sí/No semánticos. La tarjeta de Adquisición incluye
  **«Ver la captación de origen»** (quién la captó y en qué plataforma; consulta
  a `cv_captaciones` con try/catch por si el módulo no está instalado) y la
  guía interactiva de la ficha cubre las secciones nuevas.
- **El formulario deja editarlos**: tres secciones colapsables nuevas
  (plegadas por defecto) en `flota_vehiculo_form`, con desplegables que usan las
  CLAVES exactas de captación — catálogos nuevos `fl_etiquetas_dgt()`,
  `fl_usos_anteriores()`, `fl_num_llaves()`, `fl_ruedas_repuesto()`,
  `fl_estados_generales()`, `fl_estados_pintura()` y `fl_estados_neumaticos()`,
  más la definición común `fl_campos_captacion()`. `vehiculo_save` los valida,
  los guarda y los audita en `fl_historial` con valores legibles («ITV en vigor:
  Sí → No»). Las casillas llevan un `hidden` con 0 delante para que desmarcar
  llegue al servidor.
- `fl_combustibles()` añade `hibrido_enchufable` y `gnc`: eran claves válidas en
  captación que no existían en inventario, así que ese dato se perdía en el
  volcado.

## 1.0.8 — 2026-07-27

- **Resumen de "Importar vehículos" (paso 3) podía reportar "0 insertados"
  aunque el vehículo se hubiera insertado bien**: si `confirmar()` se
  disparaba dos veces para el mismo lote (doble clic, o un handler duplicado
  tras un cambio de vista de la SPA), la 2ª petición a `import_commit` veía
  la matrícula ya insertada por la 1ª y respondía "0 insertados · 1 omitido"
  — y esa respuesta, al llegar después, pisaba en pantalla el resumen
  correcto de la 1ª. Fix en dos capas: (1) `confirmar()`/`previsualizar()` en
  `views/importar.php` ahora son no-op si ya hay una petición en curso
  (`this.cargando`), y (2) `import_commit.php` acepta un `batch_token` por
  lote (generado una vez en el wizard) e idempotencia server-side vía la
  nueva tabla `fl_import_batches`: una 2ª petición con el mismo token
  devuelve el resultado cacheado de la 1ª en vez de reprocesar. Reproducido y
  verificado con un harness SQLite (dos peticiones idénticas → antes: 2ª
  pisaba con "0 insertados"; después: 2ª devuelve el resultado bueno de la
  1ª). Requiere migración `db/migrate-2026-07-27-import-batches.*.sql`.

## 1.0.7 — 2026-07-27

- Los **documentos del vehículo** (`doc_upload`) se guardan ahora en la
  mediateca del core (`uploads/media/flota_vehiculo/<id>/`, README_MEDIOS.md
  §4) e indexan en `core_media` (best-effort, con fallback si el esquema no
  encaja o la tabla no existe), en vez de `storage/docs/` propio del módulo —
  así el fichero también aparece en Medios. `doc_delete` borra su fila de
  `core_media` si tenía `media_id`. El visor del ojo (`doc_descargar.php?
  inline=1`) sigue mostrando el fichero intacto en el navegador sin cambios
  de UI; `fl_documento_path()` resuelve tanto la ruta nueva como la legada
  (documentos ya subidos en `storage/docs/` antes de este cambio siguen
  sirviéndose igual). Requiere migración `db/migrate-2026-07-27-medios.*.sql`
  (columna `media_id` en `fl_documentos`) antes de desplegar.

## 1.0.6 — 2026-07-27

- **Export "Excel" del inventario genera ahora un XLSX real** (OOXML+ZIP
  propio, sin dependencias) en vez de servir la tabla HTML con extensión
  `.xls`: al abrirlo, Excel/Numbers ya no mostraban una hoja utilizable sino
  el marcado `<table>…` literal dentro de la celda A1. `fl_export_emit('xls',
  …)` delega en `fl_xlsx_emit()`; cabecera en negrita sobre fondo oscuro,
  columnas numéricas puras (años, etc.) como valor `<v>` y el resto como texto
  inline. Verificado abriendo el fichero generado con `zipfile`/`xml.dom.minidom`.

## 1.0.5 — 2026-07-27

- El **selector rápido de estado** de la ficha del vehículo pasa al mismo popover
  portado a `<body>` que el menú Exportar (controlador `fl-pop`, sin Alpine): era
  el único sitio que quedaba con el patrón que se transparentaba al heredar las
  animaciones del shell.
- Las **paletas de color de Configuración** se blindan con `.fl-pop-solid`
  (fondo y opacidad propios con `!important`). No se portan a `<body>` porque
  sus botones dependen del scope de Alpine de cada fila; si alguna vez se ven
  translúcidas, el arreglo es el mismo portal.

## 1.0.4 — 2026-07-27

- **Menú «Exportar» translúcido**: el panel ya no cuelga de la cabecera (donde
  heredaba la opacidad de las animaciones del shell —AutoAnimate/Motion One
  dejan animaciones WAAPI en los contenedores—, de ahí que se transparentara con
  `opacity:1` y el z-index correcto). Al abrirse se traslada a `<body>` con
  posición fija calculada bajo el botón, fondo y opacidad con `!important`, y se
  cierra con clic fuera, Escape, envío del formulario o swap de htmx. De paso se
  quitó Alpine y la transición de opacidad de ese componente.
- **Menos ráfaga de peticiones al filtrar** (los 503 son del servidor, pero se le
  mandan bastantes menos): debounce de 600ms y descarte de peticiones idénticas
  a la anterior — al soltar el foco, el `change` repetía exactamente la consulta
  que el `input` ya había lanzado.
- **Errores htmx en consola en Configuración** (afterRequest/sendAbort): venían
  de recargar `#main-content` en cada guardado, abortando peticiones a medias.
  Ahora renombrar, recolorear o activar/desactivar un estado (y renombrar una
  fuente) NO recargan la vista —el cambio ya se ve en vivo—, solo lo hacen el
  alta, el borrado y el cambio de orden, y las recargas se coalescen.
- **Fallo mudo al añadir fuentes/estados**: si el campo se rellenaba sin disparar
  `input` (autocompletado, pegado por script), `x-model` no se enteraba y el alta
  se enviaba vacía sin avisar. Ahora el valor se lee del DOM (con resincronización
  de Alpine) y un nombre vacío siempre avisa con un toast.

## 1.0.3 — 2026-07-27

- **Los datos de empresa ya se guardan de verdad.** `fl_setting_set()` escribía
  solo en `core_settings` asumiendo su esquema y tragaba los errores en silencio
  (la acción respondía «Guardado correctamente» sin haber escrito nada). Ahora la
  fuente de verdad es la tabla propia `fl_settings` (install + migración
  `migrate-2026-07-27-settings.*.sql` + creación idempotente en runtime para
  instalaciones ya existentes), `core_settings` se actualiza best effort, la
  lectura tolera duplicados y `config_save` devuelve error real si no persiste.
- Corregido el typo `fl_empresa_lofl_url` → `fl_empresa_logo_url`: el logo de
  empresa nunca aparecía en la cabecera de los PDF.
- **Desfase de un día en las fechas** (fuente creada «ayer», fecha precargada de
  la reserva): el servidor corre en UTC. Nuevos `fl_tz()`/`fl_now()`/`fl_today()`
  con zona `fl_timezone` → `timezone` del core → `Europe/Madrid`, aplicados a
  todo el módulo (acciones, vistas, historial, widget de dashboard).
- `window.FLOTA_VERSION` expone la versión del módulo en el navegador para poder
  comprobar qué build se está sirviendo.

## 1.0.2 — 2026-07-27

Correcciones funcionales del panel y del guardado:

- Filtros: el precio máximo (y las fechas) filtraban solo al perder el foco; el
  `hx-trigger` del formulario escucha ahora `input` en TODOS los campos con
  debounce de 400ms, igual que la búsqueda. Se acabaron los `pmax=` vacíos.
- Filtros: `hx-sync="this:replace"` — al teclear rápido, cada petición cancela
  la anterior en vuelo (menos carga y sin respuestas fuera de orden), y un
  reintento silencioso ante 502/503/504 del servidor.
- Se elimina el hidden `view` del formulario de filtros: ya viajaba en la URL de
  `hx-get` y salía duplicado (`view=flota_panel&view=flota_panel`).
- Los KPIs se calculan sobre el resultado filtrado (todos los filtros menos
  `estado`/`vm`, que cada card impone), con nota «con los filtros activos»;
  «Total en stock» ya solo suelta `estado`/`vm` en vez de limpiar todo.
- `vehiculo_save` responde con `HX-Location` (y `Location` 303 sin htmx) en vez
  de `HX-Redirect`: tras guardar se aterriza en la ficha del vehículo y no en el
  Dashboard.
- Configuración: el botón «Guardar datos de empresa» se aparta también del
  carril del FAB del chat en pantallas anchas (además del hueco inferior).

## 1.0.1 — 2026-07-27

Correcciones de maquetación y accesibilidad reportadas en revisión:

- Configuración: hueco inferior en la página para que «Guardar datos de empresa»
  no quede bajo el FAB del chat del core.
- Configuración: las filas de «Estados del ciclo de vida» pasan a rejilla de
  columnas fijas (un nombre largo ya no empujaba el botón Guardar a otra línea).
- Menú «Exportar» y paletas de color: `z-index` por estilo inline (el Tailwind
  compilado del core no trae `z-50`/`z-30`) y las cards de KPI fijadas al nivel 0,
  para que ningún panel desplegable quede tapado.
- Formulario de vehículo: los campos con `*` llevan `required`/`aria-required`
  (validación nativa además de la del servidor), con reapertura automática de la
  sección colapsada que contenga un campo inválido.

## 1.0.0 — 2026-07-14

Primera versión completa del módulo de compraventa de vehículos:

- Inventario con vista dual tabla ⇄ tarjetas, KPIs, búsqueda en tiempo real,
  filtros (estado/marca/fechas/precio), orden, paginación y días en stock.
- Ficha de vehículo con galería (lightbox, foto principal, reordenación),
  documentos tipados, ubicación editable, precios (compra solo-admin),
  adquisición e historial de cambios completo.
- Formulario con secciones colapsables, tabindex + Enter→siguiente campo y
  validación de matrícula en vivo (verde/rojo).
- Ciclo de vida configurable: 6 estados de sistema + estados personalizados
  con color; eliminación con reasignación.
- Operaciones de reserva/venta vinculadas a clientes del CRM (señal, precio
  final negociado, conversión de reserva en venta, cancelación con motivo);
  cambios de estado automáticos; histórico de vínculos inmutable.
- Fuentes de adquisición como lista viva (texto nuevo se guarda para el futuro).
- Exportación CSV/Excel/PDF por mes/año/rango/filtros e importación CSV en
  3 pasos con plantilla y validación de matrículas duplicadas.
- Soft delete de vehículos (siempre consultables en histórico).
- Mounts (sidebar, dashboard, perfil de cliente, configuración), hook
  `ai.context.customer` y endpoint público `flota/status`.
- SQL portable SQLite/MySQL (helpers `fl_sql_*`); installs idempotentes con
  datos maestros incluidos.
