<?php

final class BillingDocumentRenderer
{
    /**
     * @param array<string,mixed> $document
     * @param array<string,mixed> $business
     * @param array<int,array<string,mixed>> $lines
     * @param array<string,mixed> $runtime
     */
    public static function render(array $document, array $business, array $lines, array $runtime = []): string
    {
        $templateSnapshot = is_array($document['template_snapshot'] ?? null) ? $document['template_snapshot'] : [];
        $tokens = is_array($templateSnapshot['tokens'] ?? null) ? $templateSnapshot['tokens'] : [];
        $docType = self::text($document['doc_type_label'] ?? ($document['doc_type'] ?? 'FACTURA'));
        $seriesCode = self::text($document['series_code'] ?? 'A');
        $invoiceNumber = self::text($document['invoice_number'] ?? '0001');
        $issueDate = self::text($document['issue_date'] ?? '');
        $dueDate = self::text($document['due_date'] ?? '');
        $customerName = self::text($document['customer_name'] ?? 'Cliente genérico');
        $customerEmail = self::text($document['customer_email'] ?? '');
        $customerTaxId = self::text($document['customer_tax_id'] ?? '');
        $customerAddress = self::text($document['customer_address'] ?? '');
        $customerZipCode = self::text($document['customer_zip_code'] ?? '');
        $customerCity = self::text($document['customer_city'] ?? '');
        $customerProvince = self::text($document['customer_province'] ?? '');
        $customerCountry = self::text($document['customer_country'] ?? '');
        $description = self::text($document['description'] ?? '');
        $notes = self::text($document['notes'] ?? '');
        $paymentMethod = self::text($document['payment_method'] ?? 'Transferencia');
        $docNumber = $seriesCode . '-' . $invoiceNumber;
        $isDraft = str_contains(strtolower($docType), 'borrador');
        $isTest = !empty($document['is_test']);
        $watermark = $isTest ? 'ENTORNO DE PRUEBAS · SIN VALIDEZ FISCAL' : ($isDraft ? 'BORRADOR' : '');

        $subtotal = 0.0;
        $rows = '';
        foreach ($lines as $line) {
            $descriptionLine = trim((string) ($line['description'] ?? ''));
            $quantity = (float) ($line['quantity'] ?? 0);
            $unitPrice = (float) ($line['unit_price'] ?? 0);
            $total = (float) ($line['line_total'] ?? ($quantity * $unitPrice));
            $subtotal += $total;
            $rows .= '<tr>'
                . '<td class="px-4 py-3 text-primary">' . self::h($descriptionLine !== '' ? $descriptionLine : 'Concepto pendiente') . '</td>'
                . '<td class="px-4 py-3 text-right text-secondary">' . self::h(self::euros($unitPrice)) . '</td>'
                . '<td class="px-4 py-3 text-center text-secondary">' . self::h(number_format($quantity, 2, '.', '')) . '</td>'
                . '<td class="px-4 py-3 text-right text-primary font-semibold">' . self::h(self::euros($total)) . '</td>'
                . '</tr>';
        }
        if ($rows === '') {
            $rows = '<tr>'
                . '<td class="px-4 py-3 text-primary">Concepto pendiente</td>'
                . '<td class="px-4 py-3 text-right text-secondary">0,00 €</td>'
                . '<td class="px-4 py-3 text-center text-secondary">1.00</td>'
                . '<td class="px-4 py-3 text-right text-primary font-semibold">0,00 €</td>'
                . '</tr>';
        }

        $taxName = self::text($document['tax_name'] ?? 'IVA');
        $taxRate = (float) ($document['tax_rate'] ?? 21);
        $tax = round($subtotal * ($taxRate / 100), 2);
        $irpfName = self::text($document['irpf_name'] ?? 'Sin IRPF');
        $irpfRate = (float) ($document['irpf_rate'] ?? 0);
        $irpfAmount = round($subtotal * ($irpfRate / 100), 2);
        $grandTotal = round($subtotal + $tax - $irpfAmount, 2);
        $showIrpf = abs($irpfRate) > 0.0001;

        $logoSource = trim((string) ($business['logo_render_src'] ?? $business['logo_path'] ?? ''));
        $logoHtml = $logoSource !== ''
            ? '<img src="' . self::h($logoSource) . '" alt="Logo empresa" class="billing-print-logo">'
            : '<div class="billing-print-monogram">NG</div>';

        $businessContact = self::nl2brSafe(implode("\n", array_values(array_filter([
            trim((string) ($business['email'] ?? '')),
            trim((string) ($business['phone'] ?? '')),
            trim((string) ($business['website'] ?? '')),
        ], static fn ($value): bool => trim((string) $value) !== ''))));

        $businessAddressParts = array_values(array_filter([
            trim((string) ($business['address'] ?? '')),
            trim((string) ($business['country'] ?? '')),
        ], static fn ($value): bool => trim((string) $value) !== ''));

        $businessDetails = self::nl2brSafe(implode("\n", array_values(array_filter([
            trim((string) ($business['tax_id'] ?? '')) !== '' ? 'NIF: ' . trim((string) $business['tax_id']) : '',
            implode("\n", $businessAddressParts),
        ], static fn ($value): bool => trim((string) $value) !== ''))));

        $customerAddressExtraParts = array_values(array_filter([
            $customerZipCode,
            $customerCity,
        ], static fn (string $value): bool => trim($value) !== ''));
        $customerAddressExtra = implode(', ', $customerAddressExtraParts);
        if ($customerProvince !== '') {
            $customerAddressExtra = $customerAddressExtra !== ''
                ? $customerAddressExtra . ', ' . $customerProvince
                : $customerProvince;
        }
        if ($customerCountry !== '') {
            $customerAddressExtra = $customerAddressExtra !== ''
                ? $customerAddressExtra . ', ' . $customerCountry
                : $customerCountry;
        }

        $bankHtml = '';
        if (
            trim((string) ($runtime['bank_iban'] ?? '')) !== ''
            || trim((string) ($runtime['bank_holder'] ?? '')) !== ''
            || trim((string) ($runtime['bank_bic'] ?? '')) !== ''
        ) {
            $bankHtml .= '<div class="billing-bank-panel">';
            if (trim((string) ($runtime['bank_iban'] ?? '')) !== '') {
                $bankHtml .= '<div class="billing-bank-line"><strong>IBAN:</strong> <span id="billing-preview-bank-iban">'
                    . self::h((string) $runtime['bank_iban']) . '</span></div>';
            }
            if (trim((string) ($runtime['bank_holder'] ?? '')) !== '') {
                $bankHtml .= '<div class="billing-bank-line"><strong>Titular:</strong> <span id="billing-preview-bank-holder">'
                    . self::h((string) $runtime['bank_holder']) . '</span></div>';
            }
            if (trim((string) ($runtime['bank_bic'] ?? '')) !== '') {
                $bankHtml .= '<div class="billing-bank-line"><strong>BIC:</strong> <span id="billing-preview-bank-bic">'
                    . self::h((string) $runtime['bank_bic']) . '</span></div>';
            }
            $bankHtml .= '</div>';
        }

        $footerNoteHtml = trim((string) ($runtime['footer_note'] ?? '')) !== ''
            ? '<div class="billing-footer-note" id="billing-preview-footer-note">' . self::nl2brSafe((string) $runtime['footer_note']) . '</div>'
            : '';
        $notesHtml = $notes !== ''
            ? '<div class="sayin-label">Notas</div><div id="billing-preview-notes" class="notes-content">' . self::h($notes) . '</div>'
            : '';
        $paymentHtml = $paymentMethod !== ''
            ? '<div class="billing-payment-pill">Forma de pago: <span id="billing-preview-payment-method">' . self::h($paymentMethod) . '</span></div>'
            : '';

        return '
        <div class="billing-template-detailed invoice-container invoice-detailed rounded-[2rem] border border-secondary/10 bg-white px-8 py-10 shadow-[0_30px_90px_-50px_rgba(15,23,42,0.38)]" id="billing-preview-paper">
            <div class="invoice-header">
                <div class="brand-col">
                    ' . $logoHtml . '
                    <div class="header-contact-info" id="billing-preview-business-contact">' . $businessContact . '</div>
                </div>
                <div class="header-right">
                    <div class="header-bar"></div>
                    <div id="billing-preview-date" class="header-date">' . self::h(self::formatDateDisplay($issueDate)) . '</div>
                    <div class="header-note" id="billing-preview-due-wrap"' . ($dueDate === '' ? ' style="display:none"' : '') . '>Vencimiento <span id="billing-preview-due-date">' . self::h(self::formatDateDisplay($dueDate)) . '</span></div>
                    <div class="header-meta-row">
                        <span id="billing-preview-doc-type">' . self::h($docType) . '</span>
                        <span class="meta-separator">|</span>
                        <span id="billing-preview-number">' . self::h($docNumber) . '</span>
                    </div>
                </div>
            </div>

            <div class="info-total-section">
                <div class="info-col-left company-info-block">
                    <div class="company-name" id="billing-preview-business-name">' . self::h((string) ($business['legal_name'] ?? 'NEXGestion CRM')) . '</div>
                    <div class="company-details" id="billing-preview-business-details">' . $businessDetails . '</div>
                </div>
                <div class="info-col-right customer-info-block-right">
                    <div class="sayin-label">Datos del cliente</div>
                    <div class="customer-name-right" id="billing-preview-customer-name">' . self::h($customerName) . '</div>
                    <div class="customer-address-right">
                        <span id="billing-preview-customer-tax-id"' . ($customerTaxId === '' ? ' style="display:none"' : '') . '>' . self::h($customerTaxId) . '</span>
                        <span id="billing-preview-customer-address"' . ($customerAddress === '' ? ' style="display:none"' : '') . '>' . self::h($customerAddress) . '</span>
                        <span id="billing-preview-customer-address-extra"' . ($customerAddressExtra === '' ? ' style="display:none"' : '') . '>' . self::h($customerAddressExtra) . '</span>
                    </div>
                </div>
            </div>

            ' . ($description !== '' ? '<div class="billing-preview-description-block" id="billing-preview-description">' . self::h($description) . '</div>' : '') . '

            <div class="items-section">
                <table class="items-table" id="billing-preview-items-table">
                    <thead>
                        <tr class="table-header-row">
                            <th class="th-desc">Concepto</th>
                            <th class="th-price">Precio</th>
                            <th class="th-qty">Cant.</th>
                            <th class="th-total">Total</th>
                        </tr>
                    </thead>
                    <tbody id="billing-preview-items">' . $rows . '</tbody>
                </table>
            </div>

            <div class="totals-section">
                <div class="notes-col">
                    ' . $notesHtml . '
                    ' . $paymentHtml . '
                </div>
                <div class="totals-col-right">
                    <table class="totals-table">
                        <tr><th>Base imponible</th><td id="billing-preview-subtotal">' . self::h(self::euros($subtotal)) . '</td></tr>
                        <tr><th id="billing-preview-tax-label">' . self::h($taxName . ' (' . rtrim(rtrim(number_format($taxRate, 2, '.', ''), '0'), '.') . '%)') . '</th><td id="billing-preview-tax">' . self::h(self::euros($tax)) . '</td></tr>
                        <tr id="billing-preview-irpf-row"' . ($showIrpf ? '' : ' style="display:none"') . '><th id="billing-preview-irpf-label">' . self::h($irpfName . ' (' . rtrim(rtrim(number_format($irpfRate, 2, '.', ''), '0'), '.') . '%)') . '</th><td id="billing-preview-irpf">-' . self::h(self::euros($irpfAmount)) . '</td></tr>
                        <tr class="total-row"><th>Total</th><td id="billing-preview-total">' . self::h(self::euros($grandTotal)) . '</td></tr>
                    </table>
                </div>
            </div>

            <div class="invoice-footer">
                ' . $bankHtml . '
                ' . $footerNoteHtml . '
            </div>
            ' . ($watermark !== '' ? '<div class="billing-preview-watermark' . ($isTest ? ' billing-preview-watermark-test' : '') . '">' . self::h($watermark) . '</div>' : '') . '
        </div>';
    }

    /**
     * @param array<string,mixed> $document
     * @param array<string,mixed> $business
     * @param array<int,array<string,mixed>> $lines
     * @param array<string,mixed> $runtime
     * @param array<string,mixed> $options
     */
    public static function renderPage(array $document, array $business, array $lines, array $runtime = [], array $options = []): string
    {
        $title = trim((string) ($options['title'] ?? 'Documento fiscal'));
        $autoPrint = !empty($options['auto_print']);
        $forPdf = !empty($options['for_pdf']);
        $paper = self::render($document, $business, $lines, $runtime);
        $templateSnapshot = is_array($document['template_snapshot'] ?? null) ? $document['template_snapshot'] : [];
        $templateTokens = is_array($templateSnapshot['tokens'] ?? null) ? $templateSnapshot['tokens'] : [];

        return '<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>' . self::h($title) . '</title>
    <style>' . self::documentStyles($templateTokens) . '</style>
</head>
<body class="billing-print-body' . ($forPdf ? ' billing-print-pdf' : '') . '">
    ' . ($forPdf ? '' : '<div class="billing-print-toolbar">
        <button type="button" class="billing-print-button" onclick="window.print()">Imprimir / Guardar PDF</button>
    </div>') . '
    <main class="billing-print-shell">' . $paper . '</main>'
    . (!$forPdf && $autoPrint ? '<script>window.addEventListener("load",function(){window.print();});</script>' : '')
    . '
</body>
</html>';
    }

    /**
     * Genera una hoja A4 específica para Dompdf. No reutiliza la previsualización
     * interactiva: Dompdf no interpreta de manera consistente flex, medidas de
     * pantalla y reglas @media, lo que podía cortar el contenido en dos páginas.
     *
     * @param array<string,mixed> $document
     * @param array<string,mixed> $business
     * @param array<int,array<string,mixed>> $lines
     * @param array<string,mixed> $runtime
     */
    public static function renderPdfPage(array $document, array $business, array $lines, array $runtime = []): string
    {
        $snapshot = is_array($document['template_snapshot'] ?? null) ? $document['template_snapshot'] : [];
        $tokens = is_array($snapshot['tokens'] ?? null) ? $snapshot['tokens'] : [];
        $accent = self::cssColor($tokens['accent'] ?? '#cf2e2e', '#cf2e2e');
        $accentStrong = self::cssColor($tokens['accent_strong'] ?? '#b91c1c', '#b91c1c');
        $ink = self::cssColor($tokens['ink'] ?? '#111827', '#111827');
        $muted = self::cssColor($tokens['muted'] ?? '#64748b', '#64748b');
        $line = self::cssColor($tokens['line'] ?? '#d1d5db', '#d1d5db');
        $watermark = self::cssColor($tokens['watermark'] ?? '#fee2e2', '#fee2e2');
        $type = self::text($document['doc_type_label'] ?? ($document['doc_type'] ?? 'Factura'));
        $number = self::text(($document['series_code'] ?? 'DOC') . '-' . ($document['invoice_number'] ?? '0000'));
        $issueDate = self::formatDateDisplay(self::text($document['issue_date'] ?? ''));
        $dueDate = self::formatDateDisplay(self::text($document['due_date'] ?? ''));
        $isDraft = str_contains(strtolower($type), 'borrador');
        $isTest = !empty($document['is_test']);
        $subtotal = 0.0;
        $rows = '';
        foreach ($lines as $item) {
            $qty = (float) ($item['quantity'] ?? 0);
            $price = (float) ($item['unit_price'] ?? 0);
            $total = (float) ($item['line_total'] ?? ($qty * $price));
            $subtotal += $total;
            $rows .= '<tr><td>' . self::h(trim((string) ($item['description'] ?? '')) ?: 'Concepto') . '</td><td class="num">' . self::h(self::euros($price)) . '</td><td class="num">' . self::h(number_format($qty, 2, ',', '.')) . '</td><td class="num strong">' . self::h(self::euros($total)) . '</td></tr>';
        }
        if ($rows === '') {
            $rows = '<tr><td>Concepto pendiente</td><td class="num">0,00 €</td><td class="num">1,00</td><td class="num strong">0,00 €</td></tr>';
        }
        $taxRate = (float) ($document['tax_rate'] ?? 21);
        $tax = round($subtotal * ($taxRate / 100), 2);
        $irpfRate = (float) ($document['irpf_rate'] ?? 0);
        $irpf = round($subtotal * ($irpfRate / 100), 2);
        $total = round($subtotal + $tax - $irpf, 2);
        $businessName = self::text($business['legal_name'] ?? $business['name'] ?? 'NEXGestion CRM');
        $customerName = self::text($document['customer_name'] ?? 'Sin destinatario');
        $businessLines = array_filter([
            trim((string) ($business['tax_id'] ?? '')) !== '' ? 'NIF: ' . trim((string) $business['tax_id']) : '',
            trim((string) ($business['address'] ?? '')),
            trim((string) ($business['email'] ?? '')),
        ], static fn ($value): bool => $value !== '');
        $customerLines = array_filter([
            trim((string) ($document['customer_tax_id'] ?? '')) !== '' ? 'NIF: ' . trim((string) $document['customer_tax_id']) : '',
            trim((string) ($document['customer_address'] ?? '')),
            trim(implode(', ', array_filter([(string) ($document['customer_zip_code'] ?? ''), (string) ($document['customer_city'] ?? '')]))),
        ], static fn ($value): bool => $value !== '');
        $logo = trim((string) ($business['logo_render_src'] ?? $business['logo_data_uri'] ?? $business['logo_path'] ?? ''));
        $brand = $logo !== ''
            ? '<img src="' . self::h($logo) . '" alt="Logo" width="160">'
            : '<strong>NG</strong>';
        $bankLines = array_filter([
            trim((string) ($runtime['bank_iban'] ?? '')) !== '' ? 'IBAN: ' . trim((string) $runtime['bank_iban']) : '',
            trim((string) ($runtime['bank_holder'] ?? '')) !== '' ? 'Titular: ' . trim((string) $runtime['bank_holder']) : '',
            trim((string) ($runtime['footer_note'] ?? '')),
        ], static fn ($value): bool => $value !== '');
        $notes = trim((string) ($document['notes'] ?? ''));

        $lineList = '';
        foreach ($lines as $item) {
            $qty = (float) ($item['quantity'] ?? 0);
            $price = (float) ($item['unit_price'] ?? 0);
            $lineTotal = (float) ($item['line_total'] ?? ($qty * $price));
            $lineList .= '<p><strong>' . self::h(trim((string) ($item['description'] ?? '')) ?: 'Concepto') . '</strong><br>Precio: ' . self::h(self::euros($price)) . ' · Cantidad: ' . self::h(number_format($qty, 2, ',', '.')) . ' · Total: ' . self::h(self::euros($lineTotal)) . '</p>';
        }
        if ($lineList === '') $lineList = '<p>Concepto pendiente</p>';
        return '<!doctype html><html lang="es"><head><meta charset="utf-8"></head><body>
<p>' . $brand . '</p><hr><h1>' . self::h($type) . '</h1><p><strong>' . self::h($number) . '</strong><br>Fecha: ' . self::h($issueDate) . ($dueDate !== '' ? '<br>Vencimiento: ' . self::h($dueDate) : '') . '</p>
<hr><h2>Emisor</h2><p><strong>' . self::h($businessName) . '</strong><br>' . nl2br(self::h(implode("\n", $businessLines))) . '</p><h2>Cliente</h2><p><strong>' . self::h($customerName) . '</strong><br>' . nl2br(self::h(implode("\n", $customerLines))) . '</p>
<hr><h2>Conceptos</h2>' . $lineList . '<hr><p>Base imponible: ' . self::h(self::euros($subtotal)) . '<br>' . self::h((string) ($document['tax_name'] ?? 'IVA')) . ' (' . self::h(rtrim(rtrim(number_format($taxRate, 2, '.', ''), '0'), '.')) . '%): ' . self::h(self::euros($tax)) . ($irpfRate != 0.0 ? '<br>IRPF: -' . self::h(self::euros($irpf)) : '') . '<br><strong>Total: ' . self::h(self::euros($total)) . '</strong></p>'
 . ($isTest ? '<p><strong>ENTORNO DE PRUEBAS · SIN VALIDEZ FISCAL</strong></p>' : ($isDraft ? '<p><strong>BORRADOR</strong></p>' : '')) . '<hr><p>' . nl2br(self::h(implode("\n", array_filter([$notes, implode("\n", $bankLines)])))) . '</p></body></html>';
    }

    /** @param array<string,mixed> $tokens */
    public static function documentStyles(array $tokens = []): string
    {
        $accent = self::cssColor($tokens['accent'] ?? '#cf2e2e', '#cf2e2e');
        $accentStrong = self::cssColor($tokens['accent_strong'] ?? '#b91c1c', '#b91c1c');
        $ink = self::cssColor($tokens['ink'] ?? '#111827', '#111827');
        $muted = self::cssColor($tokens['muted'] ?? '#64748b', '#64748b');
        $line = self::cssColor($tokens['line'] ?? '#d1d5db', '#d1d5db');
        $watermark = self::cssColor($tokens['watermark'] ?? '#fee2e2', '#fee2e2');
        return ':root{--document-accent:' . $accent . ';--document-accent-strong:' . $accentStrong . ';--document-ink:' . $ink . ';--document-muted:' . $muted . ';--document-line:' . $line . ';--document-watermark:' . $watermark . ';}' . <<<'CSS'
body.billing-print-body{
    margin:0;
    background:#e5e7eb;
    color:#0f172a;
    font-family:Inter,Arial,sans-serif;
}
.billing-print-toolbar{
    position:sticky;
    top:0;
    z-index:20;
    display:flex;
    justify-content:flex-end;
    padding:18px 24px;
    background:rgba(15,23,42,.88);
    backdrop-filter:blur(14px);
}
.billing-print-button{
    border:0;
    border-radius:999px;
    background:#f97316;
    color:#fff;
    font-size:14px;
    font-weight:700;
    padding:12px 20px;
    cursor:pointer;
}
.billing-print-shell{
    min-height:100vh;
    padding:32px;
}
#billing-preview-paper{
    width:210mm;
    min-height:297mm;
    margin:0 auto;
    box-sizing:border-box;
    border-radius:18px;
    border:1px solid rgba(148,163,184,.24);
    background:#fff;
    color:#0f172a;
    padding:22mm 18mm 20mm;
    box-shadow:0 40px 120px -60px rgba(15,23,42,.45);
    position:relative;
}
body.billing-print-pdf{
    background:#fff;
}
body.billing-print-pdf .billing-print-shell{
    min-height:0;
    padding:0;
}
body.billing-print-pdf #billing-preview-paper{
    width:210mm;
    min-height:0;
    margin:0;
    border:0;
    border-radius:0;
    box-shadow:none;
    padding:20mm 18mm 18mm;
    overflow:hidden;
}
.invoice-header,.info-total-section,.totals-section{
    display:flex;
    justify-content:space-between;
    gap:24px;
}
.invoice-header{align-items:flex-start;margin-bottom:28px;}
.brand-col{max-width:42%;}
.billing-print-logo{max-width:220px;max-height:88px;object-fit:contain;}
.billing-print-monogram{
    width:68px;
    height:68px;
    border-radius:20px;
    background:#fff7ed;
    color:#ea580c;
    display:flex;
    align-items:center;
    justify-content:center;
    font-size:28px;
    font-weight:800;
    letter-spacing:.08em;
}
.header-contact-info,.company-details,.customer-address-right,.notes-content,.billing-footer-note,.footer-info{
    color:var(--document-muted);
    white-space:pre-line;
    line-height:1.6;
}
.customer-address-right span{
    display:block;
}
.header-right{min-width:260px;text-align:right;}
.header-bar{height:8px;background:var(--document-accent);border-radius:999px;margin-bottom:18px;}
.header-date{font-size:52px;font-weight:800;line-height:1;color:var(--document-accent-strong);letter-spacing:-.03em;}
.header-note{margin-top:8px;font-size:16px;color:#6b7280;}
.header-meta-row{margin-top:12px;font-size:18px;font-weight:700;color:#0f172a;}
.meta-separator{padding:0 8px;color:#cbd5e1;}
.company-info-block,.customer-info-block-right{flex:1;}
.company-name,.customer-name-right{font-size:30px;font-weight:800;line-height:1.12;margin-bottom:10px;}
.sayin-label{
    color:#94a3b8;
    font-size:11px;
    font-weight:700;
    letter-spacing:.18em;
    text-transform:uppercase;
    margin-bottom:8px;
}
.billing-preview-description-block{
    margin:24px 0 18px;
    font-size:18px;
    line-height:1.6;
    color:#1e293b;
}
.items-table{width:100%;border-collapse:collapse;}
.table-header-row th{
    padding:14px 16px;
    border-bottom:1px solid var(--document-ink);
    color:#475569;
    font-size:12px;
    font-weight:800;
    letter-spacing:.12em;
    text-transform:uppercase;
}
.items-table tbody td{
    padding:14px 16px;
    border-bottom:1px solid var(--document-line);
    vertical-align:top;
    font-size:15px;
}
.th-desc{text-align:left;}
.th-qty,.text-center{text-align:center;}
.th-price,.th-total,.text-right{text-align:right;}
.text-primary{color:#0f172a;}
.text-secondary{color:#64748b;}
.font-semibold{font-weight:700;}
.totals-section{margin-top:28px;align-items:flex-start;}
.notes-col{flex:1;max-width:56%;}
.totals-col-right{width:280px;margin-left:auto;}
.billing-payment-pill{
    display:inline-flex;
    gap:8px;
    margin-top:16px;
    padding:10px 14px;
    border-radius:999px;
    background:#fff7ed;
    color:#9a3412;
    font-size:13px;
    font-weight:700;
}
.billing-bank-panel{
    margin-top:0;
    padding:0;
}
.billing-bank-line{margin-top:4px;color:var(--document-muted);font-size:14px;}
.totals-table{width:100%;border-collapse:collapse;}
.totals-table th,.totals-table td{
    padding:10px 0;
    border-bottom:1px solid #e2e8f0;
    font-size:15px;
}
.totals-table th{text-align:left;color:#475569;font-weight:700;text-transform:uppercase;letter-spacing:.08em;font-size:12px;}
.totals-table td{text-align:right;color:#0f172a;font-weight:700;}
.totals-table .total-row th,.totals-table .total-row td{
    font-size:20px;
    border-bottom:0;
    padding-top:16px;
}
.invoice-footer{
    margin-top:34px;
    padding-top:18px;
    border-top:1px solid #e2e8f0;
}
.billing-preview-watermark{
    position:absolute;
    inset:auto 20px 120px auto;
    transform:rotate(-24deg);
    font-size:88px;
    font-weight:800;
    letter-spacing:.12em;
    color:var(--document-watermark);
    pointer-events:none;
}
.billing-preview-watermark-test{
    inset:auto 16px 105px 16px;
    transform:rotate(-16deg);
    text-align:center;
    font-size:38px;
    line-height:1.15;
    color:#d97706;
}
@page{
    size:A4;
    margin:0;
}
@media print{
    body.billing-print-body{background:#fff;}
    .billing-print-toolbar{display:none;}
    .billing-print-shell{padding:0;}
    #billing-preview-paper{
        width:auto;
        min-height:auto;
        margin:0;
        border:0;
        box-shadow:none;
        border-radius:0;
        padding:0;
    }
}
CSS;
    }

    private static function h(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
    }

    private static function cssColor(mixed $value, string $fallback): string
    {
        $value = trim((string) $value);
        return preg_match('/^#[a-fA-F0-9]{6}$/', $value) ? $value : $fallback;
    }

    private static function text(mixed $value): string
    {
        return trim((string) $value);
    }

    private static function nl2brSafe(string $value): string
    {
        return nl2br(self::h($value));
    }

    private static function euros(float $value): string
    {
        return number_format($value, 2, ',', '.') . ' €';
    }

    private static function formatDateDisplay(string $value): string
    {
        $parts = explode('-', trim($value));
        if (count($parts) !== 3) {
            return $value;
        }
        return $parts[2] . '/' . $parts[1] . '/' . $parts[0];
    }
}
