const fs = require('fs');
const path = require('path');
const { JSDOM } = require('jsdom');

const root = path.resolve(__dirname, '..');
const source = fs.readFileSync(path.join(root, 'modules/correduria_seguros/views/cotizacion_form.php'), 'utf8');
const script = source.match(/<script data-fragment-script="cs-cotizacion-form">([\s\S]*?)<\/script>/);
if (!script) throw new Error('No se encontró el script del formulario de cotización.');

const dom = new JSDOM(`<!doctype html><body>
  <form id="quote-form">
    <input type="hidden" name="prospect_id" value="17">
    <select id="cs-cot-client" name="client_id" class="cs-invalid" data-core-select data-core-select-engine="pines" data-core-select-search="true" data-core-select-placeholder="Cliente">
      <option value="">Buscar cliente</option>
      <option value="7" selected>Cliente inicial · A-7</option>
    </select>
  </form>
</body>`, {
  runScripts: 'dangerously',
  pretendToBeVisual: true,
  url: 'http://localhost/'
});

const { window } = dom;
const form = window.document.getElementById('quote-form');
const select = window.document.getElementById('cs-cot-client');
const pending = [];
window.fetch = (url) => new Promise((resolve) => pending.push({ url, resolve }));
window.Alpine = { data(name, factory) { if (name === 'csCotForm') window.csCotForm = factory; } };
window.eval(fs.readFileSync(path.join(root, 'assets/js/core-select.js'), 'utf8'));
window.eval(script[1]);

function assert(condition, message) {
  if (!condition) throw new Error(message);
  process.stdout.write(`[PASS] ${message}\n`);
}

const tick = () => new Promise((resolve) => window.setTimeout(resolve, 0));
const debounceTick = () => new Promise((resolve) => window.setTimeout(resolve, 310));
const component = window.csCotForm({ options: [], recommended: 0, clientId: '7', clientName: 'Cliente inicial · A-7' });
component.$el = form;
component.$nextTick = (callback) => callback();
component.init();

(async () => {
  await window.CoreSelect.mount(form);
  select.addEventListener('change', () => component.syncClientSelection(select));
  assert(new window.FormData(form).get('client_id') === '7', 'El cliente inicial viaja en FormData desde el select nativo.');
  assert(!form.querySelector('input[name="client_id"]'), 'No queda un segundo campo client_id que pueda divergir.');
  assert(select.__coreSelectPinesWrapper.querySelector('[data-core-select-pines-trigger]').getAttribute('aria-invalid') === 'true', 'El estado cs-invalid se refleja en el trigger PineUI visible.');

  const trigger = select.__coreSelectPinesWrapper.querySelector('[data-core-select-pines-trigger]');
  trigger.click();
  const search = select.__coreSelectPinesWrapper.querySelector('[data-core-select-pines-search]');
  search.value = 'Ac';
  search.dispatchEvent(new window.Event('input', { bubbles: true }));
  assert(pending.length === 0, 'La búsqueda conserva el debounce de 300 ms del formulario anterior.');
  await debounceTick();
  assert(pending.length === 1 && pending[0].url.includes('action=cli_search&q=Ac'), 'La búsqueda PineUI llama el endpoint existente cli_search.');
  pending[0].resolve({ ok: true, json: () => Promise.resolve({ results: [{ id: 11, name: 'Acme Correduría', nif: 'A-11' }] }) });
  await tick();
  let option = select.__coreSelectPinesWrapper.querySelector('[role="listbox"] [role="option"][data-value="11"]');
  assert(!!option && option.textContent.includes('A-11'), 'El resultado remoto se convierte en opción accesible CoreSelect con NIF.');
  assert(Array.from(select.options).some((item) => item.value === '7'), 'La opción preseleccionada se conserva en el catálogo nativo al reemplazar resultados.');

  option.click();
  assert(component.clientId === '11' && new window.FormData(form).get('client_id') === '11', 'Seleccionar en PineUI sincroniza Alpine y el payload autoritativo.');
  assert(component.clientName === 'Acme Correduría · A-11', 'La etiqueta seleccionada conserva nombre y NIF para rehidratación.');
  assert(select.__coreSelectPinesWrapper.querySelector('[data-core-select-pines-trigger]').getAttribute('aria-invalid') === null, 'Al seleccionar un cliente desaparece el error accesible del trigger.');

  search.value = 'Be';
  search.dispatchEvent(new window.Event('input', { bubbles: true }));
  await debounceTick();
  pending[1].resolve({ ok: true, json: () => Promise.resolve({ results: [{ id: 12, name: 'Beta Seguros', nif: 'B-12' }] }) });
  await tick();
  assert(Array.from(select.options).some((item) => item.value === '11'), 'Una nueva búsqueda conserva la selección actual fuera de los resultados.');

  search.value = 'X';
  search.dispatchEvent(new window.Event('input', { bubbles: true }));
  assert(pending.length === 2, 'Las consultas de menos de dos caracteres no llaman el endpoint.');
  assert(!Array.from(select.options).some((item) => item.value === '12'), 'Una consulta corta retira resultados remotos antiguos.');

  search.value = 'Ca';
  search.dispatchEvent(new window.Event('input', { bubbles: true }));
  await debounceTick();
  search.value = 'Co';
  search.dispatchEvent(new window.Event('input', { bubbles: true }));
  await debounceTick();
  pending[3].resolve({ ok: true, json: () => Promise.resolve({ results: [{ id: 14, name: 'Cooperativa', nif: 'C-14' }] }) });
  pending[2].resolve({ ok: true, json: () => Promise.resolve({ results: [{ id: 13, name: 'Cancelada', nif: 'C-13' }] }) });
  await tick();
  assert(!!select.__coreSelectPinesWrapper.querySelector('[role="option"][data-value="14"]'), 'La respuesta de la última consulta se aplica aunque llegue antes.');
  assert(!select.__coreSelectPinesWrapper.querySelector('[role="option"][data-value="13"]'), 'Una respuesta tardía no pisa resultados de una consulta más reciente.');

  component.clearClient();
  assert(component.clientId === '' && new window.FormData(form).get('client_id') === '', 'Quitar cliente limpia el valor canónico y el FormData.');
  assert(!!select.__coreSelectPinesWrapper.querySelector('[role="option"][data-value="7"]'), 'Quitar cliente conserva la opción inicial para el reset del formulario.');
})().catch((error) => {
  process.stderr.write(`${error.stack || error}\n`);
  process.exitCode = 1;
});
