<?php
// public gestor-rrss/webhook — endpoint ENTRANTE para SocialAPI.AI y flujos
// externos (n8n / Make / Zapier). Autenticación propia por firma HMAC o token
// (NO usa el guard staff). Autocontenido.
//
// Cuerpo esperado (JSON):
//   { "evento": "inbox.comentario", "marca_id": 3, "detalle": "…", "payload": {…} }
// Cabeceras: X-GR-Signature (HMAC-SHA256 del cuerpo con gr_ajustes.webhook_secret)
//            o ?token= / X-GR-Token si se configuró gr_ajustes.webhook_token.

if (!isset($pdo) || !($pdo instanceof PDO)) {
    // Bootstrap autocontenido: primero el db.php del core real (<raiz>/db.php); modules/db.php es solo un harness de preview.
    foreach ([dirname(__DIR__, 3), dirname(__DIR__, 2)] as $grBase) {
        if (is_file($grBase . '/db.php')) { require_once $grBase . '/db.php'; break; }
    }
}
require_once dirname(__DIR__) . '/includes/helpers.php';

header('Content-Type: application/json; charset=utf-8');

$grOut = static function (int $code, array $payload): void {
    http_response_code($code);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
};

if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) !== 'POST') {
    $grOut(405, ['ok' => false, 'error' => 'Método no permitido']);
    return;
}
if (!isset($pdo) || !($pdo instanceof PDO)) {
    $grOut(500, ['ok' => false, 'error' => 'Servicio no disponible']);
    return;
}

$raw = (string) file_get_contents('php://input');
if ($raw === '' || strlen($raw) > 262144) {
    $grOut(400, ['ok' => false, 'error' => 'Cuerpo vacío o demasiado grande']);
    return;
}

try {
    // ── Autenticación propia ────────────────────────────────────────────────
    $secreto = gr_setting_get($pdo, 'webhook_secret');
    $token = gr_setting_get($pdo, 'webhook_token');
    if ($secreto) {
        $firma = (string) ($_SERVER['HTTP_X_GR_SIGNATURE'] ?? '');
        if ($firma === '' || !hash_equals(hash_hmac('sha256', $raw, $secreto), $firma)) {
            $grOut(401, ['ok' => false, 'error' => 'Firma inválida']);
            return;
        }
    } elseif ($token) {
        $recibido = (string) ($_SERVER['HTTP_X_GR_TOKEN'] ?? ($_GET['token'] ?? ''));
        if (!hash_equals($token, $recibido)) {
            $grOut(401, ['ok' => false, 'error' => 'Token inválido']);
            return;
        }
    }

    $data = json_decode($raw, true);
    if (!is_array($data)) {
        $grOut(400, ['ok' => false, 'error' => 'JSON no válido']);
        return;
    }

    $evento = trim((string) ($data['evento'] ?? $data['event'] ?? ''));
    if ($evento === '' || !preg_match('/^[a-z0-9_.]{3,60}$/i', $evento)) {
        $grOut(400, ['ok' => false, 'error' => 'Campo «evento» ausente o no válido']);
        return;
    }

    // Aislamiento: la marca debe existir; si no viene, el evento queda a nivel agencia.
    $marcaId = isset($data['marca_id']) ? (int) $data['marca_id'] : 0;
    if ($marcaId > 0) {
        $chk = $pdo->prepare('SELECT id FROM gr_marcas WHERE id = ?');
        $chk->execute([$marcaId]);
        if (!$chk->fetchColumn()) {
            $grOut(404, ['ok' => false, 'error' => 'La marca indicada no existe']);
            return;
        }
    } else {
        $marcaId = 0;
    }

    $detalle = trim((string) ($data['detalle'] ?? $data['detail'] ?? 'Evento entrante'));
    $payload = is_array($data['payload'] ?? null) ? $data['payload'] : [];
    $payload['origen'] = 'webhook_entrante';

    // Interacciones entrantes: si el evento es de bandeja y trae texto, se crea la
    // interacción real para que aparezca en el inbox de esa marca.
    $creada = null;
    $tiposInbox = ['inbox.comentario' => 'comentario', 'inbox.dm' => 'dm',
                   'inbox.resena' => 'resena', 'inbox.mencion' => 'mencion'];
    if ($marcaId > 0 && isset($tiposInbox[$evento]) && !empty($payload['texto'])) {
        $tipo = $tiposInbox[$evento];
        $apiId = (string) ($payload['api_id'] ?? ('wh_' . dechex(crc32($raw))));
        $dup = $pdo->prepare('SELECT id FROM gr_interacciones WHERE api_id = ?');
        $dup->execute([$apiId]);
        if (!$dup->fetchColumn()) {
            $cuentaId = null;
            if (!empty($payload['plataforma'])) {
                $cq = $pdo->prepare('SELECT id FROM gr_cuentas WHERE marca_id = ? AND plataforma = ? LIMIT 1');
                $cq->execute([$marcaId, (string) $payload['plataforma']]);
                $cuentaId = $cq->fetchColumn() ?: null;
            }
            $rating = isset($payload['rating']) ? (int) $payload['rating'] : null;
            $sent = (string) ($payload['sentimiento'] ?? 'neutro');
            if (!in_array($sent, ['positivo', 'neutro', 'negativo'], true)) { $sent = 'neutro'; }
            $pdo->prepare("INSERT INTO gr_interacciones (marca_id, cuenta_id, plataforma, tipo, api_id, autor, texto,
                            rating, sentimiento, estado) VALUES (?,?,?,?,?,?,?,?,?,'nueva')")
                ->execute([$marcaId, $cuentaId ? (int) $cuentaId : null,
                           (string) ($payload['plataforma'] ?? 'desconocida'), $tipo, $apiId,
                           (string) ($payload['autor'] ?? 'Externo'), (string) $payload['texto'],
                           $rating, $sent]);
            $creada = (int) $pdo->lastInsertId();
            $payload['interaccion_id'] = $creada;
        }
    }

    // Registra el evento (esto reenvía a los webhooks salientes y evalúa las reglas).
    gr_evento($pdo, $evento, $marcaId > 0 ? $marcaId : null, $detalle, $payload,
              null, $creada ? 'interaccion' : null, $creada);

    $grOut(200, ['ok' => true, 'evento' => $evento, 'marca_id' => $marcaId ?: null,
                 'interaccion_id' => $creada]);
} catch (Throwable $e) {
    error_log('[gestor_rrss webhook] ' . $e->getMessage());
    $grOut(500, ['ok' => false, 'error' => 'Error interno']);
}
