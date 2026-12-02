<?php
require_once __DIR__ . '/_guard.php';
$guard = docuinmo_action_bootstrap(__FILE__, ['docuinmo_admin.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/**
 * DocuInmo · Alta/edición de un ítem de plantilla de checklist
 * (por tipo de operación y fase).
 *
 * @var PDO $pdo
 */
require_once __DIR__ . '/_common.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    return ['ok' => false, 'error' => 'Método no permitido.'];
}
$id          = di_post_int('id');
$operacion   = strtoupper(di_post_str('operacion_tipo'));
$phase       = strtoupper(di_post_str('phase', 'DOCUMENTACION'));
$itemKey     = di_post_str('item_key');
$itemLabel   = di_post_str('item_label');
$orden       = max(1, di_post_int('orden', 100));
$obligatorio = di_post_bool('obligatorio');

if (!di_allowed_operacion($operacion) || $itemLabel === '' || $phase === '') {
    return ['ok' => false, 'error' => 'Datos de plantilla inválidos.'];
}

// Clave: si no la mandan, se deriva de la etiqueta.
if ($itemKey === '') {
    $itemKey = preg_replace('/[^a-z0-9_]+/', '_', strtolower(di_strip_accents($itemLabel)));
    $itemKey = trim((string)$itemKey, '_');
    if ($itemKey === '') $itemKey = 'item_' . time();
}

try {
    if ($id > 0) {
        $pdo->prepare('UPDATE mod_docuinmo_templates SET operacion_tipo=?, phase=?, item_label=?, orden=?, obligatorio=? WHERE id=?')
            ->execute([$operacion, $phase, $itemLabel, $orden, $obligatorio, $id]);
        return ['ok' => true, 'message' => 'Ítem de plantilla actualizado.'];
    }
    // Alta: si la clave ya existe para (operación, fase), sufijo numérico.
    $base = $itemKey; $i = 2;
    $stChk = $pdo->prepare('SELECT COUNT(*) FROM mod_docuinmo_templates WHERE operacion_tipo = ? AND phase = ? AND item_key = ?');
    while (true) {
        $stChk->execute([$operacion, $phase, $itemKey]);
        if ((int)$stChk->fetchColumn() === 0) break;
        $itemKey = $base . '_' . $i++;
        if ($i > 50) break;
    }
    $pdo->prepare('INSERT INTO mod_docuinmo_templates (operacion_tipo, phase, item_key, item_label, orden, obligatorio) VALUES (?,?,?,?,?,?)')
        ->execute([$operacion, $phase, $itemKey, $itemLabel, $orden, $obligatorio]);
    return ['ok' => true, 'message' => 'Ítem añadido a la plantilla.'];
} catch (Throwable $e) {
    return ['ok' => false, 'error' => 'No se pudo guardar la plantilla.'];
}
