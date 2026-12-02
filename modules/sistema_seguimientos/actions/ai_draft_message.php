<?php
require_once __DIR__ . '/_guard.php';
$guard = sistema_seguimientos_action_bootstrap(__FILE__, ['gpc_kanban.editar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/** @var PDO $pdo */
require_once __DIR__ . '/_common.php';
header('Content-Type: application/json; charset=utf-8');
$enabled = (string)gpc_get_setting($pdo, 'ai_draft_enabled', '0') === '1';
if (!$enabled) { echo json_encode(['ok' => false, 'error' => 'Redacción IA desactivada.']); exit; }
$prospectId = (int)gpc_post('prospect_id', 0);
$kind = (string)gpc_post('kind', 'whatsapp');
try {
    $st = $pdo->prepare("SELECT p.name, p.company_name, s.name AS sector FROM mod_gpc_prospects p LEFT JOIN mod_gpc_sectors s ON s.id = p.sector_id WHERE p.id = ?");
    $st->execute([$prospectId]);
    $row = $st->fetch(PDO::FETCH_ASSOC) ?: ['name' => 'allí', 'company_name' => '', 'sector' => ''];
    $tpl = $pdo->prepare("SELECT body FROM mod_gpc_templates WHERE kind = ? AND is_default = 1 ORDER BY id ASC LIMIT 1");
    $tpl->execute([$kind]);
    $body = (string)($tpl->fetchColumn() ?: 'Hola {name}, te escribo de {company}.');
    $body = strtr($body, [
        '{name}'    => (string)$row['name'],
        '{company}' => 'NEXGestion',
        '{agent}'   => 'Equipo Comercial',
        '{sector}'  => (string)($row['sector'] ?? 'tu sector'),
    ]);
    echo json_encode(['ok' => true, 'text' => $body]);
} catch (Throwable $e) {
    echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
}
exit;
