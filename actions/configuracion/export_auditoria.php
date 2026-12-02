<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// actions/configuracion/export_auditoria.php - Exportación CSV de eventos de auditoría

require_once __DIR__ . '/../../config.php';
if (!CRM_INSTALLED) {
    http_response_code(403);
    exit('Instalación incompleta.');
}

require_once __DIR__ . '/../../db.php';
require_once __DIR__ . '/../../auth.php';
require_once __DIR__ . '/../../src/Modulos/GestorModulos.php';

use App\Modulos\GestorModulos;

$currentUser = auth_get_current_user($pdo);
if (!$currentUser) {
    http_response_code(401);
    exit('Sesión requerida.');
}

$currentGroupId = isset($currentUser['group_id']) ? (int) $currentUser['group_id'] : null;
$gestorModulos = new GestorModulos($pdo, dirname(__DIR__, 2));
if (
    !$gestorModulos->tienePermiso('crm_core', 'configuracion_auditoria.exportar', $currentGroupId)
    && !$gestorModulos->tienePermiso('crm_core', 'configuracion_auditoria.ver', $currentGroupId)
) {
    http_response_code(403);
    exit('Permiso insuficiente.');
}

$filterActor = strtolower(trim((string) ($_GET['audit_actor'] ?? '')));
$auditScope = strtolower(trim((string) ($_GET['audit_scope'] ?? '')));
$filterEvent = trim((string) ($_GET['audit_event'] ?? ''));
$filterEventType = trim((string) ($_GET['audit_event_type'] ?? ''));
$filterResourceType = trim((string) ($_GET['audit_resource_type'] ?? ''));
$filterDateFrom = trim((string) ($_GET['audit_date_from'] ?? ''));
$filterDateTo = trim((string) ($_GET['audit_date_to'] ?? ''));
$filterLimit = (int) ($_GET['audit_limit'] ?? 1000);

if (!in_array($filterActor, ['', 'staff', 'client', 'system', 'external'], true)) {
    $filterActor = '';
}
if (!in_array($auditScope, ['', 'labs'], true)) {
    $auditScope = '';
}
if ($filterDateFrom !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $filterDateFrom)) {
    $filterDateFrom = '';
}
if ($filterDateTo !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $filterDateTo)) {
    $filterDateTo = '';
}
if ($filterLimit < 20 || $filterLimit > 5000) {
    $filterLimit = 1000;
}
if ($auditScope === 'labs' && $filterEventType === '') {
    $filterEventType = 'labs';
}

$sql = 'SELECT id, actor_type, actor_user_id, actor_client_id, actor_label, event_type, event_name, resource_type, resource_id, ip_address, user_agent, metadata, created_at FROM core_audit_log WHERE 1=1';
$params = [];

if ($filterActor !== '') {
    $sql .= ' AND actor_type = :actor_type';
    $params[':actor_type'] = $filterActor;
}
if ($filterEvent !== '') {
    $sql .= ' AND event_name LIKE :event_name';
    $params[':event_name'] = '%' . $filterEvent . '%';
}
if ($filterEventType !== '') {
    $sql .= ' AND event_type LIKE :event_type';
    $params[':event_type'] = '%' . $filterEventType . '%';
}
if ($filterResourceType !== '') {
    $sql .= ' AND resource_type LIKE :resource_type';
    $params[':resource_type'] = '%' . $filterResourceType . '%';
}
if ($filterDateFrom !== '') {
    $sql .= ' AND created_at >= :date_from';
    $params[':date_from'] = $filterDateFrom . ' 00:00:00';
}
if ($filterDateTo !== '') {
    $sql .= ' AND created_at <= :date_to';
    $params[':date_to'] = $filterDateTo . ' 23:59:59';
}

$sql .= ' ORDER BY id DESC LIMIT :limit';
$stmt = $pdo->prepare($sql);
foreach ($params as $key => $value) {
    $stmt->bindValue($key, $value);
}
$stmt->bindValue(':limit', $filterLimit, PDO::PARAM_INT);
$stmt->execute();
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

$filename = 'auditoria_' . date('Ymd_His') . '.csv';
header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');

$output = fopen('php://output', 'wb');
if ($output === false) {
    exit;
}

fwrite($output, "\xEF\xBB\xBF");
fputcsv($output, [
    'id',
    'created_at',
    'actor_type',
    'actor_user_id',
    'actor_client_id',
    'actor_label',
    'event_type',
    'event_name',
    'resource_type',
    'resource_id',
    'ip_address',
    'user_agent',
    'metadata',
], ';');

foreach ($rows as $row) {
    fputcsv($output, [
        (string) ($row['id'] ?? ''),
        (string) ($row['created_at'] ?? ''),
        (string) ($row['actor_type'] ?? ''),
        (string) ($row['actor_user_id'] ?? ''),
        (string) ($row['actor_client_id'] ?? ''),
        (string) ($row['actor_label'] ?? ''),
        (string) ($row['event_type'] ?? ''),
        (string) ($row['event_name'] ?? ''),
        (string) ($row['resource_type'] ?? ''),
        (string) ($row['resource_id'] ?? ''),
        (string) ($row['ip_address'] ?? ''),
        (string) ($row['user_agent'] ?? ''),
        (string) ($row['metadata'] ?? ''),
    ], ';');
}

fclose($output);
exit;
