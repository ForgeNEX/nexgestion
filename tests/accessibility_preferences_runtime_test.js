const assert = require('assert');
const fs = require('fs');
const path = require('path');
const { JSDOM } = require('jsdom');

const root = path.resolve(__dirname, '..');
const admin = fs.readFileSync(path.join(root, 'admin.php'), 'utf8');
const scriptMarker = "const storageKey = 'crm_accessibility_preferences_v1';";
const markerOffset = admin.indexOf(scriptMarker);
assert.notStrictEqual(markerOffset, -1, 'El runtime de accesibilidad debe existir.');
const scriptStart = admin.lastIndexOf('(function () {', markerOffset);
const scriptEnd = admin.indexOf('\n        })();', markerOffset);
assert.ok(scriptStart >= 0 && scriptEnd >= 0, 'El runtime de accesibilidad debe poder aislarse.');
const accessibilityRuntime = admin.slice(scriptStart, scriptEnd + '\n        })();'.length);

const dom = new JSDOM(`<!doctype html><html><body>
  <div id="accessibility-modal">
    <input type="checkbox" data-a11y-high-contrast="1">
    <input type="checkbox" data-a11y-focus-visible="1">
    <input type="checkbox" data-a11y-underlined-links="1">
    <input type="checkbox" data-a11y-reduce-motion="1">
    <select data-a11y-scale="1"><option value="100">Predeterminada</option></select>
    <select data-a11y-word-spacing="1"><option value="0">Predeterminado</option></select>
    <select data-a11y-line-height="1"><option value="0">Predeterminada</option></select>
    <button type="button" data-accessibility-reset="1">Restablecer</button>
  </div>
</body></html>`, { runScripts: 'outside-only', url: 'https://crm.example.test/' });

const { window } = dom;
let openedModal = null;
window.CorePines = {
  openModal(modal) {
    openedModal = modal;
  },
};
window.eval(accessibilityRuntime);

const delayedTrigger = window.document.createElement('button');
delayedTrigger.type = 'button';
delayedTrigger.dataset.accessibilityOpen = '1';
delayedTrigger.innerHTML = '<span>Accesibilidad</span>';
window.document.body.appendChild(delayedTrigger);
delayedTrigger.querySelector('span').dispatchEvent(new window.MouseEvent('click', { bubbles: true }));

assert.strictEqual(openedModal, window.document.getElementById('accessibility-modal'), 'Un trigger insertado después del montaje abre el modal.');
console.log('accessibility_preferences_runtime_test: OK');
