<?php
/** @var PDO $pdo */
// Contrato: la acción DEVUELVE el array de resultado; el router/core lo emite como JSON.
require_once __DIR__ . '/_guard.php';
$guard = email_studio_action_bootstrap(__FILE__, ['email_studio_panel.crear'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
if (!headers_sent()) { header('Content-Type: application/json; charset=utf-8'); }

$name   = trim((string)($_POST['name'] ?? ''));
$width  = (int)($_POST['width_px'] ?? 0);
$height = (int)($_POST['height_px'] ?? 0);
$userId = (int)($_SESSION['user_id'] ?? 0);

if (function_exists('mb_substr')) { $name = mb_substr($name, 0, 80); } else { $name = substr($name, 0, 80); }

if ($name === '') { return ['ok' => false, 'error' => 'Ponle un nombre al formato.']; }
if ($width < 320 || $width > 900) { return ['ok' => false, 'error' => 'La anchura debe estar entre 320 y 900 píxeles.']; }
if ($height !== 0 && ($height < 200 || $height > 4000)) { $height = 0; }

try {
    $stmt = $pdo->prepare('INSERT INTO es_custom_formats (name, width_px, height_px, created_by_user_id, created_at)
        VALUES (:name, :w, :h, :uid, CURRENT_TIMESTAMP)');
    $stmt->execute([
        ':name' => $name,
        ':w'    => $width,
        ':h'    => $height ?: null,
        ':uid'  => $userId ?: null,
    ]);
    return ['ok' => true, 'id' => (int)$pdo->lastInsertId(), 'name' => $name, 'width_px' => $width, 'height_px' => $height ?: null];
} catch (Throwable $e) {
    error_log('email_studio save_custom_format error: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo guardar el formato.'];
}
