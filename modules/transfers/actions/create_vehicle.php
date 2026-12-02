<?php

require_once __DIR__ . '/_guard.php';
require_once __DIR__ . '/../lib.php';
require_once dirname(__DIR__, 2) . '/db.php';
require_once dirname(__DIR__, 2) . '/helpers.php';
require_once dirname(__DIR__, 2) . '/auth.php';
require_once dirname(__DIR__, 2) . '/src/Modulos/GestorModulos.php';

$guard = transfers_action_bootstrap($pdo);
if (!$guard['ok']) return $guard;
$name = trim((string) ($_POST['name'] ?? ''));
$capacity = (int) ($_POST['capacity'] ?? 0);
$description = trim((string) ($_POST['description'] ?? ''));
if ($name === '' || mb_strlen($name) > 190 || $capacity < 1 || $capacity > 50) transfers_action_fail(422, 'Indica nombre y capacidad válida.');
$stmt = $pdo->prepare("INSERT INTO mod_transfers_vehicles (name, capacity, description, status) VALUES (:name, :capacity, :description, 'active')");
$stmt->execute([':name' => $name, ':capacity' => $capacity, ':description' => $description !== '' ? mb_substr($description, 0, 2000) : null]);
transfers_action_redirect('admin.php?view=transfers_catalogo&notice=vehicle_created');
