const assert = require('assert');
const { spawnSync } = require('child_process');
const fs = require('fs');
const path = require('path');
const { JSDOM } = require('jsdom');

const root = path.resolve(__dirname, '..');
const render = spawnSync('php', [
  path.join(root, 'tests/proveedores_perfil_uix_render_test.php'),
  '--render=documentos'
], { cwd: root, encoding: 'utf8' });
assert.strictEqual(render.status, 0, `PHP render should succeed: ${render.stderr}`);
const payload = JSON.parse(render.stdout);
assert.ok(payload.html, 'The real documents-tab render should return HTML.');

const html = Buffer.from(payload.html, 'base64').toString('utf8');
const dom = new JSDOM(`<!doctype html><html><body><main id="main-content">${html}</main></body></html>`, {
  runScripts: 'outside-only',
  pretendToBeVisual: true
});
const { window } = dom;
window.eval(fs.readFileSync(path.join(root, 'assets/js/core-pines.js'), 'utf8'));
const document = window.document;
const moduleRoot = document.querySelector('[data-module-root="proveedores"]');
const modal = document.getElementById('prov-upload-doc-modal');
const trigger = document.querySelector('[data-prov-open-upload]');
const form = modal && modal.querySelector('form');
const fileInput = modal && modal.querySelector('input[type="file"][name="archivo"]');
assert.ok(moduleRoot && modal && trigger && form && fileInput, 'The real documents tab contains its upload flow.');
const originalModalParent = modal.parentNode;

assert.strictEqual(modal.getAttribute('data-core-pines-modal-root'), '1', 'The upload overlay declares the CorePines contract.');
assert.strictEqual(form.getAttribute('hx-post').includes('action=upload_documento&tab=documentos'), true, 'The existing upload action and tab are preserved.');
assert.strictEqual(form.getAttribute('hx-target'), '#main-content', 'The existing HTMX target is preserved.');
assert.strictEqual(form.getAttribute('hx-encoding'), 'multipart/form-data', 'HTMX keeps multipart encoding.');
assert.strictEqual(form.getAttribute('enctype'), 'multipart/form-data', 'Native form fallback keeps multipart encoding.');
assert.strictEqual(fileInput.getAttribute('data-core-filepond-max-file-size'), '20MB', 'The client limit remains aligned to the server.');
assert.strictEqual(fileInput.getAttribute('data-core-filepond-multiple'), 'false', 'The upload remains single-file.');
assert.strictEqual(fileInput.hasAttribute('data-core-filepond-store-as-file'), true, 'FilePond stores the selected file on the native input for FormData.');
assert.ok(form.querySelector('[name="proveedor_id"]'), 'The provider identifier remains in the request payload.');
assert.ok(html.includes('data-core-pines-modal-close="1"'), 'Explicit controls use the common modal close hook.');
assert.ok(!html.includes('__provDocDropInit'), 'The view no longer installs a duplicate document-level Escape listener.');

const activateTrigger = () => {
  trigger.focus();
  window.Function('event', trigger.getAttribute('onclick')).call(trigger, new window.MouseEvent('click'));
};

(async () => {
  assert.ok(modal.hidden || modal.classList.contains('hidden'), 'The upload modal starts closed.');
  activateTrigger();
  assert.strictEqual(modal.hidden, false, 'The CorePines API opens the upload modal.');
  assert.strictEqual(modal.parentNode, document.body, 'CorePines portalizes the upload dialog.');
  assert.strictEqual(modal.querySelector('input[type="file"][name="archivo"]'), fileInput, 'Portalization preserves the original CoreFilePond input node.');
  assert.strictEqual(fileInput.getAttribute('data-core-filepond'), '', 'The CoreFilePond mount contract survives portalization.');
  modal.querySelector('[data-core-pines-modal-backdrop="1"]').click();
  assert.strictEqual(modal.hidden, false, 'Backdrop clicks do not discard a selected document.');
  modal.querySelector('[data-core-pines-modal-close="1"]').click();
  assert.strictEqual(modal.hidden, true, 'The explicit close control closes the upload dialog.');
  assert.strictEqual(modal.parentNode, originalModalParent, 'Closing returns FilePond to its fragment scope.');
  assert.strictEqual(document.activeElement, trigger, 'Closing returns focus to the upload trigger.');

  activateTrigger();
  document.dispatchEvent(new window.KeyboardEvent('keydown', { key: 'Escape', bubbles: true }));
  assert.strictEqual(modal.hidden, true, 'Escape closes the upload modal using the shared runtime.');
  assert.strictEqual(modal.querySelector('input[type="file"][name="archivo"]'), fileInput, 'Escape preserves the native file input until the fragment is swapped.');

  activateTrigger();
  const mainContent = document.getElementById('main-content');
  mainContent.dispatchEvent(new window.CustomEvent('htmx:beforeSwap', {
    bubbles: true,
    detail: { target: mainContent }
  }));
  assert.strictEqual(modal.hidden, true, 'A response swap closes the modal before the fragment is removed.');
  assert.strictEqual(modal.parentNode, originalModalParent, 'The before-swap hook restores the FilePond input into the outgoing fragment.');

  dom.window.close();
  console.log('proveedores_upload_modal_runtime_test: OK');
})().catch(error => {
  dom.window.close();
  console.error(error);
  process.exitCode = 1;
});
