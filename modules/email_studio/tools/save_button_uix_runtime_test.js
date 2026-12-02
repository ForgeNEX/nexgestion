const assert = require('node:assert/strict');
const { execFileSync } = require('node:child_process');
const fs = require('node:fs');
const path = require('node:path');
const { JSDOM } = require('jsdom');

const root = path.resolve(__dirname, '../../..');
const moduleRoot = path.resolve(__dirname, '..');
const view = fs.readFileSync(path.join(moduleRoot, 'views/panel.php'), 'utf8');
const start = view.indexOf('<!-- ═══════════════════════ MODAL: SAVE TEMPLATE');
const end = view.indexOf('<!-- ═══════════════════════ MODAL: CONFIRM REGENERATE', start);
assert.ok(start >= 0 && end > start, 'Se encuentra el modal real de guardar plantilla.');

const helperPath = path.join(root, 'helpers.php').replace(/\\/g, '/');
const markup = execFileSync('php', ['-r', `require ${JSON.stringify(helperPath)}; ?>${view.slice(start, end)}`], { encoding: 'utf8' });
const primaryButtonClasses = execFileSync('php', ['-r', `require ${JSON.stringify(helperPath)}; echo ui_button_classes('primary', 'sm');`], { encoding: 'utf8' }).trim().split(/\s+/);
const renderedViewScript = view.match(/<script data-fragment-script="email-studio-panel">([\s\S]*?)<\/script>/);
assert.ok(renderedViewScript, 'Se encuentra el factory Alpine real del panel.');
const viewScript = renderedViewScript[1]
  .replace('<?php echo $customFormatsJson; ?>', '[]')
  .replace('<?php echo $editTemplateJson; ?>', 'null');
assert.ok(!viewScript.includes('<?php'), 'El factory de prueba no conserva interpolaciones PHP.');

const dom = new JSDOM(`<!doctype html><body><div id="es-root" x-data="emailStudio()">${markup}</div></body>`, {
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
  const button = Array.from(window.document.querySelectorAll('#es-root button')).find((candidate) => candidate.getAttribute('@click') === 'saveTemplate()');
  assert.ok(button, 'Se conserva el botón y su llamada Alpine a saveTemplate().');
  assert.ok(button.classList.contains('ui-btn'), 'Guardar adopta la primitiva CoreButton.');
  assert.ok(primaryButtonClasses.every((className) => button.classList.contains(className)), 'Guardar conserva la variante primaria compacta real del core.');
  assert.equal(button.getAttribute(':disabled'), "saveName.trim() === '' || saveSaving", 'El binding de disponibilidad conserva nombre y doble envío.');
  assert.equal(button.querySelector('span').getAttribute('x-text'), "saveSaving ? 'Guardando...' : ((templateId && !saveAsNew) ? 'Actualizar' : 'Guardar')", 'El texto conserva los estados guardar/actualizar/en progreso.');
  assert.equal(button.disabled, true, 'Nombre vacío deshabilita el envío.');

  component.saveName = '  Campaña test  ';
  await tick();
  assert.equal(button.disabled, false, 'Un nombre válido habilita el envío.');
  component.saveSaving = true;
  await tick();
  assert.equal(button.disabled, true, 'Un envío en curso mantiene el botón deshabilitado.');

  let calls = 0;
  component.saveTemplate = () => { calls += 1; };
  button.click();
  await tick();
  assert.equal(calls, 0, 'El navegador bloquea el click mientras saveSaving está activo.');
  component.saveSaving = false;
  await tick();
  button.click();
  await tick();
  assert.equal(calls, 1, 'El botón válido conserva la invocación del handler.');

  process.stdout.write('OK: el botón de guardado usa CoreButton y conserva los guards Alpine.\n');
  window.close();
})().catch((error) => {
  window.close();
  process.stderr.write(`${error.stack || error}\n`);
  process.exitCode = 1;
});
