(function () {
    'use strict';
    const endpoint = 'document_export.php';
    const escape = (value) => String(value ?? '').replace(/[&<>'"]/g, (char) => ({ '&':'&amp;','<':'&lt;','>':'&gt;',"'":'&#039;','"':'&quot;' }[char]));
    const money = (value) => Number(value || 0).toLocaleString('es-ES', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + ' EUR';
    const date = (value) => {
        const raw = String(value || '');
        const parsed = new Date(raw);
        return Number.isNaN(parsed.getTime()) ? raw : parsed.toLocaleDateString('es-ES');
    };
    const lines = (document) => Array.isArray(document.lines) ? document.lines : [];
    const detail = (items) => items.filter(Boolean).map(escape).join('\n');
    const isDraft = (document) => String(document.doc_type_label || '').toLowerCase().includes('borrador');
    const fiscalBlock = (document) => document.fiscal_qr_url && !isDraft(document)
        ? '<aside class="document-template-fiscal"><div class="document-template-fiscal-qr" data-document-fiscal-qr data-qr-value="' + escape(document.fiscal_qr_url) + '"></div><div><strong>' + escape(document.fiscal_label || 'VERI*FACTU') + '</strong><span>QR de validación fiscal</span>' + (document.fiscal_hash ? '<small>Huella: ' + escape(String(document.fiscal_hash).slice(0, 16)) + '…</small>' : '') + '</div></aside>'
        : '';

    function tokens(document) {
        const source = document.template_snapshot?.tokens || {};
        return { accent: source.accent || '#c43a32', ink: source.ink || '#111827', muted: source.muted || '#64748b', line: source.line || '#dbe1e8' };
    }

    function html(payload) {
        const document = payload.document || {};
        const business = payload.business || {};
        const runtime = payload.runtime || {};
        const token = tokens(document);
        const templateKey = String(document.template_snapshot?.key || 'forge_classic_v1').replace(/[^a-z0-9_-]/gi, '');
        const logo = business.logo_render_src || business.logo_data_uri || business.logo_path || '';
        const documentLines = Array.isArray(payload.lines) ? payload.lines : lines(document);
        const subtotal = documentLines.reduce((sum, line) => sum + Number(line.line_total ?? (Number(line.quantity || 0) * Number(line.unit_price || 0))), 0);
        const taxRate = Number(document.tax_rate || 0);
        const tax = subtotal * taxRate / 100;
        const irpfRate = Number(document.irpf_rate || 0);
        const irpf = subtotal * irpfRate / 100;
        const total = subtotal + tax - irpf;
        const number = [document.series_code, document.invoice_number].filter(Boolean).join('-');
        const rows = documentLines.length ? documentLines.map((line) => '<tr><td>' + escape(line.description || 'Concepto') + '</td><td>' + escape(money(line.unit_price)) + '</td><td>' + escape(Number(line.quantity || 0).toLocaleString('es-ES')) + '</td><td><strong>' + escape(money(line.line_total ?? (Number(line.quantity || 0) * Number(line.unit_price || 0)))) + '</strong></td></tr>').join('') : '<tr><td>Sin líneas</td><td>0,00 EUR</td><td>0</td><td>0,00 EUR</td></tr>';
        const footer = [document.notes, runtime.bank_iban ? 'IBAN: ' + runtime.bank_iban : '', runtime.bank_holder ? 'Titular: ' + runtime.bank_holder : '', runtime.footer_note].filter(Boolean).join('\n');
        return '<article class="document-template-paper document-template--' + templateKey + '" style="--doc-accent:' + escape(token.accent) + ';--doc-ink:' + escape(token.ink) + ';--doc-muted:' + escape(token.muted) + ';--doc-line:' + escape(token.line) + '">'
            + '<header class="document-template-top"><div class="document-template-brand">' + (logo ? '<img src="' + escape(logo) + '" alt="Logo de empresa">' : '<span class="document-template-mark">NG</span>') + '<div class="document-template-contact">' + detail([business.email, business.phone, business.website]) + '</div></div><div class="document-template-meta"><div class="document-template-date">' + escape(date(document.issue_date)) + '</div><div class="document-template-type">' + escape(document.doc_type_label || document.doc_type || 'Documento') + '<br>' + escape(number) + (document.due_date ? '<br>Vence: ' + escape(date(document.due_date)) : '') + '</div></div></header>'
            + '<section class="document-template-parties"><div><div class="document-template-eyebrow">Emisor</div><div class="document-template-name">' + escape(business.legal_name || business.name || 'Empresa') + '</div><div class="document-template-details">' + detail([business.tax_id ? 'NIF: ' + business.tax_id : '', business.address, business.country]) + '</div></div><div><div class="document-template-eyebrow">Cliente</div><div class="document-template-name">' + escape(document.customer_name || 'Sin destinatario') + '</div><div class="document-template-details">' + detail([document.customer_tax_id ? 'NIF: ' + document.customer_tax_id : '', document.customer_address, [document.customer_zip_code, document.customer_city, document.customer_province, document.customer_country].filter(Boolean).join(', ')]) + '</div></div></section>'
            + '<table class="document-template-table"><thead><tr><th>Concepto</th><th>Precio</th><th>Cant.</th><th>Total</th></tr></thead><tbody>' + rows + '</tbody></table>'
            + '<table class="document-template-total"><tbody><tr><td>Base imponible</td><td>' + escape(money(subtotal)) + '</td></tr><tr><td>' + escape((document.tax_name || 'IVA') + ' (' + taxRate + '%)') + '</td><td>' + escape(money(tax)) + '</td></tr>' + (irpfRate ? '<tr><td>IRPF (' + escape(irpfRate) + '%)</td><td>-' + escape(money(irpf)) + '</td></tr>' : '') + '<tr class="is-final"><td>Total</td><td>' + escape(money(total)) + '</td></tr></tbody></table>'
            + (isDraft(document) ? '<div class="document-template-watermark">BORRADOR</div>' : '') + fiscalBlock(document) + '<footer class="document-template-footer">' + detail([footer]) + '</footer></article>';
    }

    async function loadLibrary() {
        if (window.html2pdf) return;
        await new Promise((resolve, reject) => { const script = document.createElement('script'); script.src = 'assets/vendor/html2pdf/html2pdf.bundle.min.js?v=1'; script.onload = resolve; script.onerror = reject; document.head.appendChild(script); });
    }
    async function loadQrLibrary() {
        if (window.QRCode) return;
        await new Promise((resolve, reject) => { const script = document.createElement('script'); script.src = 'assets/vendor/qrcodejs/qrcode.min.js?v=1'; script.onload = resolve; script.onerror = reject; document.head.appendChild(script); });
    }
    async function renderFiscalQr(stage) {
        const target = stage.querySelector('[data-document-fiscal-qr]');
        if (!target) return;
        try {
            await loadQrLibrary();
            new window.QRCode(target, { text: target.dataset.qrValue || '', width: 78, height: 78, correctLevel: window.QRCode.CorrectLevel.M });
        } catch (error) { console.warn('No se pudo generar el QR fiscal.', error); }
    }
    function dialog() {
        let node = document.getElementById('document-template-dialog');
        if (node) return node;
        node = document.createElement('dialog'); node.id = 'document-template-dialog'; node.className = 'document-template-dialog';
        node.innerHTML = '<div class="document-template-toolbar"><strong data-document-title>Vista previa</strong><div class="document-template-actions"><button type="button" data-document-download>PDF</button><button type="button" data-document-close aria-label="Cerrar">×</button></div></div><div class="document-template-stage" data-document-stage></div>';
        node.addEventListener('click', (event) => { if (event.target === node) node.close(); }); node.querySelector('[data-document-close]').addEventListener('click', () => node.close()); document.body.appendChild(node); return node;
    }
    function present(payload) {
        const node = dialog(); const stage = node.querySelector('[data-document-stage]'); stage.innerHTML = html(payload); renderFiscalQr(stage); node.querySelector('[data-document-title]').textContent = payload.document.doc_type_label || 'Vista previa';
        node.querySelector('[data-document-download]').onclick = async () => { const paper = stage.querySelector('.document-template-paper'); try { await loadLibrary(); paper.classList.add('document-template-paper--export'); await window.html2pdf().set({ margin: 0, filename: payload.filename || 'documento.pdf', image: { type: 'jpeg', quality: .98 }, html2canvas: { scale: 2, useCORS: true, backgroundColor: '#ffffff' }, jsPDF: { unit: 'mm', format: 'a4', orientation: 'portrait' }, pagebreak: { mode: ['avoid-all'] } }).from(paper).save(); } catch (error) { console.error(error); window.crmNotify ? window.crmNotify('No se pudo generar el PDF del documento.', 'error') : window.alert('No se pudo generar el PDF del documento.'); } finally { paper.classList.remove('document-template-paper--export'); } };
        if (!node.open) node.showModal(); return payload;
    }
    async function open(type, id) {
        const response = await fetch(endpoint + '?format=json&type=' + encodeURIComponent(type) + '&id=' + encodeURIComponent(id), { headers: { Accept: 'application/json' } });
        if (!response.ok) throw new Error((await response.text()) || 'No se pudo cargar el documento.');
        return present(await response.json());
    }
    window.DocumentTemplateEngine = { open, openData: present };
}());
