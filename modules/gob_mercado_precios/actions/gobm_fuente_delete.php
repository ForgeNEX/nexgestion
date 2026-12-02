<?php
/**
 * NEX Obras · gob_mercado_precios · Elimina una fuente del catálogo de dominios.
 * No toca los precios ya extraídos de ella (conservan su fuente_nombre/url).
 */
require_once __DIR__ . '/_guard.php';
$__guard = gob_mercado_precios_action_bootstrap(__FILE__, ['gobm_fuentes.eliminar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';
$pdo = $GLOBALS['pdo'];

$id = (int)($_POST['id'] ?? 0);
$f = $id > 0 ? gob_fetch('gob_mp_fuentes', $id) : null;
if (!$f) return ['ok' => false, 'msg' => 'Esa fuente ya no existe.', 'type' => 'error'];

try {
    $st = $pdo->prepare('SELECT COUNT(*) FROM gob_mp_precios WHERE fuente_url LIKE ?');
    $st->execute(['%' . $f['dominio'] . '%']);
    $usos = (int)$st->fetchColumn();

    $pdo->prepare('DELETE FROM gob_mp_fuentes WHERE id = ?')->execute([$id]);
    gob_audit('mercado_precios', 'gob_mp_fuentes', $id, 'eliminar', 'dominio', $f['dominio'], null);
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'No se pudo eliminar: ' . $e->getMessage(), 'type' => 'error'];
}

$msg = 'Fuente ' . $f['dominio'] . ' eliminada del catálogo.';
if ($usos > 0) {
    $msg .= ' Los ' . $usos . ' precios que vinieron de ella se conservan; si vuelve a aparecer en una búsqueda se registrará de nuevo con fiabilidad media.';
}
return ['ok' => true, 'type' => 'success', 'msg' => $msg];
