<?php
declare(strict_types=1);

require_once __DIR__ . '/../../src/Mail/MailMonitoringService.php';

$mailThreadAssigneeOptions = [];
$mailThreadEntityOptions = [];
$mailThreadCurrentEntityLabel = '';
$mailThreadCurrentAssigneeLabel = '';
$mailThreadTicketDefaults = [
    'subject' => '',
    'department' => 'Soporte',
    'priority' => 'normal',
];

if (!isset($pdo) || !($pdo instanceof PDO)) {
    return;
}

$mailThreadId = max(0, (int) ($mailThreadDetail['id'] ?? 0));
$mailThreadSubject = trim((string) ($mailThreadDetail['subject'] ?? ''));
$mailThreadCurrentEntityType = strtolower(trim((string) ($mailThreadDetail['primary_entity_type'] ?? '')));
$mailThreadCurrentEntityId = max(0, (int) ($mailThreadDetail['primary_entity_id'] ?? 0));
$mailThreadAssignedUserId = max(0, (int) ($mailThreadDetail['assigned_user_id'] ?? 0));

$mailThreadLabelResolvers = [
    'client' => ['table' => 'clients', 'field' => 'name'],
    'prospect' => ['table' => 'prospects', 'field' => 'name'],
    'proposal' => ['table' => 'core_proposals', 'field' => 'title'],
    'budget' => ['table' => 'core_budgets', 'field' => 'title'],
    'ticket' => ['table' => 'mod_tickets', 'field' => 'subject'],
];

$mailThreadBuildEntityLabel = static function (string $type, int $id, string $label): string {
    $typeLabelMap = [
        'client' => 'Cliente',
        'prospect' => 'Prospecto',
        'proposal' => 'Propuesta',
        'budget' => 'Presupuesto',
        'ticket' => 'Ticket',
    ];
    $typeLabel = $typeLabelMap[$type] ?? ucfirst($type);
    $label = trim($label);
    if ($label === '') {
        $label = $typeLabel . ' #' . $id;
    }

    return $typeLabel . ' · ' . $label . ' · #' . $id;
};

try {
    foreach ([
        "SELECT id, name, email FROM users WHERE LOWER(COALESCE(status, 'active')) = 'active' ORDER BY name ASC LIMIT 2000",
        "SELECT id, name, email FROM users WHERE COALESCE(is_active, 1) = 1 ORDER BY name ASC LIMIT 2000",
        "SELECT id, name, email FROM users ORDER BY name ASC LIMIT 2000",
    ] as $mailThreadUsersSql) {
        try {
            $mailThreadUserStmt = $pdo->query($mailThreadUsersSql);
            $mailThreadUserRows = $mailThreadUserStmt ? ($mailThreadUserStmt->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
            if ($mailThreadUserRows === []) {
                continue;
            }
            foreach ($mailThreadUserRows as $mailThreadUserRow) {
                $mailThreadUserId = max(0, (int) ($mailThreadUserRow['id'] ?? 0));
                if ($mailThreadUserId <= 0) {
                    continue;
                }
                $mailThreadUserName = trim((string) ($mailThreadUserRow['name'] ?? ''));
                $mailThreadUserEmail = trim((string) ($mailThreadUserRow['email'] ?? ''));
                $mailThreadUserLabel = $mailThreadUserName !== '' ? $mailThreadUserName : ('Usuario #' . $mailThreadUserId);
                if ($mailThreadUserEmail !== '') {
                    $mailThreadUserLabel .= ' · ' . $mailThreadUserEmail;
                }
                $mailThreadAssigneeOptions[] = [
                    'id' => $mailThreadUserId,
                    'label' => $mailThreadUserLabel,
                ];
                if ($mailThreadAssignedUserId === $mailThreadUserId) {
                    $mailThreadCurrentAssigneeLabel = $mailThreadUserLabel;
                }
            }
            break;
        } catch (Throwable) {
            continue;
        }
    }
} catch (Throwable) {
    $mailThreadAssigneeOptions = [];
}

try {
    $mailThreadRecentEntityQueries = [
        'client' => "SELECT id, name AS label FROM clients ORDER BY id DESC LIMIT 30",
        'prospect' => "SELECT id, name AS label FROM prospects ORDER BY id DESC LIMIT 30",
        'proposal' => "SELECT id, title AS label FROM core_proposals ORDER BY id DESC LIMIT 30",
        'budget' => "SELECT id, title AS label FROM core_budgets ORDER BY id DESC LIMIT 30",
        'ticket' => "SELECT id, subject AS label FROM mod_tickets ORDER BY id DESC LIMIT 30",
    ];

    foreach ($mailThreadRecentEntityQueries as $mailThreadEntityType => $mailThreadEntitySql) {
        try {
            $mailThreadEntityStmt = $pdo->query($mailThreadEntitySql);
            $mailThreadEntityRows = $mailThreadEntityStmt ? ($mailThreadEntityStmt->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
            if ($mailThreadEntityRows === []) {
                continue;
            }
            foreach ($mailThreadEntityRows as $mailThreadEntityRow) {
                $mailThreadEntityId = max(0, (int) ($mailThreadEntityRow['id'] ?? 0));
                if ($mailThreadEntityId <= 0) {
                    continue;
                }
                $mailThreadEntityLabel = $mailThreadBuildEntityLabel(
                    $mailThreadEntityType,
                    $mailThreadEntityId,
                    (string) ($mailThreadEntityRow['label'] ?? '')
                );
                $mailThreadEntityOptions[] = [
                    'value' => $mailThreadEntityType . ':' . $mailThreadEntityId,
                    'label' => $mailThreadEntityLabel,
                ];
                if ($mailThreadCurrentEntityType === $mailThreadEntityType && $mailThreadCurrentEntityId === $mailThreadEntityId) {
                    $mailThreadCurrentEntityLabel = $mailThreadEntityLabel;
                }
            }
        } catch (Throwable) {
            continue;
        }
    }

    if ($mailThreadCurrentEntityLabel === '' && $mailThreadCurrentEntityType !== '' && $mailThreadCurrentEntityId > 0 && isset($mailThreadLabelResolvers[$mailThreadCurrentEntityType])) {
        $mailThreadResolver = $mailThreadLabelResolvers[$mailThreadCurrentEntityType];
        $mailThreadCurrentEntityStmt = $pdo->prepare(
            'SELECT id, ' . $mailThreadResolver['field'] . ' AS label FROM ' . $mailThreadResolver['table'] . ' WHERE id = :id LIMIT 1'
        );
        $mailThreadCurrentEntityStmt->execute([':id' => $mailThreadCurrentEntityId]);
        $mailThreadCurrentEntityRow = $mailThreadCurrentEntityStmt->fetch(PDO::FETCH_ASSOC) ?: null;
        if (is_array($mailThreadCurrentEntityRow)) {
            $mailThreadCurrentEntityLabel = $mailThreadBuildEntityLabel(
                $mailThreadCurrentEntityType,
                $mailThreadCurrentEntityId,
                (string) ($mailThreadCurrentEntityRow['label'] ?? '')
            );
            $mailThreadCurrentEntityValue = $mailThreadCurrentEntityType . ':' . $mailThreadCurrentEntityId;
            $mailThreadOptionExists = false;
            foreach ($mailThreadEntityOptions as $mailThreadExistingOption) {
                if ((string) ($mailThreadExistingOption['value'] ?? '') === $mailThreadCurrentEntityValue) {
                    $mailThreadOptionExists = true;
                    break;
                }
            }
            if (!$mailThreadOptionExists) {
                array_unshift($mailThreadEntityOptions, [
                    'value' => $mailThreadCurrentEntityValue,
                    'label' => $mailThreadCurrentEntityLabel,
                ]);
            }
        }
    }
} catch (Throwable) {
    $mailThreadEntityOptions = [];
}

if ($mailThreadCurrentEntityLabel === '' && $mailThreadCurrentEntityType !== '' && $mailThreadCurrentEntityId > 0) {
    $mailThreadCurrentEntityLabel = $mailThreadBuildEntityLabel($mailThreadCurrentEntityType, $mailThreadCurrentEntityId, '');
}
if ($mailThreadCurrentAssigneeLabel === '' && $mailThreadAssignedUserId > 0) {
    $mailThreadCurrentAssigneeLabel = 'Usuario #' . $mailThreadAssignedUserId;
}

$mailThreadLatestInboundContact = null;
try {
    $mailThreadMonitoringService = new \App\Mail\MailMonitoringService($pdo);
    $mailThreadLatestInboundContact = $mailThreadId > 0 ? $mailThreadMonitoringService->getLatestInboundContact($mailThreadId) : null;
} catch (Throwable) {
    $mailThreadLatestInboundContact = null;
}

$mailThreadTicketDefaults['subject'] = $mailThreadSubject !== '' ? $mailThreadSubject : 'Nuevo ticket desde correo';
try {
    $mailThreadDepartmentStmt = $pdo->prepare("SELECT value FROM settings WHERE `key` = 'imap_ticket_department' LIMIT 1");
    $mailThreadDepartmentStmt->execute();
    $mailThreadDepartment = trim((string) ($mailThreadDepartmentStmt->fetchColumn() ?: ''));
    if ($mailThreadDepartment !== '') {
        $mailThreadTicketDefaults['department'] = $mailThreadDepartment;
    }
} catch (Throwable) {
}
try {
    $mailThreadPriorityStmt = $pdo->prepare("SELECT value FROM settings WHERE `key` = 'imap_ticket_priority' LIMIT 1");
    $mailThreadPriorityStmt->execute();
    $mailThreadPriority = strtolower(trim((string) ($mailThreadPriorityStmt->fetchColumn() ?: '')));
    if ($mailThreadPriority !== '') {
        $mailThreadTicketDefaults['priority'] = $mailThreadPriority;
    }
} catch (Throwable) {
}

if (!is_array($mailThreadLatestInboundContact)) {
    $mailThreadLatestInboundContact = [];
}
