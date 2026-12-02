<?php
/**
 * FLOTA · Acción fuente_save — crea o renombra una fuente de adquisición.
 * {id?, nombre}. Nombre obligatorio y único (la tabla lo exige: UNIQUE).
 */
require_once __DIR__ . '/_guard.php';
$guard = flota_action_bootstrap(__FILE__, ['flota_config.gestionar'], ['POST']);
if (!$guard['ok']) return $guard;
require_once __DIR__ . '/../includes/helpers.php';

$pdo = $GLOBALS['pdo'];

$id     = (int)($_POST['id'] ?? 0);
$nombre = trim((string)($_POST['nombre'] ?? ''));

if ($nombre === '') {
    return fl_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'El nombre de la fuente no puede estar vacío.']);
}
if (mb_strlen($nombre) > 190) {
    return fl_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'El nombre de la fuente es demasiado largo (máx. 190 caracteres).']);
}

// Duplicado (case-insensitive, excluyendo la propia fila).
$st = $pdo->prepare('SELECT COUNT(*) FROM fl_fuentes WHERE LOWER(nombre) = LOWER(?) AND id <> ?');
$st->execute([$nombre, $id]);
if ((int)$st->fetchColumn() > 0) {
    return fl_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'Ya existe otra fuente llamada «' . $nombre . '».']);
}

if ($id > 0) {
    $fuente = fl_fetch('fl_fuentes', $id);
    if (!$fuente) {
        return fl_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'La fuente no existe.']);
    }
    $pdo->prepare('UPDATE fl_fuentes SET nombre = ? WHERE id = ?')->execute([$nombre, $id]);
    return fl_action_respond(['ok' => true, 'id' => $id, 'msg' => 'Fuente renombrada a «' . $nombre . '».']);
}

$pdo->prepare('INSERT INTO fl_fuentes (nombre, veces_usada, created_at) VALUES (?,0,?)')
    ->execute([$nombre, fl_now()]);

return fl_action_respond(['ok' => true, 'id' => (int)$pdo->lastInsertId(), 'msg' => 'Fuente «' . $nombre . '» añadida.']);
