const fs = require('fs');
const path = require('path');
const { JSDOM } = require('jsdom');

const root = path.resolve(__dirname, '..');
const formSource = fs.readFileSync(path.join(root, 'modules/energia/views/form.php'), 'utf8');

function extract(startMarker, endMarker) {
  const start = formSource.indexOf(startMarker);
  const end = formSource.indexOf(endMarker, start);
  if (start < 0 || end < 0) throw new Error(`No se pudo extraer ${startMarker}.`);
  return formSource.slice(start, end);
}

const clientLogic = extract('  const clientOptionLabel', '\n\n  // Iberlux');
const clientChangeBinding = extract("  clienteSelect?.addEventListener('change'", '\n\n  const closeClientCreate');
const dom = new JSDOM(`<!doctype html><body>
  <form id="contract-form">
    <select id="energia-client-id" name="client_id" data-core-select data-core-select-engine="pines" data-core-select-search="true" data-core-select-placeholder="Buscar cliente">
      <option value="">Seleccionar cliente</option>
      <option value="1">Acme · A1</option>
      <option value="2">Beta · B2</option>
    </select>
    <div data-required-wrap="1"><input type="hidden" name="cliente_nombre"></div>
    <input type="hidden" name="cliente_doc">
    <input id="energia-iban-contrato">
    <p id="energia-client-selected"></p>
    <div id="representatives"><select name="representative_ids[]" multiple disabled data-core-select data-core-select-engine="pines" data-core-select-search="true"><option value="1">Acme</option></select></div>
  </form>
</body>`, {
  runScripts: 'dangerously',
  pretendToBeVisual: true,
  url: 'http://localhost/'
});

const { window } = dom;
window.eval(fs.readFileSync(path.join(root, 'assets/js/core-select.js'), 'utf8'));

function assert(condition, message) {
  if (!condition) throw new Error(message);
  process.stdout.write(`[PASS] ${message}\n`);
}

(async () => {
  const clients = [
    { id: 1, name: 'Acme', documento: 'A1', phone: '600111111', email: 'acme@example.test', iban_cliente: '' },
    { id: 2, name: 'Beta', documento: 'B2', phone: '600222222', email: 'beta@example.test', iban_cliente: 'ES9121000418450200051332' },
  ];
  window.__energiaClients = clients;
  await window.CoreSelect.mount(window.document);
  window.eval(`(() => {
    const clienteSelect = document.getElementById('energia-client-id');
    const clienteNombre = document.querySelector('[name="cliente_nombre"]');
    const clienteDoc = document.querySelector('[name="cliente_doc"]');
    const ibanContrato = document.getElementById('energia-iban-contrato');
    const clientSelected = document.getElementById('energia-client-selected');
    const clients = window.__energiaClients;
    const refreshIbanDisplay = () => {};
    const setFieldState = (input, invalid) => { input.dataset.invalid = invalid ? '1' : '0'; };
${clientLogic}
${clientChangeBinding}
    window.__energiaSelectClient = selectClient;
  })();`);

  const select = window.document.getElementById('energia-client-id');
  const wrapper = select.__coreSelectPinesWrapper;
  wrapper.querySelector('[data-core-select-pines-trigger]').click();
  const search = wrapper.querySelector('[data-core-select-pines-search]');
  search.value = 'Beta';
  search.dispatchEvent(new window.Event('input', { bubbles: true }));
  wrapper.querySelector('[data-core-select-pines-list] [data-value="2"]').click();

  const formData = new window.FormData(window.document.getElementById('contract-form'));
  assert(formData.get('client_id') === '2', 'El cliente elegido por PineUI se conserva en FormData.');
  assert(window.document.querySelector('[name="cliente_nombre"]').value === 'Beta', 'La selección sincroniza el nombre espejo del contrato.');
  assert(window.document.querySelector('[name="cliente_doc"]').value === 'B2', 'La selección sincroniza el documento espejo del contrato.');
  assert(window.document.getElementById('energia-iban-contrato').value === 'ES9121000418450200051332', 'La selección precarga el IBAN cuando el contrato todavía no tiene uno.');

  const created = { id: 3, name: 'Gamma', documento: 'G3', phone: '', email: 'gamma@example.test', iban_cliente: '' };
  clients.push(created);
  window.__energiaSelectClient(created, true);
  assert(window.CoreSelect.getValue(select) === '3', 'Crear y seleccionar rehidrata el nuevo cliente en el nodo fuente.');
  assert(Array.from(select.options).some((option) => option.value === '3'), 'Crear y seleccionar incorpora el cliente al catálogo visible.');

  window.CoreSelect.setValue(select, '');
  select.dispatchEvent(new window.Event('change', { bubbles: true }));
  assert(window.document.querySelector('[name="cliente_nombre"]').value === '', 'Limpiar el selector elimina el nombre espejo obsoleto.');
  assert(window.document.querySelector('[name="cliente_doc"]').value === '', 'Limpiar el selector elimina el documento espejo obsoleto.');

  const representatives = window.document.querySelector('[name="representative_ids[]"]');
  const representativesTrigger = representatives.__coreSelectPinesWrapper.querySelector('[data-core-select-pines-trigger]');
  assert(representativesTrigger.disabled, 'Representantes permanece deshabilitado para una persona.');
  representatives.disabled = false;
  window.CoreSelect.sync(window.document.getElementById('representatives'));
  assert(!representativesTrigger.disabled, 'CoreSelect sincroniza el trigger de representantes al cambiar a empresa.');
})().catch((error) => {
  process.stderr.write(`${error.stack || error}\n`);
  process.exitCode = 1;
});
