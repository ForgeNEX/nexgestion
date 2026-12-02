<?php
/**
 * Workflow Planner - Listado de workflows guardados
 */

$rows = [];
try {
    $st = $pdo->query("SELECT id, title, status, client_id, updated_at, created_at FROM mod_wf_projects ORDER BY updated_at DESC, id DESC LIMIT 200");
    $rows = $st ? ($st->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
} catch (Throwable $e) {
    $rows = [];
}
?>
<?php
    $moduleHeroKey = 'default';
    $moduleHeroTitle = 'Workflow Planner';
    $moduleHeroDescription = 'Gestión operativa de Workflow Planner.';
    $moduleHeroActionsHtml = '';
    include __DIR__ . '/../../../views/partials/module_hero.php';
?>

<div data-module-root="workflow_planner_list" class="space-y-4">
    <div class="flex items-center justify-between gap-3">
        <button
            hx-get="router.php?view=workflow_planner_canvas"
            hx-target="#main-content"
            class="px-3 py-2 rounded-md bg-tertiary text-white text-sm"
        >+ Nuevo workflow</button>
    </div>

    <section class="bg-surface rounded-xl border border-secondary/10 overflow-hidden">
        <table class="w-full min-w-[760px]">
            <thead>
                <tr class="bg-neutral/30 border-b border-secondary/10">
                    <th class="px-4 py-3 text-left label-mono text-[10px] text-secondary uppercase">ID</th>
                    <th class="px-4 py-3 text-left label-mono text-[10px] text-secondary uppercase">Título</th>
                    <th class="px-4 py-3 text-left label-mono text-[10px] text-secondary uppercase">Cliente</th>
                    <th class="px-4 py-3 text-left label-mono text-[10px] text-secondary uppercase">Estado</th>
                    <th class="px-4 py-3 text-left label-mono text-[10px] text-secondary uppercase">Actualizado</th>
                    <th class="px-4 py-3"></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-secondary/10">
                <?php foreach ($rows as $r): ?>
                    <tr>
                        <td class="px-4 py-3 text-sm"><?= (int) $r['id'] ?></td>
                        <td class="px-4 py-3 text-sm font-semibold text-primary"><?= s((string) ($r['title'] ?? 'Workflow')) ?></td>
                        <td class="px-4 py-3 text-sm text-secondary"><?= (int) ($r['client_id'] ?? 0) ?></td>
                        <td class="px-4 py-3 text-sm text-secondary"><?= s((string) ($r['status'] ?? 'active')) ?></td>
                        <td class="px-4 py-3 text-sm text-secondary"><?= s((string) ($r['updated_at'] ?? $r['created_at'] ?? '')) ?></td>
                        <td class="px-4 py-3 text-right">
                            <button
                                hx-get="router.php?view=workflow_planner_canvas&project_id=<?= (int) $r['id'] ?>"
                                hx-target="#main-content"
                                class="px-3 py-1 rounded border border-secondary/20 text-sm"
                            >Abrir</button>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if (empty($rows)): ?>
                    <tr><td colspan="6" class="px-4 py-8 text-center label-mono text-[10px] text-secondary">No hay workflows guardados.</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </section>
</div>
