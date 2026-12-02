const assert = require('assert');
const fs = require('fs');
const path = require('path');
const { JSDOM } = require('jsdom');

const root = path.resolve(__dirname, '..');
const view = fs.readFileSync(path.join(root, 'modules/correduria_seguros/views/dashboard.php'), 'utf8');
const fragmentScript = view.match(/<script data-fragment-script="cs-dashboard">([\s\S]*?)<\/script>/);
assert(fragmentScript, 'Dashboard debe delimitar el script de su fragmento.');

const metricIds = ['clientes', 'polizas', 'prima', 'comisiones', 'siniestros', 'renovaciones'];
const html = metricIds.map((id) =>
  `<article data-core-kpi-card-id="${id}"><p data-core-kpi-card-region="value">initial-${id}</p></article>`
).join('');
const dom = new JSDOM(`<!doctype html><html><body><div id="cs-dashboard">${html}</div></body></html>`, { runScripts: 'outside-only' });
const { window } = dom;
let nextTimerId = 1;
const timers = new Map();
const clearedTimers = [];
window.setInterval = (callback, delay) => {
  const id = nextTimerId++;
  timers.set(id, { callback, delay });
  return id;
};
window.clearInterval = (id) => {
  clearedTimers.push(id);
  timers.delete(id);
};
let fetchRequest = null;
window.fetch = (url, options) => {
  fetchRequest = { url, options };
  return Promise.resolve({ json: () => Promise.resolve({
    ok: true,
    kpis: {
      clientes: '10',
      polizas: '20',
      prima: '30,00 €',
      comisiones: '40,00 €',
      siniestros: '5',
      renovaciones: '6'
    }
  }) });
};

window.eval(fragmentScript[1]);
assert.strictEqual(timers.size, 1, 'El dashboard instala un único refresco periódico.');
assert.strictEqual([...timers.values()][0].delay, 60000, 'Se mantiene el intervalo de 60 segundos.');

async function main() {
  [...timers.values()][0].callback();
  await new Promise((resolve) => setImmediate(resolve));
  assert.deepStrictEqual(JSON.parse(JSON.stringify(fetchRequest)), {
    url: 'router.php?view=correduria_dashboard&action=dashboard_data',
    options: { headers: { Accept: 'application/json' } }
  }, 'El refresco mantiene endpoint y cabecera JSON.');
  const expected = ['10', '20', '30,00 €', '40,00 €', '5', '6'];
  metricIds.forEach((id, index) => {
    const value = window.document.querySelector(`[data-core-kpi-card-id="${id}"] [data-core-kpi-card-region="value"]`);
    assert.strictEqual(value.textContent, expected[index], `Actualiza la métrica ${id} dentro de CoreKpiCard.`);
  });

  const previousTimer = [...timers.keys()][0];
  window.eval(fragmentScript[1]);
  assert(clearedTimers.includes(previousTimer), 'La re-ejecución del fragmento reemplaza el timer previo.');
  assert.strictEqual(timers.size, 1, 'El remount HTMX no duplica el timer.');

  window.document.getElementById('cs-dashboard').remove();
  [...timers.values()][0].callback();
  assert.strictEqual(timers.size, 0, 'El timer se libera al retirar el dashboard.');
  console.log('correduria_dashboard_runtime_test: OK');
}

main().catch((error) => {
  console.error(error);
  process.exitCode = 1;
});
