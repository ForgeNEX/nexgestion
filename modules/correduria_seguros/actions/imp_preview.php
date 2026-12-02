<?php
require_once __DIR__ . '/_guard.php';
$guard = correduria_seguros_action_bootstrap(__FILE__, ['correduria_importacion.importar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/**
 * IMPORTACIÓN · sube el CSV, mapea cabeceras, valida cada fila y guarda un lote
 * temporal (storage/import_<token>.json) para confirmar con imp_commit.
 * Llamado por fetch (Accept json) → devuelve array que el router emite como JSON.
 */
require_once __DIR__ . '/../includes/mod_importacion.php';

cs_require('importar');

$entities = cs_import_entities();
$entity   = (string)($_POST['entity'] ?? 'clientes');
if (!isset($entities[$entity])) return ['ok' => false, 'msg' => 'Entidad no válida.', 'type' => 'error'];
$def = $entities[$entity];

if (empty($_FILES['file']) || $_FILES['file']['error'] === UPLOAD_ERR_NO_FILE) {
    return ['ok' => false, 'msg' => 'Selecciona un archivo CSV.', 'type' => 'error'];
}
if ($_FILES['file']['error'] !== UPLOAD_ERR_OK) return ['ok' => false, 'msg' => 'Error al subir el archivo.', 'type' => 'error'];
$ext = strtolower(pathinfo((string)$_FILES['file']['name'], PATHINFO_EXTENSION));
if (!in_array($ext, ['csv', 'txt'], true)) return ['ok' => false, 'msg' => 'Formato no soportado. Sube un archivo CSV.', 'type' => 'error'];

$tmp = $_FILES['file']['tmp_name'];
$fh  = @fopen($tmp, 'r');
if (!$fh) return ['ok' => false, 'msg' => 'No se pudo leer el archivo.', 'type' => 'error'];
$first = (string)fgets($fh);
$first = preg_replace('/^\xEF\xBB\xBF/', '', $first);
$delim = cs_import_delimiter($first);
rewind($fh);

$all = [];
while (($cells = fgetcsv($fh, 0, $delim)) !== false) $all[] = $cells;
fclose($fh);
if (!$all) return ['ok' => false, 'msg' => 'El archivo está vacío.', 'type' => 'error'];

$headerRow = array_shift($all);
if (isset($headerRow[0])) $headerRow[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string)$headerRow[0]);

$map = cs_import_map_columns($def, $headerRow);
if (!$map) return ['ok' => false, 'msg' => 'No se reconoció ninguna columna. Descarga la plantilla y respeta las cabeceras.', 'type' => 'error'];

$colKeys   = array_keys($map);
$colLabels = array_map(fn($k) => $def['columns'][$k]['label'], $colKeys);

$valid = []; $rejected = []; $seen = [];
$line = 1; $cap = 5000; $capped = false;
foreach ($all as $cells) {
    $line++;
    if (count(array_filter($cells, fn($v) => trim((string)$v) !== '')) === 0) continue; // fila vacía
    if (count($valid) + count($rejected) >= $cap) { $capped = true; break; }
    $assoc = [];
    foreach ($map as $key => $idx) $assoc[$key] = $cells[$idx] ?? '';
    $res = cs_import_validate_row($pdo, $entity, $assoc, $seen);
    if ($res['status'] === 'ok') {
        $valid[] = $res['data'];
    } else {
        $rejected[] = ['line' => $line, 'reason' => $res['reason'] ?? 'Fila inválida.',
                       'kind' => $res['status'] === 'duplicate' ? 'duplicate' : 'error', 'data' => $res['data']];
    }
}

$dupCount = count(array_filter($rejected, fn($r) => $r['kind'] === 'duplicate'));
$errCount = count($rejected) - $dupCount;

$token = date('Ymd_His') . '_' . bin2hex(random_bytes(5));
$payload = [
    'entity' => $entity, 'entity_label' => $def['label'], 'file_name' => (string)$_FILES['file']['name'],
    'created_at' => date('Y-m-d H:i:s'), 'col_keys' => $colKeys, 'col_labels' => $colLabels,
    'valid' => $valid, 'rejected' => $rejected,
    'counts' => ['total' => count($valid) + count($rejected), 'valid' => count($valid), 'duplicates' => $dupCount, 'errors' => $errCount],
];
@file_put_contents(cs_import_tmp_path($token), json_encode($payload, JSON_UNESCAPED_UNICODE));

// Muestra: primeras 8 filas válidas alineadas a col_keys
$sample = [];
foreach (array_slice($valid, 0, 8) as $d) {
    $sample[] = array_map(fn($k) => (string)($d[$k] ?? ''), $colKeys);
}

return [
    'ok' => true, 'token' => $token, 'entity' => $entity, 'entity_label' => $def['label'],
    'columns' => $colLabels, 'col_keys' => $colKeys, 'sample' => $sample,
    'counts' => $payload['counts'], 'capped' => $capped,
    'errors' => array_map(fn($r) => ['line' => $r['line'], 'reason' => $r['reason'], 'kind' => $r['kind']], array_slice($rejected, 0, 25)),
    'msg' => count($valid) . ' fila(s) listas para importar.',
];
