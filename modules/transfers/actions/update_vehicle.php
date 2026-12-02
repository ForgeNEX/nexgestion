<?php

require_once __DIR__ . '/_guard.php';
require_once __DIR__ . '/../lib.php';
require_once dirname(__DIR__, 2) . '/db.php';
require_once dirname(__DIR__, 2) . '/helpers.php';
require_once dirname(__DIR__, 2) . '/auth.php';
require_once dirname(__DIR__, 2) . '/src/Modulos/GestorModulos.php';

$guard = transfers_action_bootstrap($pdo);
if (!$guard['ok']) return $guard;
$id = (int) ($_POST['id'] ?? 0);
$name = trim((string) ($_POST['name'] ?? ''));
$capacity = (int) ($_POST['capacity'] ?? 0);
$description = trim((string) ($_POST['description'] ?? ''));
$status = strtolower(trim((string) ($_POST['status'] ?? 'active')));
if ($id <= 0 || $name === '' || mb_strlen($name) > 190 || $capacity < 1 || $capacity > 50 || !in_array($status, ['active', 'inactive'], true)) transfers_action_fail(422, 'Datos de vehículo no válidos.');
$stmt = $pdo->prepare("UPDATE mod_transfers_vehicles SET name = :name, capacity = :capacity, description = :description, status = :status, updated_at = CURRENT_TIMESTAMP WHERE id = :id");
$stmt->execute([':id' => $id, ':name' => $name, ':capacity' => $capacity, ':description' => $description !== '' ? mb_substr($description, 0, 2000) : null, ':status' => $status]);
transfers_action_redirect('admin.php?view=transfers_catalogo&notice=vehicle_updated');
