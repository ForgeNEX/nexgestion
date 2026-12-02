(function () {
  "use strict";

  if (window.CoreDocumentQuickPreview) return;

  const text = (root, selector, value, fallback = "—") => {
    const node = root.querySelector(selector);
    if (node) node.textContent = String(value || fallback);
  };
  const amount = (value, currency) => new Intl.NumberFormat("es-ES", {
    style: "currency", currency: String(currency || "EUR").toUpperCase(),
  }).format(Number(value || 0));
  const date = (value) => {
    const raw = String(value || "").trim();
    if (!raw) return "—";
    const parsed = new Date(raw.replace(" ", "T"));
    return Number.isNaN(parsed.getTime()) ? raw : parsed.toLocaleDateString("es-ES");
  };
  const address = (document) => [
    document.customer_address,
    [document.customer_zip_code, document.customer_city, document.customer_province, document.customer_country].filter(Boolean).join(", "),
  ].filter(Boolean).join(" · ");
  const setLines = (root, lines, currency) => {
    const body = root.querySelector("[data-core-document-quick-lines]");
    if (!body) return;
    body.replaceChildren();
    const source = Array.isArray(lines) ? lines : [];
    if (!source.length) {
      const row = document.createElement("tr");
      row.className = "border-b border-secondary/10";
      row.innerHTML = '<td class="py-3 text-secondary" colspan="4">Sin líneas</td>';
      body.appendChild(row);
      return;
    }
    source.forEach((line) => {
      const row = document.createElement("tr");
      row.className = "border-b border-secondary/10";
      const values = [
        String(line.description || "Concepto"),
        String(line.quantity ?? 0),
        amount(line.unit_price, currency),
        amount(line.line_total, currency),
      ];
      values.forEach((value, index) => {
        const cell = document.createElement("td");
        cell.className = "py-3" + (index ? " text-right" : "") + (index === 3 ? " font-semibold" : "");
        cell.textContent = value;
        row.appendChild(cell);
      });
      body.appendChild(row);
    });
  };
  const render = (modal, payload) => {
    const root = modal.querySelector("[data-core-document-export-quick-preview]");
    if (!root) throw new Error("No se encontró la vista previa breve del documento.");
    const documentData = payload && payload.document && typeof payload.document === "object" ? payload.document : {};
    const business = payload && payload.business && typeof payload.business === "object" ? payload.business : {};
    const summary = payload && payload.summary && typeof payload.summary === "object" ? payload.summary : null;
    if (!summary) throw new Error("El documento no incluye su liquidación para la vista previa.");
    const currency = summary.currency || documentData.currency || "EUR";
    const reference = [documentData.doc_type_label || documentData.doc_type || "Documento", [documentData.series_code, documentData.invoice_number].filter(Boolean).join("-")].filter(Boolean).join(" · ");
    text(modal, "[data-core-document-quick-title]", documentData.doc_type_label || documentData.doc_type || "Documento");
    text(root, "[data-core-document-quick-issuer-name]", business.legal_name || business.name, "Empresa sin configurar");
    text(root, "[data-core-document-quick-issuer-tax]", business.tax_id ? "NIF/CIF: " + business.tax_id : "NIF/CIF pendiente");
    text(root, "[data-core-document-quick-issuer-address]", [business.address, business.country].filter(Boolean).join(" · "), "Dirección fiscal pendiente");
    text(root, "[data-core-document-quick-recipient-name]", documentData.customer_name, "Sin destinatario");
    text(root, "[data-core-document-quick-recipient-tax]", documentData.customer_tax_id ? "NIF/CIF: " + documentData.customer_tax_id : "NIF/CIF pendiente");
    text(root, "[data-core-document-quick-recipient-address]", address(documentData), "Dirección fiscal pendiente");
    text(root, "[data-core-document-quick-reference]", reference);
    text(root, "[data-core-document-quick-issue-date]", date(documentData.issue_date));
    text(root, "[data-core-document-quick-due-date]", date(documentData.due_date));
    setLines(root, payload.lines, currency);
    text(root, "[data-core-document-quick-base]", amount(summary.base_amount, currency));
    text(root, "[data-core-document-quick-tax-label]", (summary.tax_name || "IVA") + " (" + Number(summary.tax_rate || 0).toLocaleString("es-ES") + "%)");
    text(root, "[data-core-document-quick-tax]", amount(summary.tax_amount, currency));
    const irpfRow = root.querySelector("[data-core-document-quick-irpf-row]");
    if (irpfRow) irpfRow.hidden = Math.abs(Number(summary.irpf_amount || 0)) < 0.005;
    text(root, "[data-core-document-quick-irpf-label]", (summary.irpf_name || "IRPF") + " (" + Number(summary.irpf_rate || 0).toLocaleString("es-ES") + "%)");
    text(root, "[data-core-document-quick-irpf]", "−" + amount(summary.irpf_amount, currency));
    text(root, "[data-core-document-quick-total]", amount(summary.total_amount, currency));
  };
  const open = async ({ modalId, type, id }) => {
    const modal = document.getElementById(String(modalId || ""));
    if (!(modal instanceof HTMLElement)) throw new Error("No se encontró el modal de vista previa.");
    const documentId = Number(id || 0);
    if (!type || documentId <= 0) throw new Error("Documento no válido.");
    const response = await fetch("document_export.php?format=json&type=" + encodeURIComponent(type) + "&id=" + encodeURIComponent(documentId), { headers: { Accept: "application/json" } });
    if (!response.ok) throw new Error((await response.text()) || "No se pudo cargar el documento.");
    render(modal, await response.json());
    if (!window.CorePines || typeof window.CorePines.openModal !== "function") throw new Error("No se pudo abrir la vista previa.");
    window.CorePines.openModal(modal);
  };
  window.CoreDocumentQuickPreview = { open, render };

  document.addEventListener("click", (event) => {
    const trigger = event.target instanceof Element ? event.target.closest("[data-core-document-export-preview='1']") : null;
    if (!(trigger instanceof HTMLElement)) return;
    event.preventDefault();
    open({ modalId: trigger.dataset.coreDocumentExportPreviewModal, type: trigger.dataset.coreDocumentExportPreviewType, id: trigger.dataset.coreDocumentExportPreviewId })
      .catch((error) => {
        console.error("No se pudo abrir la vista previa breve:", error);
        if (typeof window.crmNotify === "function") window.crmNotify(error.message || "No se pudo cargar la vista previa.", "error");
        else window.alert(error.message || "No se pudo cargar la vista previa.");
      });
  });
}());
