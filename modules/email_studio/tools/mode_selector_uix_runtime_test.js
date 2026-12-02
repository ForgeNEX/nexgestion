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

const sectionStart = view.indexOf('<!-- ═══════════════════════ MODE TABS');
const sectionEnd = view.indexOf('<!-- ═══════════════════════ STEP: SELECT', sectionStart);
assertContract(sectionStart >= 0 && sectionEnd > sectionStart, 'Se encuentra el fragmento real del selector de modos.');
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
const buttons = () => Array.from(window.document.querySelectorAll('#es-root [role="group"] button'));
const activeModes = () => buttons().filter((button) => button.getAttribute('aria-pressed') === 'true');
const assertActiveMode = (label) => {
  const active = activeModes();
  assertContract(active.length === 1, `${label}: exactamente un modo queda pulsado.`);
  return active[0];
};

(async () => {
  await tick();
  const group = window.document.querySelector('#es-root [role="group"]');
  assertContract(group.getAttribute('aria-label') === 'Modo de creación del email', 'El conjunto de botones tiene nombre accesible.');
  assertContract(buttons().length === 3, 'Se mantienen los tres modos existentes.');
  for (const [index, mode] of ['brand', 'url', 'image'].entries()) {
    const button = buttons()[index];
    assertContract(button.type === 'button', `${mode} no puede enviar un formulario anfitrión.`);
    assertContract(button.classList.contains('ui-btn'), `${mode} consume CoreButton.`);
    assertContract(button.classList.contains('ui-selectable--toggle'), `${mode} consume CoreSelectable toggle.`);
    assertContract(button.getAttribute(':aria-pressed') === `mode === '${mode}'`, `${mode} enlaza aria-pressed al estado Alpine real.`);
  }
  assertContract(assertActiveMode('Estado inicial').textContent.includes('Marca'), 'Marca es el modo inicial anunciado como activo.');

  buttons()[1].click();
  await tick();
  assertContract(window.Alpine.$data(window.document.getElementById('es-root')).mode === 'url', 'El clic URL conserva el handler switchMode.');
  assertContract(assertActiveMode('Después de elegir URL').textContent.includes('Desde URL'), 'Alpine actualiza solo URL como modo pulsado.');

  buttons()[2].click();
  await tick();
  assertContract(window.Alpine.$data(window.document.getElementById('es-root')).mode === 'image', 'El clic Imagen conserva el cambio de modo.');
  assertContract(assertActiveMode('Después de elegir Imagen').textContent.includes('Desde Imagen'), 'Alpine actualiza solo Imagen como modo pulsado.');

  const component = window.Alpine.$data(window.document.getElementById('es-root'));
  component.step = 'editor';
  component.genError = 'preservar';
  await tick();
  await new Promise((resolve) => setTimeout(resolve, 200));
  assertContract(group.style.display === 'none', 'El selector permanece oculto dentro del editor.');
  component.switchMode('brand');
  assertContract(component.mode === 'image' && component.genError === 'preservar', 'switchMode sigue bloqueando cambios mientras el editor está abierto.');

  assertContract(manifest.views.some((item) => item.id === 'email_studio_panel' && item.file === 'panel.php'), 'El manifest conserva la vista del panel.');
  assertContract(manifest.actions.find((item) => item.id === 'generate').permission === 'email_studio_panel.crear', 'No cambia el permiso de generación.');
  assertContract(!/:class="mode === '(brand|url|image)'/.test(section), 'Se retiró la paleta condicional local de los modos.');
  process.stdout.write('OK: el selector real de Email Studio usa CoreButton/CoreSelectable y conserva su transición Alpine.\n');
  dom.window.close();
})().catch((error) => {
  dom.window.close();
  process.stderr.write(`${error.stack || error}\n`);
  process.exitCode = 1;
});
