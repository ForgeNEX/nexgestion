# CORECONS · PATTERNS — esqueletos copia-pega para vistas y acciones
Léelo junto a BUILD_SPEC.md. Usa SIEMPRE las funciones `hue_*` de includes/ (NO
inventes helpers ni copies funciones `cs_*` de correduría: la API difiere).

## Inventario de funciones disponibles (require en cada vista)
`require_once __DIR__ . '/../includes/ui.php';` (arrastra helpers.php) y, si tocas
presupuestos/obras/costes, `require_once __DIR__ . '/../includes/engine.php';`.
Para exportar: `require_once __DIR__ . '/../includes/export.php';`.

- Catálogos (devuelven `[clave => ['label','color','icon']]`): hue_tipos_obra, hue_canales_lead,
  hue_clasificaciones_lead, hue_estados_lead, hue_etapas_pipeline, hue_estados_oportunidad,
  hue_estados_preventa, hue_formas_pago, hue_estados_presupuesto, hue_origenes_presupuesto,
  hue_unidades, hue_fuentes_precio, hue_fuentes_banco, hue_estados_obra, hue_prioridades,
  hue_estados_tarea, hue_estados_subcontrata, hue_tipos_documento, hue_ambitos_incidencia,
  hue_tipos_incidencia, hue_estados_incidencia, hue_estados_certificacion, hue_direcciones_factura,
  hue_estados_factura, hue_condiciones_pago, hue_tipos_tesoreria, hue_estados_tesoreria,
  hue_tipos_aval, hue_estados_aval, hue_categorias_coste, hue_origenes_coste, hue_estados_trabajador,
  hue_tipos_fichaje, hue_estados_parte, hue_tipos_ausencia, hue_estados_prl, hue_estados_proveedor,
  hue_categorias_material, hue_estados_pedido, hue_tipos_garantia, hue_estados_garantia,
  hue_tipos_riesgo, hue_niveles_riesgo, hue_estados_riesgo, hue_demandas_mercado,
  hue_sentimientos_cat, hue_temas_sentimiento, hue_widgets_disponibles, hue_crm_modules.
  Etiqueta de tipo de obra: hue_type_label($t) / hue_type_icon($t).
- Formato: hue_money($v), hue_pct($v,$dec=2), hue_date_es($iso), hue_datetime_es($iso),
  hue_days_until($iso), hue_ago($iso), hue_dec($raw)  (parsea '1.500,25' y '1500.25').
- BD: hue_setting_get/set, hue_notify, hue_audit, hue_next_number($pdo,'PRE'|'OBR'|'CERT'|'FAC'|'OC'|'INC'),
  hue_fetch($tabla,$id), hue_client_name($id), hue_clients_options(), hue_users_options(),
  hue_obra_label($id), hue_obras_options($soloActivas=true), hue_current_user_id(), hue_current_user_name().
- Listado: hue_sort($defCol,$defDir) → [$col,$dir] (lee s/d); hue_per_page() (lee pp);
  hue_paginate($total,$perPage) → [$page,$lastPage,$offset]; hue_qs($overrides) (null = quitar clave).
- UI (devuelven HTML): hue_page_header, hue_kpis, hue_tabs, hue_chips, hue_th, hue_th_plain,
  hue_pagination, hue_badge($catalogo,$clave), hue_type_chip, hue_countdown_chip, hue_avatar,
  hue_btn, hue_empty($colspan,$msg,$icon), hue_integration_panel, hue_field_error($errors,$k),
  hue_input_cls($errors,$k), hue_label($txt,$req), hue_flash_toast($flash), hue_saved_toast(),
  hue_shared_js().  JS global expone hueToast(msg,type), hueConfirm(msg,cb).

`hue_kpis()` compone cada tarjeta con el partial oficial `CoreKpiCard`. Las vistas
deben pasar `label`, `value`, `sub` (como hint) y, cuando aplique, `url`; la URL
queda tanto en `href` como en `hx-get`, con el target/swap indicado por el helper.
Por compatibilidad aún acepta `color` e `icon`, pero los ignora: el valor es
neutral y las métricas sólo llevan acento cuando el dominio tiene una señal
semántica explícita. Los valores son texto, no HTML.

`hueConfirm(msg, cb, opts)` conserva el callback y las opciones `title`, `okLabel`
y `danger`; sólo admite `<strong>` como énfasis de presentación en `msg`. Los
demás fragmentos se muestran como texto y el diálogo se crea con CorePines Modal.
- Export: hue_export_menu($actionUrl,$extra=[],$label), hue_export_emit($fmt,$nombre,$cab,$filas,$meta),
  hue_export_period($_GET) → [$desde,$hasta,$etiqueta], hue_pdf_shell($titulo,$html,$meta).
- Motor: hue_precio_material, hue_coste_hora, hue_consolidar_partida, hue_calc_totales,
  hue_recalc_presupuesto, hue_consolidar_presupuesto, hue_presupuesto_aceptar, hue_coste_add,
  hue_coste_real_obra, hue_desviacion_obra, hue_obra_progreso, hue_lead_score, hue_resumen_ia_presupuesto.

## Esqueleto de VISTA de listado (búsqueda en vivo + orden + tabs + chips + paginación + export)
Región `#hue-<x>-region` re-renderizada por outerHTML; el form de filtros vive FUERA.

```php
<?php
/** Docblock: qué hace esta vista. */
require_once __DIR__ . '/../includes/ui.php';
require_once __DIR__ . '/../includes/export.php';
hue_require('ver');
$flash   = $module_action_result ?? null;
$partial = ($_GET['partial'] ?? '') === 'table';

// urlFn ESTÁNDAR (over + remove): remove = claves a null
$urlFn = fn(array $over = [], array $remove = []) => hue_qs(array_merge($over + ['partial' => 'table'], array_fill_keys($remove, null)));

// Filtros → WHERE + params + chips
$where = '1=1'; $params = []; $chips = [];
$q = trim((string)($_GET['q'] ?? ''));
if ($q !== '') { $where .= ' AND (l.nombre LIKE ? OR l.email LIKE ?)'; $params[] = "%$q%"; $params[] = "%$q%"; $chips[] = ['k'=>'q','label'=>'“'.$q.'”']; }
$est = (string)($_GET['est'] ?? '');
if (isset(hue_estados_lead()[$est])) { $where .= ' AND l.estado = ?'; $params[]=$est; $chips[]=['k'=>'est','label'=>'Estado: '.hue_estados_lead()[$est]['label']]; }

// Orden + paginación
[$sortCol,$sortDir] = hue_sort('created_at','desc');
$sortMap = ['nombre'=>'l.nombre','fecha'=>'l.created_at','estado'=>'l.estado'];
$orderBy = ($sortMap[$sortCol] ?? 'l.created_at').' '.$sortDir;
$perPage = hue_per_page();
$total = (int)(function() use ($pdo,$where,$params){ $s=$pdo->prepare("SELECT COUNT(*) FROM hue_leads l WHERE $where"); $s->execute($params); return $s->fetchColumn(); })();
[$page,$lastPage,$offset] = hue_paginate($total,$perPage);
$st = $pdo->prepare("SELECT l.* FROM hue_leads l WHERE $where ORDER BY $orderBy, l.id DESC LIMIT $perPage OFFSET $offset");
$st->execute($params); $rows = $st->fetchAll();

// KPIs
$kNuevos = (int)$pdo->query("SELECT COUNT(*) FROM hue_leads WHERE estado='nuevo'")->fetchColumn();

ob_start(); ?>
<div id="hue-leads-region" data-url="<?= s($urlFn()) ?>">
  <?= hue_kpis([
    ['label'=>'Nuevos','value'=>$kNuevos,'url'=>$urlFn(['est'=>'nuevo','p'=>1],['q'])],
  ], '#hue-leads-region','outerHTML') ?>
  <?= hue_chips($chips,$urlFn,'#hue-leads-region', 'router.php?view=hue_leads') ?>
  <div class="bg-surface rounded-xl border border-slate-200 overflow-hidden">
    <div class="overflow-x-auto"><table class="w-full text-[13px]">
      <thead class="bg-slate-50 border-b border-slate-200"><tr>
        <?= hue_th('nombre','Nombre',$sortCol,$sortDir,$urlFn,'#hue-leads-region') ?>
        <?= hue_th('estado','Estado',$sortCol,$sortDir,$urlFn,'#hue-leads-region') ?>
        <?= hue_th_plain('Acciones','right') ?>
      </tr></thead>
      <tbody>
        <?php if (!$rows) echo hue_empty(3, 'No hay leads que coincidan.'); ?>
        <?php foreach ($rows as $r): ?>
        <tr class="border-b border-slate-100 hover:bg-indigo-50/40">
          <td class="px-3 py-2 font-semibold"><?= s($r['nombre']) ?></td>
          <td class="px-3 py-2"><?= hue_badge(hue_estados_lead(),$r['estado']) ?></td>
          <td class="px-3 py-2 text-right">…botones acción…</td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table></div>
    <?= hue_pagination($total,$page,$lastPage,$offset,$perPage,$urlFn,'#hue-leads-region','leads') ?>
  </div>
</div>
<?php
$region = ob_get_clean();
if ($partial) { echo $region; return; }   // ← búsqueda en vivo: solo la región
?>
<div data-module-root="huerta_erp" x-data>
  <?= hue_flash_toast($flash) ?><?= hue_saved_toast() ?>
  <?= hue_page_header('user-plus','Leads y captación','Capta y cualifica oportunidades',
        hue_btn('router.php?view=hue_lead_detalle&nuevo=1','plus','Nuevo lead')
        . hue_export_menu('router.php?view=hue_leads&action=lead_export')) ?>
  <!-- Form de filtros FUERA de la región: dispara el partial sin perder foco -->
  <form hx-get="router.php?view=hue_leads" hx-target="#hue-leads-region" hx-swap="outerHTML"
        hx-trigger="submit, change, input changed delay:350ms from:find input[name=q]"
        class="flex flex-wrap items-center gap-2 mb-3">
    <input type="hidden" name="partial" value="table">
    <input name="q" value="<?= s($q) ?>" placeholder="Buscar…" class="px-3 py-1.5 rounded-lg border border-slate-300 text-[13px]">
    <select name="est" class="px-2 py-1.5 rounded-lg border border-slate-300 text-[13px]">
      <option value="">Todos los estados</option>
      <?php foreach (hue_estados_lead() as $k=>$v): ?><option value="<?= $k ?>" <?= $est===$k?'selected':'' ?>><?= s($v['label']) ?></option><?php endforeach; ?>
    </select>
  </form>
  <?= $region ?>
</div>
<?= hue_shared_js() ?>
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
        $pdo->prepare("UPDATE hue_leads SET nombre=?, telefono=?, email=?, updated_at=datetime('now') WHERE id=?")
            ->execute([$nombre, $_POST['telefono']??null, $_POST['email']??null, $id]);
        hue_audit('crm','hue_leads',$id,'editar');
    } else {
        $pdo->prepare("INSERT INTO hue_leads (nombre,telefono,email) VALUES (?,?,?)")
            ->execute([$nombre, $_POST['telefono']??null, $_POST['email']??null]);
        $id = (int)$pdo->lastInsertId();
        // clasificación IA al crear
        $sc = hue_lead_score($pdo, hue_fetch('hue_leads',$id));
        $pdo->prepare("UPDATE hue_leads SET score=?, clasificacion=?, prob_cierre=? WHERE id=?")
            ->execute([$sc['score'],$sc['clasificacion'],$sc['prob'],$id]);
        hue_audit('crm','hue_leads',$id,'crear');
    }
} catch (Throwable $e) { return ['ok'=>false,'msg'=>'Error: '.$e->getMessage(),'type'=>'error']; }

// Éxito en form de página completa → redirige por HTMX y sal (no array):
header('HX-Redirect: router.php?view=hue_leads&saved=1');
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
[$desde,$hasta,$periodo] = hue_export_period($_GET);
$fmt = (string)($_POST['format'] ?? $_GET['format'] ?? 'csv');
$st = $pdo->prepare("SELECT * FROM hue_leads WHERE date(created_at) BETWEEN ? AND ? ORDER BY id DESC");
$st->execute([$desde,$hasta]);
$rows = array_map(fn($r)=>[$r['nombre'],$r['email'],hue_estados_lead()[$r['estado']]['label']??$r['estado'],hue_date_es($r['created_at'])], $st->fetchAll());
hue_export_emit($fmt, 'leads_'.$periodo, ['Nombre','Email','Estado','Alta'], $rows, ['titulo'=>'Leads · '.$periodo]);
return; // hue_export_emit ya hizo exit; este return es defensivo
```

## KANBAN drag&drop (pipeline) — patrón docuinmo
- Cada card `draggable="true"` con `data-id`; columnas `data-etapa`.
- `drop` → `fetch('router.php?view=hue_pipeline&action=opp_move', {method:'POST', body})`
  SIN cabecera HX-Request (así el router responde JSON). Si `!json.ok`, revertir con alert.
- La acción opp_move valida la etapa destino contra hue_etapas_pipeline y actualiza etapa+etapa_desde;
  devuelve `['ok'=>true]` (el router lo emite como JSON porque no hay HX-Request).

## TABS de detalle (proyecto_detalle, cliente_detalle) — patrón docuinmo
- `$tab = $_GET['tab'] ?? 'resumen';` con hue_tabs([...], $tab, '#main-content').
- TODAS las forms de una pestaña incluyen `&tab=<tab>` en la URL de acción para no rebotar al inicio.
- Sub-secciones que refrescan solo su panel: target un `#hue-<x>-<tab>` con hx-swap innerHTML.

## Charts (Apache ECharts) — el shell del router auto-monta
```php
$cfg = ['chart'=>['type'=>'bar','height'=>240],'series'=>[...],'xaxis'=>['categories'=>[...]]];
echo '<div data-crm-chart="echarts" data-chart-config="'.s(json_encode($cfg)).'" style="min-height:240px"></div>';
```

## Reglas que NO se negocian
- Sin `<?php` de cierre innecesario que emita whitespace antes de headers en acciones.
- `data-module-root="huerta_erp"` en el root de cada vista de página completa.
- IDs/guards JS prefijados `go`/`__goXInit`; delegación de eventos en `document`.
- Nada inventado: cada partida de presupuesto muestra su `fuente_precio` con hue_badge(hue_fuentes_precio(),...).
- `php -l` limpio en cada fichero. Prueba en harness CLI (NO borres _mascotas_preview.db; ya está sembrada).
