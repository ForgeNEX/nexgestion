const fs = require('fs');
const path = require('path');
const { JSDOM } = require('jsdom');

const root = path.resolve(__dirname, '..');
const dom = new JSDOM(`<!doctype html><body>
  <form id="module-form">
    <div data-core-entity-select data-core-entity-target="client" data-core-entity-name="client_id"></div>
  </form>
</body>`, { runScripts: 'dangerously', pretendToBeVisual: true, url: 'https://tenant.test/admin.php' });
const { window } = dom;
const requests = [];
window.fetch = (url, options) => {
  requests.push({ url, options });
  return Promise.resolve({ ok: true, json: () => Promise.resolve({ ok: true, results: [{ entity_type: 'client', id: 12, label: 'Acme Talleres', secondary: 'acme@example.test' }] }) });
};
window.eval(fs.readFileSync(path.join(root, 'assets/js/core-entity-select.js'), 'utf8'));

function assert(condition, message) {
  if (!condition) throw new Error(message);
  process.stdout.write(`[PASS] ${message}\n`);
}

(async () => {
  await window.CoreEntitySelect.mount(window.document);
  const select = window.document.querySelector('[data-core-entity-select]');
  const input = select.querySelector('[data-core-entity-select-search]');
  assert(!!input && !!select.querySelector('[data-core-entity-select-value]'), 'La primitive crea input buscable y campo oculto enviable.');

  input.value = 'A';
  input.dispatchEvent(new window.Event('input', { bubbles: true }));
  await new Promise((resolve) => window.setTimeout(resolve, 220));
  assert(requests.length === 0, 'La primitive no enumera entidades antes de dos caracteres.');

  input.value = 'Ac';
  input.dispatchEvent(new window.Event('input', { bubbles: true }));
  await new Promise((resolve) => window.setTimeout(resolve, 220));
  assert(requests.length === 1 && new URL(requests[0].url).searchParams.get('target') === 'client', 'La primitive consulta sólo el target declarado en el bridge core.');
  assert(requests[0].options.credentials === 'same-origin' && !Object.prototype.hasOwnProperty.call(requests[0].options.headers, 'Authorization'), 'La primitive usa sesión same-origin sin enviar Bearer.');

  select.querySelector('[role="option"]').click();
  assert(new window.FormData(window.document.getElementById('module-form')).get('client_id') === '12', 'La selección persiste sólo el ID en FormData.');
  assert(select.textContent.includes('Acme Talleres') && !select.innerHTML.includes('<script'), 'La identidad remota se renderiza mediante nodos de texto seguros.');
})().catch((error) => {
  process.stderr.write(`${error.stack || error}\n`);
  process.exitCode = 1;
});
