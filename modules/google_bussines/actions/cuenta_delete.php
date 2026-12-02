<?php
/**
 * GOOGLE BUSINESS · cuenta_delete — baja lógica de una conexión (soft delete).
 * La vista confirma con gbConfirm avisando del nº de fichas vinculadas; aquí
 * se marca deleted_at en la cuenta Y en cascada en sus fichas (una ficha sin
 * conexión no es operable), dejando rastro en el historial de cada ficha.
 */
require_once __DIR__ . '/_guard.php';
$guard = gb_action_bootstrap(__FILE__, ['gb_cuentas.eliminar'], ['POST']);
if (!$guard['ok']) return $guard;
require_once __DIR__ . '/../includes/helpers.php';

$pdo = $GLOBALS['pdo'];
$id  = (int)($_POST['id'] ?? 0);

$cuenta = gb_cuenta($id);
if (!$cuenta) {
    return gb_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'La conexión no existe o ya fue eliminada.']);
}

$now = date('Y-m-d H:i:s');

$st = $pdo->prepare('SELECT id, nombre FROM gb_listings WHERE cuenta_id = ? AND deleted_at IS NULL');
$st->execute([$id]);
$fichas = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];

foreach ($fichas as $f) {
    gb_historial_log((int)$f['id'], 'conexion', 'Conexión eliminada',
        $cuenta['nombre'], 'Ficha archivada junto a la conexión «' . $cuenta['nombre'] . '»');
}
if ($fichas) {
    $pdo->prepare('UPDATE gb_listings SET deleted_at = ?, updated_at = ? WHERE cuenta_id = ? AND deleted_at IS NULL')
        ->execute([$now, $now, $id]);
}
$pdo->prepare('UPDATE gb_cuentas SET deleted_at = ?, updated_at = ? WHERE id = ?')->execute([$now, $now, $id]);

$msg = 'Conexión «' . $cuenta['nombre'] . '» eliminada'
     . ($fichas ? ' junto con sus ' . count($fichas) . ' ficha' . (count($fichas) === 1 ? '' : 's') . ' vinculada' . (count($fichas) === 1 ? '' : 's') : '')
     . ' (baja lógica: el historial se conserva).';

return gb_action_respond(['ok' => true, 'id' => $id, 'msg' => $msg]);
