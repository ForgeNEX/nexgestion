<?php
/**
 * CAPTACIÓN DE VEHÍCULOS · captacion_reactivar.
 *
 * Devuelve una captación archivada al pipeline y la asigna al usuario que la
 * reactiva (BUILD_SPEC §3.3): `destino=previo` la deja en su estado anterior al
 * archivado y `destino=nueva` la deja como Nueva. Limpia todo el bloque de
 * archivado, guarda el comercial anterior, reinicia el contador de
 * «Mantener activa» y la actividad, audita (tipo `reactivacion`) y avisa al
 * comercial que la llevaba.
 *
 * Si el ajuste `cv_reactivar_sin_aprobacion` está a 0 y quien reactiva no es
 * administrador, NO se reactiva: se crea una solicitud de traspaso pendiente
 * (cv_transferencias) y se avisa al administrador y al propietario.
 *
 * Acepta `id` (una) o `ids[]` (acción masiva del archivo).
 */
require_once __DIR__ . '/_guard.php';
$guard = capt_action_bootstrap(__FILE__, ['capt_archivo.editar'], ['POST']);
if (!$guard['ok']) return $guard;
require_once __DIR__ . '/../includes/dominio.php';

$pdo = $GLOBALS['pdo'];

/** Ids de administradores a los que avisar (best effort: el core manda). */
if (!function_exists('cv_admin_user_ids')) {
    function cv_admin_user_ids(): array {
        foreach (['SELECT id FROM users WHERE is_admin = 1',
                  'SELECT id FROM users WHERE group_id = 1'] as $sql) {
            try {
                $ids = $GLOBALS['pdo']->query($sql)->fetchAll(PDO::FETCH_COLUMN);
                if ($ids) return array_map('intval', $ids);
            } catch (Throwable $e) {}
        }
        return [];
    }
}

$ids = [];
foreach ((array)($_POST['ids'] ?? []) as $v) {
    if ((int)$v > 0) $ids[] = (int)$v;
}
if (!$ids && (int)($_POST['id'] ?? 0) > 0) $ids[] = (int)$_POST['id'];
$ids = array_values(array_unique($ids));
if (!$ids) {
    return cv_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'No se ha indicado ninguna captación que reactivar.']);
}

$destino = (string)($_POST['destino'] ?? 'previo') === 'nueva' ? 'nueva' : 'previo';
$uid     = cv_current_user_id();
$uname   = cv_current_user_name();
$ahora   = cv_now();
$sinAprobacion = (int)cv_setting_get('cv_reactivar_sin_aprobacion', 1) === 1;
$puedeReactivar = $sinAprobacion || cv_es_admin();

$hechas = 0; $solicitadas = 0; $errores = [];

foreach ($ids as $id) {
    $c = cv_captacion($id);
    if (!$c) { $errores[] = 'La captación #' . $id . ' no existe o fue eliminada.'; continue; }
    if (empty($c['archivado_en'])) {
        $errores[] = 'La captación ' . cv_captacion_label($c) . ' no está archivada.';
        continue;
    }

    $anteriorId     = (int)($c['comercial_id'] ?? 0);
    $anteriorNombre = (string)($c['comercial_nombre'] ?? '');

    // ── Reactivación sujeta a aprobación del administrador ──────────────────
    if (!$puedeReactivar) {
        $yaPendiente = false;
        try {
            $st = $pdo->prepare("SELECT COUNT(*) FROM cv_transferencias
                                  WHERE captacion_id = ? AND solicitante_id = ? AND estado = 'pendiente'");
            $st->execute([$id, $uid]);
            $yaPendiente = (int)$st->fetchColumn() > 0;
        } catch (Throwable $e) {}
        if ($yaPendiente) {
            $errores[] = 'Ya tienes una solicitud pendiente para ' . cv_captacion_label($c) . '.';
            continue;
        }
        $motivo = trim((string)($_POST['motivo'] ?? '')) !== ''
            ? trim((string)$_POST['motivo'])
            : 'Solicitud de reactivación de una captación archivada.';
        $pdo->prepare('INSERT INTO cv_transferencias
                        (captacion_id, de_usuario_id, de_usuario, a_usuario_id, a_usuario,
                         solicitante_id, solicitante, motivo, estado, created_at)
                        VALUES (?,?,?,?,?,?,?,?,?,?)')
            ->execute([$id, $anteriorId ?: null, $anteriorNombre, $uid, $uname,
                       $uid, $uname, $motivo, 'pendiente', $ahora]);
        cv_audit($id, 'traspaso', 'Solicitud de reactivación', 'Archivada',
                 'Pendiente de aprobación · solicita ' . $uname, $motivo);
        $link = 'router.php?view=capt_ficha&id=' . $id;
        foreach (cv_admin_user_ids() as $adminId) {
            cv_notificar($adminId, 'info', 'Solicitud de reactivación de captación',
                $uname . ' pide reactivar la captación archivada ' . cv_captacion_label($c) . '.', $link);
        }
        if ($anteriorId > 0 && $anteriorId !== $uid) {
            cv_notificar($anteriorId, 'info', 'Solicitud de reactivación de tu captación',
                $uname . ' ha pedido reactivar tu captación archivada ' . cv_captacion_label($c) . '.', $link);
        }
        $solicitadas++;
        continue;
    }

    // ── Reactivación efectiva ───────────────────────────────────────────────
    $estadoNuevo = $destino === 'nueva'
        ? 'nueva'
        : ((string)($c['estado_previo'] ?? '') !== '' ? (string)$c['estado_previo'] : 'nueva');

    $pdo->prepare('UPDATE cv_captaciones
                      SET estado = ?, estado_previo = NULL,
                          comercial_id = ?, comercial_nombre = ?, asignado_en = ?, comercial_anterior_id = ?,
                          archivado_en = NULL, archivado_tipo = NULL, archivado_motivo = NULL, aviso_archivo_en = NULL,
                          liberado_en = NULL, reactivada_en = ?, reactivada_por = ?,
                          mantener_activa_veces = 0, ultima_actividad = ?, updated_at = ?, updated_by = ?
                    WHERE id = ?')
        ->execute([$estadoNuevo, $uid, $uname, $ahora, $anteriorId ?: null,
                   $ahora, $uname, $ahora, $ahora, $uname, $id]);

    cv_audit($id, 'reactivacion', 'Reactivación de captación archivada',
             'Archivada' . ($anteriorNombre !== '' ? ' · comercial anterior: ' . $anteriorNombre : ''),
             cv_opt_label('estado', $estadoNuevo) . ' · asignada a ' . $uname,
             'Reactivada por ' . $uname . ' el ' . cv_datetime_es($ahora)
             . ($anteriorNombre !== '' ? '. Comercial anterior: ' . $anteriorNombre . '.' : '.'));

    if ($anteriorId > 0 && $anteriorId !== $uid && (int)cv_setting_get('cv_notif_reactivacion', 1) === 1) {
        cv_notificar($anteriorId, 'warning', 'Captación archivada reactivada',
            'Tu captación archivada ' . (string)($c['matricula'] ?: '#' . $id) . ' ha sido reactivada por ' . $uname . '.'
            . ' No puedes reclamarla salvo autorización del administrador.',
            'router.php?view=capt_ficha&id=' . $id);
    }
    $hechas++;
}

if ($hechas === 0 && $solicitadas === 0) {
    return cv_action_respond([
        'ok' => false, 'type' => 'error',
        'msg' => $errores ? implode(' ', $errores) : 'No se ha podido reactivar ninguna captación.',
    ]);
}

$msg = [];
if ($hechas > 0) {
    $msg[] = $hechas === 1
        ? 'Captación reactivada y asignada a ti.'
        : $hechas . ' captaciones reactivadas y asignadas a ti.';
}
if ($solicitadas > 0) {
    $msg[] = $solicitadas === 1
        ? 'La reactivación necesita aprobación del administrador: se ha creado la solicitud de traspaso.'
        : $solicitadas . ' solicitudes de reactivación enviadas al administrador para su aprobación.';
}
if ($errores) $msg[] = implode(' ', $errores);

return cv_action_respond([
    'ok'          => true,
    'msg'         => implode(' ', $msg),
    'reactivadas' => $hechas,
    'solicitadas' => $solicitadas,
]);
