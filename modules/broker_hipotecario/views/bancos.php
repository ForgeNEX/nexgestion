<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

require_once __DIR__ . '/../../../db.php';

$actionOk    = null;
$actionError = null;
if (isset($module_action_result) && is_array($module_action_result)) {
    $actionOk    = $module_action_result['ok']    ?? false;
    $actionError = $module_action_result['error'] ?? null;
}

$bancos  = [];
$edit    = null;
$edit_id = (int) ($_GET['edit'] ?? 0);

try {
    $stmt = $pdo->query('
        SELECT b.id, b.nombre, b.logo_url, b.activo,
               COUNT(e.id) AS total_expedientes
        FROM broker_bancos b
        LEFT JOIN broker_expedientes e ON e.banco_id = b.id
        GROUP BY b.id
        ORDER BY b.nombre ASC
    ');
    $bancos = $stmt ? $stmt->fetchAll() : [];

    if ($edit_id > 0) {
        $s = $pdo->prepare('SELECT * FROM broker_bancos WHERE id = ?');
        $s->execute([$edit_id]);
        $edit = $s->fetch() ?: null;
    }
} catch (Throwable $e) {
    $actionError = 'Error al cargar bancos.';
    error_log('broker bancos: ' . $e->getMessage());
}
?>
<?php
    $moduleHeroKey = 'default';
    $moduleHeroTitle = 'Bancos';
    $moduleHeroDescription = 'Gestión operativa de Bancos.';
    $moduleHeroActionsHtml = '';
    include __DIR__ . '/../../../views/partials/module_hero.php';
?>
<div class="animate-in fade-in slide-in-from-bottom-2 duration-500 space-y-6"
     x-data="{ open: <?= $edit ? 'true' : 'false' ?> }">

    <?php if ($actionOk === true): ?>
        <div class="bg-emerald-500/10 border border-emerald-500/30 rounded-md px-4 py-3">
            <p class="label-mono text-[10px] text-emerald-700">Guardado correctamente.</p>
        </div>
    <?php elseif ($actionError): ?>
        <div class="bg-red-500/10 border border-red-500/30 rounded-md px-4 py-3">
            <p class="label-mono text-[10px] text-red-700"><?= s((string) $actionError) ?></p>
        </div>
    <?php endif; ?>

    <div class="flex flex-col md:flex-row md:items-end justify-between gap-4">
        <button @click="open = true"
            class="px-4 py-2 rounded-md bg-tertiary text-white font-display font-bold text-sm uppercase tracking-tight">
            + Nuevo banco
        </button>
    </div>

    <!-- Modal -->
    <div x-show="open" x-transition.opacity
        class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 backdrop-blur-xs"
        @keydown.escape.window="open = false">
        <div class="bg-surface border border-secondary/20 rounded-xl p-6 w-full max-w-md space-y-4 shadow-2xl">
            <div class="flex items-center justify-between">
                <p class="font-display font-bold text-primary uppercase tracking-tight">
                    <?= $edit ? 'Editar banco' : 'Nuevo banco' ?>
                </p>
                <button type="button" @click="open = false"
                    class="label-mono text-[10px] text-secondary hover:text-primary">✕</button>
            </div>
            <form hx-post="router.php?view=broker_bancos&action=save_banco"
                  hx-target="#main-content" hx-swap="innerHTML" class="space-y-3">
                <?php if ($edit): ?>
                    <input type="hidden" name="id" value="<?= (int) $edit['id'] ?>">
                <?php endif; ?>
                <div>
                    <label class="label-mono text-[10px] text-secondary block mb-1">Nombre *</label>
                    <input type="text" name="nombre" required
                        value="<?= s((string) ($edit['nombre'] ?? '')) ?>"
                        class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
                </div>
                <div>
                    <label class="label-mono text-[10px] text-secondary block mb-1">URL Logo</label>
                    <input type="url" name="logo_url"
                        value="<?= s((string) ($edit['logo_url'] ?? '')) ?>"
                        placeholder="https://..."
                        class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
                </div>
                <label class="flex items-center gap-2 cursor-pointer">
                    <input type="checkbox" name="activo" value="1"
                        <?= ($edit['activo'] ?? 1) ? 'checked' : '' ?> class="accent-tertiary">
                    <span class="text-sm text-secondary">Banco activo</span>
                </label>
                <div class="flex gap-3 justify-end pt-2">
                    <button type="button"
                        hx-get="router.php?view=broker_bancos" hx-target="#main-content" hx-swap="innerHTML"
                        class="px-4 py-2 text-sm rounded-md border border-secondary/20 text-secondary hover:text-primary">
                        Cancelar
                    </button>
                    <button type="submit"
                        class="px-4 py-2 rounded-md bg-tertiary text-white font-display font-bold text-sm uppercase">
                        Guardar
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Tabla -->
    <section class="bg-surface rounded-lg border border-secondary/10 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse">
                <thead>
                    <tr class="bg-neutral/40 border-b border-secondary/10">
                        <th class="px-6 py-4 label-mono text-secondary">Banco</th>
                        <th class="px-6 py-4 label-mono text-secondary">Estado</th>
                        <th class="px-6 py-4 label-mono text-secondary">Expedientes</th>
                        <th class="px-6 py-4 label-mono text-secondary text-right">Acciones</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-secondary/10">
                    <?php if (empty($bancos)): ?>
                        <tr>
                            <td colspan="4" class="px-6 py-10 text-center label-mono text-[10px] text-secondary">
                                No hay bancos registrados.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($bancos as $b): ?>
                            <tr class="hover:bg-neutral/20 transition-colors">
                                <td class="px-6 py-4">
                                    <div class="flex items-center gap-3">
                                        <?php if (!empty($b['logo_url'])): ?>
                                            <img src="<?= s((string) $b['logo_url']) ?>" alt=""
                                                class="h-6 w-auto object-contain opacity-80">
                                        <?php endif; ?>
                                        <span class="text-sm font-medium text-primary"><?= s((string) $b['nombre']) ?></span>
                                    </div>
                                </td>
                                <td class="px-6 py-4">
                                    <?php if ($b['activo']): ?>
                                        <span class="inline-flex px-2 py-1 rounded-xs border label-mono text-[9px] bg-emerald-500/10 text-emerald-700 border-emerald-500/30">Activo</span>
                                    <?php else: ?>
                                        <span class="inline-flex px-2 py-1 rounded-xs border label-mono text-[9px] bg-secondary/10 text-secondary border-secondary/30">Inactivo</span>
                                    <?php endif; ?>
                                </td>
                                <td class="px-6 py-4 label-mono text-[10px] text-secondary"><?= (int) $b['total_expedientes'] ?></td>
                                <td class="px-6 py-4 text-right">
                                    <div class="flex items-center justify-end gap-2">
                                        <button hx-get="router.php?view=broker_bancos&edit=<?= (int) $b['id'] ?>"
                                            hx-target="#main-content" hx-swap="innerHTML"
                                            class="px-3 py-1 rounded-xs label-mono text-[9px] border border-secondary/20 text-secondary hover:text-primary">
                                            Editar
                                        </button>
                                        <form hx-post="router.php?view=broker_bancos&action=delete_banco"
                                              hx-target="#main-content" hx-swap="innerHTML"
                                              hx-confirm="¿Eliminar este banco? Los expedientes vinculados perderán esta referencia."
                                              class="inline">
                                            <input type="hidden" name="id" value="<?= (int) $b['id'] ?>">
                                            <button type="submit"
                                                class="px-3 py-1 rounded-xs label-mono text-[9px] border border-red-500/20 text-red-700 hover:bg-red-500/10">
                                                Eliminar
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>
</div>
