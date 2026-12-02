<?php
declare(strict_types=1);
require_once __DIR__ . '/_guard.php';
$guard = informatica_ti_action_bootstrap(__FILE__, ['it_servicios.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}


require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib/services_billing.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$clientId = (int) ($_POST['client_id'] ?? 0);
$serviceName = trim((string) ($_POST['service_name'] ?? ''));
$serviceType = trim((string) ($_POST['service_type'] ?? ''));
$billingMode = trim((string) ($_POST['billing_mode'] ?? 'recurrente'));
$priceAmountRaw = trim((string) ($_POST['price_amount'] ?? ''));
$nextChargeAt = trim((string) ($_POST['next_charge_at'] ?? ''));
$startedAt = trim((string) ($_POST['started_at'] ?? ''));
$recurrenceInterval = max(1, (int) ($_POST['recurrence_interval'] ?? 1));
$recurrenceUnit = it_services_normalize_recurrence_unit((string) ($_POST['recurrence_unit'] ?? 'month'));
$status = trim((string) ($_POST['status'] ?? 'activo'));
$notes = trim((string) ($_POST['notes'] ?? ''));
$createdBy = isset($current_user_id) ? (int) $current_user_id : (int) ($_SESSION['user_id'] ?? 0);

if ($clientId <= 0 || $serviceName === '' || $serviceType === '') {
    return ['ok' => false, 'error' => 'Cliente, nombre y tipo de servicio son obligatorios.', 'selected_client_id' => $clientId];
}

$allowedBillingModes = ['recurrente', 'horas', 'urgente', 'puntual'];
if (!in_array($billingMode, $allowedBillingModes, true)) {
    $billingMode = 'recurrente';
}

$allowedStatus = ['activo', 'pausa', 'baja'];
if (!in_array($status, $allowedStatus, true)) {
    $status = 'activo';
}

$priceAmount = null;
if ($priceAmountRaw !== '') {
    $normalized = str_replace(',', '.', $priceAmountRaw);
    if (!is_numeric($normalized)) {
        return ['ok' => false, 'error' => 'Precio invalido.', 'selected_client_id' => $clientId];
    }
    $priceAmount = (float) $normalized;
}

if ($nextChargeAt !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $nextChargeAt)) {
    return ['ok' => false, 'error' => 'Fecha de cobro invalida.', 'selected_client_id' => $clientId];
}
if ($startedAt !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $startedAt)) {
    return ['ok' => false, 'error' => 'Fecha de inicio invalida.', 'selected_client_id' => $clientId];
}

try {
    it_services_ensure_schema($pdo);

    if ($startedAt === '') {
        $startedAt = (new DateTimeImmutable('today'))->format('Y-m-d');
    }
    if ($nextChargeAt === '' && $billingMode === 'recurrente') {
        $nextChargeAt = it_services_add_interval($startedAt, $recurrenceInterval, $recurrenceUnit);
    }

    $clientCheck = $pdo->prepare('SELECT id FROM clients WHERE id = :id LIMIT 1');
    $clientCheck->execute([':id' => $clientId]);
    if (!$clientCheck->fetchColumn()) {
        return ['ok' => false, 'error' => 'El cliente indicado no existe.', 'selected_client_id' => $clientId];
    }

    $stmt = $pdo->prepare('
        INSERT INTO mod_it_client_services
        (client_id, service_name, service_type, billing_mode, billing_cycle, recurrence_interval, recurrence_unit, started_at, price_amount, next_charge_at, status, notes, created_by, created_at, updated_at)
        VALUES
        (:client_id, :service_name, :service_type, :billing_mode, :billing_cycle, :recurrence_interval, :recurrence_unit, :started_at, :price_amount, :next_charge_at, :status, :notes, :created_by, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
    ');
    $stmt->execute([
        ':client_id' => $clientId,
        ':service_name' => mb_substr($serviceName, 0, 180, 'UTF-8'),
        ':service_type' => mb_substr($serviceType, 0, 80, 'UTF-8'),
        ':billing_mode' => $billingMode,
        ':billing_cycle' => null,
        ':recurrence_interval' => $recurrenceInterval,
        ':recurrence_unit' => $recurrenceUnit,
        ':started_at' => $startedAt !== '' ? $startedAt : null,
        ':price_amount' => $priceAmount,
        ':next_charge_at' => $nextChargeAt !== '' ? $nextChargeAt : null,
        ':status' => $status,
        ':notes' => $notes !== '' ? mb_substr($notes, 0, 2000, 'UTF-8') : null,
        ':created_by' => $createdBy > 0 ? $createdBy : null,
    ]);

    return ['ok' => true, 'selected_client_id' => $clientId];
} catch (Throwable $e) {
    error_log('Error it create_service: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo guardar el servicio.', 'selected_client_id' => $clientId];
}
