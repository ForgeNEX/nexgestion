# Changelog · gob_rrhh

## Sin cambio de versión — 2026-09-23 · normalización estricta de primitivas

- Las vistas normalizan 18 campos y 9 botones con las primitivas correctas
  del core, incluidos los botones dinámicos de la guía contextual. Se
  preservan nombres, valores, acciones, Alpine, validación, FormData y uploads
  nativos.
- Auditoría estricta: 423 → 270 hallazgos; campos 18 → 0, botones 9 → 0,
  insignias 4 y paleta 266. Baseline intacto; insignias y paletas restantes
  requieren clasificación semántica antes de migrarse.

## Sin cambio de versión — 2026-09-11 · tercera pasada (resto de piel, insignias y guards)

- **Piel: 108 controles de `views/` y `mounts/` migrados en total** a las primitivas del core (dos pasadas: cadenas exactas y conversor por señales de clase: variante por fondo/borde, escalón por `py-*`, ancho `auto` si no había `w-full`, familia `mono`; la geometría se conserva en el marcado; se excluyen los controles con clase condicional en PHP o Alpine y los que usan clases propias del módulo). Quedan **53** con piel a mano por esas exclusiones: deuda bajo el trinquete, no aumentar.

## Sin cambio de versión — 2026-09-11 · segunda pasada de alineación con el core

Corrección de las desviaciones que la primera pasada dejó documentadas. Sin cambios funcionales.

- **Piel: 96 controles de `views/` y `mounts/` migrados** a `ui_field_classes()` / `ui_button_classes()` / `ui_field_label_classes()` (cadenas de clases exactas → primitiva; la geometría —`mt-1`, `flex-1`, `hidden`— se queda en el marcado). Quedan **29** controles con piel a mano (tipos y variantes no mapeables mecánicamente): deuda bajo el trinquete, no aumentar.
- **Sin ficheros de negocio en el paquete:** `storage/ (vacía)` movida a `modules/_legacy_storage/gob_rrhh/` (reversible). El código ya escribía por `app_module_upload_dir('gob_rrhh', …)`; la carpeta era resto de seeds/pruebas.

## Sin cambio de versión — 2026-09-11 · alineación con el contrato del core

Barrido de conformidad con la documentación del core revisada el 10-sep-2026 (EXTERNAL_DEV_GUIDE §2.1, §3.1, §6.2, §7 y checklist §8). Sin cambios funcionales.

- Guard común (`actions/_guard.php`): obtiene el gestor con `GestorModulos::compartido($pdo, $raiz)` cuando el core lo expone (instancia compartida de la petición, sin reescanear el registro) y cae a `new GestorModulos(...)` en cores anteriores. Sin cambio funcional.
- Endpoints públicos autocontenidos (`public/status.php`): el bootstrap busca primero `<raíz>/db.php` del core real y solo después `modules/db.php`, que el core define como harness legado de preview y no como bootstrap válido. Al entrar por `router.php` no cambia nada.
- README: nueva sección «Alineación con el contrato del core» con lo verificado y las desviaciones pendientes, y declaración de adopción UIX por familia.

## 1.2.0 — 2026-07-28

### Ausencias

- **Escape ya no borra lo escrito en los campos de fecha.** Era el
  comportamiento NATIVO del navegador en `input[type=date]` (Chrome/Edge
  revierten el valor al cerrar el selector con Esc). Nuevo
  `gobh_date_esc_js()` (lib.php): un único listener DELEGADO en `document` en
  fase de captura que hace `preventDefault`/`stopPropagation`, restaura el
  valor en el siguiente tick y devuelve el foco al campo. Acotado al módulo
  (solo actúa dentro de `[data-module-root="gob_rrhh"]`), sobrevive a los swaps
  de HTMX y con guard VERSIONADO para que no quede congelado en el shell del
  core. Incluido en las 7 vistas con campos de fecha.
- **Flujo de aprobación ya existía (1.1.0) pero pasaba desapercibido.**
  VERIFICADO end-to-end (alta→pendiente, aprobar→calendario, rechazar con
  motivo) y hecho EVIDENTE: banner de pendientes con acceso directo, KPI
  «Pendientes de aprobar» enlazado al filtro, nuevo **filtro por estado**
  (pendiente/aprobada/rechazada) con chip de filtro activo, filas pendientes
  resaltadas, ordenación con las pendientes primero y botones con texto
  «Aprobar» / «Rechazar» en vez de dos iconos sueltos. El export respeta el
  filtro de estado y añade las columnas «Resuelta el» y «Motivo rechazo».

### EPIs y formación PRL

- **Alertas automáticas de caducidad ANTES de que venza** (`gob_notify` a los
  responsables: jefes de obra con usuario enlazado + administrador), con el
  detalle de qué caduca y cuándo. NO HAY en el core un mecanismo de ejecución
  programada garantizado para módulos externos (`includes/jobs.php` solo corre
  si alguien lo invoca y no hay cron documentado que lo haga), así que **no se
  ha inventado un cron**: el aviso se dispara AL ENTRAR EN LA VISTA con dos
  sentinelas en `gob_settings` — `gobh_alert_cad_run_<userId>` (una
  comprobación al día por usuario) y `gobh_alert_cad_notificado` (una sola
  tanda de notificaciones al día en total). Si algún día el core llama a
  `gobh_run_daily_jobs()`, el job reutiliza la misma función y las sentinelas
  evitan el aviso duplicado.
- Banner permanente en la vista con lo caducado / por caducar y la ventana
  usada (`gob_dias_alerta`), que además sustituye al 30 fijo que tenía el KPI.
- **Los EPIs pasan a tener caducidad**: nueva columna `gob_epis.fecha_caducidad`
  (opcional) con chip cuenta atrás en la vista PRL y en la ficha del trabajador,
  campo en los dos formularios de entrega y entrada en las alertas y en el
  informe «Revisar caducidades» (prefijo `EPI ·`), que ya no informa solo de
  formaciones. Seed de preview con un EPI caducado y otro a punto de vencer.
- Corregido de paso: `gobh_epi_save` no fijaba `$pdo = $GLOBALS['pdo']`.

### Fichajes

- **Geolocalización: existía la captura y la validación de radio, pero el
  resultado se perdía** (solo aparecía en el toast del guardado). Ahora la
  distancia se PERSISTE en `gob_fichajes.dist_obra_m` y el listado muestra por
  fichaje un chip **En obra / Fuera de radio / Sin referencia** (columna
  «Ubicación»), con KPI de verificados, filtro dentro/fuera y columna en el
  export. Los fichajes anteriores a la columna se resuelven al vuelo contra la
  geolocalización de la obra (`gobh_obras_geo_map`). Degrada con
  `gob_module_active('gob_obras')`: sin el módulo Obras no hay chip ni filtro y
  nada falla.
- Modal de fichaje: visibilidad por UN SOLO mecanismo (`style.display`), ya no
  mezcla la clase `hidden` con `flex`; guard del script versionado.

### Partes diarios

- **Firma digital del jefe de obra**: canvas HTML5 (ratón y táctil, sin
  librerías externas) → `toDataURL('image/png')` → nueva acción
  `gobh_parte_firmar`, que valida el data URL (PNG real por cabecera, máx.
  2 MB) y guarda el fichero en `storage/` junto con el nombre, el `users.id` y
  la fecha/hora de quien firma (`firma_file`, `firma_nombre`, `firma_at`,
  `firma_user_id`). Volver a firmar sustituye la firma y borra el fichero
  anterior; borrar el parte también borra su firma (sin huérfanos en
  `storage/`). Badge con nombre y fecha en el listado y columna en el export.
  NOTA: el módulo no tiene endpoint de descarga de `storage/` (tampoco lo
  tienen los adjuntos previos), así que la imagen no se re-visualiza desde la
  UI; se muestran nombre, fecha y fichero.
- Modal de parte: visibilidad por `style.display`; guard versionado.

### Coste/hora real

- **Alerta de desviación del coste/hora REAL frente al ESTIMADO del
  presupuesto**, igual que las desviaciones de obra: `gobh_desviacion_coste_hora()`
  deriva el €/h presupuestado por categoría como media ponderada por horas de
  `precio_mano_obra / horas_mo` de las partidas con esa `categoria_mo`
  (excluyendo presupuestos rechazados/caducados) y lo compara con
  `gob_categorias.coste_hora_real`. Umbral: el ajuste existente
  `gob_umbral_desviacion` (10 % por defecto). Nuevo panel «Coste/hora real vs
  presupuestado», KPI de categorías desviadas y banner; aviso a los
  responsables con la misma política de una tanda al día
  (`gobh_alert_desv_notificado`), también reutilizado por el job diario.
  Degrada con probe: sin `gob_presupuestos` instalado el panel lo dice y el
  resto de la vista (convenio vs real) funciona igual.
- Modales de ajuste: visibilidad por `style.display`.

### Corregido (misma clase de bug que el de los EPIs en 1.1.2)

- **La formación PRL no se podía crear ni borrar desde la ficha del trabajador.**
  `gobh_prl_save` / `gobh_prl_delete` se postean desde la vista
  `gobh_trabajador_detalle` (pestaña PRL) pero solo estaban declaradas en el
  manifest bajo `gobh_prl`; el core despacha por el PAR (vista, acción), no
  encontraba nada y parecía que «no pasa nada». Añadidas las entradas para
  `gobh_trabajador_detalle` y ampliado el array de permisos de sus bootstraps
  para aceptar los de ambas vistas.

### Esquema

- Columnas nuevas: `gob_fichajes.dist_obra_m`, `gob_partes.firma_file` /
  `firma_nombre` / `firma_at` / `firma_user_id`, `gob_epis.fecha_caducidad`.
  Añadidas a `install.sqlite.sql`, `install.mysql.sql` y al ensure idempotente
  `gobh_ensure_schema()` (verificado sobre un esquema 1.1.x sin ellas). No hay
  tablas nuevas, así que `uninstall.*.sql` no cambia.
- Verificado con harness SQLite aislado (sin core): geolocalización dentro/fuera
  con distancias reales, migración sobre 1.1.x, aprobación de ausencias, alertas
  con y sin repetición diaria, firma (alta, rechazo de PNG inválido, re-firma y
  borrado), desviación de coste con presupuesto rechazado ignorado, degradación
  completa sin `gob_obras` ni `gob_presupuestos`, exports y seeds. `php -l` en
  todos los ficheros tocados.

## 1.1.2 — 2026-07-28

- **Corregido (crítico): las fechas no se guardaban en Ausencias ni en formación
  PRL.** El servidor y el listado eran correctos; el fallo era de cliente. Tras
  cada guardado, `reloadView()` recargaba con `window.location.href`, que en
  producción es una URL de **admin.php** (el shell completo del core): htmx
  inyectaba la PÁGINA ENTERA —sidebar, cabecera, otro `#main-content` y una
  segunda copia de los modales y formularios con los MISMOS `id`— dentro del
  área de contenido. A partir de ahí `getElementById` devolvía el formulario
  equivocado y se enviaban SUS valores iniciales: en Ausencias el `value` por
  defecto (la fecha de hoy) y en PRL vacío. Ahora Ausencias recarga solo su
  región (`gobReload`) y PRL recarga el FRAGMENTO por `router.php` conservando
  los filtros; además los submit toman el formulario REAL del evento en vez de
  re-buscarlo por id.
- Corregido: el botón **«Entregar EPI»** no registraba nada y devolvía HTML en
  vez de JSON. `gobh_epi_save`/`gobh_epi_delete` solo estaban declaradas en el
  manifest bajo la vista `gobh_trabajador_detalle`, pero se postean también
  desde `gobh_prl`; el core despacha por el PAR (vista, acción), no encontraba
  la acción y re-renderizaba la vista. Añadidas las entradas para `gobh_prl`.
- Corregido: los 3 modales de PRL mezclaban la clase `hidden` con la utilidad
  `flex` para controlar `display`. Ahora la visibilidad va por un solo
  mecanismo (`style.display`), como en Ausencias.


## 1.1.0 — 2026-07-27

- **Ausencias**: flujo de aprobación pendiente→aprobada/rechazada (`gob_ausencias.estado`,
  `aprobado_by`, `aprobado_at`, `motivo_rechazo`; nuevas acciones `gobh_aus_aprobar`/
  `gobh_aus_rechazar`, permiso `gobh_ausencias.aprobar`, botones condicionados por
  `gobh_can()`). Calendario mensual del equipo ahora muestra solo ausencias
  APROBADAS, filtrable por obra (`gob_ausencias.obra_id`, nueva columna).
  Exportación `.ics` (RFC 5545, `gobh_aus_ics`) e informe bajo demanda
  "Comprobar solapes con vacaciones" (`gobh_aus_solapes`, fichajes vs ausencias
  aprobadas, sin bloquear nada).
- **Coste/hora real**: recalcular ya devolvía `msg`/`type` (toast ya funcionaba,
  verificado). Histórico gráfico de evolución por categoría (tabla
  `gob_coste_hora_historico`, gráfico echarts). Override individual de
  coste/hora por trabajador (tabla `gob_coste_hora_trabajador`, prioridad sobre
  el cálculo por categoría vía `gobh_coste_hora_trabajador()`, acción
  `gobh_coste_trab_ajustar`).
- **EPIs y PRL**: botón "Revisar caducidades" bajo demanda (`gobh_prl_caducidades`,
  usa `gob_setting_get('gob_dias_alerta', 30)`). Certificado adjunto por
  formación PRL en la ficha del trabajador (`gob_rrhh_documentos.prl_id`,
  `gobh_prl_doc_save`/`gobh_prl_doc_delete`, patrón versionado de gob_obras).
- **Fichajes**: geolocalización opcional (`lat`/`lng`/`desde_app`) con captura
  JS (preflight + `isSecureContext`, mismo criterio que el fix de Fichador) y
  validación server-side de radio contra `gob_obras.geolocalizacion` cuando es
  parseable como "lat,lng" (`gob_setting` `gob_rrhh_radio_fichaje_m`, default
  500 m; documentado que el campo es texto libre y no siempre es parseable).
  Cálculo de horas extra (>8h/día del trabajador) y nocturnas (22:00-06:00, si
  se informan `hora_inicio`/`hora_fin`) como campos derivados
  (`horas_extra`, `horas_nocturnas`).
- **Partes diarios**: fotos múltiples y campo de incidencia estructurado
  (texto + severidad) por parte (`gob_partes.fotos` JSON, `incidencia`,
  `incidencia_severidad`).
- **Trabajadores**: documentación versionada (contrato/DNI/certificados) en la
  ficha del trabajador, pestaña "Documentos" (`gob_rrhh_documentos`, patrón de
  gob_obras). Nueva vista "Matriz de competencias" (`gobh_matriz_competencias`):
  tabla cruzada trabajador × formación PRL con estado vigente/caducado/pendiente,
  alimentada de los datos ya existentes de PRL.
- Migración idempotente `gobh_ensure_schema()` en `lib.php` (mismo patrón que
  `gob_clients_ensure_columns`/`gobs_oportunidades_ensure_columns`): añade las
  columnas/tablas nuevas sobre una instalación 1.0.0 ya existente sin romper
  nada si faltan permisos de ALTER. `install.sqlite.sql`/`install.mysql.sql`
  actualizados para instalaciones nuevas; `uninstall.*.sql` incluye las tablas
  nuevas.
- Verificado end-to-end con harness SQLite aislado (fuera del core): alta de
  ausencia→pendiente, aprobar→aparece en calendario, solape fichaje/ausencia
  detectado, override individual de coste con prioridad, incidencia en parte.
  Todos los ficheros tocados pasan `php -l`.

## 1.0.0 — 2026-07-24

- Primera versión del módulo RRHH de la suite NEX Obras, adaptada (copiar +
  renombrar) de la sección D5-RRHH del monolito `gestion_obras`.
- 7 vistas (`gobh_trabajadores`, `gobh_trabajador_detalle`, `gobh_fichajes`,
  `gobh_partes`, `gobh_costes_mo`, `gobh_ausencias`, `gobh_prl`) y 24 acciones
  `gobh_*` con guard común.
- 6 tablas propias (`gob_trabajadores`, `gob_fichajes`, `gob_partes`,
  `gob_ausencias`, `gob_prl`, `gob_epis`) en SQLite y MySQL; `obra_id`
  pasa a ser NULLABLE (el módulo Obras es opcional).
- Integración degradable con gob_obras vía contratos de gob_base
  (`gob_coste_add`, `gob_coste_delete_origen`, `gob_obras_options`,
  `gob_obra_label`): sin Obras, las acciones no fallan y avisan
  «coste no imputado».
- Motor `gobh_recalcular_coste_hora` (escribe `gob_categorias` de base) y jobs
  diarios `gobh_run_daily_jobs` (PRL + coste/hora), con el rango de caducidad
  portado a `gob_sql_*` (el `date(?, '+30 days')` del monolito era solo-SQLite).
- Seed de preview idempotente (`seed.rrhh`): 8 trabajadores, 25 fichajes,
  8 partes, 3 ausencias, 4 formaciones PRL y 5 EPIs; obra por probe
  `OBR-…-000N` o NULL (nunca ids inventados) y sin escribir `gob_costes`.
