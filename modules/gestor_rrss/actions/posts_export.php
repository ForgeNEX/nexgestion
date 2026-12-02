<?php
// gestor_rrss · posts_export — exporta las publicaciones de la marca activa
// (mismos filtros GET que la vista rrss_posts). EMITE CSV/XLS y no devuelve array.
require __DIR__ . '/_guard.php';
$__g = gr_action_bootstrap(['view' => 'rrss_posts', 'permission' => 'rrss_posts.ver', 'methods' => ['GET']]);
if (empty($__g['ok'])) { return $__g; }

require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/export.php';

if (!isset($pdo) || !$pdo instanceof PDO) { $pdo = $GLOBALS['pdo'] ?? null; }
if (!$pdo instanceof PDO) { return ['ok' => false, 'error' => 'Base de datos no disponible.']; }

$marca = gr_active_brand($pdo);
if (!$marca) { return ['ok' => false, 'error' => 'No hay marca activa.']; }
$marcaId = (int) $marca['id'];

// ── Mismos filtros que la vista ─────────────────────────────────────────────
$fEstado = trim((string) ($_GET['estado'] ?? ''));
$fPlat   = trim((string) ($_GET['plataforma'] ?? ''));
$fTipo   = trim((string) ($_GET['tipo'] ?? ''));
$fOrigen = trim((string) ($_GET['origen'] ?? ''));
$fDesde  = trim((string) ($_GET['desde'] ?? ''));
$fHasta  = trim((string) ($_GET['hasta'] ?? ''));
$fQ      = trim((string) ($_GET['q'] ?? ''));
$formato = in_array($_GET['formato'] ?? 'csv', ['xlsx', 'xls', 'excel'], true) ? 'xlsx' : 'csv';

$w = ['p.marca_id = ?'];
$args = [$marcaId];
if ($fEstado !== '') { $w[] = 'p.estado = ?'; $args[] = $fEstado; }
if ($fTipo !== '')   { $w[] = 'p.tipo = ?'; $args[] = $fTipo; }
if ($fOrigen !== '') { $w[] = 'p.origen = ?'; $args[] = $fOrigen; }
if ($fDesde !== '')  { $w[] = 'COALESCE(p.scheduled_at, p.published_at, p.created_at) >= ?'; $args[] = $fDesde . ' 00:00:00'; }
if ($fHasta !== '')  { $w[] = 'COALESCE(p.scheduled_at, p.published_at, p.created_at) <= ?'; $args[] = $fHasta . ' 23:59:59'; }
if ($fQ !== '')      { $w[] = '(p.texto LIKE ? OR p.hashtags_json LIKE ?)'; $args[] = '%' . $fQ . '%'; $args[] = '%' . $fQ . '%'; }
if ($fPlat !== '')   {
    $w[] = 'EXISTS (SELECT 1 FROM gr_post_destinos dx JOIN gr_cuentas cx ON cx.id = dx.cuenta_id
                    WHERE dx.post_id = p.id AND cx.plataforma = ?)';
    $args[] = $fPlat;
}
$st = $pdo->prepare('SELECT p.* FROM gr_posts p WHERE ' . implode(' AND ', $w)
                  . ' ORDER BY COALESCE(p.scheduled_at, p.published_at, p.created_at) DESC');
$st->execute($args);
$posts = $st->fetchAll(PDO::FETCH_ASSOC);

// Destinos agregados por post: "instagram:@handle=publicado | facebook:@x=fallido"
$destinos = [];
if ($posts) {
    $ids = array_map(static fn($p) => (int) $p['id'], $posts);
    $ph = implode(',', array_fill(0, count($ids), '?'));
    $dq = $pdo->prepare("SELECT d.post_id, d.estado, c.plataforma, c.handle
                         FROM gr_post_destinos d JOIN gr_cuentas c ON c.id = d.cuenta_id
                         WHERE d.post_id IN ($ph)");
    $dq->execute($ids);
    foreach ($dq->fetchAll(PDO::FETCH_ASSOC) as $d) {
        $destinos[(int) $d['post_id']][] = $d['plataforma'] . ':' . ($d['handle'] ?: '-') . '=' . $d['estado'];
    }
}

$rows = [];
foreach ($posts as $p) {
    $rows[] = [
        'id'            => $p['id'],
        'texto'         => $p['texto'],
        'tipo'          => $p['tipo'],
        'estado'        => $p['estado'],
        'origen'        => $p['origen'],
        'hashtags'      => implode(' ', gr_json_dec($p['hashtags_json'])),
        'destinos'      => implode(' | ', $destinos[(int) $p['id']] ?? []),
        'programado'    => (string) ($p['scheduled_at'] ?? ''),
        'publicado'     => (string) ($p['published_at'] ?? ''),
        'creado'        => (string) ($p['created_at'] ?? ''),
    ];
}

gr_export_emit('publicaciones_' . preg_replace('/[^a-z0-9]+/i', '_', (string) $marca['nombre']) . '_' . date('Ymd'),
               $rows, [
                   'id' => 'ID', 'texto' => 'Texto', 'tipo' => 'Tipo', 'estado' => 'Estado',
                   'origen' => 'Origen', 'hashtags' => 'Hashtags', 'destinos' => 'Destinos',
                   'programado' => 'Programado', 'publicado' => 'Publicado', 'creado' => 'Creado',
               ], $formato);
return;
