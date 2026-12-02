const fs = require('fs');
const path = require('path');
const { JSDOM } = require('jsdom');

const root = path.resolve(__dirname, '..');
const source = fs.readFileSync(path.join(root, 'modules/correduria_seguros/views/agentes.php'), 'utf8');
const fragment = source.match(/<script data-fragment-script="cs-agentes">([\s\S]*?)<\/script>/);
if (!fragment) throw new Error('No se encontró el script de Agentes.');

const dom = new JSDOM(`<!doctype html><body>
  <div id="agent-root">
    <form id="filters"><select name="st" data-core-select data-core-select-engine="native"><option value="">Todos</option><option value="activo">Activo</option></select>
      <select name="ct" data-core-select data-core-select-engine="native"><option value="">Todos</option><option value="autonomo">Autónomo</option></select></form>
    <section id="modal"><select name="contract_type" data-core-select data-core-select-engine="native"><option value="">—</option><option value="autonomo">Autónomo</option></select>
      <select name="commission_profile" data-core-select data-core-select-engine="native"><option value="">—</option><option value="base">Base</option></select>
      <select name="status" data-core-select data-core-select-engine="native"><option value="activo">Activo</option><option value="inactivo">Inactivo</option></select></section>
  </div>
</body>`, { runScripts: 'dangerously', pretendToBeVisual: true, url: 'http://localhost/' });

const { window } = dom;
const posts = [];
window.csPost = (url, payload, callback) => { posts.push({ url, payload }); callback({ ok: true }); };
window.csReload = (target) => { window.lastReloadTarget = target; };
window.eval(fs.readFileSync(path.join(root, 'assets/js/core-select.js'), 'utf8'));
window.eval(fragment[1]);

function assert(condition, message) {
  if (!condition) throw new Error(message);
  process.stdout.write(`[PASS] ${message}\n`);
}

(async () => {
  const rootNode = window.document.getElementById('agent-root');
  await window.CoreSelect.mount(rootNode);
  const page = window.csAgePage();
  page.$root = rootNode;
  page.$nextTick = (callback) => {
    rootNode.querySelector('[name="contract_type"]').value = page.form.contract_type;
    rootNode.querySelector('[name="commission_profile"]').value = page.form.commission_profile;
    rootNode.querySelector('[name="status"]').value = page.form.status;
    callback();
  };

  page.openEdit({ id: 17, first_name: 'Ana', last_name: 'Ruiz', contract_type: 'autonomo', commission_profile: 'base', status: 'inactivo' });
  assert(window.CoreSelect.getValue(rootNode.querySelector('[name="contract_type"]')) === 'autonomo', 'Editar sincroniza tipo de contrato después de actualizar x-model.');
  assert(window.CoreSelect.getValue(rootNode.querySelector('[name="commission_profile"]')) === 'base' && window.CoreSelect.getValue(rootNode.querySelector('[name="status"]')) === 'inactivo', 'Editar conserva perfil y estado en los selects vivos.');
  page.save();
  assert(posts.at(-1).url.includes('action=age_save') && posts.at(-1).payload.id === 17 && posts.at(-1).payload.status === 'inactivo', 'Guardar conserva age_save y el payload editado.');
  assert(window.lastReloadTarget === '#main-content', 'Guardar conserva la recarga del contenido principal.');

  page.openNew();
  assert(window.CoreSelect.getValue(rootNode.querySelector('[name="contract_type"]')) === '', 'Alta reinicia la opción de contrato en CoreSelect.');
  assert(window.CoreSelect.getValue(rootNode.querySelector('[name="commission_profile"]')) === '' && window.CoreSelect.getValue(rootNode.querySelector('[name="status"]')) === 'activo', 'Alta reinicia perfil y estado según los defaults del formulario.');
})().catch((error) => {
  process.stderr.write(`${error.stack || error}\n`);
  process.exitCode = 1;
});
