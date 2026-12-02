<?php
require_once __DIR__ . '/_guard.php';
$guard = sistema_seguimientos_action_bootstrap(__FILE__, ['gpc_prospects.importar'], ['GET', 'POST']);
if (!$guard['ok']) {
    return $guard;
}
/**
 * Retoma una importación pendiente: lee el lote de la BD por token,
 * reconstruye las variables necesarias y muestra la pantalla de revisión.
 *
 * @var PDO $pdo
 */
require_once __DIR__ . '/_common.php';

$token = preg_replace('/[^a-f0-9]/', '', (string)($_GET['token'] ?? $_POST['token'] ?? ''));
if (!$token || strlen($token) < 16) {
    return ['ok' => false, 'error' => 'Token no válido.'];
}

$batch = null;
try {
    $st = $pdo->prepare("SELECT rows_json, sources_json, row_count FROM mod_gpc_import_batches WHERE token = ? LIMIT 1");
    $st->execute([$token]);
    $batch = $st->fetch(PDO::FETCH_ASSOC) ?: null;
} catch (Throwable $e) {}

if (!$batch) {
    // Fallback a fichero temporal
    $batchPath = sys_get_temp_dir() . '/gpc_import_' . $token . '.json';
    if (is_readable($batchPath)) {
        $fileBatch = json_decode((string)file_get_contents($batchPath), true);
        if (is_array($fileBatch['rows'] ?? null)) {
            $batch = [
                'rows_json'    => json_encode($fileBatch['rows'], JSON_UNESCAPED_UNICODE),
                'sources_json' => '[]',
                'row_count'    => count($fileBatch['rows']),
            ];
        }
    }
}

if (!$batch) {
    return ['ok' => false, 'error' => 'No se encontró el lote de importación. Es posible que ya haya sido importado o descartado.'];
}

$rows    = json_decode((string)$batch['rows_json'], true) ?: [];
$sourcesParsed        = json_decode((string)($batch['sources_json'] ?? '[]'), true) ?: [];
$sources              = isset($sourcesParsed['sources']) ? $sourcesParsed['sources'] : $sourcesParsed;
$batchUnmappedHeaders = $sourcesParsed['unmapped_headers'] ?? [];

if (!$rows) {
    try { $pdo->prepare("DELETE FROM mod_gpc_import_batches WHERE token=?")->execute([$token]); } catch(Throwable $e) {}
    return ['ok' => false, 'error' => 'El lote de importación está vacío.'];
}

$sectors      = gpc_sectors($pdo, true);
$subsBySector = [];
foreach ($sectors as $sec) {
    $subsBySector[(int)$sec['id']] = array_map(
        static fn($s) => ['id' => (int)$s['id'], 'name' => (string)$s['name']],
        $sec['subsectors'] ?? []
    );
}

$rowsRead     = count($rows);
$dupCount     = 0;
$invalidCount = 0;
foreach ($rows as $r) {
    if (!empty($r['dup_base_id']) || !empty($r['dup_in_batch'])) $dupCount++;
    if (!empty($r['invalid_email'])) $invalidCount++;
}

$reviewLeftovers      = true;
$reviewHeaderTitle    = 'Importar · Filas pendientes';
$reviewHeaderSubtitle = "$rowsRead filas pendientes de importar.";
$reviewFlash          = ['ok' => true, 'message' => 'Revisa, ajusta el sector si lo necesitas y pulsa Importar.'];

require __DIR__ . '/../views/_prospect_import_review.php';
exit;
