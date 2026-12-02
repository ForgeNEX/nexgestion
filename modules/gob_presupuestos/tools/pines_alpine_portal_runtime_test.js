const assert = require('assert');
const fs = require('fs');
const path = require('path');
const { JSDOM } = require('jsdom');

const root = path.resolve(__dirname, '../../..');
const dom = new JSDOM(`<!doctype html><html><body>
  <div id="component" x-data="{ count: 0 }">
    <button id="trigger" type="button" @click="count++">Abrir</button>
    <div id="modal" x-data="Object.create($data)" data-core-pines-modal-root="1" hidden aria-hidden="true">
      <div data-core-pines-modal-backdrop="1"></div>
      <div class="core-pines-modal__viewport"><section data-core-pines-modal-dialog="1" role="dialog" aria-modal="true" aria-labelledby="modal-title" tabindex="-1">
        <h2 id="modal-title">Prueba portal</h2>
        <output id="count" x-text="count"></output>
        <button id="increment" type="button" @click="count++">Sumar</button>
        <button id="close" type="button" data-core-pines-modal-close="1">Cerrar</button>
      </section></div>
    </div>
  </div>
</body></html>`, { runScripts: 'outside-only', pretendToBeVisual: true });

const { window } = dom;
window.eval(fs.readFileSync(path.join(root, 'assets/js/core-pines.js'), 'utf8'));
window.eval(fs.readFileSync(path.join(root, 'assets/vendor/alpine/alpine.min.js'), 'utf8'));

const tick = () => new Promise((resolve) => window.setTimeout(resolve, 0));

(async () => {
  await tick();
  const component = window.Alpine.$data(window.document.getElementById('component'));
  const modal = window.document.getElementById('modal');
  assert(component, 'Alpine monta el componente host.');
  assert.strictEqual(window.Alpine.$data(modal).count, 0, 'Object.create($data) expone el estado anfitrión en el scope del modal.');

  window.document.getElementById('trigger').focus();
  window.CorePines.openModal(modal, { initialFocus: '#increment' });
  await tick();
  assert.strictEqual(modal.parentNode, window.document.body, 'CorePines portaliza el modal.');
  assert.strictEqual(modal.hidden, false, 'CorePines hace visible el modal.');
  assert.strictEqual(window.document.getElementById('count').textContent, '0', 'El binding Alpine sigue activo tras el portal.');

  window.document.getElementById('increment').click();
  await tick();
  assert.strictEqual(component.count, 1, 'La acción del modal actualiza el estado de la vista.');
  assert.strictEqual(window.document.getElementById('count').textContent, '1', 'El modal refleja cambios reactivos después del portal.');

  window.document.dispatchEvent(new window.KeyboardEvent('keydown', { key: 'Escape', bubbles: true }));
  await tick();
  assert.strictEqual(modal.hidden, true, 'Escape cierra el modal por CorePines.');
  assert.strictEqual(modal.parentNode.id, 'component', 'Al cerrar, CorePines restaura la raíz a su posición original.');
  assert.strictEqual(window.document.activeElement.id, 'trigger', 'El cierre devuelve el foco al disparador.');
  console.log('gob_presupuestos_pines_alpine_portal_runtime_test: OK');
})().catch((error) => {
  console.error(error);
  process.exitCode = 1;
});
