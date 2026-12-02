<?php
/** Ajustes técnicos · alta/edición de comercializadora. */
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
    $codigo = mb_strtoupper(preg_replace('/[^A-Za-z0-9_\-]/', '', (string) ($_POST['codigo'] ?? '')) ?: preg_replace('/[^A-Za-z0-9]/', '', $nombre));
    if ($nombre === '' || $codigo === '') {
        return ['ok' => false, 'error' => 'Nombre y código son obligatorios.'];
    }
    $dup = $pdo->prepare('SELECT id FROM tec_comercializadoras WHERE codigo = :c AND id <> :id');
    $dup->execute([':c' => $codigo, ':id' => $id]);
    if ($dup->fetchColumn()) {
        return ['ok' => false, 'error' => 'Ya existe otra comercializadora con el código ' . $codigo . '.'];
    }
    $pref = implode(', ', array_values(array_unique(array_filter(array_map(static fn($p) => mb_strtoupper(trim($p)), preg_split('/[\s,;]+/', (string) ($_POST['prefijos'] ?? '')) ?: [])))));
    $d = ['codigo' => mb_substr($codigo, 0, 40), 'nombre' => mb_substr($nombre, 0, 120), 'grupo' => mb_substr(trim((string) ($_POST['grupo'] ?? '')), 0, 80) ?: null,
        'color' => tec_aj_color((string) ($_POST['color'] ?? ''), '#64748b'), 'color_texto' => tec_aj_color((string) ($_POST['color_texto'] ?? ''), '#ffffff'),
        'prefijos' => mb_substr($pref, 0, 255), 'orden' => (int) ($_POST['orden'] ?? 0), 'activo' => !empty($_POST['activo']) ? 1 : 0, 'updated_at' => tec_now()];
    $id = tec_aj_guardar_fila($pdo, 'tec_comercializadoras', $d, $id);
    return ['ok' => true, 'message' => 'Comercializadora ' . $nombre . ' guardada.', 'id' => $id];
});
