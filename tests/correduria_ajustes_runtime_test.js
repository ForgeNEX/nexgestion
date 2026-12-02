const fs = require('fs');
const path = require('path');
const { JSDOM } = require('jsdom');

const root = path.resolve(__dirname, '..');
const source = fs.readFileSync(path.join(root, 'modules/correduria_seguros/views/ajustes.php'), 'utf8');
const fragment = source.match(/<script data-fragment-script="cs-ajustes">([\s\S]*?)<\/script>/);
if (!fragment) throw new Error('No se encontró el script de Ajustes.');

const agents = Array.from({ length: 12 }, (_, index) => `<option value="${index + 1}"${index === 6 ? ' selected' : ''}>Agente ${index + 1}</option>`).join('');
const dom = new JSDOM(`<!doctype html><body>
  <form id="settings-form">
    <select name="settings[tickets_auto_close]" data-core-select data-core-select-engine="native"><option value="1">Sí</option><option value="0" selected>No</option></select>
    <input type="text" name="settings[brand_name]" value="Seguros Vega">
    <select name="demo_role" data-core-select data-core-select-engine="native"><option value="admin">Administrador</option><option value="agente" selected>Agente</option><option value="lectura">Solo lectura</option></select>
    <select name="demo_agent_id" data-core-select data-core-select-options-count="12"><option value="">Elige agente</option>${agents}</select>
  </form>
  <button id="module-toggle" type="button" data-selected="true" aria-pressed="true" aria-label="Desactivar CRM"></button>
</body>`, { runScripts: 'dangerously', pretendToBeVisual: true, url: 'http://localhost/' });

const { window } = dom;
const posts = [];
const reloads = [];
const confirms = [];
window.csPost = (url, payload, callback) => { posts.push({ url, payload }); callback({ ok: true }); };
window.csConfirm = (message, callback, options) => { confirms.push({ message, options }); callback(); };
window.csToast = (message, type) => { window.lastToast = { message, type }; };
window.htmx = { ajax: (...args) => reloads.push(args) };
window.crmOpenView = (...args) => { window.lastOpenView = args; };
window.setTimeout = (callback) => { callback(); return 1; };
window.eval(fs.readFileSync(path.join(root, 'assets/js/core-select.js'), 'utf8'));
window.eval(fragment[1]);

function assert(condition, message) {
  if (!condition) throw new Error(message);
  process.stdout.write(`[PASS] ${message}\n`);
}

(async () => {
  const doc = window.document;
  await window.CoreSelect.mount(doc);
  const form = doc.getElementById('settings-form');
  const agent = form.elements.demo_agent_id;
  assert(!form.elements['settings[tickets_auto_close]'].__coreSelectPinesWrapper && !form.elements.demo_role.__coreSelectPinesWrapper, 'Los enums booleano y rol conservan motor nativo.');
  assert(!!agent.__coreSelectPinesWrapper, 'El catálogo de doce agentes activa el selector buscable PineUI automáticamente.');
  agent.__coreSelectPinesWrapper.querySelector('[data-core-select-pines-trigger]').click();
  agent.__coreSelectPinesWrapper.querySelector('[data-core-select-pines-list] [data-value="8"]').click();

  window.csSettingsSave(form);
  const saved = posts.at(-1);
  assert(saved.url.includes('action=settings_save'), 'Guardar conserva settings_save.');
  assert(saved.payload.get('settings[tickets_auto_close]') === '0' && saved.payload.get('settings[brand_name]') === 'Seguros Vega', 'Los ajustes booleanos y de texto conservan claves y valores en FormData.');
  assert(saved.payload.get('demo_role') === 'agente' && saved.payload.get('demo_agent_id') === '8', 'CoreSelect mantiene rol/agente en el contrato FormData.');
  assert(reloads.at(-1)[0] === 'GET' && reloads.at(-1)[1].includes('tab=sistema') && reloads.at(-1)[2].target === '#main-content', 'Guardar conserva la recarga HTMX de Sistema.');

  window.csModToggle('CRM', 0);
  const toggled = posts.at(-1);
  assert(toggled.url.includes('action=module_toggle') && toggled.payload.slug === 'CRM' && toggled.payload.is_active === 0, 'El conmutador conserva módulo y valor enviados a module_toggle.');
  assert(reloads.at(-1)[1].includes('tab=modulos'), 'El conmutador conserva la recarga HTMX de Módulos.');

  window.csTrash('restore', 'cs_clients', 91, 'Cliente 91');
  assert(confirms.at(-1).options.danger === false, 'Restaurar conserva confirmación no destructiva.');
  assert(posts.at(-1).url.includes('action=trash_restore') && posts.at(-1).payload.op === 'restore' && posts.at(-1).payload.table === 'cs_clients' && posts.at(-1).payload.id === 91, 'Restaurar conserva operación, tabla e id.');
  window.csTrash('purge', 'cs_clients', 92, 'Cliente 92');
  assert(confirms.at(-1).options.danger === true && posts.at(-1).payload.op === 'purge' && posts.at(-1).payload.id === 92, 'Eliminar definitivamente conserva confirmación peligrosa y payload.');
  assert(reloads.at(-1)[1].includes('tab=papelera'), 'La papelera conserva el destino HTMX.');

  window.csRunJobs();
  assert(posts.at(-1).url.includes('action=settings_save') && posts.at(-1).payload['settings[jobs_last_run]'] === '', 'Ejecutar ahora conserva el reset de jobs_last_run vía settings_save.');
  assert(window.lastToast.type === 'success' && window.lastOpenView[0].includes('tab=jobs') && window.lastOpenView[1].target === '#main-content', 'Scheduler conserva feedback y navegación CRM fragmentaria a Jobs.');
})().catch((error) => {
  process.stderr.write(`${error.stack || error}\n`);
  process.exitCode = 1;
});
