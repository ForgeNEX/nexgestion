const assert = require('assert');
const fs = require('fs');
const path = require('path');
const { JSDOM } = require('jsdom');

const root = path.resolve(__dirname, '..');
const corePinesJs = fs.readFileSync(path.join(root, 'assets/js/core-pines.js'), 'utf8');
const corePinesCss = fs.readFileSync(path.join(root, 'assets/css/core-pines.css'), 'utf8');
const layerCss = fs.readFileSync(path.join(root, 'assets/css/crm-compact-base.css'), 'utf8');
const dom = new JSDOM('<!doctype html><html><body></body></html>', {
  runScripts: 'outside-only',
  pretendToBeVisual: true,
});

const { window } = dom;
window.eval(corePinesJs);
for (let index = 1; index <= 5; index += 1) {
  window.CorePines.toast({ message: `Aviso ${index}`, duration: 60000 });
}

const visible = Array.from(window.document.querySelectorAll('.core-pines-toast'));
assert.strictEqual(visible.length, 3, 'La interfaz no debe acumular más de tres toasts visibles.');
assert.deepStrictEqual(
  visible.map((node) => node.querySelector('.core-pines-toast__msg').textContent),
  ['Aviso 3', 'Aviso 4', 'Aviso 5'],
  'Al alcanzar el límite deben conservarse los avisos más recientes.',
);
assert.match(layerCss, /--nxg-z-toast:\s*\d+/);
assert.match(corePinesCss, /z-index:\s*var\(--nxg-z-toast/);
assert.match(corePinesCss, /top:\s*var\(--nxg-toast-top-safe/);

dom.window.close();
console.log('core_pines_toast_runtime_test: OK');
