<?php

require_once dirname(__DIR__, 3) . '/db.php';
require_once dirname(__DIR__, 3) . '/helpers.php';
require_once dirname(__DIR__, 3) . '/portal_auth.php';
require_once dirname(__DIR__) . '/lib/orders.php';

if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) !== 'GET') {
    http_response_code(405);
    echo 'Metodo HTTP no permitido.';
    exit;
}

$portalClient = portal_auth_get_active_client($pdo);
$portalCurrentClient = portal_auth_get_current_client($pdo);
$orders = [];
if ($portalClient) {
    try {
        $orders = store_builder_fetch_orders_by_client($pdo, (int) ($portalClient['id'] ?? 0), 50);
    } catch (Throwable $e) {
        $orders = [];
    }
}
if ($orders === [] && $portalCurrentClient) {
    try {
        $fallbackOrders = store_builder_fetch_orders_by_client($pdo, (int) ($portalCurrentClient['id'] ?? 0), 50);
        if ($fallbackOrders !== []) {
            $orders = $fallbackOrders;
            $portalClient = $portalCurrentClient;
        }
    } catch (Throwable $e) {
        // Ignorar fallback
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>Mis pedidos · Store Builder</title>
    <style>
        *{box-sizing:border-box}body{margin:0;font-family:system-ui,-apple-system,sans-serif;background:#f8fafc;color:#0f172a}
        .wrap{max-width:1100px;margin:0 auto;padding:24px 16px 48px}.card{background:#fff;border:1px solid #e2e8f0;border-radius:20px;padding:20px}
        .hero{display:flex;justify-content:space-between;align-items:flex-start;gap:16px;flex-wrap:wrap;margin-bottom:18px}
        .btn{display:inline-flex;align-items:center;justify-content:center;height:40px;padding:0 14px;border-radius:12px;border:1px solid #cbd5e1;background:#fff;color:#334155;text-decoration:none;font-weight:600}
        .btn-primary{background:#0f172a;color:#fff;border-color:#0f172a}.grid{display:grid;gap:12px}.kpis{grid-template-columns:repeat(auto-fit,minmax(180px,1fr));margin-bottom:18px}
        .kpi{border:1px solid #e2e8f0;border-radius:16px;padding:14px;background:#fff}.muted{color:#64748b}.label{font-size:11px;letter-spacing:.08em;text-transform:uppercase;color:#64748b}
        .order{border:1px solid #e2e8f0;border-radius:18px;background:#fff;padding:16px}.row{display:flex;justify-content:space-between;gap:12px;flex-wrap:wrap}.items{margin-top:12px;border-top:1px solid #e2e8f0;padding-top:12px;display:grid;gap:10px}
        .item{display:flex;justify-content:space-between;gap:12px;font-size:14px}.badge{display:inline-flex;height:28px;padding:0 12px;border-radius:999px;align-items:center;border:1px solid #cbd5e1;font-size:12px;font-weight:700}
        .paid{background:#ecfdf5;border-color:#a7f3d0;color:#047857}.failed{background:#fef2f2;border-color:#fecaca;color:#b91c1c}.pending{background:#f1f5f9;border-color:#cbd5e1;color:#475569}
        .meta-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:10px;margin-top:14px}.meta-card{border:1px solid #e2e8f0;border-radius:14px;background:#f8fafc;padding:12px}
        .address-card{margin-top:12px;border:1px solid #e2e8f0;border-radius:14px;background:#f8fafc;padding:12px}.address-copy{white-space:pre-line;line-height:1.6}
    </style>
</head>
<body>
    <div class="wrap">
        <div class="hero">
            <div>
                <p class="label">Store Builder</p>
                <h1 style="margin:6px 0 8px;font-size:34px">Mis pedidos</h1>
                <p class="muted" style="margin:0">Seguimiento de compras sincronizado con tu ficha de cliente del CRM.</p>
            </div>
            <div style="display:flex;gap:10px;flex-wrap:wrap">
                <a class="btn" href="<?php echo s(app_public_url('tienda')); ?>">Volver a tienda</a>
                <a class="btn btn-primary" href="<?php echo s(app_path('portal.php')); ?>">Portal cliente</a>
            </div>
        </div>

        <?php if (!$portalClient): ?>
            <section class="card">
                <h2 style="margin-top:0">Acceso requerido</h2>
                <p class="muted">Para ver tus pedidos debes iniciar sesión en el portal de cliente con el mismo email de compra.</p>
                <a class="btn btn-primary" href="<?php echo s(app_path('portal.php')); ?>">Entrar al portal</a>
            </section>
        <?php else: ?>
            <?php
            $paid = 0;
            $volumeCents = 0;
            foreach ($orders as $order) {
                $volumeCents += (int) ($order['amount_total_cents'] ?? 0);
                if (strtolower((string) ($order['status'] ?? '')) === 'paid') {
                    $paid++;
                }
            }
            ?>
            <section class="grid kpis">
                <article class="kpi"><p class="label">Cliente</p><p style="margin:8px 0 0;font-size:20px;font-weight:800"><?php echo s((string) ($portalClient['name'] ?? 'Cliente')); ?></p></article>
                <article class="kpi"><p class="label">Pedidos</p><p style="margin:8px 0 0;font-size:20px;font-weight:800"><?php echo count($orders); ?></p></article>
                <article class="kpi"><p class="label">Pagados</p><p style="margin:8px 0 0;font-size:20px;font-weight:800"><?php echo $paid; ?></p></article>
                <article class="kpi"><p class="label">Volumen</p><p style="margin:8px 0 0;font-size:20px;font-weight:800"><?php echo number_format($volumeCents / 100, 2, ',', '.'); ?> EUR</p></article>
            </section>

            <section class="grid">
                <?php if ($orders === []): ?>
                    <article class="card">
                        <h2 style="margin-top:0">Aún no hay pedidos</h2>
                        <p class="muted">Cuando completes una compra desde la tienda aparecerá aquí y también quedará asociada a tu ficha de cliente.</p>
                    </article>
                <?php else: ?>
                    <?php foreach ($orders as $order): ?>
                        <?php
                        $status = strtolower((string) ($order['status'] ?? 'pending'));
                        $badgeClass = $status === 'paid' ? 'paid' : ($status === 'failed' ? 'failed' : 'pending');
                        $badgeLabel = $status === 'paid' ? 'Pagado' : ($status === 'failed' ? 'Fallido' : 'Pendiente');
                        $shippingAddress = is_array($order['shipping_address'] ?? null) ? $order['shipping_address'] : [];
                        $billingAddress = is_array($order['billing_address'] ?? null) ? $order['billing_address'] : [];
                        $formatAddress = static function (array $address): string {
                            $lines = [];
                            $header = trim(implode(' · ', array_filter([
                                (string) ($address['full_name'] ?? ''),
                                (string) ($address['line1'] ?? ''),
                            ], static fn($value): bool => trim((string) $value) !== '')));
                            if ($header !== '') {
                                $lines[] = $header;
                            }
                            if (trim((string) ($address['line2'] ?? '')) !== '') {
                                $lines[] = trim((string) $address['line2']);
                            }
                            $cityLine = trim(implode(' ', array_filter([
                                (string) ($address['zip_code'] ?? ''),
                                (string) ($address['city'] ?? ''),
                                (string) ($address['province'] ?? ''),
                            ], static fn($value): bool => trim((string) $value) !== '')));
                            if ($cityLine !== '') {
                                $lines[] = $cityLine;
                            }
                            if (trim((string) ($address['country'] ?? '')) !== '') {
                                $lines[] = trim((string) $address['country']);
                            }
                            return implode("\n", $lines);
                        };
                        $shippingText = $formatAddress($shippingAddress);
                        $billingText = $formatAddress($billingAddress);
                        $sameBilling = $shippingText !== '' && $shippingText === $billingText;
                        ?>
                        <article class="order">
                            <div class="row">
                                <div>
                                    <p class="label">Pedido</p>
                                    <h2 style="margin:6px 0 0;font-size:22px"><?php echo s((string) ($order['order_code'] ?? 'Pedido')); ?></h2>
                                    <p class="muted" style="margin:6px 0 0"><?php echo s((string) ($order['created_at'] ?? '')); ?></p>
                                </div>
                                <div style="text-align:right">
                                    <span class="badge <?php echo $badgeClass; ?>"><?php echo s($badgeLabel); ?></span>
                                    <p style="margin:10px 0 0;font-size:22px;font-weight:800"><?php echo number_format(((int) ($order['amount_total_cents'] ?? 0)) / 100, 2, ',', '.'); ?> EUR</p>
                                    <p class="muted" style="margin:6px 0 0"><?php echo s((string) ($order['paid_at'] ?? '')); ?></p>
                                </div>
                            </div>
                            <div class="meta-grid">
                                <div class="meta-card">
                                    <p class="label">Subtotal</p>
                                    <strong><?php echo number_format(((int) ($order['items_subtotal_cents'] ?? 0)) / 100, 2, ',', '.'); ?> EUR</strong>
                                </div>
                                <div class="meta-card">
                                    <p class="label">Envío</p>
                                    <strong><?php echo number_format(((int) ($order['shipping_amount_cents'] ?? 0)) / 100, 2, ',', '.'); ?> EUR</strong>
                                </div>
                                <div class="meta-card">
                                    <p class="label">Método</p>
                                    <strong><?php echo s((string) (($order['shipping_method_label'] ?? '') !== '' ? $order['shipping_method_label'] : ($order['shipping_method_code'] ?? 'Sin método'))); ?></strong>
                                </div>
                            </div>
                            <?php if ($shippingText !== ''): ?>
                                <div class="address-card">
                                    <p class="label">Dirección de envío</p>
                                    <div class="address-copy"><?php echo nl2br(s($shippingText)); ?></div>
                                </div>
                            <?php endif; ?>
                            <?php if ($billingText !== ''): ?>
                                <div class="address-card">
                                    <p class="label">Facturación</p>
                                    <div class="address-copy"><?php echo $sameBilling ? 'Misma que envío' : nl2br(s($billingText)); ?></div>
                                </div>
                            <?php endif; ?>
                            <?php if (trim((string) ($order['customer_notes'] ?? '')) !== ''): ?>
                                <div class="address-card">
                                    <p class="label">Notas del pedido</p>
                                    <div class="address-copy"><?php echo nl2br(s((string) $order['customer_notes'])); ?></div>
                                </div>
                            <?php endif; ?>
                            <div class="items">
                                <?php foreach (($order['items'] ?? []) as $item): ?>
                                    <div class="item">
                                        <div>
                                            <strong><?php echo s((string) ($item['product_name'] ?? 'Producto')); ?></strong>
                                            <div class="muted"><?php echo (int) ($item['quantity'] ?? 0); ?> x <?php echo number_format(((int) ($item['unit_price_cents'] ?? 0)) / 100, 2, ',', '.'); ?> EUR</div>
                                        </div>
                                        <strong><?php echo number_format(((int) ($item['line_total_cents'] ?? 0)) / 100, 2, ',', '.'); ?> EUR</strong>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </article>
                    <?php endforeach; ?>
                <?php endif; ?>
            </section>
        <?php endif; ?>
    </div>
</body>
</html>
