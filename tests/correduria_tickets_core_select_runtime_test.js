const fs = require('fs');
const path = require('path');
const { JSDOM } = require('jsdom');

const root = path.resolve(__dirname, '..');
const source = fs.readFileSync(path.join(root, 'modules/correduria_seguros/views/tickets.php'), 'utf8');
const script = source.match(/<script data-fragment-script="cs-tickets">([\s\S]*?)<\/script>/);
if (!script) throw new Error('No se encontró el script de Tickets.');

const dom = new JSDOM(`<!doctype html><body>
  <form id="cs-tik-filters">
    <select name="cat" data-core-select><option value="">Todas</option><option value="c">Consulta</option></select>
    <select name="ag" data-core-select data-core-select-search="true"><option value="">Todos</option><option value="4">Agente Cuatro</option></select>
  </form>
  <div>
    <select id="cs-tik-bulk-status" data-core-select><option value="">Estado</option><option value="resuelto">Resuelto</option></select>
    <select id="cs-tik-bulk-agent" data-core-select data-core-select-engine="pines" data-core-select-search="true"><option value="">Agente</option><option value="4">Agente Cuatro</option></select>
    <select id="cs-tik-bulk-priority" data-core-select><option value="">Prioridad</option><option value="urgente">Urgente</option></select>
  </div>
  <form id="cs-tik-new-form">
    <select name="client_id" id="cs-tik-new-cli" data-core-select data-core-select-engine="pines" data-core-select-search="true" required>
      <option value="">Asegurado</option><option value="7">Asegurada Siete</option><option value="8">Asegurado Ocho</option>
    </select>
    <input name="title" value="Consulta">
    <select name="category" data-core-select><option value="consulta_poliza">Consulta</option></select>
    <select name="priority" data-core-select><option value="media">Media</option></select>
    <select name="origin" data-core-select><option value="agente">Agente</option></select>
    <select name="agent_id" data-core-select><option value="0">Sin asignar</option><option value="4">Agente Cuatro</option></select>
    <select name="policy_id" id="cs-tik-new-pol" data-core-select data-core-select-engine="pines" data-core-select-search="true">
      <option value="0">Sin póliza</option><option value="11" data-cli="7">POL-11 · Siete</option><option value="12" data-cli="8">POL-12 · Ocho</option>
    </select>
    <select name="siniestro_id" id="cs-tik-new-sin" data-core-select data-core-select-engine="pines" data-core-select-search="true">
      <option value="0">Sin siniestro</option><option value="21" data-cli="7">SIN-21 · Siete</option><option value="22" data-cli="8">SIN-22 · Ocho</option>
    </select>
  </form>
</body>`, {
  runScripts: 'dangerously',
  pretendToBeVisual: true,
  url: 'http://localhost/'
});

const { window } = dom;
window.csSelectedIds = () => [31, 32];
window.csReload = () => {};
window.csToast = () => {};
window.csPost = (url, data, callback) => {
  window.lastTicketPost = { url, data };
  callback({ ok: true, id: 90 });
};
window.htmx = { ajax: () => {} };
window.eval(fs.readFileSync(path.join(root, 'assets/js/core-select.js'), 'utf8'));
window.eval(script[1]);

function assert(condition, message) {
  if (!condition) throw new Error(message);
  process.stdout.write(`[PASS] ${message}\n`);
}

(async () => {
  await window.CoreSelect.mount(window.document.body);
  const form = window.document.getElementById('cs-tik-new-form');
  const client = window.document.getElementById('cs-tik-new-cli');
  const policy = window.document.getElementById('cs-tik-new-pol');
  const siniestro = window.document.getElementById('cs-tik-new-sin');

  client.__coreSelectPinesWrapper.querySelector('[data-core-select-pines-list] [data-value="7"]').click();
  assert(policy.querySelector('option[value="11"]') && !policy.querySelector('option[value="12"]'), 'Cambiar asegurado limita las opciones del select fuente por cliente.');
  assert(policy.__coreSelectPinesWrapper.querySelector('[data-value="11"]') && !policy.__coreSelectPinesWrapper.querySelector('[data-value="12"]'), 'CoreSelect.setOptions actualiza las opciones visibles PineUI después del filtro.');

  policy.__coreSelectPinesWrapper.querySelector('[data-core-select-pines-list] [data-value="11"]').click();
  siniestro.__coreSelectPinesWrapper.querySelector('[data-core-select-pines-list] [data-value="21"]').click();
  window.csTikNewSubmit({ preventDefault() {}, target: form });
  assert(window.lastTicketPost.url.includes('action=tik_save'), 'El alta conserva la acción tik_save.');
  assert(window.lastTicketPost.data.get('client_id') === '7' && window.lastTicketPost.data.get('policy_id') === '11' && window.lastTicketPost.data.get('siniestro_id') === '21', 'FormData conserva asegurado y ambos vínculos seleccionados en CoreSelect.');

  client.__coreSelectPinesWrapper.querySelector('[data-core-select-pines-list] [data-value="8"]').click();
  assert(window.CoreSelect.getValue(policy) === '0' && policy.__coreSelectPinesWrapper.querySelector('[data-value="12"]') && !policy.__coreSelectPinesWrapper.querySelector('[data-value="11"]'), 'Al cambiar de asegurado se limpia el vínculo incompatible y se reconstruye el catálogo filtrado.');

  window.csTikOpenNew();
  assert(window.CoreSelect.getValue(client) === '' && policy.__coreSelectPinesWrapper.querySelector('[data-core-select-pines-label]').textContent === 'Sin póliza', 'Abrir modal reinicia selects fuente y triggers PineUI mediante CoreSelect.reset.');

  const bulkStatus = window.document.getElementById('cs-tik-bulk-status');
  bulkStatus.value = 'resuelto';
  bulkStatus.dispatchEvent(new window.Event('change', { bubbles: true }));
  assert(window.lastTicketPost.data.op === 'status' && window.lastTicketPost.data.status === 'resuelto' && window.lastTicketPost.data.ids.join(',') === '31,32', 'El bulk status conserva payload y selección.');
  assert(window.CoreSelect.getValue(bulkStatus) === '', 'El bulk status vuelve al placeholder.');

  const bulkAgent = window.document.getElementById('cs-tik-bulk-agent');
  bulkAgent.__coreSelectPinesWrapper.querySelector('[data-core-select-pines-list] [data-value="4"]').click();
  assert(window.lastTicketPost.data.op === 'assign' && window.lastTicketPost.data.agent_id === '4', 'El bulk PineUI conserva el payload de asignación.');
  assert(bulkAgent.__coreSelectPinesWrapper.querySelector('[data-core-select-pines-label]').textContent === 'Agente', 'La asignación bulk limpia la etiqueta PineUI.');

  const filterForm = window.document.getElementById('cs-tik-filters');
  assert(new window.FormData(filterForm).has('cat') && new window.FormData(filterForm).has('ag'), 'Los filtros CoreSelect siguen serializándose desde el formulario.');
})().catch((error) => {
  process.stderr.write(`${error.stack || error}\n`);
  process.exitCode = 1;
});
