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
assertContract(sectionStart >= 0 && sectionEnd > sectionStart, 'Se encuentra la rama CTA dentro de la pestaña de selección real.');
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
  <div id="es-root" x-data="emailStudio()" x-init="step = 'editor'; editorTab = 'select'; sel.active = true; sel.type = 'cta'">${markup}</div>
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
  const textField = window.document.getElementById('es-cta-text');
  const hrefField = window.document.getElementById('es-cta-href');
  const backgroundField = window.document.getElementById('es-cta-background');
  const foregroundField = window.document.getElementById('es-cta-foreground');
  const rangeFields = Array.from(window.document.querySelectorAll('#es-root input[type="range"]'));

  assertContract(textField.labels.length === 1 && textField.classList.contains('ui-field'), 'El texto CTA tiene label asociado y CoreField text.');
  assertContract(hrefField.labels.length === 1 && hrefField.type === 'text' && hrefField.classList.contains('ui-field'), 'La URL mantiene su tipo existente, label y CoreField text.');
  assertContract(backgroundField.labels.length === 1 && foregroundField.labels.length === 1, 'Ambos selectores de color tienen labels asociados.');
  assertContract(backgroundField.classList.contains('ui-field') && foregroundField.classList.contains('ui-field'), 'Fondo y texto consumen CoreField color.');
  assertContract(rangeFields.some((field) => field.min === '0' && field.max === '32') && rangeFields.some((field) => field.min === '11' && field.max === '24'), 'Los rangos de radio y tamaño conservan tipos y límites.');

  let textApplyCount = 0;
  let hrefApplyCount = 0;
  const stylesApplied = [];
  component.applySelText = () => { textApplyCount += 1; };
  component.applySelHref = () => { hrefApplyCount += 1; };
  component.applySelStyle = (property, value) => { stylesApplied.push([property, value]); };

  textField.value = 'Solicitar presupuesto';
  textField.dispatchEvent(new window.Event('input', { bubbles: true }));
  hrefField.value = 'https://example.test/oferta?origen=crm';
  hrefField.dispatchEvent(new window.Event('input', { bubbles: true }));
  backgroundField.value = '#123456';
  backgroundField.dispatchEvent(new window.Event('input', { bubbles: true }));
  foregroundField.value = '#ffffff';
  foregroundField.dispatchEvent(new window.Event('input', { bubbles: true }));
  await tick();

  assertContract(component.sel.text === 'Solicitar presupuesto' && textApplyCount === 1, 'El texto CTA mantiene binding y handler de aplicación.');
  assertContract(component.sel.href === 'https://example.test/oferta?origen=crm' && hrefApplyCount === 1, 'La URL mantiene binding y handler de aplicación.');
  assertContract(component.sel.bgColor === '#123456' && component.sel.color === '#ffffff', 'Los valores hexadecimales actualizan el estado Alpine existente.');
  assertContract(stylesApplied.some(([property, value]) => property === 'background' && value === '#123456') && stylesApplied.some(([property, value]) => property === 'color' && value === '#ffffff'), 'Los colores siguen aplicándose al estilo CTA correspondiente.');

  process.stdout.write('OK: la rama CTA usa CoreField sin alterar estado ni límites de controles.\n');
  dom.window.close();
})().catch((error) => {
  dom.window.close();
  process.stderr.write(`${error.stack || error}\n`);
  process.exitCode = 1;
});
