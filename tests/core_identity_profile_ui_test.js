const fs = require('fs');
const path = require('path');
const { JSDOM } = require('jsdom');

const root = path.resolve(__dirname, '..');
const dom = new JSDOM(`<!doctype html><body>
  <form id="client-form">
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
    <label id="client-dni-label" for="client-dni">DNI/NIE</label>
    <input id="client-dni" name="dni">
    <div id="nationality-wrap" hidden>
      <label for="client-nationality">Nacionalidad</label>
      <input id="client-nationality" name="nationality">
    </div>
  </form>
</body>`, { runScripts: 'dangerously', url: 'http://localhost/' });

const { window } = dom;
window.eval(fs.readFileSync(path.join(root, 'assets/js/core-select.js'), 'utf8'));
window.eval(fs.readFileSync(path.join(root, 'assets/js/core-identity-profile.js'), 'utf8'));

function assert(condition, message) {
  if (!condition) throw new Error(message);
  process.stdout.write(`[PASS] ${message}\n`);
}

function values(select) {
  return Array.from(select.options).map((option) => option.value);
}

(async () => {
  const form = window.document.getElementById('client-form');
  const partyType = window.document.getElementById('client-type');
  const documentType = window.document.getElementById('client-document-type');
  const nationalityWrap = window.document.getElementById('nationality-wrap');
  const nationality = window.document.getElementById('client-nationality');
  const identifierLabel = window.document.getElementById('client-dni-label');
  const identifierInput = window.document.getElementById('client-dni');
  const identity = { partyType, documentType, nationalityWrap, nationality, identifierLabel, identifierInput };

  await window.CoreSelect.mount(form);
  window.CoreIdentityProfile.apply(identity, { partyType: 'persona', documentType: '' });
  assert(values(documentType).join(',') === ',dni,nie,passport', 'Persona ve DNI, NIE y Pasaporte, pero no CIF.');
  assert(nationalityWrap.hidden && !nationality.required, 'Nacionalidad permanece oculta mientras no se elija NIE.');

  window.CoreIdentityProfile.apply(identity, { partyType: 'persona', documentType: 'nie' });
  assert(documentType.value === 'nie', 'Persona puede seleccionar NIE.');
  assert(!nationalityWrap.hidden && nationality.required, 'NIE muestra Nacionalidad y la vuelve obligatoria.');
  assert(identifierLabel.textContent === 'NIE' && identifierInput.placeholder === 'X1234567L', 'NIE actualiza etiqueta y ayuda del identificador.');

  nationality.value = 'Francesa';
  window.CoreIdentityProfile.apply(identity, { partyType: 'empresa', documentType: 'nie' });
  assert(values(documentType).join(',') === 'cif' && documentType.value === 'cif', 'Empresa sólo ve CIF y queda seleccionado automáticamente.');
  assert(nationalityWrap.hidden && !nationality.required && nationality.value === '', 'Empresa oculta y limpia Nacionalidad.');
  assert(identifierLabel.textContent === 'CIF' && identifierInput.placeholder === 'A12345678', 'Empresa presenta el identificador como CIF.');

  window.CoreIdentityProfile.apply(identity, { partyType: 'autonomo', documentType: 'cif' });
  assert(values(documentType).join(',') === ',dni,nie,passport', 'Autónomo ve DNI, NIE y Pasaporte, pero no CIF.');
  assert(documentType.value === '', 'Cambiar desde Empresa descarta el CIF incompatible.');

  window.CoreIdentityProfile.apply(identity, { partyType: 'empresa', documentType: 'cif' });
  const editData = new window.FormData(form);
  assert(editData.get('client_type') === 'empresa' && editData.get('document_type') === 'cif', 'La hidratación de edición envía Empresa y CIF sin estado duplicado.');
  assert(window.document.getElementById('client-type') === partyType && window.document.getElementById('client-document-type') === documentType, 'Todo el ciclo conserva los nodos nativos originales.');
})().catch((error) => {
  process.stderr.write(`${error.stack || error}\n`);
  process.exitCode = 1;
});
