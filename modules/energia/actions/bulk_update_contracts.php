<?php
require_once __DIR__ . '/_guard.php';
$guard = energia_action_bootstrap(__FILE__, ['energia_contratos.editar_estado', 'energia_contratos.editar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
require_once __DIR__ . '/_common.php';

if (!energia_db_has_tables($pdo)) {
    return ['ok' => false, 'error' => 'El módulo no está instalado.'];
}
$operation = trim((string) ($_POST['operation'] ?? ''));
$ids = array_values(array_unique(array_filter(array_map('intval', (array) ($_POST['ids'] ?? [])), static fn(int $id): bool => $id > 0)));
if (!in_array($operation, ['estado', 'comercial'], true) || $ids === []) {
    return ['ok' => false, 'error' => 'Selecciona al menos un contrato y una acción válida.'];
}
if (count($ids) > 100) {
    return ['ok' => false, 'error' => 'La acción masiva admite como máximo 100 contratos.'];
}

$actorId = (int) ($GLOBALS['current_user_id'] ?? $_SESSION['user_id'] ?? 0);
$groupId = (int) ($GLOBALS['current_group_id'] ?? $_SESSION['group_id'] ?? 0);
$manager = new GestorModulos($pdo, dirname(__DIR__, 3));
$canEdit = $manager->tienePermiso('energia', 'energia_contratos.editar', $groupId ?: null);
$canEditState = $manager->tienePermiso('energia', 'energia_contratos.editar_estado', $groupId ?: null);
if (($operation === 'estado' && !$canEditState) || ($operation === 'comercial' && !$canEdit)) {
    return ['ok' => false, 'error' => 'No tienes permiso para esta acción masiva.'];
}

if ($operation === 'estado') {
    $value = strtolower(trim((string) ($_POST['status'] ?? '')));
    $allowed = array_map(static fn(array $state): string => (string) ($state['clave'] ?? ''), array_filter(energia_estados($pdo), static fn(array $state): bool => (int) ($state['activo'] ?? 0) === 1));
    if (!in_array($value, $allowed, true)) {
        return ['ok' => false, 'error' => 'El estado seleccionado no es válido.'];
    }
    $statusDate = trim((string) ($_POST['status_date'] ?? ''));
    $incidentMotive = trim((string) ($_POST['incident_motive'] ?? ''));
    $incidentPriority = trim((string) ($_POST['incident_priority'] ?? 'media'));
    $incidentNotes = trim((string) ($_POST['incident_notes'] ?? ''));
} else {
    $value = (string) max(0, (int) ($_POST['owner_user_id'] ?? 0));
    if ((int) $value <= 0) {
        return ['ok' => false, 'error' => 'Selecciona un comercial válido.'];
    }
    $ownerStmt = $pdo->prepare('SELECT name FROM users WHERE id = ? LIMIT 1');
    $ownerStmt->execute([(int) $value]);
    $ownerName = trim((string) $ownerStmt->fetchColumn());
    if ($ownerName === '') {
        return ['ok' => false, 'error' => 'El comercial seleccionado no existe.'];
    }
}

try {
    $scope = energia_contract_access_scope($pdo, $actorId, $groupId ?: null, 'c', 'energia_bulk_access');
    $placeholders = [];
    $params = $scope['params'] ?? [];
    foreach ($ids as $index => $id) {
        $key = ':id_' . $index;
        $placeholders[] = $key;
        $params[$key] = $id;
    }
    $where = $scope['where'] ?? [];
    $where[] = energia_contract_active_where($pdo, 'c');
    $where[] = 'c.id IN (' . implode(', ', $placeholders) . ')';
    $select = $pdo->prepare('SELECT c.id, c.estado, c.owner_user_id, c.contrato_ref, c.gerencia_id, u.name AS owner_name FROM mod_energia_contratos c LEFT JOIN mod_energia_gerencias g ON g.id = c.gerencia_id LEFT JOIN users u ON u.id = c.owner_user_id WHERE ' . implode(' AND ', $where));
    $select->execute($params);
    $contracts = $select->fetchAll(PDO::FETCH_ASSOC) ?: [];
    if ($contracts === []) {
        return ['ok' => false, 'error' => 'No hay contratos seleccionados dentro de tu alcance.'];
    }

    if ($operation === 'comercial') {
        foreach ($contracts as $contract) {
            $gerenciaId = (int) ($contract['gerencia_id'] ?? 0);
            if ($gerenciaId <= 0) continue;
            $membership = $pdo->prepare('SELECT 1 FROM mod_energia_gerencias g LEFT JOIN mod_energia_gerencia_miembros gm ON gm.gerencia_id = g.id WHERE g.id = ? AND (gm.user_id = ? OR g.manager_user_id = ? OR g.director_user_id = ?) LIMIT 1');
            $membership->execute([$gerenciaId, (int) $value, (int) $value, (int) $value]);
            if (!$membership->fetchColumn()) {
                return ['ok' => false, 'error' => 'El comercial elegido no pertenece a una de las gerencias de los contratos seleccionados.'];
            }
        }
    }

    $pdo->beginTransaction();
    $deferredAutomations = [];
    foreach ($contracts as $contract) {
        $contractId = (int) $contract['id'];
        if ($operation === 'estado') {
            $transition = energia_transition_contract($pdo, $contractId, $value, [
                'actor_user_id' => $actorId,
                'group_id' => $groupId,
                'status_date' => $statusDate,
                'incident_motive' => $incidentMotive,
                'incident_priority' => $incidentPriority,
                'incident_notes' => $incidentNotes,
                'source' => 'accion_masiva',
                'bulk' => true,
                'defer_automation' => true,
            ]);
            if (empty($transition['ok'])) {
                throw new DomainException((string) ($transition['error'] ?? 'No se pudo cambiar el estado de uno de los contratos.'));
            }
            if (is_array($transition['automation'] ?? null)) {
                $deferredAutomations[] = $transition['automation'];
            }
        } else {
            $previousOwner = trim((string) ($contract['owner_name'] ?? ''));
            $pdo->prepare('UPDATE mod_energia_contratos SET owner_user_id = ?, fecha_ultimo_cambio = CURRENT_TIMESTAMP WHERE id = ?')->execute([(int) $value, $contractId]);
            energia_event($pdo, $contractId, 'comercial_reasignado', 'Reasignación masiva a ' . $ownerName, $actorId, ['from_label' => $previousOwner, 'to_label' => $ownerName, 'bulk' => true]);
        }
    }
    $pdo->commit();
    foreach ($deferredAutomations as $automation) {
        $event = trim((string) ($automation['event'] ?? ''));
        if ($event !== '' && is_array($automation['context'] ?? null)) {
            energia_emit_contract_automation($pdo, $event, $automation['context']);
        }
    }
    return ['ok' => true, 'message' => count($contracts) . ' contratos actualizados.'];
} catch (DomainException $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    return ['ok' => false, 'error' => $e->getMessage()];
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('[energia] bulk_update_contracts: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo completar la acción masiva.'];
}
