<?php
require_once __DIR__ . '/../../../config.php';
require_once __DIR__ . '/../../../helpers.php';
require_once __DIR__ . '/../../../portal_auth.php';
require_once __DIR__ . '/../lib/settings.php';
require_once __DIR__ . '/../lib/commercial_budget.php';

if (!in_array(strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')), ['GET', 'POST'], true)) {
    http_response_code(405);
    echo 'Metodo HTTP no permitido.';
    exit;
}

if (!CRM_INSTALLED) {
    header('Location: ' . app_path('install.php'));
    exit;
}

$portalClient = function_exists('portal_auth_get_active_client')
    ? portal_auth_get_active_client($pdo)
    : portal_auth_get_current_client($pdo);
if (!$portalClient) {
    header('Location: ' . app_path('portal.php'));
    exit;
}

$portalRepresentative = $portalClient;
$portalRepresentativeId = (int) ($portalRepresentative['id'] ?? 0);
$effectiveClient = $portalClient;
$representedCompanies = [];
if ($portalRepresentativeId > 0) {
    try {
        $companyStmt = $pdo->prepare('
            SELECT c.id, c.name, c.email, c.phone, c.client_type, c.lifecycle_stage
            FROM client_representatives cr
            INNER JOIN clients c ON c.id = cr.company_client_id
            WHERE cr.representative_client_id = :representative_client_id
              AND c.lifecycle_stage = :stage
              AND c.client_type = :client_type
            ORDER BY c.name ASC
        ');
        $companyStmt->execute([
            ':representative_client_id' => $portalRepresentativeId,
            ':stage' => 'cliente',
            ':client_type' => 'empresa',
        ]);
        $representedCompanies = $companyStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable $e) {
        $representedCompanies = [];
    }
}
if (!empty($representedCompanies)) {
    $companyMap = [];
    foreach ($representedCompanies as $company) {
        $companyId = (int) ($company['id'] ?? 0);
        if ($companyId > 0) {
            $companyMap[$companyId] = $company;
        }
    }
    $requestedCompanyId = (int) ($_GET['company_id'] ?? $_POST['company_id'] ?? 0);
    if ($requestedCompanyId <= 0 || !isset($companyMap[$requestedCompanyId])) {
        $requestedCompanyId = (int) ($representedCompanies[0]['id'] ?? 0);
    }
    $effectiveClient = $companyMap[$requestedCompanyId] ?? $representedCompanies[0];
}

$clientId = (int) ($effectiveClient['id'] ?? 0);
$code = strtoupper(trim((string) ($_GET['code'] ?? $_POST['code'] ?? '')));
$message = '';
$error = '';
$estimate = null;
$order = null;

if ($code !== '') {
    try {
        $stmt = $pdo->prepare('SELECT o.id, o.public_code, o.status, o.client_id, v.plate, v.brand, v.model, e.* FROM mod_tr_work_orders o INNER JOIN mod_tr_vehicles v ON v.id=o.vehicle_id INNER JOIN mod_tr_estimates e ON e.work_order_id=o.id WHERE UPPER(o.public_code)=UPPER(?) LIMIT 1');
        $stmt->execute([$code]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
        if ($row && (int) ($row['client_id'] ?? 0) === $clientId) {
            $estimate = $row;
            $order = $row;
        } else {
            $error = 'No se encontró el presupuesto para tu cuenta.';
        }
    } catch (Throwable $e) {
        $error = 'No se pudo cargar el presupuesto.';
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $estimate) {
    app_require_same_origin_for_public_write('html');
    $decision = strtolower(trim((string) ($_POST['decision'] ?? '')));
    $note = trim((string) ($_POST['approval_note'] ?? ''));
    if (!in_array($decision, ['approved', 'rejected'], true)) {
        $error = 'Decisión inválida.';
    } else {
        try {
            $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
            $workOrderId = (int) ($estimate['work_order_id'] ?? 0);
            $updated = false;
            try {
                $up = $pdo->prepare('UPDATE mod_tr_estimates SET status=?, approved_at=CURRENT_TIMESTAMP, approved_by_client_id=?, approval_note=?, approval_ip=?, updated_at=CURRENT_TIMESTAMP WHERE work_order_id=?');
                $up->execute([$decision, $clientId, $note !== '' ? $note : null, $ip !== '' ? $ip : null, $workOrderId]);
                $updated = true;
            } catch (Throwable $schemaError) {
                // Compatibilidad para instalaciones antiguas sin columnas de trazabilidad.
                $upLegacy = $pdo->prepare('UPDATE mod_tr_estimates SET status=?, updated_at=CURRENT_TIMESTAMP WHERE work_order_id=?');
                $upLegacy->execute([$decision, $workOrderId]);
                $updated = true;
            }
            if (!$updated) {
                throw new RuntimeException('No se pudo actualizar el presupuesto.');
            }

            tr_commercial_budget_sync_status($pdo, $workOrderId, $decision, 0, 0);

            $title = $decision === 'approved' ? 'Presupuesto aprobado por cliente' : 'Presupuesto rechazado por cliente';
            $desc = $note !== '' ? $note : null;
            $ev = $pdo->prepare("INSERT INTO mod_tr_work_order_events (work_order_id, event_type, title, description, is_public, created_by_user_id) VALUES (?, 'estimate', ?, ?, 1, NULL)");
            $ev->execute([$workOrderId, $title, $desc]);

            $estimate['status'] = $decision;
            $message = $decision === 'approved' ? 'Has aprobado el presupuesto correctamente.' : 'Has rechazado el presupuesto.';
        } catch (Throwable $e) {
            $error = 'No se pudo guardar tu decisión.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Presupuesto Taller</title>
    <link rel="stylesheet" href="<?php echo s(app_path('assets/css/compiled.css')); ?>">
</head>
<body class="min-h-screen bg-neutral/30 text-primary p-4 md:p-8">
<div class="max-w-3xl mx-auto space-y-6">
    <section class="bg-surface rounded-lg border border-secondary/10 p-6">
        <h1 class="text-2xl font-display font-bold tracking-tight text-primary uppercase mb-4">Presupuesto de Reparación</h1>
        <form method="get" class="flex gap-2">
            <input type="text" name="code" value="<?php echo s($code); ?>" placeholder="Código de seguimiento" required class="flex-1 bg-neutral px-4 py-3 rounded-md text-sm border border-secondary/20">
            <?php if (!empty($representedCompanies)): ?>
                <input type="hidden" name="company_id" value="<?php echo (int) $clientId; ?>">
            <?php endif; ?>
            <button type="submit" class="px-4 py-3 rounded-md bg-tertiary text-white font-display font-bold text-sm uppercase tracking-tight">Cargar</button>
        </form>
    </section>

    <?php if ($message !== ''): ?><div class="bg-emerald-500/10 border border-emerald-500/30 rounded-md px-4 py-3"><p class="label-mono text-[10px] text-emerald-700"><?php echo s($message); ?></p></div><?php endif; ?>
    <?php if ($error !== ''): ?><div class="bg-red-500/10 border border-red-500/30 rounded-md px-4 py-3"><p class="label-mono text-[10px] text-red-700"><?php echo s($error); ?></p></div><?php endif; ?>

    <?php if ($estimate): ?>
    <section class="bg-surface rounded-lg border border-secondary/10 p-6 space-y-4">
        <div class="flex items-center justify-between"><h2 class="text-xl font-display font-bold text-primary"><?php echo s((string)($order['plate'] ?? '')); ?> · <?php echo s(trim((string)($order['brand'] ?? '') . ' ' . (string)($order['model'] ?? ''))); ?></h2><span class="label-mono text-[10px] px-2 py-1 rounded border border-secondary/20 bg-neutral"><?php echo s(strtoupper((string)($estimate['status'] ?? 'draft'))); ?></span></div>
        <div class="grid grid-cols-2 md:grid-cols-4 gap-3">
            <article class="rounded-md border border-secondary/10 bg-neutral/20 p-3"><p class="label-mono text-[9px] text-secondary">Piezas</p><p class="text-lg font-bold text-primary"><?php echo number_format((float)($estimate['total_parts'] ?? 0),2); ?> EUR</p></article>
            <article class="rounded-md border border-secondary/10 bg-neutral/20 p-3"><p class="label-mono text-[9px] text-secondary">Mano obra</p><p class="text-lg font-bold text-primary"><?php echo number_format((float)($estimate['total_labor'] ?? 0),2); ?> EUR</p></article>
            <article class="rounded-md border border-secondary/10 bg-neutral/20 p-3"><p class="label-mono text-[9px] text-secondary">IVA</p><p class="text-lg font-bold text-primary"><?php echo number_format((float)($estimate['total_tax'] ?? 0),2); ?> EUR</p></article>
            <article class="rounded-md border border-tertiary/30 bg-tertiary/10 p-3"><p class="label-mono text-[9px] text-secondary">Total</p><p class="text-lg font-bold text-primary"><?php echo number_format((float)($estimate['total_amount'] ?? 0),2); ?> EUR</p></article>
        </div>

        <?php if (in_array((string)($estimate['status'] ?? ''), ['approved', 'rejected'], true)): ?>
            <p class="label-mono text-[10px] text-secondary">Este presupuesto ya fue <?php echo s((string)($estimate['status'] ?? '')); ?>.</p>
        <?php else: ?>
            <form method="post" class="space-y-3">
                <input type="hidden" name="code" value="<?php echo s($code); ?>">
                <?php if (!empty($representedCompanies)): ?>
                    <input type="hidden" name="company_id" value="<?php echo (int) $clientId; ?>">
                <?php endif; ?>
                <textarea name="approval_note" rows="3" placeholder="Comentario opcional para el taller" class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20"></textarea>
                <div class="flex flex-wrap gap-2">
                    <button type="submit" name="decision" value="approved" class="px-4 py-2 rounded-md bg-emerald-600 text-white font-display font-bold text-sm uppercase tracking-tight">Aprobar presupuesto</button>
                    <button type="submit" name="decision" value="rejected" class="px-4 py-2 rounded-md bg-red-600 text-white font-display font-bold text-sm uppercase tracking-tight">Rechazar presupuesto</button>
                </div>
            </form>
        <?php endif; ?>
    </section>
    <?php endif; ?>

    <div><a href="<?php echo s(app_path('portal.php')); ?>" class="inline-flex px-4 py-2 rounded-md border border-secondary/20 text-primary">Volver al portal</a></div>
</div>
</body>
</html>
