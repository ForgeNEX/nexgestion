<?php
/**
 * Restaura prospectos huérfanos: por cada asignación cuyo prospect_id no
 * existe en mod_gpc_prospects, crea un registro placeholder para que el
 * prospecto vuelva a aparecer en "Mis Prospectos".
 * El usuario puede editar después cada ficha para completar los datos.
 *
 * @var PDO $pdo
 */
require_once __DIR__ . '/_common.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    return ['ok' => false, 'error' => 'Método no permitido.'];
}

try {
    $orphans = $pdo->query("
        SELECT a.prospect_id, MIN(a.user_id) AS user_id, MIN(a.assigned_at) AS assigned_at
        FROM mod_gpc_assignments a
        LEFT JOIN mod_gpc_prospects p ON p.id = a.prospect_id
        WHERE p.id IS NULL
        GROUP BY a.prospect_id
        ORDER BY a.prospect_id
    ")->fetchAll(PDO::FETCH_ASSOC) ?: [];
} catch (Throwable $e) {
    return ['ok' => false, 'error' => 'Error al leer asignaciones: ' . $e->getMessage()];
}

if (!$orphans) {
    return ['ok' => true, 'message' => 'No hay asignaciones huérfanas que restaurar.'];
}

$restored = 0;
$skipped  = 0;
$failed   = 0;
$now      = date('Y-m-d H:i:s');

foreach ($orphans as $o) {
    $pid = (int)$o['prospect_id'];
    $uid = $o['user_id'] ? (int)$o['user_id'] : null;
    try {
        // Verify it still doesn't exist (race-safe)
        $chk = $pdo->prepare("SELECT id FROM mod_gpc_prospects WHERE id = ?");
        $chk->execute([$pid]);
        if ($chk->fetchColumn()) { $skipped++; continue; }

        $pdo->prepare("
            INSERT INTO mod_gpc_prospects (id, name, section, created_by, created_at, updated_at, last_contact_at)
            VALUES (?, ?, 'PROSPECTS', ?, ?, ?, ?)
        ")->execute([$pid, 'Prospecto #' . $pid, $uid, $now, $now, $now]);

        gpc_log_event($pdo, $pid, 'restored_stub', 'Restaurado automáticamente desde asignación huérfana', [
            'source'  => 'restore_from_assignments',
            'user_id' => $uid,
        ]);
        $restored++;
    } catch (Throwable $e) {
        $failed++;
    }
}

$msg = "Restaurados $restored prospectos en Mis Prospectos.";
if ($restored > 0) $msg .= " Ábrelos para completar nombre, teléfono y demás datos.";
if ($skipped) $msg .= " ($skipped ya existían)";
if ($failed)  $msg .= " ($failed fallidos)";
return ['ok' => true, 'message' => $msg];
