<?php
require_once __DIR__ . '/_guard.php';
$guard = sistema_seguimientos_action_bootstrap(__FILE__, ['gpc_dashboard.ver', 'gpc_config.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/**
 * Recupera en bloque los prospectos archivados cuyo original_id ya no existe
 * en mod_gpc_prospects. Reinserta y re-mapea las asignaciones existentes.
 *
 * @var PDO $pdo
 */
require_once __DIR__ . '/_common.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    return ['ok' => false, 'error' => 'Método no permitido.'];
}

try {
    $rows = $pdo->query("SELECT ar.id AS archive_id, ar.original_id, ar.data_compressed
                         FROM mod_gpc_prospects_archive ar
                         LEFT JOIN mod_gpc_prospects p ON p.id = ar.original_id
                         WHERE p.id IS NULL")->fetchAll(PDO::FETCH_ASSOC) ?: [];
} catch (Throwable $e) {
    return ['ok' => false, 'error' => 'No se pudo leer el archivo: ' . $e->getMessage()];
}

if (!$rows) {
    return ['ok' => true, 'message' => 'No hay prospectos archivados recuperables.'];
}

$cols = ['type','name','company_name','mobile_phone','landline_phone','email','address','province','website',
         'sector_id','subsector_id','latitude','longitude','section','kanban_stage_id','followup_stage_id',
         'status','source','lead_score','next_action_date','notes','lang','default_message','last_contact_method',
         'created_by','created_at','updated_at','last_contact_at'];

$recovered  = 0;
$reassigned = 0;
$failed     = 0;

foreach ($rows as $r) {
    $archiveId  = (int)$r['archive_id'];
    $originalId = (int)$r['original_id'];
    try {
        $json = @gzinflate(base64_decode((string)$r['data_compressed']));
        if ($json === false) { $failed++; continue; }
        $payload = json_decode($json, true);
        $p = is_array($payload['prospect'] ?? null) ? $payload['prospect'] : null;
        if (!$p) { $failed++; continue; }

        $useCols = array_values(array_filter($cols, fn($c) => array_key_exists($c, $p)));
        if (!$useCols) { $failed++; continue; }
        $placeholders = implode(',', array_fill(0, count($useCols), '?'));
        $sql = "INSERT INTO mod_gpc_prospects (" . implode(',', $useCols) . ") VALUES ($placeholders)";
        $vals = array_map(fn($c) => $p[$c], $useCols);
        $pdo->prepare($sql)->execute($vals);
        $newId = (int)$pdo->lastInsertId();

        // Re-mapear asignaciones huérfanas que apuntaban al original_id → newId
        try {
            $aff = $pdo->prepare("UPDATE mod_gpc_assignments SET prospect_id = ? WHERE prospect_id = ?");
            $aff->execute([$newId, $originalId]);
            $reassigned += $aff->rowCount();
        } catch (Throwable $e) {}

        // Re-mapear historial huérfano
        try {
            $pdo->prepare("UPDATE mod_gpc_history SET prospect_id = ? WHERE prospect_id = ?")->execute([$newId, $originalId]);
        } catch (Throwable $e) {}

        // Borrar la fila del archivo
        $pdo->prepare("DELETE FROM mod_gpc_prospects_archive WHERE id = ?")->execute([$archiveId]);

        gpc_log_event($pdo, $newId, 'unarchived', "Restaurado masivamente desde archivo (was #$originalId)", [
            'archive_id'  => $archiveId,
            'original_id' => $originalId,
            'batch'       => 'recover_orphans',
        ]);
        $recovered++;
    } catch (Throwable $e) {
        $failed++;
    }
}

$msg = "Recuperados $recovered prospectos del archivo · $reassigned asignaciones re-mapeadas";
if ($failed) $msg .= " · $failed fallidos";
return ['ok' => true, 'message' => $msg];
