<?php
// views/radar.php — vista rrss_radar: competencia, tendencias y oportunidades
// de la MARCA ACTIVA (aislamiento total). Pestañas por GET tab=.

require_once dirname(__DIR__) . '/includes/helpers.php';
require_once dirname(__DIR__) . '/includes/ui.php';
require_once dirname(__DIR__) . '/includes/formats.php';

if (!function_exists('gr_mes_es')) {
    /** Nombre del mes en español sin depender de la locale del sistema. */
    function gr_mes_es(int $mes): string
    {
        $m = ['', 'enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio',
              'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];
        return $m[$mes] ?? '';
    }
}

/** @var PDO $pdo */
$pdo = $pdo ?? ($GLOBALS['pdo'] ?? null);
$grMarca = gr_shell_open($pdo, ['active' => 'rrss_radar', 'require_brand' => true]);
if ($grMarca === false) { return; }
$grMid = (int) $grMarca['id'];
$grTab = (string) ($_GET['tab'] ?? 'oportunidades');
if (!in_array($grTab, ['oportunidades', 'competencia', 'tendencias', 'config'], true)) { $grTab = 'oportunidades'; }
$grP = (string) $grMarca['color_primario'];

$grDesde = date('Y-m-d', strtotime('-30 days'));
$grHoy   = date('Y-m-d');

// ── Datos comunes ───────────────────────────────────────────────────────────
$stC = $pdo->prepare('SELECT * FROM gr_competidores WHERE marca_id = ? ORDER BY nombre');
$stC->execute([$grMid]);
$grComps = $stC->fetchAll(PDO::FETCH_ASSOC);

$stO = $pdo->prepare("SELECT * FROM gr_oportunidades WHERE marca_id = ? AND estado = 'nueva'
                      ORDER BY CASE prioridad WHEN 'alta' THEN 1 WHEN 'media' THEN 2 ELSE 3 END, id DESC");
$stO->execute([$grMid]);
$grOpps = $stO->fetchAll(PDO::FETCH_ASSOC);

$stT = $pdo->prepare('SELECT * FROM gr_tendencias WHERE marca_id = ? ORDER BY viral DESC, relevancia DESC');
$stT->execute([$grMid]);
$grTends = $stT->fetchAll(PDO::FETCH_ASSOC);

$grUltimo = null;
if ($grComps) {
    $ids = implode(',', array_map(static fn($c) => (int) $c['id'], $grComps));
    $grUltimo = $pdo->query("SELECT MAX(fecha) FROM gr_comp_snapshots WHERE competidor_id IN ($ids)")->fetchColumn() ?: null;
}

$grTabs = [
    'oportunidades' => ['lightbulb', 'Oportunidades ahora', count($grOpps)],
    'competencia'   => ['swords', 'Competencia', count($grComps)],
    'tendencias'    => ['trending-up', 'Tendencias', count($grTends)],
    'config'        => ['sliders-horizontal', 'Configuración', null],
];
?>
<?php
    $moduleHeroKey = 'default';
    $moduleHeroTitle = 'Redes · Radar social';
    $moduleHeroDescription = 'Gestión operativa de Redes · Radar social.';
    $moduleHeroActionsHtml = '';
    include __DIR__ . '/../../../views/partials/module_hero.php';
?>
<div class="flex flex-wrap items-center gap-2 mb-4">
    <?php foreach ($grTabs as $k => [$ico, $lbl, $n]):
        $act = $k === $grTab; ?>
        <a href="router.php?view=rrss_radar&tab=<?= s($k) ?>"
           class="inline-flex items-center gap-2 rounded-xl px-3.5 py-2 text-sm border"
           style="<?= $act ? 'background:' . s($grP) . ';color:#fff;border-color:' . s($grP) : 'background:#fff;color:#334155;border-color:#e2e8f0' ?>" hx-get="router.php?view=rrss_radar&tab=<?= s($k) ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true">
            <i data-lucide="<?= s($ico) ?>" style="width:15px;height:15px"></i><?= s($lbl) ?>
            <?php if ($n !== null): ?><span class="rounded-full px-1.5 text-xs" style="background:<?= $act ? 'rgba(255,255,255,.25)' : '#f1f5f9' ?>"><?= (int) $n ?></span><?php endif; ?>
        </a>
    <?php endforeach; ?>
    <div class="ml-auto flex items-center gap-2">
        <?= gr_guide_button('radar') ?>
        <button type="button" class="inline-flex items-center gap-2 rounded-xl px-3.5 py-2 text-sm text-white"
                style="background:<?= s($grP) ?>"
                data-gr-action="router.php?view=rrss_radar&action=radar_refresh">
            <i data-lucide="refresh-cw" style="width:15px;height:15px"></i>Analizar ahora
        </button>
    </div>
</div>
<?php if ($grUltimo): ?>
    <p class="text-xs mb-4" style="color:#64748b">Último análisis: <?= s(date('d/m/Y', strtotime((string) $grUltimo))) ?> ·
        Frecuencia: <?= s(gr_setting_get($pdo, 'radar_frecuencia_' . $grMid, 'semanal')) ?></p>
<?php endif; ?>

<?php if ($grTab === 'oportunidades'): ?>
    <?php if (!$grOpps): ?>
        <div class="rounded-2xl border bg-white p-8 text-center">
            <i data-lucide="lightbulb" style="width:34px;height:34px;margin:0 auto;color:#94a3b8"></i>
            <h3 class="mt-3 font-semibold" style="color:#1e293b">Sin oportunidades pendientes</h3>
            <p class="text-sm mt-1" style="color:#64748b">Lanza un análisis para detectar tendencias, huecos frente a la competencia y oportunidades de temporada.</p>
        </div>
    <?php else: ?>
        <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(320px,1fr));gap:14px">
            <?php foreach ($grOpps as $o):
                $col = ['alta' => '#dc2626', 'media' => '#d97706', 'baja' => '#64748b'][$o['prioridad']] ?? '#64748b';
                $icoOrigen = ['tendencia' => 'trending-up', 'gap' => 'target', 'estacional' => 'calendar-heart', 'competidor' => 'swords'][$o['origen']] ?? 'sparkles'; ?>
                <div class="rounded-2xl border bg-white p-4" style="border-left:4px solid <?= s($col) ?>">
                    <div class="flex items-center gap-2 mb-2">
                        <i data-lucide="<?= s($icoOrigen) ?>" style="width:15px;height:15px;color:<?= s($col) ?>"></i>
                        <span class="text-xs font-semibold uppercase" style="color:<?= s($col) ?>"><?= s($o['prioridad']) ?></span>
                        <span class="text-xs rounded-full px-2 py-0.5" style="background:#f1f5f9;color:#475569"><?= s($o['origen']) ?></span>
                    </div>
                    <h3 class="font-semibold text-sm mb-1" style="color:#1e293b"><?= s($o['titulo']) ?></h3>
                    <p class="text-sm" style="color:#64748b"><?= s($o['descripcion']) ?></p>
                    <div class="flex gap-2 mt-3">
                        <button type="button" class="gr-opp-post inline-flex items-center gap-1.5 rounded-lg px-3 py-1.5 text-xs text-white"
                                style="background:<?= s($grP) ?>" data-opp="<?= (int) $o['id'] ?>">
                            <i data-lucide="wand-2" style="width:13px;height:13px"></i>Convertir en publicación
                        </button>
                        <button type="button" class="inline-flex items-center gap-1.5 rounded-lg border px-3 py-1.5 text-xs" style="color:#64748b"
                                data-gr-action="router.php?view=rrss_radar&action=opp_dismiss"
                                data-gr-params='{"id":<?= (int) $o['id'] ?>}'>Descartar</button>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

<?php elseif ($grTab === 'competencia'): ?>
    <?php
    // Serie de followers de la marca (suma de sus cuentas por fecha)
    $stM = $pdo->prepare('SELECT m.fecha, SUM(m.followers) AS f FROM gr_metricas m
                          JOIN gr_cuentas c ON c.id = m.cuenta_id
                          WHERE c.marca_id = ? AND m.fecha >= ? AND m.fecha <= ?
                          GROUP BY m.fecha ORDER BY m.fecha');
    $stM->execute([$grMid, $grDesde, $grHoy]);
    $serieMarca = [];
    foreach ($stM->fetchAll(PDO::FETCH_ASSOC) as $r) { $serieMarca[$r['fecha']] = (int) $r['f']; }
    $fechas = array_keys($serieMarca);
    if (!$fechas) { for ($i = 29; $i >= 0; $i--) { $fechas[] = date('Y-m-d', strtotime("-$i days")); } }

    $series = [['name' => $grMarca['nombre'], 'data' => array_map(static fn($f) => $serieMarca[$f] ?? null, $fechas)]];
    $barCat = [$grMarca['nombre']];
    $barEng = [0.0];
    $compRows = [];
    foreach ($grComps as $c) {
        $sq = $pdo->prepare('SELECT fecha, followers, engagement_rate, posts_semana, formatos_json, hashtags_json
                             FROM gr_comp_snapshots WHERE competidor_id = ? AND fecha >= ? ORDER BY fecha');
        $sq->execute([(int) $c['id'], $grDesde]);
        $snaps = $sq->fetchAll(PDO::FETCH_ASSOC);
        if (!$snaps) { $compRows[] = $c + ['followers' => 0, 'var' => null, 'posts_semana' => 0, 'eng' => 0]; continue; }
        $byDate = [];
        foreach ($snaps as $sn) { $byDate[$sn['fecha']] = (int) $sn['followers']; }
        $series[] = ['name' => $c['nombre'] . ' (' . $c['plataforma'] . ')',
                     'data' => array_map(static fn($f) => $byDate[$f] ?? null, $fechas)];
        $ult = $snaps[count($snaps) - 1];
        $pri = $snaps[0];
        $var = (int) $pri['followers'] > 0
            ? round(((int) $ult['followers'] - (int) $pri['followers']) / (int) $pri['followers'] * 100, 1) : null;
        $engProm = 0.0;
        foreach ($snaps as $sn) { $engProm += (float) $sn['engagement_rate']; }
        $engProm = round($engProm / max(1, count($snaps)), 2);
        $barCat[] = $c['nombre'];
        $barEng[] = $engProm;
        $compRows[] = $c + ['followers' => (int) $ult['followers'], 'var' => $var,
                            'posts_semana' => (int) $ult['posts_semana'], 'eng' => $engProm,
                            'formatos' => gr_json_dec($ult['formatos_json']), 'hashtags' => gr_json_dec($ult['hashtags_json'])];
    }
    // engagement propio del periodo (engagement/alcance medio)
    $eq = $pdo->prepare('SELECT SUM(m.engagement) AS e, SUM(m.alcance) AS a FROM gr_metricas m
                         JOIN gr_cuentas c ON c.id = m.cuenta_id
                         WHERE c.marca_id = ? AND m.fecha >= ?');
    $eq->execute([$grMid, $grDesde]);
    $er = $eq->fetch(PDO::FETCH_ASSOC) ?: ['e' => 0, 'a' => 0];
    $barEng[0] = (int) $er['a'] > 0 ? round((int) $er['e'] / (int) $er['a'] * 100, 2) : 0.0;

    // GAPS de formato: lo que usan ellos y la marca no
    $mq = $pdo->prepare("SELECT DISTINCT tipo FROM gr_posts WHERE marca_id = ? AND estado IN ('publicado','parcial') AND created_at >= ?");
    $mq->execute([$grMid, $grDesde]);
    $misTipos = array_map('strval', $mq->fetchAll(PDO::FETCH_COLUMN));
    $mapFmt = ['reels' => 'reel', 'video' => 'video', 'carrusel' => 'carrusel', 'imagen' => 'imagen'];
    $gaps = [];
    foreach ($compRows as $cr) {
        foreach ((array) ($cr['formatos'] ?? []) as $fmt => $pct) {
            $mio = $mapFmt[$fmt] ?? $fmt;
            if ((int) $pct >= 20 && !in_array($mio, $misTipos, true) && !isset($gaps[$fmt])) {
                $gaps[$fmt] = ['pct' => (int) $pct, 'quien' => $cr['nombre']];
            }
        }
    }

    $cfgLineas = ['chart' => ['type' => 'line', 'height' => 320, 'toolbar' => ['show' => false]],
                  'stroke' => ['width' => 2.5, 'curve' => 'smooth'],
                  'series' => $series, 'xaxis' => ['categories' => $fechas, 'labels' => ['rotate' => -45]],
                  'legend' => ['position' => 'bottom'], 'title' => ['text' => 'Seguidores: tú vs competencia (30 días)']];
    $cfgBarras = ['chart' => ['type' => 'bar', 'height' => 280, 'toolbar' => ['show' => false]],
                  'plotOptions' => ['bar' => ['distributed' => true, 'borderRadius' => 6]],
                  'legend' => ['show' => false],
                  'series' => [['name' => 'Engagement %', 'data' => $barEng]],
                  'xaxis' => ['categories' => $barCat],
                  'title' => ['text' => 'Tasa de engagement media (%)']];
    ?>
    <div class="rounded-2xl border bg-white p-4 mb-4">
        <div class="flex items-center justify-between mb-3">
            <h3 class="font-semibold text-sm" style="color:#1e293b">Competidores monitorizados</h3>
            <button type="button" class="gr-comp-new inline-flex items-center gap-1.5 rounded-lg px-3 py-1.5 text-xs text-white" style="background:<?= s($grP) ?>">
                <i data-lucide="plus" style="width:13px;height:13px"></i>Añadir competidor
            </button>
        </div>
        <form id="gr-comp-form" class="gr-ajax-form" method="post" style="display:none;background:#f8fafc;border-radius:12px;padding:12px;margin-bottom:12px"
              action="router.php?view=rrss_radar&action=comp_save" hx-boost="false">
            <input type="hidden" name="id" id="gr-comp-id" value="">
            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:10px">
                <input name="nombre" id="gr-comp-nombre" required placeholder="Nombre del competidor" class="<?= htmlspecialchars(ui_field_classes('text', 'md', 'auto'), ENT_QUOTES) ?>">
                <select name="plataforma" id="gr-comp-plat" class="<?= htmlspecialchars(ui_field_classes('select', 'md', 'auto'), ENT_QUOTES) ?>">
                    <?php foreach (gr_platforms() as $k => $pl): ?>
                        <option value="<?= s($k) ?>"><?= s($pl['nombre']) ?></option>
                    <?php endforeach; ?>
                </select>
                <input name="handle" id="gr-comp-handle" placeholder="@handle" class="<?= htmlspecialchars(ui_field_classes('text', 'md', 'auto'), ENT_QUOTES) ?>">
                <input name="url" id="gr-comp-url" placeholder="URL del perfil" class="<?= htmlspecialchars(ui_field_classes('text', 'md', 'auto'), ENT_QUOTES) ?>">
            </div>
            <div class="flex gap-2 mt-2">
                <button type="submit" class="rounded-lg px-3 py-1.5 text-xs text-white" style="background:<?= s($grP) ?>">Guardar</button>
                <button type="button" class="gr-comp-cancel rounded-lg border px-3 py-1.5 text-xs" style="color:#64748b">Cancelar</button>
            </div>
        </form>
        <div style="overflow-x:auto">
        <table class="w-full text-sm" style="border-collapse:collapse">
            <thead><tr style="background:#f8fafc;color:#475569">
                <th style="text-align:left;padding:8px">Competidor</th>
                <th style="text-align:left;padding:8px">Red</th>
                <th style="text-align:right;padding:8px">Seguidores</th>
                <th style="text-align:right;padding:8px">Var. 30d</th>
                <th style="text-align:right;padding:8px">Posts/sem</th>
                <th style="text-align:right;padding:8px">Engagement</th>
                <th style="padding:8px"></th>
            </tr></thead>
            <tbody>
            <?php if (!$compRows): ?>
                <tr><td colspan="7" style="padding:16px;color:#64748b;text-align:center">Aún no monitorizas ningún competidor.</td></tr>
            <?php endif; ?>
            <?php foreach ($compRows as $cr): ?>
                <tr style="border-bottom:1px solid #f1f5f9">
                    <td style="padding:8px;font-weight:500;color:#1e293b"><?= s($cr['nombre']) ?>
                        <div class="text-xs" style="color:#94a3b8"><?= s((string) $cr['handle']) ?></div></td>
                    <td style="padding:8px"><?= gr_platform_chip((string) $cr['plataforma'], null, true) ?></td>
                    <td style="padding:8px;text-align:right"><?= gr_fmt_num($cr['followers']) ?></td>
                    <td style="padding:8px;text-align:right;color:<?= ($cr['var'] ?? 0) >= 0 ? '#16a34a' : '#dc2626' ?>">
                        <?= $cr['var'] === null ? '—' : (($cr['var'] >= 0 ? '▲ ' : '▼ ') . abs((float) $cr['var']) . '%') ?></td>
                    <td style="padding:8px;text-align:right"><?= (int) $cr['posts_semana'] ?></td>
                    <td style="padding:8px;text-align:right"><?= s((string) $cr['eng']) ?>%</td>
                    <td style="padding:8px;text-align:right;white-space:nowrap">
                        <button type="button" class="gr-comp-edit text-xs" style="color:<?= s($grP) ?>"
                                data-c='<?= s(gr_json_enc(['id' => (int) $cr['id'], 'nombre' => $cr['nombre'], 'plataforma' => $cr['plataforma'], 'handle' => $cr['handle'], 'url' => $cr['url']])) ?>'>Editar</button>
                        <button type="button" class="text-xs ml-2" style="color:#dc2626"
                                data-gr-action="router.php?view=rrss_radar&action=comp_delete"
                                data-gr-params='{"id":<?= (int) $cr['id'] ?>}'
                                data-gr-confirm="¿Eliminar este competidor y su histórico?">Eliminar</button>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        </div>
    </div>

    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(420px,1fr));gap:14px">
        <div class="rounded-2xl border bg-white p-4">
            <div data-crm-chart="apex" data-chart-config="<?= s(json_encode($cfgLineas)) ?>" style="min-height:320px"></div>
        </div>
        <div class="rounded-2xl border bg-white p-4">
            <div data-crm-chart="apex" data-chart-config="<?= s(json_encode($cfgBarras)) ?>" style="min-height:280px"></div>
        </div>
    </div>

    <div class="rounded-2xl border bg-white p-4 mt-4">
        <h3 class="font-semibold text-sm mb-2" style="color:#1e293b">Formatos que usan ellos y tú no</h3>
        <?php if (!$gaps): ?>
            <p class="text-sm" style="color:#64748b">No se detectan huecos de formato: estás cubriendo lo mismo que tu competencia.</p>
        <?php else: ?>
            <div style="display:flex;flex-wrap:wrap;gap:10px">
                <?php foreach ($gaps as $fmt => $g): ?>
                    <div class="rounded-xl border px-3 py-2 text-sm" style="border-color:#fed7aa;background:#fff7ed;color:#9a3412">
                        <strong><?= s(ucfirst((string) $fmt)) ?></strong> — <?= (int) $g['pct'] ?>% del contenido de <?= s($g['quien']) ?>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>

<?php elseif ($grTab === 'tendencias'): ?>
    <?php
    $fTipo = (string) ($_GET['tipo'] ?? '');
    $fPlat = (string) ($_GET['plataforma'] ?? '');
    $vis = array_values(array_filter($grTends, static function ($t) use ($fTipo, $fPlat) {
        return ($fTipo === '' || $t['tipo'] === $fTipo) && ($fPlat === '' || $t['plataforma'] === $fPlat);
    }));
    // Sugerencias estacionales por mes + sector
    $mes = (int) date('n');
    $estacional = [
        1 => 'Rebajas y propósitos de año nuevo', 2 => 'San Valentín', 3 => 'Primavera y Día del Padre',
        4 => 'Semana Santa y planes de primavera', 5 => 'Día de la Madre y terrazas', 6 => 'Inicio de verano y bodas',
        7 => 'Rebajas de verano y vacaciones', 8 => 'Cierre de verano', 9 => 'Vuelta a la rutina',
        10 => 'Otoño y Halloween', 11 => 'Black Friday', 12 => 'Navidad y fin de año',
    ][$mes] ?? '';
    ?>
    <form method="get" class="flex flex-wrap gap-2 mb-4" hx-get="router.php" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true">
        <input type="hidden" name="view" value="rrss_radar"><input type="hidden" name="tab" value="tendencias">
        <select name="tipo" class="<?= htmlspecialchars(ui_field_classes('select', 'md', 'auto'), ENT_QUOTES) ?>" onchange="this.form.submit()">
            <option value="">Todos los tipos</option>
            <?php foreach (['hashtag' => 'Hashtags', 'formato' => 'Formatos', 'sonido' => 'Sonidos', 'tema' => 'Temas'] as $k => $v): ?>
                <option value="<?= s($k) ?>"<?= $fTipo === $k ? ' selected' : '' ?>><?= s($v) ?></option>
            <?php endforeach; ?>
        </select>
        <select name="plataforma" class="<?= htmlspecialchars(ui_field_classes('select', 'md', 'auto'), ENT_QUOTES) ?>" onchange="this.form.submit()">
            <option value="">Todas las redes</option>
            <?php foreach (gr_platforms() as $k => $pl): ?>
                <option value="<?= s($k) ?>"<?= $fPlat === $k ? ' selected' : '' ?>><?= s($pl['nombre']) ?></option>
            <?php endforeach; ?>
        </select>
    </form>

    <div class="rounded-2xl border bg-white p-4 mb-4">
        <div style="overflow-x:auto">
        <table class="w-full text-sm" style="border-collapse:collapse">
            <thead><tr style="background:#f8fafc;color:#475569">
                <th style="text-align:left;padding:8px">Tendencia</th>
                <th style="text-align:left;padding:8px">Tipo</th>
                <th style="text-align:left;padding:8px">Red</th>
                <th style="text-align:left;padding:8px">Evolución</th>
                <th style="text-align:right;padding:8px">Volumen</th>
                <th style="text-align:left;padding:8px;width:150px">Relevancia</th>
                <th style="padding:8px"></th>
            </tr></thead>
            <tbody>
            <?php if (!$vis): ?>
                <tr><td colspan="7" style="padding:16px;color:#64748b;text-align:center">Sin tendencias detectadas con esos filtros.</td></tr>
            <?php endif; ?>
            <?php foreach ($vis as $t):
                $trCol = ['subiendo' => ['#16a34a', '↑'], 'estable' => ['#64748b', '→'], 'bajando' => ['#dc2626', '↓']][$t['tendencia']] ?? ['#64748b', '→']; ?>
                <tr style="border-bottom:1px solid #f1f5f9">
                    <td style="padding:8px;font-weight:500;color:#1e293b">
                        <?= s($t['nombre']) ?>
                        <?php if ((int) $t['viral'] === 1): ?><span title="Viral" style="margin-left:4px">🔥</span><?php endif; ?>
                    </td>
                    <td style="padding:8px;color:#64748b"><?= s($t['tipo']) ?></td>
                    <td style="padding:8px"><?= $t['plataforma'] ? gr_platform_chip((string) $t['plataforma'], null, true) : '—' ?></td>
                    <td style="padding:8px;color:<?= s($trCol[0]) ?>;font-weight:600"><?= s($trCol[1]) ?> <?= s($t['tendencia']) ?></td>
                    <td style="padding:8px;text-align:right"><?= (int) $t['volumen'] > 0 ? gr_fmt_num($t['volumen']) : '—' ?></td>
                    <td style="padding:8px">
                        <div style="background:#f1f5f9;border-radius:9999px;height:7px;overflow:hidden">
                            <div style="width:<?= (int) $t['relevancia'] ?>%;height:100%;background:<?= s($grP) ?>"></div>
                        </div>
                        <span class="text-xs" style="color:#94a3b8"><?= (int) $t['relevancia'] ?>/100</span>
                    </td>
                    <td style="padding:8px;text-align:right">
                        <button type="button" class="gr-opp-post text-xs" style="color:<?= s($grP) ?>" data-tend="<?= (int) $t['id'] ?>">
                            Crear publicación
                        </button>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        </div>
    </div>

    <?php if ($estacional): ?>
        <div class="rounded-2xl border bg-white p-4" style="border-color:#fde68a;background:#fffbeb">
            <h3 class="font-semibold text-sm mb-1" style="color:#92400e">
                <i data-lucide="calendar-heart" style="width:15px;height:15px;display:inline"></i> Sugerencia estacional de <?= s(gr_mes_es($mes)) ?>
            </h3>
            <p class="text-sm" style="color:#a16207"><?= s($estacional) ?> — encaja con el sector «<?= s((string) ($grMarca['sector'] ?? '')) ?>»
                y tu zona (<?= s((string) ($grMarca['zona'] ?? 'sin zona')) ?>). Prepara contenido con 2-3 semanas de antelación.</p>
        </div>
    <?php endif; ?>

<?php else: /* config */ ?>
    <?php
    $frec = gr_setting_get($pdo, 'radar_frecuencia_' . $grMid, 'semanal');
    $zona = gr_setting_get($pdo, 'radar_zona_' . $grMid, (string) ($grMarca['zona'] ?? ''));
    $kws  = gr_json_dec(gr_setting_get($pdo, 'radar_keywords_' . $grMid, '[]'));
    if (!$kws) { $kws = gr_json_dec($grMarca['keywords_json'] ?? '[]'); }
    ?>
    <form class="gr-ajax-form rounded-2xl border bg-white p-5" method="post"
          action="router.php?view=rrss_radar&action=radar_config_save" style="max-width:720px" hx-boost="false">
        <h3 class="font-semibold mb-4" style="color:#1e293b">Configuración del radar para <?= s($grMarca['nombre']) ?></h3>
        <label class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?>" style="color:#334155">Frecuencia de análisis</label>
        <select name="frecuencia" class="rounded-lg border px-3 py-2 text-sm w-full mb-4">
            <?php foreach (['diaria' => 'Diaria', 'semanal' => 'Semanal', 'manual' => 'Solo manual'] as $k => $v): ?>
                <option value="<?= s($k) ?>"<?= $frec === $k ? ' selected' : '' ?>><?= s($v) ?></option>
            <?php endforeach; ?>
        </select>
        <label class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?>" style="color:#334155">Zona / área geográfica a vigilar</label>
        <input name="zona" value="<?= s((string) $zona) ?>" class="rounded-lg border px-3 py-2 text-sm w-full mb-4" placeholder="Ej. Sevilla centro">
        <label class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?>" style="color:#334155">Palabras clave a vigilar</label>
        <div id="gr-kw-box" class="flex flex-wrap gap-2 mb-2"></div>
        <input id="gr-kw-input" class="rounded-lg border px-3 py-2 text-sm w-full mb-1" placeholder="Escribe y pulsa Enter para añadir">
        <input type="hidden" name="keywords" id="gr-kw-json" value="<?= s(gr_json_enc($kws)) ?>">
        <p class="text-xs mb-4" style="color:#94a3b8">Se usan para detectar tendencias y menciones relevantes de tu sector.</p>
        <button type="submit" class="rounded-lg px-4 py-2 text-sm text-white" style="background:<?= s($grP) ?>">Guardar configuración</button>
    </form>
<?php endif; ?>

<script data-fragment-script>
(function () {
    if (!window.__grRadarInit) {
        window.__grRadarInit = true;

        // Convertir oportunidad/tendencia en publicación → redirige al composer
        document.addEventListener('click', function (ev) {
            var b = ev.target.closest('.gr-opp-post');
            if (!b) return;
            ev.preventDefault();
            var params = b.dataset.opp ? { oportunidad_id: b.dataset.opp } : { tendencia_id: b.dataset.tend };
            b.disabled = true;
            grPost('router.php?view=rrss_radar&action=opp_to_post', params).then(function (r) {
                if (r.ok && r.post_id) {
                    grToast('Borrador creado');
                    grGo('router.php?view=rrss_post_form&id=' + r.post_id);
                } else { grToast(r.error || 'No se pudo crear el borrador', false); b.disabled = false; }
            });
        });

        // Alta / edición de competidor
        document.addEventListener('click', function (ev) {
            var f = document.getElementById('gr-comp-form');
            if (!f) return;
            if (ev.target.closest('.gr-comp-new')) {
                f.style.display = 'block';
                document.getElementById('gr-comp-id').value = '';
                f.reset();
            } else if (ev.target.closest('.gr-comp-cancel')) {
                f.style.display = 'none';
            } else {
                var e = ev.target.closest('.gr-comp-edit');
                if (!e) return;
                var c = {};
                try { c = JSON.parse(e.dataset.c || '{}'); } catch (x) {}
                f.style.display = 'block';
                document.getElementById('gr-comp-id').value = c.id || '';
                document.getElementById('gr-comp-nombre').value = c.nombre || '';
                document.getElementById('gr-comp-plat').value = c.plataforma || 'instagram';
                document.getElementById('gr-comp-handle').value = c.handle || '';
                document.getElementById('gr-comp-url').value = c.url || '';
            }
        });

        // Chips de palabras clave
        document.addEventListener('keydown', function (ev) {
            if (ev.key !== 'Enter' || ev.target.id !== 'gr-kw-input') return;
            ev.preventDefault();
            var v = ev.target.value.trim();
            if (!v) return;
            var hidden = document.getElementById('gr-kw-json');
            var list = [];
            try { list = JSON.parse(hidden.value || '[]'); } catch (x) {}
            if (list.indexOf(v) === -1) { list.push(v); hidden.value = JSON.stringify(list); grRenderKw(); }
            ev.target.value = '';
        });
        document.addEventListener('click', function (ev) {
            var x = ev.target.closest('[data-kw-del]');
            if (!x) return;
            var hidden = document.getElementById('gr-kw-json');
            var list = [];
            try { list = JSON.parse(hidden.value || '[]'); } catch (e) {}
            list.splice(parseInt(x.dataset.kwDel, 10), 1);
            hidden.value = JSON.stringify(list);
            grRenderKw();
        });
    }

    window.grRenderKw = function () {
        var box = document.getElementById('gr-kw-box');
        var hidden = document.getElementById('gr-kw-json');
        if (!box || !hidden) return;
        var list = [];
        try { list = JSON.parse(hidden.value || '[]'); } catch (e) {}
        box.innerHTML = '';
        list.forEach(function (k, i) {
            var chip = document.createElement('span');
            chip.className = 'inline-flex items-center gap-1 rounded-full px-2.5 py-1 text-xs';
            chip.style.cssText = 'background:#f1f5f9;color:#334155';
            chip.textContent = k;
            var del = document.createElement('button');
            del.type = 'button';
            del.textContent = '×';
            del.dataset.kwDel = i;
            del.style.cssText = 'margin-left:4px;color:#94a3b8';
            chip.appendChild(del);
            box.appendChild(chip);
        });
    };
    grRenderKw();
    if (window.grIcons) grIcons();
})();
</script>
<script data-fragment-script="gr-guide-steps-radar">
window.grGuideSteps = window.grGuideSteps || {};
window.grGuideSteps.radar = [
  { sel: null, title: 'Radar de competencia y tendencias', text: 'Vigilancia automática del sector de la marca activa: oportunidades detectadas, evolución de la competencia y tendencias del momento.' },
  { sel: 'a[href*="tab=oportunidades"]', title: 'Pestaña Oportunidades', text: 'Ideas de contenido generadas a partir de tendencias, huecos frente a la competencia o fechas estacionales. «Convertir en publicación» crea un borrador ya listo para editar en el composer; «Descartar» la retira sin más.' },
  { sel: 'a[href*="tab=competencia"]', title: 'Pestaña Competencia', text: 'Da de alta a tus competidores por plataforma y compara su evolución de seguidores y engagement frente a la marca, además de los «huecos de formato»: tipos de contenido que ellos usan y tú todavía no.' },
  { sel: 'a[href*="tab=tendencias"]', title: 'Pestaña Tendencias', text: 'Hashtags, formatos, sonidos y temas en alza (🔥 = viral). «Crear publicación» genera un borrador a partir de la tendencia. Abajo, una sugerencia estacional según el mes y el sector de la marca.' },
  { sel: 'a[href*="tab=config"]', title: 'Pestaña Configuración', text: 'Frecuencia de análisis (diaria/semanal/manual), zona geográfica a vigilar y palabras clave del sector que alimentan la detección de tendencias y oportunidades.' },
  { sel: null, title: 'Analizar ahora', text: 'Lanza un análisis manual inmediato en lugar de esperar a la frecuencia programada.' }
];
</script>
<?= gr_guide_engine_js() ?>
<?php
gr_shell_close();
