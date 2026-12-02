<?php
// gestor_rrss/actions/inbox_reply.php — Responde una interacción de la marca
// activa (pública; privada=1 antepone el prefijo "[privado] "). En DMs añade
// la burbuja de la marca al hilo_json. El envío por API se simula en preview.

require __DIR__ . '/_guard.php';
$__g = gr_action_bootstrap(['view' => 'rrss_inbox', 'permission' => 'rrss_inbox.editar', 'methods' => ['POST']]);
if (empty($__g['ok'])) { return $__g; }

require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/socialapi.php';

$pdo = ($GLOBALS['pdo'] ?? null) instanceof PDO ? $GLOBALS['pdo'] : ($pdo ?? null);
if (!$pdo instanceof PDO) { return ['ok' => false, 'error' => 'Base de datos no disponible.']; }

try {
    $marca = gr_active_brand($pdo);
    if (!$marca) { return ['ok' => false, 'error' => 'No hay marca activa.']; }

    $id = (int) ($_POST['id'] ?? 0);
    $texto = trim((string) ($_POST['texto'] ?? ''));
    $privada = (int) ($_POST['privada'] ?? 0) === 1;
    if ($texto === '') { return ['ok' => false, 'error' => 'Escribe el texto de la respuesta.']; }

    // Aislamiento: la interacción debe pertenecer a la marca activa.
    $st = $pdo->prepare('SELECT i.*, c.capacidades_json AS cta_caps FROM gr_interacciones i
                         LEFT JOIN gr_cuentas c ON c.id = i.cuenta_id WHERE i.id = ?');
    $st->execute([$id]);
    $it = $st->fetch(PDO::FETCH_ASSOC);
    if (!$it || (int) $it['marca_id'] !== (int) $marca['id']) {
        return ['ok' => false, 'error' => 'Interacción no encontrada en la marca activa.'];
    }

    $caps = gr_json_dec($it['cta_caps'] ?? '[]');
    if (!$caps) { $caps = gr_platform((string) $it['plataforma'])['capacidades'] ?? []; }
    $capNecesaria = ['comentario' => 'comments', 'dm' => 'dms', 'resena' => 'reviews', 'mencion' => 'comments'][$it['tipo']] ?? '';
    if ($capNecesaria === '' || !in_array($capNecesaria, $caps, true)) {
        return ['ok' => false, 'error' => 'La plataforma no permite responder a este tipo de interacción.'];
    }

    $respuesta = ($privada ? '[privado] ' : '') . $texto;

    // Envío por API (simulado en preview; con conector real delega en el core)
    gr_api_call($pdo, 'POST', '/interactions/' . ($it['api_id'] ?: $id) . '/reply', [
        'text' => $texto, 'private' => $privada,
    ]);

    $pdo->prepare("UPDATE gr_interacciones SET respuesta = ?, respondido_por = ?, respondido_at = CURRENT_TIMESTAMP,
                   estado = 'respondida' WHERE id = ?")
        ->execute([$respuesta, gr_current_user_id(), $id]);

    // DM: la respuesta también es una burbuja de la marca en el hilo
    if ($it['tipo'] === 'dm') {
        $hilo = gr_json_dec($it['hilo_json'] ?? '[]');
        if (!$hilo && $it['texto'] !== null) {
            $hilo[] = ['de' => 'cliente', 'texto' => (string) $it['texto'], 'fecha' => $it['created_at']];
        }
        $hilo[] = ['de' => 'marca', 'texto' => $texto, 'fecha' => date('Y-m-d H:i:s')];
        $pdo->prepare('UPDATE gr_interacciones SET hilo_json = ? WHERE id = ?')->execute([gr_json_enc($hilo), $id]);
    }

    gr_evento($pdo, 'inbox.respuesta', (int) $marca['id'],
              'Respuesta ' . ($privada ? 'privada ' : '') . 'a ' . ($it['autor'] ?? 'usuario') . ' (' . $it['tipo'] . ')',
              ['interaccion_id' => $id, 'texto' => $texto, 'privada' => $privada],
              $it['cuenta_id'] !== null ? (int) $it['cuenta_id'] : null, 'interaccion', $id);

    return ['ok' => true, 'id' => $id,
            'message' => $privada
                ? 'Respuesta privada enviada a ' . ($it['autor'] ?? 'usuario') . ' por mensaje directo.'
                : 'Respuesta enviada a ' . ($it['autor'] ?? 'usuario') . ' en ' . (gr_platform((string) $it['plataforma'])['nombre'] ?? $it['plataforma']) . '.'];
} catch (Throwable $e) {
    error_log('[gestor_rrss inbox_reply] ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo enviar la respuesta: ' . $e->getMessage()];
}
