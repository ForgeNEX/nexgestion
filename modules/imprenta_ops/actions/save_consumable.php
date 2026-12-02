<?php
/** @var PDO $pdo */

require_once __DIR__ . '/_guard.php';
$bootstrap = imprenta_ops_action_bootstrap(__FILE__, ['imprenta_ops_consumibles.editar'], ['POST']);
if (!($bootstrap['ok'] ?? false)) {
    return $bootstrap;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    return;
}

$name = trim((string) ($_POST['name'] ?? ''));
$type = trim((string) ($_POST['consumable_type'] ?? 'head'));
$cost = (float) ($_POST['cost'] ?? 0);

if ($name === '') {
    $module_action_result = ['ok' => false, 'error' => 'El nombre es obligatorio.'];
    return;
}

try {
    $stmt = $pdo->prepare('INSERT INTO mod_print_consumables (name, consumable_type, cost) VALUES (?, ?, ?)');
    $stmt->execute([$name, $type, $cost]);
    $module_action_result = ['ok' => true, 'message' => 'Consumible guardado con éxito.'];
} catch (Throwable $e) {
    $module_action_result = ['ok' => false, 'error' => 'Error al guardar consumible: ' . $e->getMessage()];
}
