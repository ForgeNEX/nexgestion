const fs = require('fs');
const path = require('path');
const { JSDOM } = require('jsdom');

const root = path.resolve(__dirname, '..');
const dom = new JSDOM(`<!doctype html><body>
  <form id="client-form" data-core-select-engine="native">
    <select id="client-type" name="client_type" data-core-select data-core-select-engine="native">
      <option value="persona" selected>Persona</option>
      <option value="autonomo">Autónomo</option>
      <option value="empresa">Empresa</option>
    </select>
    <select id="client-document-type" name="document_type" data-core-select data-core-select-engine="native">
      <option value="">Seleccionar…</option>
      <option value="dni">DNI</option>
      <option value="nie">NIE</option>
      <option value="passport">Pasaporte</option>
      <option value="cif">CIF</option>
    </select>
    <select id="client-custom-required" name="custom_required" data-core-select required>
      <option value="">Seleccionar…</option>
      <option value="ok">Configurado</option>
    </select>
  </form>
</body>`, { runScripts: 'dangerously', url: 'http://localhost/' });

const { window } = dom;
let assetLoads = 0;
window.CRMAssetLoader = {
  load() {
    assetLoads += 1;
    return Promise.reject(new Error('El motor nativo no debe cargar Virtual Select.'));
  }
};
window.eval(fs.readFileSync(path.join(root, 'assets/js/core-select.js'), 'utf8'));

function assert(condition, message) {
  if (!condition) throw new Error(message);
  process.stdout.write(`[PASS] ${message}\n`);
}

(async () => {
  const form = window.document.getElementById('client-form');
  const partyType = window.document.getElementById('client-type');
  const documentType = window.document.getElementById('client-document-type');
  const customRequired = window.document.getElementById('client-custom-required');

  await window.CoreSelect.mount(form);
  await window.CoreSelect.mount(form);

  assert(assetLoads === 0, 'El motor nativo no carga Virtual Select.');
  assert(window.document.getElementById('client-type') === partyType, 'El tipo de cliente conserva exactamente el mismo nodo nativo.');
  assert(window.document.getElementById('client-document-type') === documentType, 'El tipo de documento conserva exactamente el mismo nodo nativo.');
  assert(window.document.getElementById('client-custom-required') === customRequired, 'El opt-in del formulario conserva nativos los CoreSelect anidados, incluidos custom fields.');
  assert(partyType.tagName === 'SELECT' && documentType.tagName === 'SELECT', 'Los controles siguen siendo select semánticos después del montaje.');

  window.CoreSelect.setValue(partyType, 'empresa');
  window.CoreSelect.setOptions(documentType, [{ label: 'CIF', value: 'cif' }], 'cif');
  const companyData = new window.FormData(form);
  assert(companyData.get('client_type') === 'empresa', 'FormData recibe el tipo de cliente visible.');
  assert(companyData.get('document_type') === 'cif', 'FormData recibe CIF desde el mismo select nativo.');

  window.CoreSelect.setValue(customRequired, 'ok');
  let submits = 0;
  form.addEventListener('submit', (event) => {
    event.preventDefault();
    submits += 1;
  });
  form.requestSubmit();
  assert(submits === 1, 'Un CoreSelect obligatorio dentro de una superficie nativa no bloquea el submit válido.');

  const catalog = window.CoreSelect.getOptions(documentType);
  assert(catalog.some((option) => option.value === 'dni') && catalog.some((option) => option.value === 'cif'), 'El catálogo maestro sobrevive a una proyección dependiente.');

  form.reset();
  await new Promise((resolve) => window.setTimeout(resolve, 0));
  assert(partyType.value === 'persona', 'El reset nativo restaura el tipo sin puentes ni remount.');
})().catch((error) => {
  process.stderr.write(`${error.stack || error}\n`);
  process.exitCode = 1;
});
