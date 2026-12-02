<?php
/**
 * CORECONS · IA y Analítica (obras_ia_paneles) — módulo único que consolida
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

require_once __DIR__ . '/../includes/ui.php';
require_once __DIR__ . '/../includes/engine.php';
require_once __DIR__ . '/../includes/export.php';
go_require('ver');

$flash = $module_action_result ?? null;
$tab   = (string)($_GET['tab'] ?? 'kpis');
if (!in_array($tab, ['kpis', 'riesgos', 'mercado', 'sentimiento'], true)) $tab = 'kpis';

// ── Fragmento independiente: comparador de zonas de mercado (no lleva chrome) ─
if (($_GET['partial'] ?? '') === 'mercado_comparar') {
    $demandas = go_demandas_mercado();
    $ids = array_values(array_filter(array_map('intval', explode(',', (string)($_GET['ids'] ?? '')))));
    $ids = array_slice($ids, 0, 4);
    if (count($ids) < 2) {
        echo '<div class="px-4 py-6 text-center text-secondary text-[12.5px]"><i data-lucide="git-compare" class="w-5 h-5 mx-auto mb-1.5 text-tertiary"></i>Marca entre 2 y 4 zonas de la tabla para compararlas.</div>';
        return;
    }
    $ph = implode(',', array_fill(0, count($ids), '?'));
    $st = $pdo->prepare("SELECT * FROM go_mercado WHERE id IN ($ph) ORDER BY precio_m2 DESC");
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
          <thead class="border-b border-secondary/15 text-tertiary"><tr>
            <th class="px-2 py-1.5 text-left font-semibold">Métrica</th>
            <?php foreach ($zonas as $z): ?><th class="px-2 py-1.5 text-right font-semibold"><?= s($z['zona']) ?><p class="text-[10px] font-normal"><?= s($z['region']) ?></p></th><?php endforeach; ?>
          </tr></thead>
          <tbody>
            <tr class="border-b border-secondary/10"><td class="px-2 py-2 font-semibold">Precio €/m²</td>
              <?php foreach ($zonas as $z): ?><td class="px-2 py-2 text-right font-bold" data-ds-accent="special" data-ds-accent-role="value"><?= go_money($z['precio_m2'], ' €/m²') ?></td><?php endforeach; ?></tr>
            <tr class="border-b border-secondary/10"><td class="px-2 py-2 font-semibold">Tendencia anual</td>
              <?php foreach ($zonas as $z): $t = (float)$z['tendencia_pct']; ?>
              <td class="px-2 py-2 text-right font-semibold" data-ds-accent="<?= $t >= 0 ? 'success' : 'danger' ?>" data-ds-accent-role="value"><?= ($t >= 0 ? '▲ +' : '▼ ') . number_format($t, 1, ',', '.') ?>%</td>
              <?php endforeach; ?></tr>
            <tr class="border-b border-secondary/10"><td class="px-2 py-2 font-semibold">Demanda</td>
              <?php foreach ($zonas as $z): ?><td class="px-2 py-2 text-right"><?= go_badge($demandas, $z['demanda']) ?></td><?php endforeach; ?></tr>
            <tr><td class="px-2 py-2 font-semibold">Dato a fecha</td>
              <?php foreach ($zonas as $z): ?><td class="px-2 py-2 text-right text-secondary"><?= s(go_date_es($z['fecha'])) ?></td><?php endforeach; ?></tr>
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
$tabsNav = go_tabs([
    'kpis'        => ['label' => 'Paneles', 'icon' => 'layout-dashboard', 'url' => go_qs(['tab' => 'kpis', 'partial' => null])],
    'riesgos'     => ['label' => 'Riesgos', 'icon' => 'siren', 'url' => go_qs(['tab' => 'riesgos', 'partial' => null])],
    'mercado'     => ['label' => 'Mercado', 'icon' => 'map', 'url' => go_qs(['tab' => 'mercado', 'partial' => null])],
    'sentimiento' => ['label' => 'Sentimiento', 'icon' => 'smile', 'url' => go_qs(['tab' => 'sentimiento', 'partial' => null])],
], $tab);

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
    $catalogo = go_widgets_disponibles();
    $userId   = go_current_user_id();

    $st = $pdo->prepare('SELECT * FROM go_paneles WHERE user_id = ? ORDER BY id LIMIT 1');
    $st->execute([$userId]);
    $panel = $st->fetch(PDO::FETCH_ASSOC) ?: null;

    $defecto = ['ventas_mes', 'pipeline_valor', 'avance_obras', 'costes_obra'];
    $widgets = $panel ? (json_decode((string)$panel['widgets_json'], true) ?: $defecto) : $defecto;
    $widgets = array_values(array_filter($widgets, fn($w) => isset($catalogo[$w])));
    if (!$widgets) $widgets = $defecto;
    $disponibles = array_diff_key($catalogo, array_flip($widgets));

    if (!function_exists('go_ia_widget_data')) {
        /**
         * Calcula el dato agregado de un widget del panel IA.
         * @return array{value:string,sub:string,color:string,chart:?array}
         */
        function go_ia_widget_data(PDO $pdo, string $key): array
        {
            $mes = date('Y-m');
            switch ($key) {
                case 'ventas_mes': {
                    $r = $pdo->query("SELECT COALESCE(SUM(pec),0) t, COUNT(*) n FROM go_presupuestos
                                       WHERE estado='aceptado' AND " . go_sql_month_expr($pdo, 'updated_at') . " = '$mes'")->fetch(PDO::FETCH_ASSOC);
                    return ['value' => go_money($r['t']), 'sub' => (int)$r['n'] . ' presupuesto(s) aceptados en ' . date('m/Y'), 'color' => 'emerald', 'chart' => null];
                }
                case 'pipeline_valor': {
                    $r = $pdo->query("SELECT COALESCE(SUM(importe_estimado),0) t, COUNT(*) n FROM go_oportunidades WHERE estado='abierta'")->fetch(PDO::FETCH_ASSOC);
                    return ['value' => go_money($r['t']), 'sub' => (int)$r['n'] . ' oportunidad(es) abiertas', 'color' => 'indigo', 'chart' => null];
                }
                case 'costes_obra': {
                    $obras = $pdo->query("SELECT id, numero, nombre FROM go_obras WHERE estado IN ('planificacion','ejecucion','parada') ORDER BY id")->fetchAll(PDO::FETCH_ASSOC);
                    $cats = []; $data = []; $total = 0.0;
                    foreach ($obras as $o) {
                        $c = go_coste_real_obra($pdo, (int)$o['id']);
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
                    return ['value' => go_money($total), 'sub' => 'coste real acumulado de ' . count($obras) . ' obra(s) activas', 'color' => 'violet', 'chart' => $chart];
                }
                case 'avance_obras': {
                    $r = $pdo->query("SELECT COALESCE(AVG(progreso_pct),0) a, COUNT(*) n FROM go_obras WHERE estado IN ('planificacion','ejecucion','parada')")->fetch(PDO::FETCH_ASSOC);
                    return ['value' => go_pct($r['a'], 1), 'sub' => 'progreso medio de ' . (int)$r['n'] . ' obra(s) activas', 'color' => 'sky', 'chart' => null, 'bar' => min(100, (float)$r['a'])];
                }
                case 'satisfaccion': {
                    $r = $pdo->query("SELECT COUNT(*) t, SUM(CASE WHEN sentimiento='positivo' THEN 1 ELSE 0 END) p,
                                              SUM(CASE WHEN sentimiento='negativo' THEN 1 ELSE 0 END) n FROM go_sentimientos")->fetch(PDO::FETCH_ASSOC);
                    $t = (int)$r['t'];
                    $pct = $t > 0 ? round((int)$r['p'] / $t * 100, 1) : 0.0;
                    return ['value' => go_pct($pct, 1), 'sub' => (int)$r['p'] . ' positivas · ' . (int)$r['n'] . ' negativas de ' . $t . ' opiniones', 'color' => $pct >= 60 ? 'emerald' : 'amber', 'chart' => null, 'bar' => $pct];
                }
                case 'presupuestos_ratio': {
                    $r = $pdo->query("SELECT SUM(CASE WHEN estado='aceptado' THEN 1 ELSE 0 END) a,
                                              SUM(CASE WHEN estado IN ('enviado','aceptado','rechazado','caducado') THEN 1 ELSE 0 END) e FROM go_presupuestos")->fetch(PDO::FETCH_ASSOC);
                    $e = (int)$r['e'];
                    $pct = $e > 0 ? round((int)$r['a'] / $e * 100, 1) : 0.0;
                    return ['value' => go_pct($pct, 1), 'sub' => (int)$r['a'] . ' aceptados de ' . $e . ' enviados', 'color' => 'indigo', 'chart' => null, 'bar' => $pct];
                }
                case 'tesoreria_neto': {
                    $r = $pdo->query("SELECT COALESCE(SUM(CASE WHEN tipo='pago' THEN -importe ELSE importe END),0) t, COUNT(*) n
                                        FROM go_tesoreria WHERE estado='previsto'
                                         AND date(fecha_prevista) BETWEEN " . go_sql_today($pdo) . " AND " . go_sql_date_add_days($pdo, 30) . "")->fetch(PDO::FETCH_ASSOC);
                    $t = (float)$r['t'];
                    return ['value' => go_money($t), 'sub' => 'cobros − pagos previstos a 30 días (' . (int)$r['n'] . ' mov.)', 'color' => $t >= 0 ? 'emerald' : 'red', 'chart' => null];
                }
                case 'incidencias_abiertas': {
                    $r = $pdo->query("SELECT SUM(CASE WHEN estado='abierta' THEN 1 ELSE 0 END) a,
                                              SUM(CASE WHEN estado='en_curso' THEN 1 ELSE 0 END) c FROM go_incidencias")->fetch(PDO::FETCH_ASSOC);
                    $n = (int)$r['a'] + (int)$r['c'];
                    return ['value' => (string)$n, 'sub' => (int)$r['a'] . ' abiertas · ' . (int)$r['c'] . ' en curso', 'color' => $n > 0 ? 'orange' : 'emerald', 'chart' => null];
                }
            }
            return ['value' => '—', 'sub' => 'Widget desconocido', 'color' => 'slate', 'chart' => null];
        }
    }

    $regionUrl = go_qs(['tab' => 'kpis', 'partial' => 'widgets']);
    ob_start(); ?>
    <div id="go-ia-widgets-region" data-url="<?= s($regionUrl) ?>"
         hx-get="<?= s($regionUrl) ?>" hx-trigger="every 60s" hx-target="this" hx-swap="outerHTML">
      <div class="flex items-center justify-between mb-2">
        <p class="text-[11px] text-secondary flex items-center gap-1.5">
          <i data-lucide="refresh-cw" class="w-3 h-3"></i>
          Datos en vivo · se actualizan automáticamente cada 60 segundos (última carga <?= date('H:i:s') ?>)
        </p>
        <p class="text-[11px] text-secondary"><?= count($widgets) ?> widget(s) activos</p>
      </div>
      <?php if (!$widgets): ?>
        <div class="bg-surface rounded-xl border border-dashed border-secondary/20 p-10 text-center text-secondary text-sm">
          <i data-lucide="layout-dashboard" class="w-6 h-6 mx-auto mb-2 text-tertiary"></i>
          El panel está vacío. Añade widgets desde el selector superior.
        </div>
      <?php endif; ?>
      <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-3">
        <?php foreach ($widgets as $i => $w):
            $meta = $catalogo[$w];
            $d = go_ia_widget_data($pdo, $w);
            $tone = go_badge_tone((string) $d['color']); ?>
        <div class="bg-surface rounded-xl border border-secondary/15 p-4 flex flex-col" data-widget="<?= s($w) ?>">
          <div class="flex items-start justify-between gap-2 mb-1">
            <p class="text-[12px] font-semibold text-primary flex items-center gap-1.5">
              <i data-lucide="<?= s($meta['icon']) ?>" data-ds-accent="<?= s($tone) ?>" data-ds-accent-role="text" class="w-3.5 h-3.5"></i><?= s($meta['label']) ?>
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
          <p class="text-2xl font-bold" data-ds-accent="<?= s($tone) ?>" data-ds-accent-role="value"><?= $d['value'] ?></p>
          <p class="text-[11px] text-secondary mt-0.5"><?= s($d['sub']) ?></p>
          <?php if (isset($d['bar'])): ?>
          <div data-ds-component="progress" data-ds-accent="<?= s($tone) ?>" class="mt-2 h-1.5 rounded-full bg-neutral overflow-hidden">
            <div data-ds-accent-role="indicator" class="h-full rounded-full" style="width:<?= (float)$d['bar'] ?>%"></div>
          </div>
          <?php endif; ?>
          <?php if ($d['chart']): ?>
          <div class="mt-2 -mx-1" data-crm-chart="echarts" data-chart-config="<?= s(json_encode($d['chart'])) ?>" style="min-height:170px"></div>
          <?php endif; ?>
        </div>
        <?php endforeach; ?>
      </div>
    </div>
    <?php
    $region = ob_get_clean();
    if ($partial === 'widgets') { echo $region; return; }

    ob_start(); ?>
    <!-- Selector de widgets del catálogo + restablecer -->
    <div class="bg-surface rounded-xl border border-secondary/15 p-3 mb-4 flex flex-wrap items-center gap-2">
      <p class="text-[11px] font-semibold uppercase tracking-wide text-tertiary mr-1">Añadir widget</p>
      <?php if (!$disponibles): ?>
        <span class="text-[12px] text-secondary">Todos los widgets del catálogo están en tu panel.</span>
      <?php endif; ?>
      <?php foreach ($disponibles as $k => $v): ?>
      <button type="button" onclick="goIaPanel.anadir('<?= s($k) ?>')"
              class="<?= s(ui_button_classes('secondary', 'sm')) ?>">
        <i data-lucide="plus" data-ds-accent="primary" data-ds-accent-role="text" class="w-3 h-3"></i><i data-lucide="<?= s($v['icon']) ?>" class="w-3.5 h-3.5 text-tertiary"></i><?= s($v['label']) ?>
      </button>
      <?php endforeach; ?>
      <div class="ml-auto">
        <button type="button" onclick="goIaPanel.restablecer()"
                class="<?= s(ui_button_classes('secondary', 'sm')) ?>">
          <i data-lucide="rotate-ccw" class="w-3 h-3"></i>Restablecer panel
        </button>
      </div>
    </div>
    <?php
    $filtersHtml = ob_get_clean();
    $headerActions = go_export_menu(go_qs(['tab' => 'kpis', 'action' => 'ia_panel_export']), [], 'Exportar panel');
}

// ════════════════════════════════════════════════════════════════════════════
// TAB: RIESGOS (Predicción de riesgos)
// ════════════════════════════════════════════════════════════════════════════
if ($tab === 'riesgos') {
    $urlFn = fn(array $over = [], array $remove = []) => go_qs(array_merge($over + ['tab' => 'riesgos', 'partial' => 'riesgos_table'], array_fill_keys($remove, null)));

    $tipos   = go_tipos_riesgo();
    $niveles = go_niveles_riesgo();
    $estados = go_estados_riesgo();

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
        $chips[] = ['k' => 'obra', 'label' => 'Obra: ' . go_obra_label($obraF)];
    }

    [$sortCol, $sortDir] = go_sort('prob', 'desc');
    $sortMap = ['obra' => 'o.numero', 'tipo' => 'r.tipo', 'nivel' => "CASE r.nivel WHEN 'alto' THEN 3 WHEN 'medio' THEN 2 ELSE 1 END", 'prob' => 'r.probabilidad', 'fecha' => 'r.created_at'];
    $orderBy = ($sortMap[$sortCol] ?? 'r.probabilidad') . ' ' . $sortDir;

    $st = $pdo->prepare("SELECT r.*, o.numero AS obra_numero, o.nombre AS obra_nombre FROM go_riesgos r
                         LEFT JOIN go_obras o ON o.id = r.obra_id WHERE $where ORDER BY $orderBy, r.id DESC");
    $st->execute($params);
    $rows = $st->fetchAll(PDO::FETCH_ASSOC);

    $kActivos = (int)$pdo->query("SELECT COUNT(*) FROM go_riesgos WHERE estado='activo'")->fetchColumn();
    $kAltos   = (int)$pdo->query("SELECT COUNT(*) FROM go_riesgos WHERE estado='activo' AND nivel='alto'")->fetchColumn();
    $kProb    = (float)$pdo->query("SELECT COALESCE(AVG(probabilidad),0) FROM go_riesgos WHERE estado='activo'")->fetchColumn();
    $kGest    = (int)$pdo->query("SELECT COUNT(*) FROM go_riesgos WHERE estado='gestionado'")->fetchColumn();

    $obrasActivas = $pdo->query("SELECT * FROM go_obras WHERE estado IN ('planificacion','ejecucion','parada') ORDER BY id")->fetchAll(PDO::FETCH_ASSOC);
    $activosMap = [];
    foreach ($pdo->query("SELECT * FROM go_riesgos WHERE estado='activo'")->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $activosMap[(int)$r['obra_id']][$r['tipo']] = $r;
    }
    $celda = ['bajo' => 'success', 'medio' => 'warning', 'alto' => 'danger'];

    ob_start(); ?>
    <div id="go-ia-riesgos-region" data-url="<?= s($urlFn()) ?>">
      <?= go_kpis([
          ['label' => 'Riesgos activos', 'value' => $kActivos, 'color' => 'orange', 'icon' => 'siren', 'url' => $urlFn(['est' => 'activo', 'tip' => null, 'obra' => null])],
          ['label' => 'Nivel alto', 'value' => $kAltos, 'color' => 'red', 'icon' => 'flame'],
          ['label' => 'Probabilidad media', 'value' => go_pct($kProb, 1), 'color' => 'violet', 'icon' => 'percent', 'sub' => 'sobre los riesgos activos'],
          ['label' => 'Gestionados', 'value' => $kGest, 'color' => 'emerald', 'icon' => 'shield-check', 'url' => $urlFn(['est' => 'gestionado', 'tip' => null, 'obra' => null])],
      ], '#go-ia-riesgos-region', 'outerHTML') ?>

      <?= go_tabs([
          'activo'     => ['label' => 'Activos', 'icon' => 'siren', 'count' => $kActivos, 'url' => $urlFn(['est' => 'activo'])],
          'gestionado' => ['label' => 'Gestionados', 'icon' => 'shield-check', 'count' => $kGest, 'url' => $urlFn(['est' => 'gestionado'])],
          'todos'      => ['label' => 'Todos', 'icon' => 'list', 'url' => $urlFn(['est' => 'todos'])],
      ], $est, '#go-ia-riesgos-region', 'outerHTML') ?>

      <?= go_chips($chips, $urlFn, '#go-ia-riesgos-region', go_qs(['tab' => 'riesgos', 'partial' => null, 'est' => null, 'tip' => null, 'obra' => null])) ?>

      <div class="grid grid-cols-1 xl:grid-cols-3 gap-4 mb-4">
        <!-- Mapa de calor obras × tipos -->
        <div class="bg-surface rounded-xl border border-secondary/15 p-4">
          <p class="text-[12.5px] font-semibold text-primary mb-2 flex items-center gap-1.5"><i data-lucide="grid-3x3" data-ds-accent="primary" data-ds-accent-role="text" class="w-3.5 h-3.5"></i>Mapa de calor de riesgos activos</p>
          <div class="overflow-x-auto"><table class="w-full text-[11.5px]">
            <thead><tr>
              <th class="px-2 py-1.5 text-left text-tertiary font-semibold">Obra</th>
              <?php foreach ($tipos as $tk => $tv): ?><th class="px-2 py-1.5 text-center text-tertiary font-semibold"><?= s($tv['label']) ?></th><?php endforeach; ?>
            </tr></thead>
            <tbody>
              <?php if (!$obrasActivas): ?><tr><td colspan="4" class="px-2 py-4 text-center text-secondary">No hay obras activas.</td></tr><?php endif; ?>
              <?php foreach ($obrasActivas as $o): ?>
              <tr>
                <td class="px-2 py-1.5 font-semibold whitespace-nowrap" title="<?= s($o['nombre']) ?>"><?= s($o['numero']) ?></td>
                <?php foreach ($tipos as $tk => $tv): $rg = $activosMap[(int)$o['id']][$tk] ?? null; ?>
                <td class="px-1 py-1 text-center">
                  <?php if ($rg): ?>
                  <?php $tone = $celda[$rg['nivel']] ?? $celda['medio']; ?>
                  <span data-ds-component="badge" data-ds-accent="<?= s($tone) ?>" data-ds-accent-role="badge" class="<?= s(ui_badge_classes($tone, 'soft', 'sm')) ?> w-full justify-center" title="<?= s($rg['descripcion']) ?>">
                    <?= s($niveles[$rg['nivel']]['label'] ?? $rg['nivel']) ?> · <?= number_format((float)$rg['probabilidad'], 0) ?>%
                  </span>
                  <?php else: ?>
                  <span class="<?= htmlspecialchars(ui_badge_classes('neutral', 'soft', 'sm'), ENT_QUOTES) ?> w-full justify-center">—</span>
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
        <div class="bg-surface rounded-xl border border-secondary/15 p-4 xl:col-span-2">
          <p class="text-[12.5px] font-semibold text-primary mb-2 flex items-center gap-1.5"><i data-lucide="sliders-horizontal" data-ds-accent="primary" data-ds-accent-role="text" class="w-3.5 h-3.5"></i>Umbral de desviación por obra</p>
          <div class="overflow-x-auto"><table class="w-full text-[12px]">
            <thead class="border-b border-secondary/15 text-tertiary"><tr>
              <th class="px-2 py-1.5 text-left font-semibold">Obra</th>
              <th class="px-2 py-1.5 text-right font-semibold">Baseline</th>
              <th class="px-2 py-1.5 text-right font-semibold">Coste real</th>
              <th class="px-2 py-1.5 text-right font-semibold">Desviación</th>
              <th class="px-2 py-1.5 text-center font-semibold">Umbral %</th>
            </tr></thead>
            <tbody>
              <?php foreach ($obrasActivas as $o): $d = go_desviacion_obra($pdo, $o);
                  $dTone = $d['estado'] === 'desviada' ? 'danger' : ($d['estado'] === 'riesgo' ? 'warning' : 'success'); ?>
              <tr class="border-b border-secondary/10">
                <td class="px-2 py-1.5 font-semibold whitespace-nowrap"><?= s($o['numero']) ?> <span class="text-secondary font-normal hidden md:inline">· <?= s(mb_substr($o['nombre'], 0, 34)) ?></span></td>
                <td class="px-2 py-1.5 text-right whitespace-nowrap"><?= go_money($d['baseline']) ?></td>
                <td class="px-2 py-1.5 text-right whitespace-nowrap"><?= go_money($d['real']) ?></td>
                <td class="px-2 py-1.5 text-right whitespace-nowrap font-semibold" data-ds-accent="<?= s($dTone) ?>" data-ds-accent-role="value"><?= $d['baseline'] > 0 ? (($d['pct'] > 0 ? '+' : '') . go_pct($d['pct'], 1)) : 'sin baseline' ?></td>
                <td class="px-2 py-1.5 text-center whitespace-nowrap">
                  <input type="text" value="<?= s(number_format((float)$o['umbral_desviacion_pct'], 1, ',', '')) ?>" id="go-umbral-<?= (int)$o['id'] ?>"
                         class="<?= s(ui_field_classes('text', 'sm', 'auto')) ?> w-16 text-right">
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
      <div class="bg-surface rounded-xl border border-secondary/15 overflow-hidden">
        <div class="overflow-x-auto"><table class="w-full text-[13px]">
          <thead class="bg-neutral/60 border-b border-secondary/15"><tr>
            <?= go_th('obra', 'Obra', $sortCol, $sortDir, $urlFn, '#go-ia-riesgos-region') ?>
            <?= go_th('tipo', 'Tipo', $sortCol, $sortDir, $urlFn, '#go-ia-riesgos-region') ?>
            <?= go_th('nivel', 'Nivel', $sortCol, $sortDir, $urlFn, '#go-ia-riesgos-region') ?>
            <?= go_th('prob', 'Probabilidad', $sortCol, $sortDir, $urlFn, '#go-ia-riesgos-region') ?>
            <?= go_th_plain('Descripción') ?>
            <?= go_th_plain('Recomendación') ?>
            <?= go_th('fecha', 'Detectado', $sortCol, $sortDir, $urlFn, '#go-ia-riesgos-region') ?>
            <?= go_th_plain('Acciones', 'right') ?>
          </tr></thead>
          <tbody>
            <?php if (!$rows) echo go_empty(8, 'No hay riesgos en este estado. Pulsa «Recalcular ahora» para reevaluar las reglas.', 'shield-check'); ?>
            <?php foreach ($rows as $r): $p = (float)$r['probabilidad'];
                $pTone = $p >= 70 ? 'danger' : ($p >= 45 ? 'warning' : 'success'); ?>
            <tr class="border-b border-secondary/10 hover:bg-neutral/30 align-top">
              <td class="px-3 py-2 font-semibold whitespace-nowrap"><?= s($r['obra_numero'] ?? ('#' . $r['obra_id'])) ?><p class="text-[10.5px] text-secondary font-normal"><?= s(mb_substr((string)$r['obra_nombre'], 0, 30)) ?></p></td>
              <td class="px-3 py-2"><?= go_badge($tipos, $r['tipo']) ?></td>
              <td class="px-3 py-2"><?= go_badge($niveles, $r['nivel']) ?></td>
              <td class="px-3 py-2 min-w-[110px]">
                <div class="flex items-center gap-1.5">
                  <div data-ds-component="progress" data-ds-accent="<?= s($pTone) ?>" class="flex-1 h-1.5 rounded-full bg-neutral overflow-hidden"><div data-ds-accent-role="indicator" class="h-full rounded-full" style="width:<?= min(100, $p) ?>%"></div></div>
                  <span class="text-[11.5px] font-semibold"><?= number_format($p, 0) ?>%</span>
                </div>
              </td>
              <td class="px-3 py-2 text-[12px] max-w-[260px]"><?= s($r['descripcion']) ?></td>
              <td class="px-3 py-2 text-[12px] text-secondary max-w-[260px]"><?= s((string)$r['recomendacion']) ?></td>
              <td class="px-3 py-2 text-secondary whitespace-nowrap"><?= s(go_ago($r['created_at'])) ?></td>
              <td class="px-3 py-2 text-right whitespace-nowrap">
                <?php if ($r['estado'] === 'activo'): ?>
                <button type="button" onclick="goIaRisk.gestionar(<?= (int)$r['id'] ?>,'<?= s($tipos[$r['tipo']]['label'] ?? $r['tipo']) ?>','<?= s($r['obra_numero'] ?? '') ?>')"
                        class="<?= s(ui_button_classes('secondary', 'sm')) ?>">
                  <i data-lucide="check" class="w-3 h-3"></i>Marcar gestionado
                </button>
                <?php else: ?>
                <span class="text-[11px] text-secondary"><?= $r['gestionado_at'] ? 'Gestionado ' . s(go_ago($r['gestionado_at'])) : go_badge($estados, $r['estado']) ?></span>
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
    <form hx-get="router.php" hx-target="#go-ia-riesgos-region" hx-swap="outerHTML"
          hx-trigger="submit, change" class="flex flex-wrap items-center gap-2 mb-3">
      <input type="hidden" name="view" value="obras_ia_paneles">
      <input type="hidden" name="tab" value="riesgos">
      <input type="hidden" name="partial" value="riesgos_table">
      <input type="hidden" name="est" value="<?= s($est) ?>">
      <select name="tip" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
        <option value="">Todos los tipos</option>
        <?php foreach ($tipos as $k => $v): ?><option value="<?= $k ?>" <?= $tip === $k ? 'selected' : '' ?>><?= s($v['label']) ?></option><?php endforeach; ?>
      </select>
      <select name="obra" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
        <option value="0">Todas las obras</option>
        <?php foreach (go_obras_options(false) as $id => $lbl): ?><option value="<?= (int)$id ?>" <?= $obraF === (int)$id ? 'selected' : '' ?>><?= s($lbl) ?></option><?php endforeach; ?>
      </select>
    </form>
    <?php
    $filtersHtml = ob_get_clean();
    $headerActions = '<button type="button" onclick="goIaRisk.recalcular()" class="' . s(ui_button_classes('primary', 'sm')) . '"><i data-lucide="refresh-cw" class="w-3.5 h-3.5"></i>Recalcular ahora</button>'
        . '<form method="POST" action="' . s(go_qs(['tab' => 'riesgos', 'action' => 'ia_informe'])) . '" hx-boost="false" target="_blank" class="inline"><button class="' . s(ui_button_classes('secondary', 'sm')) . '"><i data-lucide="file-text" class="w-3.5 h-3.5"></i>Informe de salud financiera</button></form>'
        . go_export_menu(go_qs(['tab' => 'riesgos', 'action' => 'ia_riesgo_export']), ['est' => $est]);
}

// ════════════════════════════════════════════════════════════════════════════
// TAB: MERCADO (Datos de mercado)
// ════════════════════════════════════════════════════════════════════════════
if ($tab === 'mercado') {
    $demandas = go_demandas_mercado();
    $urlFn = fn(array $over = [], array $remove = []) => go_qs(array_merge($over + ['tab' => 'mercado', 'partial' => 'mercado_table'], array_fill_keys($remove, null)));

    $regiones = $pdo->query('SELECT DISTINCT region FROM go_mercado ORDER BY region')->fetchAll(PDO::FETCH_COLUMN);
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

    [$sortCol, $sortDir] = go_sort('precio', 'desc');
    $sortMap = ['region' => 'region', 'zona' => 'zona', 'precio' => 'precio_m2', 'tend' => 'tendencia_pct', 'dem' => "CASE demanda WHEN 'alta' THEN 3 WHEN 'media' THEN 2 ELSE 1 END"];
    $orderBy = ($sortMap[$sortCol] ?? 'precio_m2') . ' ' . $sortDir;

    $st = $pdo->prepare("SELECT * FROM go_mercado WHERE $where ORDER BY $orderBy, id");
    $st->execute($params);
    $rows = $st->fetchAll(PDO::FETCH_ASSOC);

    $n = count($rows);
    $pMedio = $n ? array_sum(array_map(fn($r) => (float)$r['precio_m2'], $rows)) / $n : 0.0;
    $tMedia = $n ? array_sum(array_map(fn($r) => (float)$r['tendencia_pct'], $rows)) / $n : 0.0;
    $nAlta  = count(array_filter($rows, fn($r) => $r['demanda'] === 'alta'));

    ob_start(); ?>
    <div id="go-ia-mercado-region" data-url="<?= s($urlFn()) ?>">
      <?= go_kpis([
          ['label' => 'Zonas monitorizadas', 'value' => $n, 'color' => 'indigo', 'icon' => 'map'],
          ['label' => 'Precio medio', 'value' => go_money($pMedio, ' €/m²'), 'color' => 'violet', 'icon' => 'euro'],
          ['label' => 'Tendencia media', 'value' => ($tMedia >= 0 ? '+' : '') . number_format($tMedia, 1, ',', '.') . '%', 'color' => $tMedia >= 0 ? 'emerald' : 'red', 'icon' => $tMedia >= 0 ? 'trending-up' : 'trending-down'],
          ['label' => 'Zonas con demanda alta', 'value' => $nAlta, 'color' => 'emerald', 'icon' => 'flame', 'url' => $urlFn(['dem' => 'alta'])],
      ], '#go-ia-mercado-region', 'outerHTML') ?>

      <?= go_chips($chips, $urlFn, '#go-ia-mercado-region', go_qs(['tab' => 'mercado', 'partial' => null, 'reg' => null, 'dem' => null])) ?>

      <div class="bg-surface rounded-xl border border-secondary/15 overflow-hidden">
        <div class="overflow-x-auto"><table class="w-full text-[13px]">
          <thead class="bg-neutral/60 border-b border-secondary/15"><tr>
            <th class="px-3 py-2 w-8 text-left" title="Marcar para comparar"><i data-lucide="git-compare" class="w-3.5 h-3.5 text-tertiary"></i></th>
            <?= go_th('region', 'Región', $sortCol, $sortDir, $urlFn, '#go-ia-mercado-region') ?>
            <?= go_th('zona', 'Zona', $sortCol, $sortDir, $urlFn, '#go-ia-mercado-region') ?>
            <?= go_th('precio', 'Precio €/m²', $sortCol, $sortDir, $urlFn, '#go-ia-mercado-region') ?>
            <?= go_th('tend', 'Tendencia anual', $sortCol, $sortDir, $urlFn, '#go-ia-mercado-region') ?>
            <?= go_th('dem', 'Demanda', $sortCol, $sortDir, $urlFn, '#go-ia-mercado-region') ?>
            <?= go_th_plain('Dato a fecha') ?>
          </tr></thead>
          <tbody>
            <?php if (!$rows) echo go_empty(7, 'No hay zonas de mercado que coincidan con los filtros.'); ?>
            <?php foreach ($rows as $r): $t = (float)$r['tendencia_pct']; ?>
            <tr class="border-b border-secondary/10 hover:bg-neutral/30">
              <td class="px-3 py-2"><input type="checkbox" class="go-mer-check <?= s(ui_field_classes('choice', 'sm', 'auto')) ?>" value="<?= (int)$r['id'] ?>" onchange="goIaMer.marcar(this)"></td>
              <td class="px-3 py-2 text-secondary"><?= s($r['region']) ?></td>
              <td class="px-3 py-2 font-semibold"><?= s($r['zona']) ?></td>
              <td class="px-3 py-2 font-bold whitespace-nowrap" data-ds-accent="special" data-ds-accent-role="value"><?= go_money($r['precio_m2'], ' €/m²') ?></td>
              <td class="px-3 py-2 whitespace-nowrap font-semibold" data-ds-accent="<?= $t >= 0 ? 'success' : 'danger' ?>" data-ds-accent-role="value">
                <i data-lucide="<?= $t >= 0 ? 'arrow-up-right' : 'arrow-down-right' ?>" class="w-3.5 h-3.5 inline align-[-2px]"></i>
                <?= ($t >= 0 ? '+' : '') . number_format($t, 1, ',', '.') ?>%
              </td>
              <td class="px-3 py-2"><?= go_badge($demandas, $r['demanda']) ?></td>
              <td class="px-3 py-2 text-secondary whitespace-nowrap"><?= s(go_date_es($r['fecha'])) ?></td>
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
    <div data-ds-tone="warning" class="flex items-start gap-2.5 px-3.5 py-2.5 rounded-xl bg-surface border border-secondary/15 text-[12.5px] mb-4">
      <i data-lucide="triangle-alert" data-ds-accent="warning" data-ds-accent-role="text" class="w-4 h-4 shrink-0 mt-0.5"></i>
      <p><strong>Fuente externa simulada en el entorno de demostración.</strong> Los precios, tendencias y niveles de demanda son datos de ejemplo sembrados; en producción se alimentarían de un proveedor de datos inmobiliarios real.</p>
    </div>

    <form hx-get="router.php" hx-target="#go-ia-mercado-region" hx-swap="outerHTML"
          hx-trigger="submit, change" class="flex flex-wrap items-center gap-2 mb-3">
      <input type="hidden" name="view" value="obras_ia_paneles">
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

    <!-- Comparador de zonas -->
    <div class="bg-surface rounded-xl border border-secondary/15 mb-4 overflow-hidden">
      <div class="flex flex-wrap items-center gap-2 px-4 py-2.5 border-b border-secondary/10 bg-neutral/60">
        <p class="text-[12.5px] font-semibold text-primary flex items-center gap-1.5"><i data-lucide="git-compare" data-ds-accent="primary" data-ds-accent-role="text" class="w-3.5 h-3.5"></i>Comparador de zonas</p>
        <p class="text-[11px] text-secondary">Marca de 2 a 4 zonas en la tabla y pulsa comparar.</p>
        <button type="button" id="go-mer-btn" onclick="goIaMer.comparar()" disabled
                class="ml-auto <?= s(ui_button_classes('primary', 'sm')) ?> disabled:opacity-40 disabled:cursor-not-allowed">
          <i data-lucide="bar-chart-3" class="w-3.5 h-3.5"></i>Comparar (<span id="go-mer-n">0</span>)
        </button>
      </div>
      <div id="go-ia-comp">
        <div class="px-4 py-6 text-center text-secondary text-[12.5px]"><i data-lucide="git-compare" class="w-5 h-5 mx-auto mb-1.5 text-tertiary"></i>Marca entre 2 y 4 zonas de la tabla para compararlas.</div>
      </div>
    </div>
    <?php
    $filtersHtml = ob_get_clean();
    $headerActions = go_export_menu(go_qs(['tab' => 'mercado', 'action' => 'ia_mercado_export']), ['reg' => $reg, 'dem' => $dem]);
}

// ════════════════════════════════════════════════════════════════════════════
// TAB: SENTIMIENTO (Análisis de sentimiento)
// ════════════════════════════════════════════════════════════════════════════
if ($tab === 'sentimiento') {
    $urlFn = fn(array $over = [], array $remove = []) => go_qs(array_merge($over + ['tab' => 'sentimiento', 'partial' => 'sent_table'], array_fill_keys($remove, null)));

    $cats  = go_sentimientos_cat();
    $temas = go_temas_sentimiento();

    $union = "SELECT s.id, s.entity_type AS origen, s.client_id, s.texto, s.sentimiento, s.tema, s.fecha
                FROM go_sentimientos s
              UNION ALL
              SELECT i.id + 1000000, 'interaccion', i.client_id,
                     COALESCE(NULLIF(i.detalle,''), i.titulo), i.sentimiento, NULL,
                     COALESCE(i.fecha, date(i.created_at))
                FROM go_interacciones i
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

    [$sortCol, $sortDir] = go_sort('fecha', 'desc');
    $sortMap = ['fecha' => 'c.fecha', 'sent' => 'c.sentimiento', 'origen' => 'c.origen'];
    $orderBy = ($sortMap[$sortCol] ?? 'c.fecha') . ' ' . $sortDir;

    $perPage = go_per_page();
    $stc = $pdo->prepare("SELECT COUNT(*) FROM ($union) c WHERE $where");
    $stc->execute($params);
    $total = (int)$stc->fetchColumn();
    [$page, $lastPage, $offset] = go_paginate($total, $perPage);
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
    foreach ($pdo->query("SELECT " . go_sql_month_expr($pdo, 'c.fecha') . " m, c.sentimiento sk, COUNT(*) n FROM ($union) c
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
                            FROM go_sentimientos WHERE tema IS NOT NULL GROUP BY tema ORDER BY n DESC") as $r) {
        $temaCounts[$r['tema']] = ['n' => (int)$r['n'], 'neg' => (int)$r['neg']];
    }

    ob_start(); ?>
    <div id="go-ia-sent-region" data-url="<?= s($urlFn()) ?>">
      <?= go_kpis([
          ['label' => 'Opiniones analizadas', 'value' => $tot, 'color' => 'indigo', 'icon' => 'message-square-text', 'sub' => 'encuestas, emails e interacciones'],
          ['label' => 'Positivas', 'value' => go_pct($pctOf($rep['positivo']), 1), 'color' => 'emerald', 'icon' => 'smile', 'sub' => $rep['positivo'] . ' registro(s)', 'url' => $urlFn(['sent' => 'positivo', 'p' => 1])],
          ['label' => 'Negativas', 'value' => go_pct($pctOf($rep['negativo']), 1), 'color' => 'red', 'icon' => 'frown', 'sub' => $rep['negativo'] . ' registro(s)', 'url' => $urlFn(['sent' => 'negativo', 'p' => 1])],
          ['label' => 'Neutrales', 'value' => go_pct($pctOf($rep['neutral']), 1), 'color' => 'slate', 'icon' => 'meh', 'sub' => $rep['neutral'] . ' registro(s)', 'url' => $urlFn(['sent' => 'neutral', 'p' => 1])],
      ], '#go-ia-sent-region', 'outerHTML') ?>

      <div class="grid grid-cols-1 xl:grid-cols-3 gap-4 mb-4">
        <div class="bg-surface rounded-xl border border-secondary/15 p-4 xl:col-span-2">
          <p class="text-[12.5px] font-semibold text-primary mb-1 flex items-center gap-1.5"><i data-lucide="chart-line" data-ds-accent="primary" data-ds-accent-role="text" class="w-3.5 h-3.5"></i>Tendencia temporal (opiniones por mes)</p>
          <?php if ($mesesCat): ?>
          <div data-crm-chart="echarts" data-chart-config="<?= s(json_encode($chartCfg)) ?>" style="min-height:220px"></div>
          <?php else: ?>
          <p class="text-[12px] text-secondary py-8 text-center">Aún no hay opiniones con fecha para dibujar la tendencia.</p>
          <?php endif; ?>
        </div>
        <div class="bg-surface rounded-xl border border-secondary/15 p-4">
          <p class="text-[12.5px] font-semibold text-primary mb-2 flex items-center gap-1.5"><i data-lucide="tags" data-ds-accent="primary" data-ds-accent-role="text" class="w-3.5 h-3.5"></i>Temas recurrentes</p>
          <?php if (!$temaCounts): ?><p class="text-[12px] text-secondary">Sin temas clasificados todavía.</p><?php endif; ?>
          <div class="space-y-1.5">
            <?php $maxT = $temaCounts ? max(array_column($temaCounts, 'n')) : 1; ?>
            <?php foreach ($temaCounts as $tk => $tc): $tv = $temas[$tk] ?? ['label' => $tk, 'color' => 'slate']; ?>
            <a href="#" hx-get="<?= s($urlFn(['tema' => $tk, 'p' => 1])) ?>" hx-target="#go-ia-sent-region" hx-swap="outerHTML"
               class="flex items-center gap-2 group">
              <span class="w-20 shrink-0"><?= go_badge($temas, $tk) ?></span>
              <span data-ds-component="progress" data-ds-accent="<?= s(go_badge_tone((string) $tv['color'])) ?>" class="flex-1 h-2 overflow-hidden bg-neutral">
                <span data-ds-accent-role="indicator" class="block h-full rounded-full" style="width:<?= round($tc['n'] / max(1, $maxT) * 100) ?>%"></span>
              </span>
              <span class="text-[11.5px] font-semibold text-primary w-8 text-right"><?= $tc['n'] ?></span>
              <span class="text-[10.5px] text-secondary w-14"><?= $tc['neg'] ?> neg.</span>
            </a>
            <?php endforeach; ?>
          </div>
          <p class="text-[10.5px] text-secondary mt-3">El tema procede de la clasificación por léxico ya sembrada; las interacciones del timeline solo aportan polaridad.</p>
        </div>
      </div>

      <?= go_chips($chips, $urlFn, '#go-ia-sent-region', go_qs(['tab' => 'sentimiento', 'partial' => null, 'sent' => null, 'tema' => null, 'q' => null])) ?>

      <div class="bg-surface rounded-xl border border-secondary/15 overflow-hidden">
        <div class="overflow-x-auto"><table class="w-full text-[13px]">
          <thead class="bg-neutral/60 border-b border-secondary/15"><tr>
            <?= go_th('fecha', 'Fecha', $sortCol, $sortDir, $urlFn, '#go-ia-sent-region') ?>
            <?= go_th_plain('Cliente') ?>
            <?= go_th('origen', 'Origen', $sortCol, $sortDir, $urlFn, '#go-ia-sent-region') ?>
            <?= go_th_plain('Texto de la comunicación') ?>
            <?= go_th('sent', 'Sentimiento', $sortCol, $sortDir, $urlFn, '#go-ia-sent-region') ?>
            <?= go_th_plain('Tema') ?>
          </tr></thead>
          <tbody>
            <?php if (!$rows) echo go_empty(6, 'No hay comunicaciones que coincidan con los filtros.'); ?>
            <?php foreach ($rows as $r): ?>
            <tr class="border-b border-secondary/10 hover:bg-neutral/30 align-top">
              <td class="px-3 py-2 text-secondary whitespace-nowrap"><?= s(go_date_es($r['fecha'])) ?></td>
              <td class="px-3 py-2 whitespace-nowrap"><?= $r['client_id'] ? s(go_client_name((int)$r['client_id'])) : '<span class="text-secondary">—</span>' ?></td>
              <td class="px-3 py-2"><span class="<?= htmlspecialchars(ui_badge_classes('neutral', 'soft', 'sm'), ENT_QUOTES) ?>"><?= s($r['origen']) ?></span></td>
              <td class="px-3 py-2 text-[12.5px] max-w-[420px]"><?= s($r['texto']) ?></td>
              <td class="px-3 py-2"><?= go_badge($cats, $r['sentimiento']) ?></td>
              <td class="px-3 py-2"><?= $r['tema'] ? go_badge($temas, $r['tema']) : '<span class="text-secondary text-xs">—</span>' ?></td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table></div>
        <?= go_pagination($total, $page, $lastPage, $offset, $perPage, $urlFn, '#go-ia-sent-region', 'comunicaciones') ?>
      </div>
    </div>
    <?php
    $region = ob_get_clean();
    if ($partial === 'sent_table') { echo $region; return; }

    ob_start(); ?>
    <form hx-get="router.php" hx-target="#go-ia-sent-region" hx-swap="outerHTML"
          hx-trigger="submit, change, input changed delay:350ms from:find input[name=q]"
          class="flex flex-wrap items-center gap-2 mb-3">
      <input type="hidden" name="view" value="obras_ia_paneles">
      <input type="hidden" name="tab" value="sentimiento">
      <input type="hidden" name="partial" value="sent_table">
      <input name="q" value="<?= s($q) ?>" placeholder="Buscar en el texto…" class="<?= s(ui_field_classes('text', 'sm', 'auto')) ?> min-w-[190px]">
      <select name="sent" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
        <option value="">Todo sentimiento</option>
        <?php foreach ($cats as $k => $v): ?><option value="<?= $k ?>" <?= $sent === $k ? 'selected' : '' ?>><?= s($v['label']) ?></option><?php endforeach; ?>
      </select>
      <select name="tema" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
        <option value="">Todos los temas</option>
        <?php foreach ($temas as $k => $v): ?><option value="<?= $k ?>" <?= $tema === $k ? 'selected' : '' ?>><?= s($v['label']) ?></option><?php endforeach; ?>
      </select>
    </form>
    <?php
    $filtersHtml = ob_get_clean();
    $headerActions = go_export_menu(go_qs(['tab' => 'sentimiento', 'action' => 'ia_sent_export']), ['sent' => $sent, 'tema' => $tema, 'q' => $q]);
}
?>
<div data-module-root="crm_gestion_obras" x-data>
  <?= go_flash_toast($flash) ?><?= go_saved_toast() ?>
  <?= go_page_header($hIcon, $hTitle, $hSub, $headerActions) ?>
  <?= $tabsNav ?>
  <?= $filtersHtml ?>
  <?= $region ?>
</div>
<?= go_shared_js() ?>
<script data-fragment-script="go-ia-paneles">
(function () {
  if (window.__goIaPanelInit) return; window.__goIaPanelInit = true;
  var BASE = 'router.php?view=obras_ia_paneles&tab=kpis';
  function ordenActual() {
    return Array.from(document.querySelectorAll('#go-ia-widgets-region [data-widget]'))
                .map(function (el) { return el.getAttribute('data-widget'); });
  }
  function recargar() {
    if (window.htmx) htmx.ajax('GET', BASE, { target: '#main-content', swap: 'innerHTML' });
    else location.href = BASE;
  }
  function guardar(widgets, cb) {
    goPost(BASE + '&action=ia_panel_save', { widgets: widgets }, function (j) {
      if (j && j.ok !== false) { if (cb) cb(); recargar(); }
    });
  }
  window.goIaPanel = {
    move: function (key, dir) {
      var o = ordenActual(), i = o.indexOf(key), j = i + dir;
      if (i < 0 || j < 0 || j >= o.length) return;
      var tmp = o[i]; o[i] = o[j]; o[j] = tmp;
      guardar(o);
    },
    anadir: function (key) { var o = ordenActual(); if (o.indexOf(key) === -1) o.push(key); guardar(o); },
    quitar: function (key, label) {
      goConfirm('Se quitará el widget <strong>' + label + '</strong> de tu panel (podrás volver a añadirlo).', function () {
        guardar(ordenActual().filter(function (w) { return w !== key; }));
      }, { danger: false, title: 'Quitar widget', okLabel: 'Quitar' });
    },
    restablecer: function () {
      goConfirm('Se eliminará tu configuración guardada y el panel volverá a la selección por defecto.', function () {
        goPost(BASE + '&action=ia_panel_delete', {}, function (j) {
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
  var BASE = 'router.php?view=obras_ia_paneles&tab=riesgos';
  window.goIaRisk = {
    _reload: function () { if (window.goReload) goReload('#go-ia-riesgos-region'); },
    recalcular: function () {
      goPost(BASE + '&action=ia_recalcular', {}, function (j) { if (j && j.ok !== false) goIaRisk._reload(); });
    },
    gestionar: function (id, tipo, obra) {
      goConfirm('El riesgo de <strong>' + tipo + '</strong> de la obra <strong>' + obra + '</strong> se marcará como gestionado.', function () {
        goPost(BASE + '&action=ia_riesgo_gestionar', { id: id }, function (j) { if (j && j.ok !== false) goIaRisk._reload(); });
      }, { danger: false, title: 'Marcar gestionado', okLabel: 'Gestionar' });
    },
    umbral: function (obraId, numero) {
      var inp = document.getElementById('go-umbral-' + obraId);
      if (!inp) return;
      goPost(BASE + '&action=ia_umbral_save', { id: obraId, umbral: inp.value }, function (j) { if (j && j.ok !== false) goIaRisk._reload(); });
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
      if (ids.length > 4) { chk.checked = false; goToast('Máximo 4 zonas en el comparador.', 'error'); ids = goIaMer._ids(); }
      var n = document.getElementById('go-mer-n'), b = document.getElementById('go-mer-btn');
      if (n) n.textContent = ids.length;
      if (b) b.disabled = ids.length < 2;
    },
    comparar: function () {
      var ids = goIaMer._ids();
      if (ids.length < 2) { goToast('Marca al menos 2 zonas.', 'error'); return; }
      if (window.htmx) htmx.ajax('GET', 'router.php?view=obras_ia_paneles&tab=mercado&partial=mercado_comparar&ids=' + ids.join(','), { target: '#go-ia-comp', swap: 'innerHTML' });
    }
  };
})();
</script>
