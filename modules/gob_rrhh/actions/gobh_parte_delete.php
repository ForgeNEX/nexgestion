<?php
/** NEX Obras · gob_rrhh · Eliminar un parte diario (y su fichaje/coste si estaba validado). */
require_once __DIR__ . '/_guard.php';
$__guard = gob_rrhh_action_bootstrap(__FILE__, ['gobh_partes.eliminar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';
$pdo = $GLOBALS['pdo'];

$id = (int)($_POST['id'] ?? 0);
if ($id <= 0) return ['ok' => false, 'msg' => 'Parte no indicado.', 'type' => 'error'];

try {
    // Costes de los fichajes derivados: reversión vía contrato de base (degrada
    // en silencio si el módulo Obras / gob_costes no está instalado).
    $stF = $pdo->prepare('SELECT id FROM gob_fichajes WHERE parte_id = ?');
    $stF->execute([$id]);
    foreach ($stF->fetchAll(PDO::FETCH_COLUMN) as $fid) {
        gob_coste_delete_origen($pdo, 'fichaje', (int)$fid);
    }
    $pdo->prepare("DELETE FROM gob_fichajes WHERE parte_id = ?")->execute([$id]);
    // Fichero de la firma digital: se borra con el parte para no dejar
    // huérfanos en storage/ (las fotos siguen el mismo criterio en su día).
    if (gob_column_exists($pdo, 'gob_partes', 'firma_file')) {
        $stFirma = $pdo->prepare('SELECT firma_file FROM gob_partes WHERE id = ?');
        $stFirma->execute([$id]);
        $firma = (string)($stFirma->fetchColumn() ?: '');
        if ($firma !== '') {
            $ruta = app_module_upload_dir('gob_rrhh') . '/' . basename($firma);
            if (is_file($ruta)) @unlink($ruta);
        }
    }
    $pdo->prepare("DELETE FROM gob_partes WHERE id = ?")->execute([$id]);
    gob_audit('rrhh', 'gob_partes', $id, 'eliminar');
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Parte eliminado.', 'type' => 'success'];
