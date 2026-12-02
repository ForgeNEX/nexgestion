<?php
require_once __DIR__ . '/_guard.php';
$guard = sistema_seguimientos_action_bootstrap(__FILE__, ['gpc_config.gestionar'], ['GET', 'POST']);
if (!$guard['ok']) {
    return $guard;
}
/**
 * Motor de reglas. Evalúa cada regla habilitada y aplica sus acciones a los
 * prospectos que cumplen las condiciones.
 *
 * Condiciones soportadas (JSON, todas opcionales, combinadas con AND):
 *   {
 *     "days_in_stage":  N,           // updated_at <= today-N
 *     "days_inactive":  N,           // last_contact_at IS NULL o < today-N
 *     "stage_slug":     "first_contact", // kanban slug
 *     "section":        "KANBAN",
 *     "status":         "EN_KANBAN",
 *     "lead_score":     "cold"
 *   }
 *
 * Acciones soportadas (array de objetos):
 *   {"type":"move",          "section":"FOLLOWUP"}
 *   {"type":"notify",        "title":"...", "severity":"warning"|"danger"|"info", "body":"..."}
 *   {"type":"tag",           "tag_id":N}
 *   {"type":"set_lead_score","score":"hot"|"warm"|"cold"}
 *
 * Modos:
 *   - POST (HTMX): ejecuta y devuelve flash + re-render de config (tab=rules).
 *   - GET  ?cron=1: ejecuta silencioso, devuelve JSON. Pensado para cron del CRM.
 *
 * @var PDO $pdo
 */
require_once __DIR__ . '/_common.php';

$cron = ((string)($_GET['cron'] ?? '') === '1');
$summary = [];

try {
    $rules = $pdo->query("SELECT id, name, conditions_json, actions_json FROM mod_gpc_rules WHERE enabled = 1")->fetchAll(PDO::FETCH_ASSOC) ?: [];
} catch (Throwable $e) {
    $rules = [];
}

$totalAffected = 0;

foreach ($rules as $rule) {
    $cond = json_decode((string)$rule['conditions_json'], true);
    $acts = json_decode((string)$rule['actions_json'], true);
    if (!is_array($cond) || !is_array($acts)) {
        $summary[] = ['rule' => $rule['name'], 'matched' => 0, 'error' => 'JSON inválido'];
        continue;
    }

    $where = []; $params = [];
    if (!empty($cond['days_in_stage'])) {
        $where[] = "p.updated_at <= datetime('now', ?)";
        $params[] = '-' . (int)$cond['days_in_stage'] . ' days';
    }
    if (!empty($cond['days_inactive'])) {
        $where[] = "(p.last_contact_at IS NULL OR p.last_contact_at <= datetime('now', ?))";
        $params[] = '-' . (int)$cond['days_inactive'] . ' days';
    }
    if (!empty($cond['stage_slug'])) {
        $where[] = "p.kanban_stage_id IN (SELECT id FROM mod_gpc_kanban_stages WHERE slug = ?)";
        $params[] = (string)$cond['stage_slug'];
    }
    if (!empty($cond['section']))    { $where[] = "p.section = ?";    $params[] = (string)$cond['section']; }
    if (!empty($cond['status']))     { $where[] = "p.status = ?";     $params[] = (string)$cond['status']; }
    if (!empty($cond['lead_score'])) { $where[] = "p.lead_score = ?"; $params[] = (string)$cond['lead_score']; }

    if (!$where) {
        $summary[] = ['rule' => $rule['name'], 'matched' => 0, 'error' => 'Sin condiciones — saltada por seguridad'];
        continue;
    }

    try {
        $sql = "SELECT id, name, section, kanban_stage_id, lead_score FROM mod_gpc_prospects p WHERE " . implode(' AND ', $where) . " LIMIT 500";
        $st = $pdo->prepare($sql);
        $st->execute($params);
        $matches = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable $e) {
        $summary[] = ['rule' => $rule['name'], 'matched' => 0, 'error' => $e->getMessage()];
        continue;
    }

    $affected = 0;
    foreach ($matches as $row) {
        $pid = (int)$row['id'];
        foreach ($acts as $action) {
            if (!is_array($action) || empty($action['type'])) continue;
            try {
                switch ((string)$action['type']) {
                    case 'move':
                        $section = strtoupper((string)($action['section'] ?? ''));
                        if (!in_array($section, array_keys(gpc_section_catalog()), true)) break;
                        $pdo->prepare("UPDATE mod_gpc_prospects SET section = ?, status = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?")
                            ->execute([$section, gpc_section_to_status($section), $pid]);
                        gpc_log_event($pdo, $pid, 'section_changed', "Regla «{$rule['name']}» → $section", ['rule_id' => (int)$rule['id'], 'to' => $section]);
                        break;
                    case 'notify':
                        gpc_upsert_notification(
                            $pdo, $pid, 'rule_triggered',
                            (string)($action['title'] ?? 'Regla disparada'),
                            (string)($action['body'] ?? ('Regla ' . $rule['name'] . ' aplicada a ' . $row['name'])),
                            (string)($action['severity'] ?? 'info')
                        );
                        gpc_log_event($pdo, $pid, 'rule_triggered', "Notificación por regla «{$rule['name']}»", ['rule_id' => (int)$rule['id']]);
                        break;
                    case 'tag':
                        $tagId = (int)($action['tag_id'] ?? 0);
                        if ($tagId > 0) {
                            try {
                                $pdo->prepare("INSERT OR IGNORE INTO mod_gpc_prospect_tags (prospect_id, tag_id) VALUES (?, ?)")->execute([$pid, $tagId]);
                            } catch (Throwable $e) {
                                // MySQL fallback
                                try { $pdo->prepare("INSERT IGNORE INTO mod_gpc_prospect_tags (prospect_id, tag_id) VALUES (?, ?)")->execute([$pid, $tagId]); } catch (Throwable $e2) {}
                            }
                            gpc_log_event($pdo, $pid, 'rule_triggered', "Etiqueta aplicada por regla «{$rule['name']}»", ['rule_id' => (int)$rule['id'], 'tag_id' => $tagId]);
                        }
                        break;
                    case 'set_lead_score':
                        $score = (string)($action['score'] ?? 'cold');
                        if (in_array($score, ['hot','warm','cold'], true)) {
                            $pdo->prepare("UPDATE mod_gpc_prospects SET lead_score = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?")->execute([$score, $pid]);
                            gpc_log_event($pdo, $pid, 'rule_triggered', "Lead score cambiado a $score por regla «{$rule['name']}»", ['rule_id' => (int)$rule['id'], 'score' => $score]);
                        }
                        break;
                }
            } catch (Throwable $e) { /* continuar con la siguiente acción */ }
        }
        $affected++;
    }

    $totalAffected += $affected;
    $summary[] = ['rule' => $rule['name'], 'matched' => count($matches), 'applied' => $affected];
}

if ($cron) {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => true, 'rules_evaluated' => count($rules), 'total_affected' => $totalAffected, 'summary' => $summary], JSON_UNESCAPED_UNICODE);
    exit;
}

$_GET['tab'] = 'rules';
return [
    'ok' => true,
    'message' => 'Motor ejecutado · ' . count($rules) . ' reglas · ' . $totalAffected . ' prospectos afectados.',
];
