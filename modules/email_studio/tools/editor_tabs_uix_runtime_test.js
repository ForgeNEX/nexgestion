const assert = require('node:assert/strict');
const { execFileSync } = require('node:child_process');
const fs = require('node:fs');
const path = require('node:path');
const { JSDOM } = require('jsdom');

const root = path.resolve(__dirname, '../../..');
const view = fs.readFileSync(path.join(__dirname, '../views/panel.php'), 'utf8');
const start = view.indexOf('<div id="es-guide-editor-tabs"');
const end = view.indexOf('</div>', start);
assert.ok(start >= 0 && end > start, 'Se encuentra la barra real de tabs del editor.');
const helperPath = path.join(root, 'helpers.php').replace(/\\/g, '/');
const tabMarkup = execFileSync('php', ['-r', `require ${JSON.stringify(helperPath)}; ?>${view.slice(start, end + 6)}`], { encoding: 'utf8' });

const tabValues = ['select', 'design', 'blocks', 'edit'];
for (const value of tabValues) {
  assert.ok(view.includes(`data-core-pines-tab-trigger="1" data-editor-tab="${value}"`), `El tab ${value} declara el hook CorePines.`);
  assert.ok(view.includes(`id="es-editor-panel-${value}"`) && view.includes(`data-editor-panel="${value}"`), `El panel ${value} declara una identidad estable.`);
}
assert.ok(view.includes('data-core-pines-tabs="1" data-core-pines-tabs-variant="line"') && view.includes('role="tablist" aria-label="Herramientas del editor"'), 'La raíz persistente contiene CorePines Tabs y la barra expone tablist accesible.');
assert.ok(view.includes('role="tabpanel"') && view.includes('data-core-pines-tabs-panel="1"'), 'Los paneles exponen semántica y contrato CorePines.');
assert.ok(view.includes('x-effect="window.CorePines && window.CorePines.activateTab(') && view.includes('<template x-if="editorTab ==='), 'Alpine sincroniza cambios programáticos con CorePines y conserva el montaje condicional.');

const renderedViewScript = view.match(/<script data-fragment-script="email-studio-panel">([\s\S]*?)<\/script>/);
assert.ok(renderedViewScript, 'Se encuentra el factory Alpine real del panel.');
const viewScript = renderedViewScript[1]
  .replace('<?php echo $customFormatsJson; ?>', '[]')
  .replace('<?php echo $editTemplateJson; ?>', 'null');

const panels = tabValues.map((value, index) => `
  <section id="es-editor-panel-${value}" data-editor-panel="${value}" role="tabpanel"
    aria-labelledby="es-editor-tab-${value}" data-core-pines-tabs-panel="1"${value === 'design' ? '' : ' hidden'}
    tabindex="0">${value}</section>`).join('');
const dom = new JSDOM(`<!doctype html><body><div id="es-root" x-data="emailStudio()" x-init="step = 'editor'"><div id="es-tabs-root" data-core-pines-tabs="1" data-core-pines-tabs-variant="line" x-effect="window.CorePines && window.CorePines.activateTab(Array.from($el.querySelectorAll('[data-editor-tab]')).find(tab => tab.dataset.editorTab === editorTab))" class="core-pines-tabs">${tabMarkup}${panels}</div></div></body>`, {
  runScripts: 'outside-only',
  pretendToBeVisual: true,
  url: 'http://localhost/'
});
const { window } = dom;
window.crmAlpineFactory = () => {};
window.eval(viewScript);
window.eval(fs.readFileSync(path.join(root, 'assets/js/core-pines.js'), 'utf8'));
window.eval(fs.readFileSync(path.join(root, 'assets/vendor/alpine/alpine.min.js'), 'utf8'));

const tick = () => new Promise((resolve) => setTimeout(resolve, 0));

(async () => {
  const rootElement = window.document.getElementById('es-root');
  window.CorePines.mountTabs(rootElement);
  await tick();
  const component = window.Alpine.$data(rootElement);
  const triggers = Array.from(rootElement.querySelectorAll('[data-editor-tab]'));
  const getPanel = (value) => rootElement.querySelector(`[data-editor-panel="${value}"]`);

  assert.equal(component.editorTab, 'design');
  assert.equal(triggers.length, 4);
  assert.equal(triggers.filter((trigger) => trigger.getAttribute('aria-selected') === 'true').length, 1);
  assert.equal(getPanel('select').hidden, true);
  assert.equal(getPanel('design').hidden, false);

  triggers[0].click();
  await tick();
  assert.equal(component.editorTab, 'select', 'El click conserva la escritura Alpine de editorTab.');
  assert.equal(triggers[0].getAttribute('aria-selected'), 'true');
  assert.equal(triggers[0].tabIndex, 0);
  assert.equal(getPanel('select').hidden, false);
  assert.equal(getPanel('design').hidden, true);

  triggers[0].dispatchEvent(new window.KeyboardEvent('keydown', { key: 'ArrowRight', bubbles: true }));
  assert.equal(window.document.activeElement, triggers[1], 'CorePines conserva la navegación de tabs por teclado.');
  assert.equal(component.editorTab, 'select', 'Las flechas mueven el foco sin cambiar el panel hasta activar el tab.');
  triggers[1].click();
  await tick();
  assert.equal(component.editorTab, 'design');
  assert.equal(getPanel('design').hidden, false);

  component.editorTab = 'select';
  await tick();
  assert.equal(triggers[0].getAttribute('aria-selected'), 'true', 'Un cambio programático de editorTab sincroniza la semántica CorePines.');
  assert.equal(triggers[0].classList.contains('is-active'), true, 'Un cambio programático de editorTab sincroniza el estado visual CorePines.');
  assert.equal(getPanel('select').hidden, false, 'Un cambio programático de editorTab sincroniza visibilidad del panel.');

  process.stdout.write('OK: los tabs del editor consumen CorePines y conservan Alpine, paneles y teclado.\n');
  dom.window.close();
})().catch((error) => {
  dom.window.close();
  process.stderr.write(`${error.stack || error}\n`);
  process.exitCode = 1;
});
