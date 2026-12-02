# Bitácora — módulo flota

## Relevo 2026-09-24 — configuración UIX y solo lectura

- Hecho: `views/config.php` adopta las primitivas core para inputs, botones,
  insignias de sistema y elección activa; CoreSelect declara el selector de
  reasignación. Quien solo tiene `ver` conserva los datos pero no recibe
  mutaciones; la comprobación usa `flota_config.gestionar` del router.
- Preservado: endpoints POST, guards, campos, payloads, fallback de preview y
  colores de estado configurables. No se alteraron acciones ni manifest.
- Verificado: prueba de contrato SQLite en modo lectura/gestión y PHP lint;
  el auditor reporta 40 hallazgos totales para la vista (35 referencias de
  paleta, 3 badges dinámicos de color de dominio y 2 campos que el escáner no
  interpreta aunque el HTML renderizado sí lleva `ui-field`). Sin rebaseline.
- Pendiente: smoke visual/autenticado en CRM real.
- Siguiente paso exacto: abrir en el CRM con cuentas de `ver` y `gestionar`,
  validar el layout de las filas de estado, el selector de color y el formulario
  de empresa; confirmar que las acciones siguen apareciendo solo con gestión.


## Relevo 2026-09-13 — verificación contra MySQL real

- Hecho: install idempotente y barrido de vistas/acciones contra MariaDB 10.11 real sin errores SQL; corregido `fputcsv` sin `escape` y la lectura sin `??` de `format` en exportaciones.
- Límite: acciones probadas con payload mínimo (validaciones y lecturas), no formularios completos.
- Siguiente paso exacto: comprobar a ojo en el CRM real (sigue pendiente del relevo del 11-sep).

## Relevo 2026-09-11 — alineación con el core (segunda pasada hecha)

- Hecho: barrido de conformidad (guard, endpoints públicos, hooks IA, manifiesto, docs) y segunda pasada (piel a primitivas del core, `data-fragment-script`, `nxConfirm()`, carpetas de negocio fuera del paquete); detalle en `CHANGELOG.md` y en la sección «Alineación con el contrato del core» de `README.md`.
- Siguiente paso exacto: **comprobar a ojo en el CRM real** que botones, campos y etiquetas migrados a las primitivas se ven bien (mismo alto que los del core; si un campo sale a ancho completo donde antes era estrecho, pedir `width = 'auto'`), y ejecutar desde la raíz del core `php scripts/validate_module_manifests.php` y `php scripts/audit_module_ui_primitives.php flota`; el techo de UI no debe subir. Después, atacar las desviaciones listadas en el README por tipo y fichero.

## 2026-07-27 — Resumen del importador miente cuando el lote se envía dos veces

- Reportado por el usuario: previsualización marcaba 1 fila válida, el botón
  decía "Confirmar e importar 1 vehículo", y tras confirmar el paso 3 mostró
  "0 vehículos insertados · 1 omitido" — pero el vehículo (Toyota Corolla
  8899ZXC) SÍ estaba en el inventario con todos sus datos. El usuario también
  notó clics accidentales (modal de subir documento, sección Medios) al
  cambiar de vista, sin llegar a guardar nada, y lo atribuyó a que "la SPA
  recicla identificadores al cambiar de vista".
- Causa real (confirmada leyendo `import_commit.php` y `views/importar.php`,
  y reproducida con un harness SQLite): `confirmar()` no comprobaba
  `this.cargando` al entrar, solo `!this.validas.length` — si el handler se
  disparaba dos veces para el mismo clic (compatible con la teoría del
  usuario: doble clic o un handler duplicado por el reciclado de nodos/ids de
  la SPA), salían DOS peticiones POST a `import_commit` con el mismo lote.
  La 1ª insertaba el vehículo de verdad (`insertados=1`). La 2ª, al construir
  `$enBd` desde la BD, ya veía esa matrícula (insertada por la 1ª) y la
  contaba como omitida (`insertados=0, omitidos=1`) — comportamiento correcto
  PARA esa 2ª petición en aislado, pero como ambas resuelven de forma
  asíncrona (`fetch`) y la última en resolver pisa `self.resultado` sin más,
  si la 2ª respuesta llegaba después de la 1ª, el usuario veía el resumen
  malo aunque la inserción real (de la 1ª) ya estuviera bien hecha.
- Fix en dos capas (ver detalle en CHANGELOG 1.0.8): guard `this.cargando` en
  el wizard + idempotencia server-side por `batch_token` (tabla nueva
  `fl_import_batches`) en `import_commit.php`, que devuelve el resultado
  cacheado de la 1ª petición ante cualquier reenvío del mismo lote en vez de
  reprocesarlo. Verificado con un harness PHP+SQLite real: reproducido el bug
  exacto sin token (2ª respuesta = "0 insertados/1 omitido" pisando la 1ª) y
  confirmado el fix con token (2ª respuesta = la misma que la 1ª, correcta).
- **Sobre "la navegación directa por URL a router.php redirige al
  Dashboard"**: confirmado, pero es comportamiento **intencional del core**,
  no un bug de flota — ya estaba documentado en `actions/vehiculo_save.php`
  desde antes: el core manda al Dashboard cualquier petición normal (sin
  cabecera `HX-Request`) a una vista con `menu:false` (`flota_importar`,
  `flota_vehiculo`, `flota_config`… todas menos `flota_panel`). Por eso
  `vehiculo_save.php` usa `HX-Location` en vez de `HX-Redirect` tras guardar.
  Repasado TODO el módulo: los enlaces internos (botones "Ver el inventario",
  "Ir al inventario", fichas, config…) ya usan `hx-get` + `hx-push-url` (o
  `HX-Location` en las acciones), nunca navegación completa — así que
  mientras se navegue con los botones de la app (como ya hace el usuario) no
  se dispara. No hay router.php ni el shell del core dentro de
  `/workspace/flota` (ni de `/workspace`): no es corregible desde este
  módulo, la regla vive en el router del core en producción.
- **Sobre los clics accidentales por ids reciclados**: no encontrados en el
  DOM propio de flota (sus ids llevan namespace `fl-`, p.ej. `fl-docs`) — es
  probablemente el shell/core reutilizando ids genéricos entre vistas, fuera
  del alcance de este módulo.

## 2026-07-27 — Documentos del vehículo migrados a la mediateca del core (Medios)

- Petición: que los documentos subidos en la ficha del vehículo se guarden en
  el módulo **Medios** del core (no en `storage/docs/` propio de flota) y
  sigan viéndose intactos al pulsar el ojo.
- `fl_save_documento_upload()` (nuevo, `includes/helpers.php`) guarda en
  `uploads/media/flota_vehiculo/<vehiculo_id>/` calculando la raíz con
  `fl_documentos_root()` (3 niveles arriba de `includes/`, validado con
  `is_file($raiz.'/db.php')` — mismo criterio que el resto del módulo para
  distinguir producción de preview standalone; en preview usa `/workspace`
  como pseudo-raíz). Mismo patrón ya validado en
  `proveedores/includes/documentos_helper.php::prov_documentos_root()`.
- `doc_upload.php` indexa en `core_media` con el mismo patrón best-effort de
  `proveedores/actions/upload_documento.php` (INSERT amplio con
  `path`/`mime_type`/`access_scope`; si falla por esquema, INSERT mínimo con
  solo `entity_type/entity_id/file_name`; si la tabla no existe, sigue sin
  `media_id`) y guarda ese `media_id` en `fl_documentos`.
- `fl_documento_path()` resuelve la ruta nueva (`uploads/media/…`) o, si no
  cuadra, la legada (`storage/docs/…`) — los documentos subidos antes de este
  cambio se siguen sirviendo igual. `doc_descargar.php?inline=1` (el ojo) no
  cambió: sigue sirviendo el fichero con su mime real y `Content-Disposition:
  inline`, se veía y se sigue viendo intacto en el navegador.
- `doc_delete.php` borra también la fila de `core_media` (por `media_id`) si
  existía.
- Migración requerida antes de desplegar: `db/migrate-2026-07-27-medios.*.sql`
  (columna `fl_documentos.media_id`); instalaciones nuevas ya la traen en
  `db/install.*.sql`.
- Verificado en preview: subida de fichero de prueba resuelve a
  `/workspace/uploads/media/flota_vehiculo/999/…`, se lee de vuelta con
  `fl_documento_path()` y un documento "legado" en `storage/docs/` se sigue
  resolviendo bien.

## 2026-07-27 — Exportar Excel abría el HTML literal en la celda A1

- Captura del usuario: el `.xls` descargado del inventario se abría en Numbers
  mostrando `<table border="1"><thead><tr><th style="background:#0f172a…`
  dentro de una única celda. Causa: `fl_export_emit('xls', …)` servía una
  tabla HTML con extensión `.xls` — técnica que depende de que la app de
  hojas de cálculo adivine el formato por sniffing, y el BOM UTF-8 delante de
  `<table` lo rompe. Fix: `fl_xlsx_emit()` en `includes/export.php` genera un
  XLSX real (OOXML) construyendo el ZIP a mano (`fl_zip_build`, solo zlib, sin
  ZipArchive) — mismo patrón que gestor_rrss/`gr_xlsx_emit`. El fichero pasa a
  llamarse `*.xlsx`. Verificado con `zipfile.testzip()` +
  `xml.dom.minidom.parseString()` sobre las 6 partes generadas.

## 2026-07-27 — 403 al abrir Configuración con rol que solo tiene "gestionar"

- **403 en `router.php?view=flota_config`**: el mount del botón de engranaje
  (`flota_config_button`) exige permiso `flota_config.gestionar`, pero
  `views/config.php` llamaba a `fl_require('ver')` — un grupo con "gestionar"
  concedido y "ver" sin marcar veía el botón y al pulsarlo recibía el 403 del
  cinturón de seguridad (`fl_require` → `GestorModulos::tienePermiso`). Fix:
  `fl_require()` acepta ahora una lista de permisos con OR (`fl_require(['ver',
  'gestionar'])` en config.php) — "gestionar" ya habilita ver su propia pantalla
  de configuración sin depender de que el permiso "ver" esté marcado aparte.

## 2026-07-27 — Menú Exportar translúcido, ráfaga de 503 y fallos mudos en Configuración

- **Exportar se veía translúcido con `opacity:1`, `z-index:200` y fondo blanco**
  (verificado con elementFromPoint: la capa y los clics estaban bien). Eso solo
  ocurre si la transparencia la pone un ANCESTRO: el shell staff lleva
  AutoAnimate y Motion One (ver UX_ANIMATION_MAP.md) y sus animaciones WAAPI se
  quedan sobre los contenedores de la cabecera — el computed style del panel
  sigue diciendo 1. Fix definitivo: el panel se saca del subárbol al abrirlo
  (portal a `<body>`, `position:fixed` calculado bajo el botón) y se estiliza por
  clase con `background`/`opacity` en `!important`. De paso fuera Alpine y fuera
  la transición de opacidad. **Patrón reutilizable para cualquier popover del
  módulo que herede animaciones del shell.**
- **503 en ráfaga al filtrar**: es el servidor, pero se reduce el número de
  peticiones — debounce 600ms + descarte por igualdad de query en
  `htmx:configRequest` (el `change` del blur repetía la consulta del `input`).
  Verificado con un stub de htmx: la 2ª petición idéntica se cancela.
- **afterRequest/sendAbort en la consola de flota_config**: cada guardado de fila
  recargaba `#main-content`, abortando peticiones a medias. Renombrar/recolorear/
  activar un estado y renombrar una fuente ya no recargan nada (el cambio se ve
  en vivo); alta, borrado y cambio de orden sí, y las recargas se coalescen
  (3 seguidas → 1 petición).
- **Alta muda de fuentes/estados**: si el input se rellenaba sin evento `input`
  (autocompletado/pegado por script), `x-model` no se enteraba y se enviaba vacío
  sin avisar. Nuevo `flVal(cmp, ref, prop)`: manda el DOM (con `x-ref`),
  resincroniza Alpine y, si está vacío, toast de aviso. **Lección: nunca enviar
  solo desde el estado de Alpine en formularios de una línea.**

## 2026-07-27 — Falso positivo al guardar datos de empresa + desfase de un día

- **Datos de empresa no persistían** aunque `config_save` devolvía 200 y la UI
  mostraba el nombre nuevo (la previsualización es Alpine puro, de ahí el falso
  positivo visual). Causa: `fl_setting_set()` escribía SOLO en `core_settings`
  con un upsert que asume PK en `setting_key` + columna `setting_group`, y
  **tragaba cualquier excepción en silencio** devolviendo `void`; la acción
  respondía «Guardado correctamente» siempre. Fix en tres partes:
  1. Tabla propia `fl_settings` (clave/valor) como fuente de verdad de los
     ajustes del módulo — install SQL de ambos motores, migración
     `migrate-2026-07-27-settings.*.sql`, DROP en los uninstall y
     `fl_settings_ensure()` con CREATE IF NOT EXISTS en runtime (excepción
     consciente a «el esquema solo vive en SQL»: en instalaciones existentes el
     install no se vuelve a ejecutar).
  2. `core_settings` sigue actualizándose best effort, con UPDATE primero
     (arrastra duplicados si la tabla no tiene índice único) e INSERT con y sin
     `setting_group`; la lectura toma el último valor no vacío.
  3. `fl_setting_set()` devuelve bool releyendo el valor y `config_save`
     responde error real si no se pudo escribir. **Sin falsos positivos.**
- Typo de la misma familia que en google_bussines: el PDF leía
  `fl_empresa_lofl_url` (sed entre módulos) → el logo NUNCA salía. Corregido a
  `fl_empresa_logo_url` / `brand_logo_url`.
- **Desfase de un día** en fechas (fuente creada «ayer», fecha precargada de la
  reserva): el servidor corre en UTC y `date('Y-m-d')` da el día anterior entre
  las 00:00 y las 02:00 de España. Nuevos `fl_tz()` / `fl_now()` / `fl_today()`
  (ajuste `fl_timezone` → `timezone` del core → Europe/Madrid) y barrido de
  TODO el módulo: ni un `date('Y-m-d…')` suelto (salvo formateo de fechas ya
  dadas y nombres de fichero). NO se toca `date_default_timezone_set()` para no
  alterar el core. El widget de dashboard también dejó de usar `CURDATE()`.
- `window.FLOTA_VERSION` (constante `FL_VERSION`, espejo del manifest) para
  poder comprobar en consola qué build está sirviendo el core: los fixes de
  1.0.1/1.0.2 se reportaron como «siguen presentes» y con esto se descarta
  caché/OPcache/copia antigua sin adivinar.


## 2026-07-21 — 500 en vehiculo_save en producción: falta migración

- El guardado escribía `comercial_id`/`comision_pct` y la tabla de producción
  no las tiene → 500. En preview funcionaba (ALTER aplicado a mano).
- Añadido `db/migrate-2026-07-21-comercial.mysql.sql` con el ALTER + la
  limpieza de origen_texto. **Ejecutarlo en producción antes de desplegar.**
- Incidente colateral en preview: la prueba del save renormalizó la matrícula
  del vehículo 1 ('1234 LKD'→'1234LKD'), el guard del seed dejó de encontrarla
  y el seed se re-ejecutó duplicando el vehículo 1 (id 16) antes de abortar por
  UNIQUE. Limpiado y restaurado. Ojo: el guard del seed depende de la matrícula
  EXACTA con espacio; vehiculo_save normaliza matrículas al guardar, así que
  editar el vehículo 1 en el preview vuelve a romper el guard.

## 2026-07-21 — Cards con borde definido + fuente/origen diferenciados

- Cards (KPIs `fl-kpi-card` y tarjetas `fl-card`) con estilo core fijado en el
  CSS scoped: borde #e2e8f0 explícito con !important, radius 12, sombra suave
  y hover con borde indigo + elevación — ningún tema puede lavar el borde.
- Bug: `import_commit` copiaba el nombre de la fuente en `origen_texto`, por
  eso "Fuente de adquisición" y "Cliente/proveedor de origen" salían idénticos
  en vehículos importados. Fix: origen_texto=NULL en import (la plantilla no
  trae ese dato). **Producción**: limpiar filas ya importadas con
  `UPDATE fl_vehiculos SET origen_texto = NULL WHERE origen_texto IN (SELECT nombre FROM fl_fuentes);`
- Form: campos diferenciados — "Fuente de adquisición" (hint: canal por el que
  llegó) y renombrado "Entregado por (cliente / proveedor)" (hint: quién lo
  entregó, CRM o texto libre) con placeholders distintos.

## 2026-07-21 — Tarjetas del panel: foto y card a tamaño uniforme

- Las fotos de la vista tarjetas dependían de `block`/`aspect-video` de
  Tailwind; en producción (Tailwind recortado) el enlace quedaba inline, el
  aspect-ratio no aplicaba y las imágenes grandes salían a tamaño natural.
- Fix: clases propias `fl-card-media` (área 16/9 fija, `object-fit:cover`
  centrado, fallback height:170px sin soporte aspect-ratio) y `fl-card`
  (flex column a altura completa de la fila del grid → todas las cards
  iguales), definidas en el CSS scoped de `fl_shared_js()`. La imagen se
  recorta encuadrada al centro sea cual sea su tamaño original.

## 2026-07-21 — Cabeceras de tabla inmunes al tema

- El tema del core repinta los `thead` (unas veces oscuro, otras claro) y las
  clases Tailwind del módulo perdían: texto invisible. Fix definitivo: CSS
  scoped en `fl_shared_js()` (lo cargan las 5 vistas) que fija fondo `#0f172a`
  y texto blanco con `!important` bajo `[data-module-root="flota"] thead` —
  el fondo y el color viajan juntos, ningún tema puede separar uno del otro.
- Las cards del módulo ya usan el estándar de los módulos core
  (`bg-surface rounded-xl border border-slate-200`, mismo patrón que
  gestion_obras): sin cambios.

## 2026-07-21 — Precio unificado + comercial asignado con % de comisión

- `precio_adquisicion` duplicaba a `precio_compra` (el propio seed escribía el
  mismo valor en ambos). Unificado en `precio_compra` (sección Precios, ya
  admin-only): eliminado del form, ficha, save, plantilla CSV e install SQL.
  Compat import: si un CSV viejo trae `precio_adquisicion` y no
  `precio_compra`, se acepta como alias. En BDs existentes la columna queda
  huérfana (inofensiva); no se hace DROP.
- Nuevo: `comercial_id` (FK lógica a `users` del core) y `comision_pct`
  (0–100, % sobre precio de venta) en `fl_vehiculos` — install SQLite/MySQL +
  ALTER aplicado a la BD del preview. Form: select de usuarios + input % en la
  sección Precios. Ficha: comercial con avatar + "% · importe€" calculado en el
  bloque Adquisición. Historial: el diff registra el nombre del comercial (no
  el id) — `users` añadida a la whitelist de `fl_fetch()`.
- Verificado end-to-end: alta con comercial 2 al 3,5% → edición a comercial 3
  al 5% → historial con nombres → ficha renderiza "5,00 % · 1.375,00 €";
  plantilla CSV sin la columna vieja; form y ficha sin rastro de
  precio_adquisicion; lint limpio en los 8 ficheros tocados.

## 2026-07-21 — Iconos modernizados + fix pasos duplicados en importar

- Barrido de glifos al catálogo moderno de Lucide 0.453 (bundle local):
  `car`→`car-front`, `check-circle-2`→`circle-check-big`, `x-circle`→`circle-x`,
  `pencil`→`square-pen`, `loader-2`→`loader-circle`, `image-plus`→`image-up`,
  `upload`→`cloud-upload`; KPIs del panel: `circle-check`→`circle-check-big`,
  `bookmark`→`bookmark-check`, `piggy-bank`→`badge-euro`. Afecta también a los
  iconos pasados como argumento (fl_page_header/fl_btn/fl_empty/fl_type_icon).
- Bug producción: el indicador de 3 pasos de importar salía duplicado. Causa:
  `<template x-for>` sobre un array constante — al re-inicializar Alpine tras
  un swap de htmx los nodos ya generados quedan en el DOM y el x-for los vuelve
  a crear. Fix: renderizar estático en PHP (mismo aspecto, :class por paso).
  Misma corrección preventiva en las 2 paletas de color de config.php
  (`window.flColorTokens`). Regla: nunca x-for sobre datos constantes en vistas
  que viajan por htmx; renderizarlos en servidor.

## 2026-07-21 — Contraste con tema oscuro de cabeceras e iconos

- El tema de producción pinta oscuras las cabeceras de tabla; los `<th>` del
  módulo usaban `text-secondary` (gris) y quedaban ilegibles. Ahora el módulo
  es dueño del look: todos los `<thead>` en `bg-slate-900` explícito y
  `fl_th`/`fl_th_plain` (+ th manuales de importar) en `text-white/80`,
  flecha de orden en `text-indigo-300`.
- Iconos reforzados: chip del título de página (`fl_page_header`) pasa de
  indigo-50/indigo-600 a fondo `bg-indigo-600` con icono blanco; iconos de
  KPI (`fl_kpis`) ahora van dentro de un chip de color (clases `badge`);
  estados vacíos (`fl_empty`, vista tarjetas del panel) con círculo
  slate-100 e icono `slate-500`; todos los lucide `text-slate-300`
  (placeholders de foto, coche del form, etc.) subidos a `slate-400/500`.

## 2026-07-21 — Fix: x-data roto en configuración

- Bug: en `views/config.php` las filas de estados y fuentes generaban el
  `x-data` concatenando `json_encode()` por campo dentro del atributo con
  comillas dobles. `JSON_HEX_QUOT` escapa comillas internas del texto pero no
  las delimitadoras del string JSON, así que el atributo se cortaba en la
  primera (`nombre: "En tránsito"`) y Alpine fallaba en cascada
  (`Unexpected token '}'`, `activo/cls/nombre is not defined`, atributos
  fantasma tipo `essistema: vehiculos: 0`).
- Fix: un solo `json_encode()` del objeto completo envuelto en `s()`
  (htmlspecialchars), mismo patrón que ya usaba `vehiculo.php` para el
  lightbox de fotos. Verificado renderizando `flota_config` por el router:
  10 filas con JSON válido y atributo bien escapado.
- Regla para futuras vistas: JSON dentro de atributo HTML siempre vía
  `s(json_encode($obj))`; los flags `JSON_HEX_*` solo bastan dentro de
  `<script>`.

## 2026-07-14 — Generación v1.0.0

- Contrato primero: manifest (5 vistas, 27 acciones), esquema `fl_*` (7 tablas,
  maestros en el install), BUILD_SPEC.md; includes adaptados del estándar
  gestion_obras (ui/export) + helpers propios con portabilidad SQLite/MySQL.
- Generación por olas de agentes (≤3 en paralelo): 1A panel+import/export,
  1B ficha+fotos+docs, 1C formulario+acciones vehículo; 2A operaciones+clientes,
  2B configuración+seed.
- Fix durante 2B: `fl_setting_set` fallaba en el preview porque su
  `core_settings` no tiene columna `setting_group`; añadido fallback upsert
  sin esa columna (producción usa el camino original).
- Decisión: `doc_upload`/`cliente_crear` aceptan alias de nombres de campo
  (`nombre|name`, `telefono|phone`, `motivo|motivo_cancelacion`) para tolerar
  ambas convenciones entre vista y acción.
- Verificación final sobre BD reconstruida desde cero: lint completo, manifest
  vs disco 0 faltantes, barrido de render de las 5 vistas + partials sin
  warnings, flujo estrella end-to-end (alta → matrícula en vivo → reserva →
  conversión en venta con precio negociado → foto → export CSV → soft delete)
  y smoke greps de portabilidad/hx-boost limpios.
- Pendiente recomendado antes del despliegue a producción: barrido contra
  MariaDB real + fakeroot (`/modules/flota/...`) como se hizo con
  gestion_obras (harness en scratchpad de sesiones anteriores).
