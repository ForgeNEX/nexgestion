<?php
require_once __DIR__ . '/_guard.php';
$guard = energia_action_bootstrap(__FILE__, ['energia_liquidaciones.aprobar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
require_once __DIR__ . '/_common.php';
if (!energia_db_has_tables($pdo)) {
    return ['ok' => false, 'error' => 'El modulo no esta instalado.'];
}
$rawIds = $_POST['liquidacion_ids'] ?? [];
if (!is_array($rawIds)) {
    $rawIds = [$rawIds];
}
$liquidacionIds = [];
foreach ($rawIds as $rawId) {
    $id = (int) $rawId;
    if ($id > 0) {
        $liquidacionIds[$id] = $id;
    }
}
$liquidacionIds = array_values($liquidacionIds);
if ($liquidacionIds === []) {
    return ['ok' => false, 'error' => 'No se recibieron liquidaciones para recalcular.'];
}
try {
    $actorId = isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null;
    $results = [
        'ok' => 0,
        'blocked' => 0,
        'error' => 0,
        'messages' => [],
    ];
    $total = count($liquidacionIds);
    foreach ($liquidacionIds as $index => $liquidacionId) {
        $result = energia_recalculate_materialized_liquidacion($pdo, $liquidacionId, $actorId, [
            'action_code' => 'recalculate_liquidaciones_batch',
            'context_note' => 'Lote ' . ($index + 1) . '/' . $total,
        ]);
        if (!empty($result['ok'])) {
            $results['ok']++;
            continue;
        }
        $error = trim((string) ($result['error'] ?? 'No se pudo recalcular.'));
        if (stripos($error, 'bloqueado') !== false) {
            $results['blocked']++;
        } else {
            $results['error']++;
        }
        $results['messages'][] = '#' . $liquidacionId . ': ' . $error;
    }

    if ($results['blocked'] === 0 && $results['error'] === 0) {
        return ['ok' => true, 'message' => 'Recalculo global completado: ' . $results['ok'] . ' liquidaciones recalculadas.'];
    }

    $summary = 'Recalculo global con incidencias: ' . $results['ok'] . ' OK';
    if ($results['blocked'] > 0) {
        $summary .= ' · ' . $results['blocked'] . ' bloqueadas';
    }
    if ($results['error'] > 0) {
        $summary .= ' · ' . $results['error'] . ' con error';
    }
    if ($results['messages'] !== []) {
        $summary .= ' · ' . implode(' | ', array_slice($results['messages'], 0, 5));
    }
    return ['ok' => false, 'error' => $summary];
} catch (Throwable $e) {
    error_log('[energia] recalculate_liquidaciones_batch: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo ejecutar el recalculo global.'];
}
