# CAPTACIÓN DE VEHÍCULOS · BUILD SPEC
## Contrato de generación — leer ENTERO antes de escribir una línea de código

Módulo NEXGESTION slug `captacion_vehiculos`, prefijo de vistas `capt_`, prefijo
de tablas `cv_`, prefijo de funciones `cv_`. UI 100 % en español. Formatos es-ES:
fechas `DD/MM/YYYY` (`cv_date_es`), dinero `1.500,00 €` (`cv_money`), km
(`number_format(...,0,',','.') . ' km'`). En BD siempre ISO (`Y-m-d`) y decimales
con punto.

**Qué es el módulo:** centraliza las oportunidades de compra de vehículos que los
comerciales encuentran en portales, redes y subastas. Su función crítica es que
**dos comerciales no puedan trabajar el mismo propietario o el mismo vehículo a
la vez** (bloqueo de captación + detección inteligente de duplicados), que las
captaciones abandonadas se archiven solas sin quedar bloqueadas para siempre, y
que al cerrar la compra la ficha completa se vuelque al módulo **Flota /
Inventario** con un botón, sin reescribir un solo dato.

### Ficheros de referencia (leerlos como plantilla, son el estándar del ecosistema)
- `/workspace/flota/views/panel.php` — listado dual con KPIs, filtros y export
- `/workspace/flota/views/vehiculo.php` — ficha con secciones, galería y modales
- `/workspace/flota/views/config.php` — pantalla de configuración con tarjetas
- `/workspace/captacion_vehiculos/includes/ui.php` — componentes `cv_*` YA hechos: úsalos SIEMPRE
- `/workspace/captacion_vehiculos/includes/dominio.php` — motor del módulo: NO reimplementar nada de aquí
- `/workspace/captacion_vehiculos/includes/helpers.php` — infraestructura (SQL portable, formato, ajustes, uploads, paginación)
- `/workspace/captacion_vehiculos/includes/export.php` — `cv_export_emit` / `cv_export_menu` / `cv_export_period` / `cv_pdf_shell`
- `/workspace/EXTERNAL_DEV_GUIDE.md` y `/workspace/STACK_CORE_UI.md`

---

## 1. Reglas duras (incumplirlas rompe producción)

1. **NO implementar roles/permisos propios.** Las vistas abren con
   `cv_require('ver')`; las acciones abren SIEMPRE con:
   ```php
   require_once __DIR__ . '/_guard.php';
   $guard = capt_action_bootstrap(__FILE__, ['capt_panel.editar'], ['POST']);
   if (!$guard['ok']) return $guard;
   require_once __DIR__ . '/../includes/dominio.php';
   ```
2. **Contrato de acciones del router.**
   - Acción que devuelve `array` → el router lo emite como JSON (fetch) o lo usa
     como flash (HTMX). Para fetch desde JS usar SIEMPRE `cvPost(url, data, cb)`
     de `ui.php` (añade `ajax=1` y `Accept: application/json`).
   - Acción que emite su propio body (CSV/XLSX/PDF/streaming/redirección) →
     `return;` (no-array) tras emitir. **NUNCA** `echo json_encode(...)` seguido
     de `return [...]`: produce doble JSON y rompe el `JSON.parse` del frontend.
   - Éxito de un formulario de página completa → **`HX-Location`**, nunca
     `HX-Redirect` (provoca navegación completa y el core desvía a Dashboard):
     ```php
     $url = 'router.php?view=capt_ficha&id=' . $id . '&saved=1';
     if (!empty($_SERVER['HTTP_HX_REQUEST'])) {
         header('HX-Location: ' . json_encode(['path' => $url, 'target' => '#main-content', 'swap' => 'innerHTML']));
     } else { header('Location: ' . $url, true, 303); }
     return;
     ```
   - Errores de validación → `return ['errors' => [campo => msg], 'old' => $_POST]`
     y la vista los pinta inline con `cv_field_error()` repoblando con `old`.
   - Respuestas JSON robustas: `return cv_action_respond([...])`.
3. **Vistas.** Docblock inicial, luego
   `require_once __DIR__ . '/../includes/ui.php';` (+ `export.php` si aplica),
   `cv_require('ver');`, `$flash = $module_action_result ?? null;` y
   `echo cv_flash_toast($flash) . cv_saved_toast() . cv_shared_js();`.
   Nunca `require db.php` (`$pdo` es global). Raíz:
   `<div data-module-root="captacion_vehiculos">`.
4. **Listados.** Búsqueda en tiempo real sin perder el foco: el form de filtros
   va FUERA de la región recargable, con
   `hx-trigger="submit, change, input delay:400ms"` (SIN el modificador
   `changed`) + `hx-sync="this:replace"`, hacia
   `router.php?view=<vista>&partial=table`, target de la región y
   `hx-swap="outerHTML"`. Si `($_GET['partial'] ?? '') === 'table'` la vista
   renderiza SOLO la región y hace `return;`. Paginación `cv_pagination()`
   (25/pág, selector 25/50/100), orden `cv_th()`, chips `cv_chips()`, vacío
   `cv_empty()`. Nunca meter un hidden `view` en el form si la URL del `hx-get`
   ya lo lleva (duplicaría el parámetro).
5. **JS.** Delegación de eventos en `document`, guards
   `if (window.__cvXInit) return; window.__cvXInit = true;`, scripts con
   `<script data-fragment-script="cv-...">`. Iconos lucide `<i data-lucide="...">`
   (`cv_shared_js()` los recrea tras cada swap; NO bindear `:data-lucide` con
   Alpine). Enlaces a documentos standalone (PDF/descargas):
   `hx-boost="false" target="_blank"` SIEMPRE.
6. **Alpine.** JSON dentro de un atributo HTML (`x-data="..."`) SIEMPRE vía
   `s(json_encode($obj))` — los flags `JSON_HEX_*` no escapan las comillas
   delimitadoras y rompen el atributo. **Nunca `<template x-for>` sobre un array
   constante** en vistas que viajan por HTMX (al re-inicializar Alpine se
   duplican los nodos): renderizar en PHP con `:class` por elemento. x-for solo
   para colecciones que empiezan vacías y puebla la propia sesión.
7. **SQL portable.** PROHIBIDO `datetime('now')`, `date('now')`, `strftime(`,
   `julianday(`, `||` de concatenación. Usar `cv_sql_now($pdo)`,
   `cv_sql_today($pdo)`, `cv_sql_month_expr`, `cv_sql_year_expr`,
   `cv_sql_concat`, `cv_sql_datediff`. Los timestamps de INSERT/UPDATE se pasan
   como bind con `cv_now()` (el servidor de producción va en UTC: nunca `date()`).
8. **Tailwind del core.** No existen `z-50`, `z-30`, `pl-8` ni clases arbitrarias
   tipo `w-[768px]` en el CSS compilado: z-index y tamaños finos van con `style`
   inline. Los popovers usan el controlador `cv-pop` de `cv_shared_js()`
   (`.cv-pop > [data-cv-pop-btn] + [data-cv-pop-panel hidden]`), que los porta a
   `<body>` — un panel dentro de contenedores animados por el shell se ve
   translúcido si no se porta.
9. **`php -l` limpio** en todos los ficheros. Sin mbstring más allá de
   `mb_substr`/`mb_strlen`. No usar `php -S` para probar: harness CLI (§8).
10. **Auditoría.** TODA mutación relevante llama a `cv_audit(...)` o
    `cv_audit_diff(...)` y, si toca a una captación viva, a `cv_touch($id)`
    (reinicia el contador de inactividad). El historial es inmutable: no existe
    acción de editar ni borrar filas de `cv_auditoria`.
11. **Confirmación** antes de acciones destructivas con `cvConfirm(msg, cb)`;
    avisos con `cvToast(msg, type)`.
12. **Borrado** de captaciones = soft delete (`deleted_at`). Todas las consultas
    de listados/ficha filtran `deleted_at IS NULL`.

---

## 2. Modelo de datos (leer `db/install.sqlite.sql` entero)

- `cv_captaciones` — ficha completa (bloques A-K). Campos protegidos por el motor:
  `matricula`, `prop_tel1`, `comercial_id`, `estado`, `tipo_adquisicion`.
  Columnas `*_norm` / `matricula_fuzzy`: las rellena SIEMPRE
  `cv_normalizar_fila($datos)` antes de INSERT/UPDATE.
- `cv_contactos` · `cv_notas` · `cv_fotos` · `cv_documentos` (+ `cv_doc_items`
  con la definición del checklist) · `cv_auditoria` · `cv_duplicados` ·
  `cv_transferencias`.
- Configuración: `cv_opciones` (todos los desplegables), `cv_bloques`,
  `cv_pestanas`, `cv_campos` (+ `cv_valores` para campos personalizados),
  `cv_perfiles`, `cv_config_log`, `cv_settings`.

**Nunca escribir listas de opciones a mano en una vista.** Todo desplegable sale
de `cv_opciones('<lista>')` / `cv_opt_options('<lista>', $valor)` y todo chip de
`cv_opt_badge('<lista>', $clave)`. Listas disponibles: `plataforma`, `estado`,
`motivo_rechazo`, `prioridad`, `tipo_adquisicion`, `tipo_propietario`,
`contacto_preferido`, `combustible`, `cambio`, `etiqueta_dgt`, `uso_anterior`,
`forma_pago`, `contacto_tipo`, `contacto_resultado`, `num_llaves`,
`rueda_repuesto`, `estado_general`, `estado_pintura`, `estado_neumaticos`,
`foto_categoria`.

Claves de estado que el motor usa por nombre (no inventar otras):
`nueva`, `contactada`, `cita`, `inspeccionada`, `oferta`, `negociando`,
`comprada`, `rechazada`, `archivada`, `liberada`.

---

## 3. Reglas de negocio

### 3.1 Bloqueo de captación (lo más importante del módulo)
- Una captación pertenece a UN comercial (`comercial_id` + `asignado_en`).
- **Visibilidad total:** cualquier comercial ve la ficha COMPLETA de cualquier
  captación, incluidos los datos de contacto del propietario. No se oculta nada.
  La protección es la propiedad visible + la auditoría, no el ocultamiento.
- `cv_puede_editar($c)` decide si se pinta en modo edición o solo lectura. En
  modo lectura la ficha muestra el aviso «La lleva <comercial> desde <fecha>»
  con el botón **Solicitar traspaso**.
- Solo el administrador (`cv_es_admin()`) reasigna (`captacion_asignar`, exige
  motivo, notifica a ambos comerciales y audita), libera (`captacion_liberar`,
  estado `liberada`) y fuerza la creación de un duplicado (`dup_forzar`).
- Una captación liberada la reclama cualquiera con `captacion_reclamar`.

### 3.2 Detección de duplicados (`cv_dup_buscar`)
- El formulario consulta `dup_check` en vivo (debounce 400 ms) al terminar de
  escribir **teléfono principal, teléfono secundario o matrícula** (y también con
  bastidor, email, nombre y URL de anuncio si están rellenos). Nunca bloquea la
  escritura: es una petición asíncrona y el resto del formulario sigue usable.
- Niveles devueltos por candidato: `bloqueo` (≥ 90 % configurable, registro
  vivo), `aviso` (60-90 %: posible duplicado), `archivo` (existe archivada),
  `libre` (existe liberada).
- **`bloqueo`** → panel rojo con: «⚠️ Esta captación ya la está trabajando
  [comercial] desde [fecha]», matrícula, marca y modelo, plataforma de origen,
  estado actual y fecha del último contacto; botones **Ver ficha existente**
  (solo lectura) y **Solicitar traspaso**. El botón **Guardar queda
  deshabilitado** mientras exista una coincidencia bloqueante; solo el
  administrador puede forzar (`dup_forzar`) y queda en auditoría.
- **`aviso`** → panel ámbar con el porcentaje y el motivo por candidato; el
  usuario debe marcar explícitamente «No es la misma persona / el mismo
  vehículo» (`dup_confirmar`) antes de poder guardar; esa confirmación se
  registra en `cv_duplicados` y en `cv_auditoria` con su nombre.
- **`archivo`** → panel azul: «📁 Esta captación existe en el archivo. La
  trabajó [comercial] entre [alta] y [archivado], y se archivó por inactividad.
  Último contacto: [fecha] — resultado: [resultado]», resumen de los últimos
  contactos, y botones **Reactivar y asignármela** (`captacion_reactivar`) y
  **Ver ficha archivada**. NO bloquea el guardado.
- Todo intento bloqueado o avisado se registra con `cv_dup_registrar(...)`
  (alimenta el ranking y el panel de duplicados del administrador).
- La importación masiva pasa por el mismo motor antes de insertar.

### 3.3 Archivado automático por inactividad
- Umbral configurable global y por estado (`cv_archivo_umbral`), desactivable.
- Cuenta como actividad: contacto registrado, cambio de estado, edición de
  campos, adjunto o nota → todas esas acciones llaman `cv_touch($id)`.
- Preaviso N días antes (por defecto 3) por notificación; desde la ficha el
  comercial pulsa **Mantener activa** (`captacion_mantener`), limitado a N veces
  consecutivas (`cv_mantener_activa_max`) y auditado.
- Al alcanzar el umbral: estado `archivada`, se guarda `estado_previo`,
  `archivado_en`, `archivado_tipo='auto'` y motivo; se notifica al comercial.
  Lo hace `cv_archivo_barrido()`, invocado por la acción `archivo_barrido`
  (llamada perezosa desde el panel, como máximo una vez al día).
- Archivado manual (`captacion_archivar`) exige motivo.
- Reactivar (`captacion_reactivar`): vuelve a `nueva` o a `estado_previo` (a
  elección del usuario), reasigna al comercial que reactiva, limpia
  `archivado_*`, guarda `comercial_anterior_id`, audita y notifica al comercial
  anterior («no puede reclamarla salvo autorización del administrador»).

### 3.4 Volcado a Inventario (`inventario_preflight` → `inventario_push`)
- Solo con estado `comprada`; en otro caso, aviso «Para pasar el vehículo a
  inventario, la captación debe estar en estado Cerrada - Comprada.»
- Preflight: matrícula; marca, modelo, año y km; permiso de circulación y ficha
  técnica adjuntos; contrato de compraventa firmado adjunto; cargas canceladas o
  marcadas como no aplicables; precio final acordado; al menos una foto. Devuelve
  la lista de lo que falta y no deja continuar.
- Confirmación a dos columnas (campo → valor que se va a volcar) antes de crear.
- El push inserta en `fl_vehiculos` (módulo `flota`) reutilizando su esquema y
  copia fotos y documentos; deja en blanco lo que solo existe en Inventario.
  Marca `inventario_vehiculo_id`, `volcado_en`, `volcado_por`; no se puede
  repetir. Enlace bidireccional y auditoría del volcado.
- Si `flota` no está instalado (`cv_module_active('flota')`), el botón explica
  que el módulo de inventario no está disponible.

### 3.5 Integraciones
- **Clientes:** al teclear el teléfono, `dup_check` devuelve también si existe un
  cliente del CRM con ese número (`cv_cliente_por_telefono`) → aviso «Este
  contacto ya existe en Clientes: [nombre]» con enlace y opción de vincular
  (`cliente_vincular`). `cliente_convertir` crea el cliente con los datos
  precargados y guarda el vínculo en ambos lados.
- **Calendario:** al pasar a `cita`, el mount `calendar_provider.php` proyecta el
  evento con la ubicación y el enlace de Google Maps; también las fechas límite
  de compromiso.
- **Tareas:** al crear una captación, `cv_tarea_crear` genera «Primer contacto».
  Más de N días sin contacto → tarea de seguimiento. Compromiso próximo a
  vencer → tarea de aviso.
- **Notificaciones:** siempre por `cv_notificar(...)` (usa `core_notify`).

---

## 4. Vistas

### `panel.php` (`capt_panel`) — kanban ⇄ tabla
- Conmutador de vista persistido en `localStorage` (`cvVista`), kanban por defecto.
- **Kanban:** una columna por estado de `cv_estados_kanban()`; cabecera con
  recuento y suma de importes; tarjetas arrastrables entre columnas
  (`captacion_estado` por `cvPost`, con reversión visual si el servidor rechaza).
  Cada tarjeta: matrícula, marca y modelo, año, km, precio pedido, foto
  principal, avatar del comercial, icono de la plataforma y semáforo
  (`cv_semaforo_dot`).
- **Tabla:** semáforo, matrícula, marca y modelo, año, km, precio pedido, precio
  acordado, plataforma, comercial, estado, fecha de captación y última
  modificación; orden por cualquier columna.
- Búsqueda en tiempo real por matrícula, teléfono, nombre del propietario, marca
  y modelo. **Siempre incluye las archivadas**, mostradas al final en una sección
  aparte rotulada «En archivo».
- Filtros: estado, comercial, plataforma, tipo de captación, provincia, rango de
  fechas, rango de precios, marca, prioridad, estado de documentación
  (completa/incompleta) y conmutador «Incluir archivadas».
- KPIs clicables calculados con los filtros activos menos el que impone cada KPI.
- Botonera: Nueva captación · Importar · Archivadas · Panel · Ranking ·
  Configuración (⚙️ solo administrador) · Exportar (`cv_export_menu`) · acciones
  masivas (cambiar estado, cambiar prioridad, exportar selección, archivar).
- Acciones por fila: Ver · Editar (solo si `cv_puede_editar`) · Archivar ·
  Reclamar (si liberada) · Solicitar traspaso (si es de otro) · Eliminar (admin).
- Llama a `archivo_barrido` una vez al día en segundo plano (`cvPost` sin bloquear).

### `ficha.php` (`capt_ficha`, `?id=N`) — pestañas
Cabecera: foto principal, matrícula, marca, modelo, año, km, estado (selector
rápido), semáforo, comercial y fecha de captación; botones Llamar, WhatsApp, Abrir
anuncio, Ver ubicación, Cambiar estado, **Pasar a inventario**, Editar, Archivar.
Tarjetas resumen: precio pedido, valoración, margen estimado, % de documentación,
días restantes del compromiso y «Último contacto: hace N días».
Pestañas (de `cv_pestanas`): Resumen · Vehículo · Propietario · Documentación ·
Valoración · Compromiso · Contactos y llamadas · Fotos y multimedia · Notas ·
Historial. Cada bloque lleva su ⚙️ (solo admin) que abre `capt_config` en ese
bloque. Documentación con arrastrar y soltar, barra de progreso y previsualización.
Valoración recalcula el margen en vivo. Compromiso muestra el contador de colores.
Historial: tabla cronológica de `cv_auditoria`, solo lectura.

### `form.php` (`capt_form`, `?id=N` opcional)
Secciones colapsables por bloque visible de `cv_bloques`, campos de `cv_campos`
(sistema + personalizados). Control de duplicados en vivo (§3.2) con el botón
Guardar deshabilitado mientras haya bloqueo. Campos condicionales: importe y
entidad de las cargas solo si hay cargas; bloque de compromiso solo si el tipo es
depósito de venta; vehículo entregado solo si es permuta; motivo de rechazo solo
si el estado es rechazada. Borrador automático en `localStorage` +
`borrador_guardar`. `tabindex` correlativo y Enter salta al campo siguiente.

### `archivo.php` (`capt_archivo`)
Mismas columnas que la tabla del panel más fecha de archivado, motivo (automático
por inactividad / manual), comercial asignado y días que estuvo activa. Búsqueda
en tiempo real, mismos filtros, exportación completa y acciones masivas de
reactivar o eliminar.

### `dashboard.php` (`capt_dashboard`)
KPIs del periodo (mes actual por defecto, selector día/semana/mes/año/rango) y
gráficas con `CRMECharts` (ECharts es el renderer único del core; si no está
disponible, degradar a barras HTML): captaciones por plataforma, captaciones y
cierres por comercial, evolución mensual creadas vs. cerradas, distribución por
estado, distribución por tipo, marcas más captadas y captaciones por provincia.

### `ranking.php` (`capt_ranking`)
Una fila por comercial con: creadas, compradas, % de cierre, rechazadas, importe
total comprado, margen medio (€ y %), días medios hasta el cierre, captaciones
sin contacto > 7 días, archivadas por inactividad, reactivadas por otro y
duplicados bloqueados. Filtros por rango de fechas, plataforma y tipo. Orden por
cualquier columna. Exportación PDF/Excel por mes, año, rango y filtros activos.

### `importar.php` (`capt_importar`)
Tres pasos: plantilla CSV descargable (`import_template`, con BOM) → previsualización
(`import_preview`: filas válidas/erróneas, duplicados detectados por el motor,
resumen «N se importarán, M se descartan por duplicado») → confirmación
(`import_commit`).

### `config.php` (`capt_config`) — solo administrador
Pestañas: **Campos y bloques** (editor completo: crear, editar, ocultar, borrar
—con doble aviso indicando cuántos registros tienen ese campo relleno y oferta de
exportar antes—, reordenar por arrastre, mover de bloque y de pestaña, marcar
como columna de tabla, filtrable y exportable; los 5 campos protegidos solo se
pueden renombrar), **Desplegables** (añadir, renombrar, reordenar, ocultar,
borrar opciones, con color e icono y marca de valor por defecto), **Checklist de
documentación**, **Ajustes generales** (todos los valores de `cv_settings`),
**Perfiles de configuración** (guardar, aplicar, exportar e importar) y
**Duplicados detectados** (`dup_panel`). Vista previa en vivo del formulario,
botones Guardar cambios / Descartar / Restaurar configuración por defecto, y
registro de todo cambio en `cv_config_log`.

---

## 5. Acciones
Una por fichero en `actions/`, con el id EXACTO del `manifest.json`.
`foto_ver.php` y `doc_descargar.php` streamean con `cv_storage_path()` /
`cv_documento_path()` validando la ruta y `return;` sin array. Las subidas usan
`cv_save_upload($_FILES['x'], 'foto'|'doc')`; la primera foto de una captación se
marca `es_principal = 1`.

## 6. Textos de interfaz
Español de España, tuteo, sin jerga técnica. Los mensajes literales de duplicado,
archivo y volcado a inventario están en §3 y deben aparecer tal cual.

## 7. Responsive
La ficha se rellena en la calle desde móvil o tablet: formularios a una columna
por debajo de `sm`, botonera de cabecera con scroll horizontal, campos táctiles
(altura mínima 40 px) y galería en rejilla fluida.

## 8. Verificación obligatoria por fichero
```bash
cd /workspace && php -l captacion_vehiculos/<fichero>
php -r '$_GET["view"]="capt_panel"; require "router.php";' >/dev/null
```
Sin warnings ni notices en stderr. Las acciones se prueban montando `$_POST`/
`$_GET` y llamando al router por CLI. Comprobar además:
`grep -rn "datetime('now')\|strftime(\|julianday(\|HX-Redirect" captacion_vehiculos/` → vacío.

## 9. Delta v1.5.0 (scrapper + CRM de seguimiento)
Resumen para futuros agentes del delta construido el 30-jul-2026 (spec completa:
`DELTA_SPEC.md` del scratchpad de aquella sesión; contrato del robot:
`scrapper_contract.md`). Las reglas duras de §1 siguen vigentes.

### 9.1 Modelo de datos nuevo
- `cv_captaciones` +19 columnas: bloque anuncio (`anuncio_portal_id` con índice
  `idx_cv_anuncio_portal(plataforma, anuncio_portal_id)`, `anuncio_titulo`,
  `anuncio_descripcion`, `anuncio_num_fotos`, `anuncio_precio_anterior`,
  `anuncio_publicado_en`, `scrap_extraido_en`, `anuncio_actualizado_en`,
  `anuncio_visto_en`, `anuncio_estado` activo|retirado|republicado,
  `anuncio_retirado_en`, `anuncio_sospechoso`, `anuncio_sospecha_motivo`,
  `import_lote_id`), propietario (`prop_idioma`, `prop_whatsapp`,
  `prop_observaciones`) y valoración (`oferta_importe`, `comision_importe`).
  `anuncio_estado/visto_en/retirado_en/actualizado_en` los gestiona el MOTOR:
  no son campos de formulario ni están en `cv_campos_sistema()`.
- `cv_contactos` +11 columnas de llamada: `duracion_seg`, `objecion`, `interes`,
  `disponibilidad`, `precio_esperado`, `estado_coche`, `proximo_seguimiento`,
  `audio_path/nombre/mime/size`.
- Tablas nuevas: `cv_import_lotes` (contadores por lote + `sync_retiradas`),
  `cv_anuncio_eventos` (alta|precio_baja|precio_sube|cambio|retirado|
  republicado, con lote y valores antes/después) y `cv_seguimientos`
  (pendiente|hecho|cancelado|reprogramado, encadenables).
- Maestros: listas `objecion` (17), `interes` (5), `idioma` (8); estados
  NO-sistema `pendiente_llamada`, `no_contesta`, `interesado`, `seguimiento`,
  `contrato_firmado` intercalados en el pipeline, con re-etiquetado condicional
  de los de sistema (solo si el admin no los había renombrado). Settings:
  `cv_scrap_retirado_lotes`=2, `cv_lead_olvidado_dias`=10, `cv_nocontesta_max`=4.
- Migración runtime `cv_schema_ensure()` (helpers.php): guard estático + marca
  `cv_schema_version`='150' en `cv_settings`; ALTER col a col en try/catch,
  CREATE TABLE IF NOT EXISTS, seeds que falten. JAMÁS DDL con
  `$pdo->inTransaction()`. La invoca `cv_campos_sync()` al arrancar.

### 9.2 Helpers de dominio nuevos (dominio.php)
- `cv_estado_cambiar($id,$nuevo,$motivo,$opts)`: ÚNICO camino para cambiar
  estado (UPDATE + `cv_audit('estado')` con ETIQUETAS legibles + entrada
  «Cierre de compra» si comprada + `cv_touch`). OJO: al consumir la auditoría
  para métricas hay que casar clave O etiqueta actual (ranking, export y embudo
  ya lo hacen así — bug corregido en la ola 3).
- `cv_seguimiento_crear/completar`, `cv_seguimientos_pendientes`,
  `cv_seguimientos_agenda` (hoy/vencidos/olvidados/racha no contesta).
- `cv_anuncio_evento`, `cv_scrap_precio` (miles con punto NUNCA decimales salvo
  coma), `cv_scrap_fecha` (corrige años imposibles tipo 0206→2026),
  `cv_anuncio_id_desde_url` (milanuncios/coches.net/wallapop/genérico),
  `cv_estado_desde_texto` (texto libre del scrapper → clave validada contra
  `cv_opciones('estado')`, también customs por etiqueta normalizada).

### 9.3 Importador: modos y sincronización
- Detección por cabeceras (≥4 características del scrapper → modo `scrapper`;
  fila de grupos o «Fuentes:» se salta). El modo `plantilla` NO cambia.
- Fila válida en scrapper = identificable: `anuncio_url` O (plataforma +
  `anuncio_portal_id`) O `prop_tel1`. Sin exigir matrícula. Filas separadoras
  de portal se saltan sin error. El estado de la preview viaja en JSON del
  cliente con `accion` por fila (nueva|actualizar:ID|omitir) y el commit
  REVALIDA contra BD.
- Matching al reimportar: (plataforma, id) → URL normalizada → `cv_dup_buscar`.
  Clasificación: nueva / actualizada (solo columnas de anuncio + eventos por
  campo, `precio_baja`/`precio_sube`) / sin_cambios / ya_gestionada (estado ≠
  nueva/pendiente_llamada o con contactos: JAMÁS pisar estado, comercial ni
  datos comerciales) / comprada-volcada (no tocar nada) / republicada (match
  difuso con retirada/archivada → `anuncio_estado`='republicado' + evento).
  `anuncio_visto_en` se sella en TODAS las filas vistas; siempre se crea
  `cv_import_lotes`.
- Retiradas: solo con `sync_retiradas` marcado; activas del mismo portal con
  id de anuncio, no vistas en los últimos `cv_scrap_retirado_lotes` lotes →
  retirado + evento + `cv_notificar` al comercial. Nunca toca el estado
  comercial.

### 9.4 Consumidores
- Ficha: seguimientos + llamada completa con audio (streaming `contacto_audio`
  patrón foto_ver), mini-timeline en Resumen, chips retirado/republicado y
  bajada de precio en cabecera.
- Dashboard: «Agenda de hoy» (usa `cv_seguimientos_agenda`), KPIs y gráficas
  nuevas (objeciones, embudo, conversión por plataforma) con patrón
  `cv_dash_chart` + fallback.
- Ranking y `ranking_export`: 13 columnas clásicas + 10 de actividad. La copia
  de `cv_ranking_datos()` del export es DELIBERADA (function_exists) y debe
  mantenerse IDÉNTICA a la de la vista al tocar cualquiera de las dos.
- Lo descartado a propósito: automatizaciones/informes programados (los cubre
  el core), proveedor de IA (solo contexto vía hook), cambios en `flota`.

### 9.5 Obligatorios del alta (1.5.1)
- **Lo único que bloquea un alta es `prop_nombre` + `prop_tel1`.** El
  formulario abre por el bloque del ajuste `cv_form_bloque_primero`
  (`propietario` por defecto; vaciarlo devuelve el orden puro de configuración),
  porque lo primero que se necesita de un lead es a quién llamar.
- `matricula` y `plataforma` son OPCIONALES en `cv_campos_sistema()`, en
  `captacion_save` y en la importación (un lead de llamada o del scrapper rara
  vez las trae). Se validan solo si vienen rellenas. NO volver a marcarlas
  obligatorias «porque falten datos»: el punto de control es
  `inventario_preflight`, que sigue exigiendo matrícula, marca, modelo, año, km,
  precio final, documentación y foto antes de volcar a Flota.
- Todo campo de sistema con valor por defecto (`estado`, `prioridad`,
  `tipo_adquisicion`, `comercial_id`) se rellena solo en el alta: ninguno puede
  bloquear un alta mínima. Si añades otro campo con `es_defecto`, hazlo igual.
- La cabecera imprescindible de la importación es «Teléfono principal», no la
  matrícula. Los duplicados intra-fichero por matrícula solo cuentan si NO está
  vacía.
- El cambio viaja a instalaciones existentes por `cv_schema_ensure()`
  (`cv_schema_version = 152`; el paso de obligatorios entró en la 151), que reescribe los `obligatorio` de `cv_campos`
  una sola vez; a partir de ahí manda lo que configure el administrador.

### 9.6 Alta con comprobación previa y bandeja «Scrapeados» (1.5.2)
- `capt_form` SIN `id` renderiza el bloque `#cv-preflight` (nombre + teléfono +
  Comprobar) y el cuerpo `#cv-form-cuerpo` con `hidden` puesto POR EL SERVIDOR.
  No usar Alpine aquí: el fichero no lo usa y `hidden` evita el parpadeo. El
  paso previo llama a `dup_check` con `cvPost` y sus inputs viven FUERA del
  `<form>` (para que el Enter-salta-al-siguiente-campo no los toque); lo
  comprobado se copia al formulario y, si el campo está oculto por
  configuración, viaja en un `input hidden` de respaldo. En edición no se pinta.
- `dup_check` devuelve además `comercial`, `asignado_en(_label)`,
  `tiene_comercial`, estado, plataforma, vehículo, alta y último contacto. Son
  claves AÑADIDAS: su único consumidor es `views/form.php`, pero no las quites.
- `cv_telefono_registrado($tel, $excluirId, $conCliente)` (dominio.php) es el
  único motor del aviso «Ya registrado»: lo comparten el alta, la bandeja y el
  importador. Busca por `prop_tel1_norm`/`prop_tel2_norm` incluidas archivadas y
  liberadas (nunca borradas) y en clientes del CRM.
- `capt_scrapeados` lista `asignacion_pendiente = 1` con `archivado_en IS NULL`
  (una pendiente archivada se reactiva, no se reparte). `scrapeados_asignar`
  sella comercial + `asignado_en`, pone `asignacion_pendiente = 0` y `estado`
  en la fase `nueva`, audita y notifica; valida el comercial contra
  `cv_users_options()` (ojo: `cv_user_name()` de un id inexistente devuelve
  «Usuario #N», no vacío, así que NO sirve para validar).
- Las acciones que reciben el id por GET o POST deben leer `$_GET`/`$_POST`
  explícitamente: `$_REQUEST` es una foto del arranque y llega vacío si el
  router reescribe parámetros.
- El importador en modo scrapper NO asigna al que importa: sin «Agente
  Asignado» resoluble, `comercial_id` NULL + `asignacion_pendiente = 1`. Toda
  vista que pinte el comercial debe tolerar NULL («Sin asignar»).

### 9.7 Paso a Inventario sin papeleo (1.5.3)
- `cv_inventario_faltan()` (includes/inventario_map.php) exige SIEMPRE matrícula,
  marca, modelo, año, km y precio final. La documentación
  (`cv_doc_items.obligatorio_inventario`), el justificante de cancelación de
  cargas y «al menos una foto» solo bloquean si
  `cv_setting_get('cv_inventario_exigir_docs', 0)` vale 1.
- Ese ajuste **nace desactivado** (install + migración 153). Existía desde el
  principio en Configuración y se guardaba, pero la función no lo leía: es el
  patrón de bug a vigilar — un interruptor de Ajustes sin consumidor real da
  falsa sensación de configurabilidad. Al añadir un ajuste, grepea que alguien
  lo lea.
