const assert = require('assert');
const { spawnSync } = require('child_process');
const fs = require('fs');
const path = require('path');
const { JSDOM } = require('jsdom');

const root = path.resolve(__dirname, '..');
const render = spawnSync('php', [
  path.join(root, 'tests/proveedores_perfil_uix_render_test.php'),
  '--render=datos'
], { cwd: root, encoding: 'utf8' });

assert.strictEqual(render.status, 0, `PHP render should succeed: ${render.stderr}`);
const payload = JSON.parse(render.stdout);
assert.ok(payload.html, 'The real Proveedores profile render should return HTML.');

const corePines = fs.readFileSync(path.join(root, 'assets/js/core-pines.js'), 'utf8');
const html = Buffer.from(payload.html, 'base64').toString('utf8');
const dom = new JSDOM(`<!doctype html><html><body><main id="main-content">${html}</main></body></html>`, {
  runScripts: 'outside-only',
  pretendToBeVisual: true
});
const { window } = dom;
window.eval(corePines);

const document = window.document;
const modal = document.getElementById('prov-email-modal');
const trigger = document.querySelector('[data-prov-open-email]');
const moduleRoot = document.querySelector('[data-module-root="proveedores"]');
assert.ok(modal, 'The rendered profile should contain the email modal.');
assert.ok(trigger, 'The rendered profile should contain its email trigger.');
assert.ok(moduleRoot, 'The rendered profile should have its module root.');
assert.strictEqual(modal.getAttribute('data-core-pines-modal-root'), '1', 'The email overlay declares the CorePines modal contract.');
assert.strictEqual(modal.querySelector('[data-core-pines-modal-dialog="1"][role="dialog"][aria-modal="true"]').getAttribute('aria-labelledby'), 'prov-email-modal-title', 'The dialog has an accessible title relationship.');
assert.strictEqual(modal.querySelectorAll('[data-core-pines-modal-close="1"]').length, 2, 'Both explicit close actions use CorePines.');
assert.strictEqual(modal.querySelector('[data-core-pines-modal-backdrop="1"]').hasAttribute('onclick'), false, 'The backdrop does not implement a parallel close behavior.');
const form = modal.querySelector('form');
assert.strictEqual(form.getAttribute('hx-post').includes('action=send_email&tab=datos'), true, 'The existing send_email action and tab are preserved.');
assert.strictEqual(form.getAttribute('hx-target'), '#main-content', 'The existing HTMX target is preserved.');
assert.strictEqual(form.getAttribute('hx-disabled-elt'), "find button[type='submit']", 'The existing submit busy state is preserved.');
assert.ok(form.querySelector('[name="id"]'), 'The provider identifier remains in the form payload.');
assert.ok(form.querySelector('[name="asunto"]'), 'The email subject field remains in the form payload.');
assert.ok(form.querySelector('[name="cuerpo"]'), 'The email body field remains in the form payload.');
assert.strictEqual(modal.hidden, true, 'The modal starts closed.');

const activateTrigger = () => {
  trigger.focus();
  const handler = trigger.getAttribute('onclick');
  assert.ok(handler, 'The email trigger has an activation handler.');
  window.Function('event', handler).call(trigger, new window.MouseEvent('click'));
};
const nextFrame = () => new Promise(resolve => window.requestAnimationFrame(resolve));

(async () => {
  activateTrigger();
  assert.strictEqual(modal.hidden, false, 'The CorePines API opens the rendered email modal.');
  assert.strictEqual(modal.parentNode, document.body, 'The open modal is portalized by CorePines.');
  assert.strictEqual(modal.getAttribute('aria-hidden'), 'false', 'The open modal is exposed to assistive technology.');
  await nextFrame();
  assert.strictEqual(document.activeElement.id, 'prov-email-asunto', 'Opening moves focus to the subject field.');

  modal.querySelector('[data-core-pines-modal-backdrop="1"]').click();
  assert.strictEqual(modal.hidden, false, 'A backdrop click does not discard the email draft.');
  modal.querySelector('[data-core-pines-modal-close="1"]').click();
  assert.strictEqual(modal.hidden, true, 'The explicit close control closes the modal.');
  assert.strictEqual(modal.parentNode, moduleRoot, 'Closing restores the modal to its original module root.');
  assert.strictEqual(document.activeElement, trigger, 'Closing restores focus to the trigger.');

  activateTrigger();
  document.dispatchEvent(new window.KeyboardEvent('keydown', { key: 'Escape', bubbles: true }));
  assert.strictEqual(modal.hidden, true, 'Escape closes the modal through the shared runtime.');
  assert.strictEqual(document.activeElement, trigger, 'Escape restores focus to the trigger.');

  activateTrigger();
  const mainContent = document.getElementById('main-content');
  mainContent.dispatchEvent(new window.CustomEvent('htmx:beforeSwap', {
    bubbles: true,
    detail: { target: mainContent }
  }));
  assert.strictEqual(modal.hidden, true, 'A main-content swap closes the open modal before cleanup.');
  assert.strictEqual(modal.parentNode, moduleRoot, 'The before-swap hook restores the portalized modal before replacement.');

  dom.window.close();
  console.log('proveedores_email_modal_runtime_test: OK');
})().catch(error => {
  dom.window.close();
  console.error(error);
  process.exitCode = 1;
});
