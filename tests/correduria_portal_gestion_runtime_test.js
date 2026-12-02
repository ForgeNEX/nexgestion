const assert = require('assert');
const fs = require('fs');
const path = require('path');
const { JSDOM } = require('jsdom');

const root = path.resolve(__dirname, '..');
const view = fs.readFileSync(path.join(root, 'modules/correduria_seguros/views/portal_gestion.php'), 'utf8');
const corePines = fs.readFileSync(path.join(root, 'assets/js/core-pines.js'), 'utf8');
const fragmentScript = view.match(/<script data-fragment-script="cs-portal-gestion">([\s\S]*?)<\/script>/);
assert(fragmentScript, 'La vista debe tener su script de fragmento delimitado.');

const dom = new JSDOM(`<!doctype html><html><body>
  <button id="trigger" type="button">Invitar</button>
  <input id="cs-por-url" value="https://crm.example.test/portal">
  <div id="cs-por-link-modal" data-core-pines-modal-root="1" hidden aria-hidden="true">
    <div data-core-pines-modal-backdrop="1"></div>
    <div class="core-pines-modal__viewport"><section role="dialog" aria-modal="true" aria-labelledby="cs-por-link-title" tabindex="-1" data-core-pines-modal-dialog="1">
      <h2 id="cs-por-link-title" data-cs-link-title></h2>
      <input data-cs-link-value>
      <a data-cs-link-open target="_blank" rel="noopener noreferrer"></a>
      <button id="close" data-core-pines-modal-close="1">Cerrar</button>
    </section></div>
  </div>
</body></html>`, { runScripts: 'outside-only', pretendToBeVisual: true, url: 'https://crm.example.test/admin.php' });

const { window } = dom;
window.eval(corePines);
window.eval(fragmentScript[1]);
const document = window.document;
const trigger = document.getElementById('trigger');
const modal = document.getElementById('cs-por-link-modal');
trigger.focus();

const activationUrl = 'https://crm.example.test/correduria/portal?token=abc123&next=1';
window.csPorShowLink('<img src=x onerror=alert(1)>', activationUrl);
assert.strictEqual(modal.hidden, false, 'El enlace se presenta en el modal CorePines.');
assert.strictEqual(modal.parentNode, document.body, 'CorePines portaliza el modal al body.');
assert.strictEqual(document.querySelector('#cs-por-link-title').textContent, '<img src=x onerror=alert(1)>', 'El nombre se presenta como texto, no como HTML ejecutable.');
assert.strictEqual(document.querySelector('#cs-por-link-title img'), null, 'Un título hostil no crea elementos HTML.');
assert.strictEqual(document.querySelector('[data-cs-link-value]').value, activationUrl, 'El token queda en el value del campo de solo lectura.');
assert.strictEqual(document.querySelector('[data-cs-link-open]').href, activationUrl, 'Probar enlace conserva la URL de activación.');

modal.querySelector('[data-core-pines-modal-backdrop="1"]').dispatchEvent(new window.MouseEvent('click', { bubbles: true }));
assert.strictEqual(modal.hidden, false, 'Un clic en el fondo no descarta el modal.');
document.dispatchEvent(new window.KeyboardEvent('keydown', { key: 'Escape', bubbles: true }));
assert.strictEqual(modal.hidden, true, 'Escape cierra el modal conforme al contrato CorePines.');
assert.strictEqual(document.activeElement, trigger, 'Al cerrar, el foco vuelve al disparador.');

let copied = null;
window.CorePines.copyText = (options) => { copied = options; };
window.csPorCopy();
assert.deepStrictEqual(JSON.parse(JSON.stringify(copied)), {
  value: 'https://crm.example.test/portal',
  successMessage: 'URL del portal copiada.',
  errorMessage: 'No se pudo copiar la URL del portal.'
}, 'La copia delega en CorePines.copyText con feedback de dominio.');

console.log('correduria_portal_gestion_runtime_test: OK');
