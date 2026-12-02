<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/Mail/MailboxSchema.php';
require_once __DIR__ . '/../src/Mail/MailboxConfigService.php';
require_once __DIR__ . '/../src/Mail/MailMonitoringService.php';

$canViewMailInbox = isset($gestor_modulos, $current_group_id) && $gestor_modulos->tienePermiso('crm_core', 'configuracion_general.ver', $current_group_id);
$canManageMailConfig = $canViewMailInbox && $gestor_modulos->tienePermiso('crm_core', 'configuracion_general.gestionar', $current_group_id);
if (!$canViewMailInbox) {
    ?>
    <div class="rounded-[1.5rem] border border-red-500/20 bg-red-500/5 p-6 text-red-700">
        No tienes permisos para acceder a la bandeja de correo del core.
    </div>
    <?php
    return;
}

$mailActionResult = isset($mail_action_result) && is_array($mail_action_result) ? $mail_action_result : null;
$mailboxConfigService = new \App\Mail\MailboxConfigService($pdo);
$mailMonitoringService = new \App\Mail\MailMonitoringService($pdo);
$operationalMailbox = null;
$mailboxRows = [];
$recentMailSyncRuns = [];
$mailThreadList = ['items' => [], 'total' => 0, 'page' => 1, 'pages' => 1];
$mailThreadCounts = [
    'total' => 0,
    'needs_reply' => 0,
    'open' => 0,
    'inbound_waiting' => 0,
];
$mailEntityLabels = [];
$mailQ = trim((string) ($_GET['q'] ?? ''));
$mailStatus = strtolower(trim((string) ($_GET['status'] ?? '')));
$mailEntityType = strtolower(trim((string) ($_GET['entity_type'] ?? '')));
$mailNeedsReply = strtolower(trim((string) ($_GET['needs_reply'] ?? '')));
$mailboxId = max(0, (int) ($_GET['mailbox_id'] ?? 0));
$mailPage = max(1, (int) ($_GET['page'] ?? 1));
$mailPerPage = (int) ($_GET['per_page'] ?? 20);
if (!in_array($mailPerPage, [10, 20, 50, 100], true)) {
    $mailPerPage = 20;
}

try {
    $operationalMailbox = $mailboxConfigService->ensureDefaultMailboxFromLegacySettings();
    $mailboxStmt = $pdo->query("SELECT id, name, email_address, is_active FROM mailboxes ORDER BY is_active DESC, id ASC");
    $mailboxRows = $mailboxStmt ? ($mailboxStmt->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
    $recentMailSyncRuns = $mailMonitoringService->getRecentSyncRuns(5);
    $mailThreadList = $mailMonitoringService->listThreads([
        'page' => $mailPage,
        'limit' => $mailPerPage,
        'mailbox_id' => $mailboxId,
        'status' => $mailStatus,
        'entity_type' => $mailEntityType,
        'needs_reply' => $mailNeedsReply === '' ? null : $mailNeedsReply,
        'q' => $mailQ,
    ]);

    $mailCountWhere = ['1=1'];
    $mailCountParams = [];
    if ($mailboxId > 0) {
        $mailCountWhere[] = 'mailbox_id = :mailbox_id';
        $mailCountParams[':mailbox_id'] = $mailboxId;
    }
    if ($mailStatus !== '') {
        $mailCountWhere[] = 'LOWER(COALESCE(status, \'\')) = :status';
        $mailCountParams[':status'] = $mailStatus;
    }
    if ($mailEntityType !== '') {
        $mailCountWhere[] = 'LOWER(COALESCE(primary_entity_type, \'\')) = :entity_type';
        $mailCountParams[':entity_type'] = $mailEntityType;
    }
    if ($mailNeedsReply !== '') {
        $mailCountWhere[] = 'needs_reply = :needs_reply';
        $mailCountParams[':needs_reply'] = in_array($mailNeedsReply, ['1', 'true', 'yes', 'si'], true) ? 1 : 0;
    }
    if ($mailQ !== '') {
        $mailCountWhere[] = 'LOWER(COALESCE(subject, \'\')) LIKE LOWER(:q)';
        $mailCountParams[':q'] = '%' . $mailQ . '%';
    }
    $mailCountSql = implode(' AND ', $mailCountWhere);
    $countStmt = $pdo->prepare("
        SELECT
            COUNT(*) AS total,
            SUM(CASE WHEN needs_reply = 1 THEN 1 ELSE 0 END) AS needs_reply,
            SUM(CASE WHEN LOWER(COALESCE(status, '')) = 'open' THEN 1 ELSE 0 END) AS open_count,
            SUM(CASE WHEN LOWER(COALESCE(direction_summary, '')) IN ('inbound', 'mixed') AND needs_reply = 1 THEN 1 ELSE 0 END) AS inbound_waiting
        FROM email_threads
        WHERE {$mailCountSql}
    ");
    $countStmt->execute($mailCountParams);
    $mailThreadCounts = (array) ($countStmt->fetch(PDO::FETCH_ASSOC) ?: $mailThreadCounts);

    $items = is_array($mailThreadList['items'] ?? null) ? $mailThreadList['items'] : [];
    $entityBuckets = [];
    foreach ($items as $item) {
        $type = strtolower(trim((string) ($item['primary_entity_type'] ?? '')));
        $id = max(0, (int) ($item['primary_entity_id'] ?? 0));
        if ($type === '' || $id <= 0) {
            continue;
        }
        if (!isset($entityBuckets[$type])) {
            $entityBuckets[$type] = [];
        }
        $entityBuckets[$type][$id] = $id;
    }
    foreach ($entityBuckets as $type => $idsMap) {
        $ids = array_values($idsMap);
        if ($ids === []) {
            continue;
        }
        $ph = implode(',', array_fill(0, count($ids), '?'));
        if ($type === 'client') {
            $stmt = $pdo->prepare("SELECT id, name FROM clients WHERE id IN ($ph)");
        } elseif ($type === 'prospect') {
            $stmt = $pdo->prepare("SELECT id, name FROM prospects WHERE id IN ($ph)");
        } elseif ($type === 'proposal') {
            $stmt = $pdo->prepare("SELECT id, title FROM core_proposals WHERE id IN ($ph)");
        } elseif ($type === 'budget') {
            $stmt = $pdo->prepare("SELECT id, title FROM core_budgets WHERE id IN ($ph)");
        } elseif ($type === 'ticket') {
            $stmt = $pdo->prepare("SELECT id, subject AS title FROM mod_tickets WHERE id IN ($ph)");
        } else {
            continue;
        }
        $stmt->execute($ids);
        foreach (($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []) as $row) {
            $id = max(0, (int) ($row['id'] ?? 0));
            if ($id <= 0) {
                continue;
            }
            $mailEntityLabels[$type . ':' . $id] = trim((string) ($row['name'] ?? $row['title'] ?? ''));
        }
    }
} catch (Throwable $e) {
    ?>
    <div class="rounded-[1.5rem] border border-red-500/20 bg-red-500/5 p-6 text-red-700">
        No se pudo cargar la bandeja de correo del core.
    </div>
    <?php
    return;
}

$mailThreadBaseUrl = 'router.php?view=correo';
$mailThreadPushBase = 'admin.php?view=correo';
$mailThreadQuery = [
    'q' => $mailQ,
    'status' => $mailStatus,
    'entity_type' => $mailEntityType,
    'needs_reply' => $mailNeedsReply,
    'mailbox_id' => $mailboxId > 0 ? (string) $mailboxId : '',
    'per_page' => (string) $mailPerPage,
];
$mailThreadQueryString = http_build_query(array_filter($mailThreadQuery, static fn($value): bool => (string) $value !== ''));
$mailThreadActionBase = 'router.php?view=correo' . ($mailThreadQueryString !== '' ? '&' . $mailThreadQueryString : '');
?>

<div class="space-y-6">
    <section class="rounded-[1.75rem] border border-secondary/10 bg-surface/95 p-6 shadow-[0_18px_60px_-40px_rgba(15,23,42,0.35)]">
        <div class="flex flex-col gap-4 xl:flex-row xl:items-start xl:justify-between">
            <div class="space-y-2">
                <p class="label-mono text-[10px] text-secondary uppercase tracking-[0.24em]">Buzón core</p>
                <h1 class="text-3xl font-display font-bold tracking-tight text-primary uppercase">Correo</h1>
                <p class="text-secondary max-w-3xl">Bandeja unificada del dominio de correo operativo. Aquí convergen hilos IMAP persistidos, replies manuales y borradores IA con revisión humana.</p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <?php if ($operationalMailbox !== null): ?>
                    <span class="inline-flex items-center gap-2 rounded-full px-3 py-2 label-mono text-[10px] uppercase tracking-[0.24em] <?php echo ui_badge_skin_classes('neutral'); ?>">
                        <span class="inline-flex h-2 w-2 rounded-full bg-tertiary"></span>
                        <?php echo s((string) ($operationalMailbox['email_address'] ?? $operationalMailbox['name'] ?? 'Buzón activo')); ?>
                    </span>
                <?php endif; ?>
                <?php if ($canManageMailConfig): ?>
                    <button
                        type="button"
                        hx-post="router.php?view=correo&action=mail_sync_now<?php echo $mailThreadQueryString !== '' ? '&' . $mailThreadQueryString : ''; ?>"
                        hx-target="#main-content"
                        hx-swap="innerHTML"
                        hx-push-url="<?php echo s($mailThreadPushBase . ($mailThreadQueryString !== '' ? '&' . $mailThreadQueryString : '')); ?>"
                        class="<?php echo ui_button_classes('secondary', 'md'); ?>"
                    >Sincronizar ahora</button>
                <?php endif; ?>
                <button
                    type="button"
                    hx-get="router.php?view=configuracion&section=configuracion_correo&correo_tab=dashboard"
                    hx-target="#main-content"
                    hx-swap="innerHTML"
                    hx-push-url="admin.php?view=configuracion&section=configuracion_correo&correo_tab=dashboard"
                    class="<?php echo ui_button_classes('secondary', 'md'); ?>"
                >Abrir configuración</button>
            </div>
        </div>
    </section>

    <?php if ($mailActionResult !== null): ?>
        <div class="rounded-2xl border <?php echo !empty($mailActionResult['ok']) ? 'border-emerald-500/30 bg-emerald-500/10' : 'border-red-500/30 bg-red-500/10'; ?> px-4 py-3">
            <p class="label-mono text-[10px] <?php echo !empty($mailActionResult['ok']) ? 'text-emerald-700' : 'text-red-700'; ?>">
                <?php
                if (!empty($mailActionResult['ok']) && (string) ($mailActionResult['result_type'] ?? '') === 'mail_sync') {
                    echo s('Sincronización IMAP OK: buzones ' . (int) ($mailActionResult['mailboxes_ok'] ?? 0) . '/' . (int) ($mailActionResult['mailboxes_total'] ?? 0) . ' · procesados ' . (int) ($mailActionResult['processed'] ?? 0) . ' · hilos ' . (int) ($mailActionResult['created_threads'] ?? 0) . ' · mensajes ' . (int) ($mailActionResult['created_messages'] ?? 0) . '.');
                } else {
                    echo s((string) ($mailActionResult['error'] ?? 'Operación completada.'));
                }
                ?>
            </p>
        </div>
    <?php endif; ?>

    <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-4 gap-4">
        <section class="rounded-[1.5rem] border border-secondary/10 bg-white/75 p-5">
            <p class="label-mono text-[10px] text-secondary uppercase">Hilos</p>
            <p class="mt-3 text-4xl font-display font-bold text-primary"><?php echo (int) ($mailThreadCounts['total'] ?? 0); ?></p>
            <p class="mt-2 text-sm text-secondary">Total bajo el filtro actual.</p>
        </section>
        <section class="rounded-[1.5rem] border border-amber-500/20 bg-amber-500/5 p-5">
            <p class="label-mono text-[10px] text-amber-700 uppercase">Pendientes</p>
            <p class="mt-3 text-4xl font-display font-bold text-amber-800"><?php echo (int) ($mailThreadCounts['needs_reply'] ?? 0); ?></p>
            <p class="mt-2 text-sm text-amber-700">Conversaciones que esperan respuesta.</p>
        </section>
        <section class="rounded-[1.5rem] border border-secondary/10 bg-white/75 p-5">
            <p class="label-mono text-[10px] text-secondary uppercase">Abiertos</p>
            <p class="mt-3 text-4xl font-display font-bold text-primary"><?php echo (int) ($mailThreadCounts['open'] ?? 0); ?></p>
            <p class="mt-2 text-sm text-secondary">Hilos en estado abierto.</p>
        </section>
        <section class="rounded-[1.5rem] border border-sky-500/20 bg-sky-500/5 p-5">
            <p class="label-mono text-[10px] text-sky-700 uppercase">Pendientes inbound</p>
            <p class="mt-3 text-4xl font-display font-bold text-sky-800"><?php echo (int) ($mailThreadCounts['inbound_waiting'] ?? 0); ?></p>
            <p class="mt-2 text-sm text-sky-700">Conversaciones inbound o mixtas aún pendientes.</p>
        </section>
    </div>

    <section class="rounded-[1.75rem] border border-secondary/10 bg-surface/95 p-6 shadow-[0_18px_60px_-40px_rgba(15,23,42,0.35)] space-y-5">
        <form
            hx-get="router.php?view=correo"
            hx-target="#main-content"
            hx-swap="innerHTML"
            hx-push-url="true"
            class="grid grid-cols-1 xl:grid-cols-6 gap-3"
        >
            <div class="xl:col-span-2">
                <label class="label-mono text-[10px] text-secondary block mb-1">Buscar</label>
                <input type="text" name="q" value="<?php echo s($mailQ); ?>" placeholder="Asunto, remitente o texto..." class="<?php echo ui_field_classes('text'); ?>">
            </div>
            <div>
                <label class="label-mono text-[10px] text-secondary block mb-1">Buzón</label>
                <select name="mailbox_id" data-core-select data-core-select-engine="native" data-core-select-search="false" data-core-select-placeholder="Buzón" class="<?php echo ui_field_classes('select'); ?>">
                    <option value="0">Todos</option>
                    <?php foreach ($mailboxRows as $mailboxRow): ?>
                        <option value="<?php echo (int) ($mailboxRow['id'] ?? 0); ?>" <?php echo $mailboxId === (int) ($mailboxRow['id'] ?? 0) ? 'selected' : ''; ?>>
                            <?php echo s(trim((string) (($mailboxRow['name'] ?? '') !== '' ? $mailboxRow['name'] : ($mailboxRow['email_address'] ?? 'Buzón')))); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label class="label-mono text-[10px] text-secondary block mb-1">Estado</label>
                <select name="status" data-core-select data-core-select-engine="native" data-core-select-search="false" data-core-select-placeholder="Estado" class="<?php echo ui_field_classes('select'); ?>">
                    <option value="">Todos</option>
                    <option value="open" <?php echo $mailStatus === 'open' ? 'selected' : ''; ?>>Abierto</option>
                    <option value="closed" <?php echo $mailStatus === 'closed' ? 'selected' : ''; ?>>Closed</option>
                    <option value="archived" <?php echo $mailStatus === 'archived' ? 'selected' : ''; ?>>Archived</option>
                </select>
            </div>
            <div>
                <label class="label-mono text-[10px] text-secondary block mb-1">Entidad</label>
                <select name="entity_type" data-core-select data-core-select-engine="native" data-core-select-search="false" data-core-select-placeholder="Entidad" class="<?php echo ui_field_classes('select'); ?>">
                    <option value="">Todas</option>
                    <option value="client" <?php echo $mailEntityType === 'client' ? 'selected' : ''; ?>>Cliente</option>
                    <option value="prospect" <?php echo $mailEntityType === 'prospect' ? 'selected' : ''; ?>>Prospecto</option>
                    <option value="proposal" <?php echo $mailEntityType === 'proposal' ? 'selected' : ''; ?>>Propuesta</option>
                    <option value="budget" <?php echo $mailEntityType === 'budget' ? 'selected' : ''; ?>>Presupuesto</option>
                    <option value="ticket" <?php echo $mailEntityType === 'ticket' ? 'selected' : ''; ?>>Ticket</option>
                </select>
            </div>
            <div>
                <label class="label-mono text-[10px] text-secondary block mb-1">Respuesta</label>
                <select name="needs_reply" data-core-select data-core-select-engine="native" data-core-select-search="false" data-core-select-placeholder="Respuesta" class="<?php echo ui_field_classes('select'); ?>">
                    <option value="">Todas</option>
                    <option value="1" <?php echo $mailNeedsReply === '1' ? 'selected' : ''; ?>>Pendientes</option>
                    <option value="0" <?php echo $mailNeedsReply === '0' ? 'selected' : ''; ?>>Estables</option>
                </select>
            </div>
            <div class="flex items-end gap-2">
                <input type="hidden" name="per_page" value="<?php echo (int) $mailPerPage; ?>">
                <button type="submit" class="<?php echo ui_button_classes('secondary', 'md'); ?>">Aplicar</button>
                <button
                    type="button"
                    hx-get="router.php?view=correo"
                    hx-target="#main-content"
                    hx-swap="innerHTML"
                    hx-push-url="admin.php?view=correo"
                    class="<?php echo ui_button_classes('secondary', 'md'); ?>"
                >Restablecer</button>
            </div>
        </form>

        <div class="overflow-x-auto rounded-[1.5rem] border border-secondary/10 bg-white/80">
            <table class="min-w-full text-sm">
                <thead class="bg-neutral/80">
                    <tr class="text-left label-mono text-[10px] uppercase tracking-[0.18em] text-secondary">
                        <th class="px-4 py-4">Hilo</th>
                        <th class="px-4 py-4">Buzón</th>
                        <th class="px-4 py-4">Entidad</th>
                        <th class="px-4 py-4">Estado</th>
                        <th class="px-4 py-4">Último inbound</th>
                        <th class="px-4 py-4">Actividad</th>
                        <th class="px-4 py-4 text-right">Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    <?php $items = is_array($mailThreadList['items'] ?? null) ? $mailThreadList['items'] : []; ?>
                    <?php if ($items === []): ?>
                        <tr>
                            <td colspan="7" class="px-4 py-8 text-center text-secondary">No hay hilos que encajen con el filtro actual.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($items as $thread): ?>
                            <?php
                            $threadEntityType = strtolower(trim((string) ($thread['primary_entity_type'] ?? '')));
                            $threadEntityId = max(0, (int) ($thread['primary_entity_id'] ?? 0));
                            $threadEntityKey = $threadEntityType . ':' . $threadEntityId;
                            $threadEntityLabel = trim((string) ($mailEntityLabels[$threadEntityKey] ?? ''));
                            $threadUrl = 'router.php?view=correo&action=mail_thread_detail&thread_id=' . (int) ($thread['id'] ?? 0) . ($mailThreadQueryString !== '' ? '&' . $mailThreadQueryString : '');
                            ?>
                            <tr class="border-t border-secondary/10 align-top">
                                <td class="px-4 py-4">
                                    <p class="text-sm font-semibold text-primary"><?php echo s((string) (($thread['subject'] ?? '') !== '' ? $thread['subject'] : 'Sin asunto')); ?></p>
                                    <p class="label-mono text-[10px] text-secondary mt-1">#<?php echo (int) ($thread['id'] ?? 0); ?> · <?php echo (int) ($thread['message_count'] ?? 0); ?> mensajes · <?php echo s((string) ($thread['direction_summary'] ?? 'mixed')); ?></p>
                                </td>
                                <td class="px-4 py-4 text-primary"><?php echo s((string) ($thread['mailbox_name'] ?? 'Buzón')); ?></td>
                                <td class="px-4 py-4">
                                    <?php if ($threadEntityType !== '' && $threadEntityId > 0): ?>
                                        <p class="text-primary"><?php echo s($threadEntityLabel !== '' ? $threadEntityLabel : ($threadEntityType . ' #' . $threadEntityId)); ?></p>
                                        <p class="label-mono text-[10px] text-secondary uppercase"><?php echo s($threadEntityType); ?> #<?php echo $threadEntityId; ?></p>
                                    <?php else: ?>
                                        <span class="text-secondary">Sin enlazar</span>
                                    <?php endif; ?>
                                </td>
                                <td class="px-4 py-4">
                                    <div class="flex flex-col gap-2">
                                        <span class="w-fit uppercase tracking-[0.18em] <?php echo ui_badge_classes(!empty($thread['needs_reply']) ? 'amber' : 'emerald', 'soft', 'sm'); ?>">
                                            <?php echo !empty($thread['needs_reply']) ? 'Requiere respuesta' : 'Estable'; ?>
                                        </span>
                                        <span class="label-mono text-[10px] text-secondary uppercase"><?php echo s((string) ($thread['status'] ?? 'open')); ?></span>
                                    </div>
                                </td>
                                <td class="px-4 py-4 text-secondary"><?php echo s((string) (($thread['latest_inbound_from'] ?? '') !== '' ? $thread['latest_inbound_from'] : 'Sin inbound')); ?></td>
                                <td class="px-4 py-4 text-secondary"><?php echo s(trim((string) ($thread['last_message_at'] ?? '')) !== '' ? date('d/m/Y H:i', strtotime((string) $thread['last_message_at'])) : 'Sin fecha'); ?></td>
                                <td class="px-4 py-4">
                                    <div class="flex justify-end">
                                        <button
                                            type="button"
                                            data-mail-thread-open="1"
                                            data-mail-thread-id="<?php echo (int) ($thread['id'] ?? 0); ?>"
                                            data-mail-thread-subject="<?php echo s((string) (($thread['subject'] ?? '') !== '' ? $thread['subject'] : 'Hilo de correo')); ?>"
                                            data-mail-thread-url="<?php echo s($threadUrl); ?>"
                                            class="<?php echo ui_button_classes('secondary', 'md'); ?>"
                                        >Abrir</button>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <div class="flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
            <div class="label-mono text-[10px] text-secondary uppercase">
                Mostrando <?php echo $items === [] ? 0 : (($mailPage - 1) * $mailPerPage) + 1; ?>-<?php echo min($mailPage * $mailPerPage, (int) ($mailThreadList['total'] ?? 0)); ?> de <?php echo (int) ($mailThreadList['total'] ?? 0); ?> hilos
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <label class="label-mono text-[10px] text-secondary uppercase">Por página</label>
                <select
                    name="per_page"
                    data-core-select
                    data-core-select-engine="native"
                    data-core-select-search="false"
                    data-core-select-placeholder="Por página"
                    hx-get="router.php?view=correo<?php echo $mailThreadQueryString !== '' ? '&' . $mailThreadQueryString : ''; ?>"
                    hx-include="[name='q'],[name='status'],[name='entity_type'],[name='needs_reply'],[name='mailbox_id']"
                    hx-vals='js:{ per_page: event.target.value }'
                    hx-target="#main-content"
                    hx-swap="innerHTML"
                    hx-push-url="true"
                    class="<?php echo ui_field_classes('select', 'md', 'auto'); ?>"
                >
                    <?php foreach ([10, 20, 50, 100] as $opt): ?>
                        <option value="<?php echo $opt; ?>" <?php echo $mailPerPage === $opt ? 'selected' : ''; ?>><?php echo $opt; ?></option>
                    <?php endforeach; ?>
                </select>
                <?php
                $prevPage = max(1, $mailPage - 1);
                $nextPage = min((int) ($mailThreadList['pages'] ?? 1), $mailPage + 1);
                $prevQuery = $mailThreadQuery;
                $prevQuery['page'] = (string) $prevPage;
                $nextQuery = $mailThreadQuery;
                $nextQuery['page'] = (string) $nextPage;
                ?>
                <button
                    type="button"
                    <?php if ($mailPage <= 1): ?>disabled<?php endif; ?>
                    hx-get="router.php?view=correo&<?php echo s(http_build_query(array_filter($prevQuery, static fn($value): bool => (string) $value !== ''))); ?>"
                    hx-target="#main-content"
                    hx-swap="innerHTML"
                    hx-push-url="true"
                    class="px-4 py-2 rounded-md border border-secondary/20 text-primary text-sm disabled:opacity-40 disabled:cursor-not-allowed"
                >Anterior</button>
                <span class="label-mono text-[10px] text-secondary uppercase">Página <?php echo (int) $mailPage; ?> de <?php echo (int) ($mailThreadList['pages'] ?? 1); ?></span>
                <button
                    type="button"
                    <?php if ($mailPage >= (int) ($mailThreadList['pages'] ?? 1)): ?>disabled<?php endif; ?>
                    hx-get="router.php?view=correo&<?php echo s(http_build_query(array_filter($nextQuery, static fn($value): bool => (string) $value !== ''))); ?>"
                    hx-target="#main-content"
                    hx-swap="innerHTML"
                    hx-push-url="true"
                    class="px-4 py-2 rounded-md border border-secondary/20 text-primary text-sm disabled:opacity-40 disabled:cursor-not-allowed"
                >Siguiente</button>
            </div>
        </div>
    </section>

    <?php if ($recentMailSyncRuns !== []): ?>
        <section class="rounded-[1.75rem] border border-secondary/10 bg-surface/95 p-6 shadow-[0_18px_60px_-40px_rgba(15,23,42,0.35)] space-y-4">
            <div class="flex items-center justify-between">
                <h2 class="font-display font-bold text-primary uppercase tracking-tight">Últimas sincronizaciones</h2>
                <span class="label-mono text-[10px] text-secondary uppercase">Runtime IMAP</span>
            </div>
            <div class="grid grid-cols-1 xl:grid-cols-2 gap-3">
                <?php foreach ($recentMailSyncRuns as $syncRun): ?>
                    <?php $syncOk = (string) ($syncRun['status'] ?? '') === 'ok'; ?>
                    <article class="rounded-2xl border <?php echo $syncOk ? 'border-secondary/10 bg-white/70' : 'border-red-500/20 bg-red-500/5'; ?> px-4 py-4">
                        <div class="flex items-start justify-between gap-3">
                            <div class="space-y-1">
                                <p class="label-mono text-[10px] text-secondary uppercase"><?php echo s((string) ($syncRun['mailbox_name'] ?? 'Buzón')); ?> · <?php echo s((string) ($syncRun['mode'] ?? 'incremental')); ?></p>
                                <p class="text-sm font-semibold <?php echo $syncOk ? 'text-primary' : 'text-red-700'; ?>"><?php echo $syncOk ? 'Sincronización completada' : 'Sincronización con error'; ?></p>
                                <p class="text-xs text-secondary">Procesados <?php echo (int) ($syncRun['processed_count'] ?? 0); ?> · hilos <?php echo (int) ($syncRun['created_threads'] ?? 0); ?> · mensajes <?php echo (int) ($syncRun['created_messages'] ?? 0); ?></p>
                            </div>
                            <div class="text-xs text-secondary whitespace-nowrap"><?php echo s(trim((string) ($syncRun['finished_at'] ?? '')) !== '' ? date('d/m/Y H:i', strtotime((string) $syncRun['finished_at'])) : 'Sin fecha'); ?></div>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        </section>
    <?php endif; ?>
</div>

<?php include __DIR__ . '/partials/mail_thread_slideover_bindings.php'; ?>
