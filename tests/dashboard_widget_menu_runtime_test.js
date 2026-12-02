const assert = require('assert');
const fs = require('fs');
const vm = require('vm');
const { JSDOM } = require('jsdom');

const dom = new JSDOM(`<!doctype html><html><body>
  <main id="main-content">
    <div id="dashboard-layout">
      <article data-layout-item="leads">
        <div data-dashboard-widget-menu>
          <button type="button" data-dashboard-widget-menu-trigger aria-expanded="false">Filtrar</button>
          <div data-dashboard-widget-menu-panel hidden>
            <select data-dashboard-widget-menu-field><option value="always" selected>Siempre</option><option value="7d">7 días</option></select>
            <button type="button" data-dashboard-widget-menu-clear>Limpiar</button>
          </div>
        </div>
      </article>
    </div>
  </main>
  <button id="outside">Fuera</button>
</body></html>`, { url: 'https://crm.test/' });

const { window } = dom;
window.requestAnimationFrame = () => 1;
window.cancelAnimationFrame = () => {};
const sandbox = {
  window,
  document: window.document,
  Element: window.Element,
  Event: window.Event,
  CustomEvent: window.CustomEvent,
  URLSearchParams,
  console,
  setTimeout,
  clearTimeout,
};
vm.runInNewContext(fs.readFileSync('assets/js/core-dashboard-grid.js', 'utf8'), sandbox);

const instance = window.CoreDashboardGrid.mountSelection({
  containerId: 'dashboard-layout',
  scope: 'dashboard_test',
  defaultVisibleIds: ['leads'],
});
assert(instance, 'El Dashboard monta el runtime de selección.');

const trigger = window.document.querySelector('[data-dashboard-widget-menu-trigger]');
const panel = window.document.querySelector('[data-dashboard-widget-menu-panel]');
const select = window.document.querySelector('[data-dashboard-widget-menu-field]');
const clear = window.document.querySelector('[data-dashboard-widget-menu-clear]');
trigger.click();
assert.strictEqual(panel.hidden, false, 'El trigger abre el menú del widget.');
assert.strictEqual(trigger.getAttribute('aria-expanded'), 'true', 'El trigger publica su estado expandido.');

window.document.getElementById('outside').dispatchEvent(new window.MouseEvent('pointerdown', { bubbles: true }));
assert.strictEqual(panel.hidden, true, 'Un clic fuera cierra el menú de widget.');

trigger.click();
trigger.focus();
window.document.dispatchEvent(new window.KeyboardEvent('keydown', { key: 'Escape', bubbles: true }));
assert.strictEqual(panel.hidden, true, 'Escape cierra el menú de widget.');
assert.strictEqual(window.document.activeElement, trigger, 'Escape devuelve el foco al trigger.');

trigger.click();
select.value = '7d';
clear.click();
assert.strictEqual(select.value, 'always', 'Limpiar restaura el valor por defecto de los campos declarados.');
assert.strictEqual(panel.hidden, true, 'Limpiar cierra el menú para no dejar controles abiertos.');

instance.destroy();
console.log('OK Dashboard widget menu: clic fuera, Escape, limpiar y cleanup');
