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

const sectionStart = view.indexOf('<!-- SECCIÓN — siempre visible cuando hay selección -->');
const sectionEnd = view.indexOf('<!-- Mover / duplicar / eliminar -->', sectionStart);
assertContract(sectionStart >= 0 && sectionEnd > sectionStart, 'Se encuentra el bloque compartido del fondo de sección.');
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
  <div id="es-root" x-data="emailStudio()" x-init="step = 'editor'; editorTab = 'select'; sel.active = true; sel.type = 'text'">${markup}</div>
</body>`, {
  runScripts: 'outside-only',
  pretendToBeVisual: true,
  url: 'http://localhost/'
});
const { window } = dom;
window.crmAlpineFactory = () => {};
window.eval(viewScript);
window.eval(fs.readFileSync(path.join(root, 'assets/js/core-select.js'), 'utf8'));
window.eval(fs.readFileSync(path.join(root, 'assets/vendor/alpine/alpine.min.js'), 'utf8'));

const tick = () => new Promise((resolve) => setTimeout(resolve, 0));

(async () => {
  await tick();
  const component = window.Alpine.$data(window.document.getElementById('es-root'));
  const rootElement = window.document.getElementById('es-root');
  const radios = Array.from(window.document.querySelectorAll('#es-root input[type="radio"]'));
  const colorRadio = radios.find((radio) => radio.value === 'color');
  const imageRadio = radios.find((radio) => radio.value === 'image');
  const colorLabel = colorRadio.closest('label');
  const imageLabel = imageRadio.closest('label');
  const colorPicker = window.document.querySelector('#es-root input[type="color"]');
  const imageUrl = window.document.getElementById('es-section-bg-image-url');
  const position = window.document.getElementById('es-section-bg-position');
  const size = window.document.getElementById('es-section-bg-size');
  const repeat = window.document.getElementById('es-section-bg-repeat');
  const upload = window.document.querySelector('#es-root input[type="file"]');
  const ranges = Array.from(window.document.querySelectorAll('#es-root input[type="range"]'));
  const nativeSelects = [position, size];

  window.CoreSelect.mount(rootElement);

  assertContract(colorLabel.classList.contains('ui-selectable') && imageLabel.classList.contains('ui-selectable'), 'Ambos modos de fondo consumen CoreSelectable.');
  assertContract(colorLabel.dataset.selected === 'true' && !imageLabel.hasAttribute('data-selected'), 'CoreSelectable refleja el estado inicial de los radios Alpine.');
  assertContract(radios.every((radio) => radio.name === 'es-bg-section-type' && radio.classList.contains('sr-only') && !radio.classList.contains('hidden')), 'Los radios siguen siendo nativos, agrupados y alcanzables por teclado.');
  assertContract(colorRadio.labels.length === 1 && imageRadio.labels.length === 1, 'Cada radio conserva una etiqueta accesible.');
  assertContract(colorPicker.classList.contains('ui-field') && colorPicker.classList.contains('ui-field--sm'), 'El selector sólido adopta CoreField color compacto.');
  assertContract(imageUrl.labels.length === 1 && imageUrl.classList.contains('ui-field') && imageUrl.classList.contains('ui-field--sm'), 'La URL de fondo tiene label asociado y CoreField text compacto.');
  assertContract(position.labels.length === 1 && size.labels.length === 1 && position.classList.contains('ui-field') && size.classList.contains('ui-field'), 'Posición y tamaño conservan sus labels y adoptan CoreField select.');
  assertContract(nativeSelects.every((select) => select.matches('[data-core-select][data-core-select-engine="native"][data-core-select-mounted="1"]') && window.CoreSelect.engineFor(select) === 'native'), 'CoreSelect monta ambos catálogos cortos sobre sus nodos nativos sin reemplazarlos.');
  assertContract(repeat.labels.length === 1 && repeat.classList.contains('ui-field--choice'), 'Repetir imagen adopta CoreField choice sin perder su label.');
  assertContract(upload.classList.contains('hidden') && !upload.hasAttribute('data-core-filepond') && ranges.length === 2 && ranges.every((field) => field.min === '0' && field.max === '80'), 'La carga local y ambos límites de padding permanecen sin cambios.');

  const row = window.document.createElement('tr');
  const cell = window.document.createElement('td');
  cell.style.backgroundColor = '#ffffff';
  cell.style.padding = '24px 40px';
  cell.textContent = 'Contenido';
  row.append(cell);
  window.document.body.append(row);
  component.previewDoc = () => window.document;
  component.scheduleSync = () => {};
  component.adjustIframeHeight = () => {};
  component.selectEl(cell);
  await tick();
  assertContract(component.sel.type === 'section' && component.sel.bgSectionType === 'color', 'selectEl hidrata el modo y color desde la fila del preview.');

  imageRadio.click();
  await tick();
  assertContract(component.sel.bgSectionType === 'image' && imageLabel.dataset.selected === 'true' && !colorLabel.hasAttribute('data-selected'), 'El modo Imagen actualiza Alpine y el estado CoreSelectable.');

  imageUrl.value = 'https://example.test/fondo.jpg';
  imageUrl.dispatchEvent(new window.Event('input', { bubbles: true }));
  position.value = 'top center';
  position.dispatchEvent(new window.Event('change', { bubbles: true }));
  size.value = 'contain';
  size.dispatchEvent(new window.Event('change', { bubbles: true }));
  repeat.checked = true;
  repeat.dispatchEvent(new window.Event('change', { bubbles: true }));
  await tick();
  await tick();
  assertContract(cell.style.backgroundImage.includes('https://example.test/fondo.jpg') && cell.getAttribute('background') === component.sel.bgSectionImage, 'La URL conserva el fondo CSS y el atributo Outlook en el preview.');
  assertContract(component.sel.bgSectionPos === 'top center' && component.sel.bgSectionSize === 'contain' && component.sel.bgSectionRepeat && cell.style.backgroundSize === 'contain' && cell.style.backgroundRepeat === 'repeat', 'Posición, tamaño y repetición mantienen sus bindings y efectos visuales.');

  colorRadio.click();
  await tick();
  colorPicker.value = '#123456';
  colorPicker.dispatchEvent(new window.Event('input', { bubbles: true }));
  await tick();
  assertContract(component.sel.bgSectionType === 'color' && colorLabel.dataset.selected === 'true' && component.sel.bgSection === '#123456', 'El modo Color y su valor sincronizan Alpine/CoreSelectable.');
  assertContract(cell.style.backgroundColor === 'rgb(18, 52, 86)' && cell.style.backgroundImage === '' && !cell.hasAttribute('background'), 'El color sólido conserva la limpieza de imagen y la actualización del preview.');

  process.stdout.write('OK: el fondo de sección usa CoreSelectable/CoreField y conserva preview, bindings y límites.\n');
  dom.window.close();
})().catch((error) => {
  dom.window.close();
  process.stderr.write(`${error.stack || error}\n`);
  process.exitCode = 1;
});
