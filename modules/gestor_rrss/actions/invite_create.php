<?php
// gestor_rrss/actions/invite_create.php — Crea una invitación de conexión para
// que el cliente conecte sus cuentas él mismo (enlace público con token).

require __DIR__ . '/_guard.php';
$__g = gr_action_bootstrap(['view' => 'rrss_cuentas', 'permission' => 'rrss_cuentas.gestionar', 'methods' => ['POST']]);
if (empty($__g['ok'])) { return $__g; }

require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/socialapi.php';

$pdo = ($GLOBALS['pdo'] ?? null) instanceof PDO ? $GLOBALS['pdo'] : ($pdo ?? null);
if (!$pdo instanceof PDO) { return ['ok' => false, 'error' => 'Base de datos no disponible.']; }

try {
    $marca = gr_active_brand($pdo);
    if (!$marca) { return ['ok' => false, 'error' => 'No hay marca activa.']; }

    $plataformas = [];
    foreach ((array) ($_POST['plataformas'] ?? []) as $p) {
        $p = trim((string) $p);
        if (gr_platform($p) && !in_array($p, $plataformas, true)) { $plataformas[] = $p; }
    }
    if ($plataformas === []) {
        return ['ok' => false, 'error' => 'Elige al menos una plataforma para la invitación.'];
    }

    $email = trim((string) ($_POST['email'] ?? ''));
    if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return ['ok' => false, 'error' => 'El email indicado no es válido.'];
    }

    $dias = (int) ($_POST['dias'] ?? 7);
    if ($dias < 1) { $dias = 7; }
    if ($dias > 365) { $dias = 365; }

    $token = 'inv_' . gr_token(16);
    $expira = date('Y-m-d H:i:s', strtotime('+' . $dias . ' days'));

    $pdo->prepare("INSERT INTO gr_invitaciones (marca_id, plataformas_json, token, email, estado, expires_at)
                   VALUES (?, ?, ?, ?, 'activa', ?)")
        ->execute([(int) $marca['id'], gr_json_enc($plataformas), $token, $email !== '' ? $email : null, $expira]);
    $inviteId = (int) $pdo->lastInsertId();

    $url = app_public_url('gestor-rrss/invite', ['token' => $token]);

    return [
        'ok'        => true,
        'message'   => 'Invitación creada (caduca en ' . $dias . ' días).',
        'invite_id' => $inviteId,
        'token'     => $token,
        'url'       => $url,
    ];
} catch (Throwable $e) {
    error_log('[gestor_rrss invite_create] ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo crear la invitación: ' . $e->getMessage()];
}
