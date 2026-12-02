<?php
/**
 * CAPTACIÓN DE VEHÍCULOS · opcion_save.
 *
 * Crea o edita una opción de un desplegable (cv_opciones): etiqueta, color
 * (token de cv_color_classes), icono Lucide, marca de valor por defecto y
 * visibilidad.
 *
 * Las opciones con es_sistema = 1 NO pueden cambiar de clave (el motor las usa
 * por nombre: estados, prioridades, tipos de captación, categorías de foto…),
 * pero sí se renombran, recolorean y reordenan.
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

$pdo      = $GLOBALS['pdo'];
$id       = (int)($_POST['id'] ?? 0);
$lista    = trim((string)($_POST['lista'] ?? ''));
$etiqueta = trim((string)($_POST['etiqueta'] ?? ''));
$color    = trim((string)($_POST['color'] ?? 'slate'));
$icono    = trim((string)($_POST['icono'] ?? ''));
$oculto   = (int)!empty($_POST['oculto']);
$defecto  = (int)!empty($_POST['es_defecto']);
$orden    = isset($_POST['orden']) && $_POST['orden'] !== '' ? (int)$_POST['orden'] : null;

if ($etiqueta === '') {
    return cv_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'El texto visible de la opción no puede estar vacío.']);
}
// El token de color tiene que existir en la paleta del módulo.
$tokens = ['emerald','teal','blue','sky','indigo','violet','purple','fuchsia','lime','amber',
           'orange','yellow','red','rose','slate','cyan','pink','zinc'];
if (!in_array($color, $tokens, true)) $color = 'slate';
if ($icono !== '' && !preg_match('/^[a-z0-9-]{2,40}$/', $icono)) {
    return cv_action_respond(['ok' => false, 'type' => 'error',
        'msg' => 'El icono tiene que ser un nombre de Lucide en minúsculas (por ejemplo: phone, car, check-circle-2).']);
}

// ── Edición ────────────────────────────────────────────────────────────────
if ($id > 0) {
    $row = cv_fetch('cv_opciones', $id);
    if (!$row) return cv_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'Esa opción ya no existe.']);
    $lista = (string)$row['lista'];
    $clave = (string)$row['clave'];

    $claveNueva = strtolower(trim((string)($_POST['clave'] ?? $clave)));
    if ($claveNueva !== $clave) {
        if ((int)$row['es_sistema'] === 1) {
            return cv_action_respond(['ok' => false, 'type' => 'error',
                'msg' => 'Esta opción es de sistema: el motor la usa por su clave interna, así que la clave no se puede cambiar. Sí puedes cambiar su texto, su color y su orden.']);
        }
        if (!preg_match('/^[a-z0-9_]{1,60}$/', $claveNueva)) {
            return cv_action_respond(['ok' => false, 'type' => 'error',
                'msg' => 'La clave interna de la opción solo admite letras minúsculas, números y guiones bajos.']);
        }
        $st = $pdo->prepare('SELECT COUNT(*) FROM cv_opciones WHERE lista = ? AND clave = ? AND id <> ?');
        $st->execute([$lista, $claveNueva, $id]);
        if ((int)$st->fetchColumn()) {
            return cv_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'Ya hay otra opción con esa clave en la lista.']);
        }
    }

    if ($defecto === 1) {
        $pdo->prepare('UPDATE cv_opciones SET es_defecto = 0 WHERE lista = ?')->execute([$lista]);
    }
    $pdo->prepare('UPDATE cv_opciones SET clave = ?, etiqueta = ?, color = ?, icono = ?, orden = ?, es_defecto = ?, oculto = ? WHERE id = ?')
        ->execute([
            $claveNueva, $etiqueta, $color, $icono !== '' ? $icono : null,
            $orden !== null ? $orden : (int)$row['orden'], $defecto, $oculto, $id,
        ]);

    $accion = ($oculto === 1 && (int)$row['oculto'] === 0) ? 'ocultar'
            : (($oculto === 0 && (int)$row['oculto'] === 1) ? 'mostrar' : 'editar');
    cv_cfg_log('opcion', $lista . '.' . $claveNueva, $accion,
        'Color ' . $color . ($defecto ? ' · valor por defecto' : ''), (string)$row['etiqueta'], $etiqueta);

    return cv_action_respond(['ok' => true, 'id' => $id, 'lista' => $lista, 'clave' => $claveNueva,
        'msg' => 'Opción «' . $etiqueta . '» guardada.']);
}

// ── Alta ───────────────────────────────────────────────────────────────────
if ($lista === '') {
    return cv_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'Elige la lista a la que pertenece la opción nueva.']);
}
$clave = strtolower(trim((string)($_POST['clave'] ?? '')));
if ($clave === '') {
    $clave = preg_replace('/[^a-z0-9]+/', '_', cv_sin_acentos($etiqueta));
    $clave = substr(trim((string)$clave, '_'), 0, 60);
}
if (!preg_match('/^[a-z0-9_]{1,60}$/', $clave)) {
    return cv_action_respond(['ok' => false, 'type' => 'error',
        'msg' => 'La clave interna de la opción solo admite letras minúsculas, números y guiones bajos.']);
}
$st = $pdo->prepare('SELECT COUNT(*) FROM cv_opciones WHERE lista = ? AND clave = ?');
$st->execute([$lista, $clave]);
if ((int)$st->fetchColumn()) {
    return cv_action_respond(['ok' => false, 'type' => 'error',
        'msg' => 'Ya existe una opción con la clave «' . $clave . '» en esa lista.']);
}

if ($orden === null) {
    $st = $pdo->prepare('SELECT MAX(orden) FROM cv_opciones WHERE lista = ?');
    $st->execute([$lista]);
    $orden = ((int)($st->fetchColumn() ?: 0)) + 10;
}
if ($defecto === 1) {
    $pdo->prepare('UPDATE cv_opciones SET es_defecto = 0 WHERE lista = ?')->execute([$lista]);
}

$pdo->prepare('INSERT INTO cv_opciones (lista, clave, etiqueta, color, icono, orden, es_defecto, oculto, es_sistema, created_at)
               VALUES (?,?,?,?,?,?,?,?,0,?)')
    ->execute([$lista, $clave, $etiqueta, $color, $icono !== '' ? $icono : null, $orden, $defecto, $oculto, cv_now()]);

cv_cfg_log('opcion', $lista . '.' . $clave, 'crear', 'Color ' . $color, null, $etiqueta);

return cv_action_respond(['ok' => true, 'id' => (int)$pdo->lastInsertId(), 'lista' => $lista, 'clave' => $clave,
    'msg' => 'Opción «' . $etiqueta . '» añadida a la lista ' . $lista . '.']);
