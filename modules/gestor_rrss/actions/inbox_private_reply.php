<?php
// gestor_rrss/actions/inbox_private_reply.php — Responde EN PRIVADO a un
// comentario (solo comentarios de plataformas con capacidad de DMs): guarda la
// respuesta con prefijo "[privado] " y marca la interacción como respondida.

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
    if ($texto === '') { return ['ok' => false, 'error' => 'Escribe el texto de la respuesta.']; }

    $st = $pdo->prepare('SELECT i.*, c.capacidades_json AS cta_caps FROM gr_interacciones i
                         LEFT JOIN gr_cuentas c ON c.id = i.cuenta_id WHERE i.id = ?');
    $st->execute([$id]);
    $it = $st->fetch(PDO::FETCH_ASSOC);
    if (!$it || (int) $it['marca_id'] !== (int) $marca['id']) {
        return ['ok' => false, 'error' => 'Interacción no encontrada en la marca activa.'];
    }
    if ($it['tipo'] !== 'comentario') {
        return ['ok' => false, 'error' => 'La respuesta privada solo está disponible para comentarios.'];
    }
    $caps = gr_json_dec($it['cta_caps'] ?? '[]');
    if (!$caps) { $caps = gr_platform((string) $it['plataforma'])['capacidades'] ?? []; }
    if (!in_array('dms', $caps, true)) {
        return ['ok' => false, 'error' => 'Esta plataforma no admite mensajes directos: responde públicamente.'];
    }

    gr_api_call($pdo, 'POST', '/interactions/' . ($it['api_id'] ?: $id) . '/private-reply', ['text' => $texto]);

    $pdo->prepare("UPDATE gr_interacciones SET respuesta = ?, respondido_por = ?, respondido_at = CURRENT_TIMESTAMP,
                   estado = 'respondida' WHERE id = ?")
        ->execute(['[privado] ' . $texto, gr_current_user_id(), $id]);

    gr_evento($pdo, 'inbox.respuesta', (int) $marca['id'],
              'Respuesta privada a ' . ($it['autor'] ?? 'usuario') . ' (comentario)',
              ['interaccion_id' => $id, 'texto' => $texto, 'privada' => true],
              $it['cuenta_id'] !== null ? (int) $it['cuenta_id'] : null, 'interaccion', $id);

    return ['ok' => true, 'id' => $id,
            'message' => 'Respuesta privada enviada a ' . ($it['autor'] ?? 'usuario') . ' por mensaje directo.'];
} catch (Throwable $e) {
    error_log('[gestor_rrss inbox_private_reply] ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo enviar la respuesta privada: ' . $e->getMessage()];
}
