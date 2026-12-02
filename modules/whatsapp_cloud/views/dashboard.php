<?php
/**
 * whatsapp · vista wa_dashboard (permiso ver)
 * KPIs, gráficas, rankings e informe IA del periodo. Render de servidor: los filtros
 * recargan la propia vista con hx-get; las gráficas se montan desde el JSON embebido en
 * #wa-dash-data (CRMECharts en producción, ECharts raw como fallback en preview).
 */

require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/ui_common.php';
require_once __DIR__ . '/../includes/dashboard_stats.php';

if (!function_exists('s')) { function s($v): string { return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); } }
if (!isset($pdo) || !($pdo instanceof PDO)) { $pdo = $GLOBALS['pdo'] ?? null; }
if (!($pdo instanceof PDO)) { echo '<div class="p-4 text-sm" style="color:#b91c1c">Conexión de base de datos no disponible.</div>'; return; }

$rango = wa_dashboard_rango($_GET);
$periodo = $rango['periodo']; $desde = $rango['desde']; $hasta = $rango['hasta'];
$agenteId = max(0, (int) ($_GET['agente_id'] ?? 0));
$etiquetaId = max(0, (int) ($_GET['etiqueta_id'] ?? 0));

$errorStats = '';
try {
    $stats = wa_dashboard_stats($pdo, $desde, $hasta, $agenteId, $etiquetaId);
} catch (Throwable $e) {
    $errorStats = $e->getMessage();
    $stats = ['kpis' => [], 'series' => ['por_dia' => [], 'por_agente' => [], 'por_etiqueta' => [], 'por_franja' => []], 'ranking_agentes' => [], 'sin_resolver' => [], 'sin_responder_1h' => [], 'etiquetas_top' => [], 'filtros' => ['dias' => 0]];
}
$k = $stats['kpis'] + [
    'conversaciones_nuevas' => 0, 'conversaciones_anterior' => 0, 'abiertas_ahora' => 0, 'pendientes_ahora' => 0, 'resueltas_periodo' => 0, 'resueltas_anterior' => 0,
    'tiempo_primera_respuesta_seg' => null, 'tiempo_primera_respuesta_fmt' => '—', 'tiempo_primera_respuesta_anterior_seg' => null,
    'tiempo_resolucion_seg' => null, 'tiempo_resolucion_fmt' => '—', 'tiempo_resolucion_anterior_seg' => null,
    'mensajes_enviados' => 0, 'mensajes_recibidos' => 0, 'mensajes_enviados_anterior' => 0, 'mensajes_recibidos_anterior' => 0,
    'contactos_nuevos' => 0, 'contactos_nuevos_anterior' => 0, 'pct_sin_responder_1h' => 0, 'pct_sin_responder_1h_anterior' => 0, 'sin_responder_1h_total' => 0,
];
$agentes = wa_dashboard_agentes($pdo);
$etiquetas = [];
try { $etiquetas = $pdo->query('SELECT id, nombre, color FROM wa_etiquetas WHERE activa = 1 ORDER BY nombre')->fetchAll(PDO::FETCH_ASSOC) ?: []; } catch (Throwable $e) {}
$agenteActual = wa_current_agent($pdo, wa_current_user_id());
$visionRestringida = !($agenteActual['rol'] === 'admin' || $agenteActual['ve_todas']);
$hayDatos = ($k['conversaciones_nuevas'] + $k['mensajes_enviados'] + $k['mensajes_recibidos'] + $k['resueltas_periodo'] + $k['contactos_nuevos']) > 0;
$hoy = date('Y-m-d');
$fmtDia = static fn(string $d): string => date('d/m/Y', strtotime($d) ?: time());
$etiquetaPeriodo = ['dia' => 'Hoy', 'semana' => 'Últimos 7 días', 'mes' => 'Últimos 30 días', 'anyo' => 'Últimos 12 meses', 'rango' => 'Rango personalizado'][$periodo] ?? 'Periodo';
$rangoTxt = $desde === $hasta ? $fmtDia($desde) : $fmtDia($desde) . ' – ' . $fmtDia($hasta);

/** Flecha de variación vs periodo anterior. $inverso=true → bajar es bueno (tiempos, % sin responder). */
$deltaHtml = static function ($actual, $anterior, bool $inverso = false): string {
    $d = wa_dashboard_delta($actual, $anterior);
    if ($d['dir'] === 'flat') { return '<span class="text-xs" style="color:#94a3b8">= sin cambios</span>'; }
    if ($d['dir'] === 'new') { return '<span class="text-xs font-medium" style="color:#0f766e">▲ nuevo</span>'; }
    $sube = $d['dir'] === 'up';
    $bueno = $inverso ? !$sube : $sube;
    $color = $bueno ? '#15803d' : '#b91c1c';
    return '<span class="text-xs font-medium" style="color:' . $color . '">' . ($sube ? '▲' : '▼') . ' ' . s($d['txt']) . '</span>';
};

/** Configs de gráficas en formato del wrapper del core (estilo Apex: chart.type/series/xaxis.categories/labels/colors). */
$serieDia = $stats['series']['por_dia'];
$serieAg = array_slice($stats['series']['por_agente'], 0, 10);
$serieEt = array_slice($stats['series']['por_etiqueta'], 0, 8);
$serieFr = $stats['series']['por_franja'];
$cfgDia = json_encode([
    'chart' => ['type' => 'line', 'height' => 240, 'toolbar' => ['show' => false]],
    'series' => [['name' => 'Conversaciones nuevas', 'data' => array_map(static fn($r) => (int) $r['total'], $serieDia)]],
    'xaxis' => ['categories' => array_map(static fn($r) => (string) $r['etiqueta'], $serieDia)],
    'colors' => ['#128C7E'], 'stroke' => ['curve' => 'smooth'], 'dataLabels' => ['enabled' => false],
], JSON_UNESCAPED_UNICODE);
$cfgAgentes = json_encode([
    'chart' => ['type' => 'bar', 'height' => 240, 'toolbar' => ['show' => false]],
    'series' => [
        ['name' => 'Abiertas', 'data' => array_map(static fn($a) => (int) $a['abiertas'], $serieAg)],
        ['name' => 'Resueltas', 'data' => array_map(static fn($a) => (int) $a['resueltas'], $serieAg)],
    ],
    'xaxis' => ['categories' => array_map(static fn($a) => mb_substr((string) $a['nombre'], 0, 18), $serieAg)],
    'colors' => ['#F59E0B', '#25D366'], 'dataLabels' => ['enabled' => false],
], JSON_UNESCAPED_UNICODE);
$cfgTiempos = json_encode([
    'chart' => ['type' => 'bar', 'height' => 240, 'toolbar' => ['show' => false]],
    'series' => [['name' => 'Minutos hasta la 1ª respuesta', 'data' => array_map(static fn($a) => $a['t_primera_min'] !== null ? (float) $a['t_primera_min'] : 0, $serieAg)]],
    'xaxis' => ['categories' => array_map(static fn($a) => mb_substr((string) $a['nombre'], 0, 18), $serieAg)],
    'colors' => ['#128C7E'], 'dataLabels' => ['enabled' => false], 'unit' => 'min',
], JSON_UNESCAPED_UNICODE);
$cfgEtiquetas = json_encode([
    'chart' => ['type' => 'donut', 'height' => 240, 'toolbar' => ['show' => false]],
    'series' => array_map(static fn($e) => (int) $e['total'], $serieEt),
    'labels' => array_map(static fn($e) => (string) $e['nombre'], $serieEt),
    'colors' => array_map(static fn($e) => preg_match('/^#[0-9a-fA-F]{6}$/', (string) $e['color']) ? (string) $e['color'] : '#25D366', $serieEt),
], JSON_UNESCAPED_UNICODE);
$cfgFranjas = json_encode([
    'chart' => ['type' => 'bar', 'height' => 240, 'toolbar' => ['show' => false]],
    'plotOptions' => ['bar' => ['horizontal' => true]],
    'series' => [['name' => 'Mensajes', 'data' => array_map(static fn($r) => (int) $r['total'], $serieFr)]],
    'xaxis' => ['categories' => array_map(static fn($r) => (string) $r['franja'], $serieFr)],
    'colors' => ['#25D366'], 'dataLabels' => ['enabled' => false],
], JSON_UNESCAPED_UNICODE);
$totalFranjas = array_sum(array_map(static fn($r) => (int) $r['total'], $serieFr));
$totalEtiquetas = array_sum(array_map(static fn($e) => (int) $e['total'], $serieEt));

$baseQs = ['periodo' => $periodo, 'desde' => $desde, 'hasta' => $hasta, 'agente_id' => $agenteId, 'etiqueta_id' => $etiquetaId];
$estadoChip = static function (string $estado): string {
    $map = ['abierta' => ['#dcfce7', '#166534', 'Abierta'], 'pendiente' => ['#fef3c7', '#92400e', 'Pendiente'], 'resuelta' => ['#e2e8f0', '#334155', 'Resuelta']];
    [$bg, $fg, $txt] = $map[$estado] ?? ['#e2e8f0', '#334155', $estado];
    return '<span class="rounded-full px-2 py-0.5 text-xs font-medium" style="background:' . $bg . ';color:' . $fg . '">' . s($txt) . '</span>';
};

$accionesHtml = '<button type="button" id="wa-dash-ia-btn" class="inline-flex items-center gap-1.5 rounded-lg px-3 py-2 text-sm font-medium" style="background:var(--wa-dark);color:#fff">'
    . '<i data-lucide="sparkles" style="width:15px;height:15px"></i>Informe IA</button>'
    . '<details class="relative" id="wa-dash-export"><summary class="inline-flex items-center gap-1.5 rounded-lg px-3 py-2 text-sm font-medium cursor-pointer select-none" style="background:#fff;color:#334155;border:1px solid #e2e8f0;list-style:none">'
    . '<i data-lucide="download" style="width:15px;height:15px"></i>Exportar<i data-lucide="chevron-down" style="width:14px;height:14px"></i></summary>'
    . '<div class="absolute right-0 mt-2 rounded-2xl border bg-white p-4 shadow-lg" style="width:320px;z-index:40">'
    . '<form method="get" action="router.php" hx-boost="false" target="_blank" class="space-y-3 text-sm" id="wa-dash-export-form">'
    . '<input type="hidden" name="view" value="wa_dashboard"><input type="hidden" name="action" value="dashboard_export">'
    . '<input type="hidden" name="desde" value="' . s($desde) . '"><input type="hidden" name="hasta" value="' . s($hasta) . '">'
    . '<input type="hidden" name="agente_id" value="' . (int) $agenteId . '"><input type="hidden" name="etiqueta_id" value="' . (int) $etiquetaId . '">'
    . '<p class="font-semibold" style="color:#0f172a">Exportar conversaciones</p>'
    . '<label class="flex items-center gap-2"><input type="radio" name="periodo" value="activo" checked> Filtros actuales <span style="color:#64748b">(' . s($rangoTxt) . ')</span></label>'
    . '<label class="flex items-center gap-2 flex-wrap"><input type="radio" name="periodo" value="mes"> Por mes '
    . '<select name="periodo_mes_m" class="rounded-lg border px-2 py-1">' . implode('', array_map(static fn($m) => '<option value="' . $m . '"' . ($m === (int) date('n') ? ' selected' : '') . '>' . ['', 'Ene', 'Feb', 'Mar', 'Abr', 'May', 'Jun', 'Jul', 'Ago', 'Sep', 'Oct', 'Nov', 'Dic'][$m] . '</option>', range(1, 12))) . '</select>'
    . '<input type="number" name="periodo_mes_y" value="' . date('Y') . '" min="2000" max="2100" class="rounded-lg border px-2 py-1" style="width:80px"></label>'
    . '<label class="flex items-center gap-2"><input type="radio" name="periodo" value="anyo"> Por año <input type="number" name="periodo_anyo" value="' . date('Y') . '" min="2000" max="2100" class="rounded-lg border px-2 py-1" style="width:80px"></label>'
    . '<label class="flex items-center gap-2 flex-wrap"><input type="radio" name="periodo" value="rango"> Rango '
    . '<input type="date" name="periodo_desde" value="' . s($desde) . '" class="rounded-lg border px-2 py-1"> <input type="date" name="periodo_hasta" value="' . s($hasta) . '" class="rounded-lg border px-2 py-1"></label>'
    . '<label class="flex items-center gap-2"><input type="radio" name="periodo" value="todo"> Todo el histórico</label>'
    . '<div class="flex items-center gap-2 pt-1"><select name="formato" class="rounded-lg border px-2 py-1.5 flex-1"><option value="csv">CSV</option><option value="excel">Excel</option><option value="pdf">PDF</option></select>'
    . '<button type="submit" class="rounded-lg px-3 py-1.5 font-medium" style="background:var(--wa-green);color:#0b3d2e">Descargar</button></div>'
    . '</form></div></details>';

wa_shell_open($pdo, [
    'active' => 'wa_dashboard',
    'title' => 'WhatsApp · Dashboard',
    'description' => 'Métricas de atención por WhatsApp: volumen, tiempos de respuesta, agentes y etiquetas.',
    'actions_html' => $accionesHtml,
]);
?>
<style>
#wa-dash .wa-card{background:#fff;border:1px solid #e2e8f0;border-radius:1rem}
#wa-dash .wa-kpi{padding:14px 16px;display:flex;flex-direction:column;gap:4px;min-height:96px}
#wa-dash .wa-kpi .wa-kpi-l{font-size:12px;color:#64748b;display:flex;align-items:center;gap:6px}
#wa-dash .wa-kpi .wa-kpi-v{font-size:26px;font-weight:700;color:#0f172a;line-height:1.1}
#wa-dash .wa-kpi.wa-click{cursor:pointer;transition:box-shadow .15s}
#wa-dash .wa-kpi.wa-click:hover{box-shadow:0 6px 18px rgba(18,140,126,.15);border-color:var(--wa-dark)}
#wa-dash table{width:100%;border-collapse:collapse;font-size:13px}
#wa-dash th{font-size:11px;text-transform:uppercase;letter-spacing:.04em;color:#64748b;text-align:left;padding:8px 10px;border-bottom:1px solid #e2e8f0;font-weight:600}
#wa-dash td{padding:8px 10px;border-bottom:1px solid #f1f5f9;color:#1e293b;vertical-align:middle}
#wa-dash tr:last-child td{border-bottom:0}
#wa-dash .wa-grid-kpi{display:grid;grid-template-columns:repeat(auto-fit,minmax(210px,1fr));gap:12px}
#wa-dash .wa-grid-2{display:grid;grid-template-columns:repeat(auto-fit,minmax(320px,1fr));gap:12px}
#wa-dash .wa-grid-3{display:grid;grid-template-columns:repeat(auto-fit,minmax(300px,1fr));gap:12px}
#wa-dash .wa-chart{min-height:240px;width:100%}
#wa-dash .wa-empty{display:flex;flex-direction:column;align-items:center;justify-content:center;gap:6px;color:#94a3b8;font-size:13px;min-height:200px;text-align:center}
#wa-dash summary::-webkit-details-marker{display:none}
#wa-dash-export summary::-webkit-details-marker{display:none}
#wa-dash select,#wa-dash input[type=date]{border:1px solid #e2e8f0;border-radius:.5rem;padding:6px 10px;font-size:13px;background:#fff;color:#1e293b}
#wa-dash .wa-h{font-size:14px;font-weight:600;color:#0f172a;display:flex;align-items:center;gap:6px;margin:0}
#wa-dash .wa-sub{font-size:12px;color:#64748b}
#wa-dash a.wa-link{color:var(--wa-dark);font-weight:500;text-decoration:none}
#wa-dash a.wa-link:hover{text-decoration:underline}
</style>
<div id="wa-dash" class="space-y-4">

    <!-- Filtros -->
    <form id="wa-dash-filtros" class="wa-card p-3" method="get" action="router.php" hx-get="router.php" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true">
        <input type="hidden" name="view" value="wa_dashboard">
        <div class="flex flex-wrap items-end gap-3">
            <label class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?> flex flex-col gap-1" style="color:#64748b">Periodo
                <select name="periodo" data-wa-filter="periodo">
                    <?php foreach (['dia' => 'Hoy', 'semana' => 'Últimos 7 días', 'mes' => 'Últimos 30 días', 'anyo' => 'Últimos 12 meses', 'rango' => 'Rango personalizado'] as $v => $l): ?>
                        <option value="<?= s($v) ?>"<?= $periodo === $v ? ' selected' : '' ?>><?= s($l) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <div id="wa-dash-rango" class="flex items-end gap-2"<?= $periodo === 'rango' ? '' : ' hidden' ?>>
                <label class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?> flex flex-col gap-1" style="color:#64748b">Desde <input type="date" name="desde" value="<?= s($desde) ?>" max="<?= s($hoy) ?>"></label>
                <label class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?> flex flex-col gap-1" style="color:#64748b">Hasta <input type="date" name="hasta" value="<?= s($hasta) ?>" max="<?= s($hoy) ?>"></label>
                <button type="submit" class="rounded-lg px-3 py-1.5 text-sm font-medium" style="background:var(--wa-dark);color:#fff">Aplicar</button>
            </div>
            <label class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?> flex flex-col gap-1" style="color:#64748b">Agente
                <select name="agente_id" data-wa-filter="agente" style="min-width:160px">
                    <option value="0">Todos los agentes</option>
                    <?php foreach ($agentes as $a): ?>
                        <option value="<?= (int) $a['usuario_id'] ?>"<?= $agenteId === (int) $a['usuario_id'] ? ' selected' : '' ?>><?= s($a['nombre']) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?> flex flex-col gap-1" style="color:#64748b">Etiqueta
                <select name="etiqueta_id" data-wa-filter="etiqueta" style="min-width:160px">
                    <option value="0">Todas las etiquetas</option>
                    <?php foreach ($etiquetas as $e): ?>
                        <option value="<?= (int) $e['id'] ?>"<?= $etiquetaId === (int) $e['id'] ? ' selected' : '' ?>><?= s($e['nombre']) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <div class="ml-auto text-right">
                <div class="text-xs font-medium" style="color:#0f172a"><?= s($etiquetaPeriodo) ?> · <?= s($rangoTxt) ?></div>
                <div class="text-xs" style="color:#94a3b8">Comparado con <?= s($fmtDia($k['periodo_anterior_desde'] ?? $desde)) ?> – <?= s($fmtDia($k['periodo_anterior_hasta'] ?? $hasta)) ?></div>
                <?php if ($visionRestringida): ?><div class="text-xs" style="color:#b45309">Ves solo tus conversaciones y las sin asignar</div><?php endif; ?>
            </div>
        </div>
    </form>

    <?php if ($errorStats !== ''): ?>
        <div class="rounded-xl px-4 py-3 text-sm" style="background:#fee2e2;color:#b91c1c" role="alert">No se han podido calcular las métricas: <?= s($errorStats) ?></div>
    <?php endif; ?>

    <!-- KPIs -->
    <div class="wa-grid-kpi">
        <div class="wa-card wa-kpi">
            <div class="wa-kpi-l"><i data-lucide="message-square-plus" style="width:14px;height:14px;color:var(--wa-dark)"></i>Conversaciones nuevas</div>
            <div class="wa-kpi-v"><?= (int) $k['conversaciones_nuevas'] ?></div>
            <div><?= $deltaHtml($k['conversaciones_nuevas'], $k['conversaciones_anterior']) ?> <span class="text-xs" style="color:#94a3b8">· antes <?= (int) $k['conversaciones_anterior'] ?></span></div>
        </div>
        <div class="wa-card wa-kpi">
            <div class="wa-kpi-l"><i data-lucide="inbox" style="width:14px;height:14px;color:var(--wa-dark)"></i>Estado de la bandeja</div>
            <div class="flex items-end gap-3 flex-wrap">
                <div><div class="wa-kpi-v" style="color:#15803d"><?= (int) $k['abiertas_ahora'] ?></div><div class="text-xs" style="color:#64748b">Abiertas ahora</div></div>
                <div><div class="wa-kpi-v" style="color:#b45309"><?= (int) $k['pendientes_ahora'] ?></div><div class="text-xs" style="color:#64748b">Pendientes</div></div>
                <div><div class="wa-kpi-v" style="color:#334155"><?= (int) $k['resueltas_periodo'] ?></div><div class="text-xs" style="color:#64748b">Resueltas</div></div>
            </div>
            <div><?= $deltaHtml($k['resueltas_periodo'], $k['resueltas_anterior']) ?> <span class="text-xs" style="color:#94a3b8">resueltas vs. anterior</span></div>
        </div>
        <div class="wa-card wa-kpi">
            <div class="wa-kpi-l"><i data-lucide="timer" style="width:14px;height:14px;color:var(--wa-dark)"></i>T. medio primera respuesta</div>
            <div class="wa-kpi-v" style="font-size:22px"><?= s($k['tiempo_primera_respuesta_fmt']) ?></div>
            <div><?= $deltaHtml($k['tiempo_primera_respuesta_seg'], $k['tiempo_primera_respuesta_anterior_seg'], true) ?> <span class="text-xs" style="color:#94a3b8">· antes <?= s($k['tiempo_primera_respuesta_anterior_fmt'] ?? '—') ?></span></div>
        </div>
        <div class="wa-card wa-kpi">
            <div class="wa-kpi-l"><i data-lucide="check-check" style="width:14px;height:14px;color:var(--wa-dark)"></i>T. medio de resolución</div>
            <div class="wa-kpi-v" style="font-size:22px"><?= s($k['tiempo_resolucion_fmt']) ?></div>
            <div><?= $deltaHtml($k['tiempo_resolucion_seg'], $k['tiempo_resolucion_anterior_seg'], true) ?> <span class="text-xs" style="color:#94a3b8">· antes <?= s($k['tiempo_resolucion_anterior_fmt'] ?? '—') ?></span></div>
        </div>
        <div class="wa-card wa-kpi">
            <div class="wa-kpi-l"><i data-lucide="arrow-left-right" style="width:14px;height:14px;color:var(--wa-dark)"></i>Mensajes</div>
            <div class="flex items-end gap-3 flex-wrap">
                <div><div class="wa-kpi-v" style="color:var(--wa-dark)"><?= (int) $k['mensajes_enviados'] ?></div><div class="text-xs" style="color:#64748b">Enviados</div></div>
                <div><div class="wa-kpi-v"><?= (int) $k['mensajes_recibidos'] ?></div><div class="text-xs" style="color:#64748b">Recibidos</div></div>
            </div>
            <div><?= $deltaHtml($k['mensajes_enviados'] + $k['mensajes_recibidos'], $k['mensajes_enviados_anterior'] + $k['mensajes_recibidos_anterior']) ?> <span class="text-xs" style="color:#94a3b8">total vs. anterior</span></div>
        </div>
        <div class="wa-card wa-kpi">
            <div class="wa-kpi-l"><i data-lucide="user-plus" style="width:14px;height:14px;color:var(--wa-dark)"></i>Contactos nuevos</div>
            <div class="wa-kpi-v"><?= (int) $k['contactos_nuevos'] ?></div>
            <div><?= $deltaHtml($k['contactos_nuevos'], $k['contactos_nuevos_anterior']) ?> <span class="text-xs" style="color:#94a3b8">· antes <?= (int) $k['contactos_nuevos_anterior'] ?></span></div>
        </div>
        <div class="wa-card wa-kpi wa-click" data-wa-toggle="wa-dash-sin-responder" role="button" tabindex="0" aria-expanded="false" aria-controls="wa-dash-sin-responder" title="Ver las conversaciones afectadas">
            <div class="wa-kpi-l"><i data-lucide="alarm-clock" style="width:14px;height:14px;color:#dc2626"></i>Sin responder &gt; 1 h <i data-lucide="chevron-down" style="width:13px;height:13px;margin-left:auto"></i></div>
            <div class="wa-kpi-v" style="color:<?= (float) $k['pct_sin_responder_1h'] > 0 ? '#dc2626' : '#0f172a' ?>"><?= s(rtrim(rtrim(number_format((float) $k['pct_sin_responder_1h'], 1, ',', '.'), '0'), ',')) ?> %</div>
            <div><?= $deltaHtml($k['pct_sin_responder_1h'], $k['pct_sin_responder_1h_anterior'], true) ?> <span class="text-xs" style="color:#94a3b8">· <?= (int) $k['sin_responder_1h_total'] ?> conversación(es)</span></div>
        </div>
    </div>

    <!-- Desplegable: conversaciones sin responder > 1 h -->
    <div id="wa-dash-sin-responder" class="wa-card overflow-hidden" hidden>
        <div class="px-4 py-3 flex items-center gap-2" style="border-bottom:1px solid #e2e8f0">
            <h3 class="wa-h"><i data-lucide="alarm-clock" style="width:15px;height:15px;color:#dc2626"></i>Conversaciones sin responder en más de 1 hora</h3>
            <span class="wa-sub">del periodo seleccionado</span>
            <button type="button" class="ml-auto text-xs" style="color:#64748b" data-wa-toggle="wa-dash-sin-responder">Cerrar</button>
        </div>
        <?php if (empty($stats['sin_responder_1h'])): ?>
            <div class="wa-empty" style="min-height:90px"><i data-lucide="party-popper" style="width:20px;height:20px"></i>Todas las conversaciones del periodo se respondieron en menos de 1 hora.</div>
        <?php else: ?>
            <div style="overflow-x:auto"><table>
                <thead><tr><th>Contacto</th><th>Teléfono</th><th>Estado</th><th>Agente</th><th>Primer mensaje</th><th>Espera</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($stats['sin_responder_1h'] as $c): ?>
                    <tr>
                        <td class="font-medium"><?= s($c['nombre']) ?></td>
                        <td style="color:#64748b"><?= s($c['telefono']) ?></td>
                        <td><?= $estadoChip($c['estado']) ?></td>
                        <td><?= s($c['agente']) ?></td>
                        <td style="color:#64748b"><?= s($fmtDia($c['primer_mensaje_en']) . ' ' . date('H:i', strtotime($c['primer_mensaje_en']) ?: 0)) ?></td>
                        <td style="color:<?= $c['respondida'] ? '#b45309' : '#dc2626' ?>;font-weight:600"><?= s($c['espera_fmt']) ?><?= $c['respondida'] ? '' : ' <span class="text-xs font-normal">(sin respuesta)</span>' ?></td>
                        <td><a class="wa-link text-xs" <?= wa_nav_attrs('router.php?view=wa_inbox&conversacion=' . (int) $c['id']) ?>>Abrir en bandeja →</a></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table></div>
        <?php endif; ?>
    </div>

    <!-- Informe IA -->
    <div class="wa-card p-4" id="wa-dash-ia">
        <div class="flex items-center gap-2 flex-wrap">
            <h3 class="wa-h"><i data-lucide="sparkles" style="width:15px;height:15px;color:var(--wa-dark)"></i>Informe IA del periodo</h3>
            <span id="wa-dash-ia-origen" class="rounded-full px-2 py-0.5 text-xs" style="background:#f1f5f9;color:#475569" hidden></span>
            <button type="button" class="ml-auto inline-flex items-center gap-1.5 rounded-lg px-3 py-1.5 text-sm font-medium" style="background:#fff;color:var(--wa-dark);border:1px solid var(--wa-dark)" data-wa-ia-generar>
                <i data-lucide="refresh-cw" style="width:14px;height:14px"></i>Generar informe
            </button>
        </div>
        <p id="wa-dash-ia-texto" class="text-sm mt-3" style="color:#334155;line-height:1.6;white-space:pre-line">Pulsa «Informe IA» para obtener un análisis narrativo del periodo: volumen, variación, agente destacado, cuellos de botella y recomendaciones.</p>
    </div>

    <?php if (!$hayDatos): ?>
        <div class="wa-card">
            <div class="wa-empty" style="min-height:160px">
                <i data-lucide="bar-chart-2" style="width:28px;height:28px"></i>
                <div class="font-medium" style="color:#475569">No hay actividad de WhatsApp en este periodo</div>
                <div>Prueba con otro periodo o quita los filtros de agente y etiqueta.</div>
            </div>
        </div>
    <?php endif; ?>

    <!-- Gráficas -->
    <div class="wa-grid-2">
        <div class="wa-card p-4">
            <h3 class="wa-h"><i data-lucide="trending-up" style="width:15px;height:15px;color:var(--wa-dark)"></i>Conversaciones nuevas por día</h3>
            <?php if ((int) $k['conversaciones_nuevas'] > 0): ?>
                <div class="wa-chart mt-2" data-wa-chart="dia" data-crm-chart="echarts" data-chart-config="<?= s($cfgDia) ?>"></div>
            <?php else: ?>
                <div class="wa-empty"><i data-lucide="line-chart" style="width:22px;height:22px"></i>Sin conversaciones nuevas en el periodo.</div>
            <?php endif; ?>
        </div>
        <div class="wa-card p-4">
            <h3 class="wa-h"><i data-lucide="users" style="width:15px;height:15px;color:var(--wa-dark)"></i>Abiertas / resueltas por agente</h3>
            <?php if ($serieAg !== []): ?>
                <div class="wa-chart mt-2" data-wa-chart="agentes" data-crm-chart="echarts" data-chart-config="<?= s($cfgAgentes) ?>"></div>
            <?php else: ?>
                <div class="wa-empty"><i data-lucide="users" style="width:22px;height:22px"></i>Sin actividad por agente en el periodo.</div>
            <?php endif; ?>
        </div>
        <div class="wa-card p-4">
            <h3 class="wa-h"><i data-lucide="timer" style="width:15px;height:15px;color:var(--wa-dark)"></i>Tiempo medio de primera respuesta por agente (min)</h3>
            <?php if ($serieAg !== [] && array_filter($serieAg, static fn($a) => $a['t_primera_min'] !== null) !== []): ?>
                <div class="wa-chart mt-2" data-wa-chart="tiempos" data-crm-chart="echarts" data-chart-config="<?= s($cfgTiempos) ?>"></div>
            <?php else: ?>
                <div class="wa-empty"><i data-lucide="timer" style="width:22px;height:22px"></i>Ninguna conversación del periodo tiene aún primera respuesta.</div>
            <?php endif; ?>
        </div>
        <div class="wa-card p-4">
            <h3 class="wa-h"><i data-lucide="tag" style="width:15px;height:15px;color:var(--wa-dark)"></i>Distribución por etiqueta</h3>
            <?php if ($totalEtiquetas > 0): ?>
                <div class="wa-chart mt-2" data-wa-chart="etiquetas" data-crm-chart="echarts" data-chart-config="<?= s($cfgEtiquetas) ?>"></div>
            <?php else: ?>
                <div class="wa-empty"><i data-lucide="tag" style="width:22px;height:22px"></i>Las conversaciones del periodo no tienen etiquetas.</div>
            <?php endif; ?>
        </div>
        <div class="wa-card p-4">
            <h3 class="wa-h"><i data-lucide="clock" style="width:15px;height:15px;color:var(--wa-dark)"></i>Mensajes por franja horaria</h3>
            <?php if ($totalFranjas > 0): ?>
                <div class="wa-chart mt-2" data-wa-chart="franjas" data-crm-chart="echarts" data-chart-config="<?= s($cfgFranjas) ?>"></div>
            <?php else: ?>
                <div class="wa-empty"><i data-lucide="clock" style="width:22px;height:22px"></i>Sin mensajes en el periodo.</div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Tablas -->
    <div class="wa-grid-3">
        <div class="wa-card overflow-hidden">
            <div class="px-4 py-3" style="border-bottom:1px solid #e2e8f0"><h3 class="wa-h"><i data-lucide="trophy" style="width:15px;height:15px;color:#F59E0B"></i>Ranking de agentes</h3></div>
            <?php if (empty($stats['ranking_agentes'])): ?>
                <div class="wa-empty" style="min-height:120px"><i data-lucide="users" style="width:20px;height:20px"></i>Sin conversaciones asignadas en el periodo.</div>
            <?php else: ?>
                <div style="overflow-x:auto"><table>
                    <thead><tr><th>#</th><th>Agente</th><th style="text-align:right">Atendidas</th><th style="text-align:right">Resueltas</th><th style="text-align:right">T. respuesta</th></tr></thead>
                    <tbody>
                    <?php foreach ($stats['ranking_agentes'] as $i => $a): ?>
                        <tr>
                            <td style="color:#94a3b8"><?= $i + 1 ?></td>
                            <td class="font-medium"><span class="inline-flex items-center gap-2"><?= wa_avatar_html($a['nombre'], 26) ?><?= s($a['nombre']) ?></span></td>
                            <td style="text-align:right"><?= (int) $a['atendidas'] ?></td>
                            <td style="text-align:right;color:#15803d;font-weight:600"><?= (int) $a['resueltas'] ?></td>
                            <td style="text-align:right"><?= s($a['t_primera_fmt']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table></div>
            <?php endif; ?>
        </div>
        <div class="wa-card overflow-hidden">
            <div class="px-4 py-3 flex items-center gap-2" style="border-bottom:1px solid #e2e8f0"><h3 class="wa-h"><i data-lucide="hourglass" style="width:15px;height:15px;color:#dc2626"></i>Más antiguas sin resolver</h3><span class="wa-sub">estado actual</span></div>
            <?php if (empty($stats['sin_resolver'])): ?>
                <div class="wa-empty" style="min-height:120px"><i data-lucide="check-circle-2" style="width:20px;height:20px;color:#15803d"></i>No hay conversaciones pendientes de resolver.</div>
            <?php else: ?>
                <div style="overflow-x:auto"><table>
                    <thead><tr><th>Contacto</th><th>Estado</th><th>Agente</th><th style="text-align:right">Antigüedad</th></tr></thead>
                    <tbody>
                    <?php foreach ($stats['sin_resolver'] as $c): ?>
                        <tr>
                            <td><a class="wa-link" <?= wa_nav_attrs('router.php?view=wa_inbox&conversacion=' . (int) $c['id']) ?>><?= s($c['nombre']) ?></a><?= $c['no_leidos'] > 0 ? ' <span class="rounded-full px-1.5 text-xs" style="background:var(--wa-green);color:#0b3d2e;font-weight:600">' . (int) $c['no_leidos'] . '</span>' : '' ?><div class="text-xs" style="color:#94a3b8"><?= s($c['telefono']) ?></div></td>
                            <td><?= $estadoChip($c['estado']) ?></td>
                            <td><?= s($c['agente']) ?></td>
                            <td style="text-align:right;font-weight:600;color:<?= $c['antiguedad_seg'] > 86400 ? '#dc2626' : '#b45309' ?>"><?= s($c['antiguedad_fmt']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table></div>
            <?php endif; ?>
        </div>
        <div class="wa-card overflow-hidden">
            <div class="px-4 py-3" style="border-bottom:1px solid #e2e8f0"><h3 class="wa-h"><i data-lucide="tags" style="width:15px;height:15px;color:var(--wa-dark)"></i>Etiquetas más usadas</h3></div>
            <?php if (empty($stats['etiquetas_top'])): ?>
                <div class="wa-empty" style="min-height:120px"><i data-lucide="tag" style="width:20px;height:20px"></i>Sin etiquetas en las conversaciones del periodo.</div>
            <?php else: ?>
                <div style="overflow-x:auto"><table>
                    <thead><tr><th>Etiqueta</th><th style="text-align:right">Conversaciones</th><th style="width:40%">Peso</th></tr></thead>
                    <tbody>
                    <?php $maxEt = max(1, (int) ($stats['etiquetas_top'][0]['total'] ?? 1)); foreach ($stats['etiquetas_top'] as $e): $pct = (int) round($e['total'] * 100 / $maxEt); $col = preg_match('/^#[0-9a-fA-F]{6}$/', (string) $e['color']) ? $e['color'] : '#25D366'; ?>
                        <tr>
                            <td><?= wa_tag_chip($e['nombre'], $e['color']) ?></td>
                            <td style="text-align:right;font-weight:600"><?= (int) $e['total'] ?></td>
                            <td><div style="height:8px;border-radius:9999px;background:#f1f5f9;overflow:hidden"><div style="height:100%;width:<?= $pct ?>%;background:<?= s($col) ?>"></div></div></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table></div>
            <?php endif; ?>
        </div>
    </div>
</div>

<script type="application/json" id="wa-dash-data"><?= json_encode(['filtros' => $baseQs, 'kpis' => $k, 'series' => $stats['series']], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
<script data-fragment-script="wa-dashboard">
(function () {
    var WA_DASH_JS = '1.0.0';
    var ECHARTS_CDN = 'https://cdnjs.cloudflare.com/ajax/libs/echarts/5.5.1/echarts.min.js';
    var ROOT_SEL = '[data-module-root="whatsapp"]';

    // ---------- Gráficas: se montan EN CADA render (no dependen del guard global) ----------
    function apexToEcharts(cfg) {
        cfg = cfg || {};
        var type = (cfg.chart && cfg.chart.type) || 'bar';
        var colors = cfg.colors || ['#128C7E', '#25D366', '#F59E0B', '#3B82F6', '#EF4444'];
        var base = { color: colors, tooltip: { trigger: type === 'donut' || type === 'pie' ? 'item' : 'axis', confine: true }, textStyle: { fontFamily: 'inherit', color: '#334155' } };
        if (type === 'donut' || type === 'pie') {
            var labels = cfg.labels || [];
            var data = (cfg.series || []).map(function (v, i) { return { name: labels[i] || ('#' + (i + 1)), value: v }; });
            return Object.assign(base, {
                legend: { bottom: 0, type: 'scroll', textStyle: { fontSize: 11 } },
                series: [{ type: 'pie', radius: type === 'donut' ? ['42%', '70%'] : '70%', center: ['50%', '45%'], data: data,
                    label: { show: false }, emphasis: { label: { show: true, fontSize: 12, formatter: '{b}: {c}' } }, itemStyle: { borderColor: '#fff', borderWidth: 2 } }]
            });
        }
        var cats = (cfg.xaxis && cfg.xaxis.categories) || [];
        var horizontal = !!(cfg.plotOptions && cfg.plotOptions.bar && cfg.plotOptions.bar.horizontal);
        var smooth = !!(cfg.stroke && cfg.stroke.curve === 'smooth');
        var series = (cfg.series || []).map(function (s, i) {
            var o = { name: s.name, type: type === 'line' ? 'line' : 'bar', data: s.data || [] };
            if (type === 'line') { o.smooth = smooth; o.symbolSize = 6; o.areaStyle = { opacity: 0.12 }; o.lineStyle = { width: 2.5 }; }
            else { o.barMaxWidth = 28; o.itemStyle = { borderRadius: horizontal ? [0, 4, 4, 0] : [4, 4, 0, 0] }; }
            return o;
        });
        var catAxis = { type: 'category', data: cats, axisLabel: { fontSize: 11, color: '#64748b', interval: cats.length > 16 ? 'auto' : 0, rotate: (!horizontal && cats.length > 12) ? 45 : 0 }, axisTick: { show: false }, axisLine: { lineStyle: { color: '#e2e8f0' } } };
        var valAxis = { type: 'value', minInterval: 1, axisLabel: { fontSize: 11, color: '#64748b' }, splitLine: { lineStyle: { color: '#f1f5f9' } } };
        return Object.assign(base, {
            grid: { left: 8, right: 12, top: series.length > 1 ? 34 : 12, bottom: 8, containLabel: true },
            legend: series.length > 1 ? { top: 0, textStyle: { fontSize: 11 } } : undefined,
            xAxis: horizontal ? valAxis : catAxis,
            yAxis: horizontal ? Object.assign({}, catAxis, { inverse: true }) : valAxis,
            series: series
        });
    }

    function renderRaw(el, cfg) {
        if (!window.echarts) { return; }
        var h = (cfg.chart && cfg.chart.height) || 240;
        el.style.height = h + 'px';
        var inst = window.echarts.getInstanceByDom(el);
        if (inst) { inst.dispose(); }
        inst = window.echarts.init(el, null, { renderer: 'canvas' });
        inst.setOption(apexToEcharts(cfg));
        var ro;
        if (window.ResizeObserver) {
            ro = new ResizeObserver(function () { try { inst.resize(); } catch (e) {} });
            ro.observe(el);
        }
        el.setAttribute('data-wa-mounted', WA_DASH_JS);
    }

    function loadEcharts(cb) {
        if (window.echarts) { cb(); return; }
        var existing = document.querySelector('script[data-wa-echarts]');
        if (existing) { existing.addEventListener('load', cb); return; }
        var sc = document.createElement('script');
        sc.src = ECHARTS_CDN; sc.async = true; sc.setAttribute('data-wa-echarts', '1');
        sc.addEventListener('load', cb);
        sc.addEventListener('error', function () { if (window.waToast) waToast('No se ha podido cargar la librería de gráficas.', false); });
        document.head.appendChild(sc);
    }

    function mountCharts() {
        var dataEl = document.getElementById('wa-dash-data');
        if (!dataEl) { return; }
        var charts = Array.prototype.slice.call(document.querySelectorAll('#wa-dash [data-wa-chart]'));
        if (!charts.length) { return; }
        if (window.CRMECharts) {
            // Producción: el runtime del core monta el markup declarativo data-crm-chart.
            try {
                if (typeof CRMECharts.autoMount === 'function') {
                    var root = document.querySelector(ROOT_SEL) || document;
                    try { CRMECharts.autoMount(root); } catch (e) { CRMECharts.autoMount(); }
                }
                return;
            } catch (e) { /* si el wrapper falla, seguimos con el fallback raw */ }
        }
        loadEcharts(function () {
            charts.forEach(function (el) {
                var cfg = {};
                try { cfg = JSON.parse(el.getAttribute('data-chart-config') || '{}'); } catch (e) { return; }
                renderRaw(el, cfg);
            });
        });
    }
    mountCharts();
    if (window.waIcons) { waIcons(); } else if (window.lucide && lucide.createIcons) { try { lucide.createIcons(); } catch (e) {} }

    // ---------- Listeners de documento: guard versionado (una sola vez por versión) ----------
    if (window.__waDashVersion === WA_DASH_JS) { return; }
    if (window.__waDashTeardown) { window.__waDashTeardown.forEach(function (off) { try { off(); } catch (e) {} }); }
    window.__waDashTeardown = [];
    window.__waDashVersion = WA_DASH_JS;
    function on(tipo, fn, captura) {
        document.addEventListener(tipo, fn, captura);
        window.__waDashTeardown.push(function () { document.removeEventListener(tipo, fn, captura); });
    }

    function filtros() {
        var f = document.getElementById('wa-dash-filtros');
        var out = {};
        if (!f) { return out; }
        new FormData(f).forEach(function (v, k) { if (k !== 'view') out[k] = v; });
        return out;
    }

    function toggle(id, btn) {
        var panel = document.getElementById(id);
        if (!panel) { return; }
        var abrir = panel.hasAttribute('hidden');
        if (abrir) { panel.removeAttribute('hidden'); } else { panel.setAttribute('hidden', ''); }
        document.querySelectorAll('[data-wa-toggle="' + id + '"][aria-expanded]').forEach(function (b) { b.setAttribute('aria-expanded', abrir ? 'true' : 'false'); });
        if (abrir && panel.scrollIntoView) { try { panel.scrollIntoView({ behavior: 'smooth', block: 'nearest' }); } catch (e) {} }
    }

    function generarInforme() {
        var panel = document.getElementById('wa-dash-ia');
        var texto = document.getElementById('wa-dash-ia-texto');
        var origen = document.getElementById('wa-dash-ia-origen');
        if (!panel || !texto || !window.waPost) { return; }
        var botones = [document.getElementById('wa-dash-ia-btn'), panel.querySelector('[data-wa-ia-generar]')].filter(Boolean);
        botones.forEach(function (b) { b.disabled = true; b.style.opacity = '.6'; });
        origen.setAttribute('hidden', '');
        texto.style.color = '#64748b';
        texto.textContent = 'Analizando el periodo… esto puede tardar unos segundos.';
        panel.scrollIntoView && panel.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
        var url = 'router.php?view=wa_dashboard&action=dashboard_ai_report';
        waPost(url, filtros()).then(function (r) {
            botones.forEach(function (b) { b.disabled = false; b.style.opacity = ''; });
            if (r && r.ok && r.informe) {
                texto.style.color = '#334155';
                texto.textContent = r.informe;
                origen.textContent = r.origen === 'ia' ? 'Generado con IA' : 'Resumen automático (sin IA)';
                origen.style.background = r.origen === 'ia' ? '#dcfce7' : '#f1f5f9';
                origen.style.color = r.origen === 'ia' ? '#166534' : '#475569';
                origen.removeAttribute('hidden');
            } else {
                var err = (r && r.error) || 'No se ha podido generar el informe.';
                texto.style.color = '#b91c1c';
                texto.textContent = err;
                if (window.waToast) waToast(err, false);
            }
        });
    }

    on('click', function (ev) {
        var t = ev.target.closest && ev.target.closest('[data-wa-toggle], #wa-dash-ia-btn, [data-wa-ia-generar]');
        if (!t || !t.closest(ROOT_SEL)) { return; }
        ev.preventDefault();
        if (t.hasAttribute('data-wa-toggle')) { toggle(t.getAttribute('data-wa-toggle'), t); return; }
        generarInforme();
    });
    on('keydown', function (ev) {
        if (ev.key !== 'Enter' && ev.key !== ' ') { return; }
        var t = ev.target.closest && ev.target.closest('[data-wa-toggle][role="button"]');
        if (!t) { return; }
        ev.preventDefault(); toggle(t.getAttribute('data-wa-toggle'), t);
    });
    // Filtros: cambiar un select recarga la vista (hx-get del form). "Rango" muestra las fechas y espera a "Aplicar".
    on('change', function (ev) {
        var sel = ev.target.closest && ev.target.closest('#wa-dash-filtros select[data-wa-filter]');
        if (!sel) { return; }
        var form = sel.form;
        var rango = document.getElementById('wa-dash-rango');
        if (sel.getAttribute('data-wa-filter') === 'periodo') {
            if (sel.value === 'rango') { if (rango) { rango.removeAttribute('hidden'); var d = rango.querySelector('input[name="desde"]'); if (d) d.focus(); } return; }
            if (rango) { rango.setAttribute('hidden', ''); }
        }
        if (form) { if (form.requestSubmit) form.requestSubmit(); else if (window.htmx) htmx.trigger(form, 'submit'); }
    });
    // Cerrar el dropdown Exportar al hacer clic fuera.
    on('click', function (ev) {
        var det = document.getElementById('wa-dash-export');
        if (det && det.open && !det.contains(ev.target)) { det.removeAttribute('open'); }
    });
    // Tras un swap HTMX que vuelva a pintar esta vista, el propio script (re-ejecutado) monta las gráficas.
})();
</script>
<?php wa_shell_close(); ?>
