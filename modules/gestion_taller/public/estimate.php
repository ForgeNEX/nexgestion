<?php
require_once __DIR__ . '/../../../config.php';
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../../../helpers.php';
require_once __DIR__ . '/../../../portal_auth.php';
require_once __DIR__ . '/../lib/settings.php';
require_once __DIR__ . '/../lib/commercial_budget.php';
require_once __DIR__ . '/../lib/cierre.php';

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
gtcie_ensure_schema($pdo);
$code = strtoupper(trim((string) ($_GET['code'] ?? $_POST['code'] ?? '')));
$message = '';
$error = '';
$estimate = null;
$order = null;

if ($code !== '') {
    try {
        $stmt = $pdo->prepare('SELECT o.id, o.public_code, o.status, o.client_id, v.plate, v.brand, v.model, e.* FROM mod_gt_work_orders o INNER JOIN mod_gt_vehicles v ON v.id=o.vehicle_id INNER JOIN mod_gt_estimates e ON e.work_order_id=o.id WHERE UPPER(o.public_code)=UPPER(?) LIMIT 1');
        $stmt->execute([$code]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
        if ($row && (int) ($row['client_id'] ?? 0) === $clientId) {
            $estimate = $row;
            $order = $row;
            if ((string) ($row['status'] ?? '') === 'sent' && empty($row['viewed_at']) && $_SERVER['REQUEST_METHOD'] === 'GET') {
                $pdo->prepare('UPDATE mod_gt_estimates SET viewed_at = CURRENT_TIMESTAMP WHERE work_order_id = ? AND viewed_at IS NULL')->execute([(int) $row['work_order_id']]);
                $pdo->prepare("INSERT INTO mod_gt_work_order_events (work_order_id, event_type, title, description, is_public, created_by_user_id) VALUES (?, 'estimate', 'Presupuesto visto por el cliente', NULL, 0, NULL)")->execute([(int) $row['work_order_id']]);
                $estimate['viewed_at'] = date('Y-m-d H:i:s');
            }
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
    $firma = trim((string) ($_POST['firma'] ?? ''));
    $estadoVisible = gtdoc_estado_presupuesto($estimate);
    if (!in_array($decision, ['approved', 'partial', 'rejected', 'clarification'], true)) {
        $error = 'Decisión inválida.';
    } elseif (in_array((string) ($estimate['status'] ?? ''), ['approved', 'rejected', 'partial'], true)) {
        $error = 'Este presupuesto ya tiene una respuesta registrada.';
    } elseif ($estadoVisible === 'expired' && $decision !== 'clarification') {
        $error = 'El presupuesto ha caducado: pide al taller que lo actualice.';
    } elseif (in_array($decision, ['partial', 'clarification'], true) && $note === '') {
        $error = $decision === 'partial' ? 'Indica qué trabajos apruebas.' : 'Escribe tu duda para el taller.';
    } elseif ($firma !== '' && (!str_starts_with($firma, 'data:image/png;base64,') || strlen($firma) > 400000)) {
        $error = 'La firma no es válida.';
    } else {
        try {
            $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
            $workOrderId = (int) ($estimate['work_order_id'] ?? 0);
            $pdo->beginTransaction();
            if ($decision === 'clarification') {
                $pdo->prepare("UPDATE mod_gt_estimates SET status = 'clarification', client_request = ?, updated_at = CURRENT_TIMESTAMP WHERE work_order_id = ?")->execute([mb_substr($note, 0, 4000), $workOrderId]);
            } else {
                $pdo->prepare('UPDATE mod_gt_estimates SET status = ?, approved_at = CURRENT_TIMESTAMP, approved_by_client_id = ?, approval_note = ?, approval_ip = ?, client_signature = ?, updated_at = CURRENT_TIMESTAMP WHERE work_order_id = ?')
                    ->execute([$decision, $clientId, $note !== '' ? mb_substr($note, 0, 4000) : null, $ip !== '' ? $ip : null, $firma !== '' ? $firma : null, $workOrderId]);
            }
            // Aprobación parcial: queda también como autorización del flujo (con su alcance).
            if ($decision === 'partial') {
                try {
                    $pdo->prepare("INSERT INTO mod_gt_ot_autorizaciones (work_order_id, resultado, canal, importe, alcance, fecha, user_id, documento_id, notas, created_at) VALUES (?, 'parcial', 'portal', NULL, ?, ?, NULL, NULL, 'Respuesta del cliente en el portal', ?)")
                        ->execute([$workOrderId, mb_substr($note, 0, 4000), date('Y-m-d H:i:s'), date('Y-m-d H:i:s')]);
                } catch (Throwable $e) {
                    // Taller sin «Orden de trabajo y flujo operativo»: basta con el presupuesto.
                }
            }
            $titulos = ['approved' => 'Presupuesto aprobado por cliente', 'partial' => 'Presupuesto aprobado en parte por cliente', 'rejected' => 'Presupuesto rechazado por cliente', 'clarification' => 'El cliente pide aclaración del presupuesto'];
            $pdo->prepare("INSERT INTO mod_gt_work_order_events (work_order_id, event_type, title, description, is_public, created_by_user_id) VALUES (?, 'estimate', ?, ?, 1, NULL)")
                ->execute([$workOrderId, $titulos[$decision], $note !== '' ? $note : null]);
            $pdo->commit();
            gt_commercial_budget_sync_status($pdo, $workOrderId, in_array($decision, ['approved', 'rejected'], true) ? $decision : 'sent', 0, 0);
            $estimate['status'] = $decision;
            $message = ['approved' => 'Has aprobado el presupuesto. ¡Gracias!', 'partial' => 'Hemos recibido tu aprobación parcial. El taller te confirmará el alcance.', 'rejected' => 'Has rechazado el presupuesto.', 'clarification' => 'Tu consulta se ha enviado al taller.'][$decision];
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('estimate.php gestion_taller: ' . $e->getMessage());
            $error = 'No se pudo guardar tu decisión.';
        }
    }
}
$gtLineas = $estimate ? gtdoc_lineas($pdo, (int) $estimate['work_order_id']) : [];
$gtDocAj = gtdoc_ajustes($pdo);
$gtEstado = $estimate ? gtdoc_estado_presupuesto($estimate) : 'draft';
$gtEmpresa = gtdoc_empresa($pdo);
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
        <div class="flex items-center justify-between"><h2 class="text-xl font-display font-bold text-primary"><?php echo s((string)($order['plate'] ?? '')); ?> · <?php echo s(trim((string)($order['brand'] ?? '') . ' ' . (string)($order['model'] ?? ''))); ?></h2><span class="label-mono text-[10px] px-2 py-1 rounded border border-secondary/20 bg-neutral"><?php echo s(gtdoc_estados_presupuesto()[$gtEstado][0] ?? $gtEstado); ?></span></div>
        <div class="grid grid-cols-2 md:grid-cols-4 gap-3">
            <article class="rounded-md border border-secondary/10 bg-neutral/20 p-3"><p class="label-mono text-[9px] text-secondary">Piezas</p><p class="text-lg font-bold text-primary"><?php echo number_format((float)($estimate['total_parts'] ?? 0),2); ?> EUR</p></article>
            <article class="rounded-md border border-secondary/10 bg-neutral/20 p-3"><p class="label-mono text-[9px] text-secondary">Mano obra</p><p class="text-lg font-bold text-primary"><?php echo number_format((float)($estimate['total_labor'] ?? 0),2); ?> EUR</p></article>
            <article class="rounded-md border border-secondary/10 bg-neutral/20 p-3"><p class="label-mono text-[9px] text-secondary">IVA</p><p class="text-lg font-bold text-primary"><?php echo number_format((float)($estimate['total_tax'] ?? 0),2); ?> EUR</p></article>
            <article class="rounded-md border border-tertiary/30 bg-tertiary/10 p-3"><p class="label-mono text-[9px] text-secondary">Total</p><p class="text-lg font-bold text-primary"><?php echo number_format((float)($estimate['total_amount'] ?? 0),2); ?> EUR</p></article>
        </div>

        <?php if ($gtLineas !== []): ?>
            <div class="overflow-x-auto"><table class="w-full text-sm">
                <thead><tr class="label-mono text-[9px] text-secondary text-left border-b border-secondary/10"><th class="py-1 pr-2">Concepto</th><th class="py-1 pr-2 text-right">Cant.</th><th class="py-1 pr-2 text-right">Precio</th><th class="py-1 pr-2 text-right">Dto.</th><th class="py-1 text-right">Importe</th></tr></thead>
                <tbody class="divide-y divide-secondary/10">
                    <?php foreach ($gtLineas as $l): ?>
                        <tr><td class="py-1.5 pr-2"><span class="label-mono text-[9px] text-secondary"><?php echo s($l['tipo']); ?></span> <?php echo s($l['concepto']); ?></td><td class="py-1.5 pr-2 text-right"><?php echo s(rtrim(rtrim(number_format($l['cantidad'], 2, ',', '.'), '0'), ',') . ' ' . $l['unidad']); ?></td><td class="py-1.5 pr-2 text-right"><?php echo number_format($l['precio'], 2, ',', '.'); ?></td><td class="py-1.5 pr-2 text-right"><?php echo $l['dto'] > 0 ? s(rtrim(rtrim(number_format($l['dto'], 2, ',', ''), '0'), ',')) . ' %' : ''; ?></td><td class="py-1.5 text-right"><?php echo number_format($l['importe'], 2, ',', '.'); ?> €</td></tr>
                    <?php endforeach; ?>
                </tbody>
            </table></div>
        <?php endif; ?>
        <?php if (!empty($estimate['valid_until'])): ?><p class="text-xs <?php echo $gtEstado === 'expired' ? 'text-red-700 font-bold' : 'text-secondary'; ?>">Válido hasta el <?php echo s(date('d/m/Y', strtotime((string) $estimate['valid_until']))); ?><?php echo $gtEstado === 'expired' ? ' · caducado: pide al taller que lo actualice' : ''; ?>.</p><?php endif; ?>
        <details class="rounded-md border border-secondary/10 bg-neutral/20 px-3 py-2"><summary class="cursor-pointer text-xs text-primary">Condiciones del presupuesto</summary><p class="mt-2 text-xs text-secondary whitespace-pre-line"><?php echo s((string) (($estimate['legal_text'] ?? '') !== '' ? $estimate['legal_text'] : $gtDocAj['texto_legal'])); ?></p></details>

        <?php if (in_array((string)($estimate['status'] ?? ''), ['approved', 'rejected', 'partial'], true)): ?>
            <p class="label-mono text-[10px] text-secondary">Este presupuesto ya está <?php echo s(mb_strtolower(gtdoc_estados_presupuesto()[(string) $estimate['status']][0] ?? (string) $estimate['status'], 'UTF-8')); ?>.</p>
        <?php else: ?>
            <?php if ((string) ($estimate['status'] ?? '') === 'clarification'): ?><p class="text-xs text-amber-700">Has pedido una aclaración: el taller te responderá. Puedes decidir igualmente cuando quieras.</p><?php endif; ?>
            <form method="post" class="space-y-3" data-gt-decision="1">
                <input type="hidden" name="code" value="<?php echo s($code); ?>">
                <?php if (!empty($representedCompanies)): ?>
                    <input type="hidden" name="company_id" value="<?php echo (int) $clientId; ?>">
                <?php endif; ?>
                <textarea name="approval_note" rows="3" placeholder="Comentario para el taller (obligatorio si apruebas solo una parte o tienes una duda)" class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20"></textarea>
                <?php if ($gtEstado !== 'expired'): ?>
                    <div class="space-y-1">
                        <p class="label-mono text-[9px] text-secondary">Firma (opcional) · dibuja con el dedo o el ratón</p>
                        <canvas data-gt-firma width="600" height="160" class="w-full h-32 rounded-md border border-secondary/20 bg-white touch-none"></canvas>
                        <input type="hidden" name="firma" value="">
                        <button type="button" data-gt-firma-borrar class="label-mono text-[10px] text-secondary underline">Borrar firma</button>
                    </div>
                <?php endif; ?>
                <div class="flex flex-wrap gap-2">
                    <?php if ($gtEstado !== 'expired'): ?>
                        <button type="submit" name="decision" value="approved" class="px-4 py-2 rounded-md bg-emerald-600 text-white font-display font-bold text-sm uppercase tracking-tight">Aprobar presupuesto</button>
                        <button type="submit" name="decision" value="partial" class="px-4 py-2 rounded-md border border-emerald-600 text-emerald-700 font-display font-bold text-sm uppercase tracking-tight">Aprobar solo una parte</button>
                    <?php endif; ?>
                    <button type="submit" name="decision" value="clarification" class="px-4 py-2 rounded-md border border-secondary/30 text-primary font-display font-bold text-sm uppercase tracking-tight">Tengo una duda</button>
                    <?php if ($gtEstado !== 'expired'): ?><button type="submit" name="decision" value="rejected" class="px-4 py-2 rounded-md bg-red-600 text-white font-display font-bold text-sm uppercase tracking-tight">Rechazar presupuesto</button><?php endif; ?>
                </div>
            </form>
            <script>
            (() => {
                const c = document.querySelector('[data-gt-firma]');
                if (!c) return;
                const ctx = c.getContext('2d');
                const campo = c.parentElement.querySelector('input[name="firma"]');
                let dibujando = false;
                const pos = (e) => { const r = c.getBoundingClientRect(); const p = e.touches ? e.touches[0] : e; return [(p.clientX - r.left) * c.width / r.width, (p.clientY - r.top) * c.height / r.height]; };
                const ini = (e) => { dibujando = true; ctx.beginPath(); ctx.moveTo(...pos(e)); e.preventDefault(); };
                const mov = (e) => { if (!dibujando) return; ctx.lineWidth = 2.5; ctx.lineCap = 'round'; ctx.strokeStyle = '#111'; ctx.lineTo(...pos(e)); ctx.stroke(); e.preventDefault(); };
                const fin = () => { if (!dibujando) return; dibujando = false; campo.value = c.toDataURL('image/png'); };
                c.addEventListener('mousedown', ini); c.addEventListener('mousemove', mov); window.addEventListener('mouseup', fin);
                c.addEventListener('touchstart', ini, { passive: false }); c.addEventListener('touchmove', mov, { passive: false }); c.addEventListener('touchend', fin);
                c.parentElement.querySelector('[data-gt-firma-borrar]')?.addEventListener('click', () => { ctx.clearRect(0, 0, c.width, c.height); campo.value = ''; });
            })();
            </script>
        <?php endif; ?>
        <p class="text-[11px] text-secondary"><?php echo s($gtEmpresa['nombre']); ?><?php echo $gtEmpresa['telefono'] !== '' ? ' · ' . s($gtEmpresa['telefono']) : ''; ?><?php echo $gtEmpresa['email'] !== '' ? ' · ' . s($gtEmpresa['email']) : ''; ?></p>
    </section>
    <?php endif; ?>

    <div><a href="<?php echo s(app_path('portal.php')); ?>" class="inline-flex px-4 py-2 rounded-md border border-secondary/20 text-primary">Volver al portal</a></div>
</div>
</body>
</html>
