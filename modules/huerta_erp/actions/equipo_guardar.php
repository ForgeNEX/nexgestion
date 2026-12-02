<?php
/**
 * Alta o edición de datos de un equipo serializado. POST.
 * Edición: id, numero_serie, mac, articulo_id, notas (no cambia estado ni ubicación: eso es equipo_mover).
 * Alta: sin id → articulo_id, numero_serie, mac, almacen_id (principal por defecto), notas.
 */
declare(strict_types=1);
require_once __DIR__ . '/_guard.php';
$g = tec_action_bootstrap(['tec_equipos.gestionar'], ['POST']);
if (!$g['ok']) {
    return $g;
}
$pdo = ($pdo ?? null) instanceof PDO ? $pdo : ($GLOBALS['pdo'] ?? null);
require_once dirname(__DIR__) . '/includes/tec_almacen.php';

$in = static fn(string $k): string => trim((string) ($_POST[$k] ?? ''));
$id = (int) ($_POST['id'] ?? 0);
$serie = mb_strtoupper(preg_replace('/\s+/', '', $in('numero_serie')) ?? '');
$mac = mb_strtoupper($in('mac'));
if ($serie === '') {
    return ['ok' => false, 'error' => 'El nº de serie es obligatorio.'];
}
try {
    if ($id <= 0) {
        $nid = tec_equipo_alta($pdo, (int) ($_POST['articulo_id'] ?? 0), $serie, (int) ($_POST['almacen_id'] ?? 0) ?: null,
            ['mac' => $mac, 'notas_equipo' => $in('notas'), 'notas' => 'Alta manual']);
        return ['ok' => true, 'message' => 'Equipo ' . $serie . ' dado de alta.', 'id' => $nid];
    }
    $e = tec_equipo($pdo, $id);
    if (!$e) {
        return ['ok' => false, 'error' => 'El equipo no existe.'];
    }
    $otro = tec_equipo_por_serie($pdo, $serie);
    if ($otro && (int) $otro['id'] !== $id) {
        return ['ok' => false, 'error' => 'Ya existe otro equipo con el nº de serie ' . $serie . '.'];
    }
    $artId = (int) ($_POST['articulo_id'] ?? 0) ?: (int) $e['articulo_id'];
    $art = tec_articulo($pdo, $artId);
    if (!$art || (int) $art['serializado'] !== 1) {
        return ['ok' => false, 'error' => 'El artículo debe ser serializado.'];
    }
    $pdo->prepare('UPDATE tec_equipos SET numero_serie = :s, mac = :m, articulo_id = :a, notas = :n, updated_at = :u WHERE id = :id')
        ->execute([':s' => mb_substr($serie, 0, 120), ':m' => $mac !== '' ? mb_substr($mac, 0, 40) : null, ':a' => $artId,
            ':n' => $in('notas') !== '' ? $in('notas') : null, ':u' => tec_now(), ':id' => $id]);
    if ($serie !== (string) $e['numero_serie']) {
        tec_log($pdo, 'equipo', $id, 'corregir_serie', $e['numero_serie'] . ' → ' . $serie);
    }
} catch (InvalidArgumentException | RuntimeException $ex) {
    return ['ok' => false, 'error' => $ex->getMessage()];
}
return ['ok' => true, 'message' => 'Equipo actualizado.', 'id' => $id];
