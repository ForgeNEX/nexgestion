const assert = require('assert');
const { spawnSync } = require('child_process');
const fs = require('fs');
const path = require('path');
const { JSDOM } = require('jsdom');

const root = path.resolve(__dirname, '..');
const render = spawnSync('php', [
  path.join(root, 'tests/proveedores_perfil_uix_render_test.php'),
  '--render=contactos'
], { cwd: root, encoding: 'utf8' });
assert.strictEqual(render.status, 0, `PHP render should succeed: ${render.stderr}`);
const payload = JSON.parse(render.stdout);
assert.ok(payload.html, 'The real contact-tab render should return HTML.');

const html = Buffer.from(payload.html, 'base64').toString('utf8');
const dom = new JSDOM(`<!doctype html><html><body><main id="main-content">${html}</main></body></html>`, {
  runScripts: 'outside-only',
  pretendToBeVisual: true
});
const { window } = dom;
window.eval(fs.readFileSync(path.join(root, 'assets/js/core-pines.js'), 'utf8'));
const document = window.document;
const moduleRoot = document.querySelector('[data-module-root="proveedores"]');
const modal = document.getElementById('prov-edit-c-modal');
const trigger = document.querySelector('button[onclick^="provOpenEditContacto("]');
const fragmentScript = document.querySelector('script[data-fragment-script="proveedores-perfil-2"]');
assert.ok(moduleRoot && modal && trigger && fragmentScript, 'The rendered contact tab contains the edit modal flow.');
const originalModalParent = modal.parentNode;
window.htmx = { process: scope => { window.__processedHtmxScope = scope; } };
window.eval(fragmentScript.textContent);

const contactId = String(payload.contact_id);
const template = document.getElementById(`prov-edit-c-tpl-${contactId}`);
const body = document.getElementById('prov-edit-c-modal-body');
const formNameId = `prov-edit-contacto-${contactId}-nombre`;
const form = () => body.querySelector('form');
const activateTrigger = () => {
  trigger.focus();
  window.Function('event', trigger.getAttribute('onclick')).call(trigger, new window.MouseEvent('click'));
};
const nextFrame = () => new Promise(resolve => window.requestAnimationFrame(resolve));

(async () => {
  assert.ok(modal.hidden || modal.classList.contains('hidden'), 'The edit modal starts closed.');
  activateTrigger();
  assert.strictEqual(modal.hidden, false, 'The edit action opens the shared modal.');
  assert.strictEqual(modal.parentNode, document.body, 'CorePines portalizes the edit modal.');
  assert.strictEqual(window.__processedHtmxScope, body, 'The cloned form is processed by HTMX after insertion.');
  await nextFrame();
  const nameInput = body.querySelector(`#${formNameId}`);
  const nameLabel = body.querySelector(`label[for="${formNameId}"]`);
  assert.ok(nameInput && nameLabel, 'The cloned form keeps the name field and its label.');
  assert.strictEqual(nameLabel.control, nameInput, 'The label resolves to the visible cloned input, not a hidden template copy.');
  assert.strictEqual(document.activeElement, nameInput, 'Opening the edit modal focuses the contact name.');
  assert.strictEqual(form().getAttribute('hx-post').includes('action=update_contacto&tab=contactos'), true, 'The update_contacto endpoint and tab are preserved.');
  assert.strictEqual(form().getAttribute('hx-target'), '#main-content', 'The HTMX target is preserved.');
  assert.strictEqual(form().getAttribute('hx-on::after-request'), 'provCloseEditContacto()', 'The existing after-request close contract is preserved.');
  assert.ok(form().querySelector('[name="contacto_id"]'), 'The contact identifier remains in the payload.');

  modal.querySelector('[data-core-pines-modal-close="1"]').click();
  assert.strictEqual(modal.hidden, true, 'The explicit Cancel action closes through CorePines.');
  assert.strictEqual(modal.parentNode, originalModalParent, 'Close restores the dialog to its original fragment scope.');
  assert.strictEqual(document.activeElement, trigger, 'Closing restores focus to the row action.');

  activateTrigger();
  window.provCloseEditContacto();
  assert.strictEqual(modal.hidden, true, 'The existing after-request callback closes through CorePines.');
  assert.strictEqual(modal.parentNode, originalModalParent, 'The after-request close restores the original fragment scope.');

  activateTrigger();
  document.dispatchEvent(new window.KeyboardEvent('keydown', { key: 'Escape', bubbles: true }));
  assert.strictEqual(modal.hidden, true, 'Escape closes the edit modal.');
  assert.strictEqual(document.activeElement, trigger, 'Escape restores focus to the row action.');

  dom.window.close();
  console.log('proveedores_contact_modal_runtime_test: OK');
})().catch(error => {
  dom.window.close();
  console.error(error);
  process.exitCode = 1;
});
