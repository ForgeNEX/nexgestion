<?php
/** Mi jornada · visita a una orden de reformas. */
declare(strict_types=1);

require_once __DIR__ . '/_guard.php';
$g = tec_action_bootstrap(['tec_mi_jornada.ver'], ['POST']);
if (!$g['ok']) {
    return $g;
}
$pdo = ($pdo ?? null) instanceof PDO ? $pdo : ($GLOBALS['pdo'] ?? null);
require_once dirname(__DIR__) . '/includes/tec_mi_jornada.php';

return tec_mj_try(static function () use ($pdo): array {
    $tec = tec_mj_tecnico($pdo);
    $o = tec_mj_orden_propia($pdo, (int) $tec['id'], (int) ($_POST['orden_id'] ?? 0));
    if ((string) $o['linea'] !== 'reformas') {
        return ['ok' => false, 'error' => 'El parte de visita es para órdenes de reformas.'];
    }
    $ini = tec_time((string) ($_POST['hora_inicio'] ?? ''));
    $fin = tec_time((string) ($_POST['hora_fin'] ?? ''));
    if ($ini === '') {
        return ['ok' => false, 'error' => 'Indica la hora de llegada.'];
    }
    $horas = 0.0;
    if ($fin !== '') {
        $min = ((int) substr($fin, 0, 2) * 60 + (int) substr($fin, 3, 2)) - ((int) substr($ini, 0, 2) * 60 + (int) substr($ini, 3, 2));
        if ($min <= 0) {
            return ['ok' => false, 'error' => 'La hora de salida debe ser posterior a la de llegada.'];
        }
        $horas = round($min / 60, 2);
    }
    $res = (string) ($_POST['resultado'] ?? '');
    if ($res !== '' && !array_key_exists($res, tec_visita_resultados())) {
        return ['ok' => false, 'error' => 'Resultado no válido.'];
    }
    $lat = (float) str_replace(',', '.', (string) ($_POST['lat'] ?? '0'));
    $lng = (float) str_replace(',', '.', (string) ($_POST['lng'] ?? '0'));
    $pdo->prepare('INSERT INTO tec_orden_visitas (orden_id, tecnico_id, fecha, hora_inicio, hora_fin, horas, resultado, lat, lng, notas, created_by, created_at)
        VALUES (:o, :t, :f, :hi, :hf, :h, :r, :la, :ln, :n, :by, :c)')
        ->execute([':o' => (int) $o['id'], ':t' => (int) $tec['id'], ':f' => tec_today(), ':hi' => $ini, ':hf' => $fin !== '' ? $fin : null, ':h' => $horas,
            ':r' => $res !== '' ? $res : null, ':la' => $lat != 0.0 ? $lat : null, ':ln' => $lng != 0.0 ? $lng : null,
            ':n' => trim((string) ($_POST['notas'] ?? '')) !== '' ? mb_substr(trim((string) $_POST['notas']), 0, 2000) : null, ':by' => tec_user_id() ?: null, ':c' => tec_now()]);
    $vid = (int) $pdo->lastInsertId();
    if (empty($o['contactado_at'])) {
        $pdo->prepare('UPDATE tec_ordenes SET contactado_at = :c WHERE id = :id')->execute([':c' => tec_now(), ':id' => (int) $o['id']]);
    }
    tec_orden_recalcular($pdo, (int) $o['id']);
    tec_log($pdo, 'orden', (int) $o['id'], 'app_visita', 'visita ' . $vid, (int) $tec['id']);
    return ['ok' => true, 'message' => 'Visita guardada' . ($horas > 0 ? ' (' . tec_fmt_num($horas) . ' h).' : '.')];
});
