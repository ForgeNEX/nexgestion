<?php
/**
 * CAPTACIÓN DE VEHÍCULOS · captacion_bulk — acciones masivas del panel.
 *
 * Acciones: `estado`, `prioridad`, `archivar` y `export`.
 * Las captaciones que el usuario NO puede editar (bloqueo de captación §3.1) se
 * SALTAN sin hacer fallar la operación, y la respuesta devuelve el recuento de
 * aplicadas y omitidas para que la interfaz lo explique.
 *
 * POST: accion, ids[], [estado|prioridad|motivo|motivo_rechazo|format|cols[]]
 */

require_once __DIR__ . '/_guard.php';
$guard = capt_action_bootstrap(__FILE__, ['capt_panel.editar'], ['POST']);
if (!$guard['ok']) return $guard;
require_once __DIR__ . '/../includes/dominio.php';

$pdo    = $GLOBALS['pdo'];
$accion = trim((string)($_POST['accion'] ?? ''));

$ids = [];
foreach ((array)($_POST['ids'] ?? []) as $rawId) {
    $n = (int)$rawId;
    if ($n > 0) $ids[] = $n;
}
$ids = array_values(array_unique($ids));

if (!$ids) {
    return cv_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'No has seleccionado ninguna captación.']);
}
if (!in_array($accion, ['estado', 'prioridad', 'archivar', 'export'], true)) {
    return cv_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'Acción masiva no reconocida.']);
}

// ── Exportar la selección: se delega en captacion_export, que emite el fichero
//    y hace `return;`. Aquí NO se devuelve array (§1.2: un solo body).
if ($accion === 'export') {
    $_POST['ids'] = $ids;
    if (empty($_POST['period'])) $_POST['period'] = 'all';
    include __DIR__ . '/captacion_export.php';
    return;
}

// ── Validación previa del valor a aplicar ──────────────────────────────────
$nuevoEstado = trim((string)($_POST['estado'] ?? ''));
$nuevaPrio   = trim((string)($_POST['prioridad'] ?? ''));
$motivoRech  = trim((string)($_POST['motivo_rechazo'] ?? ''));

if ($accion === 'estado') {
    if ($nuevoEstado === '' || !cv_opt('estado', $nuevoEstado)) {
        return cv_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'Ese estado no existe en la configuración del módulo.']);
    }
    if (in_array($nuevoEstado, ['archivada', 'liberada'], true)) {
        return cv_action_respond(['ok' => false, 'type' => 'error',
            'msg' => 'Para archivar usa la acción Archivar; para liberar, el botón Liberar de cada captación.']);
    }
    if ($nuevoEstado === 'rechazada' && ($motivoRech === '' || !cv_opt('motivo_rechazo', $motivoRech))) {
        return cv_action_respond(['ok' => false, 'type' => 'error',
            'msg' => 'Para cerrar captaciones como rechazadas tienes que indicar el motivo del rechazo.',
            'necesita' => 'motivo_rechazo']);
    }
}
if ($accion === 'prioridad' && ($nuevaPrio === '' || !cv_opt('prioridad', $nuevaPrio))) {
    return cv_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'Esa prioridad no existe en la configuración del módulo.']);
}

$motivosRapidos = [
    'sin_interes'     => 'El propietario ya no está interesado',
    'no_localizable'  => 'No se consigue contactar con el propietario',
    'fuera_de_perfil' => 'No encaja con el perfil de compra',
    'duplicada'       => 'Captación duplicada',
    'otro'            => 'Otro motivo',
];
$motivoRaw = trim((string)($_POST['motivo'] ?? ''));
$motivo    = $motivosRapidos[$motivoRaw] ?? $motivoRaw;
if ($accion === 'archivar' && $motivo === '') {
    $motivo = 'Archivado masivo desde el panel de captaciones.';
}

// ── Aplicación registro a registro ─────────────────────────────────────────
$aplicados = 0; $omitidos = 0; $omitidosLabels = []; $errores = 0;
$uname = cv_current_user_name();
$uid   = cv_current_user_id();

foreach ($ids as $id) {
    $c = cv_captacion($id);
    if (!$c) { $omitidos++; continue; }
    if (!cv_puede_editar($c)) {
        $omitidos++;
        if (count($omitidosLabels) < 5) $omitidosLabels[] = cv_captacion_label($c);
        continue;
    }

    try {
        if ($accion === 'estado') {
            $anterior = (string)($c['estado'] ?? '');
            if (!empty($c['archivado_en'])) { $omitidos++; continue; }
            if ($anterior === $nuevoEstado) { $aplicados++; continue; }
            if ($nuevoEstado === 'rechazada') {
                $pdo->prepare('UPDATE cv_captaciones SET estado = ?, motivo_rechazo = ?, updated_at = ?, updated_by = ? WHERE id = ?')
                    ->execute([$nuevoEstado, $motivoRech, cv_now(), $uname, $id]);
            } else {
                $pdo->prepare('UPDATE cv_captaciones SET estado = ?, updated_at = ?, updated_by = ? WHERE id = ?')
                    ->execute([$nuevoEstado, cv_now(), $uname, $id]);
            }
            cv_audit($id, 'estado', 'Estado', cv_opt_label('estado', $anterior), cv_opt_label('estado', $nuevoEstado),
                     'Cambio masivo desde el panel' . ($nuevoEstado === 'rechazada' ? ' · ' . cv_opt_label('motivo_rechazo', $motivoRech) : ''));
            cv_touch($id);
            $aplicados++;

        } elseif ($accion === 'prioridad') {
            $anterior = (string)($c['prioridad'] ?? '');
            if ($anterior === $nuevaPrio) { $aplicados++; continue; }
            $pdo->prepare('UPDATE cv_captaciones SET prioridad = ?, updated_at = ?, updated_by = ? WHERE id = ?')
                ->execute([$nuevaPrio, cv_now(), $uname, $id]);
            cv_audit($id, 'campo', 'Prioridad', cv_opt_label('prioridad', $anterior), cv_opt_label('prioridad', $nuevaPrio),
                     'Cambio masivo desde el panel');
            cv_touch($id);
            $aplicados++;

        } else { // archivar
            if (!empty($c['archivado_en']) || (string)($c['estado'] ?? '') === 'archivada') { $omitidos++; continue; }
            $estadoPrevio = (string)($c['estado'] ?? 'nueva');
            $pdo->prepare('UPDATE cv_captaciones
                              SET estado = ?, estado_previo = ?, archivado_en = ?, archivado_tipo = ?,
                                  archivado_motivo = ?, updated_at = ?, updated_by = ?
                            WHERE id = ?')
                ->execute(['archivada', $estadoPrevio, cv_now(), 'manual', $motivo, cv_now(), $uname, $id]);
            cv_audit($id, 'archivo', 'Archivado manual', cv_opt_label('estado', $estadoPrevio), 'Archivada', $motivo);
            $comercialId = (int)($c['comercial_id'] ?? 0);
            if ($comercialId > 0 && $comercialId !== $uid) {
                cv_notificar($comercialId, 'warning', 'Captación archivada',
                    $uname . ' ha archivado tu captación ' . cv_captacion_label($c) . '. Motivo: ' . $motivo,
                    'router.php?view=capt_ficha&id=' . $id);
            }
            $aplicados++;
        }
    } catch (Throwable $e) {
        $errores++;
        error_log('[captacion bulk] ' . $e->getMessage());
    }
}

$uno = $aplicados === 1;
$que = match ($accion) {
    'estado'    => 'con el estado «' . cv_opt_label('estado', $nuevoEstado) . '»',
    'prioridad' => 'con la prioridad «' . cv_opt_label('prioridad', $nuevaPrio) . '»',
    default     => $uno ? 'archivada' : 'archivadas',
};
$msg = $aplicados . ' captaci' . ($uno ? 'ón' : 'ones') . ' ' . $que . '.';
if ($omitidos > 0) {
    $msg .= ' Se ' . ($omitidos === 1 ? 'ha omitido 1 que no puedes' : 'han omitido ' . $omitidos . ' que no puedes') . ' editar';
    if ($omitidosLabels) $msg .= ' (' . implode(', ', $omitidosLabels) . ($omitidos > count($omitidosLabels) ? '…' : '') . ')';
    $msg .= '.';
}
if ($errores > 0) $msg .= ' ' . $errores . ' dieron error al guardar.';

return cv_action_respond([
    'ok'        => $aplicados > 0 || $omitidos === 0,
    'type'      => $aplicados > 0 ? ($omitidos > 0 || $errores > 0 ? 'warning' : 'success') : 'error',
    'accion'    => $accion,
    'aplicados' => $aplicados,
    'omitidos'  => $omitidos,
    'errores'   => $errores,
    'msg'       => $msg,
]);
