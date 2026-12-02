<?php
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../../../helpers.php';
require_once __DIR__ . '/../lib/settings.php';
require_once __DIR__ . '/../lib/cierre.php';
$trackFecha = static fn ($v): string => (string) $v !== '' && strtotime((string) $v) ? date('d/m/Y H:i', strtotime((string) $v)) : '';
$trackMethod = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
if ($trackMethod !== 'GET') {
    http_response_code(405);
    echo 'Metodo HTTP no permitido.';
    exit;
}
$code = strtoupper(trim((string) ($_REQUEST['code'] ?? '')));
$lastnameRaw = trim((string) ($_REQUEST['lastname'] ?? ''));
$lastname = mb_strtolower($lastnameRaw, 'UTF-8');
$order = null; $events = []; $error = ''; $estimate = null;
if ($code !== '' && $lastname !== '') {
    try {
        $stmt = $pdo->prepare("SELECT o.id, o.public_code, o.status, o.breakdown_reason, o.opened_at, o.updated_at, c.name AS client_name, v.plate, v.brand, v.model FROM mod_gt_work_orders o INNER JOIN clients c ON c.id=o.client_id INNER JOIN mod_gt_vehicles v ON v.id=o.vehicle_id WHERE UPPER(o.public_code)=UPPER(?) AND o.security_lastname=? LIMIT 1");
        $stmt->execute([$code, $lastname]);
        $order = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($order) {
            $ev = $pdo->prepare("SELECT title, description, event_at FROM mod_gt_work_order_events WHERE work_order_id=? AND is_public=1 ORDER BY event_at DESC, id DESC LIMIT 20");
            $ev->execute([(int)$order['id']]);
            $events = $ev->fetchAll(PDO::FETCH_ASSOC);
            $est = $pdo->prepare("SELECT status, total_amount FROM mod_gt_estimates WHERE work_order_id=? LIMIT 1");
            $est->execute([(int)$order['id']]);
            $estimate = $est->fetch(PDO::FETCH_ASSOC) ?: null;
        } else {
            $error = 'No se encontró una orden con esos datos de verificación.';
        }
    } catch (Throwable $e) {
        $error = 'No se pudo consultar el estado en este momento.';
    }
}
?>
<!DOCTYPE html><html lang="es"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><title>Seguimiento Taller</title><link rel="stylesheet" href="<?php echo app_path('assets/css/compiled.css'); ?>"></head><body class="min-h-screen bg-neutral/30 text-primary p-4 md:p-8"><div class="max-w-3xl mx-auto space-y-6"><section class="bg-surface rounded-lg border border-secondary/10 p-6"><p class="label-mono text-secondary mb-1">Seguimiento público</p><h1 class="text-3xl font-display font-bold tracking-tight uppercase mb-4">Estado de tu Vehículo</h1><form method="get" class="grid grid-cols-1 md:grid-cols-3 gap-3"><input type="text" name="code" value="<?php echo s($code); ?>" placeholder="Código seguimiento" class="bg-neutral px-4 py-3 rounded-md text-sm border border-secondary/20" required><input type="text" name="lastname" value="<?php echo s($lastnameRaw); ?>" placeholder="Apellido verificación" class="bg-neutral px-4 py-3 rounded-md text-sm border border-secondary/20" required><button type="submit" class="px-4 py-3 rounded-md bg-tertiary text-white font-display font-bold text-sm uppercase tracking-tight">Consultar</button></form><?php if ($error !== ''): ?><div class="mt-4 bg-red-500/10 border border-red-500/30 rounded-md px-4 py-3"><p class="label-mono text-[10px] text-red-700"><?php echo s($error); ?></p></div><?php endif; ?></section><?php if ($order): ?><section class="bg-surface rounded-lg border border-secondary/10 p-6 space-y-4"><div class="flex items-center justify-between"><h2 class="text-xl font-display font-bold uppercase">Orden <?php echo s((string)$order['public_code']); ?></h2><span class="px-3 py-1 rounded border border-secondary/20 bg-neutral label-mono text-[10px]"><?php echo s(gt_status_label(gt_settings_get($pdo), (string)$order['status'])); ?></span></div><p class="text-sm text-secondary">Vehículo: <strong class="text-primary"><?php echo s(trim((string)$order['plate'].' · '.(string)$order['brand'].' '.(string)$order['model'])); ?></strong></p><p class="text-sm text-secondary">Última actualización: <strong class="text-primary"><?php echo s($trackFecha($order['updated_at'])); ?></strong></p><?php if ($estimate): ?><p class="text-sm text-secondary">Presupuesto: <strong class="text-primary"><?php echo number_format((float)($estimate['total_amount'] ?? 0),2); ?> EUR</strong> · <span class="label-mono text-[10px]"><?php echo s(gtdoc_estados_presupuesto()[(string)($estimate['status'] ?? 'draft')][0] ?? (string)($estimate['status'] ?? '')); ?></span></p><?php endif; ?><div><p class="label-mono text-[10px] text-secondary mb-1">Motivo inicial</p><p class="text-sm text-primary"><?php echo s((string)$order['breakdown_reason']); ?></p></div><div class="pt-2 border-t border-secondary/10"><p class="label-mono text-[10px] text-secondary mb-2">Eventos públicos</p><?php if (empty($events)): ?><p class="label-mono text-[10px] text-secondary">Sin eventos públicos por ahora.</p><?php else: ?><div class="space-y-2"><?php foreach ($events as $e): ?><article class="rounded-md border border-secondary/10 bg-neutral/20 p-3"><div class="flex items-center justify-between"><p class="text-sm font-bold text-primary"><?php echo s((string)$e['title']); ?></p><p class="label-mono text-[9px] text-secondary"><?php echo s($trackFecha($e['event_at'])); ?></p></div><?php if ((string)($e['description'] ?? '') !== ''): ?><p class="text-sm text-primary mt-1"><?php echo s((string)$e['description']); ?></p><?php endif; ?></article><?php endforeach; ?></div><?php endif; ?></div></section><section class="bg-tertiary/10 border border-tertiary/30 rounded-lg p-6"><p class="font-display font-bold text-primary uppercase tracking-tight mb-2">¿Quieres más detalle?</p><p class="text-sm text-primary/80 mb-3">Inicia sesión en el portal de cliente para ver diagnóstico completo, historial y documentos del vehículo.</p><a href="<?php echo s(app_path('portal.php')); ?>" class="inline-flex px-4 py-2 rounded-md bg-tertiary text-white font-display font-bold text-sm uppercase tracking-tight">Entrar al Portal</a></section><?php endif; ?></div></body></html>
