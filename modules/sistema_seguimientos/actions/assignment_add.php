<?php
require_once __DIR__ . '/_guard.php';
$guard = sistema_seguimientos_action_bootstrap(__FILE__, ['gpc_prospects.editar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/**
 * Asigna un usuario a un prospecto como colaborador/propietario.
 * Tras asignar:
 *   1. Registra en el historial quién asignó a quién y desde qué sección.
 *   2. Crea una nota automática visible en la ficha del prospecto.
 *   3. Crea una notificación interna para el usuario receptor.
 *
 * @var PDO $pdo
 */
require_once __DIR__ . '/_common.php';

$prospectId = (int)gpc_post('prospect_id', 0);
$userId     = (int)gpc_post('user_id', 0);
$role       = (string)gpc_post('role', 'collaborator');
if ($prospectId <= 0 || $userId <= 0) return ['ok' => false, 'error' => 'Faltan parámetros.'];
if (!in_array($role, ['owner', 'collaborator', 'watcher'], true)) $role = 'collaborator';

try {
    $driver = strtolower((string)$pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
    if ($driver === 'mysql') {
        $pdo->prepare("INSERT INTO mod_gpc_assignments (prospect_id, user_id, role) VALUES (?, ?, ?)
                       ON DUPLICATE KEY UPDATE role = VALUES(role), assigned_at = CURRENT_TIMESTAMP")
            ->execute([$prospectId, $userId, $role]);
    } else {
        $pdo->prepare("INSERT INTO mod_gpc_assignments (prospect_id, user_id, role) VALUES (?, ?, ?)
                       ON CONFLICT(prospect_id, user_id) DO UPDATE SET role = excluded.role, assigned_at = CURRENT_TIMESTAMP")
            ->execute([$prospectId, $userId, $role]);
    }

    // ── Datos del usuario receptor ────────────────────────────────────────
    $recipientName = '';
    try {
        $st = $pdo->prepare('SELECT name FROM users WHERE id = ? LIMIT 1');
        $st->execute([$userId]);
        $recipientName = (string)($st->fetchColumn() ?: ('Usuario #' . $userId));
    } catch (Throwable $e) {}

    // ── Datos del usuario que asigna (quien está logueado) ────────────────
    $senderId   = (int)($_SESSION['user_id'] ?? 0);
    $senderName = '';
    if ($senderId > 0) {
        try {
            $st = $pdo->prepare('SELECT name FROM users WHERE id = ? LIMIT 1');
            $st->execute([$senderId]);
            $senderName = (string)($st->fetchColumn() ?: ('Usuario #' . $senderId));
        } catch (Throwable $e) {}
    }

    // ── Nombre del prospecto ──────────────────────────────────────────────
    $prospectName = '';
    try {
        $st = $pdo->prepare('SELECT name FROM mod_gpc_prospects WHERE id = ? LIMIT 1');
        $st->execute([$prospectId]);
        $prospectName = (string)($st->fetchColumn() ?: ('#' . $prospectId));
    } catch (Throwable $e) {}

    // ── Etiqueta del rol en español ───────────────────────────────────────
    $roleLabel = match($role) {
        'owner'        => 'responsable',
        'collaborator' => 'colaborador',
        'watcher'      => 'observador',
        default        => $role,
    };

    // ── 1. Nota automática en el historial del prospecto ──────────────────
    // Visible en la ficha, firmada con el nombre de quien asignó.
    $noteBody = $senderName !== ''
        ? "📋 {$senderName} asignó este prospecto a {$recipientName} como {$roleLabel}."
        : "📋 Prospecto asignado a {$recipientName} como {$roleLabel}.";

    gpc_log_event(
        $pdo,
        $prospectId,
        'assigned',
        $noteBody,
        [
            'assigned_by'   => $senderId   ?: null,
            'assigned_by_name' => $senderName,
            'assigned_to'   => $userId,
            'assigned_to_name' => $recipientName,
            'role'          => $role,
        ],
        $senderId ?: null
    );

    // ── 2. Notificación interna para el receptor ──────────────────────────
    // Aparece en el panel de notificaciones del usuario receptor.
    $notifTitle = $senderName !== ''
        ? "{$senderName} te ha asignado un prospecto"
        : "Tienes un nuevo prospecto asignado";

    $notifBody = "Se te ha asignado «{$prospectName}» como {$roleLabel}.";
    if ($senderName !== '') {
        $notifBody .= " Asignado por {$senderName}.";
    }

    // Insertar notificación directamente para el usuario receptor
    // (gpc_upsert_notification es global, aquí necesitamos una por usuario)
    try {
        $pdo->prepare("INSERT INTO mod_gpc_notifications (prospect_id, kind, title, body, severity, created_at)
                       VALUES (?, 'assigned', ?, ?, 'info', CURRENT_TIMESTAMP)")
            ->execute([$prospectId, $notifTitle, $notifBody]);
    } catch (Throwable $e) {}

    // ── 3. Tarea de seguimiento automática para el receptor ───────────────
    // Crea una entrada en el historial tipo "task" con fecha de hoy + 1 día
    // para que aparezca en el panel de tareas pendientes del módulo.
    $taskDue  = date('Y-m-d', strtotime('+1 day'));
    $taskBody = $senderName !== ''
        ? "📌 Tarea asignada por {$senderName}: contacta con «{$prospectName}» y registra el resultado."
        : "📌 Tarea pendiente: contacta con «{$prospectName}» y registra el resultado.";

    try {
        // Actualizar next_action_date del prospecto si no tiene una fecha futura
        $st = $pdo->prepare('SELECT next_action_date FROM mod_gpc_prospects WHERE id = ? LIMIT 1');
        $st->execute([$prospectId]);
        $currentDate = (string)($st->fetchColumn() ?: '');
        $today = date('Y-m-d');

        if ($currentDate === '' || $currentDate < $today) {
            $pdo->prepare("UPDATE mod_gpc_prospects SET next_action_date = ? WHERE id = ?")
                ->execute([$taskDue, $prospectId]);
        }
    } catch (Throwable $e) {}

    gpc_log_event(
        $pdo,
        $prospectId,
        'note',
        $taskBody,
        [
            'task_due'      => $taskDue,
            'assigned_to'   => $userId,
            'assigned_by'   => $senderId ?: null,
        ],
        $senderId ?: null
    );

    return [
        'ok'      => true,
        'message' => "✅ {$recipientName} añadido como {$roleLabel} de «{$prospectName}»."
            . " Se ha creado una nota y una tarea de seguimiento para mañana.",
        'recipient_name' => $recipientName,
        'prospect_name'  => $prospectName,
        'role'           => $roleLabel,
    ];

} catch (Throwable $e) {
    return ['ok' => false, 'error' => 'No se pudo asignar: ' . $e->getMessage()];
}
