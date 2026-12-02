<?php
/** @var PDO $pdo */

$coreBudgetClientId = (int) ($module_mount_client_id ?? $clientId ?? $client_id ?? $_GET['client_id'] ?? 0);
$coreBudgetIsPortal = (($module_mount_context ?? '') === 'client_portal');
$coreBudgetRows = [];
$coreBudgetItemsById = [];
$coreBudgetThreadCountsById = [];

$coreBudgetFormatMoney = static function ($value): string {
    return number_format((float) $value, 2, ',', '.') . ' EUR';
};
$coreBudgetFormatDate = static function (?string $value): string {
    if (!$value) {
        return '-';
    }
    $ts = strtotime($value);
    return $ts ? date('d/m/Y', $ts) : '-';
};
$coreBudgetStatusMeta = static function (string $status): array {
    return match (strtolower(trim($status))) {
        'sent' => ['label' => 'Enviado', 'class' => ui_badge_classes('warning', 'soft', 'sm')],
        'accepted' => ['label' => 'Aceptado', 'class' => ui_badge_classes('success', 'soft', 'sm')],
        'rejected' => ['label' => 'Rechazado', 'class' => ui_badge_classes('danger', 'soft', 'sm')],
        'cancelled' => ['label' => 'Cancelado', 'class' => ui_badge_classes('neutral', 'soft', 'sm')],
        default => ['label' => 'Borrador', 'class' => ui_badge_classes('special', 'soft', 'sm')],
    };
};
$coreBudgetBuildPortalUrl = static function (array $overrides = [], array $remove = []): string {
    $params = $_GET;
    foreach (['portal_billing_download', 'portal_commercial_ok', 'portal_commercial_error'] as $dropKey) {
        unset($params[$dropKey]);
    }
    foreach ($remove as $dropKey) {
        unset($params[$dropKey]);
    }
    foreach ($overrides as $key => $value) {
        if ($value === null) {
            unset($params[$key]);
            continue;
        }
        $params[$key] = $value;
    }
    $query = http_build_query($params);
    return 'portal.php' . ($query !== '' ? '?' . $query : '');
};

if ($coreBudgetClientId > 0) {
    try {
        $stmtBudgets = $pdo->prepare('
            SELECT b.*, u.name AS owner_name
            FROM core_budgets b
            LEFT JOIN users u ON u.id = b.created_by_user_id
            WHERE b.client_id = :client_id
            ORDER BY b.id DESC
            LIMIT 12
        ');
        $stmtBudgets->execute([':client_id' => $coreBudgetClientId]);
        $coreBudgetRows = $stmtBudgets->fetchAll(PDO::FETCH_ASSOC) ?: [];

        if ($coreBudgetRows !== []) {
            $budgetIds = array_values(array_filter(array_map(static fn(array $row): int => (int) ($row['id'] ?? 0), $coreBudgetRows)));
            if ($budgetIds !== []) {
                $placeholders = implode(',', array_fill(0, count($budgetIds), '?'));

                $stmtItems = $pdo->prepare("
                    SELECT *
                    FROM core_budget_items
                    WHERE budget_id IN ($placeholders)
                    ORDER BY budget_id ASC, sort_order ASC, id ASC
                ");
                $stmtItems->execute($budgetIds);
                foreach (($stmtItems->fetchAll(PDO::FETCH_ASSOC) ?: []) as $itemRow) {
                    $budgetId = (int) ($itemRow['budget_id'] ?? 0);
                    if (!isset($coreBudgetItemsById[$budgetId])) {
                        $coreBudgetItemsById[$budgetId] = [];
                    }
                    $coreBudgetItemsById[$budgetId][] = $itemRow;
                }

                try {
                    $stmtThread = $pdo->prepare("
                        SELECT budget_id, COUNT(*) AS total
                        FROM core_budget_thread_messages
                        WHERE budget_id IN ($placeholders)
                        GROUP BY budget_id
                    ");
                    $stmtThread->execute($budgetIds);
                    foreach (($stmtThread->fetchAll(PDO::FETCH_ASSOC) ?: []) as $threadRow) {
                        $coreBudgetThreadCountsById[(int) ($threadRow['budget_id'] ?? 0)] = (int) ($threadRow['total'] ?? 0);
                    }
                } catch (Throwable $e) {
                    $coreBudgetThreadCountsById = [];
                }
            }
        }
    } catch (Throwable $e) {
        $coreBudgetRows = [];
        $coreBudgetItemsById = [];
        $coreBudgetThreadCountsById = [];
    }
}
?>
<section data-portal-interactive="<?php echo $coreBudgetIsPortal ? '1' : '0'; ?>" class="bg-white border border-slate-200 rounded-lg overflow-hidden">
    <header class="flex items-center justify-between gap-3 px-4 py-3 border-b border-slate-200 bg-slate-50">
        <div>
            <p class="text-sm font-semibold text-slate-900">Presupuestos</p>
            <p class="text-xs text-slate-500">Historial comercial del cliente y acciones permitidas según estado.</p>
        </div>
        <?php if (!$coreBudgetIsPortal): ?>
            <a
                href="router.php?view=propuestas_presupuestos"
                hx-get="router.php?view=propuestas_presupuestos"
                hx-target="#main-content"
                hx-swap="innerHTML"
                hx-push-url="admin.php?view=propuestas_presupuestos"
                class="bg-white hover:bg-slate-100 <?php echo ui_badge_classes('neutral', 'soft', 'lg'); ?>"
            >Abrir gestión</a>
        <?php endif; ?>
    </header>

    <div class="p-4 space-y-3">
        <?php if ($coreBudgetRows === []): ?>
            <p class="rounded-lg border border-dashed border-slate-300 px-4 py-6 text-sm text-slate-500 text-center">No hay presupuestos vinculados a este cliente.</p>
        <?php else: ?>
            <?php foreach ($coreBudgetRows as $budgetRow): ?>
                <?php
                $budgetId = (int) ($budgetRow['id'] ?? 0);
                $statusValue = (string) ($budgetRow['status'] ?? 'draft');
                $statusMeta = $coreBudgetStatusMeta($statusValue);
                $budgetItems = $coreBudgetItemsById[$budgetId] ?? [];
                $threadCount = (int) ($coreBudgetThreadCountsById[$budgetId] ?? 0);
                $canPortalDecide = $coreBudgetIsPortal && strtolower($statusValue) === 'sent';
                ?>
                <details class="rounded-xl border border-slate-200 bg-white overflow-hidden" <?php echo $canPortalDecide ? 'open' : ''; ?>>
                    <summary class="cursor-pointer list-none px-4 py-3">
                        <div class="flex flex-col gap-3 md:flex-row md:items-center md:justify-between">
                            <div class="min-w-0">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="text-sm font-semibold text-slate-900"><?php echo s((string) ($budgetRow['title'] ?? 'Presupuesto sin título')); ?></span>
                                    <span class="<?php echo s($statusMeta['class']); ?>">
                                        <?php echo s($statusMeta['label']); ?>
                                    </span>
                                    <?php if ($threadCount > 0): ?>
                                        <span class="<?php echo ui_badge_classes('neutral', 'soft', 'md', true); ?>">
                                            <?php echo $threadCount; ?> mensaje<?php echo $threadCount === 1 ? '' : 's'; ?>
                                        </span>
                                    <?php endif; ?>
                                </div>
                                <p class="mt-1 text-xs text-slate-500">
                                    Total <?php echo s($coreBudgetFormatMoney($budgetRow['total'] ?? 0)); ?>
                                    · Válido hasta <?php echo s($coreBudgetFormatDate((string) ($budgetRow['valid_until'] ?? ''))); ?>
                                    <?php if (trim((string) ($budgetRow['owner_name'] ?? '')) !== ''): ?>
                                        · Responsable <?php echo s((string) $budgetRow['owner_name']); ?>
                                    <?php endif; ?>
                                </p>
                            </div>
                            <div class="text-xs text-slate-400">
                                #<?php echo $budgetId; ?>
                            </div>
                        </div>
                    </summary>

                    <div class="border-t border-slate-100 px-4 py-4 space-y-4 bg-slate-50/50">
                        <?php if (trim((string) ($budgetRow['description'] ?? '')) !== ''): ?>
                            <div>
                                <p class="text-[11px] font-semibold uppercase tracking-wide text-slate-500 mb-1">Descripción</p>
                                <p class="text-sm text-slate-700 whitespace-pre-line"><?php echo s((string) $budgetRow['description']); ?></p>
                            </div>
                        <?php endif; ?>

                        <div>
                            <p class="text-[11px] font-semibold uppercase tracking-wide text-slate-500 mb-2">Conceptos</p>
                            <?php if ($budgetItems === []): ?>
                                <p class="text-sm text-slate-500">Sin líneas detalladas.</p>
                            <?php else: ?>
                                <div class="overflow-x-auto">
                                    <table class="min-w-full text-sm">
                                        <thead>
                                            <tr class="text-left text-slate-500 border-b border-slate-200">
                                                <th class="py-2 pr-3">Concepto</th>
                                                <th class="py-2 pr-3 text-right">Cant.</th>
                                                <th class="py-2 pr-3 text-right">Precio</th>
                                                <th class="py-2 text-right">Total</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($budgetItems as $itemRow): ?>
                                                <tr class="border-b border-slate-100 last:border-0">
                                                    <td class="py-2 pr-3 text-slate-700"><?php echo s((string) ($itemRow['concept'] ?? '')); ?></td>
                                                    <td class="py-2 pr-3 text-right text-slate-500"><?php echo number_format((float) ($itemRow['qty'] ?? 0), 2, ',', '.'); ?></td>
                                                    <td class="py-2 pr-3 text-right text-slate-500"><?php echo s($coreBudgetFormatMoney($itemRow['unit_price'] ?? 0)); ?></td>
                                                    <td class="py-2 text-right font-semibold text-slate-800"><?php echo s($coreBudgetFormatMoney($itemRow['line_total'] ?? 0)); ?></td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            <?php endif; ?>
                        </div>

                        <?php if ($canPortalDecide): ?>
                            <div class="flex flex-wrap items-center justify-end gap-2">
                                <form method="post" action="<?php echo s($coreBudgetBuildPortalUrl()); ?>" onsubmit="return confirm('¿Confirmas que quieres rechazar este presupuesto?');">
                                    <input type="hidden" name="portal_commercial_action" value="reject_budget">
                                    <input type="hidden" name="budget_id" value="<?php echo $budgetId; ?>">
                                    <button type="submit" class="<?php echo ui_button_classes('danger', 'md'); ?>">Rechazar</button>
                                </form>
                                <form method="post" action="<?php echo s($coreBudgetBuildPortalUrl()); ?>" onsubmit="return confirm('¿Confirmas que quieres aceptar este presupuesto?');">
                                    <input type="hidden" name="portal_commercial_action" value="accept_budget">
                                    <input type="hidden" name="budget_id" value="<?php echo $budgetId; ?>">
                                    <button type="submit" class="inline-flex items-center rounded-md bg-emerald-600 px-3 py-2 text-sm font-semibold text-white hover:bg-emerald-500">Aceptar presupuesto</button>
                                </form>
                            </div>
                        <?php elseif ($coreBudgetIsPortal): ?>
                            <div class="rounded-lg border border-slate-200 bg-white px-3 py-2 text-xs text-slate-500">
                                <?php if (strtolower($statusValue) === 'accepted'): ?>
                                    Este presupuesto ya fue aceptado y no admite nuevas acciones del cliente.
                                <?php elseif (strtolower($statusValue) === 'rejected'): ?>
                                    Este presupuesto ya fue rechazado y no admite nuevas acciones del cliente.
                                <?php elseif (strtolower($statusValue) === 'cancelled'): ?>
                                    Este presupuesto fue cancelado y no admite nuevas acciones.
                                <?php else: ?>
                                    Este presupuesto aún no está enviado al cliente, por lo que no puede aceptarse ni rechazarse desde el portal.
                                <?php endif; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </details>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</section>
