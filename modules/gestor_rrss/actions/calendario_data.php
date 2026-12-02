<?php
// gestor_rrss · calendario_data — JSON con los posts del mes de la marca activa
// (para refrescos JS del calendario). GET mes=YYYY-MM (por defecto, mes actual).
require __DIR__ . '/_guard.php';
$__g = gr_action_bootstrap(['view' => 'rrss_calendario', 'permission' => 'rrss_calendario.ver', 'methods' => ['GET']]);
if (empty($__g['ok'])) { return $__g; }

require_once __DIR__ . '/../includes/helpers.php';

if (!isset($pdo) || !$pdo instanceof PDO) { $pdo = $GLOBALS['pdo'] ?? null; }
if (!$pdo instanceof PDO) { return ['ok' => false, 'error' => 'Base de datos no disponible.']; }

$marca = gr_active_brand($pdo);
if (!$marca) { return ['ok' => false, 'error' => 'No hay marca activa.']; }

$mes = trim((string) ($_GET['mes'] ?? ''));
if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $mes)) { $mes = date('Y-m'); }

// Rango [primer día, primer día del mes siguiente) calculado en PHP (SQL portable)
$ini = $mes . '-01';
$fin = date('Y-m-01', strtotime($ini . ' +1 month'));

$st = $pdo->prepare('SELECT p.id, p.texto, p.tipo, p.estado, p.origen, p.scheduled_at, p.published_at,
                            COALESCE(p.published_at, p.scheduled_at) AS fecha_cal
                     FROM gr_posts p
                     WHERE p.marca_id = ?
                       AND COALESCE(p.published_at, p.scheduled_at) >= ?
                       AND COALESCE(p.published_at, p.scheduled_at) < ?
                     ORDER BY COALESCE(p.published_at, p.scheduled_at)');
$st->execute([(int) $marca['id'], $ini . ' 00:00:00', $fin . ' 00:00:00']);
$rows = $st->fetchAll(PDO::FETCH_ASSOC);

// Plataformas de los destinos
$plataformas = [];
if ($rows) {
    $ids = array_map(static fn($r) => (int) $r['id'], $rows);
    $ph = implode(',', array_fill(0, count($ids), '?'));
    $dq = $pdo->prepare("SELECT d.post_id, c.plataforma
                         FROM gr_post_destinos d JOIN gr_cuentas c ON c.id = d.cuenta_id
                         WHERE d.post_id IN ($ph)");
    $dq->execute($ids);
    foreach ($dq->fetchAll(PDO::FETCH_ASSOC) as $d) {
        $plataformas[(int) $d['post_id']][] = (string) $d['plataforma'];
    }
}

$posts = [];
foreach ($rows as $r) {
    $texto = trim((string) $r['texto']);
    if (mb_strlen($texto) > 60) { $texto = rtrim(mb_substr($texto, 0, 60)) . '…'; }
    $posts[] = [
        'id'          => (int) $r['id'],
        'texto'       => $texto,
        'tipo'        => (string) $r['tipo'],
        'estado'      => (string) $r['estado'],
        'origen'      => (string) $r['origen'],
        'fecha'       => substr((string) $r['fecha_cal'], 0, 10),
        'hora'        => substr((string) $r['fecha_cal'], 11, 5),
        'plataformas' => array_values(array_unique($plataformas[(int) $r['id']] ?? [])),
    ];
}

return ['ok' => true, 'mes' => $mes, 'total' => count($posts), 'posts' => $posts];
