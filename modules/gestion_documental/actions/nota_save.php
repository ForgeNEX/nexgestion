<?php
require_once __DIR__ . '/_guard.php';
$guard = gestdoc_action_bootstrap(__FILE__, ['gestdoc_expediente.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/** @var PDO $pdo */
require_once __DIR__ . '/_common.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    return ['ok' => false, 'error' => 'Método no permitido.'];
}
$expedienteId = gd_post_int('expediente_id');
$tipo         = gd_post_str('tipo', 'nota');
$body         = gd_post_str('body');

if ($expedienteId <= 0 || $body === '') {
    return ['ok' => false, 'error' => 'Datos incompletos.'];
}
if (!in_array($tipo, ['nota','alerta','aviso'], true)) $tipo = 'nota';

try {
    $pdo->prepare('INSERT INTO mod_gestdoc_notas (expediente_id, autor_user_id, tipo, body) VALUES (?,?,?,?)')
        ->execute([$expedienteId, (int)($_SESSION['user_id'] ?? 0) ?: null, $tipo, $body]);
    return ['ok' => true, 'message' => 'Nota guardada.'];
} catch (Throwable $e) {
    return ['ok' => false, 'error' => 'No se pudo guardar la nota.'];
}
