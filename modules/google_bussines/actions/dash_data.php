<?php
/**
 * GOOGLE BUSINESS · Acción dash_data (GET) — devuelve en JSON los KPIs de
 * métricas y las series de las 3 gráficas del dashboard (interacción diaria,
 * evolución del ranking medio y comparativa de vistas entre fichas) para el
 * periodo/cliente/ficha pedidos. La vista la consume con fetch (Accept:
 * application/json) para redibujar al cambiar el periodo sin recargar.
 *
 * Filtros GET: periodo (nº de días | dia|semana|mes|anio | custom),
 * desde/hasta (YYYY-MM-DD, solo con periodo=custom), cliente_id, listing_id.
 * gb_metricas.fecha y gb_rankings.fecha ya son YYYY-MM-DD → se agrupa directo
 * por la columna y los rangos van SIEMPRE como binds calculados en PHP.
 */
require_once __DIR__ . '/_guard.php';
$guard = gb_action_bootstrap(__FILE__, ['gb_dashboard.ver'], ['GET']);
if (!$guard['ok']) return $guard;
require_once __DIR__ . '/../includes/helpers.php';

$pdo = $GLOBALS['pdo'];

// ── Resolución del periodo (rango actual + rango anterior de igual longitud) ─
$mapa = ['dia' => 1, 'semana' => 7, 'mes' => 30, 'anio' => 365, 'año' => 365];
$raw  = trim((string)($_GET['periodo'] ?? '30'));
$esFecha = static fn($v): bool => (bool)preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$v) && strtotime((string)$v) !== false;
if ($raw === 'custom') {
    $desde = $esFecha($_GET['desde'] ?? '') ? (string)$_GET['desde'] : date('Y-m-d', strtotime('-29 days'));
    $hasta = $esFecha($_GET['hasta'] ?? '') ? (string)$_GET['hasta'] : date('Y-m-d');
    if ($desde > $hasta) { [$desde, $hasta] = [$hasta, $desde]; }
    $dias = (int)floor((strtotime($hasta) - strtotime($desde)) / 86400) + 1;
    $dias = max(1, min(730, $dias));
} else {
    $dias  = $mapa[$raw] ?? (int)$raw;
    $dias  = max(1, min(730, $dias ?: 30));
    $hasta = date('Y-m-d');
    $desde = date('Y-m-d', strtotime($hasta . ' -' . ($dias - 1) . ' days'));
}
$prevHasta = date('Y-m-d', strtotime($desde . ' -1 day'));
$prevDesde = date('Y-m-d', strtotime($desde . ' -' . $dias . ' days'));

// ── Ámbito de fichas (cliente / ficha concreta, soft delete SIEMPRE) ─────────
$fCliente = (int)($_GET['cliente_id'] ?? 0);
$fListing = (int)($_GET['listing_id'] ?? 0);
$scope = [];
foreach (gb_listings_activos() as $f) {
    if ($fCliente && (int)$f['cliente_id'] !== $fCliente) continue;
    if ($fListing && (int)$f['id'] !== $fListing) continue;
    $scope[] = (int)$f['id'];
}
$in = $scope ? implode(',', $scope) : '0';

// ── KPIs de métricas con delta vs periodo anterior ───────────────────────────
$suma = static function (string $d1, string $d2) use ($pdo, $in): array {
    $st = $pdo->prepare("SELECT COALESCE(SUM(vistas),0) v, COALESCE(SUM(clicks_web),0) c,
                                COALESCE(SUM(llamadas),0) l, COALESCE(SUM(rutas),0) r
                           FROM gb_metricas WHERE listing_id IN ($in) AND fecha BETWEEN ? AND ?");
    $st->execute([$d1, $d2]);
    return array_map('intval', $st->fetch(PDO::FETCH_ASSOC) ?: ['v' => 0, 'c' => 0, 'l' => 0, 'r' => 0]);
};
$delta = static function (int $cur, int $prev): array {
    if ($prev <= 0) {
        return ['pct' => null, 'dir' => $cur > 0 ? 'up' : 'flat', 'txt' => $cur > 0 ? 'nuevo' : 'sin datos previos'];
    }
    $p = ($cur - $prev) * 100 / $prev;
    $dir = $p > 0.05 ? 'up' : ($p < -0.05 ? 'down' : 'flat');
    return ['pct' => round($p, 1), 'dir' => $dir, 'txt' => ($p >= 0 ? '+' : '') . number_format($p, 1, ',', '.') . '%'];
};
$cur  = $suma($desde, $hasta);
$prev = $suma($prevDesde, $prevHasta);

// Nº reseñas del periodo (KPI dependiente del periodo, también con delta)
$nRes = static function (string $d1, string $d2) use ($pdo, $in): int {
    $st = $pdo->prepare("SELECT COUNT(*) FROM gb_reviews WHERE listing_id IN ($in) AND fecha BETWEEN ? AND ?");
    $st->execute([$d1, $d2 . ' 23:59:59']);
    return (int)$st->fetchColumn();
};
$resCur = $nRes($desde, $hasta);
$resPrev = $nRes($prevDesde, $prevHasta);

$kpis = [];
foreach ([['vistas', $cur['v'], $prev['v']], ['clicks', $cur['c'], $prev['c']],
          ['llamadas', $cur['l'], $prev['l']], ['rutas', $cur['r'], $prev['r']],
          ['resenas', $resCur, $resPrev]] as [$k, $c0, $p0]) {
    $d = $delta($c0, $p0);
    $kpis[$k] = ['val' => gb_num($c0), 'raw' => $c0, 'prev' => $p0, 'delta' => $d['txt'], 'dir' => $d['dir']];
}

// ── Serie 1 · interacción diaria (4 series, huecos rellenos a 0) ─────────────
$st = $pdo->prepare("SELECT fecha, COALESCE(SUM(vistas),0) v, COALESCE(SUM(clicks_web),0) c,
                            COALESCE(SUM(llamadas),0) l, COALESCE(SUM(rutas),0) r
                       FROM gb_metricas WHERE listing_id IN ($in) AND fecha BETWEEN ? AND ?
                      GROUP BY fecha ORDER BY fecha");
$st->execute([$desde, $hasta]);
$porDia = [];
foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) $porDia[$r['fecha']] = $r;
$cats = []; $sV = []; $sC = []; $sL = []; $sR = [];
for ($t = strtotime($desde), $fin = strtotime($hasta); $t <= $fin; $t += 86400) {
    $f = date('Y-m-d', $t);
    $cats[] = date('d/m', $t);
    $sV[] = (int)($porDia[$f]['v'] ?? 0);
    $sC[] = (int)($porDia[$f]['c'] ?? 0);
    $sL[] = (int)($porDia[$f]['l'] ?? 0);
    $sR[] = (int)($porDia[$f]['r'] ?? 0);
}

// ── Serie 2 · evolución del ranking medio (AVG posicion por fecha) ───────────
$st = $pdo->prepare("SELECT r.fecha, AVG(r.posicion) p
                       FROM gb_rankings r JOIN gb_keywords k ON k.id = r.keyword_id
                      WHERE k.listing_id IN ($in) AND r.posicion IS NOT NULL AND r.fecha BETWEEN ? AND ?
                      GROUP BY r.fecha ORDER BY r.fecha");
$st->execute([$desde, $hasta]);
$rkCats = []; $rkSerie = [];
foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
    $rkCats[]  = date('d/m', strtotime((string)$r['fecha']));
    $rkSerie[] = round((float)$r['p'], 1);
}

// ── Serie 3 · comparativa de vistas del periodo entre fichas ─────────────────
$sqlComp = "SELECT l.id, l.nombre, COALESCE(SUM(m.vistas),0) v
              FROM gb_listings l
              LEFT JOIN gb_metricas m ON m.listing_id = l.id AND m.fecha BETWEEN ? AND ?
             WHERE l.deleted_at IS NULL" . ($fCliente ? ' AND l.cliente_id = ?' : '') . "
             GROUP BY l.id, l.nombre ORDER BY v DESC, l.nombre";
$st = $pdo->prepare($sqlComp);
$st->execute($fCliente ? [$desde, $hasta, $fCliente] : [$desde, $hasta]);
$cpCats = []; $cpSerie = [];
foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
    $cpCats[]  = (string)$r['nombre'];
    $cpSerie[] = (int)$r['v'];
}

$payload = [
    'ok'      => true,
    'periodo' => [
        'desde' => $desde, 'hasta' => $hasta, 'dias' => $dias,
        'label' => 'Del ' . gb_date_es($desde) . ' al ' . gb_date_es($hasta) . ' · ' . $dias . ' día' . ($dias === 1 ? '' : 's'),
    ],
    'kpis'   => $kpis,
    'charts' => [
        'interaccion' => ['categorias' => $cats, 'series' => [
            ['name' => 'Vistas', 'data' => $sV], ['name' => 'Clics web', 'data' => $sC],
            ['name' => 'Llamadas', 'data' => $sL], ['name' => 'Rutas', 'data' => $sR],
        ]],
        'ranking'     => ['categorias' => $rkCats, 'series' => [['name' => 'Posición media', 'data' => $rkSerie]]],
        'comparativa' => ['categorias' => $cpCats, 'series' => [['name' => 'Vistas del periodo', 'data' => $cpSerie]]],
    ],
];

// gb_action_respond emite JSON y corta si el cliente pide application/json;
// como red de seguridad (cliente sin Accept) lo emitimos igual a mano.
gb_action_respond($payload);
if (!headers_sent()) header('Content-Type: application/json; charset=utf-8');
echo json_encode($payload, JSON_UNESCAPED_UNICODE);
return;
