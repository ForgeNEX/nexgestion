# CORECONS · PATTERNS — esqueletos copia-pega para vistas y acciones
Léelo junto a BUILD_SPEC.md. Usa SIEMPRE las funciones `go_*` de includes/ (NO
inventes helpers ni copies funciones `cs_*` de correduría: la API difiere).

## Inventario de funciones disponibles (require en cada vista)
`require_once __DIR__ . '/../includes/ui.php';` (arrastra helpers.php) y, si tocas
presupuestos/obras/costes, `require_once __DIR__ . '/../includes/engine.php';`.
Para exportar: `require_once __DIR__ . '/../includes/export.php';`.

- Catálogos (devuelven `[clave => ['label','color','icon']]`): go_tipos_obra, go_canales_lead,
  go_clasificaciones_lead, go_estados_lead, go_etapas_pipeline, go_estados_oportunidad,
  go_estados_preventa, go_formas_pago, go_estados_presupuesto, go_origenes_presupuesto,
  go_unidades, go_fuentes_precio, go_fuentes_banco, go_estados_obra, go_prioridades,
  go_estados_tarea, go_estados_subcontrata, go_tipos_documento, go_ambitos_incidencia,
  go_tipos_incidencia, go_estados_incidencia, go_estados_certificacion, go_direcciones_factura,
  go_estados_factura, go_condiciones_pago, go_tipos_tesoreria, go_estados_tesoreria,
  go_tipos_aval, go_estados_aval, go_categorias_coste, go_origenes_coste, go_estados_trabajador,
  go_tipos_fichaje, go_estados_parte, go_tipos_ausencia, go_estados_prl, go_estados_proveedor,
  go_categorias_material, go_estados_pedido, go_tipos_garantia, go_estados_garantia,
  go_tipos_riesgo, go_niveles_riesgo, go_estados_riesgo, go_demandas_mercado,
  go_sentimientos_cat, go_temas_sentimiento, go_widgets_disponibles, go_crm_modules.
  Etiqueta de tipo de obra: go_type_label($t) / go_type_icon($t).
- Formato: go_money($v), go_pct($v,$dec=2), go_date_es($iso), go_datetime_es($iso),
  go_days_until($iso), go_ago($iso), go_dec($raw)  (parsea '1.500,25' y '1500.25').
- BD: go_setting_get/set, go_notify, go_audit, go_next_number($pdo,'PRE'|'OBR'|'CERT'|'FAC'|'OC'|'INC'),
  go_fetch($tabla,$id), go_client_name($id), go_clients_options(), go_users_options(),
  go_obra_label($id), go_obras_options($soloActivas=true), go_current_user_id(), go_current_user_name().
- Listado: go_sort($defCol,$defDir) → [$col,$dir] (lee s/d); go_per_page() (lee pp);
  go_paginate($total,$perPage) → [$page,$lastPage,$offset]; go_qs($overrides) (null = quitar clave).
- UI (devuelven HTML): go_page_header, go_kpis, go_tabs, go_chips, go_th, go_th_plain,
  go_pagination, go_badge($catalogo,$clave), go_type_chip, go_countdown_chip, go_avatar,
  go_btn, go_empty($colspan,$msg,$icon), go_integration_panel, go_field_error($errors,$k),
  go_input_cls($errors,$k), go_label($txt,$req), go_flash_toast($flash), go_saved_toast(),
  go_shared_js().  JS global expone goToast(msg,type), goConfirm(msg,cb).

`go_kpis()` compone cada tarjeta con el partial oficial `CoreKpiCard`. Las vistas
deben pasar `label`, `value`, `sub` (como hint) y, cuando aplique, `url`; la URL
queda tanto en `href` como en `hx-get`, con el target/swap indicado por el helper.
Por compatibilidad aún acepta `color` e `icon`, pero los ignora: el valor es
neutral y las métricas sólo llevan acento cuando el dominio tiene una señal
semántica explícita. Los valores son texto, no HTML.

`goConfirm(msg, cb, opts)` conserva el callback y las opciones `title`, `okLabel`
y `danger`; sólo admite `<strong>` como énfasis de presentación en `msg`. Los
demás fragmentos se muestran como texto y el diálogo se crea con CorePines Modal.
- Export: go_export_menu($actionUrl,$extra=[],$label), go_export_emit($fmt,$nombre,$cab,$filas,$meta),
  go_export_period($_GET) → [$desde,$hasta,$etiqueta], go_pdf_shell($titulo,$html,$meta).
- Motor: go_precio_material, go_coste_hora, go_consolidar_partida, go_calc_totales,
  go_recalc_presupuesto, go_consolidar_presupuesto, go_presupuesto_aceptar, go_coste_add,
  go_coste_real_obra, go_desviacion_obra, go_obra_progreso, go_lead_score, go_resumen_ia_presupuesto.

## Esqueleto de VISTA de listado (búsqueda en vivo + orden + tabs + chips + paginación + export)
Región `#go-<x>-region` re-renderizada por outerHTML; el form de filtros vive FUERA.

```php
<?php
/** Docblock: qué hace esta vista. */
require_once __DIR__ . '/../includes/ui.php';
require_once __DIR__ . '/../includes/export.php';
go_require('ver');
$flash   = $module_action_result ?? null;
$partial = ($_GET['partial'] ?? '') === 'table';

// urlFn ESTÁNDAR (over + remove): remove = claves a null
$urlFn = fn(array $over = [], array $remove = []) => go_qs(array_merge($over + ['partial' => 'table'], array_fill_keys($remove, null)));

// Filtros → WHERE + params + chips
$where = '1=1'; $params = []; $chips = [];
$q = trim((string)($_GET['q'] ?? ''));
if ($q !== '') { $where .= ' AND (l.nombre LIKE ? OR l.email LIKE ?)'; $params[] = "%$q%"; $params[] = "%$q%"; $chips[] = ['k'=>'q','label'=>'“'.$q.'”']; }
$est = (string)($_GET['est'] ?? '');
if (isset(go_estados_lead()[$est])) { $where .= ' AND l.estado = ?'; $params[]=$est; $chips[]=['k'=>'est','label'=>'Estado: '.go_estados_lead()[$est]['label']]; }

// Orden + paginación
[$sortCol,$sortDir] = go_sort('created_at','desc');
$sortMap = ['nombre'=>'l.nombre','fecha'=>'l.created_at','estado'=>'l.estado'];
$orderBy = ($sortMap[$sortCol] ?? 'l.created_at').' '.$sortDir;
$perPage = go_per_page();
$total = (int)(function() use ($pdo,$where,$params){ $s=$pdo->prepare("SELECT COUNT(*) FROM go_leads l WHERE $where"); $s->execute($params); return $s->fetchColumn(); })();
[$page,$lastPage,$offset] = go_paginate($total,$perPage);
$st = $pdo->prepare("SELECT l.* FROM go_leads l WHERE $where ORDER BY $orderBy, l.id DESC LIMIT $perPage OFFSET $offset");
$st->execute($params); $rows = $st->fetchAll();

// KPIs
$kNuevos = (int)$pdo->query("SELECT COUNT(*) FROM go_leads WHERE estado='nuevo'")->fetchColumn();

ob_start(); ?>
<div id="go-leads-region" data-url="<?= s($urlFn()) ?>">
  <?= go_kpis([
    ['label'=>'Nuevos','value'=>$kNuevos,'url'=>$urlFn(['est'=>'nuevo','p'=>1],['q'])],
  ], '#go-leads-region','outerHTML') ?>
  <?= go_chips($chips,$urlFn,'#go-leads-region', 'router.php?view=obras_leads') ?>
  <div class="bg-surface rounded-xl border border-slate-200 overflow-hidden">
    <div class="overflow-x-auto"><table class="w-full text-[13px]">
      <thead class="bg-slate-50 border-b border-slate-200"><tr>
        <?= go_th('nombre','Nombre',$sortCol,$sortDir,$urlFn,'#go-leads-region') ?>
        <?= go_th('estado','Estado',$sortCol,$sortDir,$urlFn,'#go-leads-region') ?>
        <?= go_th_plain('Acciones','right') ?>
      </tr></thead>
      <tbody>
        <?php if (!$rows) echo go_empty(3, 'No hay leads que coincidan.'); ?>
        <?php foreach ($rows as $r): ?>
        <tr class="border-b border-slate-100 hover:bg-indigo-50/40">
          <td class="px-3 py-2 font-semibold"><?= s($r['nombre']) ?></td>
          <td class="px-3 py-2"><?= go_badge(go_estados_lead(),$r['estado']) ?></td>
          <td class="px-3 py-2 text-right">…botones acción…</td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table></div>
    <?= go_pagination($total,$page,$lastPage,$offset,$perPage,$urlFn,'#go-leads-region','leads') ?>
  </div>
</div>
<?php
$region = ob_get_clean();
if ($partial) { echo $region; return; }   // ← búsqueda en vivo: solo la región
?>
<div data-module-root="crm_gestion_obras" x-data>
  <?= go_flash_toast($flash) ?><?= go_saved_toast() ?>
  <?= go_page_header('user-plus','Leads y captación','Capta y cualifica oportunidades',
        go_btn('router.php?view=obras_lead_detalle&nuevo=1','plus','Nuevo lead')
        . go_export_menu('router.php?view=obras_leads&action=lead_export')) ?>
  <!-- Form de filtros FUERA de la región: dispara el partial sin perder foco -->
  <form hx-get="router.php?view=obras_leads" hx-target="#go-leads-region" hx-swap="outerHTML"
        hx-trigger="submit, change, input changed delay:350ms from:find input[name=q]"
        class="flex flex-wrap items-center gap-2 mb-3">
    <input type="hidden" name="partial" value="table">
    <input name="q" value="<?= s($q) ?>" placeholder="Buscar…" class="px-3 py-1.5 rounded-lg border border-slate-300 text-[13px]">
    <select name="est" class="px-2 py-1.5 rounded-lg border border-slate-300 text-[13px]">
      <option value="">Todos los estados</option>
      <?php foreach (go_estados_lead() as $k=>$v): ?><option value="<?= $k ?>" <?= $est===$k?'selected':'' ?>><?= s($v['label']) ?></option><?php endforeach; ?>
    </select>
  </form>
  <?= $region ?>
</div>
<?= go_shared_js() ?>
```

## Esqueleto de ACCIÓN (mutación con retorno flash / HX-Redirect / JSON)
Las acciones NO hacen require de db.php (el router ya lo cargó; `$pdo` es global).

```php
<?php
/** Docblock. */
require_once __DIR__ . '/../includes/engine.php'; // arrastra helpers.php; usa ui/export si aplica

$id   = (int)($_POST['id'] ?? 0);
$nombre = trim((string)($_POST['nombre'] ?? ''));
$errors = [];
if ($nombre === '') $errors['nombre'] = 'El nombre es obligatorio.';
// Regla del CRM: al menos un contacto
if (trim((string)($_POST['telefono'] ?? '')) === '' && trim((string)($_POST['email'] ?? '')) === '')
    $errors['email'] = 'Indica teléfono o email.';
if ($errors) return ['errors' => $errors, 'old' => $_POST];  // la vista repinta inline

try {
    if ($id > 0) {
        $pdo->prepare("UPDATE go_leads SET nombre=?, telefono=?, email=?, updated_at=datetime('now') WHERE id=?")
            ->execute([$nombre, $_POST['telefono']??null, $_POST['email']??null, $id]);
        go_audit('crm','go_leads',$id,'editar');
    } else {
        $pdo->prepare("INSERT INTO go_leads (nombre,telefono,email) VALUES (?,?,?)")
            ->execute([$nombre, $_POST['telefono']??null, $_POST['email']??null]);
        $id = (int)$pdo->lastInsertId();
        // clasificación IA al crear
        $sc = go_lead_score($pdo, go_fetch('go_leads',$id));
        $pdo->prepare("UPDATE go_leads SET score=?, clasificacion=?, prob_cierre=? WHERE id=?")
            ->execute([$sc['score'],$sc['clasificacion'],$sc['prob'],$id]);
        go_audit('crm','go_leads',$id,'crear');
    }
} catch (Throwable $e) { return ['ok'=>false,'msg'=>'Error: '.$e->getMessage(),'type'=>'error']; }

// Éxito en form de página completa → redirige por HTMX y sal (no array):
header('HX-Redirect: router.php?view=obras_leads&saved=1');
return;   // el router NO emite nada porque no es array
// — Alternativa para acciones "inline" que refrescan la MISMA vista: devuelve
//   ['ok'=>true,'msg'=>'Guardado','type'=>'success'] y el router re-renderiza la vista
//   con el flash (si viene por HX-Request). Con fetch JSON (Accept: application/json)
//   el mismo array se emite como JSON.
```

## Acción de EXPORT (emite fichero, NO devuelve array)
```php
<?php
require_once __DIR__ . '/../includes/export.php';
[$desde,$hasta,$periodo] = go_export_period($_GET);
$fmt = (string)($_POST['format'] ?? $_GET['format'] ?? 'csv');
$st = $pdo->prepare("SELECT * FROM go_leads WHERE date(created_at) BETWEEN ? AND ? ORDER BY id DESC");
$st->execute([$desde,$hasta]);
$rows = array_map(fn($r)=>[$r['nombre'],$r['email'],go_estados_lead()[$r['estado']]['label']??$r['estado'],go_date_es($r['created_at'])], $st->fetchAll());
go_export_emit($fmt, 'leads_'.$periodo, ['Nombre','Email','Estado','Alta'], $rows, ['titulo'=>'Leads · '.$periodo]);
return; // go_export_emit ya hizo exit; este return es defensivo
```

## KANBAN drag&drop (pipeline) — patrón docuinmo
- Cada card `draggable="true"` con `data-id`; columnas `data-etapa`.
- `drop` → `fetch('router.php?view=obras_pipeline&action=opp_move', {method:'POST', body})`
  SIN cabecera HX-Request (así el router responde JSON). Si `!json.ok`, revertir con alert.
- La acción opp_move valida la etapa destino contra go_etapas_pipeline y actualiza etapa+etapa_desde;
  devuelve `['ok'=>true]` (el router lo emite como JSON porque no hay HX-Request).

## TABS de detalle (proyecto_detalle, cliente_detalle) — patrón docuinmo
- `$tab = $_GET['tab'] ?? 'resumen';` con go_tabs([...], $tab, '#main-content').
- TODAS las forms de una pestaña incluyen `&tab=<tab>` en la URL de acción para no rebotar al inicio.
- Sub-secciones que refrescan solo su panel: target un `#go-<x>-<tab>` con hx-swap innerHTML.

## Charts (Apache ECharts) — el shell del router auto-monta
```php
$cfg = ['chart'=>['type'=>'bar','height'=>240],'series'=>[...],'xaxis'=>['categories'=>[...]]];
echo '<div data-crm-chart="echarts" data-chart-config="'.s(json_encode($cfg)).'" style="min-height:240px"></div>';
```

## Reglas que NO se negocian
- Sin `<?php` de cierre innecesario que emita whitespace antes de headers en acciones.
- `data-module-root="crm_gestion_obras"` en el root de cada vista de página completa.
- IDs/guards JS prefijados `go`/`__goXInit`; delegación de eventos en `document`.
- Nada inventado: cada partida de presupuesto muestra su `fuente_precio` con go_badge(go_fuentes_precio(),...).
- `php -l` limpio en cada fichero. Prueba en harness CLI (NO borres _mascotas_preview.db; ya está sembrada).
