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

$q       = trim($_GET['q'] ?? '');
$edit_id = (int) ($_GET['edit'] ?? 0);
$edit    = null;
$inmuebles    = [];
$colaboradores = [];
$kpis = ['total' => 0, 'disponible' => 0, 'reservado' => 0, 'vendido' => 0];

$estadoMap = [
    'disponible' => ['label' => 'Disponible', 'class' => 'bg-emerald-500/10 text-emerald-700 border-emerald-500/30'],
    'reservado'  => ['label' => 'Reservado',  'class' => 'bg-amber-500/10 text-amber-700 border-amber-500/30'],
    'vendido'    => ['label' => 'Vendido',    'class' => 'bg-secondary/10 text-secondary border-secondary/30'],
];

try {
    $colaboradores = $pdo->query("
        SELECT bc.id, COALESCE(NULLIF(p.name, ''), bc.nombre) AS nombre
        FROM broker_colaboradores bc
        LEFT JOIN prospects p ON p.id = bc.prospect_id
        WHERE bc.activo = 1
        ORDER BY nombre ASC
    ")->fetchAll() ?: [];

    $where  = '1=1';
    $params = [];
    if ($q !== '') {
        $where    = 'i.referencia LIKE ? OR i.direccion LIKE ? OR i.localidad LIKE ?';
        $like     = "%{$q}%";
        $params   = [$like, $like, $like];
    }

    $stmt = $pdo->prepare("
        SELECT i.id, i.referencia, i.direccion, i.localidad, i.precio, i.estado, i.creado_en,
               COALESCE(NULLIF(p.name, ''), c.nombre) AS colaborador_nombre
        FROM broker_inmuebles i
        LEFT JOIN broker_colaboradores c ON c.id = i.colaborador_id
        LEFT JOIN prospects p ON p.id = c.prospect_id
        WHERE {$where}
        ORDER BY i.creado_en DESC
        LIMIT 100
    ");
    $stmt->execute($params);
    $inmuebles = $stmt->fetchAll() ?: [];

    $kpiRows = $pdo->query('SELECT estado, COUNT(*) AS n FROM broker_inmuebles GROUP BY estado')->fetchAll() ?: [];
    foreach ($kpiRows as $row) {
        $kpis[(string) $row['estado']] = (int) $row['n'];
        $kpis['total'] += (int) $row['n'];
    }

    if ($edit_id > 0) {
        $s = $pdo->prepare('SELECT * FROM broker_inmuebles WHERE id = ?');
        $s->execute([$edit_id]);
        $edit = $s->fetch() ?: null;
    }
} catch (Throwable $e) {
    $actionError = 'Error al cargar inmuebles.';
    error_log('broker inmuebles: ' . $e->getMessage());
}
?>
<?php
    $moduleHeroKey = 'default';
    $moduleHeroTitle = 'Inmuebles';
    $moduleHeroDescription = 'Gestión operativa de Inmuebles.';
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
            + Nuevo inmueble
        </button>
    </div>

    <!-- KPIs -->
    <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
        <?php foreach ([
            ['Total',       $kpis['total'],      'text-primary'],
            ['Disponibles', $kpis['disponible'], 'text-emerald-700'],
            ['Reservados',  $kpis['reservado'],  'text-amber-700'],
            ['Vendidos',    $kpis['vendido'],    'text-secondary'],
        ] as [$label, $val, $cls]): ?>
            <article class="bg-surface rounded-lg border border-secondary/10 p-4">
                <p class="label-mono text-[10px] text-secondary mb-1"><?= $label ?></p>
                <p class="text-3xl font-display font-bold <?= $cls ?>"><?= (int) $val ?></p>
            </article>
        <?php endforeach; ?>
    </div>

    <!-- Búsqueda -->
    <input type="search" name="q" value="<?= s($q) ?>"
        placeholder="Buscar referencia, dirección, localidad..."
        hx-get="router.php?view=broker_inmuebles"
        hx-trigger="keyup changed delay:400ms"
        hx-target="#main-content" hx-swap="innerHTML"
        class="w-full md:w-80 bg-surface px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">

    <!-- Modal Nuevo / Editar -->
    <div x-show="open" x-transition.opacity
        class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 backdrop-blur-xs"
        @keydown.escape.window="open = false">
        <div class="bg-surface border border-secondary/20 rounded-xl p-6 w-full max-w-lg shadow-2xl max-h-[90vh] overflow-y-auto">
            <div class="flex items-center justify-between mb-4">
                <p class="font-display font-bold text-primary uppercase tracking-tight">
                    <?= $edit ? 'Editar inmueble' : 'Nuevo inmueble' ?>
                </p>
                <button type="button" @click="open = false"
                    class="label-mono text-[10px] text-secondary hover:text-primary">✕</button>
            </div>
            <form hx-post="router.php?view=broker_inmuebles&action=save_inmueble"
                  hx-target="#main-content" hx-swap="innerHTML" class="space-y-3">
                <?php if ($edit): ?>
                    <input type="hidden" name="id" value="<?= (int) $edit['id'] ?>">
                <?php endif; ?>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="label-mono text-[10px] text-secondary block mb-1">Referencia</label>
                        <input type="text" name="referencia"
                            value="<?= s((string) ($edit['referencia'] ?? '')) ?>"
                            class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
                    </div>
                    <div>
                        <label class="label-mono text-[10px] text-secondary block mb-1">Precio €</label>
                        <input type="number" name="precio" step="0.01" min="0"
                            value="<?= s((string) ($edit['precio'] ?? '')) ?>"
                            class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
                    </div>
                </div>
                <div>
                    <label class="label-mono text-[10px] text-secondary block mb-1">Dirección</label>
                    <input type="text" name="direccion"
                        value="<?= s((string) ($edit['direccion'] ?? '')) ?>"
                        class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="label-mono text-[10px] text-secondary block mb-1">Localidad</label>
                        <input type="text" name="localidad"
                            value="<?= s((string) ($edit['localidad'] ?? '')) ?>"
                            class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
                    </div>
                    <div>
                        <label class="label-mono text-[10px] text-secondary block mb-1">Estado</label>
                        <select name="estado"
                            class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
                            <?php foreach ($estadoMap as $val => $meta): ?>
                                <option value="<?= $val ?>"
                                    <?= (($edit['estado'] ?? 'disponible') === $val) ? 'selected' : '' ?>>
                                    <?= $meta['label'] ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <?php if (!empty($colaboradores)): ?>
                    <div>
                        <label class="label-mono text-[10px] text-secondary block mb-1">Colaborador</label>
                        <select name="colaborador_id"
                            class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
                            <option value="">Sin colaborador</option>
                            <?php foreach ($colaboradores as $col): ?>
                                <option value="<?= (int) $col['id'] ?>"
                                    <?= (($edit['colaborador_id'] ?? 0) == $col['id']) ? 'selected' : '' ?>>
                                    <?= s((string) $col['nombre']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                <?php endif; ?>
                <div>
                    <label class="label-mono text-[10px] text-secondary block mb-1">Descripción</label>
                    <textarea name="descripcion" rows="2"
                        class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden resize-none"><?= s((string) ($edit['descripcion'] ?? '')) ?></textarea>
                </div>
                <div>
                    <label class="label-mono text-[10px] text-secondary block mb-1">Notas internas</label>
                    <textarea name="notas" rows="2"
                        class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden resize-none"><?= s((string) ($edit['notas'] ?? '')) ?></textarea>
                </div>
                <div class="flex gap-3 justify-end pt-2">
                    <button type="button"
                        hx-get="router.php?view=broker_inmuebles" hx-target="#main-content" hx-swap="innerHTML"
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
            <table class="w-full text-left border-collapse min-w-[640px]">
                <thead>
                    <tr class="bg-neutral/40 border-b border-secondary/10">
                        <th class="px-6 py-4 label-mono text-secondary">Inmueble</th>
                        <th class="px-6 py-4 label-mono text-secondary">Precio</th>
                        <th class="px-6 py-4 label-mono text-secondary">Colaborador</th>
                        <th class="px-6 py-4 label-mono text-secondary">Estado</th>
                        <th class="px-6 py-4 label-mono text-secondary text-right">Acciones</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-secondary/10">
                    <?php if (empty($inmuebles)): ?>
                        <tr>
                            <td colspan="5" class="px-6 py-10 text-center label-mono text-[10px] text-secondary">
                                No hay inmuebles registrados.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($inmuebles as $row): ?>
                            <?php $badge = $estadoMap[$row['estado']] ?? $estadoMap['disponible']; ?>
                            <tr class="hover:bg-neutral/20 transition-colors">
                                <td class="px-6 py-4">
                                    <p class="text-sm font-medium text-primary">
                                        <?= s((string) ($row['referencia'] ?: 'Sin referencia')) ?>
                                    </p>
                                    <p class="label-mono text-[10px] text-secondary">
                                        <?= s((string) ($row['direccion'] ?? '')) ?>
                                        <?= $row['localidad'] ? ' · ' . s((string) $row['localidad']) : '' ?>
                                    </p>
                                </td>
                                <td class="px-6 py-4 label-mono text-[10px] text-secondary">
                                    <?= $row['precio']
                                        ? number_format((float) $row['precio'], 0, ',', '.') . ' €'
                                        : '—' ?>
                                </td>
                                <td class="px-6 py-4 label-mono text-[10px] text-secondary">
                                    <?= $row['colaborador_nombre'] ? s((string) $row['colaborador_nombre']) : '—' ?>
                                </td>
                                <td class="px-6 py-4">
                                    <span class="inline-flex px-2 py-1 rounded-xs border label-mono text-[9px] <?= $badge['class'] ?>">
                                        <?= $badge['label'] ?>
                                    </span>
                                </td>
                                <td class="px-6 py-4 text-right">
                                    <div class="flex items-center justify-end gap-2">
                                        <button hx-get="router.php?view=broker_inmuebles&edit=<?= (int) $row['id'] ?>"
                                            hx-target="#main-content" hx-swap="innerHTML"
                                            class="px-3 py-1 rounded-xs label-mono text-[9px] border border-secondary/20 text-secondary hover:text-primary">
                                            Editar
                                        </button>
                                        <form hx-post="router.php?view=broker_inmuebles&action=delete_inmueble"
                                              hx-target="#main-content" hx-swap="innerHTML"
                                              hx-confirm="¿Eliminar este inmueble?"
                                              class="inline">
                                            <input type="hidden" name="id" value="<?= (int) $row['id'] ?>">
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
