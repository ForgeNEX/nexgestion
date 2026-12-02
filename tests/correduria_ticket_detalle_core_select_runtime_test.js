const fs = require('fs');
const path = require('path');
const { JSDOM } = require('jsdom');

const root = path.resolve(__dirname, '..');
const source = fs.readFileSync(path.join(root, 'modules/correduria_seguros/views/ticket_detalle.php'), 'utf8');
const script = source.match(/<script data-fragment-script="cs-ticket-detalle">([\s\S]*?)<\/script>/);
if (!script) throw new Error('No se encontró el script de Detalle de ticket.');

const dom = new JSDOM(`<!doctype html><body>
  <form><input type="hidden" name="id" value="81">
    <select id="cs-tik-link-pol" data-core-select data-core-select-engine="pines" data-core-select-search="true">
      <option value="0">— Vincular póliza —</option><option value="17">POL-17</option>
    </select>
    <select id="cs-tik-link-sin" data-core-select data-core-select-engine="pines" data-core-select-search="true">
      <option value="0">— Vincular siniestro —</option><option value="29">SIN-29</option>
    </select>
  </form>
  <select id="status" data-core-select><option value="">Elegir</option><option value="resuelto">Resuelto</option></select>
</body>`, {
  runScripts: 'dangerously',
  pretendToBeVisual: true,
  url: 'http://localhost/router.php?view=correduria_ticket_detalle&id=81'
});

const { window } = dom;
window.csPost = (url, data, callback) => {
  window.lastTicketPost = { url, data };
  callback({ ok: true });
};
window.csConfirm = () => {};
window.csToast = () => {};
window.htmx = { ajax: () => {} };
window.eval(fs.readFileSync(path.join(root, 'assets/js/core-select.js'), 'utf8'));
window.eval(script[1]);

function assert(condition, message) {
  if (!condition) throw new Error(message);
  process.stdout.write(`[PASS] ${message}\n`);
}

(async () => {
  await window.CoreSelect.mount(window.document.body);
  const status = window.document.getElementById('status');
  let changed = false;
  status.addEventListener('change', () => { changed = true; });
  status.value = 'resuelto';
  status.dispatchEvent(new window.Event('change', { bubbles: true }));
  assert(changed && window.CoreSelect.getValue(status) === 'resuelto', 'CoreSelect mantiene el nodo status como valor/evento fuente para Alpine x-model.');

  const policy = window.document.getElementById('cs-tik-link-pol');
  policy.__coreSelectPinesWrapper.querySelector('[data-core-select-pines-list] [data-value="17"]').click();
  window.csTikLink('policy', policy.value);
  assert(window.lastTicketPost.url.includes('action=tik_link'), 'El enlace PineUI conserva la acción tik_link.');
  assert(window.lastTicketPost.data.id === '81' && window.lastTicketPost.data.kind === 'policy' && window.lastTicketPost.data.target_id === '17', 'La selección PineUI mantiene ID de ticket, tipo y target_id del payload.');

  const siniestro = window.document.getElementById('cs-tik-link-sin');
  siniestro.__coreSelectPinesWrapper.querySelector('[data-core-select-pines-list] [data-value="29"]').click();
  window.csTikLink('siniestro', siniestro.value);
  assert(window.lastTicketPost.data.kind === 'siniestro' && window.lastTicketPost.data.target_id === '29', 'El vínculo de siniestro sigue enviando el valor del select fuente.');
})().catch((error) => {
  process.stderr.write(`${error.stack || error}\n`);
  process.exitCode = 1;
});
