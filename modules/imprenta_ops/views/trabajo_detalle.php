<?php
/** @var PDO $pdo */
$flash = isset($module_action_result) && is_array($module_action_result) ? $module_action_result : null;
$jobId = isset($_GET['id']) ? max(0, (int) $_GET['id']) : 0;
$isNew = $jobId <= 0;

$job = [
    'id' => 0,
    'title' => '',
    'job_type' => 'general',
    'status' => 'draft',
    'quantity' => 0,
    'client_id' => null,
    'prospect_id' => null,
    'proposal_id' => null,
    'technical_notes' => '',
];

$components = [];
$machines = [];
$materials = [];
$jobCostSnapshot = [];
$clients = [];
$prospects = [];
$proposals = [];

if (!$isNew) {
    try {
        $stmt = $pdo->prepare('SELECT * FROM mod_print_jobs WHERE id = ?');
        $stmt->execute([$jobId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($row) {
            $job = $row;
        } else {
            $isNew = true;
            $jobId = 0;
        }
    } catch (Throwable $e) {
        $isNew = true;
        $jobId = 0;
    }
}

if ($jobId > 0) {
    try {
        $stmt = $pdo->prepare('SELECT * FROM mod_print_job_components WHERE job_id = ? ORDER BY id DESC');
        $stmt->execute([$jobId]);
        $components = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable $e) {
        $components = [];
    }
}

try {
    $stmt = $pdo->query("SELECT id, name, machine_type, max_width_mm, max_height_mm, cost_hour, setup_cost, speed_units_hour FROM mod_print_machines WHERE status = 'active' ORDER BY name ASC");
    $machines = $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
} catch (Throwable $e) {
    $machines = [];
}

try {
    $stmt = $pdo->query("SELECT id, name, material_type, unit_code, cost_unit, width_mm, height_mm, gsm FROM mod_print_materials ORDER BY name ASC");
    $materials = $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
} catch (Throwable $e) {
    $materials = [];
}

try {
    $stmt = $pdo->query("SELECT id, name, email FROM clients ORDER BY name ASC LIMIT 200");
    $clients = $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
} catch (Throwable $e) {
    $clients = [];
}

try {
    $stmt = $pdo->query("SELECT id, name, email FROM prospects ORDER BY name ASC LIMIT 200");
    $prospects = $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
} catch (Throwable $e) {
    $prospects = [];
}

try {
    $stmt = $pdo->query("SELECT id, proposal_id, subject, client_name FROM proposals ORDER BY id DESC LIMIT 200");
    $proposals = $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
} catch (Throwable $e) {
    $proposals = [];
}

if (!empty($job['cost_snapshot_json'])) {
    $decoded = json_decode((string) $job['cost_snapshot_json'], true);
    if (is_array($decoded)) {
        $jobCostSnapshot = $decoded;
    }
}

$jobTypeLabels = [
    'general' => 'General',
    'flyer' => 'Flyer',
    'card' => 'Tarjeta',
    'catalog' => 'Catálogo',
    'poster' => 'Cartelería',
    'packaging' => 'Packaging',
];

$statusLabels = [
    'draft' => 'Borrador',
    'estimating' => 'En cálculo',
    'ready_for_ot' => 'Listo para OT',
    'in_production' => 'En producción',
    'completed' => 'Completado',
    'cancelled' => 'Cancelado',
];

$componentTypeLabels = [
    'print_piece' => 'Pieza impresa',
    'cover' => 'Cubierta',
    'interior' => 'Interior',
    'insert' => 'Inserto',
    'finishing' => 'Acabado',
];

$componentCount = count($components);
$estimatedLink = 'Sin vincular';
if ((int) ($job['proposal_id'] ?? 0) > 0) {
    $estimatedLink = 'Propuesta #' . (int) $job['proposal_id'];
} elseif ((int) ($job['client_id'] ?? 0) > 0) {
    $estimatedLink = 'Cliente #' . (int) $job['client_id'];
} elseif ((int) ($job['prospect_id'] ?? 0) > 0) {
    $estimatedLink = 'Prospecto #' . (int) $job['prospect_id'];
}

$componentSnapshotById = [];
foreach ($components as &$componentRef) {
    $decoded = [];
    if (!empty($componentRef['setup_json'])) {
        $decoded = json_decode((string) $componentRef['setup_json'], true);
        if (!is_array($decoded)) {
            $decoded = [];
        }
    }
    $componentRef['_snapshot'] = $decoded;
    $componentSnapshotById[(int) $componentRef['id']] = $decoded;
}
unset($componentRef);
?>
<?php
if (!function_exists('dashboard_tooltip_trigger')) {
    function dashboard_tooltip_trigger(string $message, string $placement = 'top'): string {
        $safeMessage = s($message);
        $safePlacement = s($placement);
        return '<span class="core-pines-tooltip-trigger" data-core-pines-tooltip="1" data-tooltip-content="' . $safeMessage . '" data-tooltip-placement="' . $safePlacement . '" aria-label="' . $safeMessage . '" tabindex="0" role="button"><span class="core-pines-tooltip-trigger__icon">?</span></span>';
    }
}
?>
<div data-module-root="imprenta_ops" class="space-y-6">
    <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between px-2">
        <div>
            <a href="#" hx-get="router.php?view=imprenta_ops_trabajos" hx-target="#main-content" class="text-xs font-medium text-tertiary hover:underline flex items-center gap-1 mb-2">← Volver a presupuestos</a>
            <h2 class="text-2xl font-display font-semibold tracking-tight text-primary flex items-center gap-2">
                <?php echo $isNew ? 'Nuevo Presupuesto' : s((string) ($job['title'] ?? 'Presupuesto')); ?>
                <?php echo dashboard_tooltip_trigger($isNew ? 'Define el trabajo técnico para comenzar la cotización.' : 'Ref. TEC-' . str_pad((string) $jobId, 4, '0', STR_PAD_LEFT) . ' · ' . s($estimatedLink)); ?>
            </h2>
        </div>
        <?php if (!$isNew): ?>
        <div class="flex gap-4 items-center bg-white border border-secondary/15 rounded-lg px-4 py-2 shadow-xs">
            <div>
                <p class="text-[10px] text-secondary font-medium">ESTADO</p>
                <p class="text-sm font-semibold text-primary"><?php echo s($statusLabels[(string) ($job['status'] ?? 'draft')] ?? 'Borrador'); ?></p>
            </div>
            <div class="w-px h-8 bg-secondary/15"></div>
            <div>
                <p class="text-[10px] text-secondary font-medium">TIPO</p>
                <p class="text-sm font-semibold text-primary"><?php echo s($jobTypeLabels[(string) ($job['job_type'] ?? 'general')] ?? 'General'); ?></p>
            </div>
        </div>
        <?php endif; ?>
    </div>

    <?php if ($flash && ($flash['ok'] ?? false)): ?>
        <div class="rounded-md border border-secondary/20 bg-surface px-4 py-3 text-sm font-medium text-primary"><?php echo s((string) ($flash['message'] ?? 'OK')); ?></div>
    <?php elseif ($flash && ($flash['error'] ?? '') !== ''): ?>
        <div class="rounded-md border border-secondary/20 bg-neutral/40 px-4 py-3 text-sm font-medium text-primary"><?php echo s((string) ($flash['error'] ?? 'Error')); ?></div>
    <?php endif; ?>

    <section class="grid gap-4 xl:grid-cols-[1.2fr_0.8fr]">
        <article class="rounded-xl border border-secondary/15 bg-surface p-5 space-y-4">
            <div>
                <p class="text-xs font-medium text-secondary">Cabecera del trabajo</p>
                <h3 class="text-lg font-display font-semibold text-primary flex items-center gap-2">Datos base</h3>
            </div>

            <form hx-post="router.php?view=imprenta_ops_trabajo_detalle&action=save_job" hx-target="#main-content" class="grid gap-4 md:grid-cols-2">
                <input type="hidden" name="id" value="<?php echo (int) $jobId; ?>">

                <label class="space-y-1 md:col-span-2">
                    <span class="text-xs font-medium text-secondary">Título</span>
                    <input type="text" name="title" required maxlength="190" value="<?php echo s((string) ($job['title'] ?? '')); ?>" class="w-full rounded-md border border-secondary/20 bg-neutral px-3 py-2 text-sm">
                </label>

                <label class="space-y-1">
                    <span class="text-xs font-medium text-secondary">Tipo de trabajo</span>
                    <select name="job_type" data-core-select class="w-full rounded-md border border-secondary/20 bg-neutral px-3 py-2 text-sm">
                        <?php foreach ($jobTypeLabels as $value => $label): ?>
                            <option value="<?php echo s($value); ?>" <?php echo (string) ($job['job_type'] ?? 'general') === $value ? 'selected' : ''; ?>><?php echo s($label); ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>

                <label class="space-y-1">
                    <span class="text-xs font-medium text-secondary">Estado</span>
                    <select name="status" data-core-select class="w-full rounded-md border border-secondary/20 bg-neutral px-3 py-2 text-sm">
                        <?php foreach ($statusLabels as $value => $label): ?>
                            <option value="<?php echo s($value); ?>" <?php echo (string) ($job['status'] ?? 'draft') === $value ? 'selected' : ''; ?>><?php echo s($label); ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>

                <label class="space-y-1">
                    <span class="text-xs font-medium text-secondary">Cantidad</span>
                    <input type="number" min="0" name="quantity" value="<?php echo (int) ($job['quantity'] ?? 0); ?>" class="w-full rounded-md border border-secondary/20 bg-neutral px-3 py-2 text-sm">
                </label>

                <label class="space-y-1">
                    <span class="text-xs font-medium text-secondary">Cliente</span>
                    <select name="client_id" data-core-select class="w-full rounded-md border border-secondary/20 bg-neutral px-3 py-2 text-sm">
                        <option value="0">Sin vincular</option>
                        <?php foreach ($clients as $client): ?>
                            <option value="<?php echo (int) ($client['id'] ?? 0); ?>" <?php echo (int) ($job['client_id'] ?? 0) === (int) ($client['id'] ?? 0) ? 'selected' : ''; ?>>
                                <?php echo s((string) ($client['name'] ?? '')); ?><?php echo !empty($client['email']) ? ' · ' . s((string) $client['email']) : ''; ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </label>

                <label class="space-y-1">
                    <span class="text-xs font-medium text-secondary">Prospecto</span>
                    <select name="prospect_id" data-core-select class="w-full rounded-md border border-secondary/20 bg-neutral px-3 py-2 text-sm">
                        <option value="0">Sin vincular</option>
                        <?php foreach ($prospects as $prospect): ?>
                            <option value="<?php echo (int) ($prospect['id'] ?? 0); ?>" <?php echo (int) ($job['prospect_id'] ?? 0) === (int) ($prospect['id'] ?? 0) ? 'selected' : ''; ?>>
                                <?php echo s((string) ($prospect['name'] ?? '')); ?><?php echo !empty($prospect['email']) ? ' · ' . s((string) $prospect['email']) : ''; ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </label>

                <label class="space-y-1 md:col-span-2">
                    <span class="text-xs font-medium text-secondary">Propuesta</span>
                    <select name="proposal_id" data-core-select class="w-full rounded-md border border-secondary/20 bg-neutral px-3 py-2 text-sm">
                        <option value="0">Sin vincular</option>
                        <?php foreach ($proposals as $proposal): ?>
                            <option value="<?php echo (int) ($proposal['id'] ?? 0); ?>" <?php echo (int) ($job['proposal_id'] ?? 0) === (int) ($proposal['id'] ?? 0) ? 'selected' : ''; ?>>
                                <?php echo s((string) ($proposal['proposal_id'] ?? '')); ?> · <?php echo s((string) ($proposal['subject'] ?? '')); ?><?php echo !empty($proposal['client_name']) ? ' · ' . s((string) $proposal['client_name']) : ''; ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </label>

                <label class="space-y-1 md:col-span-2">
                    <span class="text-xs font-medium text-secondary">Notas técnicas</span>
                    <textarea name="technical_notes" rows="5" class="w-full rounded-md border border-secondary/20 bg-neutral px-3 py-2 text-sm"><?php echo s((string) ($job['technical_notes'] ?? '')); ?></textarea>
                </label>

                <div class="md:col-span-2 flex justify-end">
                    <button type="submit" class="rounded-md bg-tertiary px-4 py-2 text-xs font-medium text-white hover:opacity-90">
                        <?php echo $isNew ? 'Crear trabajo' : 'Guardar cambios'; ?>
                    </button>
                </div>
            </form>
        </article>

        <aside class="space-y-4">
            <article class="rounded-xl border border-secondary/15 bg-surface p-5">
                <p class="text-xs font-medium text-secondary">Resumen operativo</p>
                <div class="mt-3 space-y-3 text-sm">
                    <div class="rounded-lg border border-secondary/10 p-3">
                        <p class="font-semibold text-primary">Próximo uso real</p>
                        <p class="mt-1 text-secondary">Desde esta ficha saldrán el wizard, el cálculo técnico y la futura generación de OT.</p>
                    </div>
                    <div class="rounded-lg border border-secondary/10 p-3">
                        <p class="font-semibold text-primary">Vinculación flexible</p>
                        <p class="mt-1 text-secondary">Puedes arrancar sin CRM comercial y vincular después por `client_id`, `prospect_id` o `proposal_id`.</p>
                    </div>
                    <div class="rounded-lg border border-secondary/10 p-3">
                        <p class="font-semibold text-primary">Snapshot pendiente</p>
                        <p class="mt-1 text-secondary">Esta ficha ya puede guardar snapshot técnico simplificado por componente y total de trabajo.</p>
                    </div>
                </div>
            </article>

            <article class="rounded-xl border border-secondary/15 bg-surface p-5">
                <p class="text-xs font-medium text-secondary">Estado de la iteración</p>
                <ul class="mt-3 space-y-2 text-sm text-secondary">
                    <li>Cabecera del trabajo persistida.</li>
                    <li>Componentes persistidos.</li>
                    <li>Cálculo técnico simplificado disponible.</li>
                    <li>Sin OT automática todavía.</li>
                </ul>
            </article>

            <article class="rounded-xl border border-secondary/15 bg-surface p-5">
                <div class="flex items-center justify-between gap-3">
                    <div>
                        <p class="text-xs font-medium text-secondary">Snapshot actual</p>
                        <p class="mt-1 text-sm text-primary">Totales del cálculo simplificado</p>
                    </div>
                    <?php if ($jobId > 0): ?>
                        <div class="flex gap-2">
                            <a href="#" hx-get="router.php?view=imprenta_ops_parte_trabajo&job_id=<?php echo (int) $jobId; ?>" hx-target="#main-content" class="rounded-md border border-secondary/20 bg-surface px-3 py-2 text-xs font-medium text-primary hover:bg-neutral/50">Imprimir Parte</a>
                            <?php if (in_array((string)($job['status'] ?? ''), ['estimating', 'ready_for_ot'], true)): ?>
                                <form hx-post="router.php?view=imprenta_ops_trabajo_detalle&action=create_order" hx-target="#main-content">
                                    <input type="hidden" name="job_id" value="<?php echo (int) $jobId; ?>">
                                    <button type="submit" class="rounded-md bg-tertiary px-3 py-2 text-xs font-medium text-white hover:opacity-90">Generar OT</button>
                                </form>
                            <?php endif; ?>
                            <form hx-post="router.php?view=imprenta_ops_trabajo_detalle&action=recalculate_job" hx-target="#main-content">
                                <input type="hidden" name="job_id" value="<?php echo (int) $jobId; ?>">
                                <button type="submit" class="rounded-md border border-secondary/20 px-3 py-2 text-xs font-medium text-primary">Recalcular</button>
                            </form>
                        </div>
                    <?php endif; ?>
                </div>
                <div class="mt-3 grid grid-cols-2 gap-3 text-sm">
                    <div class="rounded-lg border border-secondary/10 p-3">
                        <dt class="text-xs font-medium text-secondary">Total técnico</dt>
                        <dd class="mt-1 font-semibold text-primary"><?php echo s(number_format((float) (($jobCostSnapshot['totals']['total_cost'] ?? 0)), 2, ',', '.')); ?> €</dd>
                    </div>
                    <div class="rounded-lg border border-secondary/10 p-3">
                        <dt class="text-xs font-medium text-secondary">Papel</dt>
                        <dd class="mt-1 font-semibold text-primary"><?php echo s(number_format((float) (($jobCostSnapshot['totals']['paper_cost'] ?? 0)), 2, ',', '.')); ?> €</dd>
                    </div>
                    <div class="rounded-lg border border-secondary/10 p-3">
                        <dt class="text-xs font-medium text-secondary">Máquina</dt>
                        <dd class="mt-1 font-semibold text-primary"><?php echo s(number_format((float) (($jobCostSnapshot['totals']['machine_cost'] ?? 0)), 2, ',', '.')); ?> €</dd>
                    </div>
                    <div class="rounded-lg border border-secondary/10 p-3">
                        <dt class="text-xs font-medium text-secondary">Tinta</dt>
                        <dd class="mt-1 font-semibold text-primary"><?php echo s(number_format((float) (($jobCostSnapshot['totals']['ink_cost'] ?? 0)), 2, ',', '.')); ?> €</dd>
                    </div>
                    <div class="rounded-lg border border-secondary/10 p-3">
                        <dt class="text-xs font-medium text-secondary">Componentes calculados</dt>
                        <dd class="mt-1 font-semibold text-primary"><?php echo (int) (($jobCostSnapshot['totals']['components'] ?? 0)); ?></dd>
                    </div>
                </div>
            </article>
        </aside>
    </section>

    <section class="grid gap-4 xl:grid-cols-[1fr_0.9fr]">
        <article class="rounded-xl border border-secondary/15 bg-surface p-5 space-y-4">
            <div class="flex items-center justify-between gap-3">
                <div>
                    <p class="text-xs font-medium text-secondary">Componentes del trabajo</p>
                    <h3 class="text-lg font-display font-semibold text-primary flex items-center gap-2">Piezas técnicas</h3>
                </div>
                <?php if ($jobId > 0): ?>
                    <span class="rounded-full bg-secondary/10 px-3 py-1 text-xs font-medium text-primary"><?php echo (int) $componentCount; ?> componentes</span>
                <?php endif; ?>
            </div>

            <?php if ($jobId <= 0): ?>
                <div class="rounded-lg border border-dashed border-secondary/25 bg-neutral/20 p-4 text-sm text-secondary">
                    Guarda primero el trabajo técnico para empezar a añadir componentes.
                </div>
            <?php else: ?>
                <form hx-post="router.php?view=imprenta_ops_trabajo_detalle&action=save_component" hx-target="#main-content" class="grid gap-4 md:grid-cols-2">
                    <input type="hidden" name="job_id" value="<?php echo (int) $jobId; ?>">
                    <input type="hidden" name="component_id" value="0">

                    <label class="space-y-1 md:col-span-2">
                        <span class="text-xs font-medium text-secondary">Nombre del componente</span>
                        <input type="text" name="name" required maxlength="190" placeholder="Ej. Cubierta, interior, flyer frontal" class="w-full rounded-md border border-secondary/20 bg-neutral px-3 py-2 text-sm">
                    </label>

                    <label class="space-y-1">
                        <span class="text-xs font-medium text-secondary">Tipo</span>
                        <select name="component_type" data-core-select class="w-full rounded-md border border-secondary/20 bg-neutral px-3 py-2 text-sm">
                            <?php foreach ($componentTypeLabels as $value => $label): ?>
                                <option value="<?php echo s($value); ?>"><?php echo s($label); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>

                    <label class="space-y-1">
                        <span class="text-xs font-medium text-secondary">Colores</span>
                        <input type="text" name="colors_spec" placeholder="Ej. 4+4" class="w-full rounded-md border border-secondary/20 bg-neutral px-3 py-2 text-sm">
                    </label>

                    <label class="space-y-1">
                        <span class="text-xs font-medium text-secondary">Ancho mm</span>
                        <input type="number" step="0.01" min="0" name="width_mm" class="w-full rounded-md border border-secondary/20 bg-neutral px-3 py-2 text-sm">
                    </label>

                    <label class="space-y-1">
                        <span class="text-xs font-medium text-secondary">Alto mm</span>
                        <input type="number" step="0.01" min="0" name="height_mm" class="w-full rounded-md border border-secondary/20 bg-neutral px-3 py-2 text-sm">
                    </label>

                    <label class="space-y-1">
                        <span class="text-xs font-medium text-secondary">Páginas</span>
                        <input type="number" min="1" name="pages" value="1" class="w-full rounded-md border border-secondary/20 bg-neutral px-3 py-2 text-sm">
                    </label>

                    <label class="space-y-1">
                        <span class="text-xs font-medium text-secondary">Cantidad</span>
                        <input type="number" min="0" name="quantity" value="<?php echo (int) ($job['quantity'] ?? 0); ?>" class="w-full rounded-md border border-secondary/20 bg-neutral px-3 py-2 text-sm">
                    </label>

                    <label class="space-y-1">
                        <span class="text-xs font-medium text-secondary">Material ID</span>
                        <select name="material_id" data-core-select class="w-full rounded-md border border-secondary/20 bg-neutral px-3 py-2 text-sm">
                            <option value="0">Sin fijar</option>
                            <?php foreach ($materials as $material): ?>
                                <option value="<?php echo (int) ($material['id'] ?? 0); ?>"><?php echo s((string) ($material['name'] ?? '')); ?><?php echo !empty($material['width_mm']) && !empty($material['height_mm']) ? ' · ' . s((string) $material['width_mm']) . 'x' . s((string) $material['height_mm']) : ''; ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>

                    <label class="space-y-1">
                        <span class="text-xs font-medium text-secondary">Máquina ID</span>
                        <select name="machine_id" data-core-select class="w-full rounded-md border border-secondary/20 bg-neutral px-3 py-2 text-sm">
                            <option value="0">Sin fijar</option>
                            <?php foreach ($machines as $machine): ?>
                                <option value="<?php echo (int) ($machine['id'] ?? 0); ?>"><?php echo s((string) ($machine['name'] ?? '')); ?><?php echo !empty($machine['max_width_mm']) && !empty($machine['max_height_mm']) ? ' · ' . s((string) $machine['max_width_mm']) . 'x' . s((string) $machine['max_height_mm']) : ''; ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>

                    <div class="md:col-span-2 flex justify-end">
                        <button type="submit" class="rounded-md border border-secondary/20 px-4 py-2 text-xs font-medium text-primary">Añadir componente</button>
                    </div>
                </form>
            <?php endif; ?>
        </article>

        <article class="rounded-xl border border-secondary/15 bg-surface p-5 space-y-4">
            <div>
                <p class="text-xs font-medium text-secondary">Listado persistido</p>
                <h3 class="text-lg font-display font-semibold text-primary flex items-center gap-2">Componentes guardados</h3>
            </div>

            <?php if ($components === []): ?>
                <div class="rounded-lg border border-dashed border-secondary/25 bg-neutral/20 p-4 text-sm text-secondary">
                    No hay componentes todavía.
                </div>
            <?php else: ?>
                <div class="space-y-3">
                    <?php foreach ($components as $component): ?>
                        <article class="rounded-lg border border-secondary/10 bg-neutral/20 p-4">
                            <div class="flex items-start justify-between gap-3">
                                <div>
                                    <p class="font-semibold text-primary"><?php echo s((string) ($component['name'] ?? '')); ?></p>
                                    <p class="mt-1 text-xs text-secondary">
                                        <?php echo s($componentTypeLabels[(string) ($component['component_type'] ?? 'print_piece')] ?? 'Pieza impresa'); ?>
                                        · <?php echo s((string) (($component['width_mm'] ?: '--') . ' x ' . ($component['height_mm'] ?: '--') . ' mm')); ?>
                                        · <?php echo s((string) ($component['colors_spec'] ?? '--')); ?>
                                    </p>
                                </div>
                                <form hx-post="router.php?view=imprenta_ops_trabajo_detalle&action=delete_component" hx-target="#main-content" hx-confirm="¿Eliminar componente?">
                                    <input type="hidden" name="component_id" value="<?php echo (int) ($component['id'] ?? 0); ?>">
                                    <input type="hidden" name="job_id" value="<?php echo (int) $jobId; ?>">
                                    <button type="submit" class="rounded-xs border border-secondary/20 bg-neutral/50 px-3 py-1 text-xs font-medium text-primary">Eliminar</button>
                                </form>
                            </div>
                            <dl class="mt-3 grid grid-cols-2 gap-3 text-sm">
                                <div>
                                    <dt class="text-xs font-medium text-secondary">Páginas</dt>
                                    <dd class="mt-1 text-primary"><?php echo (int) ($component['pages'] ?? 1); ?></dd>
                                </div>
                                <div>
                                    <dt class="text-xs font-medium text-secondary">Cantidad</dt>
                                    <dd class="mt-1 text-primary"><?php echo (int) ($component['quantity'] ?? 0); ?></dd>
                                </div>
                                <div>
                                    <dt class="text-xs font-medium text-secondary">Material ID</dt>
                                    <dd class="mt-1 text-primary"><?php echo (int) ($component['material_id'] ?? 0); ?></dd>
                                </div>
                                <div>
                                    <dt class="text-xs font-medium text-secondary">Máquina ID</dt>
                                    <dd class="mt-1 text-primary"><?php echo (int) ($component['machine_id'] ?? 0); ?></dd>
                                </div>
                            </dl>
                            <details class="mt-3 rounded-lg border border-secondary/10 bg-surface">
                                <summary class="cursor-pointer px-3 py-2 text-xs font-medium text-primary">Editar componente</summary>
                                <form hx-post="router.php?view=imprenta_ops_trabajo_detalle&action=save_component" hx-target="#main-content" class="grid gap-4 border-t border-secondary/10 p-3 md:grid-cols-2">
                                    <input type="hidden" name="job_id" value="<?php echo (int) $jobId; ?>">
                                    <input type="hidden" name="component_id" value="<?php echo (int) ($component['id'] ?? 0); ?>">

                                    <label class="space-y-1 md:col-span-2">
                                        <span class="text-xs font-medium text-secondary">Nombre</span>
                                        <input type="text" name="name" required maxlength="190" value="<?php echo s((string) ($component['name'] ?? '')); ?>" class="w-full rounded-md border border-secondary/20 bg-neutral px-3 py-2 text-sm">
                                    </label>

                                    <label class="space-y-1">
                                        <span class="text-xs font-medium text-secondary">Tipo</span>
                                        <select name="component_type" data-core-select class="w-full rounded-md border border-secondary/20 bg-neutral px-3 py-2 text-sm">
                                            <?php foreach ($componentTypeLabels as $value => $label): ?>
                                                <option value="<?php echo s($value); ?>" <?php echo (string) ($component['component_type'] ?? 'print_piece') === $value ? 'selected' : ''; ?>><?php echo s($label); ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </label>

                                    <label class="space-y-1">
                                        <span class="text-xs font-medium text-secondary">Colores</span>
                                        <input type="text" name="colors_spec" value="<?php echo s((string) ($component['colors_spec'] ?? '')); ?>" class="w-full rounded-md border border-secondary/20 bg-neutral px-3 py-2 text-sm">
                                    </label>

                                    <label class="space-y-1">
                                        <span class="text-xs font-medium text-secondary">Ancho mm</span>
                                        <input type="number" step="0.01" min="0" name="width_mm" value="<?php echo s((string) ($component['width_mm'] ?? '')); ?>" class="w-full rounded-md border border-secondary/20 bg-neutral px-3 py-2 text-sm">
                                    </label>

                                    <label class="space-y-1">
                                        <span class="text-xs font-medium text-secondary">Alto mm</span>
                                        <input type="number" step="0.01" min="0" name="height_mm" value="<?php echo s((string) ($component['height_mm'] ?? '')); ?>" class="w-full rounded-md border border-secondary/20 bg-neutral px-3 py-2 text-sm">
                                    </label>

                                    <label class="space-y-1">
                                        <span class="text-xs font-medium text-secondary">Páginas</span>
                                        <input type="number" min="1" name="pages" value="<?php echo (int) ($component['pages'] ?? 1); ?>" class="w-full rounded-md border border-secondary/20 bg-neutral px-3 py-2 text-sm">
                                    </label>

                                    <label class="space-y-1">
                                        <span class="text-xs font-medium text-secondary">Cantidad</span>
                                        <input type="number" min="0" name="quantity" value="<?php echo (int) ($component['quantity'] ?? 0); ?>" class="w-full rounded-md border border-secondary/20 bg-neutral px-3 py-2 text-sm">
                                    </label>

                                    <label class="space-y-1">
                                        <span class="text-xs font-medium text-secondary">Material</span>
                                        <select name="material_id" data-core-select class="w-full rounded-md border border-secondary/20 bg-neutral px-3 py-2 text-sm">
                                            <option value="0">Sin fijar</option>
                                            <?php foreach ($materials as $material): ?>
                                                <option value="<?php echo (int) ($material['id'] ?? 0); ?>" <?php echo (int) ($component['material_id'] ?? 0) === (int) ($material['id'] ?? 0) ? 'selected' : ''; ?>>
                                                    <?php echo s((string) ($material['name'] ?? '')); ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </label>

                                    <label class="space-y-1">
                                        <span class="text-xs font-medium text-secondary">Máquina</span>
                                        <select name="machine_id" data-core-select class="w-full rounded-md border border-secondary/20 bg-neutral px-3 py-2 text-sm">
                                            <option value="0">Sin fijar</option>
                                            <?php foreach ($machines as $machine): ?>
                                                <option value="<?php echo (int) ($machine['id'] ?? 0); ?>" <?php echo (int) ($component['machine_id'] ?? 0) === (int) ($machine['id'] ?? 0) ? 'selected' : ''; ?>>
                                                    <?php echo s((string) ($machine['name'] ?? '')); ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </label>

                                    <div class="md:col-span-2 flex justify-end">
                                        <button type="submit" class="rounded-md border border-secondary/20 px-4 py-2 text-xs font-medium text-primary">Guardar componente</button>
                                    </div>
                                </form>
                            </details>
                            <?php if (($component['_snapshot']['status'] ?? '') === 'calculated' && !empty($component['_snapshot']['recommended'])): ?>
                                <?php $recommended = $component['_snapshot']['recommended']; ?>
                                <div class="mt-3 rounded-lg border border-secondary/15 bg-surface p-3">
                                    <p class="text-xs font-medium text-secondary">Recomendación actual</p>
                                    <p class="mt-1 text-sm font-semibold text-primary"><?php echo s((string) ($recommended['machine_name'] ?? '')); ?> · <?php echo s((string) ($recommended['material_name'] ?? '')); ?></p>
                                    <div class="mt-2 grid grid-cols-2 gap-3 text-sm">
                                        <div>
                                            <dt class="text-xs font-medium text-secondary">Ups</dt>
                                            <dd class="mt-1 text-primary"><?php echo (int) ($recommended['ups'] ?? 0); ?></dd>
                                        </div>
                                        <div>
                                            <dt class="text-xs font-medium text-secondary">Pliegos</dt>
                                            <dd class="mt-1 text-primary"><?php echo (int) ($recommended['total_sheets'] ?? 0); ?></dd>
                                        </div>
                                        <div>
                                            <dt class="text-xs font-medium text-secondary">Papel</dt>
                                            <dd class="mt-1 text-primary"><?php echo s(number_format((float) ($recommended['paper_cost'] ?? 0), 2, ',', '.')); ?> €</dd>
                                        </div>
                                        <div>
                                            <dt class="text-xs font-medium text-secondary">Máquina</dt>
                                            <dd class="mt-1 text-primary"><?php echo s(number_format((float) ($recommended['machine_cost'] ?? 0), 2, ',', '.')); ?> €</dd>
                                        </div>
                                        <div>
                                            <dt class="text-xs font-medium text-secondary">Tinta</dt>
                                            <dd class="mt-1 text-primary"><?php echo s(number_format((float) ($recommended['ink_cost'] ?? 0), 2, ',', '.')); ?> €</dd>
                                        </div>
                                    </div>
                                    <p class="mt-2 text-sm text-primary">Total técnico componente: <?php echo s(number_format((float) ($recommended['total_cost'] ?? 0), 2, ',', '.')); ?> €</p>
                                    
                                    <?php if (!empty($component['_snapshot']['alternatives']) && count($component['_snapshot']['alternatives']) > 1): ?>
                                        <div class="mt-4 border-t border-secondary/10 pt-3">
                                            <p class="text-xs font-medium text-secondary mb-2">Alternativas analizadas</p>
                                            <ul class="space-y-2">
                                                <?php foreach (array_slice($component['_snapshot']['alternatives'], 1) as $alt): ?>
                                                    <li class="flex justify-between text-[11px] text-secondary">
                                                        <span><?php echo s((string) ($alt['machine_name'] ?? '')); ?> · <?php echo s((string) ($alt['material_name'] ?? '')); ?></span>
                                                        <span class="font-mono"><?php echo s(number_format((float) ($alt['total_cost'] ?? 0), 2, ',', '.')); ?> €</span>
                                                    </li>
                                                <?php endforeach; ?>
                                            </ul>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            <?php elseif (($component['_snapshot']['status'] ?? '') === 'incomplete'): ?>
                                <div class="mt-3 rounded-lg border border-secondary/15 bg-neutral/30 p-3 text-sm text-secondary">
                                    <?php echo s((string) ($component['_snapshot']['message'] ?? 'Cálculo incompleto.')); ?>
                                </div>
                            <?php endif; ?>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </article>
    </section>
</div>
