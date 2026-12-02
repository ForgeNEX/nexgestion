<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://www.forgenex.com | info@forgenex.com)
 */

require_once __DIR__ . '/../src/Tickets/ticket_reads.php';
require_once __DIR__ . '/../src/Tickets/ticket_message_renderer.php';

$ticketId = (int) ($_GET['id'] ?? 0);
$ticket = null;
$messages = [];
$ticketUnreadCount = 0;
$ticketTags = [];
$ticketAssignedTags = [];
$ticketContactMeta = ['entity' => '', 'id' => 0, 'label' => 'Sin ficha'];
$ticketAssignableUsers = [];
$ticketCurrentUserId = isset($current_user_id) ? (int) $current_user_id : (int) ($_SESSION['user_id'] ?? 0);

try {
    $stmt = $pdo->prepare('
        SELECT t.*,
               c.name AS client_name,
               c.email AS client_email,
               c.phone AS client_phone,
               p.name AS prospect_name,
               p.email AS prospect_email,
               p.phone AS prospect_phone,
               u.name AS owner_name,
               u.email AS owner_email
        FROM mod_tickets t
        LEFT JOIN clients c ON t.client_id = c.id
        LEFT JOIN prospects p ON p.id = t.prospect_id
        LEFT JOIN users u ON u.id = t.created_by_user_id
        WHERE t.id = :id LIMIT 1
    ');
    $stmt->execute([':id' => $ticketId]);
    $ticket = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($ticket) {
        $stmtMsgs = $pdo->prepare('
            SELECT m.*, u.name AS staff_name
            FROM mod_ticket_messages m
            LEFT JOIN users u ON m.user_id = u.id
            WHERE m.ticket_id = :ticket_id
            ORDER BY m.created_at ASC
        ');
        $stmtMsgs->execute([':ticket_id' => $ticketId]);
        $messages = $stmtMsgs->fetchAll(PDO::FETCH_ASSOC);
    }
} catch (Throwable) {
    $ticket = null;
}

if (!$ticket) {
    echo '<div class="p-6 text-center text-red-500">Ticket no encontrado.</div>';
    return;
}

try {
    $tagStmt = $pdo->query('SELECT id, name, color FROM ticket_tags ORDER BY name ASC');
    $ticketTags = $tagStmt ? $tagStmt->fetchAll(PDO::FETCH_ASSOC) : [];
    $assignedStmt = $pdo->prepare('
        SELECT a.tag_id, t.name, t.color
        FROM ticket_tag_assignments a
        INNER JOIN ticket_tags t ON t.id = a.tag_id
        WHERE a.ticket_id = :ticket_id
        ORDER BY t.name ASC
    ');
    $assignedStmt->execute([':ticket_id' => $ticketId]);
    $ticketAssignedTags = $assignedStmt ? $assignedStmt->fetchAll(PDO::FETCH_ASSOC) : [];
} catch (Throwable) {
    $ticketTags = [];
    $ticketAssignedTags = [];
}

try {
    if ((int) ($ticket['prospect_id'] ?? 0) > 0) {
        $ticketContactMeta = [
            'entity' => 'prospect',
            'id' => (int) $ticket['prospect_id'],
            'label' => 'Lead #' . (int) $ticket['prospect_id'],
        ];
    } elseif ((int) ($ticket['client_id'] ?? 0) > 0) {
        $ticketContactMeta = [
            'entity' => 'client',
            'id' => (int) $ticket['client_id'],
            'label' => 'Cliente #' . (int) $ticket['client_id'],
        ];
    } else {
        $email = strtolower(trim((string) ($ticket['client_email'] ?? $ticket['guest_email'] ?? '')));
        $phone = trim((string) ($ticket['client_phone'] ?? $ticket['guest_phone'] ?? ''));
        if ($email !== '') {
            $clientStmt = $pdo->prepare('SELECT id FROM clients WHERE LOWER(email) = :email LIMIT 1');
            $clientStmt->execute([':email' => $email]);
            $clientId = (int) ($clientStmt->fetchColumn() ?: 0);
            if ($clientId > 0) {
                $ticketContactMeta = ['entity' => 'client', 'id' => $clientId, 'label' => 'Cliente #' . $clientId];
            } else {
                $prospectStmt = $pdo->prepare('SELECT id FROM prospects WHERE LOWER(email) = :email LIMIT 1');
                $prospectStmt->execute([':email' => $email]);
                $prospectId = (int) ($prospectStmt->fetchColumn() ?: 0);
                if ($prospectId > 0) {
                    $ticketContactMeta = ['entity' => 'prospect', 'id' => $prospectId, 'label' => 'Lead #' . $prospectId];
                }
            }
        }
        if ($ticketContactMeta['entity'] === '' && $phone !== '') {
            $clientPhoneStmt = $pdo->prepare('SELECT id FROM clients WHERE phone = :phone LIMIT 1');
            $clientPhoneStmt->execute([':phone' => $phone]);
            $clientId = (int) ($clientPhoneStmt->fetchColumn() ?: 0);
            if ($clientId > 0) {
                $ticketContactMeta = ['entity' => 'client', 'id' => $clientId, 'label' => 'Cliente #' . $clientId];
            } else {
                $prospectPhoneStmt = $pdo->prepare('SELECT id FROM prospects WHERE phone = :phone LIMIT 1');
                $prospectPhoneStmt->execute([':phone' => $phone]);
                $prospectId = (int) ($prospectPhoneStmt->fetchColumn() ?: 0);
                if ($prospectId > 0) {
                    $ticketContactMeta = ['entity' => 'prospect', 'id' => $prospectId, 'label' => 'Lead #' . $prospectId];
                }
            }
        }
    }
} catch (Throwable) {
    $ticketContactMeta = ['entity' => '', 'id' => 0, 'label' => 'Sin ficha'];
}

try {
    foreach ([
        "SELECT id, name, email FROM users WHERE LOWER(COALESCE(status, 'active')) = 'active' ORDER BY name ASC LIMIT 2000",
        "SELECT id, name, email FROM users WHERE COALESCE(is_active, 1) = 1 ORDER BY name ASC LIMIT 2000",
        "SELECT id, name, email FROM users ORDER BY name ASC LIMIT 2000",
    ] as $sql) {
        try {
            $userStmt = $pdo->query($sql);
            $ticketAssignableUsers = $userStmt ? $userStmt->fetchAll(PDO::FETCH_ASSOC) : [];
            if (!empty($ticketAssignableUsers)) {
                break;
            }
        } catch (Throwable) {
            continue;
        }
    }
} catch (Throwable) {
    $ticketAssignableUsers = [];
}

tickets_mark_read($pdo, (int) $ticket['id'], $ticketCurrentUserId);
$ticketUnreadCount = tickets_unread_count_for_user($pdo, $ticketCurrentUserId);

$statusTextMap = ['open' => 'Nuevo', 'answered_customer' => 'Respondió cliente', 'answered_staff' => 'Respondido', 'closed' => 'Cerrado'];
// El tono lo decide la escala de estado del dominio, no un mapa de colores
// escrito aqui. Antes 'open' era verde de exito -decia "esto va bien"- para
// el mismo concepto que en Prospectos era neutro: acaba de entrar y nadie lo
// ha trabajado. Un ticket recien llegado no es un exito, es informacion.
$statusText = $statusTextMap[$ticket['status']] ?? 'Cerrado';
$statusClass = ui_badge_state_classes('ticket', (string) ($ticket['status'] ?? 'closed'), 'soft', 'sm');
$ownerAssignmentSource = trim((string) ($ticket['owner_assignment_source'] ?? ''));
$ownerAssignmentNote = trim((string) ($ticket['owner_assignment_note'] ?? ''));
$ownerAssignmentLabel = match ($ownerAssignmentSource) {
    'imap_rule' => 'Regla IMAP',
    'client_history' => 'Histórico cliente',
    'default_fallback' => 'Fallback IMAP',
    default => '',
};
$ticketTimelineCount = count($messages);
$ticketContactName = trim((string) ($ticket['prospect_name'] ?? $ticket['client_name'] ?? $ticket['guest_name'] ?? 'Desconocido'));
$ticketContactEmail = trim((string) ($ticket['prospect_email'] ?? $ticket['client_email'] ?? $ticket['guest_email'] ?? ''));
$ticketContactPhone = trim((string) ($ticket['prospect_phone'] ?? $ticket['client_phone'] ?? $ticket['guest_phone'] ?? ''));
$ticketIsClosed = (string) ($ticket['status'] ?? '') === 'closed';
$ticketContactRouterUrl = '';
$ticketContactAdminUrl = '';
if ((string) ($ticketContactMeta['entity'] ?? '') !== '' && (int) ($ticketContactMeta['id'] ?? 0) > 0) {
    $ticketContactRouterUrl = (string) ($ticketContactMeta['entity'] ?? '') === 'client'
        ? 'router.php?view=clientes&modo=detalle&id=' . (int) $ticketContactMeta['id']
        : 'router.php?view=prospectos&modo=detalle&id=' . (int) $ticketContactMeta['id'];
    $ticketContactAdminUrl = (string) ($ticketContactMeta['entity'] ?? '') === 'client'
        ? 'admin.php?view=clientes&modo=detalle&id=' . (int) $ticketContactMeta['id']
        : 'admin.php?view=prospectos&modo=detalle&id=' . (int) $ticketContactMeta['id'];
}
$ticketBreadcrumbLabel = trim((string) ($ticket['subject'] ?? '')) ?: ('Ticket #' . (int) $ticket['id']);
$ticketPriority = strtolower(trim((string) ($ticket['priority'] ?? 'normal')));
if ($ticketPriority === '' || !in_array($ticketPriority, ['low', 'normal', 'high', 'urgent'], true)) {
    $ticketPriority = 'normal';
}
$ticketDepartment = trim((string) ($ticket['department'] ?? 'Soporte'));
if ($ticketDepartment === '') {
    $ticketDepartment = 'Soporte';
}
$ticketNextUnreadId = 0;
if ($ticketCurrentUserId > 0 && tickets_reads_table_exists($pdo)) {
    try {
        $nextUnreadStmt = $pdo->prepare("
            SELECT t.id
            FROM mod_tickets t
            LEFT JOIN ticket_staff_reads r
              ON r.ticket_id = t.id
             AND r.user_id = :user_id
            WHERE t.id <> :ticket_id
              AND (r.read_at IS NULL OR t.updated_at > r.read_at)
            ORDER BY t.updated_at DESC, t.id DESC
            LIMIT 1
        ");
        $nextUnreadStmt->execute([
            ':user_id' => $ticketCurrentUserId,
            ':ticket_id' => $ticketId,
        ]);
        $ticketNextUnreadId = (int) ($nextUnreadStmt->fetchColumn() ?: 0);
    } catch (Throwable) {
        $ticketNextUnreadId = 0;
    }
}
?>

<div class="animate-in fade-in slide-in-from-bottom-2 duration-500 space-y-6 min-w-0">
    <span hidden data-workspace-breadcrumb-label="<?php echo s($ticketBreadcrumbLabel); ?>"></span>
    <?php ob_start(); ?>
        <?php if ($ticketNextUnreadId > 0): ?>
            <button type="button" id="ticket-detail-next-unread-btn" class="crm-mobile-fill inline-flex h-9 items-center justify-center rounded-md border border-sky-500/30 bg-sky-50 px-4 label-mono text-[10px] text-sky-800 transition-all hover:bg-sky-500/10 active:scale-95">Siguiente sin leer</button>
        <?php endif; ?>
        <button type="button" id="ticket-detail-manage-btn" class="<?php echo ui_button_classes('secondary', 'md'); ?> crm-mobile-fill">Gestionar</button>
        <button type="button" id="ticket-detail-contact-btn" class="<?php echo ui_button_classes('secondary', 'md', true); ?> crm-mobile-fill"><?php echo $ticketContactRouterUrl !== '' ? 'Abrir CRM' : 'Cliente / Lead'; ?></button>
        <button type="button" id="ticket-detail-tags-btn" class="<?php echo ui_button_classes('secondary', 'md'); ?> crm-mobile-fill">Etiquetas</button>
        <button type="button" id="ticket-detail-mark-unread-btn" class="crm-mobile-fill inline-flex h-9 items-center justify-center rounded-md border border-amber-500/30 bg-amber-50 px-4 label-mono text-[10px] text-amber-800 transition-all hover:bg-amber-500/10 active:scale-95">Marcar no leído</button>
        <?php if (!$ticketIsClosed): ?>
            <form class="inline-flex" hx-post="router.php?view=tickets_view&action=close" hx-target="#main-content" hx-swap="innerHTML" hx-confirm="¿Cerrar este ticket?">
                <input type="hidden" name="id" value="<?php echo (int) $ticket['id']; ?>">
                <button type="submit" class="<?php echo ui_button_classes('danger', 'md'); ?> crm-mobile-fill">Cerrar ticket</button>
            </form>
        <?php else: ?>
            <form class="inline-flex" hx-post="router.php?view=tickets_view&action=reopen" hx-target="#main-content" hx-swap="innerHTML" hx-confirm="¿Reabrir este ticket?">
                <input type="hidden" name="id" value="<?php echo (int) $ticket['id']; ?>">
                <button type="submit" class="crm-mobile-fill inline-flex h-9 items-center justify-center rounded-md border border-emerald-500/30 bg-white px-4 label-mono text-[10px] text-emerald-700 transition-all hover:bg-emerald-500/10 active:scale-95">Reabrir ticket</button>
            </form>
        <?php endif; ?>
        <button type="button" id="ticket-detail-more-btn" class="<?php echo ui_button_classes('secondary', 'md'); ?> crm-mobile-fill">Más acciones</button>
        <button type="button" hx-get="router.php?view=tickets&modo=lista" hx-target="#main-content" hx-push-url="admin.php?view=tickets&modo=lista" class="<?php echo ui_button_classes('secondary', 'md'); ?> crm-mobile-fill"><i data-core-icon="arrow-left" class="w-4 h-4" aria-hidden="true"></i> Volver a tickets</button>
    <?php $moduleHeroActionsHtml = trim((string) ob_get_clean()); ?>
    <?php
        $moduleHeroKey = 'tickets';
        $moduleHeroTitle = (string) $ticket['subject'];
        $moduleHeroDescription = 'Ticket #' . (int) $ticket['id'] . ' · ' . $statusText . ' · De: ' . $ticketContactName;
        $moduleHeroSectionClass = 'ticket-detail-hero';
        $moduleHeroOnCanvas = true;
        include __DIR__ . '/partials/module_hero.php';
        unset($moduleHeroActionsHtml, $moduleHeroKey, $moduleHeroTitle, $moduleHeroDescription, $moduleHeroSectionClass);
    ?>
    <style>
        .ticket-detail-hero [data-ds-component="hero-heading"] h2 {
            overflow: visible;
            text-overflow: clip;
            text-transform: none;
            white-space: normal;
            overflow-wrap: anywhere;
        }
        .ticket-detail-hero [data-ds-component="hero-actions"] { justify-content: flex-end; }
        @media (max-width: 1279px) {
            .ticket-detail-hero > div { align-items: flex-start; flex-direction: column; }
            .ticket-detail-hero [data-ds-component="hero-actions"] { justify-content: flex-start; }
        }
    </style>

    <div data-ticket-detail-context class="min-w-0 px-1">
        <div class="flex flex-wrap items-center gap-2 text-xs text-secondary">
            <span class="<?php echo $statusClass; ?>"><?php echo s($statusText); ?></span>
            <span class="inline-flex items-center gap-1 break-words [overflow-wrap:anywhere]">
                <span>De:</span>
                <?php if ($ticketContactRouterUrl !== '' && $ticketContactAdminUrl !== ''): ?>
                    <a href="<?php echo s($ticketContactAdminUrl); ?>" hx-get="<?php echo s($ticketContactRouterUrl); ?>" hx-target="#main-content" hx-push-url="<?php echo s($ticketContactAdminUrl); ?>" class="font-semibold text-primary underline decoration-dotted">
                        <?php echo s($ticket['client_name'] ?? $ticket['guest_name'] ?? 'Desconocido'); ?>
                    </a>
                <?php else: ?>
                    <strong class="text-primary"><?php echo s($ticket['client_name'] ?? $ticket['guest_name'] ?? 'Desconocido'); ?></strong>
                <?php endif; ?>
                <span>(<?php echo s($ticket['client_email'] ?? $ticket['guest_email'] ?? 'Sin email'); ?>)</span>
            </span>
            <span class="inline-flex items-center gap-2 rounded-md border border-secondary/15 bg-white/70 px-3 py-1.5">
                <i data-core-icon="user-round" class="w-3 h-3 text-primary"></i>
                <span>Responsable: <strong id="ticket-owner-name" class="text-primary"><?php echo s(trim((string) ($ticket['owner_name'] ?? '')) !== '' ? (string) $ticket['owner_name'] : ((int) ($ticket['created_by_user_id'] ?? 0) > 0 ? ('Usuario #' . (int) $ticket['created_by_user_id']) : 'Sin asignar')); ?></strong></span>
            </span>
            <?php if ($ownerAssignmentLabel !== ''): ?>
                <span class="gap-2 <?php echo ui_badge_classes('sky', 'soft', 'lg'); ?>">
                    <i data-core-icon="route" class="w-3 h-3"></i>
                    <span><?php echo s($ownerAssignmentLabel); ?></span>
                </span>
            <?php endif; ?>
            <?php if ($ownerAssignmentNote !== ''): ?>
                <span class="inline-flex items-center gap-2 rounded-md border border-secondary/15 bg-white/70 px-3 py-1.5">
                    <i data-core-icon="info" class="w-3 h-3 text-secondary"></i>
                    <span><?php echo s($ownerAssignmentNote); ?></span>
                </span>
            <?php endif; ?>
            <?php if ($ticketContactRouterUrl !== '' && $ticketContactAdminUrl !== ''): ?>
                <a id="ticket-contact-chip" href="<?php echo s($ticketContactAdminUrl); ?>" hx-get="<?php echo s($ticketContactRouterUrl); ?>" hx-target="#main-content" hx-push-url="<?php echo s($ticketContactAdminUrl); ?>" class="inline-flex items-center gap-2 rounded-md border border-secondary/15 bg-white/70 px-3 py-1.5 hover:border-secondary/35">
                    <i data-core-icon="contact" class="w-3 h-3 text-primary"></i>
                    <span><?php echo s((string) $ticketContactMeta['label']); ?></span>
                </a>
            <?php else: ?>
                <span id="ticket-contact-chip" class="inline-flex items-center gap-2 rounded-md border border-secondary/15 bg-white/70 px-3 py-1.5">
                    <i data-core-icon="contact" class="w-3 h-3 text-primary"></i>
                    <span><?php echo s((string) $ticketContactMeta['label']); ?></span>
                </span>
            <?php endif; ?>
            <span class="inline-flex items-center gap-2 rounded-md border border-secondary/15 bg-white/70 px-3 py-1.5">
                <i data-core-icon="messages-square" class="w-3 h-3 text-primary"></i>
                <span><?php echo (int) $ticketTimelineCount; ?> mensajes</span>
            </span>
            <span id="ticket-priority-chip" class="inline-flex items-center gap-2 rounded-md border border-secondary/15 bg-white/70 px-3 py-1.5">
                <i data-core-icon="flag" class="w-3 h-3 text-primary"></i>
                <span>Prioridad: <?php echo s($ticketPriority); ?></span>
            </span>
            <span id="ticket-department-chip" class="inline-flex items-center gap-2 rounded-md border border-secondary/15 bg-white/70 px-3 py-1.5">
                <i data-core-icon="layers" class="w-3 h-3 text-primary"></i>
                <span>Dpto: <?php echo s($ticketDepartment); ?></span>
            </span>
            <span id="ticket-read-chip" class="gap-2 <?php echo ui_badge_classes($ticketIsClosed ? 'slate' : 'amber', 'soft', 'lg'); ?>">
                <i data-core-icon="<?php echo $ticketIsClosed ? 'archive' : 'eye'; ?>" class="w-3 h-3"></i>
                <span><?php echo $ticketIsClosed ? 'Ticket cerrado' : 'Leído ahora'; ?></span>
            </span>
        </div>
        <div id="ticket-detail-tags" class="mt-3 flex flex-wrap gap-2">
            <?php foreach ($ticketAssignedTags as $assignedTag): ?>
                <span
                    class="inline-flex items-center gap-2 rounded-full px-3 py-1 text-[11px] <?php echo ui_badge_skin_classes('neutral'); ?>"
                    style="border-color: <?php echo s((string) ($assignedTag['color'] ?? '#3B82F6')); ?>55; color: <?php echo s((string) ($assignedTag['color'] ?? '#3B82F6')); ?>"
                    data-ticket-tag-chip
                    data-tag-id="<?php echo (int) ($assignedTag['tag_id'] ?? 0); ?>"
                >
                    <span class="inline-block h-2 w-2 rounded-full" style="background: <?php echo s((string) ($assignedTag['color'] ?? '#3B82F6')); ?>"></span>
                    <?php echo s((string) ($assignedTag['name'] ?? 'Tag')); ?>
                </span>
            <?php endforeach; ?>
            <?php if (empty($ticketAssignedTags)): ?>
                <span id="ticket-tags-empty" class="label-mono text-[10px] text-secondary">Sin etiquetas</span>
            <?php endif; ?>
        </div>
    </div>

    <div class="space-y-4 min-w-0">
        <?php foreach ($messages as $msg):
            $isStaff = (int) $msg['is_staff_reply'] === 1;
            $bgClass = $isStaff ? 'bg-indigo-500/5 border-indigo-500/20' : 'bg-surface border-secondary/10';
            $author = $isStaff ? ($msg['staff_name'] ?? 'Staff') : ($ticket['client_name'] ?? $ticket['guest_name'] ?? 'Cliente');
        ?>
            <div class="rounded-lg border p-5 min-w-0 <?php echo s($bgClass); ?>">
                <div class="flex flex-col sm:flex-row sm:justify-between sm:items-center gap-2 mb-3">
                    <p class="font-bold text-sm <?php echo $isStaff ? 'text-indigo-600' : 'text-primary'; ?>">
                        <?php echo $isStaff ? '<i data-core-icon="headset" class="w-4 h-4 mr-1"></i> ' : ''; ?>
                        <?php echo s($author); ?>
                    </p>
                    <p class="label-mono text-[9px] text-secondary"><?php echo s(date('d/m/Y H:i', strtotime($msg['created_at']))); ?></p>
                </div>
                <div class="text-sm text-secondary break-words [overflow-wrap:anywhere] leading-relaxed"><?php echo tickets_render_message_html((string) ($msg['message'] ?? '')); ?></div>
            </div>
        <?php endforeach; ?>
    </div>

    <?php if ($ticket['status'] !== 'closed'): ?>
        <section class="bg-surface rounded-lg border border-secondary/10 p-5 mt-6 min-w-0">
            <div class="mb-4 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                <h3 class="font-display font-bold text-primary uppercase tracking-tight">Responder</h3>
            </div>
            <form hx-post="router.php?view=tickets_view&action=reply" hx-target="#main-content" hx-swap="innerHTML" class="space-y-3">
                <input type="hidden" name="ticket_id" value="<?php echo (int) $ticket['id']; ?>">
                <input type="hidden" name="close_after_reply" value="0" data-ticket-reply-close-after>
                <div class="rounded-md border border-secondary/20 bg-neutral px-2 py-2">
                    <div data-ticket-reply-editor-holder class="min-h-[180px]"></div>
                </div>
                <input type="hidden" name="message" data-ticket-reply-message required>
                <input type="hidden" name="message_json" data-ticket-reply-message-json>
                <div class="flex flex-wrap justify-end gap-2">
                    <button type="submit" data-ticket-reply-submit data-close-after-reply="0" class="<?php echo ui_button_classes('primary', 'md'); ?> crm-mobile-fill"><i data-core-icon="send" class="w-4 h-4 mr-2"></i> Enviar respuesta</button>
                    <button type="submit" data-ticket-reply-submit data-close-after-reply="1" class="<?php echo ui_button_classes('danger', 'md'); ?> crm-mobile-fill"><i data-core-icon="archive" class="w-4 h-4 mr-2"></i> Responder y cerrar</button>
                </div>
            </form>
        </section>
    <?php else: ?>
        <div class="bg-neutral/40 border border-secondary/10 rounded-lg p-4 text-center">
            <p class="label-mono text-[10px] text-secondary">Este ticket está cerrado. No se admiten nuevas respuestas.</p>
        </div>
    <?php endif; ?>
</div>
<div id="ticket-detail-manage-modal" class="fixed inset-0 z-[92] hidden items-end sm:items-center justify-center bg-black/35 p-0 sm:p-4">
    <div class="w-full max-w-none sm:max-w-2xl h-[100dvh] sm:h-auto rounded-none sm:rounded-lg border border-secondary/20 bg-white p-4 space-y-4 overflow-auto">
        <div class="flex items-center justify-between gap-3">
            <div>
                <h3 class="font-display font-bold text-primary uppercase tracking-tight">Gestionar ticket</h3>
                <p class="label-mono text-[10px] text-secondary">Edita responsable, prioridad y departamento.</p>
            </div>
            <button type="button" data-close-ticket-detail-manage-modal class="px-3 h-9 rounded-md border border-secondary/20 text-xs">Cerrar</button>
        </div>
        <form id="ticket-detail-manage-form" class="grid gap-4 sm:grid-cols-3">
            <label class="block">
                <span class="label-mono text-[10px] text-secondary">Responsable</span>
                <select name="created_by_user_id" id="ticket-detail-manage-owner" data-core-select data-core-select-search="true" data-core-select-placeholder="Responsable" class="mt-1 <?php echo ui_field_classes('select'); ?>">
                    <option value="0">Sin asignar</option>
                    <?php foreach ($ticketAssignableUsers as $userRow): ?>
                        <option value="<?php echo (int) ($userRow['id'] ?? 0); ?>" <?php echo (int) ($ticket['created_by_user_id'] ?? 0) === (int) ($userRow['id'] ?? 0) ? 'selected' : ''; ?>>
                            <?php echo s(trim((string) ($userRow['name'] ?? '')) !== '' ? (string) $userRow['name'] : ((string) ($userRow['email'] ?? ('Usuario #' . (int) ($userRow['id'] ?? 0))))); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label class="block">
                <span class="label-mono text-[10px] text-secondary">Prioridad</span>
                <select name="priority" id="ticket-detail-manage-priority" data-core-select data-core-select-search="false" data-core-select-placeholder="Prioridad" class="mt-1 <?php echo ui_field_classes('select'); ?>">
                    <option value="low" <?php echo $ticketPriority === 'low' ? 'selected' : ''; ?>>Low</option>
                    <option value="normal" <?php echo $ticketPriority === 'normal' ? 'selected' : ''; ?>>Normal</option>
                    <option value="high" <?php echo $ticketPriority === 'high' ? 'selected' : ''; ?>>High</option>
                    <option value="urgent" <?php echo $ticketPriority === 'urgent' ? 'selected' : ''; ?>>Urgent</option>
                </select>
            </label>
            <label class="block">
                <span class="label-mono text-[10px] text-secondary">Departamento</span>
                <input type="text" name="department" id="ticket-detail-manage-department" value="<?php echo s($ticketDepartment); ?>" class="mt-1 <?php echo ui_field_classes('text'); ?>">
            </label>
            <input type="hidden" name="ticket_id" value="<?php echo (int) $ticket['id']; ?>">
        </form>
        <div class="flex justify-end gap-2">
            <button type="button" data-close-ticket-detail-manage-modal class="<?php echo ui_button_classes('secondary', 'md'); ?>">Cancelar</button>
            <button type="button" id="ticket-detail-manage-save-btn" class="<?php echo ui_button_classes('primary', 'md'); ?>">Guardar cambios</button>
        </div>
    </div>
</div>
<div id="ticket-detail-contact-modal" class="fixed inset-0 z-[90] hidden items-end sm:items-center justify-center bg-black/35 p-0 sm:p-4">
    <div class="w-full max-w-none sm:max-w-lg h-[100dvh] sm:h-auto rounded-none sm:rounded-lg border border-secondary/20 bg-white p-4 space-y-4 overflow-auto">
        <div class="flex items-center justify-between gap-3">
            <div>
                <h3 class="font-display font-bold text-primary uppercase tracking-tight">Relación CRM</h3>
                <p class="label-mono text-[10px] text-secondary">Vincula o abre la ficha de este remitente.</p>
            </div>
            <button type="button" data-close-ticket-detail-contact-modal class="px-3 h-9 rounded-md border border-secondary/20 text-xs">Cerrar</button>
        </div>
        <div class="space-y-2 text-sm text-secondary">
            <p><strong class="text-primary">Nombre:</strong> <span id="ticket-detail-contact-name"><?php echo s($ticketContactName); ?></span></p>
            <p><strong class="text-primary">Email:</strong> <span id="ticket-detail-contact-email"><?php echo s($ticketContactEmail !== '' ? $ticketContactEmail : 'Sin email'); ?></span></p>
            <p><strong class="text-primary">Teléfono:</strong> <span id="ticket-detail-contact-phone"><?php echo s($ticketContactPhone !== '' ? $ticketContactPhone : 'Sin teléfono'); ?></span></p>
            <p><strong class="text-primary">Estado:</strong> <span id="ticket-detail-contact-state"><?php echo s((string) $ticketContactMeta['label']); ?></span></p>
        </div>
        <div id="ticket-detail-contact-actions" class="flex flex-wrap gap-2"></div>
    </div>
</div>
<script>
(function(){
    try {
        const unreadCount = <?php echo (int) $ticketUnreadCount; ?>;
        if (typeof window.crmSetTicketUnreadBadges === 'function') {
            window.crmSetTicketUnreadBadges(unreadCount);
        } else {
            window.crmTicketUnreadCount = unreadCount;
            document.querySelectorAll('[data-ticket-unread-badge]').forEach(function (el) {
                const n = Math.max(0, Number(unreadCount || 0));
                if (n > 0) {
                    el.textContent = n > 99 ? '99+' : String(n);
                    el.classList.remove('hidden');
                } else {
                    el.textContent = '';
                    el.classList.add('hidden');
                }
            });
        }
        window.dispatchEvent(new CustomEvent('crm:tickets-unread-updated', {
            detail: { count: unreadCount }
        }));
    } catch (_) {}

    const ticketId = <?php echo (int) $ticket['id']; ?>;
    const nextUnreadTicketId = <?php echo (int) $ticketNextUnreadId; ?>;
    const ticketNextUnreadBtn = document.getElementById('ticket-detail-next-unread-btn');
    const ticketManageBtn = document.getElementById('ticket-detail-manage-btn');
    const ticketManageModal = document.getElementById('ticket-detail-manage-modal');
    const ticketManageSaveBtn = document.getElementById('ticket-detail-manage-save-btn');
    const ticketManageForm = document.getElementById('ticket-detail-manage-form');
    const ticketContactBtn = document.getElementById('ticket-detail-contact-btn');
    const ticketTagsBtn = document.getElementById('ticket-detail-tags-btn');
    const ticketMarkUnreadBtn = document.getElementById('ticket-detail-mark-unread-btn');
    const ticketMoreBtn = document.getElementById('ticket-detail-more-btn');
    const contactModal = document.getElementById('ticket-detail-contact-modal');
    const contactState = document.getElementById('ticket-detail-contact-state');
    const contactActions = document.getElementById('ticket-detail-contact-actions');
    const contactChip = document.getElementById('ticket-contact-chip');
    const readChip = document.getElementById('ticket-read-chip');
    const ownerNameNode = document.getElementById('ticket-owner-name');
    const priorityChip = document.getElementById('ticket-priority-chip');
    const departmentChip = document.getElementById('ticket-department-chip');
    const tagsWrap = document.getElementById('ticket-detail-tags');
    const tagsEmpty = document.getElementById('ticket-tags-empty');
    const ticketStatus = <?php echo json_encode((string) ($ticket['status'] ?? 'closed'), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
    const ticketContact = {
        entity: <?php echo json_encode((string) ($ticketContactMeta['entity'] ?? ''), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>,
        id: <?php echo (int) ($ticketContactMeta['id'] ?? 0); ?>,
        label: <?php echo json_encode((string) ($ticketContactMeta['label'] ?? 'Sin ficha'), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>,
        email: <?php echo json_encode($ticketContactEmail, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>,
    };
    const tagsCatalog = <?php echo json_encode(array_values(array_map(static fn(array $tag): array => [
        'id' => (int) ($tag['id'] ?? 0),
        'name' => (string) ($tag['name'] ?? ''),
        'color' => (string) ($tag['color'] ?? '#3B82F6'),
    ], $ticketTags)), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
    let assignedTagIds = <?php echo json_encode(array_values(array_map(static fn(array $tag): int => (int) ($tag['tag_id'] ?? 0), $ticketAssignedTags)), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;

    const notify = function(type, message) {
        if (window.CorePines && typeof window.CorePines.toast === 'function') {
            window.CorePines.toast({ type: type, message: message });
            return;
        }
        if (typeof window.crmNotify === 'function') {
            window.crmNotify(message, type);
            return;
        }
        window.alert(message);
    };

    const normalizeTagColor = function(value) {
        const raw = String(value || '').trim();
        if (/^#[0-9a-f]{6}$/i.test(raw)) return raw;
        if (/^#[0-9a-f]{3}$/i.test(raw)) {
            return '#' + raw.slice(1).split('').map(function(part) { return part + part; }).join('');
        }
        return '#3B82F6';
    };

    const postAction = async function(action, payload) {
        const fd = new FormData();
        Object.keys(payload || {}).forEach(function(key) {
            fd.append(key, String(payload[key] ?? ''));
        });
        const rsp = await fetch('router.php?view=tickets_view&action=' + encodeURIComponent(action) + '&ajax=1', {
            method: 'POST',
            credentials: 'same-origin',
            body: fd,
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
        });
        const data = await rsp.json().catch(function(){ return { ok: false, error: 'Respuesta inválida' }; });
        if (!data.ok) {
            throw new Error(data.error || 'Operación fallida');
        }
        return data;
    };

    const openContactModal = function() {
        if (!contactModal) return;
        contactModal.classList.remove('hidden');
        contactModal.classList.add('flex');
        document.body.classList.add('crm-overlay-active');
    };
    const closeContactModal = function() {
        if (!contactModal) return;
        contactModal.classList.add('hidden');
        contactModal.classList.remove('flex');
        document.body.classList.remove('crm-overlay-active');
    };
    const openManageModal = function() {
        if (!ticketManageModal) return;
        ticketManageModal.classList.remove('hidden');
        ticketManageModal.classList.add('flex');
        document.body.classList.add('crm-overlay-active');
        if (window.CoreSelect && typeof window.CoreSelect.mount === 'function') {
            window.CoreSelect.mount(ticketManageModal);
        }
    };
    const closeManageModal = function() {
        if (!ticketManageModal) return;
        ticketManageModal.classList.add('hidden');
        ticketManageModal.classList.remove('flex');
        document.body.classList.remove('crm-overlay-active');
    };

    const renderContactActions = function() {
        if (!contactActions) return;
        contactActions.innerHTML = '';
        const createActionButton = function(label, handler, className) {
            const button = document.createElement('button');
            button.type = 'button';
            button.className = className || 'px-3 h-9 rounded-md border border-secondary/20 text-xs';
            button.textContent = label;
            button.addEventListener('click', handler);
            contactActions.appendChild(button);
        };
        const openEntity = function(entity, entityId) {
            if (!entity || !entityId) return;
            if (typeof window.crmOpenEntityDetail === 'function') {
                window.crmOpenEntityDetail(entity === 'client' ? 'client' : 'prospect', entityId);
                return;
            }
            const routerUrl = entity === 'client'
                ? 'router.php?view=clientes&modo=detalle&id=' + entityId
                : 'router.php?view=prospectos&modo=detalle&id=' + entityId;
            const adminUrl = routerUrl.replace(/^router\.php\?/, 'admin.php?');
            if (typeof window.crmReloadMainContent === 'function') {
                window.crmReloadMainContent(routerUrl, adminUrl);
            } else if (window.htmx && typeof window.htmx.ajax === 'function') {
                window.htmx.ajax('GET', routerUrl, { target: '#main-content', swap: 'innerHTML' });
            } else {
                window.location.href = adminUrl;
            }
        };
        const syncContactUi = function(entity, entityId, label) {
            ticketContact.entity = entity;
            ticketContact.id = Number(entityId || 0);
            ticketContact.label = String(label || 'Sin ficha');
            if (contactState) contactState.textContent = ticketContact.label;
            if (contactChip) {
                const textNode = contactChip.querySelector('span:last-child');
                if (textNode) textNode.textContent = ticketContact.label;
            }
            renderContactActions();
        };

        if (ticketContact.entity && ticketContact.id > 0) {
            createActionButton(ticketContact.entity === 'client' ? 'Abrir cliente' : 'Abrir lead', function() {
                openEntity(ticketContact.entity, ticketContact.id);
            }, 'px-3 h-9 rounded-md border border-secondary/20 text-xs');
        } else {
            createActionButton('Crear cliente', async function() {
                try {
                    const data = await postAction('upsert_contact', { ticket_id: ticketId, target: 'client' });
                    syncContactUi('client', Number(data.id || 0), 'Cliente #' + Number(data.id || 0));
                    notify('success', 'Cliente creado y asociado.');
                } catch (error) {
                    notify('error', error.message);
                }
            }, 'px-3 h-9 rounded-md border border-secondary/20 text-xs');
            createActionButton('Crear lead', async function() {
                try {
                    const data = await postAction('upsert_contact', { ticket_id: ticketId, target: 'prospect' });
                    syncContactUi('prospect', Number(data.id || 0), 'Lead #' + Number(data.id || 0));
                    notify('success', 'Lead creado.');
                } catch (error) {
                    notify('error', error.message);
                }
            }, 'px-3 h-9 rounded-md border border-secondary/20 text-xs');
        }
        createActionButton('Asociar por email', async function() {
            try {
                const data = await postAction('upsert_contact', { ticket_id: ticketId, target: 'client', link_by_email: 1 });
                syncContactUi('client', Number(data.id || 0), 'Cliente #' + Number(data.id || 0));
                notify('success', 'Tickets asociados por email (' + Number(data.linked_tickets || 0) + ').');
            } catch (error) {
                notify('error', error.message);
            }
        }, 'px-3 h-9 rounded-md border border-secondary/20 text-xs');
        createActionButton('Convertir a lead', async function() {
            try {
                const data = await postAction('upsert_contact', { ticket_id: ticketId, target: 'prospect' });
                syncContactUi('prospect', Number(data.id || 0), 'Lead #' + Number(data.id || 0));
                notify('success', 'Contacto convertido a lead.');
            } catch (error) {
                notify('error', error.message);
            }
        }, 'px-3 h-9 rounded-md border border-secondary/20 text-xs');
    };

    const renderTagChips = function() {
        if (!tagsWrap) return;
        tagsWrap.querySelectorAll('[data-ticket-tag-chip]').forEach(function(node) { node.remove(); });
        const selectedTags = tagsCatalog.filter(function(tag) { return assignedTagIds.includes(Number(tag.id || 0)); });
        if (tagsEmpty) {
            tagsEmpty.classList.toggle('hidden', selectedTags.length > 0);
        }
        selectedTags.forEach(function(tag) {
            const color = normalizeTagColor(tag.color);
            const chip = document.createElement('span');
            chip.className = 'inline-flex items-center gap-2 rounded-full border px-3 py-1 text-[11px]';
            chip.setAttribute('data-ticket-tag-chip', '1');
            chip.setAttribute('data-tag-id', String(Number(tag.id || 0)));
            chip.style.borderColor = color + '55';
            chip.style.color = color;
            const dot = document.createElement('span');
            dot.className = 'inline-block h-2 w-2 rounded-full';
            dot.style.background = color;
            const label = document.createElement('span');
            label.textContent = String(tag.name || 'Tag');
            chip.append(dot, label);
            tagsWrap.appendChild(chip);
        });
    };

    const openTagsPicker = function(button) {
        if (!button || !window.CorePines || typeof window.CorePines.openAssignmentPicker !== 'function') return;
        const pickerItems = tagsCatalog.map(function(tag) {
            const tagId = Number(tag.id || 0);
            if (tagId <= 0) return null;
            return {
                id: tagId,
                label: String(tag.name || 'Tag'),
                color: normalizeTagColor(tag.color),
                selected: assignedTagIds.includes(tagId)
            };
        }).filter(Boolean);
        window.CorePines.openAssignmentPicker({
            anchor: button,
            title: 'Etiquetas del ticket',
            emptyMessage: 'No hay etiquetas disponibles.',
            closeOnToggle: false,
            items: pickerItems,
            onToggle: async function(item, shouldAssign) {
                const tagId = Number(item && item.id ? item.id : 0);
                if (tagId <= 0) return;
                try {
                    if (shouldAssign) {
                        await postAction('assign_tag', { ticket_id: ticketId, tag_id: tagId });
                        assignedTagIds = assignedTagIds.concat([tagId]).filter(function(value, index, arr) { return arr.indexOf(value) === index; });
                    } else {
                        await postAction('unassign_tag', { ticket_id: ticketId, tag_id: tagId });
                        assignedTagIds = assignedTagIds.filter(function(id) { return id !== tagId; });
                    }
                    renderTagChips();
                } catch (error) {
                    notify('error', error.message);
                    throw error;
                }
            }
        });
    };

    renderContactActions();
    renderTagChips();

    ticketManageBtn?.addEventListener('click', function() {
        openManageModal();
    });
    ticketManageModal?.querySelectorAll('[data-close-ticket-detail-manage-modal]').forEach(function(button) {
        button.addEventListener('click', closeManageModal);
    });
    ticketManageModal?.addEventListener('click', function(event) {
        if (event.target === ticketManageModal) closeManageModal();
    });
    ticketManageSaveBtn?.addEventListener('click', async function() {
        if (!(ticketManageForm instanceof HTMLFormElement)) return;
        const ownerField = ticketManageForm.querySelector('[name="created_by_user_id"]');
        const priorityField = ticketManageForm.querySelector('[name="priority"]');
        const departmentField = ticketManageForm.querySelector('[name="department"]');
        try {
            ticketManageSaveBtn.disabled = true;
            const payload = {
                ticket_id: ticketId,
                created_by_user_id: ownerField ? String(ownerField.value || '0') : '0',
                priority: priorityField ? String(priorityField.value || 'normal') : 'normal',
                department: departmentField ? String(departmentField.value || '') : '',
            };
            const data = await postAction('update_meta', payload);
            const selectedOption = ownerField instanceof HTMLSelectElement ? ownerField.options[ownerField.selectedIndex] : null;
            const ownerLabel = selectedOption ? String(selectedOption.textContent || '').trim() : 'Sin asignar';
            if (ownerNameNode) ownerNameNode.textContent = ownerLabel !== '' ? ownerLabel : 'Sin asignar';
            if (priorityChip) {
                const textNode = priorityChip.querySelector('span:last-child');
                if (textNode) textNode.textContent = 'Prioridad: ' + String(data.priority || payload.priority);
            }
            if (departmentChip) {
                const textNode = departmentChip.querySelector('span:last-child');
                if (textNode) textNode.textContent = 'Dpto: ' + String(data.department || payload.department || 'Soporte');
            }
            notify('success', 'Ticket actualizado.');
            closeManageModal();
        } catch (error) {
            notify('error', error.message);
        } finally {
            ticketManageSaveBtn.disabled = false;
        }
    });

    ticketContactBtn?.addEventListener('click', function() {
        if (ticketContact.entity && ticketContact.id > 0) {
            if (typeof window.crmOpenEntityDetail === 'function') {
                window.crmOpenEntityDetail(ticketContact.entity === 'client' ? 'client' : 'prospect', ticketContact.id);
                return;
            }
            const routerUrl = ticketContact.entity === 'client'
                ? 'router.php?view=clientes&modo=detalle&id=' + ticketContact.id
                : 'router.php?view=prospectos&modo=detalle&id=' + ticketContact.id;
            const adminUrl = routerUrl.replace(/^router\.php\?/, 'admin.php?');
            if (typeof window.crmReloadMainContent === 'function') {
                window.crmReloadMainContent(routerUrl, adminUrl);
            } else if (window.htmx && typeof window.htmx.ajax === 'function') {
                window.htmx.ajax('GET', routerUrl, { target: '#main-content', swap: 'innerHTML' });
            } else {
                window.location.href = adminUrl;
            }
            return;
        }
        renderContactActions();
        openContactModal();
    });
    contactModal?.querySelectorAll('[data-close-ticket-detail-contact-modal]').forEach(function(button) {
        button.addEventListener('click', closeContactModal);
    });
    contactModal?.addEventListener('click', function(event) {
        if (event.target === contactModal) closeContactModal();
    });

    ticketTagsBtn?.addEventListener('click', function(event) {
        event.stopPropagation();
        openTagsPicker(ticketTagsBtn);
    });

    ticketMarkUnreadBtn?.addEventListener('click', async function() {
        try {
            await postAction('bulk_mark_unread', { ids: ticketId });
            if (readChip) {
                readChip.className = 'gap-2 <?php echo ui_badge_classes('amber', 'soft', 'lg'); ?>';
                readChip.innerHTML = '<i data-core-icon="eye-off" class="w-3 h-3"></i><span>Marcado como no leído</span>';
            }
            window.crmTicketUnreadCount = Math.max(0, Number(window.crmTicketUnreadCount || 0) + 1);
            window.dispatchEvent(new CustomEvent('crm:tickets-unread-updated', {
                detail: { count: window.crmTicketUnreadCount }
            }));
            notify('success', 'Ticket marcado como no leído.');
        } catch (error) {
            notify('error', error.message);
        }
    });

    ticketMoreBtn?.addEventListener('click', function(event) {
        event.stopPropagation();
        const moreActions = [
            {
                label: 'Copiar enlace',
                onClick: function() {
                    const url = window.location.origin + '/admin.php?view=tickets_view&id=' + ticketId;
                    window.CorePines.copyText({
                        value: url,
                        successMessage: 'Enlace copiado.',
                        errorMessage: 'No se pudo copiar el enlace.'
                    });
                }
            },
            {
                label: 'Volver a lista',
                onClick: function() {
                    const routerUrl = 'router.php?view=tickets&modo=lista';
                    const adminUrl = 'admin.php?view=tickets&modo=lista';
                    if (typeof window.crmReloadMainContent === 'function') {
                        window.crmReloadMainContent(routerUrl, adminUrl);
                    } else if (window.htmx && typeof window.htmx.ajax === 'function') {
                        window.htmx.ajax('GET', routerUrl, { target: '#main-content', swap: 'innerHTML' });
                    } else {
                        window.location.href = adminUrl;
                    }
                }
            },
            {
                label: 'Eliminar ticket',
                danger: true,
                onClick: async function() {
                    if (!window.confirm('¿Eliminar ticket de forma permanente?')) return;
                    try {
                        await postAction('delete', { id: ticketId });
                        const routerUrl = 'router.php?view=tickets&modo=lista';
                        const adminUrl = 'admin.php?view=tickets&modo=lista';
                        if (typeof window.crmReloadMainContent === 'function') {
                            window.crmReloadMainContent(routerUrl, adminUrl);
                        } else if (window.htmx && typeof window.htmx.ajax === 'function') {
                            window.htmx.ajax('GET', routerUrl, { target: '#main-content', swap: 'innerHTML' });
                        } else {
                            window.location.href = adminUrl;
                        }
                    } catch (error) {
                        notify('error', error.message);
                    }
                }
            }
        ];
        if (window.CorePines && typeof window.CorePines.openDropdownMenu === 'function') {
            window.CorePines.openDropdownMenu({
                anchor: ticketMoreBtn,
                items: moreActions,
                placement: 'bottom-end'
            });
        } else if (window.CorePines && typeof window.CorePines.openContextMenu === 'function') {
            window.CorePines.openContextMenu({
                x: event.clientX,
                y: event.clientY,
                items: moreActions
            });
        }
    });

    ticketNextUnreadBtn?.addEventListener('click', function() {
        if (!nextUnreadTicketId) return;
        const routerUrl = 'router.php?view=tickets_view&id=' + nextUnreadTicketId;
        const adminUrl = 'admin.php?view=tickets_view&id=' + nextUnreadTicketId;
        if (typeof window.crmReloadMainContent === 'function') {
            window.crmReloadMainContent(routerUrl, adminUrl);
        } else if (window.htmx && typeof window.htmx.ajax === 'function') {
            window.htmx.ajax('GET', routerUrl, { target: '#main-content', swap: 'innerHTML' });
        } else {
            window.location.href = adminUrl;
        }
    });

    const form = document.querySelector('form[hx-post*="tickets_view&action=reply"]');
    if (!form) return;

    const holder = form.querySelector('[data-ticket-reply-editor-holder]');
    const hiddenMessage = form.querySelector('[data-ticket-reply-message]');
    const hiddenJson = form.querySelector('[data-ticket-reply-message-json]');
    const hiddenCloseAfterReply = form.querySelector('[data-ticket-reply-close-after]');
    if (!holder || !hiddenMessage || !hiddenJson || !window.CoreRichEditor) return;

    form.querySelectorAll('[data-ticket-reply-submit]').forEach(function(button) {
        button.addEventListener('click', function() {
            if (hiddenCloseAfterReply) {
                hiddenCloseAfterReply.value = String(button.getAttribute('data-close-after-reply') || '0');
            }
        });
    });

    let editor = null;
    let editorBooting = false;
    const mountEditor = async function(initialHtml) {
        if (editorBooting) return;
        editorBooting = true;
        try {
            if (editor && typeof editor.destroy === 'function') {
                try { await editor.destroy(); } catch (_) {}
                editor = null;
            }
            holder.innerHTML = '';
            editor = await window.CoreRichEditor.createEditor({
                holder: holder,
                initialHtml: initialHtml || '',
                initialJson: '',
                autofocus: false,
                onChange: function() {
                    syncNow().catch(function(){});
                }
            });
            await syncNow();
        } finally {
            editorBooting = false;
        }
    };
    const syncNow = async function() {
        if (!editor) return;
        await window.CoreRichEditor.syncHidden(editor, hiddenMessage, hiddenJson);
    };

    mountEditor('').catch(function(){
        holder.innerHTML = '';
        const fallback = document.createElement('textarea');
        fallback.name = 'message';
        fallback.required = true;
        fallback.rows = 5;
        fallback.placeholder = 'Escribe tu respuesta aquí...';
        fallback.className = 'w-full bg-neutral px-4 py-3 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden resize-y';
        holder.appendChild(fallback);
        hiddenMessage.remove();
        hiddenJson.remove();
    });

})();
</script>
