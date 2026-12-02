<?php
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib/settings.php';
$settings = gt_settings_get($pdo);
$clientId = isset($module_mount_client_id) ? (int) $module_mount_client_id : 0;
$vehicles = [];
$ordersByVehicle = [];
if ($clientId > 0) {
    try {
        $stmt = $pdo->prepare("SELECT v.id, v.plate, v.brand, v.model, v.model_year, (SELECT COUNT(*) FROM mod_gt_work_orders o WHERE o.vehicle_id=v.id) AS orders_total FROM mod_gt_vehicles v WHERE v.client_id = ? ORDER BY v.created_at DESC");
        $stmt->execute([$clientId]);
        $vehicles = $stmt->fetchAll(PDO::FETCH_ASSOC);

        if (!empty($vehicles)) {
            $vehicleIds = array_map(static function (array $v): int {
                return (int) ($v['id'] ?? 0);
            }, $vehicles);
            $vehicleIds = array_values(array_filter($vehicleIds, static function (int $id): bool {
                return $id > 0;
            }));
            if (!empty($vehicleIds)) {
                $placeholders = implode(',', array_fill(0, count($vehicleIds), '?'));
                $ordersStmt = $pdo->prepare("
                    SELECT o.vehicle_id, o.status, o.public_code, COALESCE(e.total_amount, 0) AS total_amount, COALESCE(e.status, 'draft') AS estimate_status
                    FROM mod_gt_work_orders o
                    LEFT JOIN mod_gt_estimates e ON e.work_order_id = o.id
                    WHERE o.vehicle_id IN ($placeholders)
                    ORDER BY o.updated_at DESC
                ");
                $ordersStmt->execute($vehicleIds);
                $rows = $ordersStmt->fetchAll(PDO::FETCH_ASSOC);
                foreach ($rows as $row) {
                    $vid = (int) ($row['vehicle_id'] ?? 0);
                    if ($vid <= 0 || isset($ordersByVehicle[$vid])) {
                        continue;
                    }
                    $ordersByVehicle[$vid] = $row;
                }
            }
        }
    } catch (Throwable $e) {}
}
?>
<?php
$companyQuery = isset($_GET['company_id']) ? (int) $_GET['company_id'] : 0;
?>
<section class="bg-surface rounded-lg border border-secondary/10 p-5 space-y-4"><div class="flex items-center justify-between"><div><p class="label-mono text-[10px] text-secondary"><?php echo s((string) ($settings['module_subtitle'] ?? 'Taller')); ?></p><h3 class="font-display font-bold text-primary uppercase tracking-tight"><?php echo s((string) ($settings['texts']['client_panel_title'] ?? 'Mis Vehículos')); ?></h3></div><button hx-get="router.php?view=gt_activos" hx-target="#main-content" class="label-mono text-[9px] text-tertiary border border-tertiary/30 px-2 py-1 rounded-xs hover:bg-tertiary/10">Ir al Taller</button></div><?php if (empty($vehicles)): ?><p class="label-mono text-[10px] text-secondary">Sin vehículos asociados.</p><?php else: ?><div class="space-y-2"><?php foreach ($vehicles as $v): ?><?php $vid = (int) ($v['id'] ?? 0); $latest = $ordersByVehicle[$vid] ?? null; ?><article class="bg-neutral/30 border border-secondary/10 rounded-md p-3"><div class="flex items-center justify-between"><div><p class="text-sm font-bold text-primary"><?php echo s((string)$v['plate']); ?> · <?php echo s(trim((string)$v['brand'].' '.(string)$v['model'])); ?></p><p class="label-mono text-[9px] text-secondary">Año: <?php echo s((string)($v['model_year'] ?? 'N/D')); ?> · Órdenes: <?php echo (int)($v['orders_total'] ?? 0); ?></p></div><?php if ($latest): ?><span class="label-mono text-[8px] px-2 py-0.5 rounded border border-secondary/20 bg-surface"><?php echo s(gt_status_label($settings, (string) ($latest['status'] ?? ''))); ?></span><?php endif; ?></div><?php if ($latest): ?><p class="label-mono text-[9px] text-secondary mt-2">Código: <?php echo s((string) ($latest['public_code'] ?? '')); ?> · Presupuesto: <?php echo number_format((float) ($latest['total_amount'] ?? 0), 2); ?> EUR (<?php echo s(strtoupper((string) ($latest['estimate_status'] ?? 'draft'))); ?>)</p><div class="mt-2"><?php $estimateUrl = app_public_url('gestion-taller-presupuesto', ['code' => (string) ($latest['public_code'] ?? '')]); if ($companyQuery > 0) { $estimateUrl .= '&company_id=' . urlencode((string) $companyQuery); } ?><a href="<?php echo s($estimateUrl); ?>" class="inline-flex px-2.5 py-1 rounded border border-tertiary/30 text-tertiary label-mono text-[9px] hover:bg-tertiary/10">Ver y aprobar presupuesto</a></div><?php endif; ?></article><?php endforeach; ?></div><?php endif; ?></section>
