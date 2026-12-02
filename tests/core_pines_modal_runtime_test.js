const assert = require('assert');
const fs = require('fs');
const path = require('path');
const { JSDOM } = require('jsdom');

const root = path.resolve(__dirname, '..');
const corePinesJs = fs.readFileSync(path.join(root, 'assets/js/core-pines.js'), 'utf8');
const dom = new JSDOM(`<!doctype html><html><body>
  <button id="trigger" type="button">Abrir</button>
  <div id="modal" class="core-pines-modal" data-core-pines-modal-root="1" hidden aria-hidden="true">
    <div class="core-pines-modal__backdrop" data-core-pines-modal-backdrop="1"></div>
    <div class="core-pines-modal__viewport"><section class="core-pines-modal__dialog" data-core-pines-modal-dialog="1" role="dialog" tabindex="-1"><button id="close" data-core-pines-modal-close="1">Cerrar</button></section></div>
  </div>
  <div id="locked-modal" class="core-pines-modal" data-core-pines-modal-root="1" data-core-pines-modal-dismissible="false" hidden aria-hidden="true">
    <div class="core-pines-modal__backdrop" data-core-pines-modal-backdrop="1"></div>
    <div class="core-pines-modal__viewport"><section class="core-pines-modal__dialog" data-core-pines-modal-dialog="1" role="dialog" tabindex="-1"><button id="locked-close" data-core-pines-modal-close="1">Cerrar</button></section></div>
  </div>
  <div id="legacy-form-modal" class="core-pines-modal core-pines-modal--settings" data-core-pines-modal-root="1" hidden aria-hidden="true">
    <div class="core-pines-modal__backdrop" data-core-pines-modal-backdrop="1"></div>
    <div class="core-pines-modal__viewport"><section class="core-pines-modal__dialog" data-core-pines-modal-dialog="1" role="dialog" tabindex="-1">
      <form class="core-pines-modal__form"><div class="core-pines-modal__body">
        <label id="legacy-text-field"><span>Título</span><input id="legacy-text" type="text"><span id="legacy-text-help">Ayuda</span></label>
        <label id="legacy-select-field"><span>Categoría</span><select id="legacy-select"><option>Una</option></select></label>
        <label id="legacy-check-field"><input id="legacy-check" type="checkbox"> Activo</label>
        <label id="legacy-radio-field"><input id="legacy-radio" type="radio" name="mode"> Manual</label>
        <label id="legacy-file-field"><span>Adjunto</span><input id="legacy-file" type="file"></label>
        <label id="opt-out-field" data-core-form-compat="off"><span>Excluido</span><input id="opt-out" type="text"></label>
        <label id="tagify-field"><span>Etiquetas</span><span class="tagify" data-core-tagify="1"><input id="tagify-input" type="text"></span></label>
      </div></form>
    </section></div>
  </div>
</body></html>`, { runScripts: 'outside-only', pretendToBeVisual: true });

const { window } = dom;
window.eval(corePinesJs);
const document = window.document;
const modal = document.getElementById('modal');
const lockedModal = document.getElementById('locked-modal');
const legacyFormModal = document.getElementById('legacy-form-modal');

window.CorePines.mountModals(document);
assert.strictEqual(document.getElementById('legacy-text').dataset.coreFormCompatControl, '1', 'CorePines adapta controles nativos legacy de modales settings.');
assert.strictEqual(document.getElementById('legacy-text-field').dataset.coreFormCompatField, '1', 'CorePines adapta el wrapper legacy del campo.');
assert.strictEqual(document.getElementById('legacy-text-help').dataset.coreFormCompatHelp, '1', 'CorePines adapta la ayuda legacy posterior al control.');
assert.strictEqual(document.getElementById('legacy-select').dataset.coreFormCompatControl, '1', 'La compatibilidad conserva el select nativo como control canónico.');
assert.strictEqual(document.getElementById('legacy-check').hasAttribute('data-core-form-compat-control'), false, 'Checkbox queda fuera hasta tener primitive específica.');
assert.strictEqual(document.getElementById('legacy-check-field').dataset.coreFormChoiceCompat, 'compact', 'CorePines adapta checkbox legacy a la primitive CoreChoice.');
assert.strictEqual(document.getElementById('legacy-radio-field').dataset.coreFormChoiceCompat, 'compact', 'CorePines adapta radio legacy a la primitive CoreChoice.');
assert.strictEqual(document.getElementById('legacy-file').hasAttribute('data-core-form-compat-control'), false, 'File input queda fuera para no interferir con su wrapper.');
assert.strictEqual(document.getElementById('opt-out').hasAttribute('data-core-form-compat-control'), false, 'Un consumidor puede excluir una composición especializada de forma explícita.');
assert.strictEqual(document.getElementById('tagify-input').hasAttribute('data-core-form-compat-control'), false, 'Tagify conserva su adapter de presentación propio.');
window.CorePines.openModal(legacyFormModal);
assert.strictEqual(legacyFormModal.hidden, false, 'Un modal legacy adaptado mantiene la apertura estándar.');
window.CorePines.closeModal(legacyFormModal);
document.getElementById('trigger').focus();
window.CorePines.openModal(modal);
assert.strictEqual(modal.hidden, false, 'El modal se abre mediante la API pública.');
assert.strictEqual(modal.parentNode, document.body, 'El modal abierto se portaliza al body.');
// NINGUN modal se descarta haciendo clic fuera: ni en el viewport portalizado
// ni en el backdrop. Medio modal es fondo, y un clic perdido borraba el
// formulario a medio rellenar.
modal.querySelector('.core-pines-modal__viewport').dispatchEvent(new window.MouseEvent('click', { bubbles: true }));
assert.strictEqual(modal.hidden, false, 'El clic en el viewport no cierra el modal.');
modal.querySelector('[data-core-pines-modal-backdrop="1"]').dispatchEvent(new window.MouseEvent('click', { bubbles: true }));
assert.strictEqual(modal.hidden, false, 'El clic en el backdrop tampoco cierra el modal.');
document.dispatchEvent(new window.KeyboardEvent('keydown', { key: 'Escape', bubbles: true }));
assert.strictEqual(modal.hidden, true, 'Escape sigue cerrando un modal descartable: es un gesto deliberado.');
assert.strictEqual(document.activeElement.id, 'trigger', 'El cierre devuelve el foco al trigger.');

window.CorePines.openModal(lockedModal);
lockedModal.querySelector('.core-pines-modal__viewport').dispatchEvent(new window.MouseEvent('click', { bubbles: true }));
assert.strictEqual(lockedModal.hidden, false, 'Un modal no descartable ignora el clic de overlay.');
document.dispatchEvent(new window.KeyboardEvent('keydown', { key: 'Escape', bubbles: true }));
assert.strictEqual(lockedModal.hidden, false, 'Un modal no descartable ignora Escape.');
document.getElementById('locked-close').click();
assert.strictEqual(lockedModal.hidden, true, 'El cierre explícito sigue disponible en un modal no descartable.');

console.log('core_pines_modal_runtime_test: OK');
