<?php
require_once __DIR__ . '/_guard.php';
$guard = sistema_seguimientos_action_bootstrap(__FILE__, ['gpc_config.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/** @var PDO $pdo */
require_once __DIR__ . '/_common.php';
$section = (string)gpc_post('section', '');
$maxResp = max(1, (int)gpc_post('max_hours_response', 24));
$maxRes  = (int)gpc_post('max_hours_resolve', 0) ?: null;
$sectorId = (int)gpc_post('sector_id', 0) ?: null;
if (!in_array($section, array_keys(gpc_section_catalog()), true)) return ['ok' => false, 'error' => 'Sección no válida.'];
try {
    // Reemplazar si ya existe (sector_id NULLs uniformados)
    $stExists = $pdo->prepare("SELECT id FROM mod_gpc_sla_rules WHERE COALESCE(sector_id, 0) = ? AND section = ? LIMIT 1");
    $stExists->execute([$sectorId ?? 0, $section]);
    $existing = (int)($stExists->fetchColumn() ?: 0);
    if ($existing > 0) {
        $pdo->prepare("UPDATE mod_gpc_sla_rules SET max_hours_response = ?, max_hours_resolve = ? WHERE id = ?")
            ->execute([$maxResp, $maxRes, $existing]);
    } else {
        $pdo->prepare("INSERT INTO mod_gpc_sla_rules (sector_id, section, max_hours_response, max_hours_resolve) VALUES (?,?,?,?)")
            ->execute([$sectorId, $section, $maxResp, $maxRes]);
    }
    $_GET['tab'] = 'sla';
    return ['ok' => true, 'message' => 'SLA guardado.'];
} catch (Throwable $e) { return ['ok' => false, 'error' => 'Error: ' . $e->getMessage()]; }
