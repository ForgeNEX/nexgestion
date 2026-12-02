<?php

declare(strict_types=1);

require_once __DIR__ . '/_guard.php';
$guard = school_water_action_bootstrap(__FILE__);
if (!$guard['ok']) return $guard;

/** @var PDO $pdo */
$blockId = (int) ($_POST['block_id'] ?? 0);
$freeze = (int) ($_POST['freeze'] ?? 0) === 1;
if ($blockId <= 0) return ['ok' => false, 'error' => 'Bloque de propuesta inválido.'];
try {
    $update = $pdo->prepare('UPDATE mod_water_sandbox_blocks SET is_frozen = :frozen, frozen_by_user_id = :user_id, frozen_at = :frozen_at, updated_at = CURRENT_TIMESTAMP WHERE id = :id');
    $update->execute([':frozen' => $freeze ? 1 : 0, ':user_id' => $freeze ? ((int) ($GLOBALS['current_user_id'] ?? 0) ?: null) : null, ':frozen_at' => $freeze ? date('Y-m-d H:i:s') : null, ':id' => $blockId]);
    if ($update->rowCount() < 1) return ['ok' => false, 'error' => 'Bloque no encontrado o sin cambios.'];
    return ['ok' => true, 'message' => $freeze ? 'Columna congelada; el motor no modificará sus asignaciones.' : 'Columna desbloqueada para el motor automático.'];
} catch (Throwable $e) {
    error_log('school_water toggle proposal freeze error: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo cambiar el bloqueo de la propuesta.'];
}
