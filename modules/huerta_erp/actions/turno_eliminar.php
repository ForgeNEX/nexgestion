<?php
/** Elimina un turno (id) o los de un bloque (tecnico_ids[], desde, hasta). POST. */
declare(strict_types=1);
require_once __DIR__ . '/_guard.php';
$g = tec_action_bootstrap(['tec_horarios.gestionar'], ['POST']);
if (!$g['ok']) {
    return $g;
}
$pdo = ($pdo ?? null) instanceof PDO ? $pdo : ($GLOBALS['pdo'] ?? null);
require_once dirname(__DIR__) . '/includes/tec_tecnicos.php';

$id = (int) ($_POST['id'] ?? 0);
if ($id > 0) {
    $st = $pdo->prepare('SELECT * FROM tec_turnos WHERE id = :id');
    $st->execute([':id' => $id]);
    $t = $st->fetch(PDO::FETCH_ASSOC);
    if (!$t) {
        return ['ok' => false, 'error' => 'El turno no existe.'];
    }
    $pdo->prepare('DELETE FROM tec_turnos WHERE id = :id')->execute([':id' => $id]);
    tec_log($pdo, 'turno', $id, 'eliminar', tec_fecha_humana((string) $t['fecha']) . ' · ' . (tec_turno_tipos()[$t['tipo']]['label'] ?? $t['tipo']), (int) $t['tecnico_id']);
    return ['ok' => true, 'message' => 'Turno eliminado.'];
}
$ids = $_POST['tecnico_ids'] ?? [];
$ids = array_values(array_filter(array_map('intval', is_array($ids) ? $ids : explode(',', (string) $ids))));
$desde = tec_date((string) ($_POST['desde'] ?? ''));
$hasta = tec_date((string) ($_POST['hasta'] ?? ''));
if ($ids === [] || $desde === '' || $hasta === '' || $hasta < $desde) {
    return ['ok' => false, 'error' => 'Indica el turno o un bloque (técnicos y rango de fechas).'];
}
$ph = [];
$p = [':d1' => $desde, ':d2' => $hasta];
foreach ($ids as $i => $tid) {
    $ph[] = ':t' . $i;
    $p[':t' . $i] = $tid;
}
$st = $pdo->prepare('DELETE FROM tec_turnos WHERE fecha BETWEEN :d1 AND :d2 AND tecnico_id IN (' . implode(',', $ph) . ')');
$st->execute($p);
$n = $st->rowCount();
tec_log($pdo, 'turno', null, 'eliminar_bloque', tec_fecha_humana($desde) . '–' . tec_fecha_humana($hasta) . ' · ' . count($ids) . ' técnicos · ' . $n . ' turnos');
return ['ok' => true, 'message' => $n . ' turnos eliminados.'];
