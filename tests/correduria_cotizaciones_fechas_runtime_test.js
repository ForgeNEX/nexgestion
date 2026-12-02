const fs = require('fs');
const path = require('path');
const { JSDOM } = require('jsdom');

const root = path.resolve(__dirname, '..');
const dom = new JSDOM(`<!doctype html><body>
  <form id="filters" hx-get="router.php?view=correduria_cotizaciones&partial=table" hx-target="#cs-cot-region" hx-swap="outerHTML" hx-trigger="submit, change, input changed delay:350ms from:find input[name=q]">
    <input type="hidden" name="view" value="correduria_cotizaciones">
    <input type="hidden" name="partial" value="table">
    <input id="cs-cot-created-from" type="date" name="fd" value="2026-02-01" title="Creada desde" data-core-datepicker-placeholder="Creada desde" class="ui-field">
    <input id="cs-cot-created-through" type="date" name="fh" value="2026-02-28" title="Creada hasta" data-core-datepicker-placeholder="Creada hasta" class="ui-field">
  </form>
  <div id="cs-cot-region"></div>
</body>`, { runScripts: 'dangerously', pretendToBeVisual: true, url: 'http://localhost/' });

const { window } = dom;
window.eval(fs.readFileSync(path.join(root, 'assets/js/core-datepicker.js'), 'utf8'));

function assert(condition, message) {
  if (!condition) throw new Error(message);
  process.stdout.write(`[PASS] ${message}\n`);
}

(async () => {
  const form = window.document.getElementById('filters');
  await window.CoreDatepicker.mount(form);
  const from = form.elements.fd;
  const through = form.elements.fh;
  assert(from.type === 'text' && through.type === 'text', 'CoreDatepicker auto-monta los input[type=date] del fragmento.');
  assert(from.dataset.coreDatepicker === '1' && through.dataset.coreDatepicker === '1', 'Los dos límites quedan bajo lifecycle público de CoreDatepicker.');
  assert(from.value === '2026-02-01' && through.value === '2026-02-28', 'El auto-mount preserva los valores ISO actuales.');

  from.value = '2026-03-01';
  through.value = '2026-03-31';
  const params = new window.URLSearchParams(new window.FormData(form));
  assert(params.get('fd') === '2026-03-01' && params.get('fh') === '2026-03-31', 'El rango nuevo conserva nombres y serialización GET fd/fh.');
  assert(form.getAttribute('hx-get').includes('partial=table') && form.getAttribute('hx-target') === '#cs-cot-region' && form.getAttribute('hx-swap') === 'outerHTML', 'El cambio de rango mantiene el destino HTMX del listado.');
})().catch((error) => {
  process.stderr.write(`${error.stack || error}\n`);
  process.exitCode = 1;
});
