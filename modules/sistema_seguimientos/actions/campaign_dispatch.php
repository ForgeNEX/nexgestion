<?php
require_once __DIR__ . '/_guard.php';
$guard = sistema_seguimientos_action_bootstrap(__FILE__, ['gpc_campaigns.gestionar'], ['GET', 'POST']);
if (!$guard['ok']) {
    return $guard;
}
/**
 * Dispatcher de campañas.
 *
 *   GET ?cron=1               → procesa TODAS las campañas activas. JSON.
 *   POST campaign_id=N        → procesa solo esa campaña. Flash + render.
 *
 * Para cada campaña:
 *   1) Resuelve prospectos del segmento (mismas reglas que la vista de prospectos).
 *   2) Crea runs nuevos para los prospectos que aún no tienen run en la campaña.
 *   3) Para cada run pendiente, comprueba si toca el siguiente paso (delay desde last_run_at).
 *   4) "Ejecuta" el paso → log evento `campaign_step` con plantilla resuelta. (Stub envío real.)
 *
 * @var PDO $pdo
 */
require_once __DIR__ . '/_common.php';

$cron = (string)($_GET['cron'] ?? '') === '1';
$onlyCid = (int)gpc_post('campaign_id', 0);

try {
    $sql = "SELECT id, name, segment_id FROM mod_gpc_campaigns WHERE status = 'active'" . ($onlyCid > 0 ? " OR id = $onlyCid" : "");
    $campaigns = $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC) ?: [];
} catch (Throwable $e) { $campaigns = []; }

$totals = ['campaigns' => 0, 'new_runs' => 0, 'steps_dispatched' => 0, 'completed' => 0];

foreach ($campaigns as $camp) {
    $totals['campaigns']++;
    $segmentId = (int)$camp['segment_id'];

    // Resolver prospectos del segmento
    $prospectIds = [];
    try {
        $sg = $pdo->prepare("SELECT filter_json FROM mod_gpc_segments WHERE id = ? LIMIT 1");
        $sg->execute([$segmentId]);
        $filters = json_decode((string)$sg->fetchColumn(), true) ?: [];
        $w = []; $p = [];
        if (!empty($filters['q'])) {
            $w[] = "(p.name LIKE ? OR p.company_name LIKE ? OR p.email LIKE ?)";
            $like = '%' . $filters['q'] . '%';
            array_push($p, $like, $like, $like);
        }
        if (!empty($filters['section']) && $filters['section'] !== 'ALL') { $w[] = "p.section = ?"; $p[] = $filters['section']; }
        if (!empty($filters['sector'])) { $w[] = "p.sector_id = ?";       $p[] = (int)$filters['sector']; }
        if (!empty($filters['sub']))    { $w[] = "p.subsector_id = ?";    $p[] = (int)$filters['sub']; }
        if (!empty($filters['score']))  { $w[] = "p.lead_score = ?";      $p[] = $filters['score']; }
        if (!empty($filters['tag']))    {
            $w[] = "EXISTS (SELECT 1 FROM mod_gpc_prospect_tags pt WHERE pt.prospect_id = p.id AND pt.tag_id = ?)";
            $p[] = (int)$filters['tag'];
        }
        $whereSql = $w ? ('WHERE ' . implode(' AND ', $w)) : '';
        $st = $pdo->prepare("SELECT p.id FROM mod_gpc_prospects p $whereSql LIMIT 2000");
        $st->execute($p);
        $prospectIds = $st->fetchAll(PDO::FETCH_COLUMN) ?: [];
    } catch (Throwable $e) {}

    // Crear runs nuevos
    foreach ($prospectIds as $pid) {
        try {
            $exists = $pdo->prepare("SELECT id FROM mod_gpc_campaign_runs WHERE campaign_id = ? AND prospect_id = ? LIMIT 1");
            $exists->execute([(int)$camp['id'], (int)$pid]);
            if ($exists->fetchColumn()) continue;
            $pdo->prepare("INSERT INTO mod_gpc_campaign_runs (campaign_id, prospect_id, current_step, status) VALUES (?, ?, 0, 'pending')")
                ->execute([(int)$camp['id'], (int)$pid]);
            $totals['new_runs']++;
        } catch (Throwable $e) {}
    }

    // Procesar runs pendientes
    try {
        $steps = $pdo->prepare("SELECT id, step_order, delay_days, template_id, condition_json FROM mod_gpc_campaign_steps WHERE campaign_id = ? ORDER BY step_order ASC");
        $steps->execute([(int)$camp['id']]);
        $stepsList = $steps->fetchAll(PDO::FETCH_ASSOC) ?: [];
        if (!$stepsList) continue;

        $runs = $pdo->prepare("SELECT id, prospect_id, current_step, last_run_at FROM mod_gpc_campaign_runs WHERE campaign_id = ? AND status = 'pending' LIMIT 500");
        $runs->execute([(int)$camp['id']]);
        foreach (($runs->fetchAll(PDO::FETCH_ASSOC) ?: []) as $run) {
            $nextIdx = (int)$run['current_step'];
            if ($nextIdx >= count($stepsList)) {
                $pdo->prepare("UPDATE mod_gpc_campaign_runs SET status = 'completed' WHERE id = ?")->execute([(int)$run['id']]);
                $totals['completed']++;
                continue;
            }
            $nextStep = $stepsList[$nextIdx];
            $delayDays = (int)$nextStep['delay_days'];
            $lastRun = (string)($run['last_run_at'] ?? '');
            // Si nunca corrió o pasó el delay, despachar
            $ready = ($nextIdx === 0) || ($lastRun !== '' && strtotime($lastRun . ' + ' . $delayDays . ' days') <= time());
            if (!$ready) continue;

            // Disparar el paso: log evento + (futuro) enviar email vía SMTP
            $tplName = '';
            try {
                $t = $pdo->prepare("SELECT name FROM mod_gpc_templates WHERE id = ?");
                $t->execute([(int)$nextStep['template_id']]);
                $tplName = (string)($t->fetchColumn() ?: '#' . $nextStep['template_id']);
            } catch (Throwable $e) {}

            gpc_log_event($pdo, (int)$run['prospect_id'], 'campaign_step',
                "Campaña «{$camp['name']}» · paso " . ($nextIdx + 1) . " · plantilla «{$tplName}»",
                ['campaign_id' => (int)$camp['id'], 'step_order' => (int)$nextStep['step_order'], 'template_id' => (int)$nextStep['template_id']]
            );

            $newIdx = $nextIdx + 1;
            $newStatus = ($newIdx >= count($stepsList)) ? 'completed' : 'pending';
            if ($newStatus === 'completed') $totals['completed']++;
            $pdo->prepare("UPDATE mod_gpc_campaign_runs SET current_step = ?, last_run_at = CURRENT_TIMESTAMP, status = ? WHERE id = ?")
                ->execute([$newIdx, $newStatus, (int)$run['id']]);
            $totals['steps_dispatched']++;
        }
    } catch (Throwable $e) {}
}

if ($cron) {
    header('Content-Type: application/json');
    echo json_encode(['ok' => true] + $totals);
    exit;
}

if ($onlyCid > 0) { $_GET['mode'] = 'edit'; $_GET['id'] = $onlyCid; } else { $_GET['mode'] = 'list'; }
return [
    'ok' => true,
    'message' => 'Despachado · ' . $totals['campaigns'] . ' campañas · ' . $totals['new_runs'] . ' nuevos prospectos enrolados · ' . $totals['steps_dispatched'] . ' pasos disparados · ' . $totals['completed'] . ' completados.',
];
