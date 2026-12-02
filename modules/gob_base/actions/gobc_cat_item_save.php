<?php
/**
 * gobc_cat_item_save · Crea o edita un valor de un catálogo configurable
 * (gob_catalogos): label, color, orden y visibilidad. Las claves de serie se
 * personalizan (override); las claves nuevas de la empresa se crean aquí.
 */

require_once __DIR__ . '/_guard.php';
$__guard = gob_base_action_bootstrap(__FILE__, ['gobc_config.gestionar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';

$pdo   = $GLOBALS['pdo'];
$tipo  = trim((string)($_POST['tipo'] ?? ''));
$clave = strtolower(trim((string)($_POST['clave'] ?? '')));
$label = trim((string)($_POST['label'] ?? ''));
$color = trim((string)($_POST['color'] ?? ''));
$orden = trim((string)($_POST['orden'] ?? ''));
$activo = (int)($_POST['activo'] ?? 1) === 0 ? 0 : 1;

$registry = gob_catalog_registry();
$errors = [];
if (!isset($registry[$tipo])) $errors['tipo'] = 'Catálogo no válido.';
if ($clave === '' || !preg_match('/^[a-z0-9_]{1,60}$/', $clave)) {
    $errors['clave'] = 'Clave obligatoria: minúsculas, números y _ (máx. 60).';
}
$colores = ['', 'emerald', 'teal', 'blue', 'sky', 'indigo', 'violet', 'amber', 'orange', 'red', 'slate'];
if (!in_array($color, $colores, true)) $errors['color'] = 'Color no válido.';
if ($errors) return ['ok' => false, 'msg' => 'Revisa los campos marcados: no se ha guardado nada.', 'type' => 'error', 'errors' => $errors, 'old' => $_POST];

// ¿La clave es de serie? (existe en los defaults del código del módulo)
$esSerie = false;
[$titulo, $slug, $fn] = $registry[$tipo];
$libHermano = __DIR__ . '/../../' . $slug . '/lib.php';
if (is_file($libHermano)) {
    require_once $libHermano;
    if (function_exists($fn)) {
        // defaults SIN overrides: llamar con la tabla "vacía" no es posible aquí;
        // basta consultar si hay override previo y si la clave existe tras quitarlo.
        $esSerie = array_key_exists($clave, gob_catalog_defaults_of($fn));
    }
}
// Clave nueva sin label → obligar label (no hay serie de la que heredar)
if (!$esSerie && $label === '') {
    return ['ok' => false, 'msg' => 'Revisa los campos marcados: no se ha guardado nada.', 'type' => 'error', 'errors' => ['label' => 'Las claves nuevas necesitan un nombre visible.'], 'old' => $_POST];
}

try {
    $st = $pdo->prepare('SELECT id FROM gob_catalogos WHERE tipo = ? AND clave = ? LIMIT 1');
    $st->execute([$tipo, $clave]);
    $id = (int)$st->fetchColumn();
    $ordenVal = ($orden === '' ? null : (int)$orden);
    if ($id) {
        $pdo->prepare('UPDATE gob_catalogos SET label = ?, color = ?, orden = ?, activo = ?, updated_at = ' . gob_sql_now($pdo) . ' WHERE id = ?')
            ->execute([$label, $color, $ordenVal, $activo, $id]);
    } else {
        $pdo->prepare('INSERT INTO gob_catalogos (tipo, clave, label, color, orden, activo) VALUES (?,?,?,?,?,?)')
            ->execute([$tipo, $clave, $label, $color, $ordenVal, $activo]);
    }
    gob_audit('config', 'gob_catalogos', $id, $id ? 'editar' : 'crear', $tipo, null, $clave);
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error al guardar: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Valor «' . ($label !== '' ? $label : $clave) . '» guardado en ' . $titulo . '. Los selects del módulo ya lo usan.', 'type' => 'success'];
