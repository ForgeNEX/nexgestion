<?php
require_once __DIR__ . '/_guard.php';
$guard = sistema_seguimientos_action_bootstrap(__FILE__, ['gpc_kanban.editar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/** @var PDO $pdo */
require_once __DIR__ . '/_common.php';
$id   = (int)gpc_post('id', 0);
$date = trim((string)gpc_post('next_action_date', '')) ?: null;
if ($id <= 0) return ['ok' => false, 'error' => 'ID requerido.'];
try {
    $pdo->prepare('UPDATE mod_gpc_prospects SET next_action_date = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?')->execute([$date, $id]);
    gpc_log_event($pdo, $id, 'date_set', "Próxima acción: " . ($date ?: '—'), ['date' => $date]);
    return ['ok' => true, 'message' => 'Fecha guardada.'];
} catch (Throwable $e) {
    return ['ok' => false, 'error' => 'No se pudo guardar.'];
}
