<?php
require_once __DIR__ . '/_guard.php';
$guard = energia_action_bootstrap(__FILE__, ['energia_contratos.editar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
require_once __DIR__ . '/_common.php';

if (!energia_db_has_tables($pdo) || !energia_table_exists($pdo, 'mod_energia_etiquetas') || !energia_table_exists($pdo, 'mod_energia_contrato_etiquetas')) {
    return ['ok' => false, 'error' => 'Las etiquetas estarán disponibles tras aplicar la migración del módulo.'];
}

$contractId = (int) ($_POST['contract_id'] ?? 0);
if ($contractId <= 0) {
    return ['ok' => false, 'error' => 'Contrato inválido.'];
}
$actorId = (int) ($GLOBALS['current_user_id'] ?? $_SESSION['user_id'] ?? 0);
$groupId = (int) ($GLOBALS['current_group_id'] ?? $_SESSION['group_id'] ?? 0);
if (!energia_contract_is_accessible($pdo, $contractId, $actorId, $groupId ?: null, false)) {
    return ['ok' => false, 'error' => 'Contrato no encontrado o fuera de tu alcance.'];
}
$rawTags = trim((string) ($_POST['tags'] ?? ''));
$parsed = json_decode($rawTags, true);
if (!is_array($parsed)) {
    $parsed = preg_split('/\s*,\s*/', $rawTags) ?: [];
}
$names = [];
foreach ($parsed as $tag) {
    $name = is_array($tag) ? (string) ($tag['value'] ?? $tag['nombre'] ?? '') : (string) $tag;
    $name = trim(preg_replace('/\s+/', ' ', $name) ?? '');
    if ($name === '') {
        continue;
    }
    $name = function_exists('mb_substr') ? mb_substr($name, 0, 80, 'UTF-8') : substr($name, 0, 80);
    $names[function_exists('mb_strtolower') ? mb_strtolower($name, 'UTF-8') : strtolower($name)] = $name;
    if (count($names) >= 20) {
        break;
    }
}

try {
    $contractStmt = $pdo->prepare('SELECT id FROM mod_energia_contratos WHERE id = ? AND ' . energia_contract_active_where($pdo, '') . ' LIMIT 1');
    $contractStmt->execute([$contractId]);
    if (!(int) $contractStmt->fetchColumn()) {
        return ['ok' => false, 'error' => 'Contrato no encontrado.'];
    }
    $pdo->beginTransaction();
    $pdo->prepare('DELETE FROM mod_energia_contrato_etiquetas WHERE contrato_id = ?')->execute([$contractId]);
    $findStmt = $pdo->prepare('SELECT id FROM mod_energia_etiquetas WHERE LOWER(nombre) = LOWER(?) LIMIT 1');
    $createStmt = $pdo->prepare('INSERT INTO mod_energia_etiquetas (nombre, color, activa) VALUES (?, ?, 1)');
    $linkStmt = $pdo->prepare('INSERT INTO mod_energia_contrato_etiquetas (contrato_id, etiqueta_id) VALUES (?, ?)');
    foreach ($names as $name) {
        $findStmt->execute([$name]);
        $tagId = (int) $findStmt->fetchColumn();
        if ($tagId <= 0) {
            $createStmt->execute([$name, '#6366f1']);
            $tagId = (int) $pdo->lastInsertId();
        }
        $linkStmt->execute([$contractId, $tagId]);
    }
    energia_event($pdo, $contractId, 'etiquetas_actualizadas', $names === [] ? 'Etiquetas eliminadas.' : 'Etiquetas actualizadas: ' . implode(', ', array_values($names)), (int) ($GLOBALS['current_user_id'] ?? $_SESSION['user_id'] ?? 0), ['tags' => array_values($names)]);
    $pdo->commit();
    return ['ok' => true, 'message' => 'Etiquetas actualizadas.'];
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('[energia] save_contract_tags: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudieron guardar las etiquetas.'];
}
