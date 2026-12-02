<?php
/** @var PDO $pdo */
require_once __DIR__ . '/_guard.php';
$guard = proveedores_action_bootstrap(__FILE__, ['proveedores_pedidos.ver'], ['GET']);
if (!$guard['ok']) {
    if (function_exists('proveedores_action_emit_json')) {
        proveedores_action_emit_json((int)($guard['http_status'] ?? 403), $guard);
    }
    return $guard;
}
// GET — Genera un HTML imprimible del pedido (guarda como PDF desde el navegador)

$pedidoId = (int)($_GET['pedido_id'] ?? 0);
if ($pedidoId <= 0) {
    echo '<p style="font-family:sans-serif;color:red;padding:20px;">Pedido no encontrado.</p>';
    return;
}

$pedido = null;
$lineas = [];
$histEstados = [];

try {
    $st = $pdo->prepare('SELECT pe.*, pr.nombre AS prov_nombre, pr.email AS prov_email, pr.telefono AS prov_telefono, pr.direccion AS prov_direccion, pr.ciudad AS prov_ciudad FROM prov_pedidos pe JOIN prov_proveedores pr ON pr.id = pe.proveedor_id WHERE pe.id = ?');
    $st->execute([$pedidoId]);
    $pedido = $st->fetch(PDO::FETCH_ASSOC);
} catch (Throwable $e) {}

if (!$pedido) {
    echo '<p style="font-family:sans-serif;color:red;padding:20px;">Pedido no encontrado.</p>';
    return;
}

try {
    $st = $pdo->prepare('SELECT pl.*, COALESCE(p.nombre, pl.descripcion_libre, \'\') AS prod_nombre FROM prov_pedido_lineas pl LEFT JOIN prov_productos p ON p.id = pl.producto_id WHERE pl.pedido_id = ?');
    $st->execute([$pedidoId]);
    $lineas = $st->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {}

try {
    $st = $pdo->prepare('SELECT * FROM prov_pedido_historial_estados WHERE pedido_id = ? ORDER BY created_at ASC LIMIT 20');
    $st->execute([$pedidoId]);
    $histEstados = $st->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {}

$estadoLabels = ['borrador'=>'Borrador','enviado'=>'Enviado','confirmado'=>'Confirmado','recibido'=>'Recibido','parcial'=>'Recibido parcialmente','cancelado'=>'Cancelado'];
$estadoColores = ['borrador'=>'#6b7280','enviado'=>'#2563eb','confirmado'=>'#059669','recibido'=>'#059669','parcial'=>'#d97706','cancelado'=>'#dc2626'];

function pdfEsc(string $v): string {
    return htmlspecialchars($v, ENT_QUOTES, 'UTF-8');
}

header('Content-Type: text/html; charset=UTF-8');
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Pedido <?php echo pdfEsc((string)$pedido['numero_pedido']); ?></title>
<style>
    * { box-sizing: border-box; margin: 0; padding: 0; }
    body { font-family: 'Segoe UI', Arial, sans-serif; font-size: 12px; color: #1f2937; background: #fff; padding: 32px; }
    .header { display: flex; justify-content: space-between; align-items: flex-start; border-bottom: 2px solid #e5e7eb; padding-bottom: 20px; margin-bottom: 24px; }
    .header-title { font-size: 22px; font-weight: 700; color: #111827; letter-spacing: -0.5px; }
    .header-num { font-family: monospace; font-size: 14px; color: #6b7280; margin-top: 4px; }
    .badge { display: inline-block; padding: 3px 10px; border-radius: 20px; font-size: 11px; font-weight: 600; color: #fff; }
    .section-title { font-size: 10px; text-transform: uppercase; letter-spacing: 1px; color: #9ca3af; font-weight: 600; margin-bottom: 8px; }
    .info-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 24px; margin-bottom: 24px; }
    .info-block p { font-size: 11px; color: #374151; line-height: 1.6; }
    .info-block strong { font-size: 13px; color: #111827; }
    table { width: 100%; border-collapse: collapse; margin-bottom: 20px; }
    thead tr { background: #f9fafb; }
    th { text-align: left; padding: 8px 10px; font-size: 10px; text-transform: uppercase; letter-spacing: 0.5px; color: #6b7280; font-weight: 600; border-bottom: 1px solid #e5e7eb; }
    th.right, td.right { text-align: right; }
    th.center, td.center { text-align: center; }
    td { padding: 8px 10px; font-size: 12px; color: #374151; border-bottom: 1px solid #f3f4f6; }
    tfoot td { border-top: 2px solid #e5e7eb; font-weight: 700; font-size: 13px; }
    .timeline { margin-top: 20px; }
    .tl-item { display: flex; gap: 12px; margin-bottom: 10px; font-size: 11px; color: #4b5563; }
    .tl-dot { width: 8px; height: 8px; border-radius: 50%; background: #6366f1; flex-shrink: 0; margin-top: 3px; }
    .notes-box { background: #f9fafb; border: 1px solid #e5e7eb; border-radius: 6px; padding: 12px; font-size: 12px; color: #374151; margin-bottom: 20px; }
    .footer { border-top: 1px solid #e5e7eb; padding-top: 12px; text-align: center; font-size: 10px; color: #9ca3af; margin-top: 32px; }
    @media print {
        body { padding: 16px; }
        .no-print { display: none !important; }
        .page-break { page-break-before: always; }
    }
</style>
</head>
<body>

<div class="no-print" style="text-align:right;margin-bottom:16px;">
    <button onclick="window.print()" style="background:#6366f1;color:#fff;border:none;padding:8px 20px;border-radius:6px;font-size:12px;cursor:pointer;font-weight:600;">🖨 Imprimir / Guardar PDF</button>
    <button onclick="window.close()" style="background:#e5e7eb;color:#374151;border:none;padding:8px 16px;border-radius:6px;font-size:12px;cursor:pointer;margin-left:8px;">Cerrar</button>
</div>

<div class="header">
    <div>
        <div class="header-title">Pedido a Proveedor</div>
        <div class="header-num"><?php echo pdfEsc((string)$pedido['numero_pedido']); ?></div>
    </div>
    <div style="text-align:right;">
        <span class="badge" style="background:<?php echo $estadoColores[$pedido['estado']] ?? '#6b7280'; ?>">
            <?php echo pdfEsc($estadoLabels[$pedido['estado']] ?? $pedido['estado']); ?>
        </span>
        <div style="font-size:11px;color:#6b7280;margin-top:6px;">Fecha: <?php echo pdfEsc((string)$pedido['fecha_pedido']); ?></div>
        <?php if ($pedido['fecha_entrega_prevista']): ?>
        <div style="font-size:11px;color:#6b7280;">Entrega prevista: <?php echo pdfEsc((string)$pedido['fecha_entrega_prevista']); ?></div>
        <?php endif; ?>
    </div>
</div>

<div class="info-grid">
    <div class="info-block">
        <div class="section-title">Proveedor</div>
        <p><strong><?php echo pdfEsc((string)$pedido['prov_nombre']); ?></strong></p>
        <?php if ($pedido['prov_email']): ?><p><?php echo pdfEsc((string)$pedido['prov_email']); ?></p><?php endif; ?>
        <?php if ($pedido['prov_telefono']): ?><p><?php echo pdfEsc((string)$pedido['prov_telefono']); ?></p><?php endif; ?>
        <?php if ($pedido['prov_direccion'] || $pedido['prov_ciudad']): ?>
        <p><?php echo pdfEsc(trim(($pedido['prov_direccion'] ?? '') . ' ' . ($pedido['prov_ciudad'] ?? ''))); ?></p>
        <?php endif; ?>
    </div>
    <div class="info-block">
        <div class="section-title">Detalles del pedido</div>
        <p>Moneda: <strong><?php echo pdfEsc((string)$pedido['moneda']); ?></strong></p>
        <p>Creado: <?php echo pdfEsc((string)$pedido['created_at']); ?></p>
        <?php if ($pedido['notas']): ?><p style="margin-top:6px;color:#6b7280;"><?php echo pdfEsc((string)$pedido['notas']); ?></p><?php endif; ?>
    </div>
</div>

<!-- Líneas de pedido -->
<div class="section-title">Líneas del pedido</div>
<table>
    <thead>
        <tr>
            <th>Producto / Descripción</th>
            <th class="right">Cant.</th>
            <th class="right">P. Unitario</th>
            <th class="right">Dto%</th>
            <th class="right">Subtotal</th>
            <th class="right">Recibido</th>
        </tr>
    </thead>
    <tbody>
        <?php foreach ($lineas as $l): ?>
        <tr>
            <td><?php echo pdfEsc((string)$l['prod_nombre'] !== '' ? (string)$l['prod_nombre'] : '—'); ?></td>
            <td class="right"><?php echo number_format((float)$l['cantidad'], 2, ',', '.'); ?></td>
            <td class="right"><?php echo number_format((float)$l['precio_unitario'], 2, ',', '.'); ?></td>
            <td class="right"><?php echo number_format((float)$l['descuento_porcentaje'], 1, ',', '.'); ?>%</td>
            <td class="right" style="font-weight:600;"><?php echo number_format((float)$l['subtotal'], 2, ',', '.'); ?></td>
            <td class="right"><?php echo number_format((float)$l['cantidad_recibida'], 2, ',', '.'); ?></td>
        </tr>
        <?php endforeach; ?>
    </tbody>
    <tfoot>
        <tr>
            <td colspan="4" class="right">TOTAL</td>
            <td class="right"><?php echo number_format((float)$pedido['total'], 2, ',', '.'); ?> <?php echo pdfEsc((string)$pedido['moneda']); ?></td>
            <td></td>
        </tr>
    </tfoot>
</table>

<?php if (!empty($histEstados)): ?>
<div class="section-title" style="margin-top:20px;">Historial de estados</div>
<div class="timeline">
    <?php
    $pedLabels2 = ['borrador'=>'Borrador','enviado'=>'Enviado','confirmado'=>'Confirmado','recibido'=>'Recibido','parcial'=>'Parcial','cancelado'=>'Cancelado'];
    foreach ($histEstados as $hs):
    ?>
    <div class="tl-item">
        <div class="tl-dot"></div>
        <div>
            <span style="font-weight:600;"><?php echo pdfEsc($pedLabels2[$hs['estado_anterior'] ?? ''] ?? ($hs['estado_anterior'] ?? '—')); ?></span>
            → <span style="font-weight:700;"><?php echo pdfEsc($pedLabels2[$hs['estado_nuevo']] ?? $hs['estado_nuevo']); ?></span>
            <span style="color:#9ca3af;margin-left:8px;"><?php echo pdfEsc((string)$hs['created_at']); ?></span>
            <?php if ($hs['notas']): ?>
            <br><span style="color:#6b7280;font-style:italic;"><?php echo pdfEsc((string)$hs['notas']); ?></span>
            <?php endif; ?>
        </div>
    </div>
    <?php endforeach; ?>
</div>
<?php endif; ?>

<div class="footer">
    Documento generado el <?php echo date('d/m/Y H:i'); ?> · NEXGESTION CRM
</div>

<script>
// Auto-print cuando se abre en nueva ventana
if (window.opener) {
    window.addEventListener('load', function() {
        // Pequeño delay para que cargue el CSS
        setTimeout(function() { window.print(); }, 400);
    });
}
</script>
</body>
</html>
<?php return; ?>
