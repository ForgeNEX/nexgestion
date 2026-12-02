<?php
/**
 * BLOG · blog_export — exporta posts o dashboard de stats en CSV / XLS / PDF-print.
 * GET/POST. Params:
 *   scope   = posts|stats (default posts)
 *   blog_id = id (posts lo exige; stats admite 0 = global)
 *   formato = csv|xls|pdf
 *   periodo = mes|anio|rango|filtros  (+ month, year, from, to)
 *   con periodo=filtros aplica los filtros activos de la lista: q, estado, categoria, tag
 * SIEMPRE emite su propio body (attachment o página imprimible) y hace return;
 * sin array — el router corta ahí.
 */

require_once __DIR__ . '/_guard.php';
$guard = bg_action_bootstrap(__FILE__, ['blog_panel.ver'], ['GET', 'POST']);
if (!$guard['ok']) {
    return $guard;
}

/** @var PDO $pdo */
$pdo = $GLOBALS['pdo'];

$scope   = (string)($_REQUEST['scope'] ?? 'posts');
$scope   = $scope === 'stats' ? 'stats' : 'posts';
$blogId  = (int)($_REQUEST['blog_id'] ?? 0);
$formato = (string)($_REQUEST['formato'] ?? 'csv');
if (!in_array($formato, ['csv', 'xls', 'pdf'], true)) $formato = 'csv';
$periodo = (string)($_REQUEST['periodo'] ?? 'filtros');
if (!in_array($periodo, ['mes', 'anio', 'rango', 'filtros'], true)) $periodo = 'filtros';

$blog = $blogId > 0 ? bg_blog($blogId) : null;
if ($scope === 'posts' && !$blog) {
    http_response_code(400);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Export de posts: falta blog_id valido.';
    return;
}

// ── Periodo → [from, to] (Y-m-d) o null si sin acotar ────────────────────────
$from = null;
$to   = null;
switch ($periodo) {
    case 'mes':
        $month = max(1, min(12, (int)($_REQUEST['month'] ?? date('n'))));
        $year  = (int)($_REQUEST['year'] ?? date('Y'));
        if ($year < 2000 || $year > 2100) $year = (int)date('Y');
        $from = sprintf('%04d-%02d-01', $year, $month);
        $to   = date('Y-m-t', strtotime($from));
        break;
    case 'anio':
        $year = (int)($_REQUEST['year'] ?? date('Y'));
        if ($year < 2000 || $year > 2100) $year = (int)date('Y');
        $from = $year . '-01-01';
        $to   = $year . '-12-31';
        break;
    case 'rango':
        $f = (string)($_REQUEST['from'] ?? '');
        $t = (string)($_REQUEST['to'] ?? '');
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $f)) $from = $f;
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $t)) $to = $t;
        if ($from && $to && $from > $to) { [$from, $to] = [$to, $from]; }
        break;
    case 'filtros':
    default:
        // sin acotación temporal salvo from/to explícitos de la lista
        $f = (string)($_REQUEST['from'] ?? '');
        $t = (string)($_REQUEST['to'] ?? '');
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $f)) $from = $f;
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $t)) $to = $t;
        break;
}

$periodoLabel = match (true) {
    $from !== null && $to !== null => bg_fmt_date($from, 'd/m/Y') . ' — ' . bg_fmt_date($to, 'd/m/Y'),
    $from !== null                 => 'desde ' . bg_fmt_date($from, 'd/m/Y'),
    $to !== null                   => 'hasta ' . bg_fmt_date($to, 'd/m/Y'),
    default                        => 'todo el historial',
};

// ── Datos ────────────────────────────────────────────────────────────────────
$title = '';
$headers = [];
$rows = [];
$kpiLines = []; // solo scope=stats

if ($scope === 'posts') {
    $title   = 'Posts · ' . (string)$blog['name'];
    $headers = ['Titulo', 'Slug', 'Categoria', 'Estado', 'Fecha publicacion', 'Autor', 'Likes', 'Vistas', 'Shares', 'Hashtags'];

    $where  = 'p.blog_id = ?';
    $params = [$blogId];
    if ($from !== null) { $where .= " AND COALESCE(p.publish_at, p.created_at) >= ?"; $params[] = $from . ' 00:00:00'; }
    if ($to !== null)   { $where .= " AND COALESCE(p.publish_at, p.created_at) <= ?"; $params[] = $to . ' 23:59:59'; }

    if ($periodo === 'filtros') {
        $q = trim((string)($_REQUEST['q'] ?? ''));
        if ($q !== '') {
            $where .= ' AND (p.title LIKE ? OR p.excerpt LIKE ? OR p.hashtags LIKE ?)';
            array_push($params, "%$q%", "%$q%", "%$q%");
        }
        $estado = (string)($_REQUEST['estado'] ?? '');
        if (in_array($estado, ['draft', 'scheduled', 'published'], true)) {
            $where .= ' AND p.status = ?';
            $params[] = $estado;
        }
        $categoria = (int)($_REQUEST['categoria'] ?? 0);
        if ($categoria > 0) { $where .= ' AND p.category_id = ?'; $params[] = $categoria; }
        $tag = (int)($_REQUEST['tag'] ?? 0);
        if ($tag > 0) {
            $where .= ' AND EXISTS (SELECT 1 FROM blog_post_tags pt WHERE pt.post_id = p.id AND pt.tag_id = ?)';
            $params[] = $tag;
        }
    }

    $st = $pdo->prepare(
        "SELECT p.*, c.name AS cat_name FROM blog_posts p
         LEFT JOIN blog_categories c ON c.id = p.category_id
         WHERE $where
         ORDER BY COALESCE(p.publish_at, p.created_at) DESC"
    );
    $st->execute($params);
    $estadoLabels = ['draft' => 'Borrador', 'scheduled' => 'Programado', 'published' => 'Publicado'];
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $p) {
        $rows[] = [
            (string)$p['title'],
            (string)$p['slug'],
            (string)($p['cat_name'] ?? ''),
            $estadoLabels[(string)$p['status']] ?? (string)$p['status'],
            bg_fmt_date($p['publish_at'] ?: null),
            (string)($p['author'] ?? ''),
            (int)$p['likes_count'],
            (int)$p['views_count'],
            (int)$p['shares_count'],
            (string)($p['hashtags'] ?? ''),
        ];
    }
} else {
    // ── scope=stats: KPIs del periodo + tabla por post con eventos agrupados ──
    $title = 'Estadisticas · ' . ($blog ? (string)$blog['name'] : 'Todos los blogs');

    $bWhere  = '';
    $bParams = [];
    if ($blogId > 0) { $bWhere = ' AND blog_id = ?'; $bParams[] = $blogId; }
    $evTime  = '';
    $evTimeP = [];
    if ($from !== null) { $evTime .= ' AND created_at >= ?'; $evTimeP[] = $from . ' 00:00:00'; }
    if ($to !== null)   { $evTime .= ' AND created_at <= ?'; $evTimeP[] = $to . ' 23:59:59'; }

    // KPIs acumulados
    $st = $pdo->prepare("SELECT COUNT(*) n,
                COALESCE(SUM(likes_count),0) l, COALESCE(SUM(views_count),0) v, COALESCE(SUM(shares_count),0) s,
                SUM(CASE WHEN status='published' THEN 1 ELSE 0 END) pub,
                SUM(CASE WHEN status='scheduled' THEN 1 ELSE 0 END) sch,
                SUM(CASE WHEN status='draft' THEN 1 ELSE 0 END) dra
         FROM blog_posts WHERE 1=1 $bWhere");
    $st->execute($bParams);
    $tot = $st->fetch(PDO::FETCH_ASSOC) ?: [];

    // KPIs del periodo (eventos)
    $st = $pdo->prepare("SELECT type, COUNT(*) n FROM blog_events WHERE 1=1 $bWhere $evTime GROUP BY type");
    $st->execute(array_merge($bParams, $evTimeP));
    $perKpi = ['view' => 0, 'like' => 0, 'unlike' => 0, 'share' => 0];
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
        if (isset($perKpi[$r['type']])) $perKpi[$r['type']] = (int)$r['n'];
    }

    $kpiLines = [
        ['Posts totales', (int)($tot['n'] ?? 0) . ' (' . (int)($tot['pub'] ?? 0) . ' publicados, ' . (int)($tot['sch'] ?? 0) . ' programados, ' . (int)($tot['dra'] ?? 0) . ' borradores)'],
        ['Vistas acumuladas', (int)($tot['v'] ?? 0)],
        ['Likes acumulados', (int)($tot['l'] ?? 0)],
        ['Shares acumulados', (int)($tot['s'] ?? 0)],
        ['Vistas en el periodo', $perKpi['view']],
        ['Likes en el periodo', max(0, $perKpi['like'] - $perKpi['unlike'])],
        ['Shares en el periodo', $perKpi['share']],
    ];

    // Tabla por post: métricas del periodo (eventos agrupados) + acumulados
    $headers = ['Post', 'Blog', 'Estado', 'Vistas periodo', 'Likes periodo', 'Shares periodo', 'Vistas total', 'Likes total', 'Shares total'];
    $pWhere  = '';
    $pParams = [];
    if ($blogId > 0) { $pWhere = ' AND p.blog_id = ?'; $pParams[] = $blogId; }
    $evTimeE = str_replace('created_at', 'e.created_at', $evTime);
    $st = $pdo->prepare(
        "SELECT p.title, p.status, p.likes_count, p.views_count, p.shares_count, b.name AS blog_name,
                COALESCE(SUM(CASE WHEN e.type='view' THEN 1 ELSE 0 END),0) ev,
                COALESCE(SUM(CASE WHEN e.type='like' THEN 1 ELSE 0 END),0) el,
                COALESCE(SUM(CASE WHEN e.type='share' THEN 1 ELSE 0 END),0) es
         FROM blog_posts p
         JOIN blog_blogs b ON b.id = p.blog_id
         LEFT JOIN blog_events e ON e.post_id = p.id" . ($evTimeE !== '' ? ' ' . preg_replace('/^ AND/', 'AND', $evTimeE) : '') . "
         WHERE 1=1 $pWhere
         GROUP BY p.id
         ORDER BY ev DESC, p.views_count DESC"
    );
    $st->execute(array_merge($evTimeP, $pParams));
    $estadoLabels = ['draft' => 'Borrador', 'scheduled' => 'Programado', 'published' => 'Publicado'];
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $rows[] = [
            (string)$r['title'],
            (string)$r['blog_name'],
            $estadoLabels[(string)$r['status']] ?? (string)$r['status'],
            (int)$r['ev'],
            (int)$r['el'],
            (int)$r['es'],
            (int)$r['views_count'],
            (int)$r['likes_count'],
            (int)$r['shares_count'],
        ];
    }
}

// ── Salida ───────────────────────────────────────────────────────────────────
$fileBase = 'blog-' . $scope . '-' . date('Ymd-Hi');
while (ob_get_level() > 0) { @ob_end_clean(); }

if ($formato === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $fileBase . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF"); // BOM UTF-8 para Excel
    fputcsv($out, [$title . ' · Periodo: ' . $periodoLabel], ',', '"', '\\');
    foreach ($kpiLines as $k) fputcsv($out, $k, ',', '"', '\\');
    if ($kpiLines) fputcsv($out, [], ',', '"', '\\');
    fputcsv($out, $headers, ',', '"', '\\');
    foreach ($rows as $r) fputcsv($out, $r, ',', '"', '\\');
    fclose($out);
    return;
}

// xls y pdf comparten la tabla HTML
$tableHtml = '<table border="1" cellspacing="0" cellpadding="4" style="border-collapse:collapse;font-family:Arial,sans-serif;font-size:12px;width:100%">';
$tableHtml .= '<thead><tr>';
foreach ($headers as $h) {
    $tableHtml .= '<th style="background:#eef2ff;color:#312e81;text-align:left;padding:6px 8px;border:1px solid #c7d2fe">' . htmlspecialchars((string)$h, ENT_QUOTES) . '</th>';
}
$tableHtml .= '</tr></thead><tbody>';
foreach ($rows as $r) {
    $tableHtml .= '<tr>';
    foreach ($r as $c) {
        $tableHtml .= '<td style="padding:5px 8px;border:1px solid #e2e8f0">' . htmlspecialchars((string)$c, ENT_QUOTES) . '</td>';
    }
    $tableHtml .= '</tr>';
}
if (!$rows) {
    $tableHtml .= '<tr><td colspan="' . count($headers) . '" style="padding:10px;text-align:center;color:#64748b">Sin datos en el periodo</td></tr>';
}
$tableHtml .= '</tbody></table>';

$kpiHtml = '';
if ($kpiLines) {
    $kpiHtml = '<table cellspacing="0" cellpadding="4" style="font-family:Arial,sans-serif;font-size:12px;margin:0 0 14px 0">';
    foreach ($kpiLines as [$k, $v]) {
        $kpiHtml .= '<tr><td style="padding:3px 14px 3px 0;color:#64748b">' . htmlspecialchars((string)$k, ENT_QUOTES) . '</td><td style="padding:3px 0;font-weight:bold;color:#0f172a">' . htmlspecialchars((string)$v, ENT_QUOTES) . '</td></tr>';
    }
    $kpiHtml .= '</table>';
}

$headHtml = '<h1 style="font-family:Arial,sans-serif;font-size:18px;color:#0f172a;margin:0 0 2px 0">' . htmlspecialchars($title, ENT_QUOTES) . '</h1>'
          . '<p style="font-family:Arial,sans-serif;font-size:12px;color:#64748b;margin:0 0 14px 0">Periodo: ' . htmlspecialchars($periodoLabel, ENT_QUOTES) . ' · Generado el ' . date('d/m/Y H:i') . '</p>';

if ($formato === 'xls') {
    header('Content-Type: application/vnd.ms-excel; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $fileBase . '.xls"');
    echo "\xEF\xBB\xBF";
    echo '<html><head><meta charset="utf-8"></head><body>' . $headHtml . $kpiHtml . $tableHtml . '</body></html>';
    return;
}

// pdf → página imprimible (se abre en pestaña, sin attachment)
header('Content-Type: text/html; charset=utf-8');
echo '<!DOCTYPE html><html lang="es"><head><meta charset="utf-8"><title>' . htmlspecialchars($title, ENT_QUOTES) . '</title>'
   . '<style>@media print { @page { margin: 14mm; } button { display: none; } } body { margin: 24px; background: #fff; }</style>'
   . '</head><body>'
   . '<button onclick="window.print()" style="float:right;padding:6px 14px;font-family:Arial;font-size:12px;cursor:pointer">Imprimir</button>'
   . $headHtml . $kpiHtml . $tableHtml
   . '<script>window.print();</script>'
   . '</body></html>';
return;
