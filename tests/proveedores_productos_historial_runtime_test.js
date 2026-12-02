const assert = require('assert');
const { spawnSync } = require('child_process');
const fs = require('fs');
const path = require('path');
const { JSDOM } = require('jsdom');

const root = path.resolve(__dirname, '..');
const rendered = spawnSync('php', [path.join(root, 'tests/proveedores_productos_render_test.php'), '--render'], { cwd: root, encoding: 'utf8' });
assert.strictEqual(rendered.status, 0, `The real products view render should succeed: ${rendered.stderr}`);
const payload = JSON.parse(rendered.stdout);
assert.ok(payload.html, 'The SQLite products fixture returns rendered HTML.');
const html = Buffer.from(payload.html, 'base64').toString('utf8');
const makeDom = () => new JSDOM(`<!doctype html><html><body><main id="main-content">${html}</main></body></html>`, {
  url: 'https://crm.example.test/router.php?view=proveedores_productos',
  runScripts: 'outside-only',
  pretendToBeVisual: true
});
const productName = "Producto | X');window.__provProductXss=2;//";
const providerName = 'Proveedor </script><script>window.__provProductXss=1</script>';
const historyUser = '</script><script>window.__provProductXss=4</script>';

(async () => {
  const dom = makeDom();
  const { window } = dom;
  const { document } = window;
  window.__provProductXss = 0;
  window.eval(fs.readFileSync(path.join(root, 'assets/js/core-pines.js'), 'utf8'));
  window.htmx = { process() {} };

  assert.strictEqual(document.querySelectorAll('script:not([data-fragment-script])').length, 0, 'Persisted values cannot break out of the inline HIST JSON script.');
  const script = document.querySelector('script[data-fragment-script="proveedores-productos-1"]');
  const triggerSelector = `button[onclick^="provAbrirHistorial(${payload.price_link_id},"]`;
  const historyTrigger = document.querySelector(triggerSelector);
  const updateTrigger = [...document.querySelectorAll('button[onclick^="provOpenUpdatePrecio("]')].find(node => node.getAttribute('onclick').includes(`(${payload.price_link_id},`));
  const historyModal = document.getElementById('prov-historial-modal');
  const updateModal = document.getElementById('prov-upd-precio-modal');
  const originalUpdateParent = updateModal.parentNode;
  assert.ok(script && historyTrigger && updateTrigger && historyModal && updateModal, 'The render includes the history controls and modal roots.');
  window.eval(script.textContent);
  const clickInline = node => {
    node.focus();
    window.Function('event', node.getAttribute('onclick')).call(node, new window.MouseEvent('click'));
  };

  clickInline(historyTrigger);
  assert.strictEqual(window.__provProductXss, 0, 'The product name/provider cannot execute from inline arguments or JSON.');
  assert.strictEqual(historyModal.hidden, false, 'Opening history uses the CorePines lifecycle.');
  assert.strictEqual(historyModal.parentNode, document.body, 'CorePines portals the history dialog.');
  await new Promise(resolve => window.requestAnimationFrame(resolve));
  assert.strictEqual(document.getElementById('prov-hist-titulo').textContent, `${productName} · ${providerName}`, 'The history title preserves its text exactly.');
  const historyContent = document.getElementById('prov-hist-contenido');
  assert.ok(historyContent.textContent.includes(historyUser), 'The stored username is rendered literally.');
  assert.strictEqual(historyContent.querySelectorAll('script,img,svg').length, 0, 'Persisted data creates no markup.');
  assert.ok(historyContent.querySelector('[data-ds-accent="danger"][data-ds-accent-role="text"]'), 'Price increases use the Theme V2 danger accent.');
  assert.ok(historyContent.querySelector('[data-ds-accent="success"][data-ds-accent-role="text"]'), 'Price decreases use the Theme V2 success accent.');
  assert.strictEqual(window.__provProductXss, 0, 'Rendering the history never executes stored values.');
  document.dispatchEvent(new window.KeyboardEvent('keydown', { key: 'Escape', bubbles: true }));
  assert.strictEqual(historyModal.hidden, true, 'Escape closes the history dialog.');
  assert.strictEqual(document.activeElement, historyTrigger, 'Closing restores focus to the history action.');

  clickInline(updateTrigger);
  assert.strictEqual(window.__provProductXss, 0, 'The update-price arguments remain plain data.');
  assert.strictEqual(updateModal.hidden, false, 'The update-price dialog opens.');
  await new Promise(resolve => window.requestAnimationFrame(resolve));
  assert.strictEqual(document.activeElement, document.getElementById('prov-upd-nuevo-precio'), 'The price field receives initial focus.');
  assert.strictEqual(document.getElementById('prov-upd-prod-nombre').textContent, productName, 'The update dialog title uses literal text.');
  assert.strictEqual(document.getElementById('prov-upd-precio-actual').textContent, "12,50 EUR');window.__provProductXss=3;//", 'The currency is not interpreted as markup or code.');
  const form = document.getElementById('prov-upd-precio-form');
  assert.ok(form.getAttribute('hx-post').includes('action=update_precio'), 'The existing update action is preserved.');
  assert.strictEqual(form.getAttribute('hx-target'), '#main-content', 'The update target is preserved.');
  assert.ok(form.querySelector('[name="pp_id"]') && form.querySelector('[name="nuevo_precio"]'), 'The existing update payload is preserved.');
  const pending = window.sessionStorage.getItem('prov_hist_after_update');
  assert.strictEqual(pending, `${payload.price_link_id}|${productName}`, 'The post-update history handoff keeps ids and delimiter-containing names.');
  document.getElementById('main-content').dispatchEvent(new window.CustomEvent('htmx:beforeSwap', { bubbles: true }));
  assert.strictEqual(updateModal.hidden, true, 'CorePines closes the portaled dialog before the content swap.');
  assert.strictEqual(updateModal.parentNode, originalUpdateParent, 'CorePines restores the dialog to the fragment before swapping.');
  dom.window.close();

  const nextDom = makeDom();
  const nextWindow = nextDom.window;
  nextWindow.sessionStorage.setItem('prov_hist_after_update', pending);
  nextWindow.eval(fs.readFileSync(path.join(root, 'assets/js/core-pines.js'), 'utf8'));
  nextWindow.htmx = { process() {} };
  nextWindow.eval(nextWindow.document.querySelector('script[data-fragment-script="proveedores-productos-1"]').textContent);
  await new Promise(resolve => nextWindow.setTimeout(resolve, 180));
  const reopenedModal = nextWindow.document.getElementById('prov-historial-modal');
  assert.strictEqual(nextWindow.sessionStorage.getItem('prov_hist_after_update'), null, 'The auto-open token is consumed once after the swap.');
  assert.strictEqual(reopenedModal.hidden, false, 'A successful price update continues to auto-open the product history.');
  assert.strictEqual(nextWindow.document.getElementById('prov-hist-titulo').textContent, productName, 'The post-update flow preserves its existing product-only title.');
  assert.strictEqual(nextWindow.__provProductXss, undefined, 'The post-update history flow does not execute its title.');
  nextDom.window.close();
  console.log('proveedores_productos_historial_runtime_test: OK');
})().catch(error => {
  console.error(error);
  process.exitCode = 1;
});
