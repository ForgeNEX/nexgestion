<?php
require_once __DIR__ . '/_guard.php';
$guard = sistema_seguimientos_action_bootstrap(__FILE__, ['gpc_prospects.editar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/** Restaura un prospecto archivado. @var PDO $pdo */
require_once __DIR__ . '/_common.php';
$id = (int)gpc_post('id', 0);
if ($id <= 0) return ['ok' => false, 'error' => 'ID requerido.'];
try {
    $st = $pdo->prepare("SELECT original_id, data_compressed FROM mod_gpc_prospects_archive WHERE id = ? LIMIT 1");
    $st->execute([$id]);
    $row = $st->fetch(PDO::FETCH_ASSOC);
    if (!$row) return ['ok' => false, 'error' => 'Archivo no encontrado.'];

    $json = gzinflate(base64_decode((string)$row['data_compressed']));
    if ($json === false) return ['ok' => false, 'error' => 'No se pudo descomprimir.'];
    $payload = json_decode($json, true);
    if (!is_array($payload['prospect'] ?? null)) return ['ok' => false, 'error' => 'Payload inválido.'];

    $p = $payload['prospect'];
    $cols = ['type','name','company_name','mobile_phone','landline_phone','email','address','province','website',
             'sector_id','subsector_id','latitude','longitude','section','kanban_stage_id','followup_stage_id',
             'status','source','lead_score','next_action_date','notes','lang','created_by','created_at','updated_at','last_contact_at'];
    $cols = array_values(array_filter($cols, fn($c) => array_key_exists($c, $p)));
    $placeholders = implode(',', array_fill(0, count($cols), '?'));
    $sql = "INSERT INTO mod_gpc_prospects (" . implode(',', $cols) . ") VALUES ($placeholders)";
    $vals = array_map(fn($c) => $p[$c], $cols);
    $pdo->prepare($sql)->execute($vals);
    $newId = (int)$pdo->lastInsertId();

    // Borrar de archivo
    $pdo->prepare("DELETE FROM mod_gpc_prospects_archive WHERE id = ?")->execute([$id]);
    gpc_log_event($pdo, $newId, 'unarchived', "Restaurado desde archivo (was #{$row['original_id']})", ['archive_id' => $id, 'original_id' => (int)$row['original_id']]);
    return ['ok' => true, 'message' => 'Prospecto restaurado · nuevo id #' . $newId];
} catch (Throwable $e) { return ['ok' => false, 'error' => 'Error: ' . $e->getMessage()]; }
