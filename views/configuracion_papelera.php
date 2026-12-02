<?php

use App\Trash\TrashService;

require_once __DIR__ . '/../src/Trash/TrashService.php';
require_once __DIR__ . '/partials/config_ui.php';

$entityFilter = strtolower(trim((string) ($_GET['trash_entity'] ?? 'all')));
$allowedEntityFilters = ['all', 'client', 'prospect', 'task', 'note', 'ticket', 'calendar_event'];
if (!in_array($entityFilter, $allowedEntityFilters, true)) {
    $entityFilter = 'all';
}

$dateFrom = trim((string) ($_GET['trash_date_from'] ?? ''));
$dateTo = trim((string) ($_GET['trash_date_to'] ?? ''));
$page = max(1, (int) ($_GET['trash_page'] ?? 1));
$perPage = max(10, min(200, (int) ($_GET['trash_limit'] ?? 25)));
$entityTypeFilter = $entityFilter === 'all' ? null : $entityFilter;

$buildTrashUrl = static function (array $overrides = []) use ($entityFilter, $dateFrom, $dateTo, $page, $perPage): string {
    $params = [
        'view' => 'configuracion_papelera',
        'trash_entity' => $entityFilter,
        'trash_date_from' => $dateFrom,
        'trash_date_to' => $dateTo,
        'trash_page' => $page,
        'trash_limit' => $perPage,
    ];
    foreach ($overrides as $key => $value) {
        if ($value === null || $value === '') {
            unset($params[$key]);
            continue;
        }
        $params[$key] = $value;
    }
    if (($params['trash_entity'] ?? 'all') === 'all') {
        unset($params['trash_entity']);
    }
    if (($params['trash_page'] ?? 1) === 1 || (string) ($params['trash_page'] ?? '1') === '1') {
        unset($params['trash_page']);
    }
    if (($params['trash_limit'] ?? 25) === 25 || (string) ($params['trash_limit'] ?? '25') === '25') {
        unset($params['trash_limit']);
    }
    if (($params['trash_date_from'] ?? '') === '') {
        unset($params['trash_date_from']);
    }
    if (($params['trash_date_to'] ?? '') === '') {
        unset($params['trash_date_to']);
    }
    return 'router.php?' . http_build_query($params);
};

$service = new TrashService($pdo);

if (($_GET['export'] ?? '') === 'csv') {
    $exportRows = $service->listTrashedPage($entityTypeFilter, 1000, 0, $dateFrom !== '' ? $dateFrom : null, $dateTo !== '' ? $dateTo : null);
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename=papelera_' . date('Ymd_His') . '.csv');
    $output = fopen('php://output', 'wb');
    if ($output !== false) {
        fwrite($output, "\xEF\xBB\xBF");
        fputcsv($output, ['ID', 'Tipo', 'Entidad', 'Titulo', 'Eliminado']);
        foreach ($exportRows as $row) {
            fputcsv($output, [
                (int) ($row['id'] ?? 0),
                (string) ($row['entity_type'] ?? ''),
                (int) ($row['entity_id'] ?? 0),
                (string) ($row['title'] ?? ''),
                (string) ($row['deleted_at'] ?? ''),
            ]);
        }
        fclose($output);
    }
    exit;
}

$trashTotal = $service->countTrashed($entityTypeFilter, $dateFrom !== '' ? $dateFrom : null, $dateTo !== '' ? $dateTo : null);
$trashKindsCount = $service->countEntityKinds($entityTypeFilter, $dateFrom !== '' ? $dateFrom : null, $dateTo !== '' ? $dateTo : null);
$totalPages = max(1, (int) ceil($trashTotal / $perPage));
if ($page > $totalPages) {
    $page = $totalPages;
}
$offset = ($page - 1) * $perPage;
$rows = $service->listTrashedPage($entityTypeFilter, $perPage, $offset, $dateFrom !== '' ? $dateFrom : null, $dateTo !== '' ? $dateTo : null);

$trashModeLabel = $entityFilter === 'all' ? 'Global' : strtoupper($entityFilter);
$canManageTrashConfig = $gestor_modulos->tienePermiso('crm_core', 'configuracion_papelera.gestionar', $current_group_id);
$moduleHeroTitle = 'PAPELERA';
$moduleHeroDescription = 'Recupera elementos eliminados o elimínalos de forma permanente sin perder contexto por módulo.';
$moduleHeroActionsHtml = '';
ob_start();
?>
<div class="flex flex-wrap items-center gap-2">
    <a
        href="<?php echo s($buildTrashUrl(['export' => 'csv'])); ?>"
        class="<?php echo ui_button_classes('secondary', 'md'); ?>"
    >Exportar CSV</a>
</div>
<?php
$moduleHeroActionsHtml = (string) ob_get_clean();
$moduleHeroOnCanvas = true;
include __DIR__ . '/partials/module_hero.php';

$labelMap = [
    'client' => 'Clientes',
    'prospect' => 'Prospectos',
    'task' => 'Tareas',
    'note' => 'Notas',
    'ticket' => 'Tickets',
    'calendar_event' => 'Calendario',
];
?>

<div class="mt-4 space-y-4">
    <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
        <?php echo crm_config_ui_stat_card('Registros', (string) $trashTotal, 'Entradas activas en papelera con el filtro actual.'); ?>
        <?php echo crm_config_ui_stat_card('Módulos', (string) $trashKindsCount, 'Tipos de entidad presentes en la selección.'); ?>
        <?php echo crm_config_ui_stat_card('Ámbito', $trashModeLabel, $entityFilter === 'all' ? 'Vista transversal del tenant.' : 'Filtro concentrado por módulo.'); ?>
    </div>

    <div class="bg-surface border border-secondary/10 rounded-[1.75rem] p-5 shadow-[0_18px_60px_-40px_rgba(15,23,42,0.35)] space-y-5">
        <?php if (isset($trash_action_result) && is_array($trash_action_result)): ?>
            <?php if (($trash_action_result['ok'] ?? false) === true): ?>
                <div class="rounded-2xl border border-emerald-500/30 bg-emerald-500/10 px-3 py-2 text-xs text-emerald-700">
                    <?php
                    $affected = (int) ($trash_action_result['affected'] ?? 0);
                    echo s($affected > 0 ? ('Operación completada. Registros afectados: ' . $affected . '.') : 'Operación completada.');
                    ?>
                </div>
            <?php else: ?>
                <div class="rounded-2xl border border-red-500/30 bg-red-500/10 px-3 py-2 text-xs text-red-700">
                    <?php echo s((string) ($trash_action_result['error'] ?? 'No se pudo completar la operación.')); ?>
                </div>
            <?php endif; ?>
        <?php endif; ?>

        <div class="flex flex-col gap-3 xl:flex-row xl:items-end xl:justify-between">
            <div>
                <p class="label-mono text-[10px] text-secondary uppercase">Bandeja recuperable</p>
                <div class="mt-1 flex items-center gap-2">
                    <h3 class="text-xl font-display font-bold text-primary uppercase">Entradas en papelera</h3>
                    <?php echo crm_config_ui_tooltip('Restaurar revierte el borrado lógico. Eliminar purga definitivamente el registro desde la cola de papelera.'); ?>
                </div>
            </div>
            <div class="flex flex-wrap gap-2">
                <a
                    href="admin.php?view=configuracion&section=configuracion_papelera"
                    hx-get="router.php?view=configuracion_papelera"
                    hx-target="#config-seccion"
                    hx-swap="innerHTML"
                    class="<?php echo ui_button_classes('secondary', 'md'); ?>"
                >Restablecer vista</a>
            </div>
        </div>

        <form
            data-core-select-engine="native"
            method="get"
            hx-get="router.php"
            hx-target="#config-seccion"
            hx-swap="innerHTML"
            class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-[1.2fr_.9fr_.9fr_auto] gap-3 items-end"
        >
            <input type="hidden" name="view" value="configuracion_papelera">
            <input type="hidden" name="trash_page" value="1">
            <div>
                <label class="label-mono text-[10px] text-secondary block mb-2">Módulo</label>
                <select name="trash_entity" data-core-select data-core-select-search="false" data-core-select-placeholder="Filtrar módulo" class="<?php echo ui_field_classes('select'); ?> text-xs">
                    <option value="all" <?php echo $entityFilter === 'all' ? 'selected' : ''; ?>>Todos los módulos</option>
                    <option value="client" <?php echo $entityFilter === 'client' ? 'selected' : ''; ?>>Clientes</option>
                    <option value="prospect" <?php echo $entityFilter === 'prospect' ? 'selected' : ''; ?>>Prospectos</option>
                    <option value="task" <?php echo $entityFilter === 'task' ? 'selected' : ''; ?>>Tareas</option>
                    <option value="note" <?php echo $entityFilter === 'note' ? 'selected' : ''; ?>>Notas</option>
                    <option value="ticket" <?php echo $entityFilter === 'ticket' ? 'selected' : ''; ?>>Tickets</option>
                    <option value="calendar_event" <?php echo $entityFilter === 'calendar_event' ? 'selected' : ''; ?>>Calendario</option>
                </select>
            </div>
            <div>
                <label class="label-mono text-[10px] text-secondary block mb-2">Desde</label>
                <input type="date" name="trash_date_from" value="<?php echo s($dateFrom); ?>" class="<?php echo ui_field_classes('text'); ?> text-xs">
            </div>
            <div>
                <label class="label-mono text-[10px] text-secondary block mb-2">Hasta</label>
                <input type="date" name="trash_date_to" value="<?php echo s($dateTo); ?>" class="<?php echo ui_field_classes('text'); ?> text-xs">
            </div>
            <button type="submit" class="<?php echo ui_button_classes('secondary', 'sm'); ?>">Aplicar filtros</button>
        </form>

        <?php if ($canManageTrashConfig): ?>
            <?php ob_start(); ?>
            <form
                method="post"
                hx-post="router.php?view=configuracion_papelera&action=purge_range"
                hx-target="#config-seccion"
                hx-sync="#config-seccion:replace"
                hx-push-url="false"
                onsubmit="return confirm('Se eliminarán para siempre los elementos del rango indicado. ¿Continuar?');"
                class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-[1.2fr_.9fr_.9fr_auto] gap-3 items-end"
            >
                <input type="hidden" name="entity_type" value="<?php echo s($entityFilter); ?>">
                <div>
                    <p class="text-xs font-semibold text-primary">Borrar por fechas</p>
                    <p class="mt-1 text-xs text-secondary">Sólo lo que entre en el filtro activo y en el intervalo que elijas.</p>
                </div>
                <div>
                    <label class="label-mono text-[10px] text-secondary block mb-2">Desde</label>
                    <input type="date" name="date_from" value="<?php echo s($dateFrom); ?>" class="<?php echo ui_field_classes('text'); ?> text-xs">
                </div>
                <div>
                    <label class="label-mono text-[10px] text-secondary block mb-2">Hasta</label>
                    <input type="date" name="date_to" value="<?php echo s($dateTo); ?>" class="<?php echo ui_field_classes('text'); ?> text-xs">
                </div>
                <button type="submit" class="<?php echo ui_button_classes('danger', 'sm'); ?>">Borrar el rango</button>
            </form>
            <div class="flex flex-wrap items-end justify-between gap-3 border-t border-secondary/10 pt-3">
                <div>
                    <p class="text-xs font-semibold text-primary">Vaciar la papelera entera</p>
                    <p class="mt-1 text-xs text-secondary">Todo lo que se ve con el filtro actual, sin límite de fechas.</p>
                </div>
                <form
                    method="post"
                    hx-post="router.php?view=configuracion_papelera&action=purge_all"
                    hx-target="#config-seccion"
                    hx-sync="#config-seccion:replace"
                    hx-push-url="false"
                    onsubmit="return confirm('Se eliminarán para siempre los elementos de la papelera según el filtro actual. ¿Continuar?');"
                >
                    <input type="hidden" name="entity_type" value="<?php echo s($entityFilter); ?>">
                    <button type="submit" class="<?php echo ui_button_classes('danger', 'sm'); ?>">Vaciar todo</button>
                </form>
            </div>
            <?php echo crm_config_ui_danger_zone(
                'Borrar de forma permanente',
                'Lo que se borre aquí ya no se puede restaurar: sale de la papelera y desaparece del CRM.',
                (string) ob_get_clean()
            ); ?>
        <?php endif; ?>

        <?php if ($rows === []): ?>
            <p class="text-sm text-secondary">No hay elementos en papelera para este filtro.</p>
        <?php else: ?>
            <div class="overflow-x-auto rounded-md border border-secondary/10">
                <table class="w-full text-xs">
                    <thead class="bg-neutral/20">
                        <tr>
                            <th class="px-3 py-2 text-left label-mono text-[10px] text-secondary">Módulo</th>
                            <th class="px-3 py-2 text-left label-mono text-[10px] text-secondary">Título</th>
                            <th class="px-3 py-2 text-left label-mono text-[10px] text-secondary">ID origen</th>
                            <th class="px-3 py-2 text-left label-mono text-[10px] text-secondary">Eliminado</th>
                            <th class="px-3 py-2 text-right label-mono text-[10px] text-secondary">Acciones</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-secondary/10">
                        <?php foreach ($rows as $row): ?>
                            <?php $type = strtolower(trim((string) ($row['entity_type'] ?? ''))); ?>
                            <tr>
                                <td class="px-3 py-2 text-secondary"><?php echo s($labelMap[$type] ?? strtoupper($type)); ?></td>
                                <td class="px-3 py-2 text-primary"><?php echo s((string) ($row['title'] ?? '')); ?></td>
                                <td class="px-3 py-2 text-secondary">#<?php echo (int) ($row['entity_id'] ?? 0); ?></td>
                                <td class="px-3 py-2 text-secondary"><?php echo s((string) ($row['deleted_at'] ?? '')); ?></td>
                                <td class="px-3 py-2">
                                    <div class="flex items-center justify-end gap-2">
                                        <?php if ($canManageTrashConfig): ?>
                                            <form method="post" hx-post="router.php?view=configuracion_papelera&action=restore" hx-target="#config-seccion" hx-sync="#config-seccion:replace" hx-push-url="false">
                                                <input type="hidden" name="trash_id" value="<?php echo (int) ($row['id'] ?? 0); ?>">
                                                <button type="submit" class="rounded-xl border border-emerald-500/40 px-2 py-1 text-emerald-700 hover:bg-emerald-500/10">Restaurar</button>
                                            </form>
                                            <form method="post" hx-post="router.php?view=configuracion_papelera&action=purge" hx-target="#config-seccion" hx-sync="#config-seccion:replace" hx-push-url="false" onsubmit="return confirm('Este elemento se eliminará para siempre. ¿Continuar?');">
                                                <input type="hidden" name="trash_id" value="<?php echo (int) ($row['id'] ?? 0); ?>">
                                                <button type="submit" class="<?php echo ui_button_classes('danger', 'md'); ?>">Eliminar</button>
                                            </form>
                                        <?php else: ?>
                                            <span class="text-secondary">Solo lectura</span>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>

        <?php
        $from = $trashTotal > 0 ? ($offset + 1) : 0;
        $to = $trashTotal > 0 ? min($offset + count($rows), $trashTotal) : 0;
        $perPageControl = '<select id="trash-per-page" data-core-select data-core-select-search="false" data-core-select-placeholder="Por página" class="min-w-[110px] text-xs ' . ui_field_classes('select', 'md', 'auto') . '">'
            . '<option value="10"' . ($perPage === 10 ? ' selected' : '') . '>10</option>'
            . '<option value="25"' . ($perPage === 25 ? ' selected' : '') . '>25</option>'
            . '<option value="50"' . ($perPage === 50 ? ' selected' : '') . '>50</option>'
            . '<option value="100"' . ($perPage === 100 ? ' selected' : '') . '>100</option>'
            . '</select>';

        $prevDisabled = $page <= 1;
        $nextDisabled = $page >= $totalPages;
        ob_start();
        ?>
        <a
            href="<?php echo $prevDisabled ? '#' : s($buildTrashUrl(['trash_page' => $page - 1])); ?>"
            <?php if (!$prevDisabled): ?>
                hx-get="<?php echo s($buildTrashUrl(['trash_page' => $page - 1])); ?>"
                hx-target="#config-seccion"
                hx-swap="innerHTML"
            <?php endif; ?>
            class="rounded-2xl border px-4 py-2 label-mono text-[10px] <?php echo $prevDisabled ? 'border-secondary/10 text-secondary pointer-events-none opacity-60' : 'border-secondary/20 text-primary hover:bg-neutral'; ?>"
        >Anterior</a>
        <span class="rounded-2xl px-4 py-2 label-mono text-[10px] <?php echo ui_badge_skin_classes('neutral'); ?>">Página <?php echo (int) $page; ?> / <?php echo (int) $totalPages; ?></span>
        <a
            href="<?php echo $nextDisabled ? '#' : s($buildTrashUrl(['trash_page' => $page + 1])); ?>"
            <?php if (!$nextDisabled): ?>
                hx-get="<?php echo s($buildTrashUrl(['trash_page' => $page + 1])); ?>"
                hx-target="#config-seccion"
                hx-swap="innerHTML"
            <?php endif; ?>
            class="rounded-2xl border px-4 py-2 label-mono text-[10px] <?php echo $nextDisabled ? 'border-secondary/10 text-secondary pointer-events-none opacity-60' : 'border-secondary/20 text-primary hover:bg-neutral'; ?>"
        >Siguiente</a>
        <?php
        $nav = (string) ob_get_clean();
        $tableFooterSummary = 'Mostrando ' . $from . '-' . $to . ' de ' . $trashTotal . ' registros en papelera';
        $tableFooterPerPageLabel = 'Por página';
        $tableFooterPerPageControl = $perPageControl;
        $tableFooterNav = $nav;
        $tableFooterClass = 'pt-1';
        include __DIR__ . '/partials/core_table_footer.php';
        ?>
    </div>
</div>

<script>
(() => {
    if (window.CoreSelect && typeof window.CoreSelect.mount === 'function') {
        window.CoreSelect.mount(document);
    }

    const perPage = document.getElementById('trash-per-page');
    perPage?.addEventListener('change', function () {
        const params = new URLSearchParams(window.location.search);
        params.set('view', 'configuracion_papelera');
        params.set('trash_limit', String(this.value || '25'));
        params.set('trash_page', '1');
        if (window.htmx) {
            window.htmx.ajax('GET', 'router.php?' + params.toString(), { target: '#config-seccion', swap: 'innerHTML' });
        }
    });
})();
</script>
