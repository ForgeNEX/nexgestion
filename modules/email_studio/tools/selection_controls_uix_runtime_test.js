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
assertContract(sectionStart >= 0 && sectionEnd > sectionStart, 'Se encuentra la pestaña de selección real del editor.');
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
window.eval(fs.readFileSync(path.join(root, 'assets/vendor/alpine/alpine.min.js'), 'utf8'));

const tick = () => new Promise((resolve) => setTimeout(resolve, 0));

(async () => {
  await tick();
  const component = window.Alpine.$data(window.document.getElementById('es-root'));
  const textField = window.document.getElementById('es-selection-text');
  const fontField = window.document.getElementById('es-selection-font');
  const colorField = window.document.getElementById('es-selection-color');
  const instructionField = window.document.getElementById('es-selection-ai-instruction');
  const alignmentGroup = window.document.querySelector('#es-root [aria-label="Alineación y énfasis del texto"]');
  const alignmentButtons = Array.from(alignmentGroup.querySelectorAll('button'));

  assertContract(textField.labels.length === 1 && textField.classList.contains('ui-field--area'), 'El textarea queda enlazado y adopta CoreField textarea.');
  assertContract(fontField.labels.length === 1 && fontField.classList.contains('ui-field') && fontField.classList.contains('ui-field--sm'), 'Fuente usa el select compacto CoreField nativo.');
  assertContract(colorField.labels.length === 1 && colorField.classList.contains('ui-field') && colorField.classList.contains('ui-field--sm'), 'Color usa CoreField color y conserva su altura.');
  assertContract(instructionField.labels.length === 1 && instructionField.classList.contains('ui-field'), 'La instrucción IA usa CoreField text compacto.');
  assertContract(alignmentGroup.getAttribute('role') === 'group' && alignmentButtons.length === 4, 'Alineación y negrita forman un grupo accesible de cuatro botones.');
  assertContract(alignmentButtons.every((button) => button.type === 'button' && button.classList.contains('ui-btn') && button.classList.contains('ui-selectable--toggle')), 'Cada acción consume CoreButton/CoreSelectable y no envía formularios.');

  let textApplied = 0;
  let fontApplied = 0;
  const stylesApplied = [];
  component.applySelText = () => { textApplied += 1; };
  component.applySelFont = () => { fontApplied += 1; };
  component.applySelStyle = (property, value) => { stylesApplied.push([property, value]); };

  textField.value = 'Texto editado';
  textField.dispatchEvent(new window.Event('input', { bubbles: true }));
  fontField.value = 'Georgia, serif';
  fontField.dispatchEvent(new window.Event('change', { bubbles: true }));
  colorField.value = '#123456';
  colorField.dispatchEvent(new window.Event('input', { bubbles: true }));
  instructionField.value = 'Más directo';
  instructionField.dispatchEvent(new window.Event('input', { bubbles: true }));
  await tick();

  assertContract(component.sel.text === 'Texto editado' && textApplied === 1, 'La edición de texto mantiene su binding y handler.');
  assertContract(component.sel.fontFamily === 'Georgia, serif' && fontApplied === 1, 'El selector de fuente mantiene su binding y handler.');
  assertContract(component.sel.color === '#123456' && stylesApplied.some(([property, value]) => property === 'color' && value === '#123456'), 'El color mantiene su binding y aplica el estilo de dominio.');
  assertContract(component.sel.aiInstruction === 'Más directo', 'La instrucción de reescritura mantiene su binding Alpine.');

  const center = alignmentButtons.find((button) => button.getAttribute('aria-label') === 'Centrar');
  center.click();
  await tick();
  assertContract(component.sel.align === 'center' && center.getAttribute('aria-pressed') === 'true', 'Alinear centra el contenido y anuncia estado pulsado.');
  assertContract(alignmentButtons.slice(0, 3).filter((button) => button.getAttribute('aria-pressed') === 'true').length === 1, 'Solo una alineación queda activa a la vez.');

  const bold = alignmentButtons.find((button) => button.getAttribute('aria-label') === 'Negrita');
  bold.click();
  await tick();
  assertContract(component.sel.bold && bold.getAttribute('aria-pressed') === 'true', 'Negrita conserva su toggle y estado accesible.');
  assertContract(stylesApplied.some(([property, value]) => property === 'textAlign' && value === 'center') && stylesApplied.some(([property, value]) => property === 'fontWeight' && value === '700'), 'Las acciones siguen invocando los mismos cambios de estilo del editor.');

  process.stdout.write('OK: la pestaña de selección usa primitivas oficiales y conserva interacciones Alpine.\n');
  dom.window.close();
})().catch((error) => {
  dom.window.close();
  process.stderr.write(`${error.stack || error}\n`);
  process.exitCode = 1;
});
