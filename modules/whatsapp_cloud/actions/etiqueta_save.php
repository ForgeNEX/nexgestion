<?php
/**
 * whatsapp · etiqueta_save — crea (sin id) o edita (con id) una etiqueta.
 * POST: nombre (obligatorio, único sin distinguir mayúsculas), color (#rrggbb),
 * descripcion (opcional), activa (1|0).
 */
require_once __DIR__ . '/_guard.php';
require_once __DIR__ . '/../includes/helpers.php';

$boot = wa_action_bootstrap(['wa_etiquetas.crear', 'wa_etiquetas.editar'], ['POST']);
if (!$boot['ok']) { return $boot; }
global $pdo;

$id = (int) ($_POST['id'] ?? 0);
$nombre = trim((string) ($_POST['nombre'] ?? ''));
$color = strtoupper(trim((string) ($_POST['color'] ?? '')));
$descripcion = trim((string) ($_POST['descripcion'] ?? ''));
$activa = (!isset($_POST['activa']) || (string) $_POST['activa'] === '' || (string) $_POST['activa'] === '1' || (string) $_POST['activa'] === 'on') ? 1 : 0;

if ($nombre === '') { return ['ok' => false, 'error' => 'El nombre de la etiqueta es obligatorio.']; }
if (mb_strlen($nombre) > 80) { return ['ok' => false, 'error' => 'El nombre no puede superar 80 caracteres.']; }
if (!preg_match('/^#[0-9A-F]{6}$/', $color)) { $color = '#25D366'; }
if (mb_strlen($descripcion) > 255) { $descripcion = mb_substr($descripcion, 0, 255); }

$agent = wa_current_agent($pdo, wa_current_user_id());
if ($agent['rol'] === 'lectura') { return ['ok' => false, 'error' => 'Tu rol en WhatsApp es de solo lectura.']; }

$stmt = $pdo->prepare('SELECT id FROM wa_etiquetas WHERE LOWER(nombre) = LOWER(?) AND id <> ?');
$stmt->execute([$nombre, $id]);
if ((int) $stmt->fetchColumn() > 0) {
    return ['ok' => false, 'error' => 'Ya existe una etiqueta llamada "' . $nombre . '".'];
}

if ($id > 0) {
    $stmt = $pdo->prepare('SELECT id FROM wa_etiquetas WHERE id = ?');
    $stmt->execute([$id]);
    if (!$stmt->fetchColumn()) { return ['ok' => false, 'error' => 'La etiqueta no existe.']; }
    $pdo->prepare('UPDATE wa_etiquetas SET nombre = ?, color = ?, descripcion = ?, activa = ? WHERE id = ?')
        ->execute([$nombre, $color, $descripcion !== '' ? $descripcion : null, $activa, $id]);
    return ['ok' => true, 'id' => $id, 'mensaje' => 'Etiqueta "' . $nombre . '" actualizada.'];
}

$pdo->prepare('INSERT INTO wa_etiquetas (nombre, color, descripcion, activa, creado_en) VALUES (?, ?, ?, ?, ?)')
    ->execute([$nombre, $color, $descripcion !== '' ? $descripcion : null, $activa, date('Y-m-d H:i:s')]);
return ['ok' => true, 'id' => (int) $pdo->lastInsertId(), 'mensaje' => 'Etiqueta "' . $nombre . '" creada.'];
