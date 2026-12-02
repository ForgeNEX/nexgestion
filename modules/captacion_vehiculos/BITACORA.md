# Bitácora · Captación de vehículos

## Relevo 2026-09-25 — exportación compartida

- `includes/export.php::cv_export_menu()` usa CoreField/CoreSelect nativo para periodo/mes/año/rango y CoreButton para abrir y elegir CSV/Excel/PDF. Mantiene nombres y valores POST, filtros actuales serializados, `target="_blank"`, `hx-boost="false"`, el `onchange` de visibilidad y las dos rutas de exportación con sus permisos del manifest.
- `tests/captacion_export_menu_ui_contract_test.php` verifica HTML, parámetros, las dos vistas consumidoras, permisos y método POST. Prueba y PHP lint pasan; módulo 640 → 619, sin rebaseline.
- Siguiente paso exacto: inspeccionar `views/ranking.php` (8 campos estrictos, según la auditoría actual) con sus datos, callers, permisos y contratos; separar controles de filtros/exportación de los inputs de configuración del ranking. Excluir `modules_lab/` y `docker/`.

## Relevo 2026-09-25 — ranking y exportación

- `views/ranking.php` adopta CoreField/CoreSelect nativo para fechas, periodo y filtros; CoreChoice para `cols[]`; CoreButton para el trigger/formats. Se corrige la piel falsa de las fechas Desde/Hasta, que usaban `ui_field_label_classes()` sobre `<input>`.
- Se conservan filtros GET y su estado tras HTMX (`#cv-ranking-region`, `outerHTML`, sincronización `htmx:afterSettle`), así como POST `_blank` a `ranking_export`, periodos, formatos, filtros y columnas. La prueba focal y PHP lint pasan; Captación 619 → 597, sin rebaseline.
- Siguiente paso exacto: inspeccionar los siete campos detectados en `views/scrapeados.php`, sus callers, opciones, permisos/actions del manifest y ciclo de asignación/duplicados; no tocar los flujos hasta validar contratos. Excluir `modules_lab/` y `docker/`.

## Relevo 2026-09-24 — panel y picker CorePines

- `views/panel.php`: `pedirOpcion()` y `pedirTexto()` reutilizan un modal CorePines; las opciones, títulos y motivos se insertan como texto y el select dinámico declara CoreSelect nativo. Fechas/precios usan CoreForm, casillas CoreChoice, vista kanban/tabla CoreSelectable y acciones masivas CoreButton.
- Se preservan callbacks, parámetros GET, permisos, estado `cvVista`, payloads, región `#cv-panel-region` y su swap `outerHTML`; los colores configurables de columnas siguen siendo dato de dominio.
- Runtime JSDOM verifica foco, retorno, Escape/cancelar, texto no ejecutable, CoreSelect y contrato GET/HTMX. PHP lint, runtime CorePines modal, guard JS/Alpine, auditoría estricta focal y diff-check pasan. Vista sin campos/botones/seleccionados; módulo 675 → 640, sin rebaseline. Smoke autenticado/visual pendiente.
- Siguiente paso exacto: inspeccionar el diff preexistente de `energia/views/panel.php`, sus callers y contrato; no solapar ni descartar cambios ajenos.

## Relevo 2026-09-24 — primitivas del formulario

- `views/form.php`: teléfono preflight y confirmación usan CoreForm/CoreChoice; guardar, comprobar, cancelar, borradores y botones de candidatos generados por JS usan CoreButton. El runtime consume clases Core desde `data-cv-cfg`. Los paneles usan tonos Theme V2 por severidad: bloqueo `danger`, aviso `warning`, archivo `info`, liberada `neutral`, cliente/borrador `special`, libre `success`.
- Conservados el preflight oculto por servidor, alta mínima nombre/teléfono, rutas y permisos del manifiesto, IDs, payloads, tokens y comportamiento de bloqueo/confirmación/forzado.
- Verificado: render SQLite `:memory:`, test JSDOM de bloqueo/aviso/archivo/liberada/forzado, PHP lint, guard JS de fragmentos y `git diff --check`. Auditoría 833 → 675, sin rebaseline; `views/form.php` queda sin campo, botón ni paleta detectados. Los 18 campos de `includes/campos.php` ya usan `cv_input_cls()` → `ui_field_classes()` y son falsos positivos estáticos.
- Siguiente paso exacto: leer `CONTRATO_CORE_PINES.md` y el lifecycle CoreSelect para reemplazar de forma compatible `pedirOpcion()`/`pedirTexto()` del panel, probando callbacks de estado/prioridad/rechazo/traspaso antes de normalizar sus filtros y tonos. Excluir `modules_lab/` y `docker/`.

## Relevo 2026-09-23 — UIX del editor de configuración

- Hecho: `views/config.php` adopta primitivas en botones, campos, estados y
  selección; CoreSelect monta selects estáticos y el selector dinámico usado al
  mover/eliminar bloques. Se preservan pestañas, nombres/payloads, acciones,
  permisos, preview HTMX, exportación/importación JSON, arrastre y paleta de
  colores de dominio.
- Verificado: prueba in-memory de las seis pestañas y preview, pruebas de
  render/UIX del importador, PHP lint, auditoría y `git diff --check`.
  Auditoría focal 347 → 140; módulo 1040 → 833, sin tocar baseline. La deuda
  restante de esta vista son matices de superficie y el chip de color por dato.
- Límite conocido: permanece el JavaScript de listeners globales ya existente;
  lifecycle queda fuera de este corte. Smoke autenticado/visual pendiente.
- Siguiente paso exacto: auditar `energia` (814 hallazgos; 284 campos, 146
  botones, 63 insignias, 12 seleccionados, 308 paletas), leer sus contratos y
  comenzar por `views/liquidacion_detalle.php` (55 hallazgos no-palette), si
  callers, permisos y pruebas confirman que ese sigue siendo el mejor corte.

## Relevo 2026-09-23 — UIX del importador

- Hecho: `views/importar.php` usa Theme V2, insignias/estados semánticos y las
  primitivas de botones y campos; contratos estático y render in-memory cubren
  rutas, permisos, datos y el historial de lotes. Auditoría focal 137 → 0,
  módulo 1177 → 1040, sin tocar la línea base.
- Verificado: PHP lint, ambos contratos focales, auditoría estricta y
  `git diff --check`.
- Siguiente paso exacto: smoke autenticado del asistente con un CSV de plantilla
  y uno del scrapper, incluyendo previsualización, errores/duplicados, historial,
  confirmación normal y sincronización de retiradas; comprobar URLs, HTMX,
  permisos y resultado. Después ejecutar el ranking global UIX y tomar
  `crm_gestion_obras` si continúa siendo la mayor deuda activa.


## Relevo 2026-09-11 — alineación con el core (segunda pasada hecha)

- Hecho: barrido de conformidad (guard, endpoints públicos, hooks IA, manifiesto, docs) y segunda pasada (piel a primitivas del core, `data-fragment-script`, `nxConfirm()`, carpetas de negocio fuera del paquete); detalle en `CHANGELOG.md` y en la sección «Alineación con el contrato del core» de `README.md`.
- Siguiente paso exacto: **comprobar a ojo en el CRM real** que botones, campos y etiquetas migrados a las primitivas se ven bien (mismo alto que los del core; si un campo sale a ancho completo donde antes era estrecho, pedir `width = 'auto'`), y ejecutar desde la raíz del core `php scripts/validate_module_manifests.php` y `php scripts/audit_module_ui_primitives.php captacion_vehiculos`; el techo de UI no debe subir. Después, atacar las desviaciones listadas en el README por tipo y fichero.

## Estado (11-ago-2026): MVP staff_mobile funcional ampliado

Se añadió el contrato `staff_mobile` v1 y el adaptador `api/staff_mobile.php`
para el companion Flutter. La app usa `vehicle_capture_v1` con kanban/tabla,
ficha resumida, alta protegida por duplicados, cambios de estado, reclamación,
solicitud de traspaso y actividad operativa en ficha (contactos y seguimientos).
La autorización sigue siendo la del core: catálogo y operaciones se filtran por
instalación, grupo, módulo y permisos del manifest. La lectura de actividad usa
`capt_ficha.ver`; el registro y la gestión de actividad exigen
`capt_ficha.editar` y ownership efectivo.

Comprobaciones realizadas: `php -l` del adaptador y contrato, prueba de contrato
`staff_mobile`, validación de los 79 manifiestos y `git diff --check`. Pendiente
en este entorno: ejecutar `flutter analyze`, pruebas Flutter y diagnóstico
visual en emulador/dispositivo.

## Estado (30-jul-2026): v1.5.0 COMPLETA y verificada en el preview

Delta «CRM de captación + importador del scrapper» construido en 4 olas de
agentes (spec en `DELTA_SPEC.md` del scratchpad de la sesión) y cerrado por la
ola 3 de verificación:

- **Ola 1 (cimientos)**: 19 columnas nuevas en `cv_captaciones`, 11 en
  `cv_contactos`, tablas `cv_import_lotes`/`cv_anuncio_eventos`/
  `cv_seguimientos`, maestros nuevos, migración runtime `cv_schema_ensure()`
  (versión 150), helpers de dominio (`cv_estado_cambiar`, `cv_seguimiento_*`,
  `cv_scrap_*`, `cv_estado_desde_texto`, `cv_anuncio_id_desde_url`) y stubs de
  las acciones nuevas en el manifest 1.5.0.
- **Ola 2A**: importador en modo scrapper (detección por cabeceras,
  sincronización por lotes, retiradas/republicados, historial y
  `lote_detalle`). **Ola 2B**: llamada completa con audio, seguimientos en la
  ficha, `contacto_audio`, mini-timeline y chips de anuncio. **Ola 2C**: agenda
  del dashboard, gráficas nuevas, ranking con actividad, hook de IA y widget.
- **Incidencia**: la sesión que orquestaba las olas alcanzó el límite de
  contexto entre 2C y el cierre; la ola 3 se relanzó como agente independiente
  con la spec y los artefactos de verificación en el scratchpad (patrón ya
  conocido: dejar spec + harness + backups de BD fuera de la conversación).

### Verificación de la ola 3 (cierre, 30-jul)
- `php -l` limpio en los 94 ficheros PHP; greps prohibidos limpios; manifest
  1.5.0 cuadrado con disco en ambos sentidos, sin stubs restantes.
- Sobre BD reconstruida desde `db/install.sqlite.sql` + seed: e2e del
  importador **54/54 checks** (CSV sucio real → commit → reimportación
  sin_cambios → precio_baja → retirada → republicado → plantilla clásica
  intacta → lote_detalle); batería 2B completa; siembra 2C y render de
  dashboard (agenda + 3 gráficas nuevas) y ranking (23 columnas).
- **Flujo estrella 28/28**: importar CSV scrapper → llamada completa (5:12,
  objeción, interés, audio, próximo seguimiento) → seguimiento completado y
  reprogramado → pipeline pendiente_llamada→…→comprada con auditoría de cada
  salto (+ «Cierre de compra», precio final exigido) → preflight (bloquea y
  luego pasa) → volcado a Flota con fotos y docs → segundo volcado rechazado.
- Render CLI de las 8 vistas + partials (`panel`, `archivo`, `ranking`) con
  stderr vacío; `verify_migra` de la ola 1 sigue en verde (idempotencia y
  re-etiquetado condicional respetando renombres del admin).
- BD de preview restaurada a demo limpia (install + seed, 16 captaciones).

### Decisiones y arreglos del cierre
1. **`ranking_export` resincronizado** con la `cv_ranking_datos()` ampliada de
   la vista (las 10 columnas de actividad, mismo orden y criterios) — la copia
   protegida con `function_exists` se había quedado en la versión 1.4.x.
2. **Bug real cazado por el flujo estrella**: la auditoría de estado guarda
   ETIQUETAS («Contrato firmado») y ranking/export/embudo filtraban por CLAVE
   (`contrato_firmado`): los contratos del flujo real no se contaban (la
   siembra 2C, que insertaba claves a mano, lo enmascaraba). Los tres
   consumidores aceptan ahora clave O etiqueta actual.
3. La auditoría se mantiene legible (etiquetas) a propósito: es el criterio de
   todo el módulo (importes con `cv_money`, etc.); lo que se endurece es el
   consumo con doble coincidencia.

### Siguiente paso exacto
1. Verificar contra **MySQL real** (harness fakeroot): `install.mysql.sql`,
   `cv_schema_ensure()` sobre una BD 1.4.x y el e2e del importador.
2. Revisión visual en el shell real del core (kanban, importador paso 2 con
   chips del scrapper, agenda del dashboard, tabla del ranking con scroll).
3. Probar `contacto_audio` con grabaciones reales (móvil) y los límites de
   subida del core.

---

## Estado (29-jul-2026): v1.0.0 COMPLETO y verificado en el preview

Módulo terminado. Las 8 vistas, las 64 acciones, los 5 mounts, el hook de IA y
el endpoint público están construidos, cableados en el harness de `/workspace`
(`router.php` + `db.php`) y verificados.

### Verificación pasada
- `php -l` limpio en los 88 ficheros PHP del módulo.
- Render por CLI de las 8 vistas, de los partials (`panel`, `archivo`,
  `dashboard`) y de las 6 pestañas de configuración más su vista previa:
  **cero warnings y notices** en stderr, con los datos de demostración cargados.
- `manifest.json` cuadra con el disco: ninguna vista, acción, mount, hook ni
  endpoint declarado sin fichero, y ninguna acción huérfana.
- Grep de patrones prohibidos (`datetime('now')`, `strftime(`, `julianday(`,
  `HX-Redirect`, `z-50`, `template x-for` sobre constantes): solo aciertos
  legítimos (los propios helpers de portabilidad y el `x-for` de la
  previsualización de importación, que se puebla en la sesión).
- Esquemas SQLite y MySQL espejados: 17 tablas, mismas columnas y mismo orden,
  y los 5 maestros con idéntico número de filas.
- **Flujo estrella end-to-end por el router** (script en el scratchpad de la
  sesión, `e2e.php`): alta → bloqueo del duplicado por teléfono escrito con
  prefijo y guiones → aviso por matrícula con carácter confundible → registro de
  contacto → preflight de inventario rechazado por estado → cierre como comprada
  → preflight superado → volcado a Flota (vehículo creado con fotos y documentos
  copiados) → segundo volcado rechazado → auditoría completa del registro.
- Barrido de archivado automático idempotente y datos de demostración
  regenerados (16 captaciones cubriendo los 10 estados).

### Correcciones aplicadas durante la integración
1. `cv_days_until()` faltaba en `includes/helpers.php` (la usan
   `cv_compromiso_dias`/`cv_countdown_chip`): añadida.
2. `cv_crm_modules()` indefinida (la usa `cv_integration_panel`): añadida en
   `dominio.php`.
3. `cv_opt_badge()` leía `$c['chip']`, clave que `cv_color_classes()` no
   devuelve; y faltaban los tokens `cyan`, `pink` y `zinc` que usan los
   maestros: ambas cosas corregidas.
4. **`cv_doc_items` no tenía índice único en `clave`**: el `INSERT OR IGNORE`
   del install se re-sembraba en cada petición (llegó a 2.760 filas), inflando
   el progreso de documentación y repitiendo los avisos del preflight. Añadido
   `idx_cv_doc_items_uq` en ambos install y deduplicada la tabla.
5. `contacto_save` interpretaba `id` como identificador del contacto, mientras
   que en el resto del módulo `id` es siempre la captación: ahora acepta
   `contacto_id` e ignora un `id` que coincida con la captación.
6. El barrido archivaba también las captaciones **liberadas**. No debe: el
   archivado existe para desbloquear registros retenidos por un comercial y una
   liberada no está retenida por nadie. Excluidas en `cv_dias_para_archivo()` y
   en `cv_archivo_barrido()`.

### Siguiente paso exacto
1. Verificar contra **MySQL real** con el harness fakeroot (el de
   `gestion_obras` sobrevive en scratchpads de sesiones anteriores): cargar
   `db/install.mysql.sql` y repetir el barrido de vistas y el flujo estrella.
2. Revisión visual en el shell real del core (temas claro y oscuro): cabeceras
   de tabla, popovers `cv-pop` y el kanban en pantallas estrechas.
3. Comprobar las integraciones que en preview solo degradan (tareas del CRM,
   calendario y `core_notify`) contra el core de producción.

## 2026-07-30 · v1.5.1 y v1.5.2 (misma sesión que la 1.5.0)

**v1.5.1 — obligatorios del alta.** A petición del usuario, el formulario abre
por el bloque Propietario (ajuste `cv_form_bloque_primero`) y lo único que
bloquea el guardado es nombre + teléfono. Matrícula y plataforma pasan a
opcionales (un lead de llamada o del scrapper rara vez las trae); se siguen
validando si vienen rellenas y la matrícula la vuelve a exigir el preflight de
Inventario. `captacion_save` rellena `tipo_adquisicion` por defecto en altas:
antes bloqueaba un alta mínima pese a tener valor por defecto en la lista.
Migración `cv_schema_version = 151`.

**v1.5.2 — comprobación previa y bandeja Scrapeados.** El alta arranca en un
paso previo obligatorio (nombre + teléfono + Comprobar) que consulta `dup_check`
y, si el propietario ya existe, pinta el panel rojo con el comercial que lo
gestiona y desde cuándo. Nueva vista `capt_scrapeados` para repartir lo
importado (nombre, teléfono, coche, fecha de entrada; asignación individual o
masiva que deja la captación en fase «nueva» del comercial) con aviso rojo por
teléfono ya registrado. El importador en modo scrapper deja de asignar al que
importa. Migración `cv_schema_version = 152`.

**Incidencias de la sesión.** Tres cortes por límite de sesión (16:00 y 21:00
Madrid) mataron agentes a mitad de edición. Protocolo aplicado cada vez, y que
conviene repetir por ser /workspace producción viva: `php -l` de todo el módulo,
revisión de mtimes para saber qué quedó a medias, comprobación de que
`manifest.json` no referencia ficheros inexistentes, y relanzamiento de los
agentes informándoles del estado exacto para que auditen en vez de duplicar. En
esa auditoría aparecieron cuatro bugs reales que se corrigieron: repoblado vacío
del paso previo tras un guardado rechazado, pérdida silenciosa de lo comprobado
si el admin ocultaba los campos del propietario, validación inútil del comercial
en `scrapeados_asignar` (`cv_user_name()` de un id inexistente devuelve
«Usuario #N», nunca vacío) y `$_REQUEST` con `id=0` en `scrapeados_dup`.

**Pendiente:** MySQL real con fakeroot, revisión visual en el shell del core,
audio real desde móvil y decidir si las pendientes de reparto deben ocultarse
del panel principal (hoy salen como «Sin asignar»).

## 2026-07-30 · v1.5.3 a v1.5.6

- **1.5.3** · El ajuste «Exigir la documentación obligatoria» existía en
  Configuración y se guardaba, pero `cv_inventario_faltan()` no lo leía nunca:
  documentación, cancelación de cargas y foto bloqueaban siempre el paso a
  Inventario. Ahora lo respeta y nace desactivado (migración 153).
- **1.5.4** · La plantilla de importación pasa a ser la del scrapper (20
  cabeceras exactas del robot). La completa del módulo queda como
  `&formato=completa`. Botón «Pasar a captación» en Scrapeados (`para_mi=1`).
- **1.5.5** · Auditoría de las métricas del panel: dos fallos reales. El KPI
  «Sin contacto > 7 días» y su filtro aplicaban reglas distintas (0 vs 4), y el
  kanban perdía las liberadas (20 vs 21 del listado) → columna «Otros estados».
- **1.5.6** · Calendario con próximas acciones y seguimientos; liberar deja de
  ser silencioso (explicación, motivo, aviso de dónde ha ido, reclamar desde la
  ficha) y el borrado admite deshacer (`captacion_restaurar`).

**Incidencia abierta (del core, no del módulo):** al recargar la página el shell
lleva al Dashboard. Comprobado desde aquí: las 9 vistas renderizan entrando
directas, el módulo no emite ninguna redirección propia (solo `HX-Location` tras
guardar) y ninguna URL del historial apunta a un parcial. La URL que queda en la
barra es `router.php?view=…` y ese `router.php` ya no existe en la raíz de
módulos, así que el core no puede servirla como página completa. Mitigaciones
posibles desde el módulo, a decidir con el usuario: (a) no empujar al historial
las vistas `menu:false` —recargar devuelve al panel, pero se pierden el «atrás»
interno y los enlaces directos—; (b) que el panel reconstruya la ficha en
servidor con un parámetro (`open=<id>`), que mantiene enlaces pero es un cambio
de más calado. El arreglo limpio es del core.

## 2026-07-31 · v1.5.14 · Diálogo con el servidor: el resultado de una acción ya no se pierde

**Síntoma reportado:** en el formulario de alta, cada pocos segundos, toast y
consola con `cvPost error en router.php?view=capt_form&action=borrador_guardar&ajax=1
— HTTP 200 — respuesta no JSON: <script data-fragment-script="cv-version">…`.

**Causa (confirmada por reproducción local):** el core de producción ya ha
volcado salida antes de invocar la acción —el mismo motivo por el que este
módulo filtra el aviso `session_start(): headers already sent` de `auth.php`—,
de modo que `cv_action_respond()` caía en su rama `headers_sent()` y no podía
emitir JSON: devolvía el array y el core respondía con la vista repintada.
El resto de acciones sobrevivían porque `cvPost` rescataba `msg` del toast del
core; `borrador_guardar` responde **a propósito sin `msg`** (es automático) →
no había nada que rescatar y el cliente lo tomaba por respuesta inválida.

**Arreglo, en tres capas (ninguna toca el core):**

1. `cv_action_respond()` — cuando el cliente pide JSON pero las cabeceras ya
   están enviadas, embebe la respuesta en `<!--CVJSON:{…}-->` (los `--` del
   payload se escapan a `-` para no cerrar el comentario). En ese estado el
   core tampoco puede redirigir, así que el eco no rompe ningún flujo suyo.
   Nuevo `cv_wants_json()`: Accept **o** `X-Requested-With` **o** `ajax=1`.
2. `cvPost()` — lector de respuestas por orden de preferencia: JSON puro →
   sobre `CVJSON` → JSON incrustado (recorte contando llaves, saltando cadenas)
   → flash `cp-toast` del core → fragmento de vista del módulo sin flash, que se
   interpreta como «la acción corrió y no tenía nada que decir» (`{ok:true}`).
   Manda además `X-Requested-With` y admite `opts.silent` para procesos de fondo.
3. `actions/_guard.php` — una denegación (401/403/405) responde JSON y corta
   también dentro del router si el cliente pide JSON; antes devolvía el array y
   el core repintaba la vista, ocultando el motivo del rechazo.

El guardado automático del borrador (`views/form.php`) pasa a ser `silent`: no
emite toasts ni de éxito ni de error; solo actualiza su rótulo de estado.

**Verificado:** `php -l` en los cuatro ficheros; simulación con `php -S` del
escenario de producción (salida del core → acción → vista repintada) y lectura
de esa respuesta real con el parser del cliente → devuelve
`{"ok":true,"guardado_en":…}`. Batería del lector cubierta en Node con 8 casos
(JSON puro, sobre CVJSON con `--` dentro, JSON pegado al inicio y al final,
flash del core, vista sin flash, basura, vacío).

## 2026-07-31 · v1.5.15 · El enlace del anuncio deja de ser obligatorio

Petición del usuario (con captura del error en pantalla): un propietario puede
llegar por cualquier vía que no sea un anuncio online, así que exigir el enlace
bloqueaba altas legítimas. Eliminada la única validación que lo imponía
(`actions/captacion_save.php`, regla «plataforma en `cv_plataformas_online` →
`anuncio_url` obligatorio»). No había marca de obligatorio ni en el motor de
campos ni en el cliente, así que el cambio es de un solo punto; el campo sigue
en su sitio con su ayuda («Pega la dirección completa del anuncio original»).

Nota: el ajuste `cv_plataformas_online` queda sin ningún consumidor (solo vivía
como valor por defecto en esa validación; no se pinta en Configuración). Si en
el futuro se quiere volver a distinguir plataformas online, ese es el sitio.

## 2026-07-31 · v1.5.16 · «Failed to fetch» al cambiar el estado desde la ficha

`cvPost error en …action=captacion_estado… TypeError: Failed to fetch`. NO es
una respuesta del servidor: el `fetch` se rechaza a nivel de red (conexión
cortada, servidor que cierra sin responder, o la página descargándose). En este
despliegue hay precedentes de 503 intermitentes, y la propia mitigación
`htmx.config.refreshOnHistoryMiss = true` provoca una recarga real del navegador
al volver con «atrás»: cualquier petición en vuelo en ese momento muere así.

Cambios en `cv_shared_js()` (`includes/ui.php`):
- `window.__cvSaliendo` se marca en `pagehide`/`beforeunload`; con esa marca los
  fallos de `fetch` se ignoran (son cancelaciones normales, no errores).
- `cvEsFalloDeRed()` distingue el fallo de red (TypeError / «Failed to fetch» /
  «NetworkError» / «Load failed» de Safari / AbortError) de un error de
  respuesta, y muestra un mensaje que dice qué hacer. **No se reintenta solo**:
  la petición pudo llegar al servidor, y repetir a ciegas un borrado o un cambio
  de estado es peor que no hacer nada.
- Nuevo `opts.onFail` en `cvPost` (el callback normal solo corre si hubo
  respuesta). `cvFichaEstado` lo usa para refrescar la ficha y enseñar el estado
  real; repetir es seguro porque `cv_estado_cambiar()` devuelve `sin_cambio` y no
  audita cuando el estado pedido ya es el actual (verificado en dominio.php).

**No tocado (y por qué):** los otros tres mensajes de la consola del usuario son
del shell del core, no de este módulo — `Block «paragraph» skipped…` (Editor.js,
que captación NO usa en ninguna vista), el aviso de `imask` y el fatal
`handleSidebarRevalidate has already been declared` (script inline del layout del
core re-inyectado por htmx al restaurar historial; ya mitigado desde aquí con
`refreshOnHistoryMiss`, pero solo cuando la página ha cargado una vista del
módulo). Arreglo definitivo de los tres: del core.

## 2026-07-31 · v1.5.17 · Vincular con Clientes trae los datos del propietario

Petición del usuario: si el teléfono coincide con un cliente y se pulsa
«Vincular a este cliente», ese cliente ES el propietario → sus datos deben
rellenar el bloque Propietario.

**Servidor** (`includes/dominio.php`): nuevo `cv_client_datos_captacion(array
$fila)`, el INVERSO de `cv_clients_fila_construir()`. Devuelve claves de
captación (`prop_nombre`, `prop_tel1/2`, `prop_email`, `prop_nif`,
`prop_direccion_fiscal`, `poblacion`, `provincia`, `codigo_postal`) leyendo la
fila de `clients` con emparejamiento NORMALIZADO de columnas (nuevo helper
`cv_fila_valor()`, misma idea que `cv_clients_col`): el esquema del core cambia
entre instalaciones y leer por nombre exacto pierde datos en silencio — ya pasó
con `last_name1`. Los teléfonos salen de `cv_clients_cols_tel()` y, si la
introspección del esquema no está disponible, de las claves de la propia fila;
no se repite el mismo número en tel1 y tel2 (se comparan normalizados).
`cv_client_nombre_fila()` pasa a usar el mismo emparejamiento tolerante.
Lo devuelven `dup_check` (dentro de `cliente.datos`) y `cliente_vincular` (clave
`datos`, también en la rama «ya estaba vinculada»: pulsar otra vez es justo lo
que hace quien quiere traerse los datos).

**Formulario** (`views/form.php`): `volcarCliente(datos, nombre)` rellena los
campos VACÍOS y avisa de cuáles; lo ya escrito NO se pisa — los desacuerdos se
listan en un `cvConfirm` («tienes X, en Clientes consta Y») y solo se sustituyen
si el comercial acepta. `mismoDato()` evita discrepancias falsas por formato:
teléfonos por dígitos (con prefijo 34 y ceros a la izquierda fuera), NIF y CP sin
puntos, guiones ni mayúsculas. Con la captación guardada se usan los datos que
devuelve `cliente_vincular` (recién leídos); en un alta nueva, los de `dup_check`.

**Verificado:** `php -l` en los 4 ficheros; `cli_test.php` (scratchpad) mapea 3
esquemas de `clients` distintos —inglés, español con apellidos numerados y uno
con columnas raras/medio vacías— incluyendo la deduplicación de teléfonos;
`volcar_test.js` (Node con DOM simulado) cubre los 3 casos de la UI: rellenar
vacíos sin preguntar por el teléfono ya escrito, preguntar y sustituir ante
desacuerdo, y detectar «ya coincidía» con NIF/CP en otro formato.

## 2026-07-31 · v1.5.18 · Revisión del informe de QA (6 puntos)

**Veredicto punto por punto** (verificado en código, no por hipótesis):

1. **Módulo inaccesible / fallback al Dashboard — REAL, pero NO es del módulo.**
   Comprobado desde aquí: manifest válido, 9 vistas / 74 acciones / 5 mounts /
   1 hook / 1 endpoint sin una sola referencia rota, `php -l` limpio en los 99
   ficheros, ids únicos, ninguna acción apunta a una vista inexistente y
   `capt_panel` sigue con `menu:true` (order 226). El fallback silencioso al
   Dashboard es lo que hace el core cuando el módulo no está registrado o está
   deshabilitado. **Sospecha principal: los cambios de versión del manifest de
   esta misma sesión (1.5.13 → 1.5.17)**; con `enabled_by_default:false`, un
   re-registro del módulo lo deja DESHABILITADO, lo que explica a la vez el
   punto 1 y el 2 (desaparece del menú y del launchpad) y por qué al empezar la
   sesión sí funcionaba. Se arregla en Gestión de módulos: actualizar/habilitar.
2. **Sin entrada en la navegación — mismo origen que el 1.** El manifest declara
   la entrada de menú; si el módulo no está habilitado, el core no la pinta.
3. **Duplicados no detectaba el teléfono — REAL, y la causa era MÍA (1.5.14).**
   El motor es correcto: `dup_e2e.php` (scratchpad) crea la captación con el
   teléfono 567777077 tal y como la escribe `captacion_save` y `cv_dup_buscar`
   la encuentra al 100 % con el número tal cual, con espacios, con guiones y con
   +34 (y 0 candidatos con otro número). Lo que fallaba era el transporte: la
   rama `_viewHtml → {ok:true}` que añadí en 1.5.14 convertía una respuesta
   ilegible en «no hay candidatos» → «Libre: nadie lo está trabajando».
   Arreglado: `cvLeerRespuesta` devuelve `{_sinDatos:true}` y **cvPost lo trata
   como error salvo `opts.aceptaVistaHtml`** (solo el borrador automático, cuyo
   resultado nadie lee). Además los tres consumidores exigen ahora la lista real
   (`Array.isArray(j.candidatos)` / `j.resultados`) antes de concluir nada, y el
   paso previo tiene `onFail` para no abrir el formulario si no pudo comprobar.
   **Lección: una respuesta vacía JAMÁS puede significar «no hay nada» en una
   comprobación de seguridad.**
4. **Importes con texto — REAL.** `cv_dec('abc')` devuelve null y se guardaba en
   blanco sin avisar (no guardaba el texto, pero perdía lo tecleado en
   silencio). `captacion_save` recoge ahora los campos numero/decimal/moneda/
   porcentaje/fecha que traen algo y no convierten, y devuelve error inline.
5. **Teléfono con letras — REAL.** Se aceptaba `abc123` (quedaba en 3 dígitos).
   Validación nueva en cliente y servidor: sin letras y 9 dígitos, salvo prefijo
   internacional explícito (+ o 00), donde la longitud la pone cada país.
6. **Sin confirmación tras guardar — REAL, y de la misma raíz que 1.5.14.** Con
   las cabeceras ya enviadas, ni `HX-Location` ni `Location` llegan a salir:
   `captacion_save` terminaba con `return` y el core repintaba el formulario
   vacío. Ahora, en ese caso, emite un fragmento con el toast de éxito y el salto
   a la ficha (el shell del core ejecuta los `<script>` que inserta).

**Falso positivo de mi primera revisión:** creí que `public_endpoints[].file`
con prefijo `public/` incumplía la convención del EXTERNAL_DEV_GUIDE; los 56
endpoints públicos del ecosistema lo usan igual, así que la ruta se resuelve
desde la raíz del módulo y no tiene nada que ver.

## 2026-07-31 · v1.5.19 · Enlaces directos: capt_panel como puerta de las pantallas internas

Se cierra la incidencia abierta desde el 30-jul («F5 / URL directa → Dashboard»)
aplicando la mitigación (b), que entonces quedó pendiente de decidir. Causa
confirmada: **el core solo sirve como página completa las vistas con
`menu:true`**; las internas (`menu:false`) solo viven por HTMX, y pedirlas por
URL cae en el Dashboard. La v1.5.8 solo tapaba el F5 borrando la URL, a costa de
los enlaces directos — justo lo que reportó el usuario.

- **`views/panel.php`**: bloque de despacho ANTES de `cv_require('ver')`. Con
  `ir=<pantalla>` (ficha|form|archivo|dashboard|ranking|importar|scrapeados|
  config) y `open=<id>` reescribe `$_GET['view']`/`$_GET['id']` y hace `require`
  de la vista correspondiente. `?open=12` sin `ir` es atajo de ficha. El permiso
  lo valida la propia vista incluida con su `cv_require()` sobre la vista REAL.
  `ir`/`open` se borran de `$_GET` antes de renderizar (y también si no
  despachan): `cv_qs()` construye TODOS los enlaces desde `$_GET` y se los
  llevaría pegados. Las recargas parciales (`partial=table`) no entran.
- **`cv_shared_js()` · guardián de la barra**: ya no limpia la URL a
  `capt_panel` a secas; la TRADUCE (`view=capt_ficha&id=12&tab=contactos` →
  `view=capt_panel&ir=ficha&open=12&tab=contactos`), conservando `tab` solo en
  ficha y `bloque` solo en config. F5 sigue funcionando y ahora además abre la
  pantalla correcta; los deep links dejan de perderse.
- **`cv_url_externa()`** (dominio.php): traduce cualquier enlace del módulo a la
  forma canónica sobre `admin.php`. Aplicado en los tres puntos por donde el
  módulo saca enlaces al CRM: `cv_notificar()`, `cv_tarea_crear()` y las 4 URLs
  de `mounts/calendar_provider.php`. Los enlaces internos (HTMX) NO se tocan.

**Verificado:** `puerta_test.php` (scratchpad) ejerce el despacho con 9 casos
(open sin ir, ficha con tab, form nuevo y en edición, scrapeados, config, panel
normal, destino inventado y partial) comprobando fichero incluido, `view`, `id` y
limpieza de `$_GET`; `guard_test.js` (Node con location/history simulados)
comprueba las 5 traducciones y que no toca ni el panel ni las URLs de otros
módulos; prueba directa de `cv_url_externa()` con 7 entradas. `php -l` limpio en
los 99 ficheros del módulo.
