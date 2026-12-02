<?php
declare(strict_types=1);
require_once __DIR__ . '/_guard.php';
$guard = informatica_ti_action_bootstrap(__FILE__, ['it_credenciales.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}


require_once __DIR__ . '/../../../db.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$clientId = (int) ($_POST['client_id'] ?? 0);
$label = trim((string) ($_POST['credential_label'] ?? ''));
$type = trim((string) ($_POST['credential_type'] ?? 'otro'));
$username = trim((string) ($_POST['username'] ?? ''));
$secret = trim((string) ($_POST['secret_value'] ?? ''));
$accessUrl = trim((string) ($_POST['access_url'] ?? ''));
$notes = trim((string) ($_POST['notes'] ?? ''));
$createdBy = isset($current_user_id) ? (int) $current_user_id : (int) ($_SESSION['user_id'] ?? 0);

if ($clientId <= 0 || $label === '') {
    return ['ok' => false, 'error' => 'Cliente y etiqueta son obligatorios.', 'selected_client_id' => $clientId];
}

$allowedTypes = ['equipo', 'router', 'url', 'rdp', 'ssh', 'otro'];
if (!in_array($type, $allowedTypes, true)) {
    $type = 'otro';
}

if ($accessUrl !== '' && !preg_match('/^https?:\/\//i', $accessUrl)) {
    return ['ok' => false, 'error' => 'La URL debe empezar por http:// o https://', 'selected_client_id' => $clientId];
}

try {
    $clientCheck = $pdo->prepare('SELECT id FROM clients WHERE id = :id LIMIT 1');
    $clientCheck->execute([':id' => $clientId]);
    if (!$clientCheck->fetchColumn()) {
        return ['ok' => false, 'error' => 'El cliente indicado no existe.', 'selected_client_id' => $clientId];
    }

    $stmt = $pdo->prepare('
        INSERT INTO mod_it_credentials
        (client_id, credential_label, credential_type, username, secret_value, access_url, notes, is_active, created_by, created_at, updated_at)
        VALUES
        (:client_id, :credential_label, :credential_type, :username, :secret_value, :access_url, :notes, 1, :created_by, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
    ');
    $stmt->execute([
        ':client_id' => $clientId,
        ':credential_label' => mb_substr($label, 0, 180, 'UTF-8'),
        ':credential_type' => $type,
        ':username' => $username !== '' ? mb_substr($username, 0, 180, 'UTF-8') : null,
        ':secret_value' => $secret !== '' ? mb_substr($secret, 0, 4000, 'UTF-8') : null,
        ':access_url' => $accessUrl !== '' ? mb_substr($accessUrl, 0, 500, 'UTF-8') : null,
        ':notes' => $notes !== '' ? mb_substr($notes, 0, 2000, 'UTF-8') : null,
        ':created_by' => $createdBy > 0 ? $createdBy : null,
    ]);

    return ['ok' => true, 'selected_client_id' => $clientId];
} catch (Throwable $e) {
    error_log('Error it create_credential: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo guardar la credencial.', 'selected_client_id' => $clientId];
}

