<?php
/**
 * gobc_cat_item_delete · Elimina la personalización de un valor de catálogo.
 *  - Clave PERSONALIZADA (no existe en la serie): se borra del todo.
 *  - Clave DE SERIE: se borra el override → «restaurar valores de serie»
 *    (nunca desaparece del código; las máquinas de estado la siguen teniendo).
 */

require_once __DIR__ . '/_guard.php';
$__guard = gob_base_action_bootstrap(__FILE__, ['gobc_config.gestionar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';

$pdo   = $GLOBALS['pdo'];
$tipo  = trim((string)($_POST['tipo'] ?? ''));
$clave = trim((string)($_POST['clave'] ?? ''));

$registry = gob_catalog_registry();
if (!isset($registry[$tipo]) || $clave === '') {
    return ['ok' => false, 'msg' => 'Catálogo o clave no válidos.', 'type' => 'error'];
}

[$titulo, $slug, $fn] = $registry[$tipo];
$esSerie = false;
$libHermano = __DIR__ . '/../../' . $slug . '/lib.php';
if (is_file($libHermano)) {
    require_once $libHermano;
    $esSerie = array_key_exists($clave, gob_catalog_defaults_of($fn));
}

try {
    $st = $pdo->prepare('DELETE FROM gob_catalogos WHERE tipo = ? AND clave = ?');
    $st->execute([$tipo, $clave]);
    if ($st->rowCount() === 0 && !$esSerie) {
        return ['ok' => false, 'msg' => 'El valor no existe.', 'type' => 'error'];
    }
    gob_audit('config', 'gob_catalogos', 0, $esSerie ? 'restaurar' : 'eliminar', $tipo, $clave, null);
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error al eliminar: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => $esSerie
    ? 'Personalización de «' . $clave . '» eliminada: vuelve a los valores de serie.'
    : 'Valor «' . $clave . '» eliminado de ' . $titulo . '.', 'type' => 'success'];
