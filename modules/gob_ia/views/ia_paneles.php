<?php
/**
 * NEX Obras · gob_ia · IA y Analítica (gobi_ia_paneles) — módulo único que consolida
 * en pestañas lo que antes eran 4 vistas de menú separadas (fragmentación
 * detectada y corregida): Paneles dinámicos (KPIs), Predicción de riesgos,
 * Datos de mercado y Análisis de sentimiento. El asistente de chat interno
 * se retiró: la IA conversacional ya la provee el ecosistema.
 *
 * ?tab=kpis|riesgos|mercado|sentimiento selecciona la pestaña (kpis por
 * defecto). Cada pestaña conserva su propio partial de refresco AJAX con
 * nombre único (widgets / riesgos_table / mercado_table / sent_table) para
 * no colisionar entre sí.
 */

require_once __DIR__ . '/../lib.php';
gob_require('ver');

$flash = $module_action_result ?? null;
$tab   = (string)($_GET['tab'] ?? 'kpis');
if (!in_array($tab, ['kpis', 'riesgos', 'mercado', 'sentimiento'], true)) $tab = 'kpis';

// ── Fragmento independiente: comparador de zonas de mercado (no lleva chrome) ─
if (($_GET['partial'] ?? '') === 'mercado_comparar') {
    $demandas = gobi_demandas_mercado();
    $ids = array_values(array_filter(array_map('intval', explode(',', (string)($_GET['ids'] ?? '')))));
    $ids = array_slice($ids, 0, 4);
    if (count($ids) < 2) {
        echo '<div class="px-4 py-6 text-center text-secondary text-[12.5px]"><i data-lucide="git-compare" class="w-5 h-5 mx-auto mb-1.5 text-slate-300"></i>Marca entre 2 y 4 zonas de la tabla para compararlas.</div>';
        return;
    }
    $ph = implode(',', array_fill(0, count($ids), '?'));
    $st = $pdo->prepare("SELECT * FROM gob_mercado WHERE id IN ($ph) ORDER BY precio_m2 DESC");
    $st->execute($ids);
    $zonas = $st->fetchAll(PDO::FETCH_ASSOC);
    if (count($zonas) < 2) { echo '<div class="px-4 py-6 text-center text-secondary text-[12.5px]">Zonas no encontradas.</div>'; return; }

    $cats = []; $precios = [];
    foreach ($zonas as $z) { $cats[] = $z['zona'] . ' (' . $z['region'] . ')'; $precios[] = (float)$z['precio_m2']; }
    $cfg = [
        'chart'       => ['type' => 'bar', 'height' => 230, 'toolbar' => ['show' => false]],
        'series'      => [['name' => '€/m²', 'data' => $precios]],
        'xaxis'       => ['categories' => $cats, 'labels' => ['style' => ['fontSize' => '10.5px']]],
        'colors'      => ['#6366f1'],
        'dataLabels'  => ['enabled' => true],
        'plotOptions' => ['bar' => ['borderRadius' => 5, 'columnWidth' => '40%']],
        'grid'        => ['strokeDashArray' => 3],
    ];
    ?>
    <div class="p-4">
      <div class="grid grid-cols-1 lg:grid-cols-2 gap-4 items-start">
        <div class="overflow-x-auto"><table class="w-full text-[12.5px]">
          <thead class="border-b border-slate-200 text-slate-400"><tr>
            <th class="px-2 py-1.5 text-left font-semibold">Métrica</th>
            <?php foreach ($zonas as $z): ?><th class="px-2 py-1.5 text-right font-semibold"><?= s($z['zona']) ?><p class="text-[10px] font-normal"><?= s($z['region']) ?></p></th><?php endforeach; ?>
          </tr></thead>
          <tbody>
            <tr class="border-b border-slate-100"><td class="px-2 py-2 font-semibold">Precio €/m²</td>
              <?php foreach ($zonas as $z): ?><td class="px-2 py-2 text-right font-bold text-indigo-700"><?= gob_money($z['precio_m2'], ' €/m²') ?></td><?php endforeach; ?></tr>
            <tr class="border-b border-slate-100"><td class="px-2 py-2 font-semibold">Tendencia anual</td>
              <?php foreach ($zonas as $z): $t = (float)$z['tendencia_pct']; ?>
              <td class="px-2 py-2 text-right font-semibold <?= $t >= 0 ? 'text-emerald-600' : 'text-red-600' ?>"><?= ($t >= 0 ? '▲ +' : '▼ ') . number_format($t, 1, ',', '.') ?>%</td>
              <?php endforeach; ?></tr>
            <tr class="border-b border-slate-100"><td class="px-2 py-2 font-semibold">Demanda</td>
              <?php foreach ($zonas as $z): ?><td class="px-2 py-2 text-right"><?= gob_badge($demandas, $z['demanda']) ?></td><?php endforeach; ?></tr>
            <tr><td class="px-2 py-2 font-semibold">Dato a fecha</td>
              <?php foreach ($zonas as $z): ?><td class="px-2 py-2 text-right text-secondary"><?= s(gob_date_es($z['fecha'])) ?></td><?php endforeach; ?></tr>
          </tbody>
        </table></div>
        <div data-crm-chart="echarts" data-chart-config="<?= s(json_encode($cfg)) ?>" style="min-height:230px"></div>
      </div>
    </div>
    <?php
    return;
}

$partial = (string)($_GET['partial'] ?? '');

// ── Cabecera + navegación de pestañas (comunes a todas) ──────────────────────
$tabsNav = '<div id="gobi-guide-tabs">' . gob_tabs([
    'kpis'        => ['label' => 'Paneles', 'icon' => 'layout-dashboard', 'url' => gob_qs(['tab' => 'kpis', 'partial' => null])],
    'riesgos'     => ['label' => 'Riesgos', 'icon' => 'siren', 'url' => gob_qs(['tab' => 'riesgos', 'partial' => null])],
    'mercado'     => ['label' => 'Mercado', 'icon' => 'map', 'url' => gob_qs(['tab' => 'mercado', 'partial' => null])],
    'sentimiento' => ['label' => 'Sentimiento', 'icon' => 'smile', 'url' => gob_qs(['tab' => 'sentimiento', 'partial' => null])],
], $tab) . '</div>';

$headerMap = [
    'kpis'        => ['layout-dashboard', 'IA · Paneles dinámicos', 'Panel personalizable con KPIs y mini-charts agregados en vivo de todos los dominios'],
    'riesgos'     => ['siren', 'IA · Predicción de riesgos', 'Reglas sobre datos reales: tareas vencidas, desviación de coste e incidencias repetidas'],
    'mercado'     => ['map', 'IA · Datos de mercado', 'Precio €/m², tendencia y demanda por zona para posicionar ofertas y presupuestos'],
    'sentimiento' => ['smile', 'IA · Análisis de sentimiento', 'Clasificación por léxico es-ES de encuestas, emails e interacciones · solo lectura'],
];
[$hIcon, $hTitle, $hSub] = $headerMap[$tab];

// ════════════════════════════════════════════════════════════════════════════
// TAB: KPIS (Paneles dinámicos)
// ════════════════════════════════════════════════════════════════════════════
if ($tab === 'kpis') {
    $catalogo = gobi_widgets_disponibles();
    $userId   = gob_current_user_id();

    $st = $pdo->prepare('SELECT * FROM gob_paneles WHERE user_id = ? ORDER BY id LIMIT 1');
    $st->execute([$userId]);
    $panel = $st->fetch(PDO::FETCH_ASSOC) ?: null;

    $defecto = ['ventas_mes', 'pipeline_valor', 'avance_obras', 'costes_obra'];
    $widgets = $panel ? (json_decode((string)$panel['widgets_json'], true) ?: $defecto) : $defecto;
    $widgets = array_values(array_filter($widgets, fn($w) => isset($catalogo[$w])));
    if (!$widgets) $widgets = $defecto;
    $disponibles = array_diff_key($catalogo, array_flip($widgets));

    if (!function_exists('gob_ia_widget_data')) {
        /**
         * Calcula el dato agregado de un widget del panel IA.
         * @return array{value:string,sub:string,color:string,chart:?array}
         */
        function gob_ia_widget_data(PDO $pdo, string $key): array
        {
            $mes = date('Y-m');
            switch ($key) {
                case 'ventas_mes': {
                    $r = $pdo->query("SELECT COALESCE(SUM(pec),0) t, COUNT(*) n FROM gob_presupuestos
                                       WHERE estado='aceptado' AND " . gob_sql_month_expr($pdo, 'updated_at') . " = '$mes'")->fetch(PDO::FETCH_ASSOC);
                    return ['value' => gob_money($r['t']), 'sub' => (int)$r['n'] . ' presupuesto(s) aceptados en ' . date('m/Y'), 'color' => 'emerald', 'chart' => null];
                }
                case 'pipeline_valor': {
                    $r = $pdo->query("SELECT COALESCE(SUM(importe_estimado),0) t, COUNT(*) n FROM gob_oportunidades WHERE estado='abierta'")->fetch(PDO::FETCH_ASSOC);
                    return ['value' => gob_money($r['t']), 'sub' => (int)$r['n'] . ' oportunidad(es) abiertas', 'color' => 'indigo', 'chart' => null];
                }
                case 'costes_obra': {
                    $obras = $pdo->query("SELECT id, numero, nombre FROM gob_obras WHERE estado IN ('planificacion','ejecucion','parada') ORDER BY id")->fetchAll(PDO::FETCH_ASSOC);
                    $cats = []; $data = []; $total = 0.0;
                    foreach ($obras as $o) {
                        $c = gobo_coste_real_obra($pdo, (int)$o['id']);
                        $cats[] = $o['numero'];
                        $data[] = round($c['total'], 2);
                        $total += $c['total'];
                    }
                    $chart = $cats ? [
                        'chart'       => ['type' => 'bar', 'height' => 170, 'toolbar' => ['show' => false], 'sparkline' => ['enabled' => false]],
                        'series'      => [['name' => 'Coste real €', 'data' => $data]],
                        'xaxis'       => ['categories' => $cats, 'labels' => ['style' => ['fontSize' => '10px']]],
                        'colors'      => ['#6366f1'],
                        'dataLabels'  => ['enabled' => false],
                        'plotOptions' => ['bar' => ['borderRadius' => 4, 'columnWidth' => '45%']],
                        'grid'        => ['strokeDashArray' => 3],
                    ] : null;
                    return ['value' => gob_money($total), 'sub' => 'coste real acumulado de ' . count($obras) . ' obra(s) activas', 'color' => 'violet', 'chart' => $chart];
                }
                case 'avance_obras': {
                    $r = $pdo->query("SELECT COALESCE(AVG(progreso_pct),0) a, COUNT(*) n FROM gob_obras WHERE estado IN ('planificacion','ejecucion','parada')")->fetch(PDO::FETCH_ASSOC);
                    return ['value' => gob_pct($r['a'], 1), 'sub' => 'progreso medio de ' . (int)$r['n'] . ' obra(s) activas', 'color' => 'sky', 'chart' => null, 'bar' => min(100, (float)$r['a'])];
                }
                case 'satisfaccion': {
                    $r = $pdo->query("SELECT COUNT(*) t, SUM(CASE WHEN sentimiento='positivo' THEN 1 ELSE 0 END) p,
                                              SUM(CASE WHEN sentimiento='negativo' THEN 1 ELSE 0 END) n FROM gob_sentimientos")->fetch(PDO::FETCH_ASSOC);
                    $t = (int)$r['t'];
                    $pct = $t > 0 ? round((int)$r['p'] / $t * 100, 1) : 0.0;
                    return ['value' => gob_pct($pct, 1), 'sub' => (int)$r['p'] . ' positivas · ' . (int)$r['n'] . ' negativas de ' . $t . ' opiniones', 'color' => $pct >= 60 ? 'emerald' : 'amber', 'chart' => null, 'bar' => $pct];
                }
                case 'presupuestos_ratio': {
                    $r = $pdo->query("SELECT SUM(CASE WHEN estado='aceptado' THEN 1 ELSE 0 END) a,
                                              SUM(CASE WHEN estado IN ('enviado','aceptado','rechazado','caducado') THEN 1 ELSE 0 END) e FROM gob_presupuestos")->fetch(PDO::FETCH_ASSOC);
                    $e = (int)$r['e'];
                    $pct = $e > 0 ? round((int)$r['a'] / $e * 100, 1) : 0.0;
                    return ['value' => gob_pct($pct, 1), 'sub' => (int)$r['a'] . ' aceptados de ' . $e . ' enviados', 'color' => 'indigo', 'chart' => null, 'bar' => $pct];
                }
                case 'tesoreria_neto': {
                    $r = $pdo->query("SELECT COALESCE(SUM(CASE WHEN tipo='pago' THEN -importe ELSE importe END),0) t, COUNT(*) n
                                        FROM gob_tesoreria WHERE estado='previsto'
                                         AND date(fecha_prevista) BETWEEN " . gob_sql_today($pdo) . " AND " . gob_sql_date_add_days($pdo, 30) . "")->fetch(PDO::FETCH_ASSOC);
                    $t = (float)$r['t'];
                    return ['value' => gob_money($t), 'sub' => 'cobros − pagos previstos a 30 días (' . (int)$r['n'] . ' mov.)', 'color' => $t >= 0 ? 'emerald' : 'red', 'chart' => null];
                }
                case 'incidencias_abiertas': {
                    $r = $pdo->query("SELECT SUM(CASE WHEN estado='abierta' THEN 1 ELSE 0 END) a,
                                              SUM(CASE WHEN estado='en_curso' THEN 1 ELSE 0 END) c FROM gob_incidencias")->fetch(PDO::FETCH_ASSOC);
                    $n = (int)$r['a'] + (int)$r['c'];
                    return ['value' => (string)$n, 'sub' => (int)$r['a'] . ' abiertas · ' . (int)$r['c'] . ' en curso', 'color' => $n > 0 ? 'orange' : 'emerald', 'chart' => null];
                }
            }
            return ['value' => '—', 'sub' => 'Widget desconocido', 'color' => 'slate', 'chart' => null];
        }
    }

    $regionUrl = gob_qs(['tab' => 'kpis', 'partial' => 'widgets']);
    ob_start(); ?>
    <div id="gobi-guide-widgets"><div id="go-ia-widgets-region" data-url="<?= s($regionUrl) ?>"
         hx-get="<?= s($regionUrl) ?>" hx-trigger="every 60s" hx-target="this" hx-swap="outerHTML">
      <div class="flex items-center justify-between mb-2">
        <p class="text-[11px] text-secondary flex items-center gap-1.5">
          <i data-lucide="refresh-cw" class="w-3 h-3"></i>
          Datos en vivo · se actualizan automáticamente cada 60 segundos (última carga <?= date('H:i:s') ?>)
        </p>
        <p class="text-[11px] text-secondary"><?= count($widgets) ?> widget(s) activos</p>
      </div>
      <?php if (!$widgets): ?>
        <div class="bg-surface rounded-xl border border-dashed border-slate-300 p-10 text-center text-secondary text-sm">
          <i data-lucide="layout-dashboard" class="w-6 h-6 mx-auto mb-2 text-slate-300"></i>
          El panel está vacío. Añade widgets desde el selector superior.
        </div>
      <?php endif; ?>
      <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-3">
        <?php foreach ($widgets as $i => $w):
            $meta = $catalogo[$w];
            $d = gob_ia_widget_data($pdo, $w);
            $color = gob_color_classes($d['color']); ?>
        <div class="bg-surface rounded-xl border border-slate-200 p-4 flex flex-col" data-widget="<?= s($w) ?>">
          <div class="flex items-start justify-between gap-2 mb-1">
            <p class="text-[12px] font-semibold text-primary flex items-center gap-1.5">
              <i data-lucide="<?= s($meta['icon']) ?>" class="w-3.5 h-3.5 <?= $color['text'] ?>"></i><?= s($meta['label']) ?>
            </p>
            <div class="flex items-center gap-0.5 shrink-0">
              <?php if ($i > 0): ?>
              <button type="button" onclick="goIaPanel.move('<?= s($w) ?>',-1)" title="Subir" class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>"><i data-lucide="chevron-up" class="w-3.5 h-3.5"></i></button>
              <?php endif; ?>
              <?php if ($i < count($widgets) - 1): ?>
              <button type="button" onclick="goIaPanel.move('<?= s($w) ?>',1)" title="Bajar" class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>"><i data-lucide="chevron-down" class="w-3.5 h-3.5"></i></button>
              <?php endif; ?>
              <button type="button" onclick="goIaPanel.quitar('<?= s($w) ?>','<?= s($meta['label']) ?>')" title="Quitar del panel" class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>"><i data-lucide="x" class="w-3.5 h-3.5"></i></button>
            </div>
          </div>
          <p class="text-2xl font-bold <?= $color['text'] ?>"><?= $d['value'] ?></p>
          <p class="text-[11px] text-secondary mt-0.5"><?= s($d['sub']) ?></p>
          <?php if (isset($d['bar'])): ?>
          <div class="mt-2 h-1.5 rounded-full bg-slate-100 overflow-hidden">
            <div class="h-full rounded-full <?= $color['dot'] ?>" style="width:<?= (float)$d['bar'] ?>%"></div>
          </div>
          <?php endif; ?>
          <?php if ($d['chart']): ?>
          <div class="mt-2 -mx-1" data-crm-chart="echarts" data-chart-config="<?= s(json_encode($d['chart'])) ?>" style="min-height:170px"></div>
          <?php endif; ?>
        </div>
        <?php endforeach; ?>
      </div>
    </div></div>
    <?php
    $region = ob_get_clean();
    if ($partial === 'widgets') { echo $region; return; }

    ob_start(); ?>
    <!-- Selector de widgets del catálogo + restablecer -->
    <div id="gobi-guide-addwidget" class="bg-surface rounded-xl border border-slate-200 p-3 mb-4 flex flex-wrap items-center gap-2">
      <p class="text-[11px] font-semibold uppercase tracking-wide text-slate-400 mr-1">Añadir widget</p>
      <?php if (!$disponibles): ?>
        <span class="text-[12px] text-secondary">Todos los widgets del catálogo están en tu panel.</span>
      <?php endif; ?>
      <?php foreach ($disponibles as $k => $v): ?>
      <button type="button" onclick="goIaPanel.anadir('<?= s($k) ?>')"
              class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg border border-slate-300 text-[12px] font-medium text-primary hover:bg-indigo-50 hover:border-indigo-300">
        <i data-lucide="plus" class="w-3 h-3 text-indigo-600"></i><i data-lucide="<?= s($v['icon']) ?>" class="w-3.5 h-3.5 text-slate-400"></i><?= s($v['label']) ?>
      </button>
      <?php endforeach; ?>
      <div class="ml-auto">
        <button type="button" onclick="goIaPanel.restablecer()"
                class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg border border-slate-300 text-[12px] font-medium text-slate-500 hover:bg-slate-50">
          <i data-lucide="rotate-ccw" class="w-3 h-3"></i>Restablecer panel
        </button>
      </div>
    </div>
    <?php
    $filtersHtml = ob_get_clean();
    $headerActions = '<span id="gobi-guide-export-kpis">' . gob_export_menu(gob_qs(['tab' => 'kpis', 'action' => 'gobi_ia_panel_export']), [], 'Exportar panel') . '</span>'
        . gobi_guide_button('kpis');
}

// ════════════════════════════════════════════════════════════════════════════
// TAB: RIESGOS (Predicción de riesgos)
// ════════════════════════════════════════════════════════════════════════════
if ($tab === 'riesgos') {
    $urlFn = fn(array $over = [], array $remove = []) => gob_qs(array_merge($over + ['tab' => 'riesgos', 'partial' => 'riesgos_table'], array_fill_keys($remove, null)));

    $tipos   = gobi_tipos_riesgo();
    $niveles = gobi_niveles_riesgo();
    $estados = gobi_estados_riesgo();

    $est = (string)($_GET['est'] ?? 'activo');
    if (!isset($estados[$est]) && $est !== 'todos') $est = 'activo';
    $where = '1=1'; $params = []; $chips = [];
    if ($est !== 'todos') { $where .= ' AND r.estado = ?'; $params[] = $est; }
    $tip = (string)($_GET['tip'] ?? '');
    if (isset($tipos[$tip])) {
        $where .= ' AND r.tipo = ?'; $params[] = $tip;
        $chips[] = ['k' => 'tip', 'label' => 'Tipo: ' . $tipos[$tip]['label']];
    }
    $obraF = (int)($_GET['obra'] ?? 0);
    if ($obraF > 0) {
        $where .= ' AND r.obra_id = ?'; $params[] = $obraF;
        $chips[] = ['k' => 'obra', 'label' => 'Obra: ' . gob_obra_label($obraF)];
    }

    [$sortCol, $sortDir] = gob_sort('prob', 'desc');
    $sortMap = ['obra' => 'o.numero', 'tipo' => 'r.tipo', 'nivel' => "CASE r.nivel WHEN 'alto' THEN 3 WHEN 'medio' THEN 2 ELSE 1 END", 'prob' => 'r.probabilidad', 'fecha' => 'r.created_at'];
    $orderBy = ($sortMap[$sortCol] ?? 'r.probabilidad') . ' ' . $sortDir;

    $st = $pdo->prepare("SELECT r.*, o.numero AS obra_numero, o.nombre AS obra_nombre FROM gob_riesgos r
                         LEFT JOIN gob_obras o ON o.id = r.obra_id WHERE $where ORDER BY $orderBy, r.id DESC");
    $st->execute($params);
    $rows = $st->fetchAll(PDO::FETCH_ASSOC);

    $kActivos = (int)$pdo->query("SELECT COUNT(*) FROM gob_riesgos WHERE estado='activo'")->fetchColumn();
    $kAltos   = (int)$pdo->query("SELECT COUNT(*) FROM gob_riesgos WHERE estado='activo' AND nivel='alto'")->fetchColumn();
    $kProb    = (float)$pdo->query("SELECT COALESCE(AVG(probabilidad),0) FROM gob_riesgos WHERE estado='activo'")->fetchColumn();
    $kGest    = (int)$pdo->query("SELECT COUNT(*) FROM gob_riesgos WHERE estado='gestionado'")->fetchColumn();

    $obrasActivas = $pdo->query("SELECT * FROM gob_obras WHERE estado IN ('planificacion','ejecucion','parada') ORDER BY id")->fetchAll(PDO::FETCH_ASSOC);
    $activosMap = [];
    foreach ($pdo->query("SELECT * FROM gob_riesgos WHERE estado='activo'")->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $activosMap[(int)$r['obra_id']][$r['tipo']] = $r;
    }
    $celda = ['bajo' => 'bg-emerald-100 text-emerald-800 border-emerald-200',
              'medio' => 'bg-amber-200 text-amber-900 border-amber-300',
              'alto' => 'bg-red-500 text-white border-red-600'];

    ob_start(); ?>
    <div id="go-ia-riesgos-region" data-url="<?= s($urlFn()) ?>">
      <div id="gobi-guide-kpis-riesgos"><?= gob_kpis([
          ['label' => 'Riesgos activos', 'value' => $kActivos, 'color' => 'orange', 'icon' => 'siren', 'url' => $urlFn(['est' => 'activo', 'tip' => null, 'obra' => null])],
          ['label' => 'Nivel alto', 'value' => $kAltos, 'color' => 'red', 'icon' => 'flame'],
          ['label' => 'Probabilidad media', 'value' => gob_pct($kProb, 1), 'color' => 'violet', 'icon' => 'percent', 'sub' => 'sobre los riesgos activos'],
          ['label' => 'Gestionados', 'value' => $kGest, 'color' => 'emerald', 'icon' => 'shield-check', 'url' => $urlFn(['est' => 'gestionado', 'tip' => null, 'obra' => null])],
      ], '#go-ia-riesgos-region', 'outerHTML') ?></div>

      <div id="gobi-guide-subtabs-riesgos"><?= gob_tabs([
          'activo'     => ['label' => 'Activos', 'icon' => 'siren', 'count' => $kActivos, 'url' => $urlFn(['est' => 'activo'])],
          'gestionado' => ['label' => 'Gestionados', 'icon' => 'shield-check', 'count' => $kGest, 'url' => $urlFn(['est' => 'gestionado'])],
          'todos'      => ['label' => 'Todos', 'icon' => 'list', 'url' => $urlFn(['est' => 'todos'])],
      ], $est, '#go-ia-riesgos-region', 'outerHTML') ?></div>

      <?= gob_chips($chips, $urlFn, '#go-ia-riesgos-region', gob_qs(['tab' => 'riesgos', 'partial' => null, 'est' => null, 'tip' => null, 'obra' => null])) ?>

      <div class="grid grid-cols-1 xl:grid-cols-3 gap-4 mb-4">
        <!-- Mapa de calor obras × tipos -->
        <div id="gobi-guide-heatmap" class="bg-surface rounded-xl border border-slate-200 p-4">
          <p class="text-[12.5px] font-semibold text-primary mb-2 flex items-center gap-1.5"><i data-lucide="grid-3x3" class="w-3.5 h-3.5 text-indigo-600"></i>Mapa de calor de riesgos activos</p>
          <div class="overflow-x-auto"><table class="w-full text-[11.5px]">
            <thead><tr>
              <th class="px-2 py-1.5 text-left text-slate-400 font-semibold">Obra</th>
              <?php foreach ($tipos as $tk => $tv): ?><th class="px-2 py-1.5 text-center text-slate-400 font-semibold"><?= s($tv['label']) ?></th><?php endforeach; ?>
            </tr></thead>
            <tbody>
              <?php if (!$obrasActivas): ?><tr><td colspan="4" class="px-2 py-4 text-center text-secondary">No hay obras activas.</td></tr><?php endif; ?>
              <?php foreach ($obrasActivas as $o): ?>
              <tr>
                <td class="px-2 py-1.5 font-semibold whitespace-nowrap" title="<?= s($o['nombre']) ?>"><?= s($o['numero']) ?></td>
                <?php foreach ($tipos as $tk => $tv): $rg = $activosMap[(int)$o['id']][$tk] ?? null; ?>
                <td class="px-1 py-1 text-center">
                  <?php if ($rg): ?>
                  <span class="inline-block w-full px-1.5 py-1 rounded-md border font-bold <?= $celda[$rg['nivel']] ?? $celda['medio'] ?>" title="<?= s($rg['descripcion']) ?>">
                    <?= s($niveles[$rg['nivel']]['label'] ?? $rg['nivel']) ?> · <?= number_format((float)$rg['probabilidad'], 0) ?>%
                  </span>
                  <?php else: ?>
                  <span class="<?= htmlspecialchars(ui_badge_classes('neutral', 'soft', 'sm'), ENT_QUOTES) ?> inline-block w-full">—</span>
                  <?php endif; ?>
                </td>
                <?php endforeach; ?>
              </tr>
              <?php endforeach; ?>
            </tbody>
          </table></div>
          <p class="text-[10.5px] text-secondary mt-2">Celdas coloreadas por nivel del riesgo activo (verde bajo · ámbar medio · rojo alto). El job diario recalcula automáticamente.</p>
        </div>

        <!-- Umbral de desviación por obra -->
        <div id="gobi-guide-umbral" class="bg-surface rounded-xl border border-slate-200 p-4 xl:col-span-2">
          <p class="text-[12.5px] font-semibold text-primary mb-2 flex items-center gap-1.5"><i data-lucide="sliders-horizontal" class="w-3.5 h-3.5 text-indigo-600"></i>Umbral de desviación por obra</p>
          <div class="overflow-x-auto"><table class="w-full text-[12px]">
            <thead class="border-b border-slate-200 text-slate-400"><tr>
              <th class="px-2 py-1.5 text-left font-semibold">Obra</th>
              <th class="px-2 py-1.5 text-right font-semibold">Baseline</th>
              <th class="px-2 py-1.5 text-right font-semibold">Coste real</th>
              <th class="px-2 py-1.5 text-right font-semibold">Desviación</th>
              <th class="px-2 py-1.5 text-center font-semibold">Umbral %</th>
            </tr></thead>
            <tbody>
              <?php foreach ($obrasActivas as $o): $d = gobo_desviacion_obra($pdo, $o);
                  $dCls = $d['sin_datos'] ? 'text-secondary' : ($d['estado'] === 'desviada' ? 'text-red-600' : ($d['estado'] === 'riesgo' ? 'text-amber-600' : 'text-emerald-600')); ?>
              <tr class="border-b border-slate-100">
                <td class="px-2 py-1.5 font-semibold whitespace-nowrap"><?= s($o['numero']) ?> <span class="text-secondary font-normal hidden md:inline">· <?= s(mb_substr($o['nombre'], 0, 34)) ?></span></td>
                <td class="px-2 py-1.5 text-right whitespace-nowrap"><?= gob_money($d['baseline']) ?></td>
                <td class="px-2 py-1.5 text-right whitespace-nowrap"><?= gob_money($d['real']) ?></td>
                <td class="px-2 py-1.5 text-right whitespace-nowrap font-semibold <?= $dCls ?>"><?= $d['baseline'] <= 0 ? 'sin baseline' : ($d['sin_datos'] ? 'sin datos' : (($d['pct'] > 0 ? '+' : '') . gob_pct($d['pct'], 1))) ?></td>
                <td class="px-2 py-1.5 text-center whitespace-nowrap">
                  <input type="text" value="<?= s(number_format((float)$o['umbral_desviacion_pct'], 1, ',', '')) ?>" id="go-umbral-<?= (int)$o['id'] ?>"
                         class="w-16 px-2 py-1 rounded-lg border border-slate-300 text-[12px] text-right">
                  <button type="button" onclick="goIaRisk.umbral(<?= (int)$o['id'] ?>,'<?= s($o['numero']) ?>')" title="Guardar umbral"
                          class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?> align-middle"><i data-lucide="save" class="w-3.5 h-3.5"></i></button>
                </td>
              </tr>
              <?php endforeach; ?>
              <?php if (!$obrasActivas): ?><tr><td colspan="5" class="px-2 py-4 text-center text-secondary">No hay obras activas.</td></tr><?php endif; ?>
            </tbody>
          </table></div>
          <p class="text-[10.5px] text-secondary mt-2">El umbral (%) define cuándo la desviación de coste dispara el riesgo de sobrecoste (medio a partir de la mitad del umbral, alto al superarlo).</p>
        </div>
      </div>

      <!-- Tabla de riesgos -->
      <div id="gobi-guide-tabla-riesgos" class="bg-surface rounded-xl border border-slate-200 overflow-hidden">
        <div class="overflow-x-auto"><table class="w-full text-[13px]">
          <thead class="bg-slate-50 border-b border-slate-200"><tr>
            <?= gob_th('obra', 'Obra', $sortCol, $sortDir, $urlFn, '#go-ia-riesgos-region') ?>
            <?= gob_th('tipo', 'Tipo', $sortCol, $sortDir, $urlFn, '#go-ia-riesgos-region') ?>
            <?= gob_th('nivel', 'Nivel', $sortCol, $sortDir, $urlFn, '#go-ia-riesgos-region') ?>
            <?= gob_th('prob', 'Probabilidad', $sortCol, $sortDir, $urlFn, '#go-ia-riesgos-region') ?>
            <?= gob_th_plain('Descripción') ?>
            <?= gob_th_plain('Recomendación') ?>
            <?= gob_th('fecha', 'Detectado', $sortCol, $sortDir, $urlFn, '#go-ia-riesgos-region') ?>
            <?= gob_th_plain('Acciones', 'right') ?>
          </tr></thead>
          <tbody>
            <?php if (!$rows) echo gob_empty(8, 'No hay riesgos en este estado. Pulsa «Recalcular ahora» para reevaluar las reglas.', 'shield-check'); ?>
            <?php foreach ($rows as $r): $p = (float)$r['probabilidad'];
                $pCls = $p >= 70 ? 'bg-red-500' : ($p >= 45 ? 'bg-amber-500' : 'bg-emerald-500'); ?>
            <tr class="border-b border-slate-100 hover:bg-indigo-50/40 align-top">
              <td class="px-3 py-2 font-semibold whitespace-nowrap"><?= s($r['obra_numero'] ?? ('#' . $r['obra_id'])) ?><p class="text-[10.5px] text-secondary font-normal"><?= s(mb_substr((string)$r['obra_nombre'], 0, 30)) ?></p></td>
              <td class="px-3 py-2"><?= gob_badge($tipos, $r['tipo']) ?></td>
              <td class="px-3 py-2"><?= gob_badge($niveles, $r['nivel']) ?></td>
              <td class="px-3 py-2 min-w-[110px]">
                <div class="flex items-center gap-1.5">
                  <div class="flex-1 h-1.5 rounded-full bg-slate-100 overflow-hidden"><div class="h-full rounded-full <?= $pCls ?>" style="width:<?= min(100, $p) ?>%"></div></div>
                  <span class="text-[11.5px] font-semibold"><?= number_format($p, 0) ?>%</span>
                </div>
              </td>
              <td class="px-3 py-2 text-[12px] max-w-[260px]"><?= s($r['descripcion']) ?></td>
              <td class="px-3 py-2 text-[12px] text-secondary max-w-[260px]"><?= s((string)$r['recomendacion']) ?></td>
              <td class="px-3 py-2 text-secondary whitespace-nowrap"><?= s(gob_ago($r['created_at'])) ?></td>
              <td class="px-3 py-2 text-right whitespace-nowrap">
                <?php if ($r['estado'] === 'activo'): ?>
                <button type="button" onclick="goIaRisk.gestionar(<?= (int)$r['id'] ?>,'<?= s($tipos[$r['tipo']]['label'] ?? $r['tipo']) ?>','<?= s($r['obra_numero'] ?? '') ?>')"
                        class="inline-flex items-center gap-1 px-2 py-1 rounded-lg border border-emerald-300 bg-emerald-50 text-emerald-700 text-[11.5px] font-semibold hover:bg-emerald-100">
                  <i data-lucide="check" class="w-3 h-3"></i>Marcar gestionado
                </button>
                <?php else: ?>
                <span class="text-[11px] text-secondary"><?= $r['gestionado_at'] ? 'Gestionado ' . s(gob_ago($r['gestionado_at'])) : gob_badge($estados, $r['estado']) ?></span>
                <?php endif; ?>
              </td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table></div>
      </div>
    </div>
    <?php
    $region = ob_get_clean();
    if ($partial === 'riesgos_table') { echo $region; return; }

    ob_start(); ?>
    <form id="gobi-guide-filtros-riesgos" hx-get="router.php" hx-target="#go-ia-riesgos-region" hx-swap="outerHTML"
          hx-trigger="submit, change" class="flex flex-wrap items-center gap-2 mb-3">
      <input type="hidden" name="view" value="gobi_ia_paneles">
      <input type="hidden" name="tab" value="riesgos">
      <input type="hidden" name="partial" value="riesgos_table">
      <input type="hidden" name="est" value="<?= s($est) ?>">
      <select name="tip" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
        <option value="">Todos los tipos</option>
        <?php foreach ($tipos as $k => $v): ?><option value="<?= $k ?>" <?= $tip === $k ? 'selected' : '' ?>><?= s($v['label']) ?></option><?php endforeach; ?>
      </select>
      <select name="obra" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
        <option value="0">Todas las obras</option>
        <?php foreach (gob_obras_options(false) as $id => $lbl): ?><option value="<?= (int)$id ?>" <?= $obraF === (int)$id ? 'selected' : '' ?>><?= s($lbl) ?></option><?php endforeach; ?>
      </select>
    </form>
    <?php
    $filtersHtml = ob_get_clean();
    $headerActions = '<button type="button" id="gobi-guide-recalcular" onclick="goIaRisk.recalcular()" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border border-slate-900 bg-slate-900 text-white text-[12.5px] font-semibold hover:bg-slate-700"><i data-lucide="refresh-cw" class="w-3.5 h-3.5"></i>Recalcular ahora</button>'
        . '<span id="gobi-guide-informe"><form method="POST" action="' . s(gob_qs(['tab' => 'riesgos', 'action' => 'gobi_ia_informe'])) . '" hx-boost="false" target="_blank" class="inline"><button class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border border-indigo-300 bg-indigo-50 text-indigo-700 text-[12.5px] font-semibold hover:bg-indigo-100"><i data-lucide="file-text" class="w-3.5 h-3.5"></i>Informe de salud financiera</button></form></span>'
        . '<span id="gobi-guide-export-riesgos">' . gob_export_menu(gob_qs(['tab' => 'riesgos', 'action' => 'gobi_ia_riesgo_export']), ['est' => $est]) . '</span>'
        . gobi_guide_button('riesgos');
}

// ════════════════════════════════════════════════════════════════════════════
// TAB: MERCADO (Datos de mercado)
// ════════════════════════════════════════════════════════════════════════════
if ($tab === 'mercado') {
    $demandas = gobi_demandas_mercado();
    $urlFn = fn(array $over = [], array $remove = []) => gob_qs(array_merge($over + ['tab' => 'mercado', 'partial' => 'mercado_table'], array_fill_keys($remove, null)));

    $regiones = $pdo->query('SELECT DISTINCT region FROM gob_mercado ORDER BY region')->fetchAll(PDO::FETCH_COLUMN);
    $where = '1=1'; $params = []; $chips = [];
    $reg = (string)($_GET['reg'] ?? '');
    if ($reg !== '' && in_array($reg, $regiones, true)) {
        $where .= ' AND region = ?'; $params[] = $reg;
        $chips[] = ['k' => 'reg', 'label' => 'Región: ' . $reg];
    }
    $dem = (string)($_GET['dem'] ?? '');
    if (isset($demandas[$dem])) {
        $where .= ' AND demanda = ?'; $params[] = $dem;
        $chips[] = ['k' => 'dem', 'label' => 'Demanda: ' . $demandas[$dem]['label']];
    }

    [$sortCol, $sortDir] = gob_sort('precio', 'desc');
    $sortMap = ['region' => 'region', 'zona' => 'zona', 'precio' => 'precio_m2', 'tend' => 'tendencia_pct', 'dem' => "CASE demanda WHEN 'alta' THEN 3 WHEN 'media' THEN 2 ELSE 1 END"];
    $orderBy = ($sortMap[$sortCol] ?? 'precio_m2') . ' ' . $sortDir;

    $st = $pdo->prepare("SELECT * FROM gob_mercado WHERE $where ORDER BY $orderBy, id");
    $st->execute($params);
    $rows = $st->fetchAll(PDO::FETCH_ASSOC);

    $n = count($rows);
    $pMedio = $n ? array_sum(array_map(fn($r) => (float)$r['precio_m2'], $rows)) / $n : 0.0;
    $tMedia = $n ? array_sum(array_map(fn($r) => (float)$r['tendencia_pct'], $rows)) / $n : 0.0;
    $nAlta  = count(array_filter($rows, fn($r) => $r['demanda'] === 'alta'));

    ob_start(); ?>
    <div id="go-ia-mercado-region" data-url="<?= s($urlFn()) ?>">
      <div id="gobi-guide-kpis-mercado"><?= gob_kpis([
          ['label' => 'Zonas monitorizadas', 'value' => $n, 'color' => 'indigo', 'icon' => 'map'],
          ['label' => 'Precio medio', 'value' => gob_money($pMedio, ' €/m²'), 'color' => 'violet', 'icon' => 'euro'],
          ['label' => 'Tendencia media', 'value' => ($tMedia >= 0 ? '+' : '') . number_format($tMedia, 1, ',', '.') . '%', 'color' => $tMedia >= 0 ? 'emerald' : 'red', 'icon' => $tMedia >= 0 ? 'trending-up' : 'trending-down'],
          ['label' => 'Zonas con demanda alta', 'value' => $nAlta, 'color' => 'emerald', 'icon' => 'flame', 'url' => $urlFn(['dem' => 'alta'])],
      ], '#go-ia-mercado-region', 'outerHTML') ?></div>

      <?= gob_chips($chips, $urlFn, '#go-ia-mercado-region', gob_qs(['tab' => 'mercado', 'partial' => null, 'reg' => null, 'dem' => null])) ?>

      <div id="gobi-guide-tabla-mercado" class="bg-surface rounded-xl border border-slate-200 overflow-hidden">
        <div class="overflow-x-auto"><table class="w-full text-[13px]">
          <thead class="bg-slate-50 border-b border-slate-200"><tr>
            <th class="px-3 py-2 w-8 text-left" title="Marcar para comparar"><i data-lucide="git-compare" class="w-3.5 h-3.5 text-slate-400"></i></th>
            <?= gob_th('region', 'Región', $sortCol, $sortDir, $urlFn, '#go-ia-mercado-region') ?>
            <?= gob_th('zona', 'Zona', $sortCol, $sortDir, $urlFn, '#go-ia-mercado-region') ?>
            <?= gob_th('precio', 'Precio €/m²', $sortCol, $sortDir, $urlFn, '#go-ia-mercado-region') ?>
            <?= gob_th('tend', 'Tendencia anual', $sortCol, $sortDir, $urlFn, '#go-ia-mercado-region') ?>
            <?= gob_th('dem', 'Demanda', $sortCol, $sortDir, $urlFn, '#go-ia-mercado-region') ?>
            <?= gob_th_plain('Dato a fecha') ?>
            <?= gob_th_plain('Acciones', 'right') ?>
          </tr></thead>
          <tbody>
            <?php if (!$rows) echo gob_empty(8, 'No hay zonas de mercado que coincidan con los filtros.'); ?>
            <?php foreach ($rows as $r): $t = (float)$r['tendencia_pct']; ?>
            <tr class="border-b border-slate-100 hover:bg-indigo-50/40">
              <td class="px-3 py-2"><input type="checkbox" class="go-mer-check rounded border-slate-300" value="<?= (int)$r['id'] ?>" onchange="goIaMer.marcar(this)"></td>
              <td class="px-3 py-2 text-secondary"><?= s($r['region']) ?></td>
              <td class="px-3 py-2 font-semibold"><?= s($r['zona']) ?></td>
              <td class="px-3 py-2 font-bold text-indigo-700 whitespace-nowrap"><?= gob_money($r['precio_m2'], ' €/m²') ?></td>
              <td class="px-3 py-2 whitespace-nowrap font-semibold <?= $t >= 0 ? 'text-emerald-600' : 'text-red-600' ?>">
                <i data-lucide="<?= $t >= 0 ? 'arrow-up-right' : 'arrow-down-right' ?>" class="w-3.5 h-3.5 inline align-[-2px]"></i>
                <?= ($t >= 0 ? '+' : '') . number_format($t, 1, ',', '.') ?>%
              </td>
              <td class="px-3 py-2"><?= gob_badge($demandas, $r['demanda']) ?></td>
              <td class="px-3 py-2 text-secondary whitespace-nowrap"><?= s(gob_date_es($r['fecha'])) ?></td>
              <td class="px-3 py-2 text-right whitespace-nowrap">
                <button type="button" class="text-indigo-600 hover:underline text-[11.5px]"
                  onclick="gobiMerEdit(<?= (int)$r['id'] ?>,'<?= s(addslashes($r['region'])) ?>','<?= s(addslashes($r['zona'])) ?>','<?= s((string)$r['precio_m2']) ?>','<?= s((string)$r['tendencia_pct']) ?>','<?= s($r['demanda']) ?>','<?= s(substr((string)$r['fecha'],0,10)) ?>')">Editar</button>
                <button type="button" class="ml-2 text-red-600 hover:underline text-[11.5px]"
                  onclick="gobConfirm('¿Eliminar la zona «<?= s(addslashes($r['zona'])) ?>» del radar?', () => gobPost('router.php?view=gobi_ia_paneles&tab=mercado&action=gobi_mercado_delete', {id: <?= (int)$r['id'] ?>}))">Borrar</button>
              </td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table></div>
      </div>
    </div>
    <?php
    $region = ob_get_clean();
    if ($partial === 'mercado_table') { echo $region; return; }

    ob_start(); ?>
    <!-- AVISO: fuente simulada -->
    <div class="flex items-start gap-2.5 px-3.5 py-2.5 rounded-xl bg-amber-50 border border-amber-200 text-amber-800 text-[12.5px] mb-4">
      <i data-lucide="triangle-alert" class="w-4 h-4 shrink-0 mt-0.5"></i>
      <p><strong>Fuente externa simulada en el entorno de demostración.</strong> Los precios, tendencias y niveles de demanda son datos de ejemplo sembrados; en producción se alimentarían de un proveedor de datos inmobiliarios real.</p>
    </div>

    <form id="gobi-guide-filtros-mercado" hx-get="router.php" hx-target="#go-ia-mercado-region" hx-swap="outerHTML"
          hx-trigger="submit, change" class="flex flex-wrap items-center gap-2 mb-3">
      <input type="hidden" name="view" value="gobi_ia_paneles">
      <input type="hidden" name="tab" value="mercado">
      <input type="hidden" name="partial" value="mercado_table">
      <select name="reg" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
        <option value="">Todas las regiones</option>
        <?php foreach ($regiones as $r): ?><option value="<?= s($r) ?>" <?= $reg === $r ? 'selected' : '' ?>><?= s($r) ?></option><?php endforeach; ?>
      </select>
      <select name="dem" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
        <option value="">Toda demanda</option>
        <?php foreach ($demandas as $k => $v): ?><option value="<?= $k ?>" <?= $dem === $k ? 'selected' : '' ?>><?= s($v['label']) ?></option><?php endforeach; ?>
      </select>
    </form>

    <!-- Alta/edición manual de zonas del radar -->
    <div id="gobi-guide-alta-mercado" class="bg-surface rounded-xl border border-slate-200 mb-3">
      <form hx-post="router.php?view=gobi_ia_paneles&tab=mercado&action=gobi_mercado_save" hx-target="#main-content" hx-swap="innerHTML"
            class="px-4 py-3" id="gobi-mer-form">
        <input type="hidden" name="id" id="gobi-mer-id" value="0">
        <p class="text-[11.5px] font-semibold text-slate-700 mb-2" id="gobi-mer-title">Añadir zona al radar de mercado</p>
        <div class="grid grid-cols-2 sm:grid-cols-6 gap-2 items-end">
          <div><?= gob_label('Región', true) ?><input name="region" id="gobi-mer-region" placeholder="Andalucía" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"></div>
          <div><?= gob_label('Zona', true) ?><input name="zona" id="gobi-mer-zona" placeholder="Sevilla capital" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"></div>
          <div><?= gob_label('Precio €/m²', true) ?><input name="precio_m2" id="gobi-mer-precio" inputmode="decimal" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"></div>
          <div><?= gob_label('Tendencia %') ?><input name="tendencia_pct" id="gobi-mer-tend" inputmode="decimal" placeholder="0,0" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"></div>
          <div><?= gob_label('Demanda') ?><select name="demanda" id="gobi-mer-dem" class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?>">
            <?php foreach ($demandas as $k => $v): ?><option value="<?= s($k) ?>"><?= s($v['label']) ?></option><?php endforeach; ?></select></div>
          <div class="flex items-end gap-2"><div class="flex-1"><?= gob_label('Fecha dato') ?><input type="date" name="fecha" id="gobi-mer-fecha" value="<?= s(date('Y-m-d')) ?>" class="w-full rounded-lg border border-slate-300 px-2.5 py-1.5 text-[13px]"></div>
            <button type="submit" class="px-3 py-1.5 rounded-lg bg-indigo-600 text-white text-[12px] font-semibold hover:bg-indigo-700 whitespace-nowrap" id="gobi-mer-btn">Guardar</button></div>
        </div>
      </form>
    </div>
    <script data-fragment-script>
      window.gobiMerEdit = function (id, region, zona, precio, tend, dem, fecha) {
        document.getElementById('gobi-mer-id').value = id;
        document.getElementById('gobi-mer-region').value = region;
        document.getElementById('gobi-mer-zona').value = zona;
        document.getElementById('gobi-mer-precio').value = precio;
        document.getElementById('gobi-mer-tend').value = tend;
        document.getElementById('gobi-mer-dem').value = dem;
        document.getElementById('gobi-mer-fecha').value = fecha;
        document.getElementById('gobi-mer-title').textContent = 'Editar zona «' + zona + '»';
        document.getElementById('gobi-mer-form').scrollIntoView({behavior: 'smooth', block: 'center'});
      };
    </script>

    <!-- Comparador de zonas -->
    <div id="gobi-guide-comparador" class="bg-surface rounded-xl border border-slate-200 mb-4 overflow-hidden">
      <div class="flex flex-wrap items-center gap-2 px-4 py-2.5 border-b border-slate-100 bg-slate-50/60">
        <p class="text-[12.5px] font-semibold text-primary flex items-center gap-1.5"><i data-lucide="git-compare" class="w-3.5 h-3.5 text-indigo-600"></i>Comparador de zonas</p>
        <p class="text-[11px] text-secondary">Marca de 2 a 4 zonas en la tabla y pulsa comparar.</p>
        <button type="button" id="go-mer-btn" onclick="goIaMer.comparar()" disabled
                class="ml-auto inline-flex items-center gap-1.5 px-3 py-1 rounded-lg bg-slate-900 text-white text-[12px] font-semibold hover:bg-slate-700 disabled:opacity-40 disabled:cursor-not-allowed">
          <i data-lucide="bar-chart-3" class="w-3.5 h-3.5"></i>Comparar (<span id="go-mer-n">0</span>)
        </button>
      </div>
      <div id="go-ia-comp">
        <div class="px-4 py-6 text-center text-secondary text-[12.5px]"><i data-lucide="git-compare" class="w-5 h-5 mx-auto mb-1.5 text-slate-300"></i>Marca entre 2 y 4 zonas de la tabla para compararlas.</div>
      </div>
    </div>
    <?php
    $filtersHtml = ob_get_clean();
    $headerActions = '<span id="gobi-guide-export-mercado">' . gob_export_menu(gob_qs(['tab' => 'mercado', 'action' => 'gobi_ia_mercado_export']), ['reg' => $reg, 'dem' => $dem]) . '</span>'
        . gobi_guide_button('mercado');
}

// ════════════════════════════════════════════════════════════════════════════
// TAB: SENTIMIENTO (Análisis de sentimiento)
// ════════════════════════════════════════════════════════════════════════════
if ($tab === 'sentimiento') {
    $urlFn = fn(array $over = [], array $remove = []) => gob_qs(array_merge($over + ['tab' => 'sentimiento', 'partial' => 'sent_table'], array_fill_keys($remove, null)));

    $cats  = gobi_sentimientos_cat();
    $temas = gobi_temas_sentimiento();

    $union = "SELECT s.id, s.entity_type AS origen, s.client_id, s.texto, s.sentimiento, s.tema, s.fecha
                FROM gob_sentimientos s
              UNION ALL
              SELECT i.id + 1000000, 'interaccion', i.client_id,
                     COALESCE(NULLIF(i.detalle,''), i.titulo), i.sentimiento, NULL,
                     COALESCE(i.fecha, date(i.created_at))
                FROM gob_interacciones i
               WHERE i.sentimiento IN ('positivo','negativo','neutral')";

    $where = '1=1'; $params = []; $chips = [];
    $sent = (string)($_GET['sent'] ?? '');
    if (isset($cats[$sent])) {
        $where .= ' AND c.sentimiento = ?'; $params[] = $sent;
        $chips[] = ['k' => 'sent', 'label' => 'Sentimiento: ' . $cats[$sent]['label']];
    }
    $tema = (string)($_GET['tema'] ?? '');
    if (isset($temas[$tema])) {
        $where .= ' AND c.tema = ?'; $params[] = $tema;
        $chips[] = ['k' => 'tema', 'label' => 'Tema: ' . $temas[$tema]['label']];
    }
    $q = trim((string)($_GET['q'] ?? ''));
    if ($q !== '') {
        $where .= ' AND c.texto LIKE ?'; $params[] = "%$q%";
        $chips[] = ['k' => 'q', 'label' => '“' . $q . '”'];
    }

    [$sortCol, $sortDir] = gob_sort('fecha', 'desc');
    $sortMap = ['fecha' => 'c.fecha', 'sent' => 'c.sentimiento', 'origen' => 'c.origen'];
    $orderBy = ($sortMap[$sortCol] ?? 'c.fecha') . ' ' . $sortDir;

    $perPage = gob_per_page();
    $stc = $pdo->prepare("SELECT COUNT(*) FROM ($union) c WHERE $where");
    $stc->execute($params);
    $total = (int)$stc->fetchColumn();
    [$page, $lastPage, $offset] = gob_paginate($total, $perPage);
    $st = $pdo->prepare("SELECT c.* FROM ($union) c WHERE $where ORDER BY $orderBy, c.id DESC LIMIT $perPage OFFSET $offset");
    $st->execute($params);
    $rows = $st->fetchAll(PDO::FETCH_ASSOC);

    $rep = ['positivo' => 0, 'negativo' => 0, 'neutral' => 0];
    foreach ($pdo->query("SELECT c.sentimiento sk, COUNT(*) n FROM ($union) c GROUP BY c.sentimiento") as $r) {
        if (isset($rep[$r['sk']])) $rep[$r['sk']] = (int)$r['n'];
    }
    $tot = array_sum($rep);
    $pctOf = fn(int $n) => $tot > 0 ? round($n / $tot * 100, 1) : 0.0;

    $serieMeses = [];
    foreach ($pdo->query("SELECT " . gob_sql_month_expr($pdo, 'c.fecha') . " m, c.sentimiento sk, COUNT(*) n FROM ($union) c
                           WHERE c.fecha IS NOT NULL GROUP BY m, sk ORDER BY m") as $r) {
        if ($r['m']) $serieMeses[$r['m']][$r['sk']] = (int)$r['n'];
    }
    $mesesCat = array_keys($serieMeses);
    $chartCfg = [
        'chart'  => ['type' => 'line', 'height' => 220, 'toolbar' => ['show' => false]],
        'series' => [
            ['name' => 'Positivo', 'data' => array_map(fn($m) => $serieMeses[$m]['positivo'] ?? 0, $mesesCat)],
            ['name' => 'Negativo', 'data' => array_map(fn($m) => $serieMeses[$m]['negativo'] ?? 0, $mesesCat)],
            ['name' => 'Neutral',  'data' => array_map(fn($m) => $serieMeses[$m]['neutral'] ?? 0, $mesesCat)],
        ],
        'xaxis'  => ['categories' => $mesesCat, 'labels' => ['style' => ['fontSize' => '10.5px']]],
        'colors' => ['#10b981', '#ef4444', '#94a3b8'],
        'stroke' => ['curve' => 'smooth', 'width' => 2.5],
        'markers'=> ['size' => 3],
        'grid'   => ['strokeDashArray' => 3],
        'legend' => ['fontSize' => '11px'],
    ];

    $temaCounts = [];
    foreach ($pdo->query("SELECT tema, COUNT(*) n, SUM(CASE WHEN sentimiento='negativo' THEN 1 ELSE 0 END) neg
                            FROM gob_sentimientos WHERE tema IS NOT NULL GROUP BY tema ORDER BY n DESC") as $r) {
        $temaCounts[$r['tema']] = ['n' => (int)$r['n'], 'neg' => (int)$r['neg']];
    }

    ob_start(); ?>
    <div id="go-ia-sent-region" data-url="<?= s($urlFn()) ?>">
      <div id="gobi-guide-kpis-sent"><?= gob_kpis([
          ['label' => 'Opiniones analizadas', 'value' => $tot, 'color' => 'indigo', 'icon' => 'message-square-text', 'sub' => 'encuestas, emails e interacciones'],
          ['label' => 'Positivas', 'value' => gob_pct($pctOf($rep['positivo']), 1), 'color' => 'emerald', 'icon' => 'smile', 'sub' => $rep['positivo'] . ' registro(s)', 'url' => $urlFn(['sent' => 'positivo', 'p' => 1])],
          ['label' => 'Negativas', 'value' => gob_pct($pctOf($rep['negativo']), 1), 'color' => 'red', 'icon' => 'frown', 'sub' => $rep['negativo'] . ' registro(s)', 'url' => $urlFn(['sent' => 'negativo', 'p' => 1])],
          ['label' => 'Neutrales', 'value' => gob_pct($pctOf($rep['neutral']), 1), 'color' => 'slate', 'icon' => 'meh', 'sub' => $rep['neutral'] . ' registro(s)', 'url' => $urlFn(['sent' => 'neutral', 'p' => 1])],
      ], '#go-ia-sent-region', 'outerHTML') ?></div>

      <div id="gobi-guide-tendencia-sent" class="grid grid-cols-1 xl:grid-cols-3 gap-4 mb-4">
        <div class="bg-surface rounded-xl border border-slate-200 p-4 xl:col-span-2">
          <p class="text-[12.5px] font-semibold text-primary mb-1 flex items-center gap-1.5"><i data-lucide="chart-line" class="w-3.5 h-3.5 text-indigo-600"></i>Tendencia temporal (opiniones por mes)</p>
          <?php if ($mesesCat): ?>
          <div data-crm-chart="echarts" data-chart-config="<?= s(json_encode($chartCfg)) ?>" style="min-height:220px"></div>
          <?php else: ?>
          <p class="text-[12px] text-secondary py-8 text-center">Aún no hay opiniones con fecha para dibujar la tendencia.</p>
          <?php endif; ?>
        </div>
        <div class="bg-surface rounded-xl border border-slate-200 p-4">
          <p class="text-[12.5px] font-semibold text-primary mb-2 flex items-center gap-1.5"><i data-lucide="tags" class="w-3.5 h-3.5 text-indigo-600"></i>Temas recurrentes</p>
          <?php if (!$temaCounts): ?><p class="text-[12px] text-secondary">Sin temas clasificados todavía.</p><?php endif; ?>
          <div class="space-y-1.5">
            <?php $maxT = $temaCounts ? max(array_column($temaCounts, 'n')) : 1; ?>
            <?php foreach ($temaCounts as $tk => $tc): $tv = $temas[$tk] ?? ['label' => $tk, 'color' => 'slate']; ?>
            <a href="#" hx-get="<?= s($urlFn(['tema' => $tk, 'p' => 1])) ?>" hx-target="#go-ia-sent-region" hx-swap="outerHTML"
               class="flex items-center gap-2 group">
              <span class="w-20 shrink-0"><?= gob_badge($temas, $tk) ?></span>
              <span class="<?= htmlspecialchars(ui_badge_classes('neutral', 'soft', 'sm'), ENT_QUOTES) ?> flex-1 h-2 overflow-hidden">
                <span class="block h-full rounded-full <?= gob_color_classes($tv['color'])['dot'] ?>" style="width:<?= round($tc['n'] / max(1, $maxT) * 100) ?>%"></span>
              </span>
              <span class="text-[11.5px] font-semibold text-primary w-8 text-right"><?= $tc['n'] ?></span>
              <span class="text-[10.5px] text-secondary w-14"><?= $tc['neg'] ?> neg.</span>
            </a>
            <?php endforeach; ?>
          </div>
          <p class="text-[10.5px] text-secondary mt-3">El tema procede de la clasificación por léxico ya sembrada; las interacciones del timeline solo aportan polaridad.</p>
        </div>
      </div>

      <?= gob_chips($chips, $urlFn, '#go-ia-sent-region', gob_qs(['tab' => 'sentimiento', 'partial' => null, 'sent' => null, 'tema' => null, 'q' => null])) ?>

      <div id="gobi-guide-tabla-sent" class="bg-surface rounded-xl border border-slate-200 overflow-hidden">
        <div class="overflow-x-auto"><table class="w-full text-[13px]">
          <thead class="bg-slate-50 border-b border-slate-200"><tr>
            <?= gob_th('fecha', 'Fecha', $sortCol, $sortDir, $urlFn, '#go-ia-sent-region') ?>
            <?= gob_th_plain('Cliente') ?>
            <?= gob_th('origen', 'Origen', $sortCol, $sortDir, $urlFn, '#go-ia-sent-region') ?>
            <?= gob_th_plain('Texto de la comunicación') ?>
            <?= gob_th('sent', 'Sentimiento', $sortCol, $sortDir, $urlFn, '#go-ia-sent-region') ?>
            <?= gob_th_plain('Tema') ?>
            <?= gob_th_plain('Acciones', 'right') ?>
          </tr></thead>
          <tbody>
            <?php if (!$rows) echo gob_empty(7, 'No hay comunicaciones que coincidan con los filtros.'); ?>
            <?php foreach ($rows as $r): ?>
            <tr class="border-b border-slate-100 hover:bg-indigo-50/40 align-top">
              <td class="px-3 py-2 text-secondary whitespace-nowrap"><?= s(gob_date_es($r['fecha'])) ?></td>
              <td class="px-3 py-2 whitespace-nowrap"><?= $r['client_id'] ? s(gob_client_name((int)$r['client_id'])) : '<span class="text-secondary">—</span>' ?></td>
              <td class="px-3 py-2"><span class="<?= htmlspecialchars(ui_badge_classes('neutral', 'soft', 'sm'), ENT_QUOTES) ?>"><?= s($r['origen']) ?></span></td>
              <td class="px-3 py-2 text-[12.5px] max-w-[420px]"><?= s($r['texto']) ?></td>
              <td class="px-3 py-2"><?= gob_badge($cats, $r['sentimiento']) ?></td>
              <td class="px-3 py-2"><?= $r['tema'] ? gob_badge($temas, $r['tema']) : '<span class="text-secondary text-xs">—</span>' ?></td>
              <td class="px-3 py-2 text-right whitespace-nowrap">
                <button type="button" class="text-indigo-600 hover:underline text-[11.5px]"
                  onclick="gobiSentEdit(<?= (int)$r['id'] ?>,'<?= s(addslashes($r['texto'])) ?>','<?= s($r['sentimiento']) ?>','<?= s((string)$r['tema']) ?>','<?= (int)$r['client_id'] ?>','<?= s($r['origen']) ?>','<?= s(substr((string)$r['fecha'],0,10)) ?>')">Editar</button>
                <button type="button" class="ml-2 text-red-600 hover:underline text-[11.5px]"
                  onclick="gobConfirm('¿Eliminar esta valoración?', () => gobPost('router.php?view=gobi_ia_paneles&tab=sentimiento&action=gobi_sent_delete', {id: <?= (int)$r['id'] ?>}))">Borrar</button>
              </td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table></div>
        <?= gob_pagination($total, $page, $lastPage, $offset, $perPage, $urlFn, '#go-ia-sent-region', 'comunicaciones') ?>
      </div>
    </div>
    <?php
    $region = ob_get_clean();
    if ($partial === 'sent_table') { echo $region; return; }

    ob_start(); ?>
    <form id="gobi-guide-filtros-sent" hx-get="router.php" hx-target="#go-ia-sent-region" hx-swap="outerHTML"
          hx-trigger="submit, change, input changed delay:350ms from:find input[name=q]"
          class="flex flex-wrap items-center gap-2 mb-3">
      <input type="hidden" name="view" value="gobi_ia_paneles">
      <input type="hidden" name="tab" value="sentimiento">
      <input type="hidden" name="partial" value="sent_table">
      <input name="q" value="<?= s($q) ?>" placeholder="Buscar en el texto…" class="px-3 py-1.5 rounded-lg border border-slate-300 text-[13px] min-w-[190px]">
      <select name="sent" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
        <option value="">Todo sentimiento</option>
        <?php foreach ($cats as $k => $v): ?><option value="<?= $k ?>" <?= $sent === $k ? 'selected' : '' ?>><?= s($v['label']) ?></option><?php endforeach; ?>
      </select>
      <select name="tema" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
        <option value="">Todos los temas</option>
        <?php foreach ($temas as $k => $v): ?><option value="<?= $k ?>" <?= $tema === $k ? 'selected' : '' ?>><?= s($v['label']) ?></option><?php endforeach; ?>
      </select>
    </form>

    <!-- Registro manual de valoraciones -->
    <div id="gobi-guide-alta-sent" class="bg-surface rounded-xl border border-slate-200 mb-3">
      <form hx-post="router.php?view=gobi_ia_paneles&tab=sentimiento&action=gobi_sent_save" hx-target="#main-content" hx-swap="innerHTML"
            class="px-4 py-3" id="gobi-sent-form">
        <input type="hidden" name="id" id="gobi-sent-id" value="0">
        <p class="text-[11.5px] font-semibold text-slate-700 mb-2" id="gobi-sent-title">Registrar valoración de cliente</p>
        <div class="grid grid-cols-2 sm:grid-cols-6 gap-2 items-end">
          <div class="sm:col-span-2"><?= gob_label('Texto', true) ?><input name="texto" id="gobi-sent-texto" placeholder="Qué dijo el cliente…" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"></div>
          <div><?= gob_label('Sentimiento') ?><select name="sentimiento" id="gobi-sent-sent" class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?>">
            <?php foreach ($cats as $k => $v): ?><option value="<?= s($k) ?>"><?= s($v['label']) ?></option><?php endforeach; ?></select></div>
          <div><?= gob_label('Tema') ?><select name="tema" id="gobi-sent-tema" class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?>">
            <option value="">—</option>
            <?php foreach ($temas as $k => $v): ?><option value="<?= s($k) ?>"><?= s($v['label']) ?></option><?php endforeach; ?></select></div>
          <div><?= gob_label('Cliente') ?><select name="client_id" id="gobi-sent-cli" class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?>">
            <option value="0">—</option>
            <?php foreach (gob_clients_options() as $ck => $cn): ?><option value="<?= (int)$ck ?>"><?= s($cn) ?></option><?php endforeach; ?></select></div>
          <div class="flex items-end gap-2"><div class="flex-1"><?= gob_label('Fecha') ?><input type="date" name="fecha" id="gobi-sent-fecha" value="<?= s(date('Y-m-d')) ?>" class="w-full rounded-lg border border-slate-300 px-2.5 py-1.5 text-[13px]"></div>
            <input type="hidden" name="entity_type" id="gobi-sent-origen" value="encuesta">
            <button type="submit" class="px-3 py-1.5 rounded-lg bg-indigo-600 text-white text-[12px] font-semibold hover:bg-indigo-700 whitespace-nowrap">Guardar</button></div>
        </div>
      </form>
    </div>
    <script data-fragment-script>
      window.gobiSentEdit = function (id, texto, sent, tema, cli, origen, fecha) {
        document.getElementById('gobi-sent-id').value = id;
        document.getElementById('gobi-sent-texto').value = texto;
        document.getElementById('gobi-sent-sent').value = sent;
        document.getElementById('gobi-sent-tema').value = tema;
        document.getElementById('gobi-sent-cli').value = cli;
        document.getElementById('gobi-sent-origen').value = origen || 'encuesta';
        document.getElementById('gobi-sent-fecha').value = fecha;
        document.getElementById('gobi-sent-title').textContent = 'Editar valoración #' + id;
        document.getElementById('gobi-sent-form').scrollIntoView({behavior: 'smooth', block: 'center'});
      };
    </script>
    <?php
    $filtersHtml = ob_get_clean();
    $headerActions = '<span id="gobi-guide-export-sent">' . gob_export_menu(gob_qs(['tab' => 'sentimiento', 'action' => 'gobi_ia_sent_export']), ['sent' => $sent, 'tema' => $tema, 'q' => $q]) . '</span>'
        . gobi_guide_button('sentimiento');
}
?>
<div data-module-root="gob_ia" x-data>
  <?= gob_flash_toast($flash) ?><?= gob_saved_toast() ?>
  <?= gob_page_header($hIcon, $hTitle, $hSub, $headerActions) ?>
  <div id="gobi-guide-gear" class="flex justify-end -mt-3 mb-3"><?= gob_catalog_gear('gob_ia') ?></div>
  <?= $tabsNav ?>
  <?= $filtersHtml ?>
  <?= $region ?>
</div>
<?php
$goboIaSteps = [
    'kpis' => [
        ['sel' => null, 'title' => 'IA · Paneles dinámicos', 'text' => 'Un panel de KPIs personalizable con datos agregados en vivo de toda la suite: ventas, pipeline, costes de obra, avance, satisfacción, presupuestos, tesorería e incidencias. Cada usuario guarda su propia selección de widgets.'],
        ['sel' => '#gobi-guide-tabs', 'title' => 'Pestañas de IA y Analítica', 'text' => 'Este módulo consolida 4 paneles en pestañas: Paneles (KPIs), Riesgos (predicción por reglas), Mercado (precios de zona) y Sentimiento (análisis de opiniones). Cada una tiene su propio filtro y exportación.'],
        ['sel' => '#gobi-guide-widgets', 'title' => 'Widgets del panel', 'text' => 'Cada tarjeta se recalcula sola cada 60 segundos. Las flechas ▲▼ reordenan un widget y la ✕ lo quita del panel (podrás volver a añadirlo después).'],
        ['sel' => '#gobi-guide-addwidget', 'title' => 'Añadir widget', 'text' => 'Añade al panel cualquier widget del catálogo que aún no tengas activo. «Restablecer panel» borra tu configuración guardada y vuelve a la selección por defecto.'],
        ['sel' => '#gobi-guide-export-kpis', 'title' => 'Exportar panel', 'text' => 'Descarga el estado actual del panel de KPIs en Excel o PDF.'],
        ['sel' => '#gobi-guide-gear', 'title' => 'Configuración del módulo', 'text' => 'El engranaje abre los ajustes internos de IA y Analítica.'],
    ],
    'riesgos' => [
        ['sel' => null, 'title' => 'Predicción de riesgos', 'text' => 'Un motor de reglas (no un modelo de IA) que revisa cada obra activa y detecta 3 tipos de riesgo a partir de datos reales: RETRASO (tareas del cronograma vencidas sin completar), SOBRECOSTE (desviación de coste real vs. contratado por encima del umbral) y CALIDAD (3 o más incidencias del mismo tipo). Se recalcula automáticamente cada día.'],
        ['sel' => '#gobi-guide-kpis-riesgos', 'title' => 'Indicadores de riesgo', 'text' => 'Riesgos activos, cuántos son de nivel alto, la probabilidad media detectada y cuántos ya se han marcado como gestionados.'],
        ['sel' => '#gobi-guide-subtabs-riesgos', 'title' => 'Activos / Gestionados / Todos', 'text' => 'Cambia el filtro de estado del riesgo: activos (sin resolver), gestionados (ya tratados) o todos.'],
        ['sel' => '#gobi-guide-heatmap', 'title' => 'Mapa de calor', 'text' => 'Una obra × tipo de riesgo, coloreado por nivel (verde bajo, ámbar medio, rojo alto) con la probabilidad detectada. Pasa el ratón sobre una celda para ver la descripción completa.'],
        ['sel' => '#gobi-guide-umbral', 'title' => 'Umbral de desviación por obra', 'text' => 'El «umbral %» define a partir de qué desviación de coste una obra dispara riesgo de sobrecoste: medio a la mitad del umbral, alto al superarlo. Edítalo por obra y pulsa el disquete para guardarlo.'],
        ['sel' => '#gobi-guide-tabla-riesgos', 'title' => 'Listado de riesgos', 'text' => 'Cada fila explica qué se detectó y una recomendación concreta para mitigarlo. «Marcar gestionado» cierra el riesgo (si la condición vuelve a darse, se reabrirá solo en el próximo recálculo).'],
        ['sel' => '#gobi-guide-filtros-riesgos', 'title' => 'Filtros', 'text' => 'Filtra el listado por tipo de riesgo o por obra concreta.'],
        ['sel' => '#gobi-guide-recalcular', 'title' => 'Recalcular ahora', 'text' => 'Fuerza la reevaluación inmediata de las reglas sobre todas las obras activas, sin esperar al recálculo automático diario.'],
        ['sel' => '#gobi-guide-informe', 'title' => 'Informe de salud financiera', 'text' => 'Genera un PDF con el estado de riesgo y desviación de todas las obras, pensado para revisión periódica con dirección.'],
        ['sel' => '#gobi-guide-export-riesgos', 'title' => 'Exportar', 'text' => 'Descarga el listado de riesgos, con los filtros aplicados, en Excel o PDF.'],
    ],
    'mercado' => [
        ['sel' => null, 'title' => 'Datos de mercado', 'text' => 'Radar de precio €/m², tendencia anual y demanda por zona, pensado para posicionar ofertas y presupuestos. En este entorno de demostración los datos son de ejemplo; en producción vendrían de un proveedor de datos inmobiliarios real.'],
        ['sel' => '#gobi-guide-kpis-mercado', 'title' => 'Indicadores de mercado', 'text' => 'Zonas monitorizadas, precio medio €/m², tendencia media anual y cuántas zonas tienen demanda alta.'],
        ['sel' => '#gobi-guide-tabla-mercado', 'title' => 'Listado de zonas', 'text' => 'La casilla de la izquierda marca una zona para el comparador. Cada columna es ordenable; «Editar» rellena el formulario de alta con los datos de esa fila y «Borrar» la retira del radar.'],
        ['sel' => '#gobi-guide-filtros-mercado', 'title' => 'Filtros', 'text' => 'Filtra el radar por región o por nivel de demanda.'],
        ['sel' => '#gobi-guide-alta-mercado', 'title' => 'Añadir o editar zona', 'text' => 'Da de alta manualmente una zona con su precio €/m², tendencia anual (%) y demanda. Pulsar «Editar» en una fila de la tabla precarga aquí sus datos para corregirlos.'],
        ['sel' => '#gobi-guide-comparador', 'title' => 'Comparador de zonas', 'text' => 'Marca entre 2 y 4 zonas en la tabla y pulsa «Comparar» para ver una tabla y un gráfico lado a lado con precio, tendencia y demanda de cada una.'],
        ['sel' => '#gobi-guide-export-mercado', 'title' => 'Exportar', 'text' => 'Descarga el radar de zonas, con los filtros aplicados, en Excel o PDF.'],
    ],
    'sentimiento' => [
        ['sel' => null, 'title' => 'Análisis de sentimiento', 'text' => 'Clasifica por léxico en español las opiniones de clientes: encuestas y emails registrados aquí, más las interacciones con polaridad del timeline de Clientes 360. Es un análisis de solo lectura sobre datos ya sembrados o registrados manualmente.'],
        ['sel' => '#gobi-guide-kpis-sent', 'title' => 'Indicadores de sentimiento', 'text' => 'Total de opiniones analizadas y qué porcentaje son positivas, negativas o neutrales. Haz clic en cualquiera para filtrar la tabla por ese sentimiento.'],
        ['sel' => '#gobi-guide-tendencia-sent', 'title' => 'Tendencia y temas', 'text' => 'A la izquierda, la evolución mensual de opiniones positivas/negativas/neutrales. A la derecha, los temas recurrentes (plazos, calidad, precio, trato, limpieza…) con cuántas son negativas: haz clic en un tema para filtrar por él.'],
        ['sel' => '#gobi-guide-filtros-sent', 'title' => 'Buscador y filtros', 'text' => 'Busca texto libre dentro de las comunicaciones, o filtra por sentimiento y tema.'],
        ['sel' => '#gobi-guide-alta-sent', 'title' => 'Registrar valoración', 'text' => 'Añade manualmente una opinión de cliente (texto, sentimiento, tema y cliente asociado). «Editar» en una fila de la tabla precarga aquí sus datos.'],
        ['sel' => '#gobi-guide-tabla-sent', 'title' => 'Listado de comunicaciones', 'text' => 'Cada fila es una opinión con su origen (encuesta, email o interacción), sentimiento y tema clasificados.'],
        ['sel' => '#gobi-guide-export-sent', 'title' => 'Exportar', 'text' => 'Descarga el listado de comunicaciones, con los filtros aplicados, en Excel o PDF.'],
    ],
];
?>
<script data-fragment-script="gobi-guide-steps-ia-paneles">
window.gobiGuideSteps = window.gobiGuideSteps || {};
Object.assign(window.gobiGuideSteps, <?= json_encode($goboIaSteps, JSON_UNESCAPED_UNICODE) ?>);
</script>
<?= gobi_guide_engine_js() ?>
<?= gob_shared_js() ?>
<script data-fragment-script="go-ia-paneles">
(function () {
  if (window.__goIaPanelInit === 2) return; window.__goIaPanelInit = 2; // versionado: el shell no recarga
  var BASE = 'router.php?view=gobi_ia_paneles&tab=kpis';
  function ordenActual() {
    return Array.from(document.querySelectorAll('#go-ia-widgets-region [data-widget]'))
                .map(function (el) { return el.getAttribute('data-widget'); });
  }
  function recargar() {
    if (!window.htmx) { location.href = BASE; return Promise.resolve(); }
    return window.gobAjaxSeq
      ? gobAjaxSeq('reload:#main-content', function () { return htmx.ajax('GET', BASE, { target: '#main-content', swap: 'innerHTML' }); })
      : Promise.resolve(htmx.ajax('GET', BASE, { target: '#main-content', swap: 'innerHTML' }));
  }
  // Los cambios del panel van EN COLA: cada uno lee el orden del panel ya
  // repintado por el anterior. Con clics rápidos seguidos, antes se lanzaban
  // varias recargas de #main-content a la vez (htmx:swapError «insertBefore»)
  // y cada clic partía de un panel sin el widget recién añadido.
  var cola = Promise.resolve();
  function encola(calcula) {
    cola = cola.then(function () {
      var widgets = calcula();
      if (!widgets) return;
      return new Promise(function (res) {
        var p = gobPost(BASE + '&action=gobi_ia_panel_save', { widgets: widgets }, function (j) {
          if (j && j.ok !== false) recargar().then(res, res); else res();
        });
        if (p && p.then) p.then(null, res);
        setTimeout(res, 20000);
      });
    });
    return cola;
  }
  window.goIaPanel = {
    move: function (key, dir) {
      encola(function () {
        var o = ordenActual(), i = o.indexOf(key), j = i + dir;
        if (i < 0 || j < 0 || j >= o.length) return null;
        var tmp = o[i]; o[i] = o[j]; o[j] = tmp;
        return o;
      });
    },
    anadir: function (key) {
      encola(function () { var o = ordenActual(); if (o.indexOf(key) !== -1) return null; o.push(key); return o; });
    },
    quitar: function (key, label) {
      gobConfirm('Se quitará el widget <strong>' + label + '</strong> de tu panel (podrás volver a añadirlo).', function () {
        encola(function () { return ordenActual().filter(function (w) { return w !== key; }); });
      }, { danger: false, title: 'Quitar widget', okLabel: 'Quitar' });
    },
    restablecer: function () {
      gobConfirm('Se eliminará tu configuración guardada y el panel volverá a la selección por defecto.', function () {
        gobPost(BASE + '&action=gobi_ia_panel_delete', {}, function (j) {
          if (j && j.ok !== false) recargar();
        });
      }, { title: 'Restablecer panel', okLabel: 'Restablecer' });
    }
  };
})();
</script>
<script data-fragment-script="go-ia-riesgos">
(function () {
  if (window.__goIaRiskInit) return; window.__goIaRiskInit = true;
  var BASE = 'router.php?view=gobi_ia_paneles&tab=riesgos';
  window.goIaRisk = {
    _reload: function () { if (window.gobReload) gobReload('#go-ia-riesgos-region'); },
    recalcular: function () {
      gobPost(BASE + '&action=gobi_ia_recalcular', {}, function (j) { if (j && j.ok !== false) goIaRisk._reload(); });
    },
    gestionar: function (id, tipo, obra) {
      gobConfirm('El riesgo de <strong>' + tipo + '</strong> de la obra <strong>' + obra + '</strong> se marcará como gestionado.', function () {
        gobPost(BASE + '&action=gobi_ia_riesgo_gestionar', { id: id }, function (j) { if (j && j.ok !== false) goIaRisk._reload(); });
      }, { danger: false, title: 'Marcar gestionado', okLabel: 'Gestionar' });
    },
    umbral: function (obraId, numero) {
      var inp = document.getElementById('go-umbral-' + obraId);
      if (!inp) return;
      gobPost(BASE + '&action=gobi_ia_umbral_save', { id: obraId, umbral: inp.value }, function (j) { if (j && j.ok !== false) goIaRisk._reload(); });
    }
  };
})();
</script>
<script data-fragment-script="go-ia-mercado">
(function () {
  if (window.__goIaMerInit) return; window.__goIaMerInit = true;
  window.goIaMer = {
    _ids: function () { return Array.from(document.querySelectorAll('.go-mer-check:checked')).map(function (c) { return c.value; }); },
    marcar: function (chk) {
      var ids = goIaMer._ids();
      if (ids.length > 4) { chk.checked = false; gobToast('Máximo 4 zonas en el comparador.', 'error'); ids = goIaMer._ids(); }
      var n = document.getElementById('go-mer-n'), b = document.getElementById('go-mer-btn');
      if (n) n.textContent = ids.length;
      if (b) b.disabled = ids.length < 2;
    },
    comparar: function () {
      var ids = goIaMer._ids();
      if (ids.length < 2) { gobToast('Marca al menos 2 zonas.', 'error'); return; }
      if (window.htmx) htmx.ajax('GET', 'router.php?view=gobi_ia_paneles&tab=mercado&partial=mercado_comparar&ids=' + ids.join(','), { target: '#go-ia-comp', swap: 'innerHTML' });
    }
  };
})();
</script>
