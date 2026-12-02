const assert = require('assert');
const { execFileSync } = require('child_process');
const fs = require('fs');
const path = require('path');
const { JSDOM } = require('jsdom');

const root = path.resolve(__dirname, '../../..');
const generated = execFileSync('php', ['-r', "require 'helpers.php'; require 'modules/crm_gestion_obras/includes/ui.php'; echo go_shared_js();"], { cwd: root, encoding: 'utf8' });
const script = generated.replace(/^<script[^>]*>/, '').replace(/<\/script>\s*$/, '');
const dom = new JSDOM('<!doctype html><html><body><button id="trigger">Abrir</button></body></html>', {
  url: 'https://crm.test/admin.php?view=demo',
  runScripts: 'outside-only',
  pretendToBeVisual: true,
});
const { window } = dom;
window.eval(fs.readFileSync(path.join(root, 'assets/js/core-pines.js'), 'utf8'));
const mounts = [];
window.CoreIcons = { mount: (scope) => mounts.push(scope) };
window.eval(script);

const trigger = window.document.getElementById('trigger');
trigger.focus();
let confirmed = 0;
window.goConfirm('Eliminar <strong>' + '<img src=x onerror=alert(1)>' + '</strong> & mantener <strong>énfasis</strong>', () => { confirmed++; });
let modal = window.document.getElementById('go-confirm-overlay');
assert.ok(modal && modal.matches('[data-core-pines-modal-root="1"]'), 'goConfirm debe montar el modal oficial CorePines.');
assert.strictEqual(modal.hidden, false, 'goConfirm debe abrir el modal mediante CorePines.');
assert.ok(modal.querySelector('.core-pines-modal__dialog[role="dialog"]'), 'El diálogo debe declarar la semántica CorePines.');
assert.strictEqual(modal.querySelector('img,script'), null, 'El mensaje no debe interpretar HTML no permitido.');
assert.strictEqual(modal.querySelector('[data-go-message]').textContent, 'Eliminar <img src=x onerror=alert(1)> & mantener énfasis', 'Solo el strong literal permitido se transforma en énfasis; el resto queda como texto.');
assert.strictEqual(modal.querySelectorAll('[data-go-message] strong').length, 2, 'Se conserva el énfasis strong solicitado por las vistas.');
assert.ok(modal.querySelector('[data-core-pines-modal-close="1"][data-go-cancel]'), 'Cancelar debe usar el cierre contractual de CorePines.');
assert.ok(modal.querySelector('[data-go-ok].core-pines-modal__danger-action'), 'La acción destructiva debe usar el estilo contractual del modal.');
assert.ok(mounts.includes(modal), 'Los iconos del modal dinámico deben delegarse a CoreIcons.');
modal.querySelector('[data-go-ok]').click();
assert.strictEqual(confirmed, 1, 'Confirmar ejecuta el callback exactamente una vez.');
assert.strictEqual(window.document.getElementById('go-confirm-overlay'), null, 'Confirmar retira el modal.');
assert.strictEqual(window.document.activeElement, trigger, 'Cerrar devuelve el foco al disparador.');

window.goConfirm('Cancelar prueba', () => { confirmed++; }, { title: 'Título seguro <img src=x>', okLabel: 'Aceptar <svg>', danger: false });
modal = window.document.getElementById('go-confirm-overlay');
assert.strictEqual(modal.querySelector('[data-go-title]').textContent, 'Título seguro <img src=x>', 'El título se trata como texto.');
assert.strictEqual(modal.querySelector('[data-go-ok]').textContent, 'Aceptar <svg>', 'La etiqueta se trata como texto.');
assert.ok(modal.querySelector('[data-go-ok].core-pines-modal__primary-action'), 'La acción no destructiva usa la variante primaria.');
modal.querySelector('[data-go-cancel]').click();
assert.strictEqual(confirmed, 1, 'Cancelar no ejecuta el callback.');

window.goConfirm('Escape prueba', () => { confirmed++; });
modal = window.document.getElementById('go-confirm-overlay');
window.document.dispatchEvent(new window.KeyboardEvent('keydown', { key: 'Escape', bubbles: true }));
assert.strictEqual(modal.hidden, true, 'Escape cierra mediante CorePines sin un listener de teclado duplicado del módulo.');
assert.strictEqual(confirmed, 1, 'Escape no ejecuta el callback.');

window.goConfirm('Primera instancia', () => { confirmed++; });
const firstModal = window.document.getElementById('go-confirm-overlay');
window.goConfirm('Segunda instancia', () => { confirmed++; });
modal = window.document.getElementById('go-confirm-overlay');
assert.notStrictEqual(modal, firstModal, 'Una confirmación nueva sustituye la instancia anterior.');
assert.strictEqual(window.document.querySelectorAll('[data-core-pines-modal-root="1"]').length, 1, 'No quedan roots de confirmación duplicados.');
modal.querySelector('[data-go-cancel]').click();

window.goIcons(window.document.body);
assert.strictEqual(mounts.filter((scope) => scope === window.document.body).length, 1, 'goIcons mantiene compatibilidad delegando en CoreIcons.mount.');
assert.strictEqual(window.__goSharedInit, true, 'La inicialización fragmentaria conserva su guard.');
assert.strictEqual(script.includes("htmx:responseError"), false, 'El módulo no duplica el listener de error cuyo propietario es el core.');
console.log('ui_confirm_runtime_test: OK');
