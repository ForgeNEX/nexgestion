<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// views/spotlight.php - Resultados de búsqueda global para modal spotlight

/** @var PDO $pdo */
require_once __DIR__ . '/../db.php';
use App\Search\SearchService;

$q = trim((string) ($_GET['q'] ?? ''));
$isCommandMode = str_starts_with($q, '>');
$commandRaw = $isCommandMode ? trim(mb_substr($q, 1, null, 'UTF-8')) : '';

if (!function_exists('spotlight_can')) {
    function spotlight_can(string $permission, string $module = 'crm_core'): bool
    {
        global $gestor_modulos, $current_group_id;
        if (!isset($gestor_modulos) || !method_exists($gestor_modulos, 'tienePermiso')) {
            return true;
        }
        return (bool) $gestor_modulos->tienePermiso($module, $permission, isset($current_group_id) ? (int) $current_group_id : null);
    }
}

function spotlight_highlight(string $text, string $query): string
{
    $query = trim($query);
    if ($query === '') {
        return s($text);
    }

    $pattern = '/(' . preg_quote($query, '/') . ')/iu';
    $parts = preg_split($pattern, $text, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY);
    if (!is_array($parts) || empty($parts)) {
        return s($text);
    }

    $result = '';
    foreach ($parts as $part) {
        if (preg_match($pattern, $part)) {
            $result .= '<mark class="bg-tertiary/15 text-primary px-0.5 rounded-xs">' . s($part) . '</mark>';
        } else {
            $result .= s($part);
        }
    }

    return $result;
}

function spotlight_score(array $fields, string $query): int
{
    $query = mb_strtolower(trim($query), 'UTF-8');
    if ($query === '') {
        return 0;
    }

    $score = 0;
    foreach ($fields as $field) {
        $value = mb_strtolower((string) $field, 'UTF-8');
        if ($value === '') {
            continue;
        }

        if ($value === $query) {
            $score += 100;
            continue;
        }

        if (str_starts_with($value, $query)) {
            $score += 60;
            continue;
        }

        if (str_contains($value, $query)) {
            $score += 20;
        }
    }

    return $score;
}

if ($q === ''):
?>
    <div class="p-4">
        <p class="label-mono text-[10px] text-secondary">Escribe para buscar en usuarios, clientes, leads, tareas, notas, calendario y tickets.</p>
        <p class="label-mono text-[10px] text-secondary mt-1">Modo comando: <code>&gt; ir clientes</code> · <code>&gt; tarea Llamar a proveedor</code></p>
        <div class="mt-3 grid grid-cols-1 md:grid-cols-3 gap-2">
            <button hx-get="router.php?view=usuarios" hx-target="#main-content" class="text-left px-3 py-2 rounded-md border border-secondary/20 hover:border-tertiary/40 transition-all">
                <span class="<?php echo ui_badge_classes('special', 'soft', 'sm'); ?>">Usuarios</span>
            </button>
            <button hx-get="router.php?view=clientes&modo=lista" hx-target="#main-content" class="text-left px-3 py-2 rounded-md border border-secondary/20 hover:border-tertiary/40 transition-all">
                <span class="<?php echo ui_badge_classes('success', 'soft', 'sm'); ?>">Clientes</span>
            </button>
            <button hx-get="router.php?view=prospectos&modo=lista" hx-target="#main-content" class="text-left px-3 py-2 rounded-md border border-secondary/20 hover:border-tertiary/40 transition-all">
                <span class="<?php echo ui_badge_classes('info', 'soft', 'sm'); ?>">Leads</span>
            </button>
        </div>
    </div>
<?php
    return;
endif;

if ($isCommandMode):
    $command = mb_strtolower($commandRaw, 'UTF-8');
    $tokens = preg_split('/\s+/', $command, -1, PREG_SPLIT_NO_EMPTY);
    if (!is_array($tokens)) {
        $tokens = [];
    }
    $verb = (string) ($tokens[0] ?? '');
    $arg = trim((string) mb_substr($commandRaw, mb_strlen($verb, 'UTF-8'), null, 'UTF-8'));

    $navCommands = [];
    $addNav = static function (array &$list, string $label, string $hint, string $hxGet, string $pushUrl): void {
        $list[] = ['label' => $label, 'hint' => $hint, 'hx_get' => $hxGet, 'push_url' => $pushUrl];
    };

    if ($command === '' || str_starts_with('ir', $verb) || $verb === 'abrir' || $verb === 'go') {
        if (($command === '' || str_contains($command, 'panel') || str_contains($command, 'dashboard')) && spotlight_can('dashboard.ver')) {
            $addNav($navCommands, 'Ir a Panel', 'Abrir dashboard', 'router.php?view=dashboard', 'admin.php?view=dashboard');
        }
        if (($command === '' || str_contains($command, 'cliente')) && spotlight_can('clientes.ver')) {
            $addNav($navCommands, 'Ir a Clientes', 'Abrir lista de clientes', 'router.php?view=clientes&modo=lista', 'admin.php?view=clientes');
        }
        if (($command === '' || str_contains($command, 'lead') || str_contains($command, 'prospect')) && spotlight_can('prospectos.ver')) {
            $addNav($navCommands, 'Ir a Leads', 'Abrir lista de leads', 'router.php?view=prospectos&modo=lista', 'admin.php?view=prospectos');
        }
        if (($command === '' || str_contains($command, 'tarea')) && spotlight_can('tareas.ver')) {
            $addNav($navCommands, 'Ir a Tareas', 'Abrir lista de tareas', 'router.php?view=tareas&modo=lista&reset_view=1', 'admin.php?view=tareas&modo=lista&reset_view=1');
        }
        if (($command === '' || str_contains($command, 'calend')) && spotlight_can('calendario.ver')) {
            $addNav($navCommands, 'Ir a Calendario', 'Abrir planificador', 'router.php?view=calendario', 'admin.php?view=calendario');
        }
        if (($command === '' || str_contains($command, 'nota')) && spotlight_can('notas.ver')) {
            $addNav($navCommands, 'Ir a Notas', 'Abrir repositorio de notas', 'router.php?view=notas', 'admin.php?view=notas');
        }
        if (($command === '' || str_contains($command, 'ticket')) && spotlight_can('tickets.ver')) {
            $addNav($navCommands, 'Ir a Tickets', 'Abrir soporte', 'router.php?view=tickets', 'admin.php?view=tickets');
        }
        if (($command === '' || str_contains($command, 'medio') || str_contains($command, 'archivo')) && spotlight_can('media.ver')) {
            $navCommands[] = ['label' => 'Abrir Medios', 'hint' => 'Explorador de archivos', 'utility' => 'media'];
        }
        if (($command === '' || str_contains($command, 'intranet')) && spotlight_can('intranet.ver')) {
            $addNav($navCommands, 'Ir a Intranet', 'Abrir noticias internas', 'router.php?view=intranet', 'admin.php?view=intranet');
        }
        if (($command === '' || str_contains($command, 'pizarra')) && spotlight_can('whiteboards.ver')) {
            $addNav($navCommands, 'Ir a Pizarras', 'Abrir pizarras colaborativas', 'router.php?view=whiteboards', 'admin.php?view=whiteboards');
        }
        if (($command === '' || str_contains($command, 'presupuesto') || str_contains($command, 'propuesta')) && spotlight_can('propuestas_presupuestos.ver')) {
            $addNav($navCommands, 'Ir a Propuestas y presupuestos', 'Abrir documentos comerciales', 'router.php?view=propuestas_presupuestos', 'admin.php?view=propuestas_presupuestos');
        }
        if (($command === '' || str_contains($command, 'reserva') || str_contains($command, 'cita')) && spotlight_can('booking_panel.ver', 'booking')) {
            $addNav($navCommands, 'Ir a Reservas y citas', 'Abrir agenda de reservas', 'router.php?view=booking_panel', 'admin.php?view=booking_panel');
        }
        if (($command === '' || str_contains($command, 'campaña') || str_contains($command, 'email')) && spotlight_can('mensajes.ver')) {
            $addNav($navCommands, 'Ir a Campañas Email', 'Abrir campañas', 'router.php?view=mensajes', 'admin.php?view=mensajes');
        }
        if ($command === '' || str_contains($command, 'ayuda')) {
        }
    }

    $isTaskCommand = in_array($verb, ['tarea', 'task', 'todo', 'nueva_tarea', 'nuevatarea', 'tc'], true)
        || str_starts_with($command, 'nueva tarea')
        || str_starts_with($command, 'crear tarea');
    $taskTitle = $arg;
    if (str_starts_with($command, 'nueva tarea')) {
        $taskTitle = trim((string) mb_substr($commandRaw, mb_strlen('nueva tarea', 'UTF-8'), null, 'UTF-8'));
    } elseif (str_starts_with($command, 'crear tarea')) {
        $taskTitle = trim((string) mb_substr($commandRaw, mb_strlen('crear tarea', 'UTF-8'), null, 'UTF-8'));
    }
    $isCreateClientCommand = str_starts_with($command, 'cliente nuevo')
        || str_starts_with($command, 'nuevo cliente')
        || str_starts_with($command, 'crear cliente');
    $isCreateLeadCommand = str_starts_with($command, 'lead nuevo')
        || str_starts_with($command, 'nuevo lead')
        || str_starts_with($command, 'crear lead')
        || str_starts_with($command, 'prospecto nuevo');
    $isOpenClientById = (bool) preg_match('/^(ir\s+)?(cliente|c)\s+#?(\d+)$/u', $command, $mClientId);
    $isOpenLeadById = (bool) preg_match('/^(ir\s+)?(lead|prospecto|l)\s+#?(\d+)$/u', $command, $mLeadId);
    $isTaskStatusCommand = (bool) preg_match('/^(tarea|task|t)\s+#?(\d+)\s+([a-z_]+)$/u', $command, $mTaskStatus);
    $taskStatusTaskId = $isTaskStatusCommand ? (int) ($mTaskStatus[2] ?? 0) : 0;
    $taskStatusWord = $isTaskStatusCommand ? mb_strtolower((string) ($mTaskStatus[3] ?? ''), 'UTF-8') : '';
    $taskStatusMap = [
        'done' => 'realizada',
        'completa' => 'realizada',
        'completada' => 'realizada',
        'realizada' => 'realizada',
        'open' => 'por_hacer',
        'todo' => 'por_hacer',
        'pendiente' => 'por_hacer',
        'reopen' => 'por_hacer',
        'por_hacer' => 'por_hacer',
    ];
    $taskStatusTarget = $taskStatusMap[$taskStatusWord] ?? '';
    $clientNameQuick = '';
    if ($isCreateClientCommand) {
        if (str_starts_with($command, 'cliente nuevo')) {
            $clientNameQuick = trim((string) mb_substr($commandRaw, mb_strlen('cliente nuevo', 'UTF-8'), null, 'UTF-8'));
        } elseif (str_starts_with($command, 'nuevo cliente')) {
            $clientNameQuick = trim((string) mb_substr($commandRaw, mb_strlen('nuevo cliente', 'UTF-8'), null, 'UTF-8'));
        } else {
            $clientNameQuick = trim((string) mb_substr($commandRaw, mb_strlen('crear cliente', 'UTF-8'), null, 'UTF-8'));
        }
    }
    $leadNameQuick = '';
    if ($isCreateLeadCommand) {
        if (str_starts_with($command, 'lead nuevo')) {
            $leadNameQuick = trim((string) mb_substr($commandRaw, mb_strlen('lead nuevo', 'UTF-8'), null, 'UTF-8'));
        } elseif (str_starts_with($command, 'nuevo lead')) {
            $leadNameQuick = trim((string) mb_substr($commandRaw, mb_strlen('nuevo lead', 'UTF-8'), null, 'UTF-8'));
        } elseif (str_starts_with($command, 'crear lead')) {
            $leadNameQuick = trim((string) mb_substr($commandRaw, mb_strlen('crear lead', 'UTF-8'), null, 'UTF-8'));
        } else {
            $leadNameQuick = trim((string) mb_substr($commandRaw, mb_strlen('prospecto nuevo', 'UTF-8'), null, 'UTF-8'));
        }
    }
    $openClientId = $isOpenClientById ? (int) ($mClientId[3] ?? 0) : 0;
    $openLeadId = $isOpenLeadById ? (int) ($mLeadId[3] ?? 0) : 0;
    ?>
    <div class="p-3 space-y-3">
        <p class="label-mono text-[10px] text-secondary">Modo comando activo</p>

        <?php if (!empty($navCommands)): ?>
            <section class="rounded-md border border-secondary/20 overflow-hidden">
                <header class="px-3 py-2 bg-neutral/30 border-b border-secondary/10">
                    <span class="<?php echo ui_badge_classes('success', 'soft', 'sm'); ?>">Navegación</span>
                </header>
                <div class="divide-y divide-secondary/10">
                    <?php foreach ($navCommands as $cmd): ?>
                        <?php if (($cmd['utility'] ?? '') === 'media'): ?>
                        <a href="admin.php?view=media" data-media-utility-open="1" data-spotlight-go="1" class="block w-full text-left px-3 py-2 hover:bg-neutral/40 transition-all">
                            <p class="text-sm font-semibold text-primary"><?php echo s((string) $cmd['label']); ?></p>
                            <p class="label-mono text-[9px] text-secondary"><?php echo s((string) $cmd['hint']); ?></p>
                        </a>
                        <?php else: ?>
                        <button
                            hx-get="<?php echo s((string) ($cmd['hx_get'] ?? 'router.php?view=dashboard')); ?>"
                            hx-target="#main-content"
                            hx-push-url="<?php echo s((string) ($cmd['push_url'] ?? 'admin.php?view=dashboard')); ?>"
                            data-spotlight-go="1"
                            class="w-full text-left px-3 py-2 hover:bg-neutral/40 transition-all"
                        >
                            <p class="text-sm font-semibold text-primary"><?php echo s((string) ($cmd['label'] ?? 'Ir')); ?></p>
                            <p class="label-mono text-[9px] text-secondary"><?php echo s((string) ($cmd['hint'] ?? '')); ?></p>
                        </button>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </div>
            </section>
        <?php endif; ?>

        <?php if ($isTaskCommand && spotlight_can('tareas.crear')): ?>
            <section class="rounded-md border border-secondary/20 overflow-hidden">
                <header class="px-3 py-2 bg-neutral/30 border-b border-secondary/10">
                    <span class="<?php echo ui_badge_classes('warning', 'soft', 'sm'); ?>">Acción rápida</span>
                </header>
                <div class="p-3">
                    <?php if ($taskTitle === ''): ?>
                        <p class="label-mono text-[10px] text-secondary">Indica título: <code>&gt; tarea Llamar a cliente</code></p>
                    <?php else: ?>
                        <form
                            hx-post="router.php?view=tareas&action=create"
                            hx-target="#main-content"
                            hx-push-url="admin.php?view=tareas"
                            class="space-y-2"
                        >
                            <input type="hidden" name="title" value="<?php echo s($taskTitle); ?>">
                            <input type="hidden" name="description" value="Creada desde Spotlight">
                            <input type="hidden" name="status" value="por_hacer">
                            <input type="hidden" name="priority" value="media">
                            <button
                                type="submit"
                                data-spotlight-go="1"
                                class="w-full text-left px-3 py-2 rounded-md border border-amber-500/30 bg-amber-500/10 hover:bg-amber-500/20 transition-all"
                            >
                                <p class="text-sm font-semibold text-primary">Crear tarea: <?php echo s($taskTitle); ?></p>
                                <p class="label-mono text-[9px] text-secondary">Estado por hacer · Prioridad media</p>
                            </button>
                        </form>
                    <?php endif; ?>
                </div>
            </section>
        <?php endif; ?>

        <?php if ($isTaskStatusCommand && spotlight_can('tareas.editar')): ?>
            <section class="rounded-md border border-secondary/20 overflow-hidden">
                <header class="px-3 py-2 bg-neutral/30 border-b border-secondary/10">
                    <span class="<?php echo ui_badge_classes('warning', 'soft', 'sm'); ?>">Estado de tarea</span>
                </header>
                <div class="p-3">
                    <?php if ($taskStatusTaskId <= 0 || $taskStatusTarget === ''): ?>
                        <p class="label-mono text-[10px] text-secondary">Formato: <code>&gt; tarea 891 done</code> o <code>&gt; t 891 open</code></p>
                    <?php else: ?>
                        <form
                            hx-post="router.php?view=tareas&action=update_status"
                            hx-target="#main-content"
                            hx-push-url="admin.php?view=tareas"
                            class="space-y-2"
                        >
                            <input type="hidden" name="id" value="<?php echo $taskStatusTaskId; ?>">
                            <input type="hidden" name="status" value="<?php echo s($taskStatusTarget); ?>">
                            <button
                                type="submit"
                                data-spotlight-go="1"
                                class="w-full text-left px-3 py-2 rounded-md border border-amber-500/30 bg-amber-500/10 hover:bg-amber-500/20 transition-all"
                            >
                                <p class="text-sm font-semibold text-primary">Tarea #<?php echo $taskStatusTaskId; ?> → <?php echo $taskStatusTarget === 'realizada' ? 'realizada' : 'por hacer'; ?></p>
                                <p class="label-mono text-[9px] text-secondary">Actualizar estado desde Spotlight</p>
                            </button>
                        </form>
                    <?php endif; ?>
                </div>
            </section>
        <?php endif; ?>

        <?php if ($isCreateClientCommand && spotlight_can('clientes.crear')): ?>
            <section class="rounded-md border border-secondary/20 overflow-hidden">
                <header class="px-3 py-2 bg-neutral/30 border-b border-secondary/10">
                    <span class="<?php echo ui_badge_classes('success', 'soft', 'sm'); ?>">Alta rápida cliente</span>
                </header>
                <div class="p-3">
                    <?php if ($clientNameQuick === ''): ?>
                        <p class="label-mono text-[10px] text-secondary">Indica nombre: <code>&gt; cliente nuevo Acme SL</code></p>
                    <?php else: ?>
                        <form hx-post="router.php?view=clientes&action=create" hx-target="#main-content" hx-push-url="admin.php?view=clientes" class="space-y-2">
                            <input type="hidden" name="name" value="<?php echo s($clientNameQuick); ?>">
                            <input type="hidden" name="client_type" value="persona">
                            <input type="hidden" name="lifecycle_stage" value="cliente">
                            <button type="submit" data-spotlight-go="1" class="w-full text-left px-3 py-2 rounded-md border border-emerald-500/30 bg-emerald-500/10 hover:bg-emerald-500/20 transition-all">
                                <p class="text-sm font-semibold text-primary">Crear cliente: <?php echo s($clientNameQuick); ?></p>
                                <p class="label-mono text-[9px] text-secondary">Tipo persona · Etapa cliente</p>
                            </button>
                        </form>
                    <?php endif; ?>
                </div>
            </section>
        <?php endif; ?>

        <?php if ($isCreateLeadCommand && spotlight_can('prospectos.crear')): ?>
            <section class="rounded-md border border-secondary/20 overflow-hidden">
                <header class="px-3 py-2 bg-neutral/30 border-b border-secondary/10">
                    <span class="<?php echo ui_badge_classes('info', 'soft', 'sm'); ?>">Alta rápida lead</span>
                </header>
                <div class="p-3">
                    <?php if ($leadNameQuick === ''): ?>
                        <p class="label-mono text-[10px] text-secondary">Indica nombre: <code>&gt; lead nuevo Contacto web</code></p>
                    <?php else: ?>
                        <form hx-post="router.php?view=prospectos&action=create" hx-target="#main-content" hx-push-url="admin.php?view=prospectos" class="space-y-2">
                            <input type="hidden" name="name" value="<?php echo s($leadNameQuick); ?>">
                            <input type="hidden" name="prospect_type" value="persona">
                            <input type="hidden" name="status" value="nuevo">
                            <input type="hidden" name="source" value="spotlight">
                            <button type="submit" data-spotlight-go="1" class="w-full text-left px-3 py-2 rounded-md border border-blue-500/30 bg-blue-500/10 hover:bg-blue-500/20 transition-all">
                                <p class="text-sm font-semibold text-primary">Crear lead: <?php echo s($leadNameQuick); ?></p>
                                <p class="label-mono text-[9px] text-secondary">Estado nuevo · Fuente spotlight</p>
                            </button>
                        </form>
                    <?php endif; ?>
                </div>
            </section>
        <?php endif; ?>

        <?php if ($isOpenClientById && $openClientId > 0 && spotlight_can('clientes.ver')): ?>
            <section class="rounded-md border border-secondary/20 overflow-hidden">
                <header class="px-3 py-2 bg-neutral/30 border-b border-secondary/10">
                    <span class="<?php echo ui_badge_classes('special', 'soft', 'sm'); ?>">Abrir por ID</span>
                </header>
                <button
                    hx-get="router.php?view=clientes&modo=detalle&id=<?php echo $openClientId; ?>"
                    hx-target="#main-content"
                    hx-push-url="admin.php?view=clientes"
                    data-spotlight-go="1"
                    class="w-full text-left px-3 py-2 hover:bg-neutral/40 transition-all"
                >
                    <p class="text-sm font-semibold text-primary">Abrir cliente #<?php echo $openClientId; ?></p>
                    <p class="label-mono text-[9px] text-secondary">Ficha integral de cliente</p>
                </button>
            </section>
        <?php endif; ?>

        <?php if ($isOpenLeadById && $openLeadId > 0 && spotlight_can('prospectos.ver')): ?>
            <section class="rounded-md border border-secondary/20 overflow-hidden">
                <header class="px-3 py-2 bg-neutral/30 border-b border-secondary/10">
                    <span class="<?php echo ui_badge_classes('special', 'soft', 'sm'); ?>">Abrir por ID</span>
                </header>
                <button
                    hx-get="router.php?view=prospectos&modo=detalle&id=<?php echo $openLeadId; ?>"
                    hx-target="#main-content"
                    hx-push-url="admin.php?view=prospectos"
                    data-spotlight-go="1"
                    class="w-full text-left px-3 py-2 hover:bg-neutral/40 transition-all"
                >
                    <p class="text-sm font-semibold text-primary">Abrir lead #<?php echo $openLeadId; ?></p>
                    <p class="label-mono text-[9px] text-secondary">Ficha de prospecto</p>
                </button>
            </section>
        <?php endif; ?>

        <?php if (empty($navCommands) && !$isTaskCommand && !$isTaskStatusCommand && !$isCreateClientCommand && !$isCreateLeadCommand && !$isOpenClientById && !$isOpenLeadById): ?>
            <div class="px-3 py-4 rounded-md border border-secondary/20">
                <p class="label-mono text-[10px] text-secondary mb-2">Comando no reconocido.</p>
                <p class="label-mono text-[10px] text-secondary">Prueba con:</p>
                <p class="label-mono text-[10px] text-secondary"><code>&gt; ir clientes</code></p>
                <p class="label-mono text-[10px] text-secondary"><code>&gt; ir tareas</code></p>
                <p class="label-mono text-[10px] text-secondary"><code>&gt; tc Llamar a proveedor</code></p>
                <p class="label-mono text-[10px] text-secondary"><code>&gt; tarea Llamar a proveedor</code></p>
                <p class="label-mono text-[10px] text-secondary"><code>&gt; cliente nuevo Acme SL</code></p>
                <p class="label-mono text-[10px] text-secondary"><code>&gt; lead nuevo Contacto campaña</code></p>
                <p class="label-mono text-[10px] text-secondary"><code>&gt; c 256</code> · <code>&gt; l 120</code></p>
                <p class="label-mono text-[10px] text-secondary"><code>&gt; tarea 891 done</code> · <code>&gt; t 891 open</code></p>
            </div>
        <?php endif; ?>

        <?php if (($isTaskCommand && !spotlight_can('tareas.crear'))
            || ($isTaskStatusCommand && !spotlight_can('tareas.editar'))
            || ($isCreateClientCommand && !spotlight_can('clientes.crear'))
            || ($isCreateLeadCommand && !spotlight_can('prospectos.crear'))
            || ($isOpenClientById && !spotlight_can('clientes.ver'))
            || ($isOpenLeadById && !spotlight_can('prospectos.ver'))): ?>
            <div class="px-3 py-4 rounded-md border border-rose-500/30 bg-rose-500/10">
                <p class="label-mono text-[10px] text-rose-700">No tienes permisos para ejecutar este comando.</p>
            </div>
        <?php endif; ?>
    </div>
    <?php
    return;
endif;

$users = [];
$clients = [];
$prospects = [];
$tasks = [];
$notes = [];
$calendarEvents = [];
$tickets = [];
$mediaItems = [];
$intranetPosts = [];
$whiteboards = [];
$commercialDocuments = [];
$emailCampaigns = [];
$bookingReservations = [];

try {
    $searchService = new SearchService($pdo, strtolower((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME)));
    if (spotlight_can('usuarios.ver')) {
        $users = $searchService->searchUsers($q, 40);
    }
    foreach ($users as &$row) {
        $avatarChoice = user_avatar_choice(
            (string) ($row['avatar_style'] ?? ''),
            (string) ($row['avatar_seed'] ?? ''),
            (string) ($row['email'] ?? $row['name'] ?? 'user')
        );
        $row['avatar_url'] = user_avatar_url($avatarChoice['style'], $avatarChoice['seed'], 48);
    }
    unset($row);
    foreach ($users as &$row) {
        $row['relevance_score'] = spotlight_score([(string) ($row['name'] ?? ''), (string) ($row['email'] ?? '')], $q);
    }
    unset($row);
    usort($users, static function (array $a, array $b): int {
        $sa = (int) ($a['relevance_score'] ?? 0);
        $sb = (int) ($b['relevance_score'] ?? 0);
        if ($sa === $sb) {
            return strcmp((string) ($a['name'] ?? ''), (string) ($b['name'] ?? ''));
        }
        return $sb <=> $sa;
    });
    $users = array_slice($users, 0, 8);

    if (spotlight_can('clientes.ver')) {
        $clients = $searchService->searchClients($q, 40);
    }
    foreach ($clients as &$row) {
        $row['relevance_score'] = spotlight_score([
            (string) ($row['name'] ?? ''),
            (string) ($row['email'] ?? ''),
            (string) ($row['phone'] ?? ''),
            (string) ($row['dni'] ?? ''),
        ], $q);
    }
    unset($row);
    usort($clients, static function (array $a, array $b): int {
        $sa = (int) ($a['relevance_score'] ?? 0);
        $sb = (int) ($b['relevance_score'] ?? 0);
        if ($sa === $sb) {
            return strcmp((string) ($a['name'] ?? ''), (string) ($b['name'] ?? ''));
        }
        return $sb <=> $sa;
    });
    $clients = array_slice($clients, 0, 8);

    if (spotlight_can('prospectos.ver')) {
        $prospects = $searchService->searchProspects($q, 40);
    }
    foreach ($prospects as &$row) {
        $row['relevance_score'] = spotlight_score([
            (string) ($row['name'] ?? ''),
            (string) ($row['email'] ?? ''),
            (string) ($row['phone'] ?? ''),
            (string) ($row['status'] ?? ''),
        ], $q);
    }
    unset($row);
    usort($prospects, static function (array $a, array $b): int {
        $sa = (int) ($a['relevance_score'] ?? 0);
        $sb = (int) ($b['relevance_score'] ?? 0);
        if ($sa === $sb) {
            return strcmp((string) ($a['name'] ?? ''), (string) ($b['name'] ?? ''));
        }
        return $sb <=> $sa;
    });
    $prospects = array_slice($prospects, 0, 8);

    if (spotlight_can('tareas.ver')) {
        $tasks = $searchService->searchTasks($q, 30);
        foreach ($tasks as &$row) {
            $row['relevance_score'] = spotlight_score([
                (string) ($row['title'] ?? ''),
                (string) ($row['description'] ?? ''),
                (string) ($row['status'] ?? ''),
            ], $q);
        }
        unset($row);
        usort($tasks, static function (array $a, array $b): int {
            return ((int) ($b['relevance_score'] ?? 0)) <=> ((int) ($a['relevance_score'] ?? 0));
        });
        $tasks = array_slice($tasks, 0, 8);
    }

    if (spotlight_can('notas.ver')) {
        $notes = $searchService->searchNotes($q, 30);
        foreach ($notes as &$row) {
            $row['relevance_score'] = spotlight_score([
                (string) ($row['title'] ?? ''),
                (string) ($row['content'] ?? ''),
                (string) ($row['category'] ?? ''),
            ], $q);
        }
        unset($row);
        usort($notes, static function (array $a, array $b): int {
            return ((int) ($b['relevance_score'] ?? 0)) <=> ((int) ($a['relevance_score'] ?? 0));
        });
        $notes = array_slice($notes, 0, 8);
    }

    if (spotlight_can('calendario.ver')) {
        $calendarEvents = $searchService->searchCalendarEvents($q, 30);
        foreach ($calendarEvents as &$row) {
            $row['relevance_score'] = spotlight_score([
                (string) ($row['title'] ?? ''),
                (string) ($row['description'] ?? ''),
                (string) ($row['event_type'] ?? ''),
                (string) ($row['location'] ?? ''),
                (string) ($row['meeting_channel'] ?? ''),
                (string) ($row['meeting_link'] ?? ''),
                (string) ($row['client_name'] ?? ''),
                (string) ($row['prospect_name'] ?? ''),
            ], $q);
        }
        unset($row);
        usort($calendarEvents, static function (array $a, array $b): int {
            return ((int) ($b['relevance_score'] ?? 0)) <=> ((int) ($a['relevance_score'] ?? 0));
        });
        $calendarEvents = array_slice($calendarEvents, 0, 8);
    }

    if (spotlight_can('tickets.ver')) {
        $tickets = $searchService->searchTickets($q, 30);
        foreach ($tickets as &$row) {
            $row['relevance_score'] = spotlight_score([
                (string) ($row['subject'] ?? ''),
                (string) ($row['status'] ?? ''),
                (string) ($row['priority'] ?? ''),
            ], $q);
        }
        unset($row);
        usort($tickets, static function (array $a, array $b): int {
            return ((int) ($b['relevance_score'] ?? 0)) <=> ((int) ($a['relevance_score'] ?? 0));
        });
        $tickets = array_slice($tickets, 0, 8);
    }

    if (spotlight_can('media.ver')) {
        $mediaItems = array_slice($searchService->searchMedia($q, 24), 0, 6);
    }
    if (spotlight_can('intranet.ver')) {
        $intranetPosts = array_slice($searchService->searchIntranetPosts($q, 24), 0, 6);
    }
    if (spotlight_can('whiteboards.ver')) {
        $whiteboards = array_slice($searchService->searchWhiteboards($q, 24), 0, 6);
    }
    if (spotlight_can('propuestas_presupuestos.ver')) {
        $commercialDocuments = array_slice($searchService->searchCommercialDocuments($q, 24), 0, 6);
    }
    if (spotlight_can('mensajes.ver')) {
        $emailCampaigns = array_slice($searchService->searchEmailCampaigns($q, 24), 0, 6);
    }
    if (spotlight_can('booking_panel.ver', 'booking')) {
        $bookingReservations = array_slice($searchService->searchBookingReservations($q, 24), 0, 6);
    }
} catch (PDOException $e) {
    error_log('Error en spotlight: ' . $e->getMessage());
}

$total = count($users) + count($clients) + count($prospects) + count($tasks) + count($notes)
    + count($calendarEvents) + count($tickets) + count($mediaItems) + count($intranetPosts)
    + count($whiteboards) + count($commercialDocuments) + count($emailCampaigns) + count($bookingReservations);
?>

<div class="p-3 space-y-3">
    <p class="label-mono text-[10px] text-secondary">Resultados: <?php echo (int) $total; ?></p>

    <?php if ($total === 0): ?>
        <div class="px-3 py-5 rounded-md border border-secondary/20">
            <p class="label-mono text-[10px] text-secondary">Sin coincidencias para "<?php echo s($q); ?>".</p>
        </div>
    <?php endif; ?>

    <?php if (!empty($users)): ?>
        <section class="rounded-md border border-secondary/20 overflow-hidden">
            <header class="px-3 py-2 bg-neutral/30 border-b border-secondary/10">
                <span class="<?php echo ui_badge_classes('special', 'soft', 'sm'); ?>">Usuarios</span>
            </header>
            <div class="divide-y divide-secondary/10">
                <?php foreach ($users as $user): ?>
                    <button
                        hx-get="router.php?view=usuarios"
                        hx-target="#main-content"
                        data-spotlight-go="1"
                        class="w-full text-left px-3 py-2 hover:bg-neutral/40 transition-all"
                    >
                        <div class="flex items-center gap-3">
                            <img src="<?php echo s((string) ($user['avatar_url'] ?? '')); ?>" alt="<?php echo s((string) ($user['name'] ?? 'Usuario')); ?>" class="w-8 h-8 rounded-xs border border-secondary/20 bg-surface object-cover shrink-0">
                            <div class="min-w-0">
                                <p class="text-sm font-semibold text-primary truncate"><?php echo spotlight_highlight((string) ($user['name'] ?? ''), $q); ?></p>
                                <p class="label-mono text-[9px] text-secondary truncate"><?php echo spotlight_highlight((string) ($user['email'] ?? ''), $q); ?> · <?php echo s((string) ($user['group_name'] ?? 'Sin grupo')); ?></p>
                            </div>
                        </div>
                    </button>
                <?php endforeach; ?>
            </div>
        </section>
    <?php endif; ?>

    <?php if (!empty($clients)): ?>
        <section class="rounded-md border border-secondary/20 overflow-hidden">
            <header class="px-3 py-2 bg-neutral/30 border-b border-secondary/10">
                <span class="<?php echo ui_badge_classes('success', 'soft', 'sm'); ?>">Clientes</span>
            </header>
            <div class="divide-y divide-secondary/10">
                <?php foreach ($clients as $client): ?>
                    <?php $name = (string) ($client['name'] ?? ''); ?>
                    <button
                        hx-get="router.php?view=clientes&modo=detalle&id=<?php echo (int) ($client['id'] ?? 0); ?>"
                        hx-target="#main-content"
                        hx-push-url="admin.php?view=clientes&modo=detalle&id=<?php echo (int) ($client['id'] ?? 0); ?>"
                        data-spotlight-go="1"
                        class="w-full text-left px-3 py-2 hover:bg-neutral/40 transition-all"
                    >
                        <p class="text-sm font-semibold text-primary"><?php echo spotlight_highlight($name, $q); ?></p>
                        <p class="label-mono text-[9px] text-secondary"><?php echo spotlight_highlight((string) ($client['email'] ?? ($client['phone'] ?? ($client['dni'] ?? ''))), $q); ?></p>
                    </button>
                <?php endforeach; ?>
            </div>
        </section>
    <?php endif; ?>

    <?php if (!empty($prospects)): ?>
        <section class="rounded-md border border-secondary/20 overflow-hidden">
            <header class="px-3 py-2 bg-neutral/30 border-b border-secondary/10">
                <span class="<?php echo ui_badge_classes('info', 'soft', 'sm'); ?>">Leads</span>
            </header>
            <div class="divide-y divide-secondary/10">
                <?php foreach ($prospects as $prospect): ?>
                    <?php
                    $name = (string) ($prospect['name'] ?? '');
                    $status = (string) ($prospect['status'] ?? 'nuevo');
                    ?>
                    <button
                        hx-get="router.php?view=prospectos&modo=detalle&id=<?php echo (int) ($prospect['id'] ?? 0); ?>"
                        hx-target="#main-content"
                        hx-push-url="admin.php?view=prospectos&modo=detalle&id=<?php echo (int) ($prospect['id'] ?? 0); ?>"
                        data-spotlight-go="1"
                        class="w-full text-left px-3 py-2 hover:bg-neutral/40 transition-all"
                    >
                        <p class="text-sm font-semibold text-primary"><?php echo spotlight_highlight($name, $q); ?></p>
                        <p class="label-mono text-[9px] text-secondary"><?php echo spotlight_highlight((string) ($prospect['email'] ?? ($prospect['phone'] ?? '')), $q); ?> · <?php echo spotlight_highlight($status, $q); ?></p>
                    </button>
                <?php endforeach; ?>
            </div>
        </section>
    <?php endif; ?>

    <?php if (!empty($tasks)): ?>
        <section class="rounded-md border border-secondary/20 overflow-hidden">
            <header class="px-3 py-2 bg-neutral/30 border-b border-secondary/10">
                <span class="<?php echo ui_badge_classes('warning', 'soft', 'sm'); ?>">Tareas</span>
            </header>
            <div class="divide-y divide-secondary/10">
                <?php foreach ($tasks as $task): ?>
                    <?php $title = trim((string) ($task['title'] ?? '')); ?>
                    <button
                        hx-get="router.php?view=tareas&modo=lista&task_id=<?php echo (int) ($task['id'] ?? 0); ?>"
                        hx-target="#main-content"
                        hx-push-url="admin.php?view=tareas&modo=lista&task_id=<?php echo (int) ($task['id'] ?? 0); ?>"
                        data-spotlight-go="1"
                        class="w-full text-left px-3 py-2 hover:bg-neutral/40 transition-all"
                    >
                        <p class="text-sm font-semibold text-primary"><?php echo spotlight_highlight($title !== '' ? $title : ('Tarea #' . (int) ($task['id'] ?? 0)), $q); ?></p>
                        <p class="label-mono text-[9px] text-secondary">
                            <?php echo spotlight_highlight((string) ($task['status'] ?? 'pendiente'), $q); ?>
                            <?php if (!empty($task['due_at'])): ?> · vence <?php echo s((string) substr((string) $task['due_at'], 0, 10)); ?><?php endif; ?>
                        </p>
                    </button>
                <?php endforeach; ?>
            </div>
        </section>
    <?php endif; ?>

    <?php if (!empty($notes)): ?>
        <section class="rounded-md border border-secondary/20 overflow-hidden">
            <header class="px-3 py-2 bg-neutral/30 border-b border-secondary/10">
                <span class="<?php echo ui_badge_classes('special', 'soft', 'sm'); ?>">Notas</span>
            </header>
            <div class="divide-y divide-secondary/10">
                <?php foreach ($notes as $note): ?>
                    <?php
                    $noteId = (int) ($note['id'] ?? 0);
                    $noteTitle = trim((string) ($note['title'] ?? ''));
                    ?>
                    <button
                        hx-get="router.php?view=notas&focus_note=<?php echo $noteId; ?>"
                        hx-target="#main-content"
                        hx-push-url="admin.php?view=notas&focus_note=<?php echo $noteId; ?>"
                        data-spotlight-go="1"
                        class="w-full text-left px-3 py-2 hover:bg-neutral/40 transition-all"
                    >
                        <p class="text-sm font-semibold text-primary"><?php echo spotlight_highlight($noteTitle !== '' ? $noteTitle : ('Nota #' . (int) ($note['id'] ?? 0)), $q); ?></p>
                        <p class="label-mono text-[9px] text-secondary">
                            <?php echo spotlight_highlight((string) ($note['category'] ?? 'sin categoría'), $q); ?>
                        </p>
                    </button>
                <?php endforeach; ?>
            </div>
        </section>
    <?php endif; ?>

    <?php if (!empty($calendarEvents)): ?>
        <section class="rounded-md border border-secondary/20 overflow-hidden">
            <header class="px-3 py-2 bg-neutral/30 border-b border-secondary/10">
                <span class="<?php echo ui_badge_classes('info', 'soft', 'sm'); ?>">Calendario</span>
            </header>
            <div class="divide-y divide-secondary/10">
                <?php foreach ($calendarEvents as $ev): ?>
                    <?php $eventTitle = trim((string) ($ev['title'] ?? '')); ?>
                    <button
                        hx-get="router.php?view=calendario&initial_date=<?php echo urlencode((string) substr((string) ($ev['start_at'] ?? ''), 0, 10)); ?>"
                        hx-target="#main-content"
                        hx-push-url="admin.php?view=calendario&initial_date=<?php echo urlencode((string) substr((string) ($ev['start_at'] ?? ''), 0, 10)); ?>"
                        data-spotlight-go="1"
                        class="w-full text-left px-3 py-2 hover:bg-neutral/40 transition-all"
                    >
                        <p class="text-sm font-semibold text-primary"><?php echo spotlight_highlight($eventTitle !== '' ? $eventTitle : ('Evento #' . (int) ($ev['id'] ?? 0)), $q); ?></p>
                        <p class="label-mono text-[9px] text-secondary">
                            <?php echo spotlight_highlight((string) ($ev['event_type'] ?? 'evento'), $q); ?>
                            <?php if (!empty($ev['client_name'])): ?> · cliente: <?php echo spotlight_highlight((string) $ev['client_name'], $q); ?><?php endif; ?>
                            <?php if (!empty($ev['prospect_name'])): ?> · lead: <?php echo spotlight_highlight((string) $ev['prospect_name'], $q); ?><?php endif; ?>
                            <?php if (!empty($ev['start_at'])): ?> · <?php echo s((string) substr((string) $ev['start_at'], 0, 16)); ?><?php endif; ?>
                        </p>
                    </button>
                <?php endforeach; ?>
            </div>
        </section>
    <?php endif; ?>

    <?php if (!empty($tickets)): ?>
        <section class="rounded-md border border-secondary/20 overflow-hidden">
            <header class="px-3 py-2 bg-neutral/30 border-b border-secondary/10">
                <span class="<?php echo ui_badge_classes('danger', 'soft', 'sm'); ?>">Tickets</span>
            </header>
            <div class="divide-y divide-secondary/10">
                <?php foreach ($tickets as $ticket): ?>
                    <?php $subject = trim((string) ($ticket['subject'] ?? '')); ?>
                    <button
                        hx-get="router.php?view=tickets_view&id=<?php echo (int) ($ticket['id'] ?? 0); ?>"
                        hx-target="#main-content"
                        hx-push-url="admin.php?view=tickets_view&id=<?php echo (int) ($ticket['id'] ?? 0); ?>"
                        data-spotlight-go="1"
                        class="w-full text-left px-3 py-2 hover:bg-neutral/40 transition-all"
                    >
                        <p class="text-sm font-semibold text-primary"><?php echo spotlight_highlight($subject !== '' ? $subject : ('Ticket #' . (int) ($ticket['id'] ?? 0)), $q); ?></p>
                        <p class="label-mono text-[9px] text-secondary">
                            <?php echo spotlight_highlight((string) ($ticket['status'] ?? 'abierto'), $q); ?>
                            <?php if (!empty($ticket['priority'])): ?> · <?php echo spotlight_highlight((string) $ticket['priority'], $q); ?><?php endif; ?>
                        </p>
                    </button>
                <?php endforeach; ?>
            </div>
        </section>
    <?php endif; ?>

    <?php if (!empty($mediaItems)): ?>
        <section class="rounded-md border border-secondary/20 overflow-hidden">
            <header class="px-3 py-2 bg-neutral/30 border-b border-secondary/10"><span class="<?php echo ui_badge_classes('info', 'soft', 'sm'); ?>">Medios</span></header>
            <div class="divide-y divide-secondary/10">
                <?php foreach ($mediaItems as $media): ?>
                    <?php $mediaName = trim((string) ($media['original_name'] ?? $media['filename'] ?? 'Archivo')); ?>
                    <a href="admin.php?view=media" data-media-utility-open="1" data-spotlight-go="1" class="block w-full text-left px-3 py-2 hover:bg-neutral/40 transition-all">
                        <p class="text-sm font-semibold text-primary"><?php echo spotlight_highlight($mediaName, $q); ?></p>
                        <p class="label-mono text-[9px] text-secondary"><?php echo spotlight_highlight((string) ($media['mime_type'] ?? 'archivo'), $q); ?> · #<?php echo (int) ($media['id'] ?? 0); ?></p>
                    </a>
                <?php endforeach; ?>
            </div>
        </section>
    <?php endif; ?>

    <?php if (!empty($intranetPosts)): ?>
        <section class="rounded-md border border-secondary/20 overflow-hidden">
            <header class="px-3 py-2 bg-neutral/30 border-b border-secondary/10"><span class="<?php echo ui_badge_classes('success', 'soft', 'sm'); ?>">Intranet</span></header>
            <div class="divide-y divide-secondary/10">
                <?php foreach ($intranetPosts as $post): ?>
                    <button hx-get="router.php?view=intranet" hx-target="#main-content" hx-push-url="admin.php?view=intranet" data-spotlight-go="1" class="w-full text-left px-3 py-2 hover:bg-neutral/40 transition-all">
                        <p class="text-sm font-semibold text-primary"><?php echo spotlight_highlight((string) ($post['title'] ?? ('Publicación #' . (int) ($post['id'] ?? 0))), $q); ?></p>
                        <p class="label-mono text-[9px] text-secondary"><?php echo spotlight_highlight((string) ($post['excerpt'] ?? $post['status'] ?? ''), $q); ?></p>
                    </button>
                <?php endforeach; ?>
            </div>
        </section>
    <?php endif; ?>

    <?php if (!empty($whiteboards)): ?>
        <section class="rounded-md border border-secondary/20 overflow-hidden">
            <header class="px-3 py-2 bg-neutral/30 border-b border-secondary/10"><span class="<?php echo ui_badge_classes('warning', 'soft', 'sm'); ?>">Pizarras</span></header>
            <div class="divide-y divide-secondary/10">
                <?php foreach ($whiteboards as $board): ?>
                    <?php $boardId = (int) ($board['id'] ?? 0); ?>
                    <button hx-get="router.php?view=whiteboards&modo=editar&id=<?php echo $boardId; ?>" hx-target="#main-content" hx-push-url="admin.php?view=whiteboards&modo=editar&id=<?php echo $boardId; ?>" data-spotlight-go="1" class="w-full text-left px-3 py-2 hover:bg-neutral/40 transition-all">
                        <p class="text-sm font-semibold text-primary"><?php echo spotlight_highlight((string) ($board['title'] ?? ('Pizarra #' . $boardId)), $q); ?></p>
                        <p class="label-mono text-[9px] text-secondary"><?php echo spotlight_highlight((string) ($board['description'] ?? ''), $q); ?></p>
                    </button>
                <?php endforeach; ?>
            </div>
        </section>
    <?php endif; ?>

    <?php if (!empty($commercialDocuments)): ?>
        <section class="rounded-md border border-secondary/20 overflow-hidden">
            <header class="px-3 py-2 bg-neutral/30 border-b border-secondary/10"><span class="<?php echo ui_badge_classes('success', 'soft', 'sm'); ?>">Propuestas y presupuestos</span></header>
            <div class="divide-y divide-secondary/10">
                <?php foreach ($commercialDocuments as $document): ?>
                    <button hx-get="router.php?view=propuestas_presupuestos" hx-target="#main-content" hx-push-url="admin.php?view=propuestas_presupuestos" data-spotlight-go="1" class="w-full text-left px-3 py-2 hover:bg-neutral/40 transition-all">
                        <p class="text-sm font-semibold text-primary"><?php echo spotlight_highlight((string) ($document['title'] ?? ('Documento #' . (int) ($document['id'] ?? 0))), $q); ?></p>
                        <p class="label-mono text-[9px] text-secondary"><?php echo ($document['document_type'] ?? '') === 'budget' ? 'Presupuesto' : 'Propuesta'; ?> · <?php echo spotlight_highlight((string) ($document['client_name'] ?? $document['prospect_name'] ?? $document['status'] ?? ''), $q); ?></p>
                    </button>
                <?php endforeach; ?>
            </div>
        </section>
    <?php endif; ?>

    <?php if (!empty($emailCampaigns)): ?>
        <section class="rounded-md border border-secondary/20 overflow-hidden">
            <header class="px-3 py-2 bg-neutral/30 border-b border-secondary/10"><span class="<?php echo ui_badge_classes('info', 'soft', 'sm'); ?>">Campañas Email</span></header>
            <div class="divide-y divide-secondary/10">
                <?php foreach ($emailCampaigns as $campaign): ?>
                    <?php $campaignId = (int) ($campaign['id'] ?? 0); ?>
                    <button hx-get="router.php?view=mensajes&preview_campaign_id=<?php echo $campaignId; ?>" hx-target="#main-content" hx-push-url="admin.php?view=mensajes&preview_campaign_id=<?php echo $campaignId; ?>" data-spotlight-go="1" class="w-full text-left px-3 py-2 hover:bg-neutral/40 transition-all">
                        <p class="text-sm font-semibold text-primary"><?php echo spotlight_highlight((string) ($campaign['subject'] ?? ('Campaña #' . $campaignId)), $q); ?></p>
                        <p class="label-mono text-[9px] text-secondary"><?php echo spotlight_highlight((string) ($campaign['status'] ?? ''), $q); ?></p>
                    </button>
                <?php endforeach; ?>
            </div>
        </section>
    <?php endif; ?>

    <?php if (!empty($bookingReservations)): ?>
        <section class="rounded-md border border-secondary/20 overflow-hidden">
            <header class="px-3 py-2 bg-neutral/30 border-b border-secondary/10"><span class="<?php echo ui_badge_classes('warning', 'soft', 'sm'); ?>">Reservas y citas</span></header>
            <div class="divide-y divide-secondary/10">
                <?php foreach ($bookingReservations as $reservation): ?>
                    <?php $bookingDate = substr((string) ($reservation['starts_at'] ?? ''), 0, 10); ?>
                    <button hx-get="router.php?view=booking_panel&booking_date=<?php echo urlencode($bookingDate); ?>" hx-target="#main-content" hx-push-url="admin.php?view=booking_panel&booking_date=<?php echo urlencode($bookingDate); ?>" data-spotlight-go="1" class="w-full text-left px-3 py-2 hover:bg-neutral/40 transition-all">
                        <p class="text-sm font-semibold text-primary"><?php echo spotlight_highlight((string) ($reservation['title'] ?? $reservation['guest_name'] ?? ('Reserva #' . (int) ($reservation['id'] ?? 0))), $q); ?></p>
                        <p class="label-mono text-[9px] text-secondary"><?php echo spotlight_highlight((string) ($reservation['service_name'] ?? $reservation['status'] ?? ''), $q); ?> · <?php echo s((string) ($reservation['starts_at'] ?? '')); ?></p>
                    </button>
                <?php endforeach; ?>
            </div>
        </section>
    <?php endif; ?>
</div>
