<?php
/**
 * CAPTACIÓN DE VEHÍCULOS · opcion_delete.
 *
 * Elimina una opción de un desplegable. Las opciones de sistema no se borran
 * (el motor las usa por su clave): se ocultan desde opcion_save.
 *
 * Antes de borrar se cuenta cuántos registros usan la opción (campos de sistema
 * asociados a esa lista + tablas propias con listas fijas) y, si hay alguno, se
 * exige una segunda confirmación explícita (`confirmar=1`).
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

if (!function_exists('cv_opcion_uso')) {
    /**
     * Cuántos registros usan una clave de opción. Recorre los campos de sistema
     * cuya `lista` coincide (su clave ES la columna real de cv_captaciones) y
     * las tablas del módulo con listas fijas. Toda columna se valida contra la
     * whitelist antes de interpolarse.
     */
    function cv_opcion_uso(string $lista, string $clave): int {
        $pdo = $GLOBALS['pdo'] ?? null;
        if (!$pdo instanceof PDO) return 0;
        $total = 0;
        foreach (cv_campos_sistema() as $col => $def) {
            if ((string)($def['lista'] ?? '') !== $lista) continue;
            if (!preg_match('/^[a-z0-9_]+$/', $col)) continue;
            try {
                $st = $pdo->prepare('SELECT COUNT(*) FROM cv_captaciones WHERE deleted_at IS NULL AND ' . $col . ' = ?');
                $st->execute([$clave]);
                $total += (int)$st->fetchColumn();
            } catch (Throwable $e) {}
        }
        $otras = [
            'contacto_tipo'      => ['cv_contactos', 'tipo'],
            'contacto_resultado' => ['cv_contactos', 'resultado'],
            'foto_categoria'     => ['cv_fotos', 'categoria'],
        ];
        if (isset($otras[$lista])) {
            [$tabla, $col] = $otras[$lista];
            try {
                $st = $pdo->prepare('SELECT COUNT(*) FROM ' . $tabla . ' WHERE ' . $col . ' = ?');
                $st->execute([$clave]);
                $total += (int)$st->fetchColumn();
            } catch (Throwable $e) {}
        }
        return $total;
    }
}

if (!cv_es_admin()) {
    return cv_action_respond(['ok' => false, 'type' => 'error',
        'msg' => 'Solo un administrador puede cambiar la configuración del módulo.']);
}

$pdo = $GLOBALS['pdo'];
$id  = (int)($_POST['id'] ?? 0);
$row = $id > 0 ? cv_fetch('cv_opciones', $id) : null;
if (!$row) return cv_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'Esa opción ya no existe.']);

$lista = (string)$row['lista'];
$clave = (string)$row['clave'];

if ((int)$row['es_sistema'] === 1) {
    return cv_action_respond(['ok' => false, 'type' => 'error',
        'msg' => 'Esta opción es de sistema: el motor la usa por su clave interna y no se puede eliminar. Puedes renombrarla, recolorearla, reordenarla u ocultarla.']);
}

$uso = cv_opcion_uso($lista, $clave);

if ($uso > 0 && empty($_POST['confirmar'])) {
    return cv_action_respond([
        'ok'                    => false,
        'type'                  => 'warning',
        'requiere_confirmacion' => true,
        'uso'                   => $uso,
        'msg'                   => 'Hay ' . $uso . ' registro(s) con la opción «' . (string)$row['etiqueta'] . '». '
                                 . 'Si la borras, esos registros conservarán la clave pero dejará de tener nombre y color.',
    ]);
}

$pdo->prepare('DELETE FROM cv_opciones WHERE id = ?')->execute([$id]);

cv_cfg_log('opcion', $lista . '.' . $clave, 'eliminar', 'Usada por ' . $uso . ' registro(s)', (string)$row['etiqueta'], null);

return cv_action_respond(['ok' => true,
    'msg' => 'Opción «' . (string)$row['etiqueta'] . '» eliminada de la lista ' . $lista . '.']);
