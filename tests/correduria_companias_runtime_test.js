const fs = require('fs');
const path = require('path');
const { JSDOM } = require('jsdom');

const root = path.resolve(__dirname, '..');
const source = fs.readFileSync(path.join(root, 'modules/correduria_seguros/views/companias.php'), 'utf8');
const script = source.match(/<script data-fragment-script="cs-companias">([\s\S]*?)<\/script>/);
if (!script) throw new Error('No se encontró el script de Compañías.');

const productOptions = [
  'vida','auto','hogar','salud','rc_general','rc_profesional','multirriesgo_comercio','multirriesgo_industrial',
  'accidentes','decesos','viaje','transporte','agricultura','ciberseguridad','otros'
].map((value) => `<option value="${value}">${value}</option>`).join('');
const dom = new JSDOM(`<!doctype html><body>
  <form id="filters"><select name="act" data-core-select data-core-select-engine="native"><option value="">Todos</option><option value="1">Activas</option><option value="0">Inactivas</option></select>
    <select name="prod" data-core-select data-core-select-search="true">${productOptions}</select></form>
</body>`, { runScripts: 'dangerously', pretendToBeVisual: true, url: 'http://localhost/' });

const { window } = dom;
window.csPost = (url, data, callback) => { window.lastCiaPost = { url, data }; callback({ ok: true }); };
window.csReload = () => {};
window.csConfirm = () => {};
window.eval(fs.readFileSync(path.join(root, 'assets/js/core-select.js'), 'utf8'));
window.eval(script[1]);

function assert(condition, message) {
  if (!condition) throw new Error(message);
  process.stdout.write(`[PASS] ${message}\n`);
}

(async () => {
  await window.CoreSelect.mount(window.document.body);
  const status = window.document.querySelector('[name="act"]');
  const product = window.document.querySelector('[name="prod"]');
  assert(window.CoreSelect.engineFor(status) === 'native', 'El enum de estado conserva motor nativo.');
  assert(window.CoreSelect.engineFor(product) === 'pines', 'El catálogo de productos monta PineUI buscable sobre el select fuente.');
  window.CoreSelect.setValue(status, '0');
  window.CoreSelect.setValue(product, 'auto');
  const params = new window.FormData(window.document.getElementById('filters'));
  assert(params.get('act') === '0' && params.get('prod') === 'auto', 'CoreSelect conserva filtros y serialización GET.');

  const page = window.csCiaPage();
  page.openNew();
  assert(page.modal && page.form.is_active === true && Array.isArray(page.form.products_arr), 'Alta mantiene valores por defecto del formulario.');
  page.form.name = 'Aseguradora Nueva';
  page.form.cif = 'X1234567';
  page.form.products_arr = ['auto', 'hogar'];
  page.form.is_active = false;
  page.save();
  assert(window.lastCiaPost.url.includes('action=cia_save'), 'Alta conserva la acción cia_save.');
  assert(window.lastCiaPost.data.products.join(',') === 'auto,hogar' && window.lastCiaPost.data.is_active === 0, 'Payload conserva productos seleccionados y booleano activo.');
  assert(page.modal === false && !('products_arr' in window.lastCiaPost.data), 'El éxito cierra el modal y mantiene el nombre products de la acción.');

  page.openEdit({ id: 31, name: 'Mutua Ejemplo', products: '["vida"]', is_active: 1, npol: 12, prima: 2400 });
  assert(page.form.id === 31 && page.form.products_arr.join(',') === 'vida' && page.form.is_active, 'Edición rehidrata ID, catálogo y estado desde el registro.');
})().catch((error) => {
  process.stderr.write(`${error.stack || error}\n`);
  process.exitCode = 1;
});
