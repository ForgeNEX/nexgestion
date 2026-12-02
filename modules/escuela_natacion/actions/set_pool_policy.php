<?php
require_once __DIR__ . '/_guard.php';
$guard = escuela_natacion_action_bootstrap(__FILE__, ['natacion_pool_tetris.editar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/** @var PDO $pdo */
$single = (int) ($_POST['single_teacher_per_event'] ?? 0) === 1 ? '1' : '0';

try {
    $driver = (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
    if ($driver === 'sqlite') {
        $stmt = $pdo->prepare("
            INSERT INTO settings (`key`, `value`)
            VALUES (:key, :value)
            ON CONFLICT(`key`) DO UPDATE SET `value` = excluded.`value`
        ");
    } else {
        $stmt = $pdo->prepare("
            INSERT INTO settings (`key`, `value`)
            VALUES (:key, :value)
            ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)
        ");
    }
    $stmt->execute([
        ':key' => 'mod_swim_single_teacher_per_event',
        ':value' => $single,
    ]);
    return ['ok' => true, 'message' => 'Ajuste de política guardado.'];
} catch (Throwable $e) {
    error_log('escuela_natacion set_pool_policy error: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo guardar la política del módulo.'];
}
