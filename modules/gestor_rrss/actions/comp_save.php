<?php
// action comp_save — alta/edición de competidor de la marca activa.
require __DIR__ . '/_guard.php';
$__g = gr_action_bootstrap(['view' => 'rrss_radar', 'permission' => 'rrss_radar.gestionar', 'methods' => ['POST']]);
if (empty($__g['ok'])) { return $__g; }

require_once dirname(__DIR__) . '/includes/helpers.php';
require_once dirname(__DIR__) . '/includes/formats.php';
require_once dirname(__DIR__) . '/includes/socialapi.php';

$pdo = $pdo ?? ($GLOBALS['pdo'] ?? null);
if (!$pdo instanceof PDO) { return ['ok' => false, 'error' => 'Sin conexión de base de datos.']; }

try {
    $marca = gr_active_brand($pdo);
    if (!$marca) { return ['ok' => false, 'error' => 'No hay marca activa.']; }
    $marcaId = (int) $marca['id'];

    $id = (int) ($_POST['id'] ?? 0);
    $nombre = trim((string) ($_POST['nombre'] ?? ''));
    $plataforma = trim((string) ($_POST['plataforma'] ?? ''));
    $handle = trim((string) ($_POST['handle'] ?? ''));
    $url = trim((string) ($_POST['url'] ?? ''));

    if ($nombre === '') { return ['ok' => false, 'error' => 'El nombre del competidor es obligatorio.']; }
    if (!gr_platform($plataforma)) { return ['ok' => false, 'error' => 'Plataforma no soportada.']; }
    if ($handle !== '' && !str_starts_with($handle, '@')) { $handle = '@' . ltrim($handle, '@'); }
    if ($url !== '' && !filter_var($url, FILTER_VALIDATE_URL)) {
        return ['ok' => false, 'error' => 'La URL del perfil no es válida.'];
    }

    if ($id > 0) {
        $chk = $pdo->prepare('SELECT marca_id FROM gr_competidores WHERE id = ?');
        $chk->execute([$id]);
        $owner = $chk->fetchColumn();
        if ($owner === false) { return ['ok' => false, 'error' => 'El competidor no existe.']; }
        if ((int) $owner !== $marcaId) { return ['ok' => false, 'error' => 'Ese competidor pertenece a otra marca.']; }
        $pdo->prepare('UPDATE gr_competidores SET nombre = ?, plataforma = ?, handle = ?, url = ? WHERE id = ?')
            ->execute([$nombre, $plataforma, $handle, $url, $id]);
        return ['ok' => true, 'message' => 'Competidor actualizado.', 'id' => $id];
    }

    $pdo->prepare('INSERT INTO gr_competidores (marca_id, nombre, plataforma, handle, url, activo) VALUES (?,?,?,?,?,1)')
        ->execute([$marcaId, $nombre, $plataforma, $handle, $url]);
    $nuevoId = (int) $pdo->lastInsertId();

    // Histórico inicial para que las comparativas tengan datos desde el primer día.
    $snaps = gr_api_sync_competitors($pdo, $marcaId, 30);
    gr_evento($pdo, 'radar.competidor', $marcaId, 'Competidor añadido: ' . $nombre,
              ['plataforma' => $plataforma, 'handle' => $handle], null, 'competidor', $nuevoId);

    return ['ok' => true, 'id' => $nuevoId,
            'message' => 'Competidor añadido con ' . $snaps . ' registros de histórico.'];
} catch (Throwable $e) {
    error_log('[gestor_rrss comp_save] ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo guardar el competidor.'];
}
