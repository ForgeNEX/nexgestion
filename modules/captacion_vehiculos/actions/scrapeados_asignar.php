<?php
/**
 * CAPTACIÓN DE VEHÍCULOS · scrapeados_asignar — reparto de la bandeja
 * «Scrapeados» (v1.5.2).
 *
 * Las captaciones que entran por el importador del scrapper sin «Agente
 * Asignado» resoluble nacen sin dueño (`comercial_id` NULL,
 * `asignacion_pendiente` = 1). Esta acción las reparte: una o varias a la vez.
 *
 * Al asignar, la captación entra DIRECTA en el pipeline del comercial:
 * se sellan comercial_id / comercial_nombre / asignado_en, se apaga la marca
 * de pendiente, el estado pasa a la fase «nueva» (Nuevo lead) por el único
 * camino permitido (cv_estado_cambiar), se marca actividad (cv_touch), queda
 * auditado (cv_audit tipo `campo`) y se avisa al comercial (cv_notificar).
 */
require_once __DIR__ . '/_guard.php';
$guard = capt_action_bootstrap(__FILE__, ['capt_scrapeados.editar', 'capt_panel.editar'], ['POST']);
if (!$guard['ok']) return $guard;
require_once __DIR__ . '/../includes/dominio.php';

$pdo = $GLOBALS['pdo'];

// ── Entrada: ids[] (selección múltiple) o id (asignación de una fila) ────────
$ids = [];
foreach ((array)($_POST['ids'] ?? []) as $v) {
    $n = (int)$v;
    if ($n > 0) $ids[$n] = $n;
}
$uno = (int)($_POST['id'] ?? 0);
if ($uno > 0) $ids[$uno] = $uno;
$ids = array_values($ids);

if (!$ids) {
    return cv_action_respond(['ok' => false, 'type' => 'error',
        'msg' => 'No has seleccionado ninguna captación de la bandeja.']);
}

// «Pasar a captación» (botón de la fila): el comercial se la queda él mismo, sin
// elegir en el desplegable. Es el camino corto de la bandeja al pipeline.
$paraMi = ((string)($_POST['para_mi'] ?? '') === '1');
$comercialId = $paraMi ? (int)cv_current_user_id() : (int)($_POST['comercial_id'] ?? 0);
if ($comercialId <= 0) {
    return cv_action_respond([
        'ok'     => false, 'type' => 'error',
        'msg'    => 'Elige el comercial al que quieres asignar las captaciones.',
        'errors' => ['comercial_id' => 'Selecciona un comercial.'],
    ]);
}
// El comercial tiene que EXISTIR de verdad: cv_user_name() devuelve
// «Usuario #N» para cualquier id inventado, así que no sirve como validación.
$usuarios = cv_users_options();
if (!isset($usuarios[$comercialId])) {
    return cv_action_respond([
        'ok'     => false, 'type' => 'error',
        'msg'    => 'Ese comercial no existe o ya no está activo.',
        'errors' => ['comercial_id' => 'Comercial no válido.'],
    ]);
}
$comercialNombre = trim((string)$usuarios[$comercialId]) !== ''
    ? trim((string)$usuarios[$comercialId]) : cv_user_name($comercialId);

$ahora  = cv_now();
$quien  = cv_current_user_name();
$estadoNueva = 'nueva';

$asignadas = 0; $reasignadas = 0; $omitidas = 0; $etiquetas = [];

$upd = $pdo->prepare('UPDATE cv_captaciones
                         SET comercial_id = ?, comercial_nombre = ?, asignado_en = ?,
                             asignacion_pendiente = 0, liberado_en = NULL,
                             ultima_actividad = ?, updated_at = ?, updated_by = ?
                       WHERE id = ?');

foreach ($ids as $id) {
    $c = cv_captacion($id);
    if (!$c) { $omitidas++; continue; }
    if (!empty($c['archivado_en'])) { $omitidas++; continue; }   // el archivo se reactiva, no se reparte

    $anteriorId     = (int)($c['comercial_id'] ?? 0);
    $anteriorNombre = trim((string)($c['comercial_nombre'] ?? ''));
    if ($anteriorId === $comercialId) { $omitidas++; continue; } // ya es suya: nada que hacer

    try {
        $upd->execute([$comercialId, $comercialNombre, $ahora, $ahora, $ahora, $quien, $id]);
    } catch (Throwable $e) {
        error_log('[captacion scrapeados asignar] ' . $e->getMessage());
        $omitidas++;
        continue;
    }

    // Entra en la fase «nueva» del pipeline del comercial. cv_estado_cambiar es
    // el ÚNICO camino permitido (BUILD_SPEC §9.2) y es no-op si ya está ahí.
    cv_estado_cambiar($id, $estadoNueva, null, ['captacion' => $c]);

    $motivo = $anteriorId > 0
        ? 'Asignada desde Scrapeados por ' . $quien . ' (reasignación).'
        : 'Asignada desde Scrapeados por ' . $quien . '.';
    cv_audit($id, 'campo', 'Comercial asignado',
             $anteriorNombre !== '' ? $anteriorNombre : 'Sin asignar',
             $comercialNombre, $motivo);
    cv_touch($id);

    $etiqueta = cv_captacion_label($c);
    $etiquetas[] = $etiqueta;
    if ($anteriorId > 0) $reasignadas++; else $asignadas++;
}

$total = $asignadas + $reasignadas;
if ($total === 0) {
    return cv_action_respond(['ok' => false, 'type' => 'error',
        'asignadas' => 0, 'reasignadas' => 0, 'omitidas' => $omitidas,
        'msg' => 'No se ha podido asignar ninguna de las captaciones seleccionadas'
               . ($omitidas > 0 ? ' (ya eran de ese comercial, están archivadas o han desaparecido).' : '.')]);
}

// Aviso al comercial: una notificación por lote, no una por fila.
if ((int)cv_setting_get('cv_notif_traspaso', 1) === 1) {
    $link = 'router.php?view=capt_panel&com=' . $comercialId;
    if ($total === 1) {
        $unaId = 0;
        foreach ($ids as $id) { if (cv_captacion($id)) { $unaId = $id; break; } }
        cv_notificar($comercialId, 'success', 'Nueva captación asignada',
            'Tienes una captación nueva del scrapper: ' . ($etiquetas[0] ?? 'sin identificar')
            . '. Está en tu pipeline como «' . cv_opt_label('estado', $estadoNueva) . '».',
            $unaId > 0 ? 'router.php?view=capt_ficha&id=' . $unaId : $link);
    } else {
        cv_notificar($comercialId, 'success', 'Nuevas captaciones asignadas',
            'Se te han asignado ' . $total . ' captaciones del scrapper. Están en tu pipeline como «'
            . cv_opt_label('estado', $estadoNueva) . '».', $link);
    }
}

$msg = $total === 1
    ? 'Captación asignada a ' . $comercialNombre . '. Ya está en su pipeline como «' . cv_opt_label('estado', $estadoNueva) . '».'
    : $total . ' captaciones asignadas a ' . $comercialNombre . '. Ya están en su pipeline como «' . cv_opt_label('estado', $estadoNueva) . '».';
if ($omitidas > 0) $msg .= ' ' . $omitidas . ' se han omitido.';

// Con «Pasar a captación» sobre una sola fila, el front abre su ficha.
$fichaUrl = '';
if ($total === 1) {
    foreach ($ids as $id) { if (cv_captacion($id)) { $fichaUrl = 'router.php?view=capt_ficha&id=' . $id; break; } }
}

return cv_action_respond([
    'ok'          => true,
    'type'        => 'success',
    'asignadas'   => $asignadas,
    'reasignadas' => $reasignadas,
    'omitidas'    => $omitidas,
    'comercial'   => $comercialNombre,
    'ficha_url'   => $fichaUrl,
    'msg'         => $msg,
]);
