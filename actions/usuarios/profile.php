<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

require_once __DIR__ . '/../../db.php';
require_once __DIR__ . '/../../auth.php';
require_once __DIR__ . '/../../helpers.php';

header('Content-Type: application/json; charset=UTF-8');

$currentUser = auth_get_current_user($pdo);
if (!$currentUser) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'Sesión no válida.'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

$userId = isset($_GET['id']) ? (int) $_GET['id'] : 0;
if ($userId <= 0) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Usuario inválido.'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

$driver = strtolower((string) DB_DRIVER);
$dateExpr = static function (string $column) use ($driver): string {
    return $driver === 'sqlite' ? "date($column)" : "DATE($column)";
};

try {
    $stmtUser = $pdo->prepare("
        SELECT u.id, u.name, u.email, u.document_id, u.address, u.department, u.sex, u.status, u.created_at, u.avatar_style, u.avatar_seed, u.group_id, g.name AS group_name
        FROM users u
        LEFT JOIN groups g ON g.id = u.group_id
        WHERE u.id = :id
        LIMIT 1
    ");
    $stmtUser->execute([':id' => $userId]);
    $user = $stmtUser->fetch(PDO::FETCH_ASSOC);
    if (!$user) {
        http_response_code(404);
        echo json_encode(['ok' => false, 'error' => 'Usuario no encontrado.'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    $activityCounters = [
        'tasks_created' => 0,
        'notes_created' => 0,
        'calendar_events_created' => 0,
        'tickets_created' => 0,
        'ticket_replies' => 0,
        'interactions_logged' => 0,
        'client_notes' => 0,
    ];

    $heatSeries = [];
    $history = [];
    $timeline = [];

    $unions = [];
    if (table_exists($pdo, DB_DRIVER, 'tasks') && column_exists($pdo, DB_DRIVER, 'tasks', 'created_by_user_id')) {
        $d = $dateExpr('created_at');
        $unions[] = "SELECT $d AS day_key, COUNT(*) AS total FROM tasks WHERE created_by_user_id = " . (int) $userId . " GROUP BY $d";
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM tasks WHERE created_by_user_id = :user_id");
        $stmt->execute([':user_id' => $userId]);
        $activityCounters['tasks_created'] = (int) $stmt->fetchColumn();
        $history[] = [
            'kind' => 'Tareas',
            'description' => 'Creó tareas',
            'count' => $activityCounters['tasks_created'],
        ];
        try {
            $taskTitleCol = column_exists($pdo, DB_DRIVER, 'tasks', 'title') ? 'title' : 'id';
            $stmt = $pdo->prepare("SELECT created_at, {$taskTitleCol} AS item_title FROM tasks WHERE created_by_user_id = :user_id ORDER BY created_at DESC LIMIT 15");
            $stmt->execute([':user_id' => $userId]);
            foreach (($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []) as $it) {
                $timeline[] = ['at' => (string) ($it['created_at'] ?? ''), 'kind' => 'Tarea', 'title' => (string) ($it['item_title'] ?? 'Nueva tarea')];
            }
        } catch (Throwable $e) {}
    }

    if (table_exists($pdo, DB_DRIVER, 'core_notes') && column_exists($pdo, DB_DRIVER, 'core_notes', 'created_by_user_id')) {
        $d = $dateExpr('created_at');
        $unions[] = "SELECT $d AS day_key, COUNT(*) AS total FROM core_notes WHERE created_by_user_id = " . (int) $userId . " GROUP BY $d";
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM core_notes WHERE created_by_user_id = :user_id");
        $stmt->execute([':user_id' => $userId]);
        $activityCounters['notes_created'] = (int) $stmt->fetchColumn();
        $history[] = [
            'kind' => 'Notas',
            'description' => 'Creó notas',
            'count' => $activityCounters['notes_created'],
        ];
        try {
            $noteTitleCol = column_exists($pdo, DB_DRIVER, 'core_notes', 'title') ? 'title' : (column_exists($pdo, DB_DRIVER, 'core_notes', 'content') ? 'content' : 'id');
            $stmt = $pdo->prepare("SELECT created_at, {$noteTitleCol} AS item_title FROM core_notes WHERE created_by_user_id = :user_id ORDER BY created_at DESC LIMIT 15");
            $stmt->execute([':user_id' => $userId]);
            foreach (($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []) as $it) {
                $raw = trim((string) ($it['item_title'] ?? ''));
                $title = $raw !== '' ? (function_exists('mb_substr') ? mb_substr($raw, 0, 72) : substr($raw, 0, 72)) : 'Nueva nota';
                $timeline[] = ['at' => (string) ($it['created_at'] ?? ''), 'kind' => 'Nota', 'title' => $title];
            }
        } catch (Throwable $e) {}
    }

    if (table_exists($pdo, DB_DRIVER, 'core_calendar_events') && column_exists($pdo, DB_DRIVER, 'core_calendar_events', 'owner_user_id')) {
        $d = $dateExpr('created_at');
        $unions[] = "SELECT $d AS day_key, COUNT(*) AS total FROM core_calendar_events WHERE owner_user_id = " . (int) $userId . " GROUP BY $d";
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM core_calendar_events WHERE owner_user_id = :user_id");
        $stmt->execute([':user_id' => $userId]);
        $activityCounters['calendar_events_created'] = (int) $stmt->fetchColumn();
        $history[] = [
            'kind' => 'Calendario',
            'description' => 'Creó eventos',
            'count' => $activityCounters['calendar_events_created'],
        ];
        try {
            $eventTitleCol = column_exists($pdo, DB_DRIVER, 'core_calendar_events', 'title') ? 'title' : 'id';
            $stmt = $pdo->prepare("SELECT created_at, {$eventTitleCol} AS item_title FROM core_calendar_events WHERE owner_user_id = :user_id ORDER BY created_at DESC LIMIT 15");
            $stmt->execute([':user_id' => $userId]);
            foreach (($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []) as $it) {
                $timeline[] = ['at' => (string) ($it['created_at'] ?? ''), 'kind' => 'Evento', 'title' => (string) ($it['item_title'] ?? 'Nuevo evento')];
            }
        } catch (Throwable $e) {}
    }

    if (table_exists($pdo, DB_DRIVER, 'mod_tickets') && column_exists($pdo, DB_DRIVER, 'mod_tickets', 'created_by_user_id')) {
        $d = $dateExpr('created_at');
        $unions[] = "SELECT $d AS day_key, COUNT(*) AS total FROM mod_tickets WHERE created_by_user_id = " . (int) $userId . " GROUP BY $d";
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM mod_tickets WHERE created_by_user_id = :user_id");
        $stmt->execute([':user_id' => $userId]);
        $activityCounters['tickets_created'] = (int) $stmt->fetchColumn();
        $history[] = [
            'kind' => 'Tickets',
            'description' => 'Creó tickets',
            'count' => $activityCounters['tickets_created'],
        ];
        try {
            $ticketTitleCol = column_exists($pdo, DB_DRIVER, 'mod_tickets', 'subject') ? 'subject' : 'id';
            $stmt = $pdo->prepare("SELECT created_at, {$ticketTitleCol} AS item_title FROM mod_tickets WHERE created_by_user_id = :user_id ORDER BY created_at DESC LIMIT 15");
            $stmt->execute([':user_id' => $userId]);
            foreach (($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []) as $it) {
                $timeline[] = ['at' => (string) ($it['created_at'] ?? ''), 'kind' => 'Ticket', 'title' => (string) ($it['item_title'] ?? 'Nuevo ticket')];
            }
        } catch (Throwable $e) {}
    }

    if (table_exists($pdo, DB_DRIVER, 'mod_ticket_messages') && column_exists($pdo, DB_DRIVER, 'mod_ticket_messages', 'user_id')) {
        $d = $dateExpr('created_at');
        $unions[] = "SELECT $d AS day_key, COUNT(*) AS total FROM mod_ticket_messages WHERE user_id = " . (int) $userId . " GROUP BY $d";
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM mod_ticket_messages WHERE user_id = :user_id");
        $stmt->execute([':user_id' => $userId]);
        $activityCounters['ticket_replies'] = (int) $stmt->fetchColumn();
        $history[] = [
            'kind' => 'Tickets',
            'description' => 'Respondió mensajes de tickets',
            'count' => $activityCounters['ticket_replies'],
        ];
        try {
            $messageCol = column_exists($pdo, DB_DRIVER, 'mod_ticket_messages', 'message') ? 'message' : 'id';
            $stmt = $pdo->prepare("SELECT created_at, {$messageCol} AS item_title FROM mod_ticket_messages WHERE user_id = :user_id ORDER BY created_at DESC LIMIT 15");
            $stmt->execute([':user_id' => $userId]);
            foreach (($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []) as $it) {
                $raw = trim((string) ($it['item_title'] ?? ''));
                $title = $raw !== '' ? (function_exists('mb_substr') ? mb_substr($raw, 0, 72) : substr($raw, 0, 72)) : 'Respuesta de ticket';
                $timeline[] = ['at' => (string) ($it['created_at'] ?? ''), 'kind' => 'Respuesta', 'title' => $title];
            }
        } catch (Throwable $e) {}
    }

    if (table_exists($pdo, DB_DRIVER, 'crm_interactions') && column_exists($pdo, DB_DRIVER, 'crm_interactions', 'created_by_user_id')) {
        $d = $dateExpr('created_at');
        $unions[] = "SELECT $d AS day_key, COUNT(*) AS total FROM crm_interactions WHERE created_by_user_id = " . (int) $userId . " GROUP BY $d";
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM crm_interactions WHERE created_by_user_id = :user_id");
        $stmt->execute([':user_id' => $userId]);
        $activityCounters['interactions_logged'] = (int) $stmt->fetchColumn();
        $history[] = [
            'kind' => 'Interacciones',
            'description' => 'Registró interacciones CRM',
            'count' => $activityCounters['interactions_logged'],
        ];
        try {
            $interactionTitleCol = column_exists($pdo, DB_DRIVER, 'crm_interactions', 'summary')
                ? 'summary'
                : (column_exists($pdo, DB_DRIVER, 'crm_interactions', 'title') ? 'title' : 'id');
            $stmt = $pdo->prepare("SELECT created_at, {$interactionTitleCol} AS item_title FROM crm_interactions WHERE created_by_user_id = :user_id ORDER BY created_at DESC LIMIT 15");
            $stmt->execute([':user_id' => $userId]);
            foreach (($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []) as $it) {
                $raw = trim((string) ($it['item_title'] ?? ''));
                $title = $raw !== '' ? (function_exists('mb_substr') ? mb_substr($raw, 0, 72) : substr($raw, 0, 72)) : 'Interacción CRM';
                $timeline[] = ['at' => (string) ($it['created_at'] ?? ''), 'kind' => 'Interacción', 'title' => $title];
            }
        } catch (Throwable $e) {}
    }

    if (table_exists($pdo, DB_DRIVER, 'client_notes') && column_exists($pdo, DB_DRIVER, 'client_notes', 'user_id')) {
        $d = $dateExpr('created_at');
        $unions[] = "SELECT $d AS day_key, COUNT(*) AS total FROM client_notes WHERE user_id = " . (int) $userId . " GROUP BY $d";
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM client_notes WHERE user_id = :user_id");
        $stmt->execute([':user_id' => $userId]);
        $activityCounters['client_notes'] = (int) $stmt->fetchColumn();
        $history[] = [
            'kind' => 'Clientes',
            'description' => 'Añadió notas de clientes',
            'count' => $activityCounters['client_notes'],
        ];
        try {
            $clientNoteCol = column_exists($pdo, DB_DRIVER, 'client_notes', 'note') ? 'note' : 'id';
            $stmt = $pdo->prepare("SELECT created_at, {$clientNoteCol} AS item_title FROM client_notes WHERE user_id = :user_id ORDER BY created_at DESC LIMIT 15");
            $stmt->execute([':user_id' => $userId]);
            foreach (($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []) as $it) {
                $raw = trim((string) ($it['item_title'] ?? ''));
                $title = $raw !== '' ? (function_exists('mb_substr') ? mb_substr($raw, 0, 72) : substr($raw, 0, 72)) : 'Nota de cliente';
                $timeline[] = ['at' => (string) ($it['created_at'] ?? ''), 'kind' => 'Nota cliente', 'title' => $title];
            }
        } catch (Throwable $e) {}
    }

    if (!empty($unions)) {
        $sqlHeat = 'SELECT day_key, SUM(total) AS total FROM (' . implode(' UNION ALL ', $unions) . ') t GROUP BY day_key ORDER BY day_key ASC';
        $stmtHeat = $pdo->query($sqlHeat);
        foreach (($stmtHeat->fetchAll(PDO::FETCH_ASSOC) ?: []) as $row) {
            $day = (string) ($row['day_key'] ?? '');
            $total = (int) ($row['total'] ?? 0);
            if ($day !== '' && $total > 0) {
                $heatSeries[] = ['date' => $day, 'value' => $total];
            }
        }
    }

    $activityScore = array_sum($activityCounters);
    usort($timeline, static function (array $a, array $b): int {
        return strcmp((string) ($b['at'] ?? ''), (string) ($a['at'] ?? ''));
    });
    $timeline = array_slice($timeline, 0, 30);

    echo json_encode([
        'ok' => true,
        'user' => [
            'id' => (int) ($user['id'] ?? 0),
            'name' => (string) ($user['name'] ?? ''),
            'email' => (string) ($user['email'] ?? ''),
            'document_id' => (string) ($user['document_id'] ?? ''),
            'address' => (string) ($user['address'] ?? ''),
            'department' => (string) ($user['department'] ?? ''),
            'sex' => strtolower(trim((string) ($user['sex'] ?? ''))) ?: '',
            'sex_label' => match (strtolower(trim((string) ($user['sex'] ?? '')))) {
                'female', 'mujer', 'f' => 'Mujer',
                'male', 'hombre', 'm' => 'Hombre',
                'other', 'otro', 'o' => 'Otro',
                'unspecified' => 'Prefiero no indicarlo',
                default => 'No especificado',
            },
            'status' => (string) ($user['status'] ?? 'active'),
            'created_at' => (string) ($user['created_at'] ?? ''),
            'group_id' => (int) ($user['group_id'] ?? 0),
            'group_name' => (string) ($user['group_name'] ?? 'Sin grupo'),
            'avatar_style' => (string) ($user['avatar_style'] ?? ''),
            'avatar_seed' => (string) ($user['avatar_seed'] ?? ''),
        ],
        'activity' => [
            'score' => $activityScore,
            'counters' => $activityCounters,
            'heatmap' => $heatSeries,
            'history' => $history,
            'timeline' => $timeline,
        ],
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} catch (Throwable $e) {
    http_response_code(500);
    error_log('usuarios/profile.php: ' . $e->getMessage());
    echo json_encode(['ok' => false, 'error' => 'No se pudo cargar el perfil del usuario.'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}
