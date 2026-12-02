<?php
require_once __DIR__ . '/_guard.php';
$guard = sistema_seguimientos_action_bootstrap(__FILE__, ['gpc_prospects.ver'], ['GET']);
if (!$guard['ok']) {
    return $guard;
}
/**
 * Buscador global. Devuelve JSON unificado con resultados de prospectos,
 * clientes y tickets que coinciden con el término dado.
 *
 *   GET ?q=<term>&limit=10
 *
 * @var PDO $pdo
 */
require_once __DIR__ . '/_common.php';
header('Content-Type: application/json; charset=utf-8');

$q = trim((string)($_GET['q'] ?? ''));
$limit = max(3, min(50, (int)($_GET['limit'] ?? 8)));

if ($q === '' || strlen($q) < 2) {
    echo json_encode(['ok' => true, 'q' => $q, 'prospects' => [], 'clients' => [], 'tickets' => []]);
    exit;
}

$like = '%' . $q . '%';
$results = ['prospects' => [], 'clients' => [], 'tickets' => []];

try {
    $st = $pdo->prepare("SELECT p.id, p.name, p.company_name, p.email, p.section, p.lead_score, s.name AS sector
                         FROM mod_gpc_prospects p
                         LEFT JOIN mod_gpc_sectors s ON s.id = p.sector_id
                         WHERE p.name LIKE ? OR p.company_name LIKE ? OR p.email LIKE ? OR p.mobile_phone LIKE ?
                         ORDER BY p.updated_at DESC LIMIT ?");
    $st->execute([$like, $like, $like, $like, $limit]);
    $results['prospects'] = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
} catch (Throwable $e) {}

try {
    $st = $pdo->prepare("SELECT c.id, c.name, c.company, c.email, c.phone, s.name AS sector
                         FROM mod_gpc_clients c
                         LEFT JOIN mod_gpc_sectors s ON s.id = c.sector_id
                         WHERE c.name LIKE ? OR c.company LIKE ? OR c.email LIKE ? OR c.phone LIKE ?
                         ORDER BY c.registered_at DESC LIMIT ?");
    $st->execute([$like, $like, $like, $like, $limit]);
    $results['clients'] = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
} catch (Throwable $e) {}

try {
    $st = $pdo->prepare("SELECT t.id, t.prospect_id, t.title, t.status, t.priority, p.name AS prospect_name
                         FROM mod_gpc_ticket_links t
                         LEFT JOIN mod_gpc_prospects p ON p.id = t.prospect_id
                         WHERE t.title LIKE ? OR t.body LIKE ?
                         ORDER BY t.updated_at DESC LIMIT ?");
    $st->execute([$like, $like, $limit]);
    $results['tickets'] = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
} catch (Throwable $e) {}

echo json_encode([
    'ok' => true,
    'q' => $q,
    'counts' => [
        'prospects' => count($results['prospects']),
        'clients'   => count($results['clients']),
        'tickets'   => count($results['tickets']),
    ],
] + $results, JSON_UNESCAPED_UNICODE);
exit;
