<?php
require_once __DIR__ . '/_guard.php';
$guard = sistema_seguimientos_action_bootstrap(__FILE__, ['gpc_prospects.editar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/** @var PDO $pdo */
require_once __DIR__ . '/_common.php';
gpc_ensure_prospect_contacts_table($pdo);

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    return ['ok' => false, 'error' => 'Método no permitido.'];
}

$prospectId = (int)gpc_post('prospect_id', 0);
$id         = (int)gpc_post('id', 0);
if ($prospectId <= 0 || $id <= 0) return ['ok' => false, 'error' => 'Parámetros requeridos.'];

try {
    $st = $pdo->prepare("SELECT name FROM mod_gpc_prospect_contacts WHERE id = ? AND prospect_id = ? LIMIT 1");
    $st->execute([$id, $prospectId]);
    $name = (string)$st->fetchColumn();

    $pdo->prepare("DELETE FROM mod_gpc_prospect_contacts WHERE id = ? AND prospect_id = ?")
        ->execute([$id, $prospectId]);

    if ($name !== '') {
        gpc_log_event($pdo, $prospectId, 'contact_removed', "Persona de contacto eliminada: $name", ['contact_id' => $id]);
    }

    $_GET['mode'] = 'detail';
    $_GET['id']   = $prospectId;
    return ['ok' => true, 'message' => 'Persona eliminada.'];
} catch (Throwable $e) {
    return ['ok' => false, 'error' => 'No se pudo eliminar: ' . $e->getMessage()];
}
