const assert = require('assert');
const fs = require('fs');
const path = require('path');
const { JSDOM } = require('jsdom');

const root = path.resolve(__dirname, '..');
const compiledCss = fs.readFileSync(path.join(root, 'assets/css/compiled.css'), 'utf8');
const corePinesCss = fs.readFileSync(path.join(root, 'assets/css/core-pines.css'), 'utf8');
const corePinesJs = fs.readFileSync(path.join(root, 'assets/js/core-pines.js'), 'utf8');

const dom = new JSDOM(`<!doctype html><html><head>
  <style>${compiledCss}</style>
  <style>${corePinesCss}</style>
</head><body>
  <div id="tabs-modal">
    <div class="core-pines-tabs" data-core-pines-tabs="1" data-core-pines-tabs-variant="line">
      <div class="core-pines-tabs__list" role="tablist" aria-label="Secciones">
        <button id="tab-general" type="button" class="core-pines-tabs__trigger is-active" role="tab" aria-selected="true" aria-controls="panel-general" data-core-pines-tab-trigger="1">General</button>
        <button id="tab-economia" type="button" class="core-pines-tabs__trigger" role="tab" aria-selected="false" aria-controls="panel-economia" data-core-pines-tab-trigger="1">Comisiones</button>
      </div>
      <section id="panel-general" class="core-pines-tabs__panel grid" role="tabpanel" aria-labelledby="tab-general" data-core-pines-tabs-panel="1">
        General
        <div id="nested-tabs" data-core-pines-tabs="1">
          <button id="nested-tab-one" type="button" role="tab" aria-selected="true" aria-controls="nested-panel-one" data-core-pines-tab-trigger="1">Uno</button>
          <button id="nested-tab-two" type="button" role="tab" aria-selected="false" aria-controls="nested-panel-two" data-core-pines-tab-trigger="1">Dos</button>
          <section id="nested-panel-one" role="tabpanel" data-core-pines-tabs-panel="1">Anidado uno</section>
          <section id="nested-panel-two" role="tabpanel" data-core-pines-tabs-panel="1" hidden>Anidado dos</section>
        </div>
      </section>
      <section id="panel-economia" class="core-pines-tabs__panel grid" role="tabpanel" aria-labelledby="tab-economia" data-core-pines-tabs-panel="1" hidden>Economía</section>
    </div>
  </div>
</body></html>`, { runScripts: 'outside-only', pretendToBeVisual: true });

const { window } = dom;
window.eval(corePinesJs);
window.CorePines.mountTabs(window.document.getElementById('tabs-modal'));
assert.strictEqual(typeof window.CorePines.mountAll, 'function', 'CorePines expone el montaje global para fragmentos HTMX heredados.');

const directTabs = window.document.createElement('div');
directTabs.setAttribute('data-core-pines-tabs', '1');
directTabs.innerHTML = '<button type="button" aria-controls="direct-panel" aria-selected="true" data-core-pines-tab-trigger="1">Directo</button><section id="direct-panel" data-core-pines-tabs-panel="1">Panel</section>';
window.document.body.appendChild(directTabs);
window.CorePines.mountTabs(directTabs);
directTabs.querySelector('[data-core-pines-tab-trigger="1"]').click();
assert.strictEqual(directTabs.dataset.corePinesTabsBound, '1', 'CorePines monta una raíz de tabs recibida directamente como scope.');

const splitTabs = window.document.createElement('div');
splitTabs.setAttribute('data-core-pines-tabs', '1');
splitTabs.innerHTML = '<nav><button type="button" aria-controls="split-panel-one" aria-selected="true" data-core-pines-tab-trigger="1">Uno</button><button type="button" aria-controls="split-panel-two" aria-selected="false" data-core-pines-tab-trigger="1">Dos</button></nav><section id="split-panel-one" data-core-pines-tabs-panel="1">Panel uno</section><section id="split-panel-two" data-core-pines-tabs-panel="1" hidden>Panel dos</section>';
window.document.body.appendChild(splitTabs);
window.CorePines.mountTabs(splitTabs);
splitTabs.querySelectorAll('[data-core-pines-tab-trigger="1"]')[1].click();
assert.strictEqual(splitTabs.querySelector('#split-panel-one').hidden, true, 'CorePines oculta paneles cuando la navegación y los paneles están en hermanos.');
assert.strictEqual(splitTabs.querySelector('#split-panel-two').hidden, false, 'CorePines muestra el panel seleccionado aunque no esté dentro del nav.');

const generalTrigger = window.document.getElementById('tab-general');
const economyTrigger = window.document.getElementById('tab-economia');
const generalPanel = window.document.getElementById('panel-general');
const economyPanel = window.document.getElementById('panel-economia');
const nestedTrigger = window.document.getElementById('nested-tab-two');
const nestedOnePanel = window.document.getElementById('nested-panel-one');
const nestedTwoPanel = window.document.getElementById('nested-panel-two');

assert.strictEqual(
  window.getComputedStyle(economyPanel).display,
  'none',
  'Un panel CorePines con hidden debe permanecer oculto aunque use una utilidad display como grid.'
);

nestedTrigger.click();

assert.strictEqual(generalPanel.hidden, false, 'Activar una pestaña interna no debe ocultar el panel de la pestaña externa.');
assert.strictEqual(nestedOnePanel.hidden, true);
assert.strictEqual(nestedTwoPanel.hidden, false);

economyTrigger.click();

assert.strictEqual(generalTrigger.getAttribute('aria-selected'), 'false');
assert.strictEqual(economyTrigger.getAttribute('aria-selected'), 'true');
assert.strictEqual(generalTrigger.classList.contains('is-active'), false);
assert.strictEqual(economyTrigger.classList.contains('is-active'), true);
assert.strictEqual(generalPanel.hidden, true);
assert.strictEqual(economyPanel.hidden, false);
assert.strictEqual(window.getComputedStyle(generalPanel).display, 'none');
assert.notStrictEqual(window.getComputedStyle(economyPanel).display, 'none');

console.log('core_pines_tabs_runtime_test: OK');
