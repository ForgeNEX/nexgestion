const fs = require('fs');
const path = require('path');
const { JSDOM } = require('jsdom');

const root = path.resolve(__dirname, '..');
const source = fs.readFileSync(path.join(root, 'modules/correduria_seguros/views/polizas.php'), 'utf8');
const script = source.match(/<script data-fragment-script="cs-polizas">([\s\S]*?)<\/script>/);
if (!script) throw new Error('No se encontró el script de Pólizas.');

const dom = new JSDOM(`<!doctype html><body>
  <form id="filters">
    <select name="cia" data-core-select><option value="">Compañía</option><option value="2">Aseguradora Dos</option></select>
  </form>
  <div id="bulk">
    <select id="cs-pol-bulk-status" data-core-select>
      <option value="">Cambiar estado…</option><option value="cancelada">Cancelada</option>
    </select>
    <select id="cs-pol-bulk-agent" data-core-select data-core-select-engine="pines" data-core-select-search="true">
      <option value="">Asignar agente…</option><option value="4">Agente Cuatro</option>
    </select>
  </div>
</body>`, {
  runScripts: 'dangerously',
  pretendToBeVisual: true,
  url: 'http://localhost/'
});

const { window } = dom;
window.csSelectedIds = () => [51, 52];
window.csReload = () => {};
window.csPost = (url, data, callback) => {
  window.lastBulkPost = { url, data };
  callback({ ok: true });
};
window.eval(fs.readFileSync(path.join(root, 'assets/js/core-select.js'), 'utf8'));
window.eval(script[1]);

function assert(condition, message) {
  if (!condition) throw new Error(message);
  process.stdout.write(`[PASS] ${message}\n`);
}

(async () => {
  const status = window.document.getElementById('cs-pol-bulk-status');
  const agent = window.document.getElementById('cs-pol-bulk-agent');
  await window.CoreSelect.mount(window.document.body);

  status.value = 'cancelada';
  status.dispatchEvent(new window.Event('change', { bubbles: true }));
  assert(window.lastBulkPost.url.includes('action=pol_bulk'), 'El select de estado conserva pol_bulk.');
  assert(window.lastBulkPost.data.op === 'status' && window.lastBulkPost.data.status === 'cancelada', 'El cambio conserva op=status y el estado elegido.');
  assert(window.lastBulkPost.data.ids.join(',') === '51,52', 'El cambio conserva los IDs seleccionados.');
  assert(window.CoreSelect.getValue(status) === '', 'El select CoreSelect nativo se restablece al placeholder.');

  agent.__coreSelectPinesWrapper.querySelector('[data-core-select-pines-list] [data-value="4"]').click();
  assert(window.lastBulkPost.data.op === 'assign' && window.lastBulkPost.data.agent_id === '4', 'El motor PineUI conserva la operación de asignación.');
  assert(agent.__coreSelectPinesWrapper.querySelector('[data-core-select-pines-label]').textContent === 'Asignar agente…', 'El select PineUI también se limpia visualmente después de asignar.');

  const form = window.document.getElementById('filters');
  const company = form.querySelector('[name="cia"]');
  const data = new window.FormData(form);
  assert(company instanceof window.HTMLSelectElement && data.has('cia'), 'El filtro CoreSelect sigue siendo el select fuente de FormData.');
})().catch((error) => {
  process.stderr.write(`${error.stack || error}\n`);
  process.exitCode = 1;
});
