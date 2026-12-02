<?php
/**
 * gobc_cat_export · Exporta a CSV (clave;label;color;orden) el catálogo
 * elegido, fusionando serie + overrides + ocultos (mismas filas que ve el
 * panel). Pensado para que una empresa clone su configuración de catálogo a
 * otra instancia. Contrato de export.php: emite el fichero y `return;`
 * (sin array), el body de la respuesta ya se ha impreso.
 */

require_once __DIR__ . '/_guard.php';
$__guard = gob_base_action_bootstrap(__FILE__, ['gobc_config.gestionar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';
require_once __DIR__ . '/../includes/export.php';

$pdo  = $GLOBALS['pdo'];
$tipo = trim((string)($_POST['tipo'] ?? ''));

$registry = gob_catalog_registry();
if (!isset($registry[$tipo])) {
    return ['ok' => false, 'msg' => 'Catálogo no válido.', 'type' => 'error'];
}
[$titulo, $slug, $fn] = $registry[$tipo];
$libHermano = __DIR__ . '/../../' . $slug . '/lib.php';
if ($slug !== 'gob_base' && is_file($libHermano)) require_once $libHermano;
if (!function_exists($fn)) {
    return ['ok' => false, 'msg' => 'Catálogo no disponible: el módulo no está instalado.', 'type' => 'error'];
}
$defaults = gob_catalog_defaults_of($fn);

$overrides = [];
try {
    $st = $pdo->prepare('SELECT * FROM gob_catalogos WHERE tipo = ? ORDER BY id');
    $st->execute([$tipo]);
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) $overrides[(string)$r['clave']] = $r;
} catch (Throwable $e) {}

$vivo = gob_catalog_fresh($tipo, $defaults);
$rows = [];
foreach ($vivo as $k => $item) {
    $ov = $overrides[$k] ?? null;
    $rows[] = [
        $k,
        (string)($item['label'] ?? $k),
        (string)($item['color'] ?? 'slate'),
        ($ov !== null && $ov['orden'] !== null) ? (int)$ov['orden'] : '',
    ];
}
// Valores ocultos (activo = 0): se exportan también para que la empresa destino
// pueda decidir si los quiere activos o no (import los deja igual de ocultos).
foreach ($overrides as $k => $ov) {
    if ((int)$ov['activo'] === 0) {
        $def = $defaults[$k] ?? null;
        $rows[] = [
            $k,
            (string)($ov['label'] !== '' ? $ov['label'] : ($def['label'] ?? $k)),
            (string)($ov['color'] !== '' ? $ov['color'] : ($def['color'] ?? 'slate')),
            $ov['orden'] !== null ? (int)$ov['orden'] : '',
        ];
    }
}

$slugTipo = preg_replace('/[^a-z0-9_]+/', '_', strtolower($tipo));
gob_export_emit('csv', 'catalogo_' . $slugTipo, ['clave', 'label', 'color', 'orden'], $rows, ['title' => $titulo]);
return;
