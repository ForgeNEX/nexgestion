<?php
require_once __DIR__ . '/_guard.php';
$guard = sistema_seguimientos_action_bootstrap(__FILE__, ['gpc_prospects.ver'], ['GET']);
if (!$guard['ok']) {
    return $guard;
}
/** Resumen JSON de breaches actuales del SLA. @var PDO $pdo */
require_once __DIR__ . '/_common.php';
header('Content-Type: application/json; charset=utf-8');
$counts = ['ok' => 0, 'warning' => 0, 'breach' => 0, 'none' => 0];
$breaches = [];
try {
    $rows = $pdo->query("SELECT p.id, p.name, p.section, p.sector_id, p.last_contact_at, p.created_at
                         FROM mod_gpc_prospects p
                         WHERE p.section IN ('PROSPECTS','KANBAN','FOLLOWUP')")->fetchAll(PDO::FETCH_ASSOC) ?: [];
    foreach ($rows as $p) {
        $st = gpc_sla_status($pdo, $p);
        $counts[$st['status']]++;
        if ($st['status'] === 'breach') {
            $breaches[] = ['id' => (int)$p['id'], 'name' => (string)$p['name'], 'pct' => $st['pct'], 'hours_elapsed' => $st['hours_elapsed']];
        }
    }
} catch (Throwable $e) {}
echo json_encode(['ok' => true, 'counts' => $counts, 'breaches' => array_slice($breaches, 0, 50)]);
exit;
