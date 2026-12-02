const fs = require('fs');
const path = require('path');
const { JSDOM } = require('jsdom');

const root = path.resolve(__dirname, '..');
const dom = new JSDOM(`<!doctype html><body>
  <form id="identity-form">
    <select id="party-type" name="party_type" data-core-select>
      <option value="persona">Persona</option>
      <option value="autonomo">Autónomo</option>
      <option value="empresa">Empresa</option>
    </select>
    <select id="document-type" name="document_type" data-core-select>
      <option value="">Seleccionar…</option>
      <option value="dni">DNI</option>
      <option value="nie">NIE</option>
      <option value="passport">Pasaporte</option>
      <option value="cif">CIF</option>
    </select>
  </form>
  <form id="note-form">
    <select id="note-category" name="category" required data-core-select>
      <option value="" selected disabled>Selecciona categoría</option>
      <option value="General">Sin categoría</option>
      <option value="Urgente">Urgente</option>
    </select>
  </form>
  <form id="multiple-form">
    <select id="multiple-values" name="values[]" multiple data-core-select>
      <option value="one">Uno</option>
      <option value="two">Dos</option>
      <option value="three">Tres</option>
    </select>
  </form>
  <form id="pines-form">
    <select id="pines-client" name="client_id" data-core-select data-core-select-engine="pines" data-core-select-search="true" data-core-select-placeholder="Buscar cliente">
      <option value="">Sin cliente</option>
      <option value="1">Acme Servicios</option>
      <option value="2">Beta Construcciones</option>
    </select>
  </form>
  <form id="pines-multiple-form">
    <select id="pines-multiple" name="labels[]" multiple data-core-select data-core-select-engine="pines" data-core-select-search="true">
      <option value="one">Uno</option>
      <option value="two">Dos</option>
      <option value="three">Tres</option>
    </select>
  </form>
</body>`, {
  runScripts: 'dangerously',
  pretendToBeVisual: true,
  url: 'http://localhost/'
});

const { window } = dom;
const stalePartyType = window.document.getElementById('party-type');
const staleDocumentType = window.document.getElementById('document-type');
const staleNoteCategory = window.document.getElementById('note-category');
const multipleValues = window.document.getElementById('multiple-values');
const pinesClient = window.document.getElementById('pines-client');
const pinesMultiple = window.document.getElementById('pines-multiple');
window.eval(fs.readFileSync(path.join(root, 'assets/js/core-select.js'), 'utf8'));

function assert(condition, message) {
  if (!condition) throw new Error(message);
  process.stdout.write(`[PASS] ${message}\n`);
}

(async () => {
  const initialPersonOptions = window.CoreSelect.getOptions(staleDocumentType)
    .filter((option) => ['', 'dni', 'nie', 'passport'].includes(String(option.value)));
  window.CoreSelect.setOptions(staleDocumentType, initialPersonOptions, '');
  assert(window.CoreSelect.getOptions(staleDocumentType).some((option) => option.value === 'cif'), 'El filtrado previo al montaje conserva CIF en el catálogo maestro.');

  await window.CoreSelect.mount(window.document);

  assert(window.document.getElementById('party-type') === stalePartyType, 'El montaje conserva el nodo nativo del selector.');
  assert(window.CoreSelect.engineFor(stalePartyType) === 'native', 'CoreSelect usa motor nativo por defecto.');
  assert(window.CoreSelect.getValue(stalePartyType) === 'persona', 'CoreSelect lee el valor del nodo nativo.');
  assert(window.document.getElementById('pines-client') === pinesClient, 'PineUI conserva el select fuente para FormData y eventos.');
  assert(window.CoreSelect.engineFor(pinesClient) === 'pines', 'CoreSelect selecciona el motor PineUI para catálogos grandes/buscables.');
  const pinesTrigger = window.document.querySelector('#pines-client + [data-core-select-pines-trigger]');
  assert(!!pinesTrigger, 'PineUI genera un trigger accesible junto al select fuente.');
  pinesTrigger.click();
  const pinesSearch = window.document.querySelector('[data-core-select-pines-search]');
  pinesSearch.value = 'Beta';
  pinesSearch.dispatchEvent(new window.Event('input', { bubbles: true }));
  const pinesOption = window.document.querySelector('[data-core-select-pines-list] .core-select-pines__option');
  pinesOption.click();
  assert(window.CoreSelect.getValue(pinesClient) === '2', 'PineUI filtra y selecciona el cliente correcto en el nodo nativo.');
  assert(new window.FormData(window.document.getElementById('pines-form')).get('client_id') === '2', 'El selector PineUI conserva el valor enviado por FormData.');

  assert(window.CoreSelect.engineFor(pinesMultiple) === 'pines', 'Un multi-valor buscable puede optar explícitamente por PineUI.');
  const pinesMultipleWrapper = pinesMultiple.__coreSelectPinesWrapper;
  const pinesMultipleList = pinesMultipleWrapper.querySelector('[data-core-select-pines-list]');
  assert(pinesMultipleList.getAttribute('aria-multiselectable') === 'true', 'El listbox PineUI multi-valor expone su semántica accesible.');
  pinesMultipleWrapper.querySelector('[data-core-select-pines-trigger]').click();
  pinesMultipleList.querySelector('[data-value="one"]').click();
  pinesMultipleList.querySelector('[data-value="three"]').click();
  assert(pinesMultipleWrapper.classList.contains('is-open'), 'PineUI mantiene abierto el catálogo mientras se eligen varios valores.');
  assert(window.CoreSelect.getValue(pinesMultiple).join(',') === 'one,three', 'PineUI conserva todas las selecciones múltiples en el nodo fuente.');
  assert(new window.FormData(window.document.getElementById('pines-multiple-form')).getAll('labels[]').join(',') === 'one,three', 'FormData envía todos los valores del selector PineUI múltiple.');

  const livePartyType = window.document.getElementById('party-type');
  livePartyType.value = 'empresa';
  livePartyType.dispatchEvent(new window.Event('change'));
  assert(stalePartyType.value === 'empresa', 'Los cambios del control nativo conservan el valor enviado.');

  window.CoreSelect.setValue(stalePartyType, 'empresa');
  const allDocumentOptions = window.CoreSelect.getOptions(staleDocumentType);
  const companyOptions = allDocumentOptions.filter((option) => String(option.value) === 'cif');
  window.CoreSelect.setOptions(staleDocumentType, companyOptions, 'cif');
  assert(window.CoreSelect.getValue(stalePartyType) === 'empresa', 'El cambio a Empresa no vuelve silenciosamente a Persona.');
  assert(window.CoreSelect.getValue(staleDocumentType) === 'cif', 'Empresa fuerza CIF.');
  assert(Array.from(window.document.getElementById('document-type').options).every((option) => String(option.value) === 'cif'), 'Empresa sólo muestra CIF, sin opción vacía ni documentos de persona.');

  window.CoreSelect.setValue(stalePartyType, 'autonomo');
  const personOptions = window.CoreSelect.getOptions(staleDocumentType)
    .filter((option) => ['', 'dni', 'nie', 'passport'].includes(String(option.value)));
  window.CoreSelect.setOptions(staleDocumentType, personOptions, '');
  assert(window.CoreSelect.getValue(stalePartyType) === 'autonomo', 'Autónomo conserva su tipo en el selector vivo.');
  assert(Array.from(window.document.getElementById('document-type').options).every((option) => String(option.value) !== 'cif'), 'Persona y Autónomo no muestran CIF.');

  const formData = new window.FormData(window.document.getElementById('identity-form'));
  assert(formData.get('party_type') === 'autonomo', 'El formulario envía el valor vigente del CoreSelect.');

  const liveNoteCategory = window.document.getElementById('note-category');
  liveNoteCategory.classList.add('has-error');
  window.CoreSelect.setValue(staleNoteCategory, 'Urgente');
  if (typeof liveNoteCategory.validate === 'function') liveNoteCategory.validate();
  assert(window.CoreSelect.getValue(staleNoteCategory) === 'Urgente', 'Un modal puede rehidratar la categoría seleccionada tras el montaje.');
  assert(!liveNoteCategory.classList.contains('has-error'), 'La rehidratación elimina el error visual del selector requerido.');
  const noteFormData = new window.FormData(window.document.getElementById('note-form'));
  assert(noteFormData.get('category') === 'Urgente', 'La categoría rehidratada es la que envía el formulario de nota.');

  window.CoreSelect.setValue(multipleValues, ['one', 'three']);
  assert(JSON.stringify(window.CoreSelect.getValue(multipleValues)) === JSON.stringify(['one', 'three']), 'CoreSelect conserva valores múltiples en el select nativo.');
  const multipleFormData = new window.FormData(window.document.getElementById('multiple-form'));
  assert(multipleFormData.getAll('values[]').join(',') === 'one,three', 'FormData conserva la selección múltiple nativa.');

  stalePartyType.value = 'empresa';
  window.CoreSelect.sync(window.document.getElementById('identity-form'));
  assert(window.CoreSelect.getValue(stalePartyType) === 'empresa', 'sync aplica al control vivo los cambios programáticos hechos sobre la referencia nativa.');

  window.document.getElementById('identity-form').reset();
  await new Promise((resolve) => window.setTimeout(resolve, 0));
  assert(window.CoreSelect.getValue(stalePartyType) === 'persona', 'El reset del formulario restaura también el valor visible de CoreSelect.');

  window.document.getElementById('party-type').outerHTML = `<select id="party-type" name="party_type" data-core-select>
    <option value="persona">Persona renovada</option>
    <option value="empresa" selected>Empresa renovada</option>
  </select>`;
  const swappedPartyType = window.document.getElementById('party-type');
  await window.CoreSelect.mount(window.document.getElementById('identity-form'));
  assert(window.CoreSelect.getValue(swappedPartyType) === 'empresa', 'Un swap HTMX con el mismo id adopta el nuevo valor y descarta el registro anterior.');
  assert(window.CoreSelect.getOptions(swappedPartyType).length === 2, 'Un swap HTMX usa el catálogo nuevo y no recicla opciones obsoletas.');
})().catch((error) => {
  process.stderr.write(`${error.stack || error}\n`);
  process.exitCode = 1;
});
