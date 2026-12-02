<?php
declare(strict_types=1);
require_once __DIR__ . '/_guard.php';
$guard = informatica_ti_action_bootstrap(__FILE__, ['it_servicios.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}


require_once __DIR__ . '/../../../db.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$clientId = (int) ($_POST['client_id'] ?? 0);
$accessLabel = trim((string) ($_POST['access_label'] ?? ''));
$accessType = trim((string) ($_POST['access_type'] ?? 'portal'));
$targetUrl = trim((string) ($_POST['target_url'] ?? ''));
$host = trim((string) ($_POST['host'] ?? ''));
$port = (int) ($_POST['port'] ?? 0);
$username = trim((string) ($_POST['username'] ?? ''));
$openMode = trim((string) ($_POST['open_mode'] ?? 'external'));
$notes = trim((string) ($_POST['notes'] ?? ''));
$createdBy = isset($current_user_id) ? (int) $current_user_id : (int) ($_SESSION['user_id'] ?? 0);

if ($clientId <= 0 || $accessLabel === '') {
    return ['ok' => false, 'error' => 'Cliente y etiqueta son obligatorios.', 'selected_client_id' => $clientId];
}

$allowedTypes = ['portal', 'web_admin', 'rdp', 'remoto', 'ssh', 'otro'];
if (!in_array($accessType, $allowedTypes, true)) {
    $accessType = 'portal';
}

$allowedOpenModes = ['external', 'new_tab'];
if (!in_array($openMode, $allowedOpenModes, true)) {
    $openMode = 'external';
}

if ($targetUrl !== '' && !preg_match('/^https?:\/\//i', $targetUrl)) {
    return ['ok' => false, 'error' => 'La URL debe empezar por http:// o https://', 'selected_client_id' => $clientId];
}

if ($port < 0 || $port > 65535) {
    return ['ok' => false, 'error' => 'Puerto invalido.', 'selected_client_id' => $clientId];
}

try {
    $clientCheck = $pdo->prepare('SELECT id FROM clients WHERE id = :id LIMIT 1');
    $clientCheck->execute([':id' => $clientId]);
    if (!$clientCheck->fetchColumn()) {
        return ['ok' => false, 'error' => 'El cliente indicado no existe.', 'selected_client_id' => $clientId];
    }

    $nextOrderStmt = $pdo->prepare('SELECT COALESCE(MAX(sort_order), 0) + 1 FROM mod_it_quick_access WHERE client_id = :client_id');
    $nextOrderStmt->execute([':client_id' => $clientId]);
    $nextOrder = (int) ($nextOrderStmt->fetchColumn() ?: 1);

    $stmt = $pdo->prepare('
        INSERT INTO mod_it_quick_access
        (client_id, access_label, access_type, target_url, host, port, username, open_mode, sort_order, is_active, notes, created_by, created_at, updated_at)
        VALUES
        (:client_id, :access_label, :access_type, :target_url, :host, :port, :username, :open_mode, :sort_order, 1, :notes, :created_by, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
    ');
    $stmt->execute([
        ':client_id' => $clientId,
        ':access_label' => mb_substr($accessLabel, 0, 160, 'UTF-8'),
        ':access_type' => $accessType,
        ':target_url' => $targetUrl !== '' ? mb_substr($targetUrl, 0, 500, 'UTF-8') : null,
        ':host' => $host !== '' ? mb_substr($host, 0, 200, 'UTF-8') : null,
        ':port' => $port > 0 ? $port : null,
        ':username' => $username !== '' ? mb_substr($username, 0, 180, 'UTF-8') : null,
        ':open_mode' => $openMode,
        ':sort_order' => $nextOrder,
        ':notes' => $notes !== '' ? mb_substr($notes, 0, 2000, 'UTF-8') : null,
        ':created_by' => $createdBy > 0 ? $createdBy : null,
    ]);

    return ['ok' => true, 'selected_client_id' => $clientId];
} catch (Throwable $e) {
    error_log('Error it create_access: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo guardar el acceso rapido.', 'selected_client_id' => $clientId];
}

