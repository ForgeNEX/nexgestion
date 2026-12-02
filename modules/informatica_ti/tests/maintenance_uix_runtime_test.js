const fs = require('fs');
const path = require('path');
const { JSDOM } = require('jsdom');

const root = path.resolve(__dirname, '../../..');
const moduleRoot = path.resolve(__dirname, '..');
const viewPath = path.join(moduleRoot, 'views/mantenimiento.php');
const view = fs.readFileSync(viewPath, 'utf8');
const inlineScript = view.match(/<script>\s*([\s\S]*?)\s*<\/script>/);

function assert(condition, message) {
  if (!condition) throw new Error(message);
  process.stdout.write(`[PASS] ${message}\n`);
}

assert(!!inlineScript, 'La vista conserva su script de fragmento.');
assert(view.includes('action=create_maintenance_log'), 'El formulario conserva la action registrada.');
for (const name of ['tab', 'client_id', 'asset_id', 'plan_id', 'executed_at', 'spent_minutes', 'result_status', 'summary']) {
  assert(view.includes(`name="${name}"`), `El formulario conserva name="${name}".`);
}
assert(view.includes('data-core-datepicker data-core-datepicker-placeholder="Fecha ejecución"'), 'La fecha conserva CoreDatepicker y su formato de payload.');
assert(view.includes("ui_field_classes('textarea')"), 'El resumen usa la primitiva de textarea.');
assert(view.includes("ui_button_classes('primary', 'md')"), 'Guardar intervención usa CoreButton.');

const clients = Array.from({ length: 12 }, (_, index) => {
  const id = index + 1;
  return `<option value="${id}"${id === 1 ? ' selected' : ''}>Cliente ${id}</option>`;
}).join('');

function relatedForm(id, includePlan = false) {
  const assets = Array.from({ length: 12 }, (_, index) => {
    const clientId = index < 6 ? 1 : 2;
    const assetId = clientId === 1 ? 101 + index : 201 + index - 6;
    const selected = id === 'intervention' && assetId === 101 ? ' selected' : '';
    return `<option value="${assetId}" data-client-id="${clientId}"${selected}>Activo ${assetId}</option>`;
  }).join('');
  const planSelect = includePlan ? `
    <select name="plan_id" data-core-select data-core-select-options-count="13" class="js-it-plan-select">
      <option value="">Selecciona un cliente primero</option>
      ${Array.from({ length: 12 }, (_, index) => {
        const clientId = index < 6 ? 1 : 2;
        const planId = clientId === 1 ? 501 + index : 601 + index - 6;
        const selected = id === 'intervention' && planId === 501 ? ' selected' : '';
        return `<option value="${planId}" data-client-id="${clientId}"${selected}>Plan ${planId}</option>`;
      }).join('')}
    </select>` : '';
  return `<form id="${id}" class="js-it-related-form">
    <select name="client_id" data-core-select data-core-select-options-count="13" class="js-it-client-select">
      <option value="">Seleccionar cliente</option>${clients}
    </select>
    <select name="asset_id" data-core-select data-core-select-options-count="13" class="js-it-asset-select">
      <option value="">Selecciona un cliente primero</option>
      ${assets}
    </select>${planSelect}
  </form>`;
}

const dom = new JSDOM(`<!doctype html><body><main id="main-content">
  ${relatedForm('incident')}${relatedForm('plan')}${relatedForm('intervention', true)}
  <button type="button" class="it-open-asset-media" data-asset-id="101">Medios</button>
</main></body>`, {
  runScripts: 'outside-only',
  pretendToBeVisual: true,
  url: 'http://localhost/'
});

const { window } = dom;
window.eval(fs.readFileSync(path.join(root, 'assets/js/core-select.js'), 'utf8'));
window.eval(inlineScript[1]);

(async () => {
  const container = window.document.getElementById('main-content');
  await window.CoreSelect.mount(container);
  const intervention = window.document.getElementById('intervention');
  const client = intervention.querySelector('.js-it-client-select');
  const asset = intervention.querySelector('.js-it-asset-select');
  const plan = intervention.querySelector('.js-it-plan-select');

  assert(window.CoreSelect.engineFor(client) === 'pines', 'El catálogo extenso de clientes usa el motor PineUI.');
  assert(window.CoreSelect.engineFor(asset) === 'pines', 'El catálogo dependiente conserva PineUI tras el filtrado.');
  for (const formId of ['incident', 'plan']) {
    const formAsset = window.document.querySelector(`#${formId} .js-it-asset-select`);
    assert(formAsset.options.length === 7, `El filtrado inicial se aplica al formulario ${formId}.`);
    assert(window.CoreSelect.engineFor(formAsset) === 'pines', `CoreSelect mantiene el motor adecuado en ${formId}.`);
  }
  assert(window.CoreSelect.getValue(asset) === '101', 'La selección compatible del activo se conserva al filtrar el cliente inicial.');
  assert(window.CoreSelect.getValue(plan) === '501', 'La selección compatible del plan se conserva al filtrar el cliente inicial.');
  assert(window.CoreSelect.getOptions(asset).length === 13, 'CoreSelect mantiene el catálogo maestro del activo.');

  window.CoreSelect.setValue(client, '2');
  client.dispatchEvent(new window.Event('change', { bubbles: true }));
  assert(window.CoreSelect.getValue(asset) === '', 'Cambiar de cliente descarta el activo incompatible.');
  assert(window.CoreSelect.getValue(plan) === '', 'Cambiar de cliente descarta el plan incompatible.');
  assert(Array.from(asset.options).map((option) => option.value).join(',') === ',201,202,203,204,205,206', 'El activo proyecta las opciones del cliente actual.');
  assert(Array.from(plan.options).map((option) => option.value).join(',') === ',601,602,603,604,605,606', 'El plan proyecta las opciones del cliente actual.');
  assert(new window.FormData(intervention).get('client_id') === '2', 'FormData conserva el cliente visible seleccionado.');
  assert(new window.FormData(intervention).get('asset_id') === '', 'FormData no envía relaciones de otro cliente.');

  window.CoreSelect.setValue(client, '');
  client.dispatchEvent(new window.Event('change', { bubbles: true }));
  assert(asset.disabled && plan.disabled, 'Sin cliente, los selectores dependientes quedan deshabilitados.');
  assert(asset.options.length === 13 && plan.options.length === 13, 'Sin cliente, el catálogo completo permanece disponible como fuente deshabilitada.');

  window.CoreSelect.setValue(client, '1');
  client.dispatchEvent(new window.Event('change', { bubbles: true }));
  assert(Array.from(asset.options).map((option) => option.value).join(',') === ',101,102,103,104,105,106', 'El mapa de relación sobrevive a setOptions al volver al primer cliente.');

  let mediaCalls = 0;
  window.coreOpenMediaPicker = () => { mediaCalls += 1; };
  container.querySelector('.it-open-asset-media').click();
  assert(mediaCalls === 1, 'El manejador delegado conserva la apertura del selector de medios.');

  container.innerHTML = `${relatedForm('replacement', true)}<button type="button" class="it-open-asset-media" data-asset-id="202">Medios</button>`;
  window.eval(inlineScript[1]);
  await window.CoreSelect.mount(container);
  const replacement = window.document.getElementById('replacement');
  const replacementClient = replacement.querySelector('.js-it-client-select');
  window.CoreSelect.setValue(replacementClient, '2');
  replacementClient.dispatchEvent(new window.Event('change', { bubbles: true }));
  assert(replacement.querySelector('.js-it-asset-select').options.length === 7, 'El filtro se reinicializa tras sustituir el fragmento HTMX.');
  container.querySelector('.it-open-asset-media').click();
  assert(mediaCalls === 2, 'La reinicialización del fragmento no duplica el manejador delegado.');
})().catch((error) => {
  process.stderr.write(`${error.stack || error}\n`);
  process.exitCode = 1;
});
