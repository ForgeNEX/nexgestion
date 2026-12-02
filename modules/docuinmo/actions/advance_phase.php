<?php
require_once __DIR__ . '/_guard.php';
$guard = docuinmo_action_bootstrap(__FILE__, ['docuinmo_expediente.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/**
 * DocuInmo · Cambio de fase de un expediente.
 *
 * Reglas:
 *  - La fase destino debe pertenecer al flujo del tipo de operación del
 *    expediente o ser una fase genérica del kanban (operacion_tipo='ALL').
 *  - Avanzar (destino posterior a la fase actual dentro del flujo) exige que
 *    TODOS los ítems obligatorios del checklist de la fase actual y de las
 *    fases intermedias que se saltan estén en estado «validado».
 *  - Retroceder dentro del flujo es libre (corrección de errores).
 *  - Mover a/desde una fase genérica exige completar la fase actual.
 *  - Llegar a una fase final (is_final=1) marca el expediente COMPLETADO;
 *    salir de ella lo reactiva.
 *
 * @var PDO $pdo
 */
require_once __DIR__ . '/_common.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    return ['ok' => false, 'error' => 'Método no permitido.'];
}
$id        = di_post_int('id');
$nextPhase = strtoupper(di_post_str('current_phase'));
$notas     = di_post_str('notas');
$decision  = di_post_str('decision');

if ($id <= 0 || $nextPhase === '') {
    return ['ok' => false, 'error' => 'Datos inválidos.'];
}

$stExp = $pdo->prepare('SELECT current_phase, operacion_tipo, estado FROM mod_docuinmo_expedientes WHERE id = ?');
$stExp->execute([$id]);
$exp = $stExp->fetch(PDO::FETCH_ASSOC);
if (!$exp) return ['ok' => false, 'error' => 'Expediente no encontrado.'];

$currentPhase = strtoupper((string)$exp['current_phase']);
if ($currentPhase === $nextPhase) {
    return ['ok' => true, 'message' => 'El expediente ya está en esa fase.'];
}

// ── Flujo del tipo de operación + fases genéricas ──────────────────────────
$stFlow = $pdo->prepare('SELECT slug, label, orden, is_final FROM mod_docuinmo_phases WHERE operacion_tipo = ? ORDER BY orden ASC, id ASC');
$stFlow->execute([(string)$exp['operacion_tipo']]);
$flow = $stFlow->fetchAll(PDO::FETCH_ASSOC) ?: [];

$stGen = $pdo->prepare("SELECT slug, label, is_final FROM mod_docuinmo_phases WHERE operacion_tipo = 'ALL'");
$stGen->execute();
$generic = [];
foreach (($stGen->fetchAll(PDO::FETCH_ASSOC) ?: []) as $g) { $generic[(string)$g['slug']] = $g; }

$curIdx = null; $tgtIdx = null; $tgtRow = null;
foreach ($flow as $i => $p) {
    if ((string)$p['slug'] === $currentPhase) $curIdx = $i;
    if ((string)$p['slug'] === $nextPhase)    { $tgtIdx = $i; $tgtRow = $p; }
}
if ($tgtIdx === null && isset($generic[$nextPhase])) {
    $tgtRow = $generic[$nextPhase];
}
if ($tgtIdx === null && !isset($generic[$nextPhase])) {
    return ['ok' => false, 'error' => 'Fase no válida para este tipo de operación.'];
}

// ── Qué fases hay que tener completas para permitir el movimiento ─────────
$phasesToCheck = [];
if ($curIdx !== null && $tgtIdx !== null) {
    if ($tgtIdx > $curIdx) {
        // Avance: fase actual + intermedias que se saltan
        for ($i = $curIdx; $i < $tgtIdx; $i++) {
            $phasesToCheck[] = (string)$flow[$i]['slug'];
        }
    }
    // Retroceso dentro del flujo: sin restricciones.
} else {
    // Movimiento hacia/desde una fase genérica: exige la fase actual completa.
    $phasesToCheck[] = $currentPhase;
}

if ($phasesToCheck) {
    $ph = implode(',', array_fill(0, count($phasesToCheck), '?'));
    $stPend = $pdo->prepare("SELECT item_label, phase FROM mod_docuinmo_expediente_items
                             WHERE expediente_id = ? AND phase IN ($ph) AND obligatorio = 1 AND estado_item <> 'validado'
                             ORDER BY orden ASC, id ASC");
    $stPend->execute(array_merge([$id], $phasesToCheck));
    $pendRows = $stPend->fetchAll(PDO::FETCH_ASSOC) ?: [];
    if ($pendRows) {
        $labels = array_map(fn($r) => (string)$r['item_label'], array_slice($pendRows, 0, 5));
        $extra  = count($pendRows) > 5 ? ' y ' . (count($pendRows) - 5) . ' más' : '';
        $tgtLbl = (string)($tgtRow['label'] ?? $nextPhase);
        return ['ok' => false, 'error' => 'No puedes pasar a «' . $tgtLbl . '»: quedan ' . count($pendRows)
            . ' ítems obligatorios sin validar — ' . implode(', ', $labels) . $extra . '.'];
    }
}

try {
    $pdo->beginTransaction();
    $pdo->prepare('UPDATE mod_docuinmo_expedientes SET current_phase = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?')
        ->execute([$nextPhase, $id]);
    $pdo->prepare('INSERT INTO mod_docuinmo_phase_history (expediente_id, from_phase, to_phase, decision, notas, changed_by_user_id) VALUES (?,?,?,?,?,?)')
        ->execute([$id, $currentPhase ?: null, $nextPhase, $decision ?: null, $notas ?: null, (int)($_SESSION['user_id'] ?? 0) ?: null]);

    // Fase final → expediente COMPLETADO; salir de una final → reactivar.
    $isFinal = (int)($tgtRow['is_final'] ?? 0) === 1;
    if ($isFinal) {
        $pdo->prepare("UPDATE mod_docuinmo_expedientes SET estado = 'COMPLETADO' WHERE id = ?")->execute([$id]);
    } elseif ((string)$exp['estado'] === 'COMPLETADO') {
        $pdo->prepare("UPDATE mod_docuinmo_expedientes SET estado = 'ACTIVO' WHERE id = ?")->execute([$id]);
    }
    $pdo->commit();
    $tgtLbl = (string)($tgtRow['label'] ?? $nextPhase);
    return ['ok' => true, 'message' => 'Expediente movido a «' . $tgtLbl . '».'];
} catch (Throwable $e) {
    if ($pdo->inTransaction()) { $pdo->rollBack(); }
    return ['ok' => false, 'error' => 'No se pudo cambiar la fase.'];
}
