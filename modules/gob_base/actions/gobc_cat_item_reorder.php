<?php
/**
 * gobc_cat_item_reorder · Guarda el ORDEN completo de un catálogo tras
 * arrastrar y soltar filas en Configuración > Catálogos y listas. Recibe el
 * array de claves `claves[]` en el orden final (tal y como quedaron en la
 * tabla del panel) y persiste `orden` en gob_catalogos para cada una,
 * creando el override si la clave todavía no tenía fila (igual que hace
 * gobc_cat_item_save al editar/ocultar un valor).
 */

require_once __DIR__ . '/_guard.php';
$__guard = gob_base_action_bootstrap(__FILE__, ['gobc_config.gestionar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';

$pdo    = $GLOBALS['pdo'];
$tipo   = trim((string)($_POST['tipo'] ?? ''));
$claves = $_POST['claves'] ?? [];
if (!is_array($claves)) $claves = [];

$registry = gob_catalog_registry();
if (!isset($registry[$tipo])) {
    return ['ok' => false, 'msg' => 'Catálogo no válido.', 'type' => 'error'];
}
[$titulo, , ] = $registry[$tipo];

$claves = array_values(array_filter(
    array_map(fn($c) => strtolower(trim((string)$c)), $claves),
    fn($c) => $c !== ''
));
if (!$claves) {
    return ['ok' => false, 'msg' => 'No se recibió ningún orden que guardar.', 'type' => 'error'];
}

try {
    $sel = $pdo->prepare('SELECT id FROM gob_catalogos WHERE tipo = ? AND clave = ? LIMIT 1');
    $ins = $pdo->prepare('INSERT INTO gob_catalogos (tipo, clave, label, color, orden, activo) VALUES (?,?,?,?,?,1)');
    $upd = $pdo->prepare('UPDATE gob_catalogos SET orden = ?, updated_at = ' . gob_sql_now($pdo) . ' WHERE id = ?');
    $pos = 0;
    foreach ($claves as $clave) {
        $pos += 10; // huecos de 10 en 10, igual que el orden "de serie" que calcula gob_catalog()
        $sel->execute([$tipo, $clave]);
        $id = (int)$sel->fetchColumn();
        if ($id) {
            $upd->execute([$pos, $id]);
        } else {
            // Clave de serie sin override todavía: se crea uno solo con el orden
            // (label/color en blanco = "conservar los de serie", igual que el resto del módulo).
            $ins->execute([$tipo, $clave, '', '', $pos]);
        }
    }
    gob_audit('config', 'gob_catalogos', 0, 'reordenar', $tipo, null, implode(',', $claves));
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error al reordenar: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Orden de ' . $titulo . ' actualizado.', 'type' => 'success'];
