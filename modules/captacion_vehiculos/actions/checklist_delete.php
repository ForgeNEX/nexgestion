<?php
/**
 * CAPTACIÓN DE VEHÍCULOS · checklist_delete.
 *
 * Elimina un documento del checklist. Los ítems de sistema no se borran (los
 * usa la validación previa al volcado a Inventario y siguen referenciados en
 * las captaciones antiguas): se ocultan desde checklist_save.
 *
 * Si hay captaciones con ese documento marcado o adjuntado, la primera llamada
 * devuelve el recuento y exige una segunda confirmación (`confirmar=1`). Las
 * filas de cv_documentos NO se borran: se conservan como histórico y dejan de
 * contar en el progreso al desaparecer la definición.
 */
require_once __DIR__ . '/_guard.php';
$guard = capt_action_bootstrap(__FILE__, ['capt_config.gestionar'], ['POST']);
if (!$guard['ok']) return $guard;
require_once __DIR__ . '/../includes/campos.php';

if (!function_exists('cv_cfg_log')) {
    function cv_cfg_log(string $ambito, string $objeto, string $accion, string $detalle = '', $old = null, $new = null): void {
        try {
            $st = $GLOBALS['pdo']->prepare('INSERT INTO cv_config_log
                (ambito, objeto, accion, detalle, usuario_id, usuario, created_at) VALUES (?,?,?,?,?,?,?)');
            $st->execute([$ambito, $objeto, $accion, $detalle, cv_current_user_id(), cv_current_user_name(), cv_now()]);
        } catch (Throwable $e) { error_log('[captacion config_log] ' . $e->getMessage()); }
        cv_audit(null, 'config', $ambito . ' · ' . $objeto, $old, $new, $accion . ($detalle !== '' ? ' — ' . $detalle : ''));
    }
}

if (!cv_es_admin()) {
    return cv_action_respond(['ok' => false, 'type' => 'error',
        'msg' => 'Solo un administrador puede cambiar la configuración del módulo.']);
}

$pdo = $GLOBALS['pdo'];
$id  = (int)($_POST['id'] ?? 0);
$row = $id > 0 ? cv_fetch('cv_doc_items', $id) : null;
if (!$row) return cv_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'Ese documento del checklist ya no existe.']);

if ((int)$row['es_sistema'] === 1) {
    return cv_action_respond(['ok' => false, 'type' => 'error',
        'msg' => 'Los documentos de sistema no se pueden eliminar porque la validación previa al volcado a Inventario los usa por su clave. Puedes ocultarlos y desaparecerán del checklist.']);
}

$st = $pdo->prepare('SELECT COUNT(*) FROM cv_documentos WHERE item_id = ? OR item_clave = ?');
$st->execute([$id, (string)$row['clave']]);
$uso = (int)$st->fetchColumn();

if ($uso > 0 && empty($_POST['confirmar'])) {
    return cv_action_respond([
        'ok'                    => false,
        'type'                  => 'warning',
        'requiere_confirmacion' => true,
        'uso'                   => $uso,
        'msg'                   => 'Hay ' . $uso . ' captación(es) con el documento «' . (string)$row['nombre'] . '» registrado. '
                                 . 'Los adjuntos ya subidos se conservan, pero el documento dejará de pedirse en el checklist.',
    ]);
}

$pdo->prepare('DELETE FROM cv_doc_items WHERE id = ?')->execute([$id]);

cv_cfg_log('checklist', (string)$row['clave'], 'eliminar', 'Registrado en ' . $uso . ' captación(es)', (string)$row['nombre'], null);

return cv_action_respond(['ok' => true,
    'msg' => 'Documento «' . (string)$row['nombre'] . '» eliminado del checklist.']);
