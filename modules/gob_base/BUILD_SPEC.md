# Suite NEX Obras (gob_*) · BUILD SPEC — contrato de la suite (leer ANTES de escribir código)

La suite es el troceo del monolito `/workspace/gestion_obras` (CORECONS) en 11 módulos hermanos
**independientes pero interrelacionados**. El monolito queda INTACTO y puede convivir en la misma
instalación (tablas `go_*` vs `gob_*`, vistas `obras_*` vs `gob*_*`). Cada módulo de la suite
mantiene la estructura, lógica y diseño de su sección original: **adaptar (copiar+renombrar), no
reescribir**.

## 1 · Tabla de la suite: slugs, prefijos y ownership de tablas

| Módulo | Slug/dir | Pref. vista+acción+función | Tablas PROPIAS (renombradas go_→gob_) |
|---|---|---|---|
| Base y Configuración | `gob_base` | `gobc_` (lib compartida usa `gob_`) | gob_settings, gob_numeracion, gob_notificaciones, gob_auditoria, gob_categorias |
| Seguimientos comerciales | `gob_seguimientos` | `gobs_` | gob_leads, gob_oportunidades, gob_etapas |
| Reservas y preventas | `gob_reservas` | `gobr_` | gob_preventas |
| Clientes 360° | `gob_clientes360` | `gob360_` | gob_interacciones |
| Presupuestos IA | `gob_presupuestos` | `gobp_` | gob_presupuestos, gob_presupuesto_capitulos, gob_presupuesto_partidas, gob_precios, gob_catalogo, gob_plantillas, gob_plantilla_partidas |
| Obras y proyectos | `gob_obras` | `gobo_` | gob_obras, gob_crono_tareas, gob_tareas, gob_subcontratas, gob_subcontrata_hitos, gob_documentos, gob_incidencias, gob_incidencia_acciones, **gob_costes** |
| Control financiero | `gob_finanzas` | `gobf_` | gob_certificaciones, **gob_facturas** (emitidas Y recibidas, columna `direccion`), gob_tesoreria, gob_avales |
| RRHH de obra | `gob_rrhh` | `gobh_` | gob_trabajadores, gob_fichajes, gob_partes, gob_ausencias, gob_prl, gob_epis |
| Compras y proveedores | `gob_compras` | `gobk_` | gob_proveedores, gob_materiales, gob_categorias_material, gob_tarifas, gob_tarifa_historial, gob_pedidos, gob_pedido_lineas |
| Postventa y garantías | `gob_postventa` | `gobv_` | gob_garantias (las incidencias postventa viven en gob_incidencias de Obras, `ambito='postventa'`) |
| IA y Analítica | `gob_ia` | `gobi_` | gob_riesgos, gob_paneles, gob_mercado, gob_sentimientos |
| Estudios de precios de mercado | `gob_mercado_precios` | `gobm_` | gob_mp_estudios, gob_mp_resultados, gob_mp_precios, gob_mp_fuentes |

Las **acciones** se renombran con el prefijo del módulo (`lead_save`→`gobs_lead_save`,
`pre_aceptar`→`gobp_pre_aceptar`, …) para unicidad global. Las **vistas** igual
(`obras_pipeline`→`gobs_pipeline`). Los **permisos** son `<vista>.<permiso>` (p.ej.
`gobs_pipeline.ver`). Uninstall de cada módulo dropea **SOLO** sus tablas propias.

## 2 · Interoperación (regla de oro)

NO hay bus de eventos. Un módulo accede a datos ajenos así, y solo así:

1. **`require_once __DIR__ . '/../gob_base/lib.php'`** — siempre (todos declaran
   `depends_on: ["crm_core", "gob_base"]`). Solo se puede incluir la lib de OTRO hermano si es
   dependencia dura declarada (único caso: gob_postventa → gob_obras).
2. **Lectura de tabla ajena**: SIEMPRE `gob_table_exists($pdo, 'gob_x')` + `try/catch` + ocultar
   el bloque/columna si falta. La vista debe funcionar (con menos datos) sin el hermano.
3. **Escritura cross-módulo**: SOLO vía helpers de base — `gob_coste_add()` /
   `gob_coste_delete_origen()` (libro mayor), `gob_next_number()` (numeración), `gob_notify()`,
   `gob_audit()`, `gob_setting_get/set()`. Escritura directa a tabla ajena solo con probe previo
   y degradación explícita (patrón: gobk_facp_* escribe gob_facturas si Finanzas está).
4. **Botones que disparan acciones de otro módulo o dependen de él**: ocultar con
   `gob_module_active('<slug>')`. El action correspondiente repite el probe server-side.

## 3 · Lo que da gob_base/lib.php (NO redefinir en los módulos)

- Portabilidad SQL (ÚNICA fuente permitida): `gob_is_mysql`, `gob_sql_now`, `gob_sql_today`,
  `gob_sql_date_add_days`, `gob_sql_datetime_add_days`, `gob_sql_date_add_months`,
  `gob_sql_month_expr`, `gob_sql_year_expr`, `gob_sql_datediff`, `gob_sql_concat`.
- Formato: `gob_money`, `gob_pct`, `gob_date_es`, `gob_datetime_es`, `gob_dec`, `gob_days_until`, `gob_ago`.
- Listados: `gob_qs`, `gob_sort`, `gob_per_page`, `gob_paginate`, `gob_fetch`.
- Núcleo: `gob_setting_get/set`, `gob_next_number`, `gob_notify`, `gob_unread_count`, `gob_audit`,
  `gob_core_task_create`, `gob_client_name`, `gob_clients_options`, `gob_users_options`,
  `gob_clients_ensure_columns`.
- Permisos: `gob_require('<permiso>')` en vistas, `gob_current_user`, `gob_current_user_id`, `gob_current_user_name`.
- Probes: `gob_table_exists`, `gob_column_exists`, `gob_module_active`, `gob_suite_map`, `gob_suite_sentinels`.
- Contratos: `gob_coste_add`, `gob_coste_delete_origen`, `gob_obra_label`, `gob_obras_options`, `gob_coste_hora`.
- Vocabulario de familia: `gob_tipos_obra`, `gob_type_label/icon`, `gob_formas_pago`,
  `gob_categorias_coste`, `gob_origenes_coste`.
- UI completa (`includes/ui.php`: `gob_badge`, `gob_kpi`, `gob_page_header`, `gob_tabs`,
  `gob_flash_toast`, `gob_shared_js` con `gobPost/gobToast/gobConfirm/gobIcons`, data-attrs
  `data-gob-check-all`/`gob-row-check`/`gob-bulk-bar`/`gob-ajax-form`) y export
  (`includes/export.php`: `gob_export_emit`, `gob_pdf_shell` — lee marca `gob_empresa_*`, `gob_export_menu`).

Los **catálogos de dominio** (estados de lead/factura/pedido/etc.) van en la `lib.php` de CADA
módulo, renombrados de `gestion_obras/includes/helpers.php` con el prefijo del módulo
(`gobs_estados_lead()`, `gobf_estados_factura()`, …). El troceo de
`gestion_obras/includes/engine.php`: motor de precios+`gobp_presupuesto_aceptar`→gob_presupuestos;
coste real/desviación/progreso→gob_obras; recalc coste-hora→gob_rrhh; riesgos→gob_ia;
lead_score→gob_seguimientos.

## 4 · Numeración y settings

- Prefijos `gob_next_number`: PRE (presupuestos), OBR (obras), CERT y FAC (finanzas), OC
  (compras), INC (obras/postventa). Sin colisión con go_numeracion del monolito.
- Cada módulo siembra SUS claves de gob_settings con default en su seed (solo si no existen);
  parámetros del motor (`gob_gg_pct_def`, `gob_bi_pct_def`, `gob_indirectos_pct_def`,
  `gob_umbral_desviacion`, `gob_iva_def`, `gob_dias_alerta`) y marca (`gob_empresa_*`,
  `gob_condiciones_comerciales`, `gob_textos_legales`) ya los siembra gob_base.

## 5 · Seeds de preview (coherentes entre módulos)

`db/seed.preview.php` idempotente (guard por clave `seed.<slug corto>` en gob_settings o conteo
de tabla propia). Los CLIENTES son los del core sembrados por gob_base: leer
`gob_setting_get('seed.cliente_a_id' | 'seed.cliente_b_id' | 'seed.cliente_c_id')`. Si el seed
necesita una obra/presupuesto de otro módulo, hacer probe y buscarlo por número (`OBR-…-0001`);
si no está, sembrar sin esa referencia (NULL) — nunca inventar ids fijos de tablas ajenas.

## 6 · Reglas duras heredadas (el preview NO las detecta todas: cumplirlas SIEMPRE)

- PROHIBIDO en SQL: `datetime('now')`, `date('now'…)`, `strftime(`, `julianday(`, concatenación
  `||`. Usar `gob_sql_*`. (MySQL de producción rompe con 500 si no.)
- Todo `target="_blank"` lleva `hx-boost="false"` (documentos standalone vs SPA htmx).
- Sin funciones `mb_*` más allá de mb_substr/mb_strtolower/mb_strtoupper/mb_strlen.
- Datos maestros que un `<select>` necesite para ser usable → `INSERT IGNORE/OR IGNORE` en los
  DOS install SQL (no solo en el seed). MySQL: nada de `TEXT` con DEFAULT ni TEXT en claves →
  `VARCHAR(191)`/`VARCHAR(20)`.
- Toda acción: `require_once __DIR__ . '/_guard.php';` +
  `<slug>_action_bootstrap(__FILE__, ['<vista>.<permiso>'], ['POST'])` (copiar
  `gob_base/actions/_guard.php` cambiando el slug). Toda vista: `gob_require('ver')`.
- Vistas con `<script>` propio: atributo `data-fragment-script` (re-ejecución tras swap htmx).
- Enlaces públicos con `app_public_url('<alias>')` si el core lo expone (fallback manual).
- Contrato del router preview: acción devuelve array → flash; o emite JSON/binario y `exit`.
  Usar `gob_action_respond()` para respuestas JSON.

## 7 · Contrato de ficheros por módulo

`manifest.json` (slug, depends_on `["crm_core","gob_base"]`, provides `gob.<dominio>.core`,
consumes `gob.base.core` + lo que aplique, views/actions/mounts/public status) ·
`lib.php` (require base + catálogos + motor propio) · `actions/_guard.php` + acciones ·
`views/` · `mounts/sidebar_link.php` (order 365-375) · `public/status.php` (patrón gob_base:
recuento de tablas PROPIAS) · `db/install+uninstall .sqlite+.mysql` · `db/seed.preview.php` ·
`tools/render_view.php` (copiar de gob_base/tools) · `includes/jobs.php` si el dominio tiene jobs
(runner `<pfx>run_daily_jobs($pdo)` con sentinela propia `<pfx>last_daily_run` en gob_settings) ·
`README.md` + `CHANGELOG.md`.

## 8 · Verificación mínima antes de dar un módulo por cerrado

1. `php -l` de todo el módulo = 0 errores; manifest JSON válido.
2. `php <modulo>/tools/render_view.php <cada vista>` sin warnings/errores en stderr.
3. Smoke greps del §6 (fechas SQLite, `||`, target=_blank sin hx-boost, `\bgo_[a-z_]*\(` residual
   = 0, tablas `go_` residuales = 0).
4. Instalar dos veces (idempotente); uninstall dropea exactamente las tablas propias.
5. Probar la degradación documentada del módulo (hermano ausente → bloque oculto, sin errores).

## 9 · Catálogos configurables por empresa (v1.1)

Toda lista de dominio (estados, tipos, canales, etiquetas…) se define en la lib de su módulo
con los valores DE SERIE y se pasa por `gob_catalog('<modulo>.<lista>', $defaults)`. Los
overrides de empresa viven en `gob_catalogos` (gob_base) y se gestionan en Configuración →
«Catálogos y listas» (acciones `gobc_cat_item_save/delete`). Reglas:

- Registrar cada catálogo nuevo en `gob_catalog_registry()` (gob_base/lib.php) para que
  aparezca en la UI. Tipos COMPARTIDOS entre módulos usan la MISMA clave de tipo (p.ej.
  `finanzas.estados_factura` la usan gobf_ y gobk_).
- Las claves de serie no se borran (las usan máquinas de estado): se personalizan, ocultan
  (activo=0) o restauran. Las claves añadidas por la empresa sí se borran.
- NO envolver catálogos que gobiernan lógica interna del motor (p.ej. gobp_fuentes_precio,
  gobf_direcciones_factura, gobo_ambitos_incidencia): son de sistema puro.
- Oficios/MO (`gob_categorias`) tienen CRUD propio en la misma pestaña
  (`gobc_oficio_save/delete`, borrado bloqueado si está en uso).
- Vista principal de cada módulo: incluir `gob_catalog_gear('<slug>')` bajo la cabecera.
