const assert = require('node:assert/strict');
const { execFileSync } = require('node:child_process');
const fs = require('node:fs');
const path = require('node:path');
const { JSDOM } = require('jsdom');

const root = path.resolve(__dirname, '../../..');
const moduleRoot = path.resolve(__dirname, '..');
const view = fs.readFileSync(path.join(moduleRoot, 'views/panel.php'), 'utf8');

function assertContract(condition, message) {
  assert.ok(condition, message);
  process.stdout.write(`[PASS] ${message}\n`);
}

const sectionStart = view.indexOf('<!-- SELECTION TAB -->');
const sectionEnd = view.indexOf('<!-- DESIGN TAB -->', sectionStart);
assertContract(sectionStart >= 0 && sectionEnd > sectionStart, 'Se encuentra la rama de imagen dentro de la pestaña real.');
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
  <div id="es-root" x-data="emailStudio()" x-init="step = 'editor'; editorTab = 'select'; sel.active = true; sel.type = 'image'">${markup}</div>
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
  const hrefField = window.document.getElementById('es-image-href');
  const altField = window.document.getElementById('es-image-alt');
  const uploadField = window.document.querySelector('#es-root input[type="file"][accept="image/*"]');
  const rangeFields = Array.from(window.document.querySelectorAll('#es-root input[type="range"]'));

  assertContract(hrefField.labels.length === 1 && hrefField.classList.contains('ui-field'), 'La URL clicable tiene label y CoreField text.');
  assertContract(altField.labels.length === 1 && altField.classList.contains('ui-field'), 'El texto alternativo tiene label y CoreField text.');
  assertContract(uploadField.classList.contains('hidden') && !uploadField.hasAttribute('data-core-filepond') && uploadField.accept === 'image/*', 'El input oculto sigue siendo la fuente del editor que incrusta imágenes, sin pasar a FilePond.');
  assertContract(uploadField.closest('label').textContent.includes('Subir / cambiar foto') && rangeFields.some((field) => field.min === '20' && field.max === '100') && rangeFields.some((field) => field.min === '0' && field.max === '32'), 'Se conservan el trigger de reemplazo y límites de los sliders.');

  const previewImage = window.document.createElement('img');
  previewImage.setAttribute('src', 'data:image/png;base64,b2xk');
  previewImage.setAttribute('alt', 'Imagen anterior');
  previewImage.setAttribute('width', '640');
  previewImage.setAttribute('height', '320');
  const previewLink = window.document.createElement('a');
  previewLink.setAttribute('href', 'https://example.test/old');
  previewLink.append(previewImage);
  window.document.body.append(previewLink);
  component.previewDoc = () => window.document;
  component.selectEl(previewImage);
  await tick();
  assertContract(component.sel.imgHref === 'https://example.test/old' && component.sel.alt === 'Imagen anterior', 'selectEl conserva el vínculo y alt del elemento seleccionado.');

  hrefField.value = 'https://example.test/new?source=email';
  hrefField.dispatchEvent(new window.Event('input', { bubbles: true }));
  altField.value = 'Vista previa del producto';
  altField.dispatchEvent(new window.Event('input', { bubbles: true }));
  await tick();
  assertContract(component.sel.imgHref === 'https://example.test/new?source=email' && previewLink.getAttribute('href') === component.sel.imgHref, 'La URL conserva su binding y actualiza el enlace del preview.');
  assertContract(component.sel.alt === 'Vista previa del producto' && previewImage.getAttribute('alt') === component.sel.alt, 'El alt conserva su binding y actualiza el preview.');

  const file = new window.File(['fake-image'], 'nuevo.png', { type: 'image/png' });
  Object.defineProperty(uploadField, 'files', { configurable: true, value: [file] });
  let receivedUpload = null;
  let syncCount = 0;
  component.fileToDataUrl = (receivedFile, maxWidth) => {
    receivedUpload = { file: receivedFile, maxWidth };
    return Promise.resolve('data:image/png;base64,bmV3');
  };
  component.scheduleSync = () => { syncCount += 1; };
  component.adjustIframeHeight = () => {};
  uploadField.dispatchEvent(new window.Event('change', { bubbles: true }));
  await tick();
  await tick();

  assertContract(receivedUpload.file.name === 'nuevo.png' && receivedUpload.maxWidth === 1200, 'El cambio de archivo sigue usando la compresión cliente de 1200px.');
  assertContract(previewImage.getAttribute('src') === 'data:image/png;base64,bmV3' && component.sel.imgSrc === previewImage.getAttribute('src'), 'La imagen convertida reemplaza src y estado del editor.');
  assertContract(!previewImage.hasAttribute('width') && !previewImage.hasAttribute('height') && syncCount === 1, 'El reemplazo conserva limpieza dimensional y sincronización del preview.');

  process.stdout.write('OK: la rama de imagen usa CoreField y conserva URL, alt y carga embebida.\n');
  dom.window.close();
})().catch((error) => {
  dom.window.close();
  process.stderr.write(`${error.stack || error}\n`);
  process.exitCode = 1;
});
