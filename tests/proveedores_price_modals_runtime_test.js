const assert = require('assert');
const { spawnSync } = require('child_process');
const fs = require('fs');
const path = require('path');
const { JSDOM } = require('jsdom');

const root = path.resolve(__dirname, '..');
const rendered = spawnSync('php', [path.join(root, 'tests/proveedores_perfil_uix_render_test.php'), '--render=productos'], { cwd: root, encoding: 'utf8' });
assert.strictEqual(rendered.status, 0, `The real profile render should succeed: ${rendered.stderr}`);
const payload = JSON.parse(rendered.stdout);
const html = Buffer.from(payload.html, 'base64').toString('utf8');
const dom = new JSDOM(`<!doctype html><html><body><main id="main-content">${html}</main></body></html>`, { runScripts: 'outside-only', pretendToBeVisual: true });
const { window } = dom;
const { document } = window;
window.eval(fs.readFileSync(path.join(root, 'assets/js/core-pines.js'), 'utf8'));
window.htmx = { process() {} };
window.__provXss = 0;

const dataScript = document.querySelector('script[data-fragment-script="proveedores-perfil-3"]');
const behaviorScript = document.querySelector('script[data-fragment-script="proveedores-perfil-5"]');
const updateTrigger = [...document.querySelectorAll('button[onclick^="provOpenUpdatePrecio("]')].find(button => button.getAttribute('onclick').includes(`(${payload.price_link_id},`));
const historyTrigger = [...document.querySelectorAll('button[onclick^="provAbrirHistorialPerfil("]')].find(button => button.getAttribute('onclick').includes(`(${payload.price_link_id},`));
const historyModal = document.getElementById('prov-historial-modal-perfil');
const updateModal = document.getElementById('prov-upd-precio-modal');
assert.ok(dataScript && behaviorScript && updateTrigger && historyTrigger && historyModal && updateModal, 'The rendered profile includes price data, controls and CorePines modals.');
assert.strictEqual(document.querySelectorAll('script:not([data-fragment-script])').length, 0, 'Hostile history values do not escape the JSON script element.');

window.eval(dataScript.textContent);
window.eval(behaviorScript.textContent);
const clickInline = node => {
  node.focus();
  window.Function('event', node.getAttribute('onclick')).call(node, new window.MouseEvent('click'));
};
const productName = "Producto');window.__provXss=1;//";

(async () => {
  clickInline(historyTrigger);
  assert.strictEqual(window.__provXss, 0, 'The product name cannot break out of the inline JavaScript argument.');
  assert.strictEqual(historyModal.hidden, false, 'Opening history uses the CorePines modal lifecycle.');
  assert.strictEqual(historyModal.parentNode, document.body, 'CorePines portals the modal while open.');
  await new Promise(resolve => window.requestAnimationFrame(resolve));
  assert.strictEqual(document.activeElement, historyModal.querySelector('[aria-label="Cerrar historial de precios"]'), 'The history dialog receives its requested initial focus.');
  assert.strictEqual(document.getElementById('prov-hist-titulo-perfil').textContent, productName, 'The title is preserved as plain text.');
  const historyContent = document.getElementById('prov-hist-contenido-perfil');
  assert.ok(historyContent.textContent.includes('</script><script>window.__provXss=3</script>'), 'Persisted hostile username is shown literally.');
  assert.strictEqual(historyContent.querySelectorAll('script').length, 0, 'Persisted username creates no executable nodes.');
  assert.strictEqual(window.__provXss, 0, 'Rendering history does not execute persisted content.');
  window.provCerrarHistorialPerfil();
  assert.strictEqual(historyModal.hidden, true, 'The history close action uses CorePines.');
  assert.strictEqual(document.activeElement, historyTrigger, 'Closing history restores focus to its row action.');

  clickInline(updateTrigger);
  assert.strictEqual(window.__provXss, 0, 'The name and currency cannot break out of update-price arguments.');
  assert.strictEqual(updateModal.hidden, false, 'The update form opens through CorePines.');
  await new Promise(resolve => window.requestAnimationFrame(resolve));
  assert.strictEqual(document.activeElement, document.getElementById('prov-upd-nuevo-precio'), 'The update dialog focuses the amount field.');
  assert.strictEqual(document.getElementById('prov-upd-prod-nombre').textContent, productName, 'The update dialog preserves the product name as text.');
  assert.strictEqual(document.getElementById('prov-upd-precio-actual').textContent, "12,50 EUR');window.__provXss=2;//", 'The currency remains literal text.');
  const form = document.getElementById('prov-upd-precio-form');
  assert.ok(form.getAttribute('hx-post').includes('action=update_precio_perfil'), 'The existing update action is preserved.');
  assert.strictEqual(form.getAttribute('hx-target'), '#main-content', 'The HTMX target is preserved.');
  assert.strictEqual(form.getAttribute('hx-on::after-request').includes('provRefrescarHistorialDespuesActualizacion()'), true, 'The post-update history refresh remains wired.');
  document.dispatchEvent(new window.KeyboardEvent('keydown', { key: 'Escape', bubbles: true }));
  assert.strictEqual(updateModal.hidden, true, 'Escape closes the update dialog through CorePines.');
  assert.strictEqual(document.activeElement, updateTrigger, 'Escape restores focus to the update action.');
  dom.window.close();
  console.log('proveedores_price_modals_runtime_test: OK');
})().catch(error => {
  dom.window.close();
  console.error(error);
  process.exitCode = 1;
});
