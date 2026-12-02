<?php
/**
 * gobc_cat_import · Importa un CSV masivo (clave;label;color;orden, mismo
 * formato que gobc_cat_export) para el catálogo elegido: valida la cabecera
 * y hace upsert de overrides en gob_catalogos (crea si la clave no existía,
 * actualiza label/color/orden si ya existía). Pensado para que una empresa
 * nueva cargue de golpe su configuración de catálogo. Las filas importadas
 * quedan siempre ACTIVAS (activo = 1); para ocultar un valor usa "Ocultar"
 * en la tabla tras importar.
 */

require_once __DIR__ . '/_guard.php';
$__guard = gob_base_action_bootstrap(__FILE__, ['gobc_config.gestionar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';

$pdo  = $GLOBALS['pdo'];
$tipo = trim((string)($_POST['tipo'] ?? ''));

$registry = gob_catalog_registry();
if (!isset($registry[$tipo])) {
    return ['ok' => false, 'msg' => 'Catálogo no válido.', 'type' => 'error'];
}
[$titulo, , ] = $registry[$tipo];

if (!isset($_FILES['csv_file']) || $_FILES['csv_file']['error'] !== UPLOAD_ERR_OK) {
    return ['ok' => false, 'msg' => 'Sube un fichero CSV.', 'type' => 'error'];
}

$fh = fopen($_FILES['csv_file']['tmp_name'], 'r');
if (!$fh) {
    return ['ok' => false, 'msg' => 'No se pudo leer el fichero.', 'type' => 'error'];
}

// BOM UTF-8 opcional (el CSV que genera gobc_cat_export lo lleva).
$bom = fread($fh, 3);
if ($bom !== "\xEF\xBB\xBF") rewind($fh);

$header = fgetcsv($fh, 0, ';');
if ($header === false || $header === null) {
    fclose($fh);
    return ['ok' => false, 'msg' => 'El CSV está vacío.', 'type' => 'error'];
}
$header = array_map(fn($h) => strtolower(trim((string)$h)), $header);
$idx = array_flip($header);
if (!isset($idx['clave'], $idx['label'])) {
    fclose($fh);
    return ['ok' => false, 'msg' => 'Cabecera no válida: se espera «clave;label;color;orden».', 'type' => 'error'];
}

$colores = ['', 'emerald', 'teal', 'blue', 'sky', 'indigo', 'violet', 'amber', 'orange', 'red', 'slate'];
$creadas = 0; $actualizadas = 0; $ignoradas = 0;

$sel = $pdo->prepare('SELECT id FROM gob_catalogos WHERE tipo = ? AND clave = ? LIMIT 1');
$ins = $pdo->prepare('INSERT INTO gob_catalogos (tipo, clave, label, color, orden, activo) VALUES (?,?,?,?,?,1)');
$upd = $pdo->prepare('UPDATE gob_catalogos SET label = ?, color = ?, orden = ?, activo = 1, updated_at = ' . gob_sql_now($pdo) . ' WHERE id = ?');

try {
    $pdo->beginTransaction();
    while (($row = fgetcsv($fh, 0, ';')) !== false) {
        if (count($row) === 1 && trim((string)$row[0]) === '') continue; // línea en blanco final
        $clave = strtolower(trim((string)($row[$idx['clave']] ?? '')));
        $label = trim((string)($row[$idx['label']] ?? ''));
        $color = isset($idx['color']) ? trim((string)($row[$idx['color']] ?? '')) : '';
        $ordenRaw = isset($idx['orden']) ? trim((string)($row[$idx['orden']] ?? '')) : '';

        if ($clave === '' || !preg_match('/^[a-z0-9_]{1,60}$/', $clave) || !in_array($color, $colores, true)) {
            $ignoradas++;
            continue;
        }
        $orden = $ordenRaw === '' ? null : (int)$ordenRaw;

        $sel->execute([$tipo, $clave]);
        $id = (int)$sel->fetchColumn();
        if ($id) {
            $upd->execute([$label, $color, $orden, $id]);
            $actualizadas++;
        } else {
            $ins->execute([$tipo, $clave, $label, $color, $orden]);
            $creadas++;
        }
    }
    $pdo->commit();
    gob_audit('config', 'gob_catalogos', 0, 'importar', $tipo, null,
        "creadas={$creadas};actualizadas={$actualizadas};ignoradas={$ignoradas}");
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    fclose($fh);
    return ['ok' => false, 'msg' => 'Error al importar: ' . $e->getMessage(), 'type' => 'error'];
}
fclose($fh);

return [
    'ok' => true,
    'msg' => 'Importado en ' . $titulo . ': ' . $creadas . ' creadas, ' . $actualizadas . ' actualizadas, ' . $ignoradas . ' ignoradas.',
    'type' => 'success',
];
