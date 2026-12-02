<?php
require_once __DIR__ . '/_guard.php';
$guard = sistema_seguimientos_action_bootstrap(__FILE__, ['gpc_prospects.exportar'], ['GET']);
if (!$guard['ok']) {
    return $guard;
}
/**
 * Genera HTML print-friendly del presupuesto del prospecto.
 *
 * @var PDO $pdo
 */
require_once __DIR__ . '/_common.php';

$id = (int)($_GET['id'] ?? 0);
if ($id <= 0) { http_response_code(404); echo 'ID requerido'; exit; }

try {
    $st = $pdo->prepare("SELECT p.id, p.name, p.company_name, p.email, p.mobile_phone, p.address, p.province
                         FROM mod_gpc_prospects p WHERE p.id = ? LIMIT 1");
    $st->execute([$id]);
    $prospect = $st->fetch(PDO::FETCH_ASSOC);
} catch (Throwable $e) { $prospect = null; }
if (!$prospect) { http_response_code(404); echo 'Prospecto no encontrado'; exit; }

$lines = gpc_products_for_prospect($pdo, $id);
$totals = gpc_quote_totals($lines);

$companyName = (string)gpc_get_setting($pdo, 'company_name', 'NEXGestion');
$companyAddr = (string)gpc_get_setting($pdo, 'company_address', '');
$companyVat  = (string)gpc_get_setting($pdo, 'company_vat', '');
$today = date('d/m/Y');
$validUntil = date('d/m/Y', strtotime('+30 days'));
$quoteNumber = 'PRES-' . date('Ymd') . '-' . str_pad((string)$id, 4, '0', STR_PAD_LEFT);

gpc_log_event($pdo, $id, 'quote_generated', "Presupuesto generado: $quoteNumber", ['lines' => count($lines), 'total' => $totals['total']]);
?>
<!doctype html>
<html lang="es">
<head>
<meta charset="utf-8">
<title>Presupuesto · <?php echo s($quoteNumber); ?></title>
<style>
@page { size: A4; margin: 18mm 16mm; }
* { box-sizing: border-box; }
body { font-family: Inter, Arial, sans-serif; color: #0f172a; font-size: 12px; margin: 0; padding: 0; }
header { display: flex; justify-content: space-between; align-items: flex-start; padding-bottom: 16px; border-bottom: 3px solid #6366f1; margin-bottom: 20px; }
.logo { font-size: 24px; font-weight: 800; color: #6366f1; }
.company-info { color: #64748b; font-size: 11px; margin-top: 4px; }
.quote-meta { text-align: right; }
.quote-meta h1 { margin: 0; font-size: 20px; color: #0f172a; }
.quote-meta p { margin: 4px 0; color: #64748b; font-size: 11px; }
.parties { display: grid; grid-template-columns: 1fr 1fr; gap: 24px; margin-bottom: 24px; }
.party { background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px; padding: 12px; }
.party h2 { margin: 0 0 6px; font-size: 10px; text-transform: uppercase; letter-spacing: 0.08em; color: #64748b; }
.party p { margin: 2px 0; font-size: 12px; }
.party .name { font-size: 14px; font-weight: 700; color: #0f172a; }
table.items { width: 100%; border-collapse: collapse; margin-bottom: 20px; }
table.items thead { background: #6366f1; color: white; }
table.items th { padding: 8px 10px; text-align: left; font-size: 11px; }
table.items th.num { text-align: right; }
table.items td { padding: 8px 10px; border-bottom: 1px solid #e2e8f0; vertical-align: top; }
table.items td.num { text-align: right; font-variant-numeric: tabular-nums; }
.totals { margin-left: auto; width: 280px; }
.totals .row { display: flex; justify-content: space-between; padding: 4px 0; font-size: 12px; }
.totals .row.total { border-top: 2px solid #0f172a; padding: 8px 0; margin-top: 4px; font-size: 16px; font-weight: 800; color: #0f172a; }
.terms { margin-top: 30px; padding: 12px; background: #fef3c7; border: 1px solid #fcd34d; border-radius: 8px; font-size: 11px; color: #92400e; }
.no-print { text-align: center; margin-bottom: 14px; }
.no-print button { padding: 8px 16px; background: #6366f1; color: white; border: 0; border-radius: 6px; font-size: 13px; cursor: pointer; }
@media print { .no-print { display: none !important; } }
</style>
</head>
<body>
<div class="no-print">
    <button onclick="window.print()">Imprimir / Guardar PDF</button>
</div>

<header>
    <div>
        <p class="logo"><?php echo s($companyName); ?></p>
        <div class="company-info">
            <?php if ($companyAddr): ?><p><?php echo s($companyAddr); ?></p><?php endif; ?>
            <?php if ($companyVat): ?><p>CIF/NIF: <?php echo s($companyVat); ?></p><?php endif; ?>
        </div>
    </div>
    <div class="quote-meta">
        <h1>PRESUPUESTO</h1>
        <p><strong><?php echo s($quoteNumber); ?></strong></p>
        <p>Fecha: <?php echo $today; ?></p>
        <p>Válido hasta: <?php echo $validUntil; ?></p>
    </div>
</header>

<div class="parties">
    <div class="party">
        <h2>Emisor</h2>
        <p class="name"><?php echo s($companyName); ?></p>
        <?php if ($companyAddr): ?><p><?php echo s($companyAddr); ?></p><?php endif; ?>
        <?php if ($companyVat): ?><p>CIF: <?php echo s($companyVat); ?></p><?php endif; ?>
    </div>
    <div class="party">
        <h2>Destinatario</h2>
        <p class="name"><?php echo s((string)$prospect['name']); ?></p>
        <?php if (!empty($prospect['company_name'])): ?><p><?php echo s((string)$prospect['company_name']); ?></p><?php endif; ?>
        <?php if (!empty($prospect['address'])): ?><p><?php echo s((string)$prospect['address']); ?></p><?php endif; ?>
        <?php if (!empty($prospect['province'])): ?><p><?php echo s((string)$prospect['province']); ?></p><?php endif; ?>
        <?php if (!empty($prospect['email'])): ?><p><?php echo s((string)$prospect['email']); ?></p><?php endif; ?>
    </div>
</div>

<table class="items">
    <thead>
        <tr>
            <th>Concepto</th>
            <th class="num" style="width: 70px;">Cant.</th>
            <th class="num" style="width: 90px;">Precio</th>
            <th class="num" style="width: 70px;">Dto.</th>
            <th class="num" style="width: 100px;">Subtotal</th>
        </tr>
    </thead>
    <tbody>
        <?php if (!$lines): ?>
            <tr><td colspan="5" style="text-align:center; padding: 20px; color: #94a3b8;">Sin líneas de producto.</td></tr>
        <?php endif; ?>
        <?php foreach ($lines as $l):
            $line = (float)$l['qty'] * (float)$l['unit_price'];
            $disc = $line * ((float)$l['discount_pct'] / 100);
            $net = $line - $disc;
        ?>
            <tr>
                <td>
                    <strong><?php echo s((string)$l['name']); ?></strong>
                    <?php if (!empty($l['sku'])): ?><span style="color: #94a3b8; font-size: 10px;"> · <?php echo s((string)$l['sku']); ?></span><?php endif; ?>
                </td>
                <td class="num"><?php echo number_format((float)$l['qty'], 2); ?></td>
                <td class="num"><?php echo number_format((float)$l['unit_price'], 2); ?> <?php echo s((string)$l['currency']); ?></td>
                <td class="num"><?php echo (float)$l['discount_pct'] > 0 ? number_format((float)$l['discount_pct'], 1) . '%' : '—'; ?></td>
                <td class="num"><?php echo number_format($net, 2); ?></td>
            </tr>
        <?php endforeach; ?>
    </tbody>
</table>

<div class="totals">
    <div class="row"><span>Subtotal</span><span><?php echo number_format($totals['subtotal'], 2); ?> €</span></div>
    <?php if ($totals['discount'] > 0): ?>
        <div class="row"><span>Descuento</span><span style="color:#b91c1c">-<?php echo number_format($totals['discount'], 2); ?> €</span></div>
    <?php endif; ?>
    <div class="row"><span>Base imponible</span><span><?php echo number_format($totals['base'], 2); ?> €</span></div>
    <div class="row"><span>IVA <?php echo (int)$totals['vat_pct']; ?>%</span><span><?php echo number_format($totals['vat'], 2); ?> €</span></div>
    <div class="row total"><span>TOTAL</span><span><?php echo number_format($totals['total'], 2); ?> €</span></div>
</div>

<div class="terms">
    <strong>Términos y condiciones:</strong>
    Este presupuesto es válido hasta el <?php echo $validUntil; ?>. Los precios incluyen IVA. La aceptación implica conformidad con las condiciones de servicio. Forma de pago: a convenir.
</div>

<script>window.addEventListener('load', () => setTimeout(() => window.print(), 400));</script>
</body>
</html>
<?php exit;
