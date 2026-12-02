<?php
/**
 * gobc_oficio_delete · Elimina una categoría de oficio si NO está en uso
 * (trabajadores de RRHH o partidas de presupuesto con esa categoría de MO).
 */

require_once __DIR__ . '/_guard.php';
$__guard = gob_base_action_bootstrap(__FILE__, ['gobc_config.gestionar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';

$pdo = $GLOBALS['pdo'];
$id  = (int)($_POST['id'] ?? 0);
$cat = gob_fetch('gob_categorias', $id);
if (!$cat) return ['ok' => false, 'msg' => 'La categoría no existe.', 'type' => 'error'];

// Bloqueo referencial con probes (los módulos que la usan pueden no estar)
$usos = [];
try {
    if (gob_table_exists($pdo, 'gob_trabajadores')) {
        $st = $pdo->prepare('SELECT COUNT(*) FROM gob_trabajadores WHERE categoria = ?');
        $st->execute([$cat['nombre']]);
        if (($n = (int)$st->fetchColumn()) > 0) $usos[] = $n . ' trabajador(es)';
    }
    if (gob_table_exists($pdo, 'gob_presupuesto_partidas')) {
        $st = $pdo->prepare('SELECT COUNT(*) FROM gob_presupuesto_partidas WHERE categoria_mo = ?');
        $st->execute([$cat['nombre']]);
        if (($n = (int)$st->fetchColumn()) > 0) $usos[] = $n . ' partida(s) de presupuesto';
    }
} catch (Throwable $e) {}
if ($usos) {
    return ['ok' => false, 'msg' => 'No se puede eliminar «' . $cat['label'] . '»: en uso por ' . implode(' y ', $usos) . '. Puedes editarla o dejar de asignarla.', 'type' => 'warning'];
}

try {
    $pdo->prepare('DELETE FROM gob_categorias WHERE id = ?')->execute([$id]);
    gob_audit('config', 'gob_categorias', $id, 'eliminar', null, $cat['nombre'], null);
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error al eliminar: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Oficio «' . $cat['label'] . '» eliminado.', 'type' => 'success'];
