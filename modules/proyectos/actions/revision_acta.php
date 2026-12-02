<?php
/**
 * PROYECTOS · actions/revision_acta.php — Registra el acta de una revisión:
 * acta + decisiones (una por línea del textarea → JSON), estado 'realizada',
 * realizada_at y autor en PHP. Programa la siguiente revisión según la
 * cadencia del proyecto (fecha calculada en PHP) y actualiza
 * proxima_revision. Audita el registro.
 */
require_once __DIR__ . '/_guard.php';
$__boot = proyectos_action_bootstrap(__FILE__, ['proyectos_detalle.editar']);
if (!$__boot['ok']) {
    return ['ok' => false, 'type' => 'error', 'msg' => (string)($__boot['error'] ?? 'Acceso denegado.')];
}
require_once __DIR__ . '/../includes/helpers.php';
$pdo = $GLOBALS['pdo'];

$id   = (int)($_POST['id'] ?? 0);
$acta = trim((string)($_POST['acta'] ?? ''));
$decisionesRaw = (string)($_POST['decisiones'] ?? '');

$r = $id > 0 ? pj_fetch('pj_revisiones', $id) : null;
if (!$r) {
    return ['ok' => false, 'type' => 'error', 'msg' => 'Revisión no encontrada.'];
}
if ((string)$r['estado'] === 'realizada') {
    return ['ok' => false, 'type' => 'error', 'msg' => 'Esta revisión ya tiene acta registrada.'];
}
if ($acta === '') {
    return ['errors' => ['acta_' . $id => 'El acta no puede estar vacía.'], 'old' => $_POST];
}

$pid = (int)$r['proyecto_id'];
$p   = pj_fetch('pj_proyectos', $pid);

// Decisiones: una por línea, descartando vacías → JSON array de strings
$decisiones = array_values(array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', $decisionesRaw) ?: []), fn($l) => $l !== ''));

$now = date('Y-m-d H:i:s'); // PHP, portabilidad

try {
    $pdo->prepare("UPDATE pj_revisiones SET acta = ?, decisiones = ?, estado = 'realizada', realizada_at = ?, autor_user_id = ?, autor_nombre = ? WHERE id = ?")
        ->execute([
            $acta,
            json_encode($decisiones, JSON_UNESCAPED_UNICODE),
            $now,
            pj_current_user_id(),
            pj_current_user_name(),
            $id,
        ]);
    pj_audit($pid, 'pj_revisiones', $id, 'acta', 'estado', 'programada', 'realizada');

    // Siguiente revisión según cadencia (fecha en PHP)
    $siguiente = null;
    if ($p) {
        $cadencia = (string)($p['cadencia_revision'] ?? 'quincenal');
        $dias = (int)(pj_cadencias()[$cadencia]['dias'] ?? 14);
        $base = preg_match('/^\d{4}-\d{2}-\d{2}/', (string)$r['fecha']) ? substr((string)$r['fecha'], 0, 10) : date('Y-m-d');
        if ($base < date('Y-m-d')) { $base = date('Y-m-d'); } // no programar en el pasado
        $siguiente = (new DateTime($base))->modify('+' . $dias . ' days')->format('Y-m-d');

        $pdo->prepare("INSERT INTO pj_revisiones (proyecto_id, fecha, responsable_user_id, estado) VALUES (?,?,?,'programada')")
            ->execute([$pid, $siguiente, $r['responsable_user_id'] ?: ($p['decisor_user_id'] ?? null)]);
        $nextId = (int)$pdo->lastInsertId();
        pj_audit($pid, 'pj_revisiones', $nextId, 'crear', 'fecha', null, $siguiente);

        // proxima_revision = la programada pendiente más próxima
        $st = $pdo->prepare("SELECT MIN(fecha) FROM pj_revisiones WHERE proyecto_id = ? AND estado = 'programada' AND fecha >= ?");
        $st->execute([$pid, date('Y-m-d')]);
        $proxima = $st->fetchColumn() ?: $siguiente;
        $pdo->prepare('UPDATE pj_proyectos SET proxima_revision = ?, updated_at = ? WHERE id = ?')
            ->execute([$proxima, $now, $pid]);
    }
} catch (Throwable $e) {
    return ['ok' => false, 'type' => 'error', 'msg' => 'Error al registrar el acta: ' . $e->getMessage()];
}

$msg = 'Acta registrada (' . count($decisiones) . ' decisión(es)).';
if ($siguiente !== null) {
    $msg .= ' Siguiente revisión programada para el ' . pj_date_es($siguiente) . '.';
}
return ['ok' => true, 'type' => 'success', 'msg' => $msg];
