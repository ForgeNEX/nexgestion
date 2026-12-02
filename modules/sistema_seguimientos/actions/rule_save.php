<?php
require_once __DIR__ . '/_guard.php';
$guard = sistema_seguimientos_action_bootstrap(__FILE__, ['gpc_config.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/** @var PDO $pdo */
require_once __DIR__ . '/_common.php';
$name = trim((string)gpc_post('name', ''));
$cond = trim((string)gpc_post('conditions_json', ''));
$act  = trim((string)gpc_post('actions_json', ''));
if ($name === '' || $cond === '' || $act === '') return ['ok' => false, 'error' => 'Faltan campos.'];
if (json_decode($cond, true) === null) return ['ok' => false, 'error' => 'Condiciones: JSON inválido.'];
if (json_decode($act, true) === null)  return ['ok' => false, 'error' => 'Acciones: JSON inválido.'];
try {
    $pdo->prepare('INSERT INTO mod_gpc_rules (name, conditions_json, actions_json) VALUES (?,?,?)')
        ->execute([$name, $cond, $act]);
    $_GET['tab'] = 'rules';
    return ['ok' => true, 'message' => 'Regla añadida.'];
} catch (Throwable $e) {
    return ['ok' => false, 'error' => 'No se pudo crear.'];
}
