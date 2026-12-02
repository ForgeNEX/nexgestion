<?php
require_once __DIR__ . '/_guard.php';
$guard = docuinmo_action_bootstrap(__FILE__, ['docuinmo_ajustes.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/** @var PDO $pdo */
require_once __DIR__ . '/_common.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    return ['ok' => false, 'error' => 'Método no permitido.'];
}
$opType = strtoupper(di_post_str('operacion_tipo'));
$slug   = strtoupper(di_post_str('slug'));
if (!di_allowed_operacion($opType) || $slug === '') {
    return ['ok' => false, 'error' => 'Datos inválidos.'];
}

try {
    $stCheck = $pdo->prepare('SELECT is_system FROM mod_docuinmo_phases WHERE operacion_tipo = ? AND slug = ?');
    $stCheck->execute([$opType, $slug]);
    $sys = $stCheck->fetchColumn();
    if ($sys === false) return ['ok' => false, 'error' => 'Fase no encontrada.'];
    if ((int)$sys === 1) return ['ok' => false, 'error' => 'Las fases base no pueden eliminarse (afecta históricos).'];
    // Don't delete if expedients are sitting on this phase
    $stUsage = $pdo->prepare('SELECT COUNT(*) FROM mod_docuinmo_expedientes WHERE operacion_tipo = ? AND current_phase = ?');
    $stUsage->execute([$opType, $slug]);
    if ((int)$stUsage->fetchColumn() > 0) {
        return ['ok' => false, 'error' => 'Hay expedientes en esta fase. Muévelos antes de eliminarla.'];
    }
    $pdo->prepare('DELETE FROM mod_docuinmo_phases WHERE operacion_tipo = ? AND slug = ?')->execute([$opType, $slug]);
    // Limpia también las plantillas de checklist asociadas a esa fase.
    $pdo->prepare('DELETE FROM mod_docuinmo_templates WHERE operacion_tipo = ? AND phase = ?')->execute([$opType, $slug]);
    return ['ok' => true, 'message' => 'Fase eliminada (y su checklist de plantilla).'];
} catch (Throwable $e) {
    return ['ok' => false, 'error' => 'No se pudo eliminar la fase.'];
}
