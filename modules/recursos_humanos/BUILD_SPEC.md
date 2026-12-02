# BUILD_SPEC · recursos_humanos v1.0.0

Contrato interno para construir las vistas/acciones del módulo. La fundación ya está hecha
(manifest.json, db/install.*.sql, actions/_guard.php, includes/helpers.php, cableado en
router.php + db.php del preview con seed demo). **NO tocar**: manifest.json, db/*.sql,
includes/helpers.php, actions/_guard.php, /workspace/router.php, /workspace/db.php.

## Entorno y contratos del harness (resumen obligatorio)

- Preview: `php -S 127.0.0.1:8088` en /workspace; vistas `router.php?view=<id>`, acciones
  `router.php?view=<id>&action=<id>`. Los ids de vista empiezan por `rrhh_` (el router
  despacha acciones por ese prefijo). SQLite `_mascotas_preview.db`.
- **Contrato de acciones**: la acción es un `include` que puede:
  - `return ['ok'=>..., 'msg'=>..., 'errors'=>..., 'old'=>...]` → con HX-Request/Accept html
    se re-renderiza la vista con `$module_action_result` (flash); con fetch JS sin esas
    cabeceras el router lo emite como JSON. **Todo fetch JS debe añadir `&ajax=1` a la URL**
    (el core de producción solo emite JSON con ese flag). NUNCA `echo json_encode(...)` y
    además return array (doble JSON).
  - emitir su propio body (CSV/XLS/HTML/stream) → `exit;` al final (o `return;` sin array).
  - éxito de formulario grande → `header('HX-Redirect: router.php?view=...&saved=1'); return;`
- Toda acción staff empieza así:
  ```php
  require_once __DIR__ . '/_guard.php';
  require_once dirname(__DIR__) . '/includes/helpers.php';
  $g = rrhh_action_bootstrap(__FILE__, ['rrhh_empleados.crear'], ['POST']);
  if (!$g['ok']) return $g;
  global $pdo; // lo provee el router del preview o el guard en producción
  ```
- Toda vista empieza con:
  ```php
  <?php
  require_once dirname(__DIR__) . '/includes/helpers.php';
  if (!isset($pdo)) { $__db = dirname(__DIR__, 2) . '/db.php'; if (is_file($__db)) require_once $__db; }
  $flash = $module_action_result ?? null;
  ```
- Las vistas se renderizan como fragmento (HTMX swap a `#main-content`) Y como página
  completa; no emitir `<html>/<body>`. Root único: `<section id="rrhh-<vista>" class="p-4 md:p-6 space-y-4">`.
- **JS**: SIEMPRE delegación de eventos en `document` con guard global
  `if (window.__rrhhXxxInit) ... else { window.__rrhhXxxInit = true; document.addEventListener('click', fn) }`
  porque HTMX reemplaza el DOM. Alpine disponible (`x-data`, `x-show`, `[x-cloak]`); iconos
  con `<i data-lucide="...">` + al final del fragmento `if (window.lucide) lucide.createIcons();`
  (los `data-lucide` NO se pueden bindear dinámicamente con Alpine: el <i> se convierte una vez).
- Gráficas: SOLO Apache ECharts vía `window.CRMECharts` si existe, si no `window.echarts`
  (el shell del preview lo carga). Patrón: init dentro de función idempotente que se llama
  tras el swap; disponer `echarts.init(el)` con check `el.__chart && el.__chart.dispose()`.
- Tailwind clases estándar (NADA de `w-[768px]` arbitrarias: no existen en el CSS compilado
  de producción → usar style inline si hace falta un valor exacto).
- No usar funciones fecha solo-MySQL (DATE_SUB/NOW()) en SQL: calcular fechas en PHP.
  SQLite: usar `substr(fecha,1,7)` para agrupar por mes (compatible MySQL también).
- Sin ext-mbstring garantizada (hay polyfill mb_substr/mb_strlen en el preview).

## Patrones UI de referencia (leer antes de escribir)

- `/workspace/polizas/views/panel.php` — listado con búsqueda tiempo real sin perder foco:
  región `?partial=table` que re-renderiza solo `#pz-region` (outerHTML), form de filtros
  FUERA de la región con `hx-trigger="submit, change, input changed delay:350ms from:find input[name=q]"`.
- `/workspace/fichador/views/admin.php` — pestañas con `&section=`, edición inline, forms.
- `/workspace/fichador/views/panel.php` — integración time_clock, resumen horas.
Copiar el look & feel de esos módulos: cards `bg-white rounded-xl border border-slate-200 shadow-sm`,
títulos `text-lg font-semibold text-slate-900`, KPIs con icono lucide, botones primarios
`bg-slate-900 text-white rounded-lg px-3.5 py-2 text-sm hover:bg-slate-700`, badges de estado con colores.

## Modelo de datos (ya instalado, ver db/install.sqlite.sql)

`rrhh_departamentos(id,nombre,descripcion,responsable_empleado_id,color,activo)`
`rrhh_empleados(id,user_id,foto_path,nombre,dni,fecha_nacimiento,telefono,email,direccion,departamento_id,puesto,responsable_id,tipo_contrato,fecha_alta,fecha_fin_contrato,fecha_fin_prueba,salario_base,estado,dias_vacaciones_anuales,etiquetas)`
`rrhh_documentos(id,empleado_id,tipo,nombre,file_path,mime,size_bytes,periodo,fecha_caducidad,subido_por)`
`rrhh_ausencias(id,empleado_id,tipo,fecha_inicio,fecha_fin,dias_solicitados,motivo,estado,documento_path,revisado_por,revisado_en,review_notas,fichador_absence_id)`
`rrhh_evaluaciones(id,empleado_id,evaluador_id,fecha,periodo,puntuacion 1-10,comentarios,plan_mejora)` + `rrhh_evaluacion_objetivos(evaluacion_id,titulo,estado cumplido|parcial|no_cumplido,orden)`
`rrhh_notas(id,empleado_id,autor,nota)` · `rrhh_audit_log(empleado_id,campo,valor_anterior,valor_nuevo,usuario)`
`rrhh_festivos(fecha,nombre)` · `rrhh_settings(clave,valor)`
Fichador (solo lectura + espejo ausencias): `time_clock_entries(user_id,clock_type in|out|break_*,clocked_at)`,
`time_clock_daily_summary(user_id,work_date,worked_minutes,extra_minutes,late_minutes)`,
`time_clock_absences(user_id,absence_type,start_date,end_date,status,notes,...)`, `time_clock_staff(user_id,...)`.
El enlace es `rrhh_empleados.user_id` ↔ `time_clock_*.user_id`.

## Helpers disponibles (includes/helpers.php) — usarlos, no reimplementar

- Catálogos: `rrhh_tipos_contrato() rrhh_estados_empleado() rrhh_tipos_ausencia()
  rrhh_estados_ausencia() rrhh_tipos_documento()`
- `rrhh_current_user($pdo)` → `['id','name']`
- `rrhh_setting_get/set($pdo, clave[, default])`
- `rrhh_dias_laborables($pdo, 'Y-m-d', 'Y-m-d')` → int (excluye findes + festivos)
- `rrhh_balance_vacaciones($pdo, $empleadoRow[, $anio])` → `[total,usados,pendientes,restantes]`
- `rrhh_audit($pdo,$empId,$campo,$antes,$despues,$usuario)` y `rrhh_audit_diff(...)`
- `rrhh_fichador_activo($pdo)` · `rrhh_sync_ausencia_fichador($pdo,$ausenciaRow,$empleadoRow,$revisor,$borrar=false)`
  · `rrhh_fichador_resumen_mensual($pdo, ?userId, desde, hasta)` → `[{mes,worked,extra,late}]` (minutos)
- Ficheros: `rrhh_upload_store($field,$subdir,['jpg','png',...])` → `['ok','path','mime','size','name']`;
  `rrhh_upload_delete($rel)`; `rrhh_file_url($rel)` (URL staff para <img>/descarga)
- Export: `rrhh_export_emit($filename,'csv|xls|pdf',$headers,$rows,$titulo)` + `exit;`
  y `rrhh_export_periodo($_REQUEST)` → `[desde|null, hasta|null, etiquetaTexto]`
- `rrhh_alertas($pdo[, $empleadoId])` → contratos por vencer, fin de prueba, docs caducados, cumpleaños
- IA code-only: `rrhh_ai_resumen_empleado($pdo,$id)` → string; `rrhh_absentismo_analisis($pdo[, $id])`
  → `[{empleado_id,nombre,departamento,score,riesgo,motivos[]}]`
- `rrhh_notify(?userId,msg,type,href,meta)` (no-op en preview)

## URLs internas del módulo (contrato de navegación)

- Lista: `router.php?view=rrhh_empleados` (+`&partial=table` re-render de la región)
- Ficha nueva/editar: `router.php?view=rrhh_empleado_form[&id=N]`
- Detalle: `router.php?view=rrhh_empleado_detalle&id=N[&tab=datos|documentos|ausencias|fichajes|evaluaciones|notas|historial]`
- Ausencias: `router.php?view=rrhh_ausencias[&vista=calendario][&mes=YYYY-MM]`
- Evaluaciones: `router.php?view=rrhh_evaluaciones[&empleado_id=N]`
- Importar: `router.php?view=rrhh_importar`
- Ajustes: `router.php?view=rrhh_ajustes[&tab=departamentos|festivos|general]`
- Foto/documento: `rrhh_file_url($rel)`. Acciones según manifest.json (ya definidas).

## Interrelación obligatoria

- Todo empleado listado enlaza a su detalle; departamento enlaza a lista filtrada; KPIs del
  dashboard clicables hacia listas filtradas; alertas enlazan al detalle del empleado (tab
  correspondiente); ausencia enlaza al empleado y viceversa (tab ausencias); evaluación ídem.
- Aprobar/rechazar ausencia llama `rrhh_sync_ausencia_fichador` y `rrhh_notify`.
- Tab Fichajes y KPIs de horas leen time_clock_* SOLO si `rrhh_fichador_activo($pdo)`;
  si no, mostrar aviso suave «Instala/activa el módulo Fichador para ver fichajes».
- Todo formulario valida server-side y repuebla con `old` en error; éxito → flash o HX-Redirect.

## Checklist por fichero antes de terminar

`php -l` limpio; sin `echo` + `return array` mezclados; sin rutas hardcodeadas fuera de
`router.php?...`; iconos lucide re-inicializados; JS con guard `window.__rrhh*`; textos en
castellano; escapado con `s()` (helper global del preview; si no existe usar
`htmlspecialchars`).
