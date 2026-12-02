const assert = require('node:assert/strict');
const { execFileSync } = require('node:child_process');
const fs = require('node:fs');
const path = require('node:path');
const { JSDOM } = require('jsdom');

const root = path.resolve(__dirname, '../../..');
const view = fs.readFileSync(path.join(__dirname, '../views/panel.php'), 'utf8');
const start = view.indexOf('<!-- Preview toolbar -->');
const end = view.indexOf('<!-- Right: Actions Panel -->', start);
assert.ok(start >= 0 && end > start, 'Se encuentra la barra y el preview reales.');
const helperPath = path.join(root, 'helpers.php').replace(/\\/g, '/');
const markup = execFileSync('php', ['-r', `require ${JSON.stringify(helperPath)}; ?>${view.slice(start, end)}`], { encoding: 'utf8' });
const renderedViewScript = view.match(/<script data-fragment-script="email-studio-panel">([\s\S]*?)<\/script>/);
assert.ok(renderedViewScript, 'Se encuentra el factory Alpine real del panel.');
const viewScript = renderedViewScript[1]
  .replace('<?php echo $customFormatsJson; ?>', '[]')
  .replace('<?php echo $editTemplateJson; ?>', 'null');

const dom = new JSDOM(`<!doctype html><body><div id="es-root" x-data="emailStudio()" x-init="step = 'editor'">${markup}</div></body>`, {
  runScripts: 'outside-only',
  pretendToBeVisual: true,
  url: 'http://localhost/'
});
const { window } = dom;
window.crmAlpineFactory = () => {};
window.eval(viewScript);
window.eval(fs.readFileSync(path.join(root, 'assets/vendor/alpine/alpine.min.js'), 'utf8'));

const tick = () => new Promise((resolve) => setTimeout(resolve, 0));

(async () => {
  await tick();
  const rootElement = window.document.getElementById('es-root');
  const component = window.Alpine.$data(rootElement);
  const buttons = Array.from(window.document.querySelectorAll('#es-guide-preview [data-view-mode]'));
  const viewport = window.document.querySelector('#es-guide-preview').nextElementSibling.querySelector('div.transition-all');
  const iframe = window.document.getElementById('es-preview-frame');

  assert.equal(buttons.length, 3);
  assert.ok(buttons.every((button) => button.classList.contains('ui-btn') && button.classList.contains('ui-selectable--toggle')));
  assert.equal(buttons.filter((button) => button.getAttribute('aria-pressed') === 'true').length, 1);
  assert.equal(component.viewMode, 'desktop');
  assert.equal(viewport.style.width, '100%');
  assert.equal(viewport.style.maxWidth, '820px');
  assert.equal(iframe.getAttribute('sandbox'), 'allow-same-origin');

  for (const [index, mode, width, maxWidth] of [
    [1, 'tablet', '768px', '100%'],
    [2, 'mobile', '375px', '100%'],
    [0, 'desktop', '100%', '820px']
  ]) {
    buttons[index].click();
    await tick();
    assert.equal(component.viewMode, mode, `El modo ${mode} conserva el binding Alpine.`);
    assert.equal(buttons.filter((button) => button.getAttribute('aria-pressed') === 'true').length, 1);
    assert.equal(buttons[index].getAttribute('aria-pressed'), 'true');
    assert.equal(viewport.style.width, width, `El modo ${mode} mantiene el ancho del preview.`);
    assert.equal(viewport.style.maxWidth, maxWidth, `El modo ${mode} mantiene el límite del preview.`);
  }

  process.stdout.write('OK: los modos de viewport usan CoreButton/CoreSelectable y conservan dimensiones del preview.\n');
  dom.window.close();
})().catch((error) => {
  dom.window.close();
  process.stderr.write(`${error.stack || error}\n`);
  process.exitCode = 1;
});
