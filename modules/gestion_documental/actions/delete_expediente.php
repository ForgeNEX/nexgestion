<?php
require_once __DIR__ . '/_guard.php';
$guard = gestdoc_action_bootstrap(__FILE__, ['gestdoc_panel.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/** @var PDO $pdo */
require_once __DIR__ . '/_common.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    return ['ok' => false, 'error' => 'Método no permitido.'];
}
$id = gd_post_int('id');
if ($id <= 0) {
    // Backward compat with the old field name.
    $id = gd_post_int('expediente_id');
}
if ($id <= 0) return ['ok' => false, 'error' => 'Expediente inválido.'];

try {
    $pdo->beginTransaction();
    $pdo->prepare('DELETE FROM mod_gestdoc_phase_history     WHERE expediente_id = ?')->execute([$id]);
    $pdo->prepare('DELETE FROM mod_gestdoc_visitas           WHERE expediente_id = ?')->execute([$id]);
    $pdo->prepare('DELETE FROM mod_gestdoc_firmas            WHERE expediente_id = ?')->execute([$id]);
    $pdo->prepare('DELETE FROM mod_gestdoc_notas             WHERE expediente_id = ?')->execute([$id]);
    $pdo->prepare('DELETE FROM mod_gestdoc_custom_values     WHERE expediente_id = ?')->execute([$id]);
    $items = $pdo->prepare('SELECT id FROM mod_gestdoc_expediente_items WHERE expediente_id = ?');
    $items->execute([$id]);
    foreach (($items->fetchAll(PDO::FETCH_COLUMN) ?: []) as $iid) {
        $pdo->prepare('DELETE FROM mod_gestdoc_item_media_links WHERE expediente_item_id = ?')->execute([(int)$iid]);
    }
    $pdo->prepare('DELETE FROM mod_gestdoc_expediente_items  WHERE expediente_id = ?')->execute([$id]);
    $pdo->prepare('DELETE FROM mod_gestdoc_expedientes       WHERE id = ?')->execute([$id]);
    $pdo->commit();

    // Si se borró desde la ficha del expediente, re-renderizamos el panel
    // (la ficha ya no existe) y actualizamos la URL del navegador.
    if (($GLOBALS['view'] ?? ($_GET['view'] ?? '')) === 'gestdoc_expediente') {
        $view = 'gestdoc_panel';
        $GLOBALS['view'] = 'gestdoc_panel';
        $_GET['view'] = 'gestdoc_panel';
        unset($_GET['id'], $_GET['tab']);
        if (!headers_sent()) {
            header('HX-Push-Url: router.php?view=gestdoc_panel');
        }
    }
    return ['ok' => true, 'message' => 'Expediente eliminado.'];
} catch (Throwable $e) {
    if ($pdo->inTransaction()) { $pdo->rollBack(); }
    return ['ok' => false, 'error' => 'No se pudo eliminar el expediente.'];
}
