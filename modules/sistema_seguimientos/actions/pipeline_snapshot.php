<?php
require_once __DIR__ . '/_guard.php';
$guard = sistema_seguimientos_action_bootstrap(__FILE__, ['gpc_forecast.ver'], ['GET', 'POST']);
if (!$guard['ok']) {
    return $guard;
}
/**
 * Captura snapshot del pipeline: por cada sección × sector_id, suma valor
 * estimado (productos asignados o estimated_amount) y conteo.
 *
 *   GET ?cron=1 → JSON
 *   POST        → flash
 *
 * @var PDO $pdo
 */
require_once __DIR__ . '/_common.php';
$cron = (string)($_GET['cron'] ?? '') === '1';

$date = date('Y-m-d');
$inserted = 0;

// Borrar snapshots de hoy para reemplazarlos
try { $pdo->prepare("DELETE FROM mod_gpc_pipeline_snapshots WHERE snapshot_date = ?")->execute([$date]); } catch (Throwable $e) {}

$buckets = [];
try {
    $rows = $pdo->query("SELECT p.id, p.section, p.sector_id, p.estimated_amount
                         FROM mod_gpc_prospects p
                         WHERE p.section IN ('PROSPECTS','KANBAN','FOLLOWUP','CLIENTS')")->fetchAll(PDO::FETCH_ASSOC) ?: [];
    foreach ($rows as $p) {
        $amount = gpc_prospect_amount($pdo, $p);
        if ($amount <= 0) continue;
        $key = $p['section'] . '|' . (int)($p['sector_id'] ?? 0);
        if (!isset($buckets[$key])) $buckets[$key] = ['section' => $p['section'], 'sector_id' => (int)($p['sector_id'] ?? 0) ?: null, 'count' => 0, 'value' => 0];
        $buckets[$key]['count']++;
        $buckets[$key]['value'] += $amount;
    }
    $ins = $pdo->prepare("INSERT INTO mod_gpc_pipeline_snapshots (snapshot_date, section, sector_id, total_value, prospect_count) VALUES (?,?,?,?,?)");
    foreach ($buckets as $b) {
        $ins->execute([$date, $b['section'], $b['sector_id'], $b['value'], $b['count']]);
        $inserted++;
    }
} catch (Throwable $e) {}

$stats = ['ok' => true, 'date' => $date, 'rows_inserted' => $inserted];
if ($cron) { header('Content-Type: application/json'); echo json_encode($stats); exit; }
return ['ok' => true, 'message' => 'Snapshot guardado · ' . $inserted . ' buckets para ' . $date];
