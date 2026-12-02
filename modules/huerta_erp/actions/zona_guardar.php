<?php
/** Ajustes técnicos · alta/edición de zona. */
declare(strict_types=1);

require_once __DIR__ . '/_guard.php';
$g = tec_action_bootstrap(['tec_ajustes.gestionar'], ['POST']);
if (!$g['ok']) {
    return $g;
}
$pdo = ($pdo ?? null) instanceof PDO ? $pdo : ($GLOBALS['pdo'] ?? null);
require_once dirname(__DIR__) . '/includes/tec_ajustes.php';

return tec_aj_try(static function () use ($pdo): array {
    $id = (int) ($_POST['id'] ?? 0);
    $nombre = trim((string) ($_POST['nombre'] ?? ''));
    if ($nombre === '') {
        return ['ok' => false, 'error' => 'La zona necesita un nombre.'];
    }
    $cps = [];
    foreach (preg_split('/[\s,;]+/', (string) ($_POST['codigos_postales'] ?? '')) ?: [] as $c) {
        $c = trim($c);
        if ($c === '') {
            continue;
        }
        if (!preg_match('/^\d{1,5}\*?$/', $c)) {
            return ['ok' => false, 'error' => 'Código postal no válido: «' . $c . '». Usa 43001 o 432* para todos los que empiezan por 432.'];
        }
        $cps[$c] = 1;
    }
    $lat = trim((string) ($_POST['centro_lat'] ?? '')) !== '' ? tec_aj_coord((string) $_POST['centro_lat'], 90) : null;
    $lng = trim((string) ($_POST['centro_lng'] ?? '')) !== '' ? tec_aj_coord((string) $_POST['centro_lng'], 180) : null;
    if (($lat === null) !== ($lng === null)) {
        return ['ok' => false, 'error' => 'Indica latitud y longitud del centro (o ninguna).'];
    }
    $d = ['nombre' => mb_substr($nombre, 0, 120), 'color' => tec_aj_color((string) ($_POST['color'] ?? ''), '#2563eb'), 'codigos_postales' => implode(',', array_keys($cps)),
        'centro_lat' => $lat, 'centro_lng' => $lng, 'activo' => !empty($_POST['activo']) ? 1 : 0,
        'notas' => trim((string) ($_POST['notas'] ?? '')) ?: null, 'updated_at' => tec_now()];
    $id = tec_aj_guardar_fila($pdo, 'tec_zonas', $d, $id);
    return ['ok' => true, 'message' => 'Zona ' . $nombre . ' guardada.', 'id' => $id];
});
