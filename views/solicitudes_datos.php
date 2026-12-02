<?php
/** @var PDO $pdo */

$flash = isset($solicitudes_datos_action_result) && is_array($solicitudes_datos_action_result) ? $solicitudes_datos_action_result : null;

$statusFilter = strtolower(trim((string) ($_GET['status'] ?? '')));
if (!in_array($statusFilter, ['', 'pending', 'approved', 'rejected', 'partial'], true)) {
    $statusFilter = '';
}

$rows = [];
try {
    $sql = "
        SELECT r.*, rc.name AS requester_name, tc.name AS target_name, u.name AS resolved_by_name
        FROM data_erasure_requests r
        LEFT JOIN clients rc ON rc.id = r.requester_client_id
        LEFT JOIN clients tc ON tc.id = r.target_client_id
        LEFT JOIN users u ON u.id = r.resolved_by_user_id
        WHERE (:status_filter = '' OR r.status = :status_match)
        ORDER BY CASE WHEN r.status = 'pending' THEN 0 ELSE 1 END ASC, r.created_at DESC, r.id DESC
        LIMIT 300
    ";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([
        ':status_filter' => $statusFilter,
        ':status_match' => $statusFilter,
    ]);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
} catch (Throwable $e) {
    error_log('Solicitudes RGPD list error: ' . $e->getMessage());
    $rows = [];
}
?>

<div class="animate-in fade-in slide-in-from-bottom-2 duration-500 space-y-6">
    <div data-ds-component="module-hero" class="flex items-center justify-between gap-3">
        <div>
            <h2 class="text-3xl font-display font-bold tracking-tight text-primary">Solicitudes RGPD</h2>
            <div class="mt-2 flex" data-context-guide-slot></div>
        </div>
        <form class="flex items-center gap-2" hx-get="router.php" hx-target="#main-content">
            <input type="hidden" name="view" value="solicitudes_datos">
            <select name="status" class="<?php echo ui_field_classes('select', 'md', 'auto'); ?>">
                <option value="" <?php echo $statusFilter === '' ? 'selected' : ''; ?>>Todos</option>
                <option value="pending" <?php echo $statusFilter === 'pending' ? 'selected' : ''; ?>>Pendientes</option>
                <option value="approved" <?php echo $statusFilter === 'approved' ? 'selected' : ''; ?>>Aprobadas</option>
                <option value="partial" <?php echo $statusFilter === 'partial' ? 'selected' : ''; ?>>Parciales</option>
                <option value="rejected" <?php echo $statusFilter === 'rejected' ? 'selected' : ''; ?>>Rechazadas</option>
            </select>
            <button type="submit" class="px-3 py-2 rounded-md border border-secondary/20 label-mono text-[10px]">Filtrar</button>
        </form>
    </div>

    <?php if ($flash && ($flash['ok'] ?? false)): ?>
        <div class="bg-emerald-500/10 border border-emerald-500/30 rounded-md px-4 py-3 label-mono text-[10px] text-emerald-700"><?php echo s((string) ($flash['message'] ?? 'Operación completada.')); ?></div>
    <?php elseif ($flash && ($flash['error'] ?? '') !== ''): ?>
        <div class="bg-red-500/10 border border-red-500/30 rounded-md px-4 py-3 label-mono text-[10px] text-red-700"><?php echo s((string) ($flash['error'] ?? 'Error')); ?></div>
    <?php endif; ?>

    <div class="space-y-3">
        <?php if (empty($rows)): ?>
            <div class="bg-surface rounded-lg border border-secondary/10 px-6 py-8 label-mono text-[10px] text-secondary">No hay solicitudes para este filtro.</div>
        <?php else: ?>
            <?php foreach ($rows as $row): ?>
                <?php
                $id = (int) ($row['id'] ?? 0);
                $status = (string) ($row['status'] ?? 'pending');
                $isPending = $status === 'pending';
                ?>
                <section data-rgpd-request="1" class="bg-surface rounded-lg border border-secondary/10 p-4 space-y-3">
                    <div class="flex items-center justify-between gap-3">
                        <div>
                            <p class="font-semibold text-primary">Solicitud #<?php echo $id; ?> · <?php echo s((string) ($row['target_name'] ?? 'Cliente')); ?></p>
                            <p class="label-mono text-[10px] text-secondary">Solicitante: <?php echo s((string) ($row['requester_name'] ?? 'Cliente')); ?> · <?php echo s((string) ($row['requester_email'] ?? '')); ?></p>
                        </div>
                        <span class="<?php echo ui_badge_classes($status === 'pending' ? 'amber' : ($status === 'approved' ? 'emerald' : ($status === 'partial' ? 'blue' : 'red')), 'soft', 'sm'); ?>"><?php echo s($status); ?></span>
                    </div>
                    <p class="text-sm text-secondary whitespace-pre-wrap"><?php echo s((string) ($row['reason'] ?? 'Sin detalle adicional.')); ?></p>
                    <p class="label-mono text-[10px] text-secondary">Creada: <?php echo s((string) ($row['created_at'] ?? '')); ?><?php if (!$isPending): ?> · Resuelta por <?php echo s((string) ($row['resolved_by_name'] ?? 'N/D')); ?> el <?php echo s((string) ($row['resolved_at'] ?? '')); ?><?php endif; ?></p>

                    <?php if ($isPending): ?>
                        <div class="grid grid-cols-1 md:grid-cols-3 gap-2">
                            <form hx-post="router.php?view=solicitudes_datos&action=approved" hx-target="#main-content" class="space-y-2">
                                <input type="hidden" name="id" value="<?php echo $id; ?>">
                                <textarea name="resolution_summary" rows="2" placeholder="Resumen para aprobación" class="<?php echo ui_field_classes('textarea'); ?>"></textarea>
                                <button type="submit" class="w-full px-3 py-2 rounded-md bg-emerald-600 text-white label-mono text-[10px]">Aprobar</button>
                            </form>
                            <form hx-post="router.php?view=solicitudes_datos&action=partial" hx-target="#main-content" class="space-y-2">
                                <input type="hidden" name="id" value="<?php echo $id; ?>">
                                <textarea name="resolution_summary" rows="2" placeholder="Motivo de resolución parcial" class="<?php echo ui_field_classes('textarea'); ?>"></textarea>
                                <button type="submit" class="w-full px-3 py-2 rounded-md bg-blue-600 text-white label-mono text-[10px]">Parcial</button>
                            </form>
                            <form hx-post="router.php?view=solicitudes_datos&action=rejected" hx-target="#main-content" class="space-y-2">
                                <input type="hidden" name="id" value="<?php echo $id; ?>">
                                <textarea name="resolution_summary" rows="2" placeholder="Motivo de rechazo" class="<?php echo ui_field_classes('textarea'); ?>"></textarea>
                                <button type="submit" class="<?php echo ui_button_classes('danger', 'sm'); ?> w-full">Rechazar</button>
                            </form>
                        </div>
                    <?php else: ?>
                        <div class="rounded-md border border-secondary/15 bg-neutral/30 px-3 py-2 label-mono text-[10px] text-secondary">
                            <?php echo s((string) ($row['resolution_summary'] ?? 'Sin resumen de resolución.')); ?>
                        </div>
                        <?php if (in_array($status, ['approved', 'partial'], true)): ?>
                            <form hx-post="router.php?view=solicitudes_datos&action=retry_external" hx-target="#main-content" class="pt-2">
                                <input type="hidden" name="id" value="<?php echo $id; ?>">
                                <button type="submit" class="<?php echo ui_button_classes('secondary', 'sm'); ?>">Reintentar barrido externo</button>
                            </form>
                        <?php endif; ?>
                    <?php endif; ?>
                </section>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</div>
