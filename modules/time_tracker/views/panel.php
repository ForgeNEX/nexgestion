<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// modules/time_tracker/views/panel.php
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../actions/_common.php';

time_tracker_ensure_schema($pdo);
$userId = time_tracker_resolve_user_id();
$canManageTimeTracker = isset($gestor_modulos)
    && method_exists($gestor_modulos, 'tienePermiso')
    && $gestor_modulos->tienePermiso('time_tracker', 'time_tracker_panel.gestionar', (int) ($current_group_id ?? 0));

$actionOk = null;
$actionError = null;
if (isset($module_action_result) && is_array($module_action_result)) {
    $actionOk = $module_action_result['ok'] ?? false;
    $actionError = $module_action_result['error'] ?? null;
}

$defaultClientId = max(0, (int) ($_GET['client_id'] ?? 0));
$defaultProspectId = max(0, (int) ($_GET['prospect_id'] ?? 0));
if ($defaultProspectId > 0) {
    $defaultClientId = 0;
}
$historyDateFrom = trim((string) ($_GET['history_date_from'] ?? ''));
$historyDateTo = trim((string) ($_GET['history_date_to'] ?? ''));
$historyClientId = max(0, (int) ($_GET['history_client_id'] ?? 0));
$historyUserId = max(0, (int) ($_GET['history_user_id'] ?? 0));
if (!$canManageTimeTracker) {
    $historyUserId = 0;
}
$historyTab = strtolower(trim((string) ($_GET['tab'] ?? 'history')));
if (!in_array($historyTab, ['history', 'manual', 'stats'], true)) {
    $historyTab = 'history';
}

$clients = [];
$prospects = [];
$users = [];
$activeEntry = null;
$recentEntries = [];

try {
    $clientStmt = $pdo->query('SELECT id, name FROM clients ORDER BY name ASC LIMIT 600');
    $clients = $clientStmt ? $clientStmt->fetchAll(PDO::FETCH_ASSOC) : [];

    $prospectStmt = $pdo->query("SELECT id, name, status FROM prospects ORDER BY name ASC LIMIT 600");
    $prospects = $prospectStmt ? $prospectStmt->fetchAll(PDO::FETCH_ASSOC) : [];
    $usersStmt = $pdo->query("SELECT id, name, email FROM users ORDER BY name ASC LIMIT 600");
    $users = $usersStmt ? $usersStmt->fetchAll(PDO::FETCH_ASSOC) : [];

    $activeStmt = $pdo->prepare("\n        SELECT t.*, c.name AS client_name, p.name AS prospect_name\n        FROM mod_time_entries t\n        LEFT JOIN clients c ON c.id = t.client_id\n        LEFT JOIN prospects p ON p.id = t.prospect_id\n        WHERE t.user_id = :user_id AND t.status = 'running'\n        ORDER BY t.id DESC\n        LIMIT 1\n    ");
    $activeStmt->execute([':user_id' => $userId]);
    $activeEntry = $activeStmt->fetch(PDO::FETCH_ASSOC) ?: null;

    $recentSql = "\n        SELECT\n            t.*,\n            c.name AS client_name,\n            p.name AS prospect_name,\n            u.name AS user_name,\n            u.email AS user_email,\n            u.avatar_style AS user_avatar_style,\n            u.avatar_seed AS user_avatar_seed\n        FROM mod_time_entries t\n        LEFT JOIN clients c ON c.id = t.client_id\n        LEFT JOIN prospects p ON p.id = t.prospect_id\n        LEFT JOIN users u ON u.id = t.user_id\n        WHERE t.user_id = :user_id\n          AND t.status = 'stopped'\n    ";
    $historyScopedUserId = $userId;
    if ($historyUserId > 0) {
        $historyScopedUserId = $historyUserId;
    }
    $recentParams = [':user_id' => $historyScopedUserId];
    if ($historyDateFrom !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $historyDateFrom)) {
        $recentSql .= "\n AND DATE(t.end_at) >= :history_date_from";
        $recentParams[':history_date_from'] = $historyDateFrom;
    }
    if ($historyDateTo !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $historyDateTo)) {
        $recentSql .= "\n AND DATE(t.end_at) <= :history_date_to";
        $recentParams[':history_date_to'] = $historyDateTo;
    }
    if ($historyClientId > 0) {
        $recentSql .= "\n AND t.client_id = :history_client_id";
        $recentParams[':history_client_id'] = $historyClientId;
    }
    $recentSql .= "\n ORDER BY t.end_at DESC, t.id DESC";
    if ($historyDateFrom === '' && $historyDateTo === '' && $historyClientId === 0) {
        $recentSql .= "\n LIMIT 80";
    } else {
        $recentSql .= "\n LIMIT 500";
    }

    $recentStmt = $pdo->prepare($recentSql);
    $recentStmt->execute($recentParams);
    $recentEntries = $recentStmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    $actionError = 'Error al cargar los datos de control de tiempo.';
}

$todayTotalSeconds = 0;
foreach ($recentEntries as $entry) {
    $endAt = (string) ($entry['end_at'] ?? '');
    $dur = (int) ($entry['duration_sec'] ?? 0);
    if ($dur > 0 && $endAt !== '' && date('Y-m-d', strtotime($endAt)) === date('Y-m-d')) {
        $todayTotalSeconds += $dur;
    }
}
$statsTotalSeconds = 0;
$statsEntryCount = count($recentEntries);
$statsByClient = [];
$statsByLead = [];
foreach ($recentEntries as $entry) {
    $dur = max(0, (int) ($entry['duration_sec'] ?? 0));
    $statsTotalSeconds += $dur;

    $clientName = trim((string) ($entry['client_name'] ?? ''));
    $prospectName = trim((string) ($entry['prospect_name'] ?? ''));

    if ($clientName !== '') {
        if (!isset($statsByClient[$clientName])) {
            $statsByClient[$clientName] = 0;
        }
        $statsByClient[$clientName] += $dur;
    } elseif ($prospectName !== '') {
        if (!isset($statsByLead[$prospectName])) {
            $statsByLead[$prospectName] = 0;
        }
        $statsByLead[$prospectName] += $dur;
    } else {
        if (!isset($statsByClient['General'])) {
            $statsByClient['General'] = 0;
        }
        $statsByClient['General'] += $dur;
    }
}
arsort($statsByClient);
arsort($statsByLead);
$statsAvgSeconds = $statsEntryCount > 0 ? (int) floor($statsTotalSeconds / $statsEntryCount) : 0;

$activeRelationLabel = 'General';
if (is_array($activeEntry)) {
    $activeClientName = trim((string) ($activeEntry['client_name'] ?? ''));
    $activeProspectName = trim((string) ($activeEntry['prospect_name'] ?? ''));
    if ($activeProspectName !== '') {
        $activeRelationLabel = 'Lead: ' . $activeProspectName;
    } elseif ($activeClientName !== '') {
        $activeRelationLabel = 'Cliente: ' . $activeClientName;
    }
}
?>
<?php
    $moduleHeroKey = 'default';
    $moduleHeroTitle = 'Control de Tiempo';
    $moduleHeroDescription = 'Gestión operativa de Control de Tiempo.';
    $moduleHeroActionsHtml = '';
    include __DIR__ . '/../../../views/partials/module_hero.php';
?>

<div class="animate-in fade-in slide-in-from-bottom-2 duration-500 space-y-6">
    <?php if ($actionOk === true): ?>
        <div class="bg-emerald-500/10 border border-emerald-500/30 rounded-md px-4 py-3">
            <p class="label-mono text-[10px] text-emerald-700">Tiempo registrado correctamente.</p>
        </div>
    <?php elseif ($actionError): ?>
        <div class="bg-red-500/10 border border-red-500/30 rounded-md px-4 py-3">
            <p class="label-mono text-[10px] text-red-700"><?php echo s((string) $actionError); ?></p>
        </div>
    <?php endif; ?>

    <div class="flex flex-col md:flex-row md:items-end justify-between gap-4">
        <div class="flex items-center gap-2">
            <span class="px-3 py-2 rounded-md bg-neutral border border-secondary/20 label-mono text-[10px] text-secondary">Hoy</span>
            <span class="px-3 py-2 rounded-md bg-tertiary/10 border border-tertiary/30 label-mono text-[10px] text-tertiary font-bold"><?php echo s(time_tracker_format_duration((int) $todayTotalSeconds)); ?></span>
        </div>
    </div>

    <section class="bg-surface rounded-lg border <?php echo $activeEntry ? 'border-tertiary/50 ring-1 ring-tertiary/20' : 'border-secondary/10'; ?> p-5">
        <?php if ($activeEntry):
            $startRaw = trim((string) ($activeEntry['start_at'] ?? ''));
            $startTs = 0;
            if ($startRaw !== '') {
                $parsedTs = strtotime($startRaw);
                if ($parsedTs !== false && $parsedTs > 0) {
                    $startTs = (int) $parsedTs;
                }
            }
            if ($startTs <= 0 && isset($activeEntry['id'])) {
                try {
                    $activeId = (int) ($activeEntry['id'] ?? 0);
                    if ($activeId > 0) {
                        $driver = (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
                        if (strtolower($driver) === 'sqlite') {
                            $stmtTs = $pdo->prepare("SELECT CAST(strftime('%s', start_at) AS INTEGER) FROM mod_time_entries WHERE id = :id LIMIT 1");
                            $stmtTs->execute([':id' => $activeId]);
                        } else {
                            $stmtTs = $pdo->prepare("SELECT UNIX_TIMESTAMP(start_at) FROM mod_time_entries WHERE id = :id LIMIT 1");
                            $stmtTs->execute([':id' => $activeId]);
                        }
                        $dbTs = (int) ($stmtTs->fetchColumn() ?: 0);
                        if ($dbTs > 0) {
                            $startTs = $dbTs;
                        }
                    }
                } catch (Throwable $e) {
                    // noop
                }
            }
            if ($startTs <= 0) {
                $startTs = time();
            }
        ?>
            <div class="flex flex-col xl:flex-row xl:items-center justify-between gap-5">
                <div>
                    <h3 class="font-display font-bold text-tertiary uppercase flex items-center gap-2">
                        <span class="relative flex h-3 w-3">
                          <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-tertiary opacity-75"></span>
                          <span class="relative inline-flex rounded-full h-3 w-3 bg-tertiary"></span>
                        </span>
                        Cronómetro Activo
                    </h3>
                    <p class="text-sm text-primary mt-2"><strong><?php echo s($activeRelationLabel); ?></strong></p>
                    <?php if (!empty($activeEntry['start_note'])): ?>
                        <p class="text-xs text-secondary mt-1">Inicio: <?php echo s((string) $activeEntry['start_note']); ?></p>
                    <?php endif; ?>
                    <p class="label-mono text-[9px] text-secondary mt-2">Iniciado: <?php echo s(date('d/m/Y H:i', (int) $startTs)); ?></p>
                </div>

                <div class="flex items-center gap-4">
                    <div
                        id="time-tracker-live-counter"
                        class="text-4xl font-mono font-bold text-primary tracking-tight px-4 py-2 rounded-md border border-tertiary/40 bg-tertiary/10 shadow-[0_0_0_1px_rgba(99,102,241,0.15),0_0_18px_rgba(99,102,241,0.25)]"
                        hx-get="router.php?view=time_tracker_panel&action=live_counter&start_ts=<?php echo (int) $startTs; ?>"
                        hx-trigger="load, every 1s"
                        hx-swap="innerHTML"
                    >00:00:00</div>
                    <span class="px-2 py-1 rounded-md bg-tertiary text-white label-mono text-[9px] font-bold uppercase tracking-[0.14em] animate-pulse">En curso</span>
                    <form hx-post="router.php?view=time_tracker_panel&action=stop_timer" hx-target="#main-content" hx-swap="innerHTML" class="flex gap-2">
                        <input type="hidden" name="entry_id" value="<?php echo (int) ($activeEntry['id'] ?? 0); ?>">
                        <input type="text" name="end_note" placeholder="Nota final (opcional)" class="bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden w-52 hidden md:block">
                        <button type="submit" class="px-6 py-3 rounded-md bg-red-500 hover:bg-red-600 text-white font-display font-bold text-sm uppercase tracking-tight shadow-md transition-all">Detener</button>
                    </form>
                </div>
            </div>
        <?php else: ?>
            <div class="flex flex-col xl:flex-row xl:items-center justify-between gap-5">
                <div>
                    <h3 class="font-display font-bold text-primary uppercase">Iniciar seguimiento</h3>
                    <p class="label-mono text-[10px] text-secondary mt-1">Puedes asociar el tiempo a cliente o lead.</p>
                </div>

                <form hx-post="router.php?view=time_tracker_panel&action=start_timer" hx-target="#main-content" hx-swap="innerHTML" class="grid grid-cols-1 md:grid-cols-4 gap-2 w-full xl:w-auto">
                    <select id="time-start-client" name="client_id" class="bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden min-w-[200px]">
                        <option value="0">Cliente (opcional)</option>
                        <?php foreach ($clients as $client): ?>
                            <?php $cid = (int) ($client['id'] ?? 0); ?>
                            <option value="<?php echo $cid; ?>" <?php echo $defaultClientId === $cid ? 'selected' : ''; ?>><?php echo s((string) ($client['name'] ?? 'Cliente')); ?></option>
                        <?php endforeach; ?>
                    </select>
                    <select id="time-start-prospect" name="prospect_id" class="bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden min-w-[200px]">
                        <option value="0">Lead (opcional)</option>
                        <?php foreach ($prospects as $prospect): ?>
                            <?php $pid = (int) ($prospect['id'] ?? 0); ?>
                            <option value="<?php echo $pid; ?>" <?php echo $defaultProspectId === $pid ? 'selected' : ''; ?>><?php echo s((string) ($prospect['name'] ?? 'Lead')); ?></option>
                        <?php endforeach; ?>
                    </select>
                    <input type="text" name="start_note" placeholder="¿Qué vas a hacer?" class="bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden min-w-[220px] md:col-span-2 xl:col-span-1">
                    <button type="submit" class="px-6 py-2 rounded-md bg-tertiary text-white font-display font-bold text-sm uppercase tracking-tight hover:shadow-md transition-all">Iniciar</button>
                </form>
            </div>
        <?php endif; ?>
    </section>

    <div x-data="{ tab: '<?php echo s($historyTab); ?>' }" class="space-y-4">
        <div class="flex border-b border-secondary/10 gap-6">
            <button @click="tab = 'history'" :class="tab === 'history' ? 'border-primary text-primary' : 'border-transparent text-secondary hover:text-primary'" class="pb-2 border-b-2 label-mono text-[10px] uppercase transition-all">Historial</button>
            <button @click="tab = 'stats'" :class="tab === 'stats' ? 'border-primary text-primary' : 'border-transparent text-secondary hover:text-primary'" class="pb-2 border-b-2 label-mono text-[10px] uppercase transition-all">Estadísticas</button>
            <button @click="tab = 'manual'" :class="tab === 'manual' ? 'border-primary text-primary' : 'border-transparent text-secondary hover:text-primary'" class="pb-2 border-b-2 label-mono text-[10px] uppercase transition-all">Añadir Manual</button>
        </div>

        <section x-show="tab === 'history'" class="bg-surface rounded-lg border border-secondary/10 overflow-hidden">
            <form
                class="p-4 border-b border-secondary/10 bg-neutral/20 grid grid-cols-1 md:grid-cols-6 gap-3 items-end"
                hx-get="router.php"
                hx-target="#main-content"
                hx-swap="innerHTML"
                hx-push-url="true"
                hx-trigger="change delay:200ms, keyup changed delay:400ms from:input[data-core-datepicker]"
            >
                <input type="hidden" name="view" value="time_tracker_panel">
                <input type="hidden" name="tab" value="history">
                <div>
                    <label class="label-mono text-[9px] text-secondary block mb-1">Desde</label>
                    <input type="text" name="history_date_from" value="<?php echo s($historyDateFrom); ?>" data-core-datepicker data-core-datepicker-compact="true" data-core-datepicker-placeholder="Desde" data-core-datepicker-alt-format="d/m/Y" data-core-datepicker-value-format="Y-m-d" class="w-full bg-white px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
                </div>
                <div>
                    <label class="label-mono text-[9px] text-secondary block mb-1">Hasta</label>
                    <input type="text" name="history_date_to" value="<?php echo s($historyDateTo); ?>" data-core-datepicker data-core-datepicker-compact="true" data-core-datepicker-placeholder="Hasta" data-core-datepicker-alt-format="d/m/Y" data-core-datepicker-value-format="Y-m-d" class="w-full bg-white px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
                </div>
                <div>
                    <label class="label-mono text-[9px] text-secondary block mb-1">Cliente</label>
                    <select name="history_client_id" class="w-full bg-white px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
                        <option value="0">Todos</option>
                        <?php foreach ($clients as $client): ?>
                            <?php $filterClientId = (int) ($client['id'] ?? 0); ?>
                            <option value="<?php echo $filterClientId; ?>" <?php echo $historyClientId === $filterClientId ? 'selected' : ''; ?>><?php echo s((string) ($client['name'] ?? 'Cliente')); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <?php if ($canManageTimeTracker): ?>
                <div>
                    <label class="label-mono text-[9px] text-secondary block mb-1">Usuario</label>
                    <select name="history_user_id" class="w-full bg-white px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
                        <option value="0">Mi usuario</option>
                        <?php foreach ($users as $u): ?>
                            <?php $uid = (int) ($u['id'] ?? 0); $ul = trim((string) ($u['name'] ?? '')) !== '' ? (string) $u['name'] : (string) ($u['email'] ?? 'Usuario'); ?>
                            <option value="<?php echo $uid; ?>" <?php echo $historyUserId === $uid ? 'selected' : ''; ?>><?php echo s($ul); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <?php endif; ?>
                <div>
                    <button type="submit" class="w-full px-4 py-2 rounded-md bg-tertiary text-white label-mono text-[10px]">Actualizar</button>
                </div>
                <div>
                    <button
                        type="button"
                        class="w-full px-4 py-2 rounded-md bg-neutral border border-secondary/20 text-secondary label-mono text-[10px]"
                        hx-get="router.php?view=time_tracker_panel&tab=history"
                        hx-target="#main-content"
                        hx-swap="innerHTML"
                        hx-push-url="true"
                    >Limpiar</button>
                </div>
                <div>
                    <a
                        href="router.php?view=time_tracker_panel&action=export_csv&tab=history&history_date_from=<?php echo urlencode($historyDateFrom); ?>&history_date_to=<?php echo urlencode($historyDateTo); ?>&history_client_id=<?php echo (int) $historyClientId; ?>&history_user_id=<?php echo (int) $historyUserId; ?>"
                        class="inline-flex w-full justify-center px-4 py-2 rounded-md bg-white border border-secondary/20 text-secondary label-mono text-[10px]"
                    >Exportar CSV</a>
                </div>
            </form>
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse min-w-[980px]">
                    <thead>
                        <tr class="bg-neutral/40 border-b border-secondary/10">
                            <th class="px-5 py-3 label-mono text-secondary">Usuario</th>
                            <th class="px-5 py-3 label-mono text-secondary">Objeto</th>
                            <th class="px-5 py-3 label-mono text-secondary">Día</th>
                            <th class="px-5 py-3 label-mono text-secondary">Inicio</th>
                            <th class="px-5 py-3 label-mono text-secondary">Fin</th>
                            <th class="px-5 py-3 label-mono text-secondary text-right">Total</th>
                            <th class="px-5 py-3 label-mono text-secondary">Notas</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-secondary/10">
                        <?php if (empty($recentEntries)): ?>
                            <tr><td colspan="7" class="px-5 py-12 text-center label-mono text-[10px] text-secondary">No hay registros recientes.</td></tr>
                        <?php else: ?>
                            <?php foreach ($recentEntries as $entry): ?>
                                <?php
                                $userName = (string) ($entry['user_name'] ?? 'Usuario');
                                $userEmail = (string) ($entry['user_email'] ?? $userName);
                                $avatar = user_avatar_choice((string) ($entry['user_avatar_style'] ?? ''), (string) ($entry['user_avatar_seed'] ?? ''), $userEmail);
                                $avatarUrl = user_avatar_url((string) ($avatar['style'] ?? 'initials'), (string) ($avatar['seed'] ?? 'user'), 48);

                                $clientName = trim((string) ($entry['client_name'] ?? ''));
                                $prospectName = trim((string) ($entry['prospect_name'] ?? ''));
                                $objLabel = 'General';
                                $objClass = 'bg-neutral text-secondary border-secondary/20';
                                if ($prospectName !== '') {
                                    $objLabel = 'Lead: ' . $prospectName;
                                    $objClass = 'bg-sky-500/10 text-sky-700 border-sky-500/30';
                                } elseif ($clientName !== '') {
                                    $objLabel = 'Cliente: ' . $clientName;
                                    $objClass = 'bg-emerald-500/10 text-emerald-700 border-emerald-500/30';
                                }

                                $startAt = (string) ($entry['start_at'] ?? '');
                                $endAt = (string) ($entry['end_at'] ?? '');
                                $day = $startAt !== '' ? date('d/m/Y', strtotime($startAt)) : '---';
                                $startTime = $startAt !== '' ? date('H:i:s', strtotime($startAt)) : '---';
                                $endTime = $endAt !== '' ? date('H:i:s', strtotime($endAt)) : '---';
                                ?>
                                <tr class="hover:bg-neutral/20 transition-colors align-top">
                                    <td class="px-5 py-3">
                                        <div class="flex items-center gap-2">
                                            <img src="<?php echo s($avatarUrl); ?>" alt="<?php echo s($userName); ?>" class="w-8 h-8 rounded-xs border border-secondary/20 bg-surface object-cover">
                                            <div>
                                                <p class="text-sm font-semibold text-primary"><?php echo s($userName); ?></p>
                                                <p class="label-mono text-[8px] text-secondary">Detuvo: <?php echo s($userName); ?></p>
                                            </div>
                                        </div>
                                    </td>
                                    <td class="px-5 py-3">
                                        <span class="inline-flex px-2 py-1 rounded-xs border label-mono text-[9px] <?php echo s($objClass); ?>"><?php echo s($objLabel); ?></span>
                                    </td>
                                    <td class="px-5 py-3">
                                        <span class="inline-flex px-2.5 py-1.5 rounded-md border border-secondary/20 bg-white/70 font-mono text-xs text-primary"><?php echo s($day); ?></span>
                                    </td>
                                    <td class="px-5 py-3">
                                        <span class="inline-flex px-2.5 py-1.5 rounded-md border border-blue-500/30 bg-blue-500/10 font-mono text-xs text-blue-700"><?php echo s($startTime); ?></span>
                                    </td>
                                    <td class="px-5 py-3">
                                        <span class="inline-flex px-2.5 py-1.5 rounded-md border border-rose-500/30 bg-rose-500/10 font-mono text-xs text-rose-700"><?php echo s($endTime); ?></span>
                                    </td>
                                    <td class="px-5 py-3 text-right">
                                        <span class="inline-flex px-3 py-1.5 rounded-md border border-tertiary/30 bg-tertiary/10 font-mono text-sm font-bold text-tertiary"><?php echo s(time_tracker_format_duration((int) ($entry['duration_sec'] ?? 0))); ?></span>
                                    </td>
                                    <td class="px-5 py-3 text-xs text-secondary">
                                        <?php if (!empty($entry['start_note'])): ?>
                                            <p><span class="text-primary font-bold">Inicio:</span> <?php echo s((string) $entry['start_note']); ?></p>
                                        <?php endif; ?>
                                        <?php if (!empty($entry['end_note'])): ?>
                                            <p><span class="text-primary font-bold">Fin:</span> <?php echo s((string) $entry['end_note']); ?></p>
                                        <?php endif; ?>
                                        <?php if (empty($entry['start_note']) && empty($entry['end_note'])): ?>
                                            <p class="label-mono text-[9px] text-secondary">Sin notas</p>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </section>

        <section x-show="tab === 'stats'" class="bg-surface rounded-lg border border-secondary/10 p-5 space-y-4" style="display: none;">
            <form
                class="grid grid-cols-1 md:grid-cols-6 gap-3 items-end"
                hx-get="router.php"
                hx-target="#main-content"
                hx-swap="innerHTML"
                hx-push-url="true"
                hx-trigger="change delay:200ms, keyup changed delay:400ms from:input[data-core-datepicker]"
            >
                <input type="hidden" name="view" value="time_tracker_panel">
                <input type="hidden" name="tab" value="stats">
                <div>
                    <label class="label-mono text-[9px] text-secondary block mb-1">Desde</label>
                    <input type="text" name="history_date_from" value="<?php echo s($historyDateFrom); ?>" data-core-datepicker data-core-datepicker-compact="true" data-core-datepicker-placeholder="Desde" data-core-datepicker-alt-format="d/m/Y" data-core-datepicker-value-format="Y-m-d" class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
                </div>
                <div>
                    <label class="label-mono text-[9px] text-secondary block mb-1">Hasta</label>
                    <input type="text" name="history_date_to" value="<?php echo s($historyDateTo); ?>" data-core-datepicker data-core-datepicker-compact="true" data-core-datepicker-placeholder="Hasta" data-core-datepicker-alt-format="d/m/Y" data-core-datepicker-value-format="Y-m-d" class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
                </div>
                <div>
                    <label class="label-mono text-[9px] text-secondary block mb-1">Cliente</label>
                    <select name="history_client_id" class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
                        <option value="0">Todos</option>
                        <?php foreach ($clients as $client): ?>
                            <?php $statsClientId = (int) ($client['id'] ?? 0); ?>
                            <option value="<?php echo $statsClientId; ?>" <?php echo $historyClientId === $statsClientId ? 'selected' : ''; ?>><?php echo s((string) ($client['name'] ?? 'Cliente')); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <?php if ($canManageTimeTracker): ?>
                <div>
                    <label class="label-mono text-[9px] text-secondary block mb-1">Usuario</label>
                    <select name="history_user_id" class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
                        <option value="0">Mi usuario</option>
                        <?php foreach ($users as $u): ?>
                            <?php $uid = (int) ($u['id'] ?? 0); $ul = trim((string) ($u['name'] ?? '')) !== '' ? (string) $u['name'] : (string) ($u['email'] ?? 'Usuario'); ?>
                            <option value="<?php echo $uid; ?>" <?php echo $historyUserId === $uid ? 'selected' : ''; ?>><?php echo s($ul); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <?php endif; ?>
                <div>
                    <button type="submit" class="w-full px-4 py-2 rounded-md bg-tertiary text-white label-mono text-[10px]">Actualizar</button>
                </div>
                <div>
                    <button type="button" class="w-full px-4 py-2 rounded-md bg-neutral border border-secondary/20 text-secondary label-mono text-[10px]" hx-get="router.php?view=time_tracker_panel&tab=stats" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true">Limpiar</button>
                </div>
                <div>
                    <a
                        href="router.php?view=time_tracker_panel&action=export_csv&tab=stats&history_date_from=<?php echo urlencode($historyDateFrom); ?>&history_date_to=<?php echo urlencode($historyDateTo); ?>&history_client_id=<?php echo (int) $historyClientId; ?>&history_user_id=<?php echo (int) $historyUserId; ?>"
                        class="inline-flex w-full justify-center px-4 py-2 rounded-md bg-white border border-secondary/20 text-secondary label-mono text-[10px]"
                    >Exportar CSV</a>
                </div>
            </form>

            <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
                <div class="rounded-md border border-secondary/20 bg-neutral/30 p-4">
                    <p class="label-mono text-[9px] text-secondary">Total acumulado</p>
                    <p class="text-2xl font-display font-bold text-primary mt-1"><?php echo s(time_tracker_format_duration($statsTotalSeconds)); ?></p>
                </div>
                <div class="rounded-md border border-secondary/20 bg-neutral/30 p-4">
                    <p class="label-mono text-[9px] text-secondary">Registros</p>
                    <p class="text-2xl font-display font-bold text-primary mt-1"><?php echo s((string) $statsEntryCount); ?></p>
                </div>
                <div class="rounded-md border border-secondary/20 bg-neutral/30 p-4">
                    <p class="label-mono text-[9px] text-secondary">Promedio por registro</p>
                    <p class="text-2xl font-display font-bold text-primary mt-1"><?php echo s(time_tracker_format_duration($statsAvgSeconds)); ?></p>
                </div>
            </div>

            <div class="grid grid-cols-1 xl:grid-cols-2 gap-4">
                <div class="rounded-md border border-secondary/20 overflow-hidden">
                    <div class="px-4 py-3 bg-neutral/40 border-b border-secondary/10">
                        <p class="label-mono text-[10px] text-secondary">Top clientes por tiempo</p>
                    </div>
                    <div class="divide-y divide-secondary/10">
                        <?php if (empty($statsByClient)): ?>
                            <p class="px-4 py-6 text-xs text-secondary">Sin datos para los filtros actuales.</p>
                        <?php else: ?>
                            <?php $rank = 0; foreach ($statsByClient as $name => $seconds): $rank++; if ($rank > 8) { break; } ?>
                                <div class="px-4 py-3 flex items-center justify-between gap-3">
                                    <p class="text-sm text-primary truncate"><?php echo s((string) $name); ?></p>
                                    <span class="label-mono text-[10px] text-tertiary font-bold"><?php echo s(time_tracker_format_duration((int) $seconds)); ?></span>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="rounded-md border border-secondary/20 overflow-hidden">
                    <div class="px-4 py-3 bg-neutral/40 border-b border-secondary/10">
                        <p class="label-mono text-[10px] text-secondary">Top leads por tiempo</p>
                    </div>
                    <div class="divide-y divide-secondary/10">
                        <?php if (empty($statsByLead)): ?>
                            <p class="px-4 py-6 text-xs text-secondary">Sin datos para los filtros actuales.</p>
                        <?php else: ?>
                            <?php $leadRank = 0; foreach ($statsByLead as $name => $seconds): $leadRank++; if ($leadRank > 8) { break; } ?>
                                <div class="px-4 py-3 flex items-center justify-between gap-3">
                                    <p class="text-sm text-primary truncate"><?php echo s((string) $name); ?></p>
                                    <span class="label-mono text-[10px] text-tertiary font-bold"><?php echo s(time_tracker_format_duration((int) $seconds)); ?></span>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </section>

        <section x-show="tab === 'manual'" class="bg-surface rounded-lg border border-secondary/10 p-5" style="display: none;">
            <h3 class="font-display font-bold text-primary uppercase tracking-tight mb-4">Añadir tiempo pasado</h3>
            <form hx-post="router.php?view=time_tracker_panel&action=manual_add" hx-target="#main-content" hx-swap="innerHTML" class="space-y-4 max-w-3xl">
                <input type="hidden" name="tab" value="manual">
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label class="label-mono text-[10px] text-secondary block mb-1">Cliente</label>
                        <select id="time-manual-client" name="client_id" class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
                            <option value="0">Sin cliente</option>
                            <?php foreach ($clients as $client): ?>
                                <?php $cid = (int) ($client['id'] ?? 0); ?>
                                <option value="<?php echo $cid; ?>" <?php echo $defaultClientId === $cid ? 'selected' : ''; ?>><?php echo s((string) ($client['name'] ?? 'Cliente')); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label class="label-mono text-[10px] text-secondary block mb-1">Lead</label>
                        <select id="time-manual-prospect" name="prospect_id" class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
                            <option value="0">Sin lead</option>
                            <?php foreach ($prospects as $prospect): ?>
                                <?php $pid = (int) ($prospect['id'] ?? 0); ?>
                                <option value="<?php echo $pid; ?>" <?php echo $defaultProspectId === $pid ? 'selected' : ''; ?>><?php echo s((string) ($prospect['name'] ?? 'Lead')); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="md:col-span-2">
                        <label class="label-mono text-[10px] text-secondary block mb-1">Nota / Descripción</label>
                        <input type="text" name="start_note" placeholder="¿Qué hiciste?" class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
                    </div>
                    <div>
                        <label class="label-mono text-[10px] text-secondary block mb-1">Inicio (fecha y hora) *</label>
                        <input type="text" name="start_at" required value="<?php echo date('Y-m-d\\TH:i'); ?>" data-core-datepicker data-core-datepicker-compact="true" data-core-datepicker-presets="now,+1h,+8h,clear" data-core-datepicker-enable-time="true" data-core-datepicker-alt-format="d/m/Y H:i" data-core-datepicker-value-format="Y-m-d\TH:i" data-core-datepicker-placeholder="Inicio" class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
                    </div>
                    <div>
                        <label class="label-mono text-[10px] text-secondary block mb-1">Fin o duración *</label>
                        <div class="flex gap-2">
                            <input type="text" name="end_at" data-core-datepicker data-core-datepicker-compact="true" data-core-datepicker-presets="+1h,+8h,+1d,clear" data-core-datepicker-enable-time="true" data-core-datepicker-alt-format="d/m/Y H:i" data-core-datepicker-value-format="Y-m-d\TH:i" data-core-datepicker-placeholder="Fin" class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden" title="Deja vacío si usas duración">
                            <span class="self-center text-secondary label-mono text-[10px]">o</span>
                            <input type="text" name="duration" placeholder="2h 30m" class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden" title="Usa este campo si no indicas hora de fin">
                        </div>
                    </div>
                </div>
                <div class="flex justify-end pt-2">
                    <button type="submit" class="px-6 py-2 rounded-md bg-tertiary text-white font-display font-bold text-sm uppercase tracking-tight hover:shadow-md transition-all">Guardar registro</button>
                </div>
            </form>
        </section>
    </div>
</div>

<script>
(() => {
    const pairs = [
        ['time-start-client', 'time-start-prospect'],
        ['time-manual-client', 'time-manual-prospect']
    ];

    pairs.forEach(([clientId, prospectId]) => {
        const clientEl = document.getElementById(clientId);
        const prospectEl = document.getElementById(prospectId);
        if (!clientEl || !prospectEl) return;

        clientEl.addEventListener('change', () => {
            if (String(clientEl.value || '0') !== '0') {
                prospectEl.value = '0';
            }
        });
        prospectEl.addEventListener('change', () => {
            if (String(prospectEl.value || '0') !== '0') {
                clientEl.value = '0';
            }
        });
    });
})();
</script>
