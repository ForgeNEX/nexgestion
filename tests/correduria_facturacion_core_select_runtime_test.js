const fs = require('fs');
const path = require('path');
const { JSDOM } = require('jsdom');

const root = path.resolve(__dirname, '..');
const source = fs.readFileSync(path.join(root, 'modules/correduria_seguros/views/facturacion.php'), 'utf8');
const script = source.match(/<script data-fragment-script="cs-facturacion">([\s\S]*?)<\/script>/);
if (!script) throw new Error('No se encontró el script de Facturación.');

const dom = new JSDOM(`<!doctype html><body>
  <form id="filters"><select name="st" data-core-select><option value="pendientes">Pendientes</option><option value="pagadas">Pagadas</option></select>
    <select name="tp" data-core-select><option value="">Todos</option><option value="recibo">Recibo</option></select>
    <select name="met" data-core-select><option value="">Todos</option><option value="transferencia">Transferencia</option></select>
    <input type="month" name="pm" value="2026-09"></form>
  <div id="cs-fac-pay-modal"><input type="hidden" name="id" value="73">
    <select name="payment_method" data-core-select data-core-select-engine="native"><option value="">Selecciona</option><option value="transferencia">Transferencia</option></select>
    <input type="date" name="paid_at" value="2026-09-14"></div>
</body>`, { runScripts: 'dangerously', pretendToBeVisual: true, url: 'http://localhost/' });

const { window } = dom;
window.csPost = (url, data, callback) => {
  window.lastFacPost = { url, data };
  callback({ ok: true });
};
window.csToast = () => {};
window.csFacModalClose = () => {};
window.csFacRefresh = () => {};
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
  window.csFacPaySubmit();
  assert(window.lastFacPost.url.includes('action=fac_status'), 'El modal conserva fac_status.');
  assert(window.lastFacPost.data.id === '73' && window.lastFacPost.data.status === 'pagada', 'El pago conserva ID y transición.');
  assert(window.lastFacPost.data.payment_method === 'transferencia' && window.lastFacPost.data.paid_at === '2026-09-14', 'CoreSelect mantiene el método fuente y la fecha exacta del payload.');

  const filters = window.document.getElementById('filters');
  const params = new window.FormData(filters);
  assert(params.get('st') === 'pendientes' && params.get('pm') === '2026-09', 'Filtros CoreSelect y periodo siguen serializándose en el formulario GET.');
})().catch((error) => {
  process.stderr.write(`${error.stack || error}\n`);
  process.exitCode = 1;
});
