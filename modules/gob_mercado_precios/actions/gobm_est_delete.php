<?php
/**
 * NEX Obras · gob_mercado_precios · Borra un estudio con sus resultados.
 *
 * Los PRECIOS ya extraídos NO se borran por defecto: son el activo del módulo y
 * pueden estar promocionados al banco. Quedan desligados (estudio_id = NULL) y
 * siguen visibles en «Precios de mercado». Con purgar=1 se borran también.
 */
require_once __DIR__ . '/_guard.php';
$__guard = gob_mercado_precios_action_bootstrap(__FILE__, ['gobm_mercado.eliminar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';
$pdo = $GLOBALS['pdo'];

$id = (int)($_POST['id'] ?? 0);
$purgar = !empty($_POST['purgar']);
$e = $id > 0 ? gob_fetch('gob_mp_estudios', $id) : null;
if (!$e) return ['ok' => false, 'msg' => 'Ese estudio ya no existe.', 'type' => 'error'];

try {
    $st = $pdo->prepare('SELECT COUNT(*) FROM gob_mp_precios WHERE estudio_id = ?');
    $st->execute([$id]);
    $nPrecios = (int)$st->fetchColumn();

    $pdo->beginTransaction();
    if ($purgar) {
        $pdo->prepare('DELETE FROM gob_mp_precios WHERE estudio_id = ?')->execute([$id]);
    } else {
        $pdo->prepare('UPDATE gob_mp_precios SET estudio_id = NULL, resultado_id = NULL,
                       updated_at = ' . gob_sql_now($pdo) . ' WHERE estudio_id = ?')->execute([$id]);
    }
    $pdo->prepare('DELETE FROM gob_mp_resultados WHERE estudio_id = ?')->execute([$id]);
    $pdo->prepare('DELETE FROM gob_mp_estudios WHERE id = ?')->execute([$id]);
    $pdo->commit();
} catch (Throwable $e2) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    return ['ok' => false, 'msg' => 'No se pudo eliminar el estudio: ' . $e2->getMessage(), 'type' => 'error'];
}

gob_audit('mercado_precios', 'gob_mp_estudios', $id, 'eliminar', 'titulo', $e['titulo'], null);

$msg = 'Estudio «' . $e['titulo'] . '» eliminado.';
if ($nPrecios > 0) {
    $msg .= $purgar
        ? ' Se borraron también sus ' . $nPrecios . ' precios.'
        : ' Sus ' . $nPrecios . ' precios se conservan en «Precios de mercado» (ya no cuelgan de ningún estudio).';
}
return ['ok' => true, 'type' => 'success', 'msg' => $msg];
