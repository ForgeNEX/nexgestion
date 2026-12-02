<?php
/** Reformas: registra el contacto con el cliente y/o la cita (y opcionalmente el técnico). */
require_once __DIR__ . '/_guard.php';
$g = tec_action_bootstrap(['tec_reformas.gestionar'], ['POST']);
if (!$g['ok']) { return $g; }
$pdo = ($pdo ?? null) instanceof PDO ? $pdo : ($GLOBALS['pdo'] ?? null);
require_once dirname(__DIR__) . '/includes/tec_reformas.php';

$id = (int) ($_POST['orden_id'] ?? 0);
$o = tec_ref_orden($pdo, $id);
if (!$o) { return ['ok' => false, 'error' => 'Orden de reformas no encontrada.']; }
if (in_array((string) $o['estado'], ['certificada', 'cancelada'], true)) { return ['ok' => false, 'error' => 'La orden está cerrada; no admite nuevas citas.']; }

$contactado = !empty($_POST['contactado']);
$contFecha = tec_date((string) ($_POST['contacto_fecha'] ?? '')) ?: tec_today();
$contHora = tec_time((string) ($_POST['contacto_hora'] ?? '')) ?: substr(tec_now(), 11, 5);
$citaFecha = tec_date((string) ($_POST['cita_fecha'] ?? ''));
$citaHora = tec_time((string) ($_POST['cita_hora'] ?? ''));
$tecnicoId = (int) ($_POST['tecnico_id'] ?? 0);
$notas = trim(mb_substr((string) ($_POST['notas'] ?? ''), 0, 500));

if (!$contactado && $citaFecha === '' && $tecnicoId <= 0) { return ['ok' => false, 'error' => 'Indica la fecha de la cita o marca que se ha contactado con el cliente.']; }
if ($citaFecha !== '' && $citaHora === '') { return ['ok' => false, 'error' => 'Indica la hora de la cita.']; }
if ($tecnicoId > 0 && !tec_tecnico($pdo, $tecnicoId)) { return ['ok' => false, 'error' => 'El técnico no existe.']; }

$sets = ['updated_at = :u'];
$p = [':u' => tec_now(), ':id' => $id];
if ($contactado || $citaFecha !== '') {
    // Una cita implica contacto: si no hay contacto previo, se registra.
    if ($contactado || empty($o['contactado_at'])) {
        $sets[] = 'contactado_at = :ca';
        $p[':ca'] = $contactado ? "$contFecha $contHora:00" : tec_now();
    }
}
$cita = '';
if ($citaFecha !== '') {
    $cita = "$citaFecha $citaHora:00";
    $sets[] = 'cita_at = :ci';
    $p[':ci'] = $cita;
    if (in_array((string) $o['estado'], ['pendiente', 'reprogramada'], true)) {
        $sets[] = 'estado = :es';
        $p[':es'] = 'citada';
    }
}
if ($tecnicoId > 0) {
    $sets[] = 'tecnico_id = :t';
    $p[':t'] = $tecnicoId;
}
if ($notas !== '') {
    $sets[] = 'observaciones = :ob';
    $p[':ob'] = trim((string) $o['observaciones'] . "\n[" . tec_fecha_humana(tec_now()) . '] Contacto: ' . $notas);
}
$pdo->prepare('UPDATE tec_ordenes SET ' . implode(', ', $sets) . ' WHERE id = :id')->execute($p);
tec_log($pdo, 'orden', $id, 'ref_cita', trim(($cita !== '' ? 'Cita ' . tec_fecha_humana($cita) : 'Contacto registrado') . ' ' . $notas), $tecnicoId ?: null);

$msg = $cita !== '' ? 'Cita registrada para el ' . tec_fecha_humana($cita) . '.' : ($contactado ? 'Contacto registrado.' : 'Técnico asignado.');
if ($cita !== '' && !empty($o['sla_resolucion_at']) && $cita > (string) $o['sla_resolucion_at']) {
    $msg .= ' Atención: la cita queda fuera del plazo de resolución (' . tec_fecha_humana((string) $o['sla_resolucion_at']) . ').';
}
if ($tecnicoId > 0 && (int) $o['tecnico_id'] !== $tecnicoId && function_exists('core_notify')) {
    $t = tec_tecnico($pdo, $tecnicoId);
    if ($t && (int) $t['user_id'] > 0) {
        try { core_notify((int) $t['user_id'], 'Nueva avería asignada: ' . $o['codigo_externo'] . ($cita !== '' ? ' (cita ' . tec_fecha_humana($cita) . ')' : ''), 'info', 'router.php?view=tec_reformas&id=' . $id, ['module' => 'huerta_erp']); } catch (Throwable $e) {}
    }
}
return ['ok' => true, 'message' => $msg];
