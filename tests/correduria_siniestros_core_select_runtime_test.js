const fs = require('fs');
const path = require('path');
const { JSDOM } = require('jsdom');

const root = path.resolve(__dirname, '..');
const source = fs.readFileSync(path.join(root, 'modules/correduria_seguros/views/siniestros.php'), 'utf8');
const script = source.match(/<script data-fragment-script="cs-siniestros">([\s\S]*?)<\/script>/);
if (!script) throw new Error('No se encontró el script de Siniestros.');

const dom = new JSDOM(`<!doctype html><body>
  <form id="filters"><select name="st" data-core-select><option value="">Todos</option><option value="abiertos">Abiertos</option></select>
    <select name="ag" data-core-select data-core-select-search="true"><option value="">Todos</option><option value="4">Agente Cuatro</option></select></form>
  <div><select id="cs-sin-bulk-status" data-core-select><option value="">Estado</option><option value="resuelto">Resuelto</option></select>
    <select id="cs-sin-bulk-priority" data-core-select><option value="">Prioridad</option><option value="urgente">Urgente</option></select></div>
</body>`, { runScripts: 'dangerously', pretendToBeVisual: true, url: 'http://localhost/' });

const { window } = dom;
window.csSelectedIds = () => [61, 62];
window.csReload = () => {};
window.csPost = (url, data, callback) => {
  window.lastSinPost = { url, data };
  callback({ ok: true });
};
window.csConfirm = () => {};
window.csToast = () => {};
window.eval(fs.readFileSync(path.join(root, 'assets/js/core-select.js'), 'utf8'));
window.eval(script[1]);

function assert(condition, message) {
  if (!condition) throw new Error(message);
  process.stdout.write(`[PASS] ${message}\n`);
}

(async () => {
  await window.CoreSelect.mount(window.document.body);
  const status = window.document.getElementById('cs-sin-bulk-status');
  status.value = 'resuelto';
  status.dispatchEvent(new window.Event('change', { bubbles: true }));
  assert(window.lastSinPost.url.includes('action=sin_bulk') && window.lastSinPost.data.op === 'status', 'El bulk status conserva sin_bulk y su operación.');
  assert(window.lastSinPost.data.status === 'resuelto' && window.lastSinPost.data.ids.join(',') === '61,62', 'El estado masivo conserva valor e IDs seleccionados.');
  assert(window.CoreSelect.getValue(status) === '', 'CoreSelect restaura el placeholder del estado bulk.');

  const priority = window.document.getElementById('cs-sin-bulk-priority');
  priority.value = 'urgente';
  priority.dispatchEvent(new window.Event('change', { bubbles: true }));
  assert(window.lastSinPost.data.op === 'priority' && window.lastSinPost.data.priority === 'urgente', 'El bulk prioridad conserva el payload existente.');
  assert(window.CoreSelect.getValue(priority) === '', 'CoreSelect restaura el placeholder de prioridad.');

  const filters = window.document.getElementById('filters');
  assert(new window.FormData(filters).has('st') && new window.FormData(filters).has('ag'), 'Los filtros CoreSelect siguen serializándose desde el formulario.');
})().catch((error) => {
  process.stderr.write(`${error.stack || error}\n`);
  process.exitCode = 1;
});
