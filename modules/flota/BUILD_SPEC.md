# FLOTA · Compraventa de vehículos para concesionario
## BUILD SPEC — contrato de generación (leer ANTES de escribir código)

Módulo NEXGESTION slug `flota`, prefijo de vistas `flota_`, prefijo de tablas
`fl_`, prefijo de funciones `fl_`. UI 100% en español. Formatos es-ES: fechas
`DD/MM/YYYY` (`fl_date_es`), dinero `1.500,00 €` (`fl_money`), km `120.000 km`
(`fl_km`). En BD siempre ISO (`Y-m-d`) y decimales con punto.

**Referencia de patrones (LEER estos ficheros como plantilla, son el estándar):**
- `/workspace/correduria_seguros/views/renovaciones.php` (listado con filtros+export+partial)
- `/workspace/gestion_obras/views/proyectos.php` (listado moderno con KPIs)
- `/workspace/flota/includes/ui.php` (componentes fl_* ya creados: úsalos SIEMPRE)
- `/workspace/flota/includes/helpers.php` (catálogos y utilidades; NO redefinir)
- `/workspace/flota/includes/export.php` (fl_export_emit / fl_export_menu / fl_export_period / fl_pdf_shell)
- `/workspace/EXTERNAL_DEV_GUIDE.md` y `/workspace/STACK_CORE_UI.md`

## Reglas duras

1. **NO implementar roles/permisos/seguridad propios**: el core los provee. Las
   vistas llaman `fl_require('ver')` (stub en `includes/permissions.php`); las
   acciones abren con:
   ```php
   require_once __DIR__ . '/_guard.php';
   $guard = flota_action_bootstrap(__FILE__, ['flota_panel.editar'], ['POST']);
   if (!$guard['ok']) return $guard;
   require_once __DIR__ . '/../includes/helpers.php';
   ```
2. **Contrato de acciones del router** (`/workspace/router.php`):
   - Acción que devuelve `array` → flash o JSON según cliente. Para fetch JS usar
     SIEMPRE `flPost(url, data, cb)` de ui.php (añade `ajax=1` y Accept JSON).
   - Acción que emite su propio body (CSV/streaming/HX-Redirect) → `return;`
     (no-array) tras emitir. NUNCA `echo json_encode(...)` + `return array`.
   - Éxito de formulario de página completa → `header('HX-Redirect: router.php?view=flota_vehiculo&id=N&saved=1'); return;`
     Errores de validación → `return ['errors'=>[campo=>msg], 'old'=>$_POST]` y la
     vista pinta errores inline con `fl_field_error()` + repobla con `old`.
   - Al final conviene `return fl_action_respond([...])` para respuestas JSON robustas.
3. **Vistas**: docblock inicial, luego
   `require_once __DIR__ . '/../includes/ui.php';` (+ `export.php` si aplica),
   `fl_require('ver');`, `$flash = $module_action_result ?? null;` +
   `echo fl_flash_toast($flash) . fl_saved_toast() . fl_shared_js();`.
   Sin `require db.php` ($pdo es global). Root: `<div data-module-root="flota">`.
4. **Listados**: búsqueda en tiempo real sin perder foco → form de filtros FUERA
   de la región, `hx-trigger="submit, change, input changed delay:350ms from:find input[name=q]"`
   hacia `router.php?view=flota_panel&partial=table`, target `#fl-panel-region`,
   swap outerHTML. Si `($_GET['partial']??'')==='table'` la vista renderiza SOLO
   la región y `return;`. Paginación `fl_pagination()` (25/pág por defecto),
   orden `fl_th()`, chips `fl_chips()`, vacío `fl_empty()`.
5. **JS**: delegación de eventos en `document`, guards
   `if (window.__flXInit) return; window.__flXInit = true;`, scripts con
   `<script data-fragment-script="fl-...">`. Alpine para estado local
   (registrar con el patrón `Alpine.data` del PLAYBOOK §6.1). Iconos lucide
   `<i data-lucide="...">` (fl_shared_js ya re-crea iconos tras cada swap; NO
   bindear `:data-lucide` con Alpine). Enlaces a documento standalone
   (export PDF, descargas): `hx-boost="false" target="_blank"` SIEMPRE.
6. **SQL portable**: PROHIBIDO `datetime('now')`, `date('now')`, `strftime(`,
   `julianday(`, `||` concatenación en SQL. Usar `fl_sql_now($pdo)`,
   `fl_sql_today($pdo)`, `fl_sql_month_expr`, `fl_sql_datediff`, `fl_sql_concat`.
   Timestamps de INSERT/UPDATE: pasar `date('Y-m-d H:i:s')` desde PHP como bind.
7. **php -l limpio** en todo fichero. Sin mbstring (solo mb_substr/mb_strlen del
   polyfill). No usar `php -S` (probar con harness CLI `php -r`).
8. **Historial**: TODA mutación relevante de un vehículo llama
   `fl_historial_log($vehId, $tipo, $campo, $old, $new)` o `fl_historial_diff()`.
   Tipos: estado | precio | cliente | campo | foto | documento | operacion.
9. **Soft delete**: `vehiculo_delete` solo pone `deleted_at`; TODAS las consultas
   de listados/detalle filtran `deleted_at IS NULL` (salvo historial).
10. **Confirmación** antes de destructivas con `flConfirm(msg, cb)`.
    Toasts: `flToast(msg, type)` o flash del router.

## Esquema (db/install.sqlite.sql — leerlo entero)

- `fl_vehiculos` — ficha completa. Campos clave: `matricula` (UNIQUE, obligatoria),
  `vin` (única opcional), `marca`/`modelo`/`anio`/`km` obligatorios,
  `combustible` (claves de `fl_combustibles()`), `cambio` (`fl_cambios()`),
  `precio_compra` (SOLO visible para admin — en preview siempre visible, pero
  marcar con clase `fl-admin-only` y comentario), `precio_venta` (>0 obligatorio),
  `estado_id`→fl_estados, `ubicacion_zona`+`ubicacion_posicion`,
  `fuente_id`→fl_fuentes + `origen_cliente_id`/`origen_texto` +
  `fecha_adquisicion`+`precio_adquisicion` (Sección 6),
  `cliente_id`+`operacion_id` (vínculo VIGENTE, denormalizado de fl_operaciones),
  `fecha_alta` (base de "días en stock"), `fecha_venta`, `deleted_at` (soft delete).
- `fl_estados` — ciclo de vida configurable. Los 6 de sistema (`es_sistema=1`,
  claves `transito|preparacion|disponible|reservado|vendido|baja`) NO se pueden
  borrar ni cambiar de clave (sí renombrar/recolorear). Custom: `es_sistema=0`.
- `fl_fotos` — galería; `es_principal` marca la miniatura de lista/cards; `orden`.
- `fl_documentos` — `tipo` de `fl_tipos_documento()`.
- `fl_operaciones` — historial COMPLETO de vínculos (nunca se borra ni sobrescribe):
  `tipo` reserva|venta, `estado` activa|convertida|cancelada, `importe_senal`
  (obligatorio si reserva), `precio_final` (obligatorio si venta), `fecha`, `notas`.
- `fl_historial` — log de cambios visible en la ficha.
- `fl_fuentes` — lista viva de fuentes de adquisición (`fl_fuente_touch()`).

## Reglas de negocio (Secciones 5-6 del pedido)

- `operacion_save` tipo **reserva** → vehículo pasa a estado clave `reservado`,
  `cliente_id`/`operacion_id` del vehículo apuntan a la operación; historial
  tipo `cliente` y tipo `estado`. Valida: vehículo sin operación activa,
  `importe_senal` > 0, cliente existente.
- `operacion_save` tipo **venta** (directa) → estado `vendido`, `fecha_venta` =
  fecha de la operación, `precio_final` obligatorio (>0, puede diferir de
  `precio_venta`).
- `operacion_convertir` (reserva activa → venta): la reserva pasa a
  `convertida` + se crea/actualiza según diseño del agente (mantener traza),
  vehículo a `vendido` + `fecha_venta`.
- `operacion_cancelar` → operación a `cancelada` (con `motivo_cancelacion`),
  vehículo vuelve a estado `disponible` y `cliente_id`/`operacion_id` NULL,
  `fecha_venta` NULL si era venta. Historial siempre.
- Fuente de adquisición: combobox editable — `<input list>` o Alpine dropdown
  sobre `fl_fuentes` + texto libre; al guardar `fl_fuente_touch($texto)`.
- Días en stock: `fl_dias_stock($vehiculo)` / chip `fl_stock_chip($vehiculo)`.

## Vistas y ficheros por ola

**panel.php (flota_panel)** — listado dual:
- Toggle tabla ⇄ tarjetas (Alpine, persistir en localStorage `flVista`).
- KPIs clicables: total en stock, disponibles, reservados, vendidos este mes,
  valor del stock (suma precio_venta de no vendidos).
- Tabla: miniatura (foto principal vía `fl_foto_url()`; placeholder
  `<i data-lucide="car">` si no hay), matrícula, marca/modelo (+versión small),
  año, km, precio venta, estado (chip con selector rápido de cambio de estado),
  cliente vinculado (link a ficha), días en stock (`fl_stock_chip`), ubicación,
  acciones (ver/editar/eliminar con confirmación).
- Cards: foto grande, mismos datos resumidos, mismo menú de acciones.
- Búsqueda tiempo real por matrícula/marca/modelo/cliente (JOIN clients por
  cliente_id con `LIKE`); filtros: estado (multiselect chips o select), marca
  (select de marcas existentes), rango fecha_alta, rango precio_venta.
  Orden por cualquier columna (`fl_th`), paginación (`fl_pagination`).
- Botones cabecera: «Añadir vehículo» (→flota_vehiculo_form), «Importar»
  (→flota_importar), menú Exportar (`fl_export_menu('router.php?view=flota_panel&action=vehiculo_export', $filtrosActuales)`),
  acceso a Configuración (icono engranaje → flota_config).

**vehiculo.php (flota_vehiculo, `?id=N`)** — ficha completa con secciones:
cabecera (foto principal, marca/modelo/matrícula, chip estado con selector
rápido, días en stock, botones Editar/Eliminar), ficha técnica, precios
(compra marcada admin-only), ubicación editable inline (flPost a
vehiculo_ubicacion), galería (grid, clic = lightbox propio con navegación,
marcar principal, reordenar ←/→, eliminar), documentos (tabla tipo+nombre+
fecha+usuario, subir con select de tipo, descargar `hx-boost="false"`, eliminar),
panel operación (Sección 5: si hay activa → datos + cliente linkado + botones
convertir/cancelar; si no → formulario vincular con búsqueda de cliente
`cliente_buscar` autocompletar + alta rápida `cliente_crear` en modal),
adquisición (Sección 6), historial de cambios (tabla fl_historial DESC, chip
por tipo). Si `?id` no existe o borrado → estado vacío elegante con link a panel.

**vehiculo_form.php (flota_vehiculo_form, `?id=N` opcional)** — secciones
colapsables (Alpine `x-collapse` o max-height): Identificación, Estado y
ubicación, Precios, Adquisición, Notas. Fotos/documentos se gestionan en la
ficha (al crear: redirigir a ficha con toast «añade ahora las fotos»).
- Matrícula con validación en vivo: `hx-get` o fetch a `matricula_check?matricula=X&id=N`
  con debounce 400ms → borde/icono verde (libre) o rojo (duplicada) + mensaje.
- `tabindex` correlativo en TODOS los campos + Enter pasa al siguiente campo
  (guard `window.__flEnterNextInit`, patrón polizas: solo dentro de `form.fl-form`).
- Validaciones server: matrícula requerida+única, marca/modelo/año/km
  requeridos, precio_venta > 0. Errores inline (`fl_field_error`) + `old`.
- Éxito → HX-Redirect a la ficha (`&saved=1`).

**importar.php (flota_importar)** — 3 pasos (Alpine): 1) descargar plantilla
(`import_template`, CSV con BOM y cabeceras exactas) + subir fichero CSV/Excel
(.csv nativo; .xls/.xlsx: aceptar y avisar que se procesa como CSV si falla,
mínimo CSV completo); 2) `import_preview` → tabla con filas válidas/erróneas
(matrícula duplicada en BD o en el propio fichero, campos obligatorios,
formatos) y resumen; los datos validados viajan en un hidden JSON;
3) `import_commit` → inserta válidas, muestra resultado. Estados/fuentes por
nombre: match case-insensitive contra fl_estados/fl_fuentes (crear fuente nueva
con fl_fuente_touch; estado desconocido → `disponible`).

**config.php (flota_config)** — tarjetas: Estados del ciclo de vida (lista
ordenable con nombre editable, selector de color entre los tokens de
`fl_color_classes` con preview del chip, añadir nuevo, eliminar solo si
`es_sistema=0` Y sin vehículos usándolo — si tiene, pedir estado destino y
reasignar), Fuentes de adquisición (renombrar/eliminar con reasignación a NULL),
Ajustes (nombre/dirección/logo para PDF: claves `fl_empresa_nombre`,
`fl_empresa_direccion`, `fl_empresa_logo_url` vía `fl_setting_set`).

**Acciones** — una por fichero en `actions/`, ids EXACTOS del manifest.json.
`foto_ver.php`/`doc_descargar.php` streamean con `fl_storage_path()` (valida
path), `Content-Type` desde la fila, `readfile`, `return;`. Subidas con
`fl_save_upload($_FILES['x'], 'foto'|'doc')`; multi-foto: iterar
`$_FILES['fotos']['name'][]`. Primera foto de un vehículo → `es_principal=1`.

**Mounts/hooks/public** (ola 2B): sidebar_link.php, dashboard_widget.php
(mini KPIs + últimos vehículos), client_panel.php (vehículos comprados/reservados
del cliente `$client_id` del contexto), config_button.php, hooks/ai_customer_context.php
(texto plano: vehículos vinculados al cliente), public/status.php (JSON
{ok, module, version, tables} con recuento portable information_schema/sqlite_master).

**seed.preview.php** (ola 2B): guard por COUNT sobre fl_vehiculos. 12-16
vehículos realistas (marcas/modelos/matrículas españolas variadas, estados
repartidos, 2-3 vendidos con operación+cliente, 1-2 reservados, historial y
operaciones coherentes, fuentes usadas), fotos = SVGs generados a disco en
`storage/fotos/seed_*.svg` (coche estilizado con color distinto por vehículo),
2-3 documentos PDF mínimos en `storage/docs/`. Capturar lastInsertId reales
(NUNCA ids fijos). Clientes: usar tabla core `clients` existente (crear 3-4 si
faltan, con INSERT normal y lastInsertId).

## Verificación por fichero antes de darlo por hecho

`php -l` + render CLI:
```bash
cd /workspace && php -r '$_GET["view"]="flota_panel"; require "router.php";' >/dev/null
```
(o con `id`/`partial` según la vista) — 0 warnings/notices/errores en stderr.
Acciones: probarlas con `php -r` montando $_POST/$_GET y `include` del router.
