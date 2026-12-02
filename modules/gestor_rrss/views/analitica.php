<?php
// views/analitica.php — vista rrss_analitica: dos modos, AGENCIA (todo por
// cliente, sin mezclar) y MARCA (marca activa). Cálculos en includes/analytics.php.

require_once dirname(__DIR__) . '/includes/helpers.php';
require_once dirname(__DIR__) . '/includes/ui.php';
require_once dirname(__DIR__) . '/includes/formats.php';
require_once dirname(__DIR__) . '/includes/analytics.php';

/** @var PDO $pdo */
$pdo = $pdo ?? ($GLOBALS['pdo'] ?? null);
$grMarcaActiva = gr_active_brand($pdo);
$grModo = (string) ($_GET['modo'] ?? ($grMarcaActiva ? 'marca' : 'agencia'));
if (!in_array($grModo, ['agencia', 'marca'], true)) { $grModo = 'agencia'; }

$grMarca = gr_shell_open($pdo, ['active' => 'rrss_analitica', 'require_brand' => $grModo === 'marca']);
if ($grMarca === false) { return; }
$grP = $grMarca['color_primario'] ?? '#4f46e5';

$grPer = gr_ana_periodo($_GET);
$grGran = (string) ($_GET['gran'] ?? 'dia');
if (!in_array($grGran, ['dia', 'semana', 'mes'], true)) { $grGran = 'dia'; }
$grPlat = (string) ($_GET['plataforma'] ?? '');
$grQs = ['view' => 'rrss_analitica', 'modo' => $grModo, 'periodo' => $grPer['periodo'],
         'desde' => $grPer['desde'], 'hasta' => $grPer['hasta'], 'gran' => $grGran, 'plataforma' => $grPlat];
?>
<?php
    $moduleHeroKey = 'default';
    $moduleHeroTitle = 'Redes · Analítica';
    $moduleHeroDescription = 'Gestión operativa de Redes · Analítica.';
    $moduleHeroActionsHtml = '';
    include __DIR__ . '/../../../views/partials/module_hero.php';
?>

<div class="flex justify-end mb-2"><?= gr_guide_button('analitica') ?></div>

<!-- Barra de filtros -->
<form id="gr-ana-filtros" method="get" class="rounded-2xl border bg-white p-3 mb-4" style="display:flex;flex-wrap:wrap;gap:10px;align-items:end" hx-get="router.php" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true">
    <input type="hidden" name="view" value="rrss_analitica">
    <div>
        <label class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?>" style="color:#64748b">Ámbito</label>
        <select name="modo" class="<?= htmlspecialchars(ui_field_classes('select', 'md', 'auto'), ENT_QUOTES) ?>" onchange="this.form.submit()">
            <option value="agencia"<?= $grModo === 'agencia' ? ' selected' : '' ?>>Agencia (todos los clientes)</option>
            <option value="marca"<?= $grModo === 'marca' ? ' selected' : '' ?>>Marca activa<?= $grMarcaActiva ? ' · ' . s($grMarcaActiva['nombre']) : '' ?></option>
        </select>
    </div>
    <div>
        <label class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?>" style="color:#64748b">Periodo</label>
        <select name="periodo" class="<?= htmlspecialchars(ui_field_classes('select', 'md', 'auto'), ENT_QUOTES) ?>" onchange="this.form.submit()">
            <?php foreach (['hoy' => 'Hoy', '7d' => '7 días', '30d' => '30 días', '90d' => '90 días',
                            'anio' => '12 meses', 'rango' => 'Rango…'] as $k => $v): ?>
                <option value="<?= s($k) ?>"<?= $grPer['periodo'] === $k ? ' selected' : '' ?>><?= s($v) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <?php if ($grPer['periodo'] === 'rango'): ?>
        <div><label class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?>" style="color:#64748b">Desde</label>
            <input type="date" name="desde" value="<?= s($grPer['desde']) ?>" class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?>"></div>
        <div><label class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?>" style="color:#64748b">Hasta</label>
            <input type="date" name="hasta" value="<?= s($grPer['hasta']) ?>" class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?>"></div>
    <?php endif; ?>
    <div>
        <label class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?>" style="color:#64748b">Agrupar por</label>
        <select name="gran" class="<?= htmlspecialchars(ui_field_classes('select', 'md', 'auto'), ENT_QUOTES) ?>" onchange="this.form.submit()">
            <option value="dia"<?= $grGran === 'dia' ? ' selected' : '' ?>>Día</option>
            <option value="semana"<?= $grGran === 'semana' ? ' selected' : '' ?>>Semana</option>
            <option value="mes"<?= $grGran === 'mes' ? ' selected' : '' ?>>Mes</option>
        </select>
    </div>
    <?php if ($grModo === 'marca'): ?>
        <div>
            <label class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?>" style="color:#64748b">Plataforma</label>
            <select name="plataforma" class="<?= htmlspecialchars(ui_field_classes('select', 'md', 'auto'), ENT_QUOTES) ?>" onchange="this.form.submit()">
                <option value="">Todas</option>
                <?php foreach (gr_platforms() as $k => $pl): ?>
                    <option value="<?= s($k) ?>"<?= $grPlat === $k ? ' selected' : '' ?>><?= s($pl['nombre']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
    <?php endif; ?>
    <button type="submit" class="rounded-lg px-4 py-2 text-sm text-white" style="background:<?= s($grP) ?>">Aplicar</button>
    <div style="margin-left:auto;display:flex;gap:6px">
        <?php foreach (['xlsx' => ['Excel', 'file-spreadsheet'], 'csv' => ['CSV', 'file-text'], 'pdf' => ['Informe', 'file-down']] as $f => [$lbl, $ico]): ?>
            <a href="router.php?<?= s(http_build_query(array_merge($grQs, ['action' => 'ana_export', 'formato' => $f]))) ?>"
               hx-boost="false" target="_blank"
               class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?> inline-flex items-center gap-1.5" style="color:#334155">
                <i data-lucide="<?= s($ico) ?>" style="width:14px;height:14px"></i><?= s($lbl) ?>
            </a>
        <?php endforeach; ?>
    </div>
</form>

<?php if ($grModo === 'agencia'):
    $ag = gr_ana_agencia($pdo, $grPer['desde'], $grPer['hasta']);
    $t = $ag['totales'];
    $nClientes = count($ag['clientes']);

    $kpis = [
        ['Clientes', $nClientes, 'building-2', '#4f46e5'],
        ['Marcas', $t['marcas'], 'sparkles', '#0ea5e9'],
        ['Cuentas conectadas', $t['cuentas_ok'], 'plug-zap', '#16a34a'],
        ['Cuentas expiradas', $t['cuentas_exp'], 'alert-triangle', $t['cuentas_exp'] > 0 ? '#dc2626' : '#94a3b8'],
        ['Publicaciones', $t['publicados'], 'send', '#4338ca'],
        ['Sin responder', $t['pendientes'], 'inbox', $t['pendientes'] > 0 ? '#d97706' : '#94a3b8'],
        ['Alertas', count($ag['alertas']), 'bell-ring', count($ag['alertas']) > 0 ? '#dc2626' : '#94a3b8'],
    ];

    $barCli = ['chart' => ['type' => 'bar', 'height' => 300, 'toolbar' => ['show' => false]],
               'plotOptions' => ['bar' => ['distributed' => true, 'borderRadius' => 6, 'horizontal' => count($ag['clientes']) > 6]],
               'legend' => ['show' => false],
               'series' => [['name' => 'Publicaciones', 'data' => array_map(static fn($c) => (int) $c['publicados'], $ag['clientes'])]],
               'xaxis' => ['categories' => array_map(static fn($c) => $c['nombre'], $ag['clientes'])],
               'title' => ['text' => 'Publicaciones por cliente · ' . $grPer['label']]];

    $platLabels = [];
    $platData = [];
    foreach ($ag['plataformas'] as $k => $n) {
        $pl = gr_platform((string) $k);
        $platLabels[] = $pl['nombre'] ?? $k;
        $platData[] = (int) $n;
    }
    $pieCfg = ['chart' => ['type' => 'donut', 'height' => 300],
               'series' => $platData, 'labels' => $platLabels, 'legend' => ['position' => 'bottom'],
               'title' => ['text' => 'Cuentas conectadas por plataforma']];

    $engSerie = gr_ana_agrupar($ag['engagement_dia'], $grGran);
    $lineCfg = ['chart' => ['type' => 'area', 'height' => 300, 'toolbar' => ['show' => false]],
                'stroke' => ['width' => 2.5, 'curve' => 'smooth'], 'dataLabels' => ['enabled' => false],
                'series' => [['name' => 'Engagement', 'data' => array_values(array_map('intval', $engSerie))]],
                'xaxis' => ['categories' => array_keys($engSerie)],
                'title' => ['text' => 'Engagement total de la agencia']];
    ?>
    <div id="gr-ana-kpis-agencia" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:12px;margin-bottom:16px">
        <?php foreach ($kpis as [$lbl, $val, $ico, $col]): ?>
            <div class="rounded-2xl border bg-white p-4">
                <div class="flex items-center gap-2 mb-1">
                    <i data-lucide="<?= s($ico) ?>" style="width:15px;height:15px;color:<?= s($col) ?>"></i>
                    <span class="text-xs" style="color:#64748b"><?= s($lbl) ?></span>
                </div>
                <div class="text-2xl font-bold" style="color:<?= s($col) ?>"><?= gr_fmt_num($val) ?></div>
            </div>
        <?php endforeach; ?>
    </div>

    <div id="gr-ana-desglose-clientes" class="rounded-2xl border bg-white p-4 mb-4">
        <h3 class="font-semibold text-sm mb-3" style="color:#1e293b">Desglose por cliente · <?= s($grPer['label']) ?></h3>
        <div style="overflow-x:auto">
        <table class="w-full text-sm" style="border-collapse:collapse">
            <thead><tr style="background:#f8fafc;color:#475569">
                <th style="text-align:left;padding:8px">Cliente / marca</th>
                <th style="text-align:right;padding:8px">Cuentas</th>
                <th style="text-align:right;padding:8px">Publicadas</th>
                <th style="text-align:right;padding:8px">Fallidas</th>
                <th style="text-align:right;padding:8px">Sin responder</th>
                <th style="text-align:right;padding:8px">Seguidores</th>
                <th style="text-align:right;padding:8px">Engagement</th>
                <th style="padding:8px"></th>
            </tr></thead>
            <tbody>
            <?php if (!$ag['clientes']): ?>
                <tr><td colspan="8" style="padding:16px;text-align:center;color:#64748b">Aún no hay clientes con marcas.</td></tr>
            <?php endif; ?>
            <?php foreach ($ag['clientes'] as $c): ?>
                <tr style="background:#f8fafc;border-top:2px solid #e2e8f0">
                    <td style="padding:9px;font-weight:600;color:#1e293b">
                        <i data-lucide="building-2" style="width:14px;height:14px;display:inline;color:#64748b"></i>
                        <?= s($c['nombre']) ?> <span class="text-xs font-normal" style="color:#94a3b8">(<?= count($c['marcas']) ?> marcas)</span>
                    </td>
                    <td style="padding:9px;text-align:right;font-weight:600"><?= (int) $c['cuentas_ok'] ?><?= $c['cuentas_exp'] ? ' <span style="color:#dc2626">+' . (int) $c['cuentas_exp'] . '⚠</span>' : '' ?></td>
                    <td style="padding:9px;text-align:right;font-weight:600"><?= (int) $c['publicados'] ?></td>
                    <td style="padding:9px;text-align:right;font-weight:600;color:<?= $c['fallidos'] ? '#dc2626' : '#94a3b8' ?>"><?= (int) $c['fallidos'] ?></td>
                    <td style="padding:9px;text-align:right;font-weight:600;color:<?= $c['pendientes'] ? '#d97706' : '#94a3b8' ?>"><?= (int) $c['pendientes'] ?></td>
                    <td style="padding:9px;text-align:right;font-weight:600"><?= gr_fmt_num($c['followers']) ?></td>
                    <td style="padding:9px;text-align:right;font-weight:600"><?= gr_fmt_num($c['engagement']) ?></td>
                    <td></td>
                </tr>
                <?php foreach ($c['marcas'] as $m): ?>
                    <tr style="border-bottom:1px solid #f1f5f9">
                        <td style="padding:8px 8px 8px 28px">
                            <span style="display:inline-flex;align-items:center;gap:8px">
                                <span style="width:8px;height:8px;border-radius:9999px;background:<?= s($m['color']) ?>"></span>
                                <?= s($m['nombre']) ?>
                            </span>
                        </td>
                        <td style="padding:8px;text-align:right"><?= (int) $m['cuentas_ok'] ?><?= $m['cuentas_exp'] ? ' <span style="color:#dc2626">+' . (int) $m['cuentas_exp'] . '⚠</span>' : '' ?></td>
                        <td style="padding:8px;text-align:right"><?= (int) $m['publicados'] ?></td>
                        <td style="padding:8px;text-align:right;color:<?= $m['fallidos'] ? '#dc2626' : '#94a3b8' ?>"><?= (int) $m['fallidos'] ?></td>
                        <td style="padding:8px;text-align:right;color:<?= $m['pendientes'] ? '#d97706' : '#94a3b8' ?>"><?= (int) $m['pendientes'] ?></td>
                        <td style="padding:8px;text-align:right"><?= gr_fmt_num($m['followers']) ?></td>
                        <td style="padding:8px;text-align:right"><?= gr_fmt_num($m['engagement']) ?></td>
                        <td style="padding:8px;text-align:right">
                            <button type="button" class="text-xs" style="color:<?= s($grP) ?>"
                                    data-gr-action="router.php?view=rrss_panel&action=marca_switch"
                                    data-gr-params='{"marca_id":<?= (int) $m['id'] ?>}'
                                    data-gr-redirect="router.php?view=rrss_analitica&modo=marca">Ver marca</button>
                        </td>
                    </tr>
                <?php endforeach; ?>
            <?php endforeach; ?>
            </tbody>
        </table>
        </div>
    </div>

    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(360px,1fr));gap:14px;margin-bottom:16px">
        <div class="rounded-2xl border bg-white p-4"><div data-crm-chart="apex" data-chart-config="<?= s(json_encode($barCli)) ?>" style="min-height:300px"></div></div>
        <div class="rounded-2xl border bg-white p-4"><div data-crm-chart="apex" data-chart-config="<?= s(json_encode($pieCfg)) ?>" style="min-height:300px"></div></div>
    </div>
    <div class="rounded-2xl border bg-white p-4 mb-4"><div data-crm-chart="apex" data-chart-config="<?= s(json_encode($lineCfg)) ?>" style="min-height:300px"></div></div>

    <div class="rounded-2xl border bg-white p-4">
        <h3 class="font-semibold text-sm mb-3" style="color:#1e293b">Alertas</h3>
        <?php if (!$ag['alertas']): ?>
            <p class="text-sm" style="color:#16a34a">Sin alertas: todas las cuentas están conectadas y no hay publicaciones fallidas en el periodo.</p>
        <?php else: foreach ($ag['alertas'] as $al): ?>
            <div class="flex items-center gap-3 py-2" style="border-bottom:1px solid #f1f5f9">
                <i data-lucide="<?= $al['tipo'] === 'token' ? 'key-round' : 'alert-triangle' ?>" style="width:15px;height:15px;color:#dc2626"></i>
                <div style="flex:1;min-width:0">
                    <div class="text-sm" style="color:#1e293b"><?= s($al['detalle']) ?></div>
                    <div class="text-xs" style="color:#64748b"><?= s($al['cliente']) ?> · <?= s($al['marca']) ?></div>
                </div>
                <a href="router.php?view=<?= $al['tipo'] === 'token' ? 'rrss_cuentas' : 'rrss_posts' ?>" class="text-xs" style="color:<?= s($grP) ?>" hx-get="router.php?view=<?= $al['tipo'] === 'token' ? 'rrss_cuentas' : 'rrss_posts' ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true">Resolver →</a>
            </div>
        <?php endforeach; endif; ?>
    </div>

<?php else: /* modo marca */
    $mid = (int) $grMarca['id'];
    $ana = gr_ana_marca($pdo, $mid, $grPer['desde'], $grPer['hasta'], $grPlat ?: null);
    $k = $ana['kpis'];
    $top = gr_ana_top_posts($pdo, $mid, $ana);

    $folSerie = gr_ana_agrupar($ana['series']['followers'], $grGran, true);
    $engSerie = gr_ana_agrupar($ana['series']['engagement'], $grGran);
    $alcSerie = gr_ana_agrupar($ana['series']['alcance'], $grGran);

    $cfgFol = ['chart' => ['type' => 'area', 'height' => 300, 'toolbar' => ['show' => false]],
               'stroke' => ['width' => 2.5, 'curve' => 'smooth'], 'dataLabels' => ['enabled' => false],
               'colors' => [$grP],
               'series' => [['name' => 'Seguidores', 'data' => array_values(array_map('intval', $folSerie))]],
               'xaxis' => ['categories' => array_keys($folSerie)],
               'title' => ['text' => 'Evolución de seguidores']];
    $cfgEng = ['chart' => ['type' => 'line', 'height' => 300, 'toolbar' => ['show' => false]],
               'stroke' => ['width' => 2.5, 'curve' => 'smooth'],
               'series' => [
                   ['name' => 'Engagement', 'data' => array_values(array_map('intval', $engSerie))],
                   ['name' => 'Alcance', 'data' => array_values(array_map('intval', $alcSerie))],
               ],
               'xaxis' => ['categories' => array_keys($engSerie)],
               'legend' => ['position' => 'bottom'],
               'title' => ['text' => 'Alcance y engagement']];

    // vs competencia (último valor del periodo)
    $cq = $pdo->prepare('SELECT c.nombre, MAX(s.fecha) AS f FROM gr_competidores c
                         LEFT JOIN gr_comp_snapshots s ON s.competidor_id = c.id AND s.fecha <= ?
                         WHERE c.marca_id = ? AND c.activo = 1 GROUP BY c.id, c.nombre ORDER BY c.nombre');
    $cq->execute([$grPer['hasta'], $mid]);
    $catComp = [$grMarca['nombre']];
    $datComp = [$k['followers']];
    foreach ($cq->fetchAll(PDO::FETCH_ASSOC) as $c) {
        $fq = $pdo->prepare('SELECT s.followers FROM gr_comp_snapshots s
                             JOIN gr_competidores co ON co.id = s.competidor_id
                             WHERE co.marca_id = ? AND co.nombre = ? AND s.fecha = ? LIMIT 1');
        $fq->execute([$mid, $c['nombre'], $c['f']]);
        $catComp[] = (string) $c['nombre'];
        $datComp[] = (int) ($fq->fetchColumn() ?: 0);
    }
    $cfgComp = ['chart' => ['type' => 'bar', 'height' => 280, 'toolbar' => ['show' => false]],
                'plotOptions' => ['bar' => ['distributed' => true, 'borderRadius' => 6]],
                'legend' => ['show' => false],
                'series' => [['name' => 'Seguidores', 'data' => $datComp]],
                'xaxis' => ['categories' => $catComp],
                'title' => ['text' => 'Seguidores: tú vs competencia']];

    $mixLabels = [];
    $mixData = [];
    foreach ($ana['mix'] as $tipo => $n) { $mixLabels[] = ucfirst((string) $tipo); $mixData[] = (int) $n; }
    $cfgMix = ['chart' => ['type' => 'pie', 'height' => 280],
               'series' => $mixData ?: [1], 'labels' => $mixLabels ?: ['Sin publicaciones'],
               'legend' => ['position' => 'bottom'], 'title' => ['text' => 'Mix de formatos publicados']];

    $kpiCards = [
        ['Seguidores', gr_fmt_num($k['followers']),
         ($k['followers_delta'] >= 0 ? '▲ ' : '▼ ') . gr_fmt_num(abs($k['followers_delta']))
            . ($k['followers_pct'] !== null ? ' (' . $k['followers_pct'] . '%)' : ''),
         $k['followers_delta'] >= 0 ? '#16a34a' : '#dc2626', 'users'],
        ['Alcance', gr_fmt_num($k['alcance']), 'en el periodo', '#0ea5e9', 'radio'],
        ['Impresiones', gr_fmt_num($k['impresiones']), 'en el periodo', '#6366f1', 'eye'],
        ['Engagement', gr_fmt_num($k['engagement']), 'tasa ' . $k['engagement_rate'] . '%', '#8b5cf6', 'heart'],
        ['Publicaciones', (string) $k['publicaciones'], $k['fallidos'] ? $k['fallidos'] . ' con incidencias' : 'sin incidencias',
         $k['fallidos'] ? '#dc2626' : '#16a34a', 'send'],
        ['Tasa de respuesta', $k['tasa_respuesta'] . '%',
         $k['tiempo_respuesta_h'] !== null ? 'media ' . $k['tiempo_respuesta_h'] . ' h' : 'sin respuestas',
         '#0d9488', 'message-circle-reply'],
    ];
    if ($k['resenas_total'] > 0) {
        $kpiCards[] = ['Reseñas', $k['resenas_media'] . ' ★', $k['resenas_total'] . ' valoraciones', '#d97706', 'star'];
    }
    ?>
    <div id="gr-ana-kpis-marca" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:12px;margin-bottom:16px">
        <?php foreach ($kpiCards as [$lbl, $val, $sub, $col, $ico]): ?>
            <div class="rounded-2xl border bg-white p-4">
                <div class="flex items-center gap-2 mb-1">
                    <i data-lucide="<?= s($ico) ?>" style="width:15px;height:15px;color:<?= s($col) ?>"></i>
                    <span class="text-xs" style="color:#64748b"><?= s($lbl) ?></span>
                </div>
                <div class="text-2xl font-bold" style="color:#1e293b"><?= s($val) ?></div>
                <div class="text-xs" style="color:<?= s($col) ?>"><?= s($sub) ?></div>
            </div>
        <?php endforeach; ?>
    </div>

    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(380px,1fr));gap:14px;margin-bottom:16px">
        <div class="rounded-2xl border bg-white p-4"><div data-crm-chart="apex" data-chart-config="<?= s(json_encode($cfgFol)) ?>" style="min-height:300px"></div></div>
        <div class="rounded-2xl border bg-white p-4"><div data-crm-chart="apex" data-chart-config="<?= s(json_encode($cfgEng)) ?>" style="min-height:300px"></div></div>
        <div class="rounded-2xl border bg-white p-4"><div data-crm-chart="apex" data-chart-config="<?= s(json_encode($cfgComp)) ?>" style="min-height:280px"></div></div>
        <div class="rounded-2xl border bg-white p-4"><div data-crm-chart="apex" data-chart-config="<?= s(json_encode($cfgMix)) ?>" style="min-height:280px"></div></div>
    </div>

    <div id="gr-ana-top-posts" class="rounded-2xl border bg-white p-4 mb-4">
        <h3 class="font-semibold text-sm mb-3" style="color:#1e293b">Publicaciones con más engagement</h3>
        <?php if (!$top): ?>
            <p class="text-sm" style="color:#64748b">No hay publicaciones publicadas en este periodo.</p>
        <?php else: ?>
        <div style="overflow-x:auto">
        <table class="w-full text-sm" style="border-collapse:collapse">
            <thead><tr style="background:#f8fafc;color:#475569">
                <th style="text-align:left;padding:8px">Publicación</th>
                <th style="text-align:left;padding:8px">Redes</th>
                <th style="text-align:left;padding:8px">Fecha</th>
                <th style="text-align:right;padding:8px">Engagement est.</th>
            </tr></thead>
            <tbody>
            <?php foreach ($top as $p):
                $media = gr_json_dec($p['media_json'] ?? '[]');
                $plats = gr_ana_post_plataformas($pdo, (int) $p['id']); ?>
                <tr style="border-bottom:1px solid #f1f5f9">
                    <td style="padding:8px">
                        <div style="display:flex;align-items:center;gap:10px">
                            <?php if (!empty($media[0]['url'])): ?>
                                <img src="<?= s($media[0]['url']) ?>" alt="" style="width:38px;height:38px;border-radius:8px;object-fit:cover;flex:none">
                            <?php else: ?>
                                <span style="width:38px;height:38px;border-radius:8px;background:#f1f5f9;display:inline-flex;align-items:center;justify-content:center;flex:none">
                                    <i data-lucide="file-text" style="width:15px;height:15px;color:#94a3b8"></i></span>
                            <?php endif; ?>
                            <span style="min-width:0">
                                <a href="router.php?view=rrss_posts&q=<?= s(rawurlencode(mb_substr((string) $p['texto'], 0, 20))) ?>" style="color:#1e293b" hx-get="router.php?view=rrss_posts&q=<?= s(rawurlencode(mb_substr((string) $p['texto'], 0, 20))) ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true">
                                    <?= s(mb_substr((string) $p['texto'], 0, 70)) ?><?= mb_strlen((string) $p['texto']) > 70 ? '…' : '' ?></a>
                                <div class="text-xs" style="color:#94a3b8"><?= s(ucfirst((string) $p['tipo'])) ?> · <?= gr_badge((string) $p['estado']) ?></div>
                            </span>
                        </div>
                    </td>
                    <td style="padding:8px"><?php foreach ($plats as $pl) { echo gr_platform_chip($pl); } ?></td>
                    <td style="padding:8px;color:#64748b"><?= s(gr_fmt_fecha($p['published_at'] ?: $p['scheduled_at'])) ?></td>
                    <td style="padding:8px;text-align:right;font-weight:600"><?= gr_fmt_num($p['engagement_est']) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        </div>
        <?php endif; ?>
    </div>

    <?php if ($k['resenas_total'] > 0): ?>
        <div class="rounded-2xl border bg-white p-4">
            <h3 class="font-semibold text-sm mb-3" style="color:#1e293b">Reseñas</h3>
            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));gap:16px">
                <div>
                    <div class="text-3xl font-bold" style="color:#1e293b"><?= s((string) $k['resenas_media']) ?> <span style="color:#f59e0b">★</span></div>
                    <div class="text-xs mb-3" style="color:#64748b"><?= (int) $k['resenas_total'] ?> valoraciones</div>
                    <?php for ($e = 5; $e >= 1; $e--):
                        $n = (int) ($ana['resenas_dist'][$e] ?? 0);
                        $pct = $k['resenas_total'] > 0 ? round($n / $k['resenas_total'] * 100) : 0; ?>
                        <div style="display:flex;align-items:center;gap:8px;margin-bottom:4px">
                            <span class="text-xs" style="color:#64748b;width:26px"><?= $e ?> ★</span>
                            <span style="flex:1;background:#f1f5f9;border-radius:9999px;height:7px;overflow:hidden">
                                <span style="display:block;width:<?= $pct ?>%;height:100%;background:#f59e0b"></span></span>
                            <span class="text-xs" style="color:#94a3b8;width:22px;text-align:right"><?= $n ?></span>
                        </div>
                    <?php endfor; ?>
                </div>
                <div style="grid-column:span 2">
                    <?php foreach (array_slice($ana['resenas'], 0, 5) as $r): ?>
                        <div style="padding:8px 0;border-bottom:1px solid #f1f5f9">
                            <div style="display:flex;justify-content:space-between;gap:8px">
                                <span class="text-sm font-medium" style="color:#1e293b"><?= s((string) $r['autor']) ?></span>
                                <span style="color:#f59e0b"><?= str_repeat('★', (int) $r['rating']) ?><span style="color:#e2e8f0"><?= str_repeat('★', 5 - (int) $r['rating']) ?></span></span>
                            </div>
                            <p class="text-sm" style="color:#64748b"><?= s(mb_substr((string) $r['texto'], 0, 140)) ?></p>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    <?php endif; ?>
<?php endif; ?>

<script data-fragment-script>
(function () {
    if (window.__grAnaInit) { if (window.grIcons) grIcons(); return; }
    window.__grAnaInit = true;
})();
</script>
<script data-fragment-script="gr-guide-steps-analitica">
window.grGuideSteps = window.grGuideSteps || {};
window.grGuideSteps.analitica = [
  { sel: null, title: 'Analítica', text: 'Dos ámbitos: «Agencia» compara todos tus clientes sin mezclar sus datos, y «Marca activa» profundiza en la marca con la que estés trabajando.' },
  { sel: '#gr-ana-filtros', title: 'Filtros', text: 'Elige el ámbito, el periodo (o un rango de fechas concreto), cómo agrupar la serie temporal (día/semana/mes) y, en modo marca, la plataforma. Los tres botones de la derecha exportan a Excel, CSV o un informe en PDF.' },
  { sel: '#gr-ana-kpis-agencia', title: 'KPIs de la agencia', text: 'Clientes, marcas, cuentas conectadas y expiradas, publicaciones, interacciones sin responder y alertas activas en toda la cartera.' },
  { sel: '#gr-ana-desglose-clientes', title: 'Desglose por cliente y marca', text: '«Ver marca» activa esa marca y te lleva a su analítica en detalle, sin tener que pasar por el panel de clientes.' },
  { sel: '#gr-ana-kpis-marca', title: 'KPIs de la marca', text: 'Seguidores (con variación), alcance, impresiones, engagement, publicaciones (con incidencias si las hay), tasa de respuesta y, si aplica, resumen de reseñas.' },
  { sel: '#gr-ana-top-posts', title: 'Publicaciones con más engagement', text: 'Ranking de los mejores posts del periodo seleccionado, con acceso directo a cada uno en el listado de Publicaciones.' }
];
</script>
<?= gr_guide_engine_js() ?>
<?php
gr_shell_close();
