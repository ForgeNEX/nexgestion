const fs = require('fs');
const path = require('path');
const { JSDOM } = require('jsdom');

const root = path.resolve(__dirname, '..');
const source = fs.readFileSync(path.join(root, 'modules/correduria_seguros/views/factura_detalle.php'), 'utf8');
const script = source.match(/<script data-fragment-script="cs-factura-detalle">([\s\S]*?)<\/script>/);
if (!script) throw new Error('No se encontró el script de ficha de factura.');

const dom = new JSDOM(`<!doctype html><body>
  <div id="cs-facd-root" data-url="router.php?view=correduria_factura_detalle&id=73"></div>
  <div data-fac-fracc-form data-total="300">
    <select name="n_plazos" data-core-select data-core-select-engine="native"><option value="3" selected>3 plazos</option><option value="6">6 plazos</option></select>
    <input type="date" name="first_due" value="2026-10-01"><span data-fac-cuota></span>
  </div>
  <div id="cs-facd-pay-modal"><select name="payment_method" data-core-select data-core-select-engine="native"><option value="">Selecciona</option><option value="transferencia">Transferencia</option></select><input type="date" name="paid_at" value="2026-09-20"></div>
  <div id="cs-facd-anular-modal"><textarea name="motivo">Solicitud del cliente</textarea></div>
</body>`, { runScripts: 'dangerously', pretendToBeVisual: true, url: 'http://localhost/' });

const { window } = dom;
window.csPost = (url, data, callback) => { window.lastFacPost = { url, data }; callback({ ok: true }); };
window.csToast = () => {};
window.csConfirm = (_html, callback) => callback();
window.htmx = { ajax: () => {} };
window.eval(fs.readFileSync(path.join(root, 'assets/js/core-select.js'), 'utf8'));
window.eval(script[1]);

function assert(condition, message) {
  if (!condition) throw new Error(message);
  process.stdout.write(`[PASS] ${message}\n`);
}

(async () => {
  await window.CoreSelect.mount(window.document.body);
  const method = window.document.querySelector('[name="payment_method"]');
  window.CoreSelect.setValue(method, 'transferencia');
  window.csFacDetPaySubmit();
  assert(window.lastFacPost.url.includes('action=fac_status'), 'El cobro conserva la acción fac_status.');
  assert(window.lastFacPost.data.id === '73' && window.lastFacPost.data.payment_method === 'transferencia' && window.lastFacPost.data.paid_at === '2026-09-20', 'CoreSelect conserva el método fuente y el payload exacto del cobro.');

  window.csFacDetFraccionar();
  assert(window.lastFacPost.url.includes('action=fac_installments') && window.lastFacPost.data.n_plazos === '3' && window.lastFacPost.data.first_due === '2026-10-01', 'El fraccionamiento conserva cuotas y fecha inicial.');

  window.csFacDetAnularSubmit();
  assert(window.lastFacPost.url.includes('action=fac_status') && window.lastFacPost.data.status === 'anulada' && window.lastFacPost.data.motivo === 'Solicitud del cliente', 'La anulación conserva motivo y transición.');

  assert(window.document.querySelector('[data-fac-cuota]').textContent === '100,00 €', 'El cálculo visual conserva la cuota estimada.');
})().catch((error) => {
  process.stderr.write(`${error.stack || error}\n`);
  process.exitCode = 1;
});
