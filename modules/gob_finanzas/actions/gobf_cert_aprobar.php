<?php
/**
 * gobf_cert_aprobar · Doble aprobación interna antes de poder facturar una
 * certificación. Cada usuario solo puede aprobar una vez (UNIQUE en
 * gob_certificacion_aprobaciones); al alcanzar GOBF_CERT_APROBACIONES_REQUERIDAS
 * aprobaciones de usuarios DISTINTOS, la certificación pasa a 'aprobada' y el
 * botón "Emitir factura parcial" queda disponible. gob_audit deja constancia
 * de quién aprobó y cuándo, y el histórico completo (quién + cuándo) se muestra
 * en la vista de certificaciones vía gobf_cert_aprobaciones_map().
 *
 * NOTIFICACIÓN AL SEGUNDO APROBADOR: cuando la certificación queda a la espera
 * de aprobaciones (todavía no llega a las requeridas), se avisa con gob_notify()
 * a los usuarios que AÚN pueden aprobarla — es decir, todos los del core menos
 * los que ya aprobaron. El core no expone qué usuarios tienen el permiso
 * gobf_certificaciones.editar de forma consultable desde un módulo externo, así
 * que no se puede acotar más sin inventar una tabla de aprobadores; se limita a
 * un máximo razonable para no inundar el buzón.
 */

require_once __DIR__ . '/_guard.php';
$__guard = gob_finanzas_action_bootstrap(__FILE__, ['gobf_certificaciones.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';
$pdo = $GLOBALS['pdo'];
gobf_ensure_schema($pdo);

$id   = (int)($_POST['id'] ?? 0);
$cert = $id > 0 ? gob_fetch('gob_certificaciones', $id) : null;
if (!$cert) return ['ok' => false, 'msg' => 'Certificación no encontrada.', 'type' => 'error'];
if (in_array($cert['estado'], ['aprobada', 'facturada'], true) && $cert['estado'] === 'facturada') {
    return ['ok' => false, 'msg' => 'La certificación ' . $cert['numero'] . ' ya está facturada.', 'type' => 'error'];
}

$userId = gob_current_user_id() ?: 1;

try {
    // `fecha` explícita con la hora de PHP (zona de la suite): DEFAULT
    // CURRENT_TIMESTAMP la calcularía el motor con SU zona (UTC en el MySQL de
    // producción) y el histórico se vería ~2 h desfasado respecto al resto.
    $pdo->prepare('INSERT INTO gob_certificacion_aprobaciones (certificacion_id, user_id, fecha) VALUES (?, ?, ?)')
        ->execute([$id, $userId, date('Y-m-d H:i:s')]);
} catch (Throwable $e) {
    if (stripos($e->getMessage(), 'unique') !== false || stripos($e->getMessage(), 'duplicate') !== false) {
        return ['ok' => false, 'msg' => 'Ya has aprobado esta certificación.', 'type' => 'warning'];
    }
    return ['ok' => false, 'msg' => 'Error al registrar la aprobación: ' . $e->getMessage(), 'type' => 'error'];
}

gob_audit('finanzas', 'gob_certificaciones', $id, 'aprobar', 'aprobaciones', null, (string)$userId);

$count = gobf_cert_aprobaciones_count($pdo, $id);
$promovida = false;
if ($count >= GOBF_CERT_APROBACIONES_REQUERIDAS && $cert['estado'] === 'emitida') {
    $pdo->prepare("UPDATE gob_certificaciones SET estado='aprobada' WHERE id=? AND estado='emitida'")->execute([$id]);
    gob_audit('finanzas', 'gob_certificaciones', $id, 'editar', 'estado', 'emitida', 'aprobada');
    $promovida = true;
}

// ── Aviso al/los aprobador(es) pendientes ────────────────────────────────────
$avisados = 0;
if (!$promovida && $count < GOBF_CERT_APROBACIONES_REQUERIDAS) {
    $yaAprobaron = [];
    try {
        $st = $pdo->prepare('SELECT user_id FROM gob_certificacion_aprobaciones WHERE certificacion_id = ?');
        $st->execute([$id]);
        $yaAprobaron = array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN) ?: []);
    } catch (Throwable $e) {}
    $faltan  = GOBF_CERT_APROBACIONES_REQUERIDAS - $count;
    $obra    = !empty($cert['obra_id']) ? gob_obra_label((int)$cert['obra_id']) : '';
    $titulo  = 'Certificación ' . $cert['numero'] . ' pendiente de tu aprobación';
    $mensaje = gob_current_user_name() . ' ha aprobado ' . $cert['numero']
             . ($obra !== '' ? ' (' . $obra . ')' : '') . ' por ' . gob_money($cert['importe'])
             . '. Falta(n) ' . $faltan . ' aprobación(es) para poder facturarla.';
    foreach (gob_users_options() as $uid => $uname) {
        if (in_array((int)$uid, $yaAprobaron, true)) continue;
        if ($avisados >= 20) break;   // tope defensivo: no inundar buzones
        gob_notify((int)$uid, 'warning', $titulo, $mensaje, 'router.php?view=gobf_certificaciones&q=' . urlencode((string)$cert['numero']));
        $avisados++;
    }
}

return [
    'ok' => true,
    'msg' => $promovida
        ? 'Certificación ' . $cert['numero'] . ' aprobada (' . $count . '/' . GOBF_CERT_APROBACIONES_REQUERIDAS . '). Ya se puede facturar.'
        : 'Aprobación registrada (' . $count . '/' . GOBF_CERT_APROBACIONES_REQUERIDAS . ').'
          . ($avisados > 0 ? ' Avisado(s) ' . $avisados . ' aprobador(es) pendiente(s).' : ''),
    'type' => 'success',
    'aprobaciones' => $count,
    'avisados' => $avisados,
    'requeridas' => GOBF_CERT_APROBACIONES_REQUERIDAS,
];
