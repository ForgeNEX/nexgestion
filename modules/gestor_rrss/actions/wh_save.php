<?php
// action wh_save — alta/edición de webhook saliente (agencia o marca activa).
require __DIR__ . '/_guard.php';
$__g = gr_action_bootstrap(['view' => 'rrss_automatizacion', 'permission' => 'rrss_automatizacion.gestionar', 'methods' => ['POST']]);
if (empty($__g['ok'])) { return $__g; }

require_once dirname(__DIR__) . '/includes/helpers.php';

$pdo = $pdo ?? ($GLOBALS['pdo'] ?? null);
if (!$pdo instanceof PDO) { return ['ok' => false, 'error' => 'Sin conexión de base de datos.']; }

try {
    $id = (int) ($_POST['id'] ?? 0);
    $nombre = trim((string) ($_POST['nombre'] ?? ''));
    $url = trim((string) ($_POST['url'] ?? ''));
    $secreto = trim((string) ($_POST['secreto'] ?? ''));
    $ambito = (string) ($_POST['ambito'] ?? 'agencia');
    $eventos = array_values(array_filter(array_map('strval', (array) ($_POST['eventos'] ?? []))));

    if ($nombre === '') { return ['ok' => false, 'error' => 'El nombre del webhook es obligatorio.']; }
    if (!filter_var($url, FILTER_VALIDATE_URL) || !preg_match('#^https?://#i', $url)) {
        return ['ok' => false, 'error' => 'La URL debe ser http(s) válida.'];
    }

    $marcaId = null;
    if ($ambito === 'marca') {
        $marca = gr_active_brand($pdo);
        if (!$marca) { return ['ok' => false, 'error' => 'No hay marca activa para acotar el webhook.']; }
        $marcaId = (int) $marca['id'];
    }

    if ($id > 0) {
        $chk = $pdo->prepare('SELECT marca_id FROM gr_webhooks WHERE id = ?');
        $chk->execute([$id]);
        $row = $chk->fetch(PDO::FETCH_ASSOC);
        if (!$row) { return ['ok' => false, 'error' => 'El webhook no existe.']; }
        // Aislamiento: un webhook de otra marca no se puede tocar desde esta.
        if ($row['marca_id'] !== null && !gr_brand_allowed($pdo, (int) $row['marca_id'])) {
            return ['ok' => false, 'error' => 'Ese webhook pertenece a otra marca.'];
        }
        $pdo->prepare('UPDATE gr_webhooks SET nombre = ?, url = ?, secreto = ?, eventos_json = ?, marca_id = ? WHERE id = ?')
            ->execute([$nombre, $url, $secreto !== '' ? $secreto : null, gr_json_enc($eventos), $marcaId, $id]);
        return ['ok' => true, 'id' => $id, 'message' => 'Webhook actualizado.'];
    }

    $pdo->prepare('INSERT INTO gr_webhooks (marca_id, nombre, url, eventos_json, secreto, activo) VALUES (?,?,?,?,?,1)')
        ->execute([$marcaId, $nombre, $url, gr_json_enc($eventos), $secreto !== '' ? $secreto : null]);

    return ['ok' => true, 'id' => (int) $pdo->lastInsertId(),
            'message' => 'Webhook creado' . ($eventos ? ' con ' . count($eventos) . ' eventos suscritos.' : ' (todos los eventos).')];
} catch (Throwable $e) {
    error_log('[gestor_rrss wh_save] ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo guardar el webhook.'];
}
