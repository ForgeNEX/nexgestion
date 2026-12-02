const fs = require('fs');
const path = require('path');
const { JSDOM } = require('jsdom');

const root = path.resolve(__dirname, '..');
const source = fs.readFileSync(path.join(root, 'modules/correduria_seguros/views/clientes.php'), 'utf8');
const script = source.match(/<script data-fragment-script="cs-clientes">([\s\S]*?)<\/script>/);
if (!script) throw new Error('No se encontró el script de Clientes.');

const dom = new JSDOM(`<!doctype html><body>
  <select id="cs-cli-bulk-status" data-core-select data-core-select-engine="native"><option value="">Estado</option><option value="activo">Activo</option></select>
  <select id="cs-cli-bulk-agent" data-core-select data-core-select-engine="native"><option value="">Agente</option><option value="6">Agente Seis</option></select>
</body>`, { runScripts: 'dangerously', pretendToBeVisual: true, url: 'http://localhost/' });

const { window } = dom;
window.csSelectedIds = () => ['13', '27'];
window.csPost = (url, data) => { window.lastCliPost = { url, data }; };
window.csReload = () => {};
window.eval(fs.readFileSync(path.join(root, 'assets/js/core-select.js'), 'utf8'));
window.eval(script[1]);

function assert(condition, message) {
  if (!condition) throw new Error(message);
  process.stdout.write(`[PASS] ${message}\n`);
}

(async () => {
  await window.CoreSelect.mount(window.document.body);
  const status = window.document.getElementById('cs-cli-bulk-status');
  window.CoreSelect.setValue(status, 'activo');
  status.dispatchEvent(new window.Event('change', { bubbles: true }));
  assert(window.lastCliPost.url.includes('action=cli_bulk') && window.lastCliPost.data.op === 'status', 'Cambio masivo de estado conserva cli_bulk/status.');
  assert(window.lastCliPost.data.status === 'activo' && window.lastCliPost.data.ids.join(',') === '13,27', 'Estado masivo conserva valor e IDs seleccionados.');
  assert(window.CoreSelect.getValue(status) === '', 'CoreSelect restablece el estado masivo al placeholder.');

  const agent = window.document.getElementById('cs-cli-bulk-agent');
  window.CoreSelect.setValue(agent, '6');
  agent.dispatchEvent(new window.Event('change', { bubbles: true }));
  assert(window.lastCliPost.data.op === 'assign' && window.lastCliPost.data.agent_id === '6', 'Asignación masiva conserva operación y agente.');
  assert(window.lastCliPost.data.ids.join(',') === '13,27' && window.CoreSelect.getValue(agent) === '', 'La asignación mantiene selección y resetea el control fuente.');
})().catch((error) => {
  process.stderr.write(`${error.stack || error}\n`);
  process.exitCode = 1;
});
