<?php
require_once __DIR__ . '/_guard.php';
$guard = energia_action_bootstrap(__FILE__, ['energia_contratos.editar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
require_once __DIR__ . '/_common.php';
if (!energia_db_has_tables($pdo)) {
    return ['ok' => false, 'error' => 'El modulo no esta instalado.'];
}

$id = (int) ($_POST['id'] ?? 0);
if ($id <= 0) {
    return ['ok' => false, 'error' => 'Contrato invalido.'];
}

$actorId = (int) ($GLOBALS['current_user_id'] ?? $_SESSION['user_id'] ?? 0);
$groupId = (int) ($GLOBALS['current_group_id'] ?? $_SESSION['group_id'] ?? 0);
if (!energia_contract_is_accessible($pdo, $id, $actorId, $groupId ?: null, false)) {
    return ['ok' => false, 'error' => 'Contrato no encontrado o fuera de tu alcance.'];
}

try {
    $stmt = $pdo->prepare('
        SELECT id, client_id, cliente_nombre, cliente_doc, datos_json
        FROM mod_energia_contratos
        WHERE id = ? AND ' . energia_contract_active_where($pdo, '') . '
        LIMIT 1
    ');
    $stmt->execute([$id]);
    $contract = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
    if (!$contract) {
        return ['ok' => false, 'error' => 'Contrato no encontrado o archivado.'];
    }

    $datos = json_decode((string) ($contract['datos_json'] ?? ''), true);
    $datos = is_array($datos) ? $datos : [];
    $currentClientId = (int) ($contract['client_id'] ?? 0);
    $resolvedClientId = energia_sync_client_from_contract($pdo, $contract, $datos, $currentClientId);

    if ($resolvedClientId === null || $resolvedClientId <= 0) {
        return ['ok' => false, 'error' => 'No se pudo resolver ni crear un cliente CRM compatible para este contrato.'];
    }
    if ($resolvedClientId === $currentClientId) {
        return ['ok' => true, 'message' => 'El contrato ya estaba vinculado al cliente CRM #' . $resolvedClientId . '.'];
    }

    $updateStmt = $pdo->prepare('UPDATE mod_energia_contratos SET client_id = ?, fecha_ultimo_cambio = CURRENT_TIMESTAMP WHERE id = ?');
    $updateStmt->execute([$resolvedClientId, $id]);

    energia_event(
        $pdo,
        $id,
        'cliente_crm_vinculado',
        'Contrato vinculado manualmente a cliente CRM',
        $actorId,
        [
            'from' => $currentClientId > 0 ? $currentClientId : null,
            'to' => $resolvedClientId,
        ]
    );

    return ['ok' => true, 'message' => 'Contrato vinculado al cliente CRM #' . $resolvedClientId . '.'];
} catch (Throwable $e) {
    error_log('[energia] sync_contract_client: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo vincular el contrato con un cliente CRM.'];
}
