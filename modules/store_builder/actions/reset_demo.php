<?php
require_once __DIR__ . '/_guard.php';
$guard = store_builder_action_bootstrap(__FILE__, ['store_builder_landing.ver'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/** @var PDO $pdo */

try {
    $stmt = $pdo->prepare('DELETE FROM mod_store_builder_sections');
    $stmt->execute();
    return ['ok' => true, 'error' => null, 'message' => 'Demo restaurada.'];
} catch (Throwable $e) {
    error_log('store_builder reset_demo: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo restaurar la demo.'];
}

