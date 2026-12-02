<?php
require_once __DIR__ . '/_guard.php';
$guard = store_builder_action_bootstrap(__FILE__, ['store_builder_landing.ver'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/** @var PDO $pdo */

$sectionKey = strtolower(trim((string) ($_POST['section_key'] ?? '')));
if ($sectionKey === '') {
    return ['ok' => false, 'error' => 'Sección inválida.'];
}

try {
    $stmt = $pdo->prepare('DELETE FROM mod_store_builder_sections WHERE section_key = :section_key');
    $stmt->execute([':section_key' => $sectionKey]);
    return ['ok' => true, 'error' => null, 'message' => 'Sección restaurada.'];
} catch (Throwable $e) {
    error_log('store_builder reset_section: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo restaurar la sección.'];
}

