const fs = require('fs');
const path = require('path');
const { JSDOM } = require('jsdom');

const root = path.resolve(__dirname, '..');
const source = fs.readFileSync(path.join(root, 'modules/correduria_seguros/views/tareas.php'), 'utf8');
const script = source.match(/<script data-fragment-script="cs-tareas">([\s\S]*?)<\/script>/);
if (!script) throw new Error('No se encontró el script del listado de tareas.');

const dom = new JSDOM(`<!doctype html><body>
  <form id="bulk-form">
    <select id="cs-task-bulk-status" data-core-select>
      <option value="">Cambiar estado…</option><option value="completada">Completada</option>
    </select>
    <select id="cs-task-bulk-priority" data-core-select>
      <option value="">Cambiar prioridad…</option><option value="alta">Alta</option>
    </select>
    <select id="cs-task-bulk-assign" data-core-select data-core-select-search="true">
      <option value="">Asignar agente…</option><option value="4">Agente Cuatro</option>
    </select>
  </form>
</body>`, {
  runScripts: 'dangerously',
  pretendToBeVisual: true,
  url: 'http://localhost/'
});

const { window } = dom;
window.csSelectedIds = () => [21, 22];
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
  const form = window.document.getElementById('bulk-form');
  await window.CoreSelect.mount(form);
  const status = window.document.getElementById('cs-task-bulk-status');
  status.value = 'completada';
  status.dispatchEvent(new window.Event('change', { bubbles: true }));
  assert(window.lastBulkPost.url.includes('action=task_bulk'), 'La selección CoreSelect conserva la acción existente task_bulk.');
  assert(window.lastBulkPost.data.op === 'status' && window.lastBulkPost.data.status === 'completada', 'El cambio envía la misma operación/valor de estado.');
  assert(window.lastBulkPost.data.ids.join(',') === '21,22', 'La acción conserva el conjunto de tareas seleccionado.');
  assert(window.CoreSelect.getValue(status) === '', 'El select nativo vuelve al placeholder después de aplicar la acción.');
  assert(status.value === '', 'El selector nativo vuelve al placeholder tras aplicar la acción.');

  const assign = window.document.getElementById('cs-task-bulk-assign');
  assign.__coreSelectPinesWrapper.querySelector('[data-core-select-pines-list] [data-value="4"]').click();
  assert(window.lastBulkPost.data.op === 'assign' && window.lastBulkPost.data.agent_id === '4', 'La asignación PineUI conserva el payload de agente.');
  assert(assign.__coreSelectPinesWrapper.querySelector('[data-core-select-pines-label]').textContent === 'Asignar agente…', 'El selector buscable también se limpia visualmente tras guardar.');
})().catch((error) => {
  process.stderr.write(`${error.stack || error}\n`);
  process.exitCode = 1;
});
