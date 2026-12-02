const assert = require('node:assert/strict');
const { execFileSync } = require('node:child_process');
const fs = require('node:fs');
const path = require('node:path');
const { JSDOM } = require('jsdom');

const root = path.resolve(__dirname, '../../..');
const moduleRoot = path.resolve(__dirname, '..');
const view = fs.readFileSync(path.join(moduleRoot, 'views/panel.php'), 'utf8');
const manifest = JSON.parse(fs.readFileSync(path.join(moduleRoot, 'manifest.json'), 'utf8'));

function assertContract(condition, message) {
  assert.ok(condition, message);
  process.stdout.write(`[PASS] ${message}\n`);
}

const sectionStart = view.indexOf('<!-- Brand Name -->');
const sectionEnd = view.indexOf('<!-- Section B: Email Content -->', sectionStart);
assertContract(sectionStart >= 0 && sectionEnd > sectionStart, 'Se encuentra el fragmento real de nombre de marca y paleta.');
const section = view.slice(sectionStart, sectionEnd);
const helperPath = path.join(root, 'helpers.php').replace(/\\/g, '/');
const markup = execFileSync('php', ['-r', `require ${JSON.stringify(helperPath)}; ?>${section}`], { encoding: 'utf8' });

const renderedViewScript = view.match(/<script data-fragment-script="email-studio-panel">([\s\S]*?)<\/script>/);
assertContract(!!renderedViewScript, 'Se extrae el factory Alpine de la vista real.');
const viewScript = renderedViewScript[1]
  .replace('<?php echo $customFormatsJson; ?>', '[]')
  .replace('<?php echo $editTemplateJson; ?>', 'null');
assertContract(!viewScript.includes('<?php'), 'El factory de prueba no conserva interpolaciones PHP sin resolver.');

const dom = new JSDOM(`<!doctype html><body>
  <div id="es-root" x-data="emailStudio()" x-init="step = 'form'">${markup}</div>
</body>`, {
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
  const component = window.Alpine.$data(window.document.getElementById('es-root'));
  const brandName = window.document.getElementById('es-brand-name');
  const colorPicker = window.document.querySelector('#es-root input[type="color"]');
  const hexField = window.document.querySelector('#es-root input[aria-label^="Código hexadecimal"]');
  const colorName = window.document.querySelector('#es-root input[aria-label^="Nombre del color"]');

  assertContract(brandName.labels.length === 1, 'El nombre de marca tiene label asociado.');
  assertContract(brandName.classList.contains('ui-field') && brandName.classList.contains('ui-field--sm'), 'El nombre de marca consume CoreField text compacto.');
  assertContract(colorPicker.classList.contains('ui-field') && colorPicker.classList.contains('p-0.5'), 'El selector nativo consume CoreField color con el marco compacto.');
  assertContract(hexField.classList.contains('ui-field--mono') && hexField.classList.contains('w-24'), 'El código hexadecimal conserva anchura y familia mono mediante los ejes CoreField.');
  assertContract(colorName.classList.contains('ui-field') && colorName.classList.contains('flex-1'), 'El nombre del color conserva su expansión flex con CoreField.');

  brandName.value = 'Taller Norte';
  brandName.dispatchEvent(new window.Event('input', { bubbles: true }));
  hexField.value = '#123456';
  hexField.dispatchEvent(new window.Event('input', { bubbles: true }));
  colorName.value = 'Acento';
  colorName.dispatchEvent(new window.Event('input', { bubbles: true }));
  await tick();
  assertContract(component.brand.name === 'Taller Norte', 'Alpine conserva el binding del nombre de marca.');
  assertContract(component.brand.colors[0].hex === '#123456' && component.brand.colors[0].name === 'Acento', 'Alpine conserva validación y bindings de la paleta.');

  component.currentFormat = () => ({ custom: false });
  const payload = component.buildFormData();
  assertContract(payload.get('brand_name') === 'Taller Norte', 'buildFormData serializa el nombre con la clave existente.');
  assertContract(JSON.parse(payload.get('colors'))[0].hex === '#123456', 'buildFormData conserva la paleta JSON enviada al action.');
  assertContract(manifest.actions.find((item) => item.id === 'generate').permission === 'email_studio_panel.crear', 'No cambia el permiso de generación.');
  process.stdout.write('OK: los campos de marca y paleta usan CoreField sin cambiar bindings ni payload.\n');
  dom.window.close();
})().catch((error) => {
  dom.window.close();
  process.stderr.write(`${error.stack || error}\n`);
  process.exitCode = 1;
});
