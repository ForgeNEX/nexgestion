<?php

declare(strict_types=1);

function transfers_action_fail(int $status, string $message): never
{
    http_response_code($status);
    if (!headers_sent()) {
        header('Content-Type: application/json; charset=utf-8');
    }
    echo json_encode(['ok' => false, 'error' => $message], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function transfers_action_bootstrap(PDO $pdo): array
{
    $actionId = trim((string) ($_GET['action'] ?? $_POST['action'] ?? ''));
    if ($actionId === '') {
        transfers_action_fail(403, 'Acceso directo no permitido.');
    }
    $manifest = json_decode((string) file_get_contents(__DIR__ . '/../manifest.json'), true);
    if (!is_array($manifest)) {
        transfers_action_fail(500, 'Manifest del módulo no disponible.');
    }
    $caller = null;
    foreach (debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS) as $frame) {
        $frameFile = str_replace('\\', '/', (string) ($frame['file'] ?? ''));
        if (preg_match('~/modules/transfers/actions/[^/]+\.php$~', $frameFile) === 1) {
            $caller = $frameFile;
            break;
        }
    }
    if ($caller === null) {
        $caller = (string) ($_SERVER['SCRIPT_FILENAME'] ?? '');
    }
    $caller = basename($caller);
    $action = null;
    foreach ((array) ($manifest['actions'] ?? []) as $candidate) {
        if (($candidate['id'] ?? '') === $actionId || ($candidate['file'] ?? '') === $caller) {
            $action = $candidate;
            break;
        }
    }
    if (!is_array($action) || ($action['file'] ?? '') !== $caller) {
        transfers_action_fail(403, 'Acción no autorizada.');
    }
    $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
    $methods = array_map('strtoupper', (array) ($action['methods'] ?? ['GET']));
    if (!in_array($method, $methods, true)) {
        transfers_action_fail(405, 'Método no permitido.');
    }
    if (in_array($method, ['POST', 'PUT', 'PATCH', 'DELETE'], true) && !app_verify_same_origin_request()) {
        transfers_action_fail(403, 'Solicitud bloqueada por política CSRF/origen.');
    }
    $user = auth_get_current_user($pdo);
    $userId = (int) ($user['id'] ?? 0);
    if ($userId <= 0) {
        transfers_action_fail(401, 'Sesión no válida.');
    }
    $permission = trim((string) ($action['permission'] ?? ''));
    $gestor = new \App\Modulos\GestorModulos($pdo);
    if (!empty($permission) && !$gestor->tienePermiso('transfers', $permission, (int) ($user['group_id'] ?? 0))) {
        transfers_action_fail(403, 'Sin permisos para ejecutar esta acción.');
    }
    return ['ok' => true, 'user' => $user, 'user_id' => $userId, 'action' => $action];
}

function transfers_action_redirect(string $url): never
{
    if (strtolower(trim((string) ($_SERVER['HTTP_HX_REQUEST'] ?? ''))) === 'true') {
        header('HX-Redirect: ' . $url);
        exit;
    }
    header('Location: ' . $url, true, 303);
    exit;
}
