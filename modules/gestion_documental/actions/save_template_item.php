<?php
require_once __DIR__ . '/_guard.php';
$guard = gestdoc_action_bootstrap(__FILE__, ['gestdoc_admin.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/**
 * Gestión Documental · Alta/edición de un ítem de plantilla de checklist
 * (por tipo de operación y fase).
 *
 * @var PDO $pdo
 */
require_once __DIR__ . '/_common.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    return ['ok' => false, 'error' => 'Método no permitido.'];
}
$id          = gd_post_int('id');
$operacion   = strtoupper(gd_post_str('operacion_tipo'));
$phase       = strtoupper(gd_post_str('phase', 'APERTURA'));
$itemKey     = gd_post_str('item_key');
$itemLabel   = gd_post_str('item_label');
$orden       = max(1, gd_post_int('orden', 100));
$obligatorio = gd_post_bool('obligatorio');

if (!gd_allowed_operacion($operacion) || $itemLabel === '' || $phase === '') {
    return ['ok' => false, 'error' => 'Datos de plantilla inválidos.'];
}

// Clave: si no la mandan, se deriva de la etiqueta.
if ($itemKey === '') {
    $itemKey = preg_replace('/[^a-z0-9_]+/', '_', strtolower(gd_strip_accents($itemLabel)));
    $itemKey = trim((string)$itemKey, '_');
    if ($itemKey === '') $itemKey = 'item_' . time();
}

try {
    if ($id > 0) {
        $pdo->prepare('UPDATE mod_gestdoc_templates SET operacion_tipo=?, phase=?, item_label=?, orden=?, obligatorio=? WHERE id=?')
            ->execute([$operacion, $phase, $itemLabel, $orden, $obligatorio, $id]);
        return ['ok' => true, 'message' => 'Ítem de plantilla actualizado.'];
    }
    // Alta: si la clave ya existe para (operación, fase), sufijo numérico.
    $base = $itemKey; $i = 2;
    $stChk = $pdo->prepare('SELECT COUNT(*) FROM mod_gestdoc_templates WHERE operacion_tipo = ? AND phase = ? AND item_key = ?');
    while (true) {
        $stChk->execute([$operacion, $phase, $itemKey]);
        if ((int)$stChk->fetchColumn() === 0) break;
        $itemKey = $base . '_' . $i++;
        if ($i > 50) break;
    }
    $pdo->prepare('INSERT INTO mod_gestdoc_templates (operacion_tipo, phase, item_key, item_label, orden, obligatorio) VALUES (?,?,?,?,?,?)')
        ->execute([$operacion, $phase, $itemKey, $itemLabel, $orden, $obligatorio]);
    return ['ok' => true, 'message' => 'Ítem añadido a la plantilla.'];
} catch (Throwable $e) {
    return ['ok' => false, 'error' => 'No se pudo guardar la plantilla.'];
}
