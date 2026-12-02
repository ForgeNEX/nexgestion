const assert = require('assert');
const fs = require('fs');
const path = require('path');
const { JSDOM } = require('jsdom');

const root = path.resolve(__dirname, '../../..');
const view = fs.readFileSync(path.join(__dirname, '../views/banco_precios.php'), 'utf8');
const fragment = view.match(/<script data-fragment-script="go-banco">([\s\S]*?)<\/script>/);
assert(fragment, 'La vista conserva el script del componente del banco.');

const modal = (id, titleId, body) => `
  <div id="${id}" x-data="Object.create($data)" data-core-pines-modal-root="1" hidden aria-hidden="true">
    <div data-core-pines-modal-backdrop="1"></div><div class="core-pines-modal__viewport">
      <section role="dialog" aria-modal="true" aria-labelledby="${titleId}" tabindex="-1" data-core-pines-modal-dialog="1">
        <h2 id="${titleId}">Diálogo</h2>${body}
      </section>
    </div>
  </div>`;

const dom = new JSDOM(`<!doctype html><html><body><div id="main-content">
  <div id="banco-root" data-module-root="gob_presupuestos" x-ignore x-data="goBancoUI()" @go-banco-edit.window="openEdit($event.detail)" @go-banco-new.window="openNew()">
    <button id="new-trigger" type="button" onclick="goBanco.new()">Nueva</button>
    <button id="import-trigger" type="button" onclick="goBanco.importar()">Importar</button>
    ${modal('go-banco-form-modal', 'form-title', '<input id="gobp-banco-codigo" x-model="form.codigo"><span id="form-code" x-text="form.codigo"></span><button type="button" data-core-pines-modal-close="1">Cancelar</button>')}
    ${modal('go-banco-hist-modal', 'hist-title', '<span id="hist-code" x-text="hist.codigo"></span><span id="hist-description" x-text="hist.descripcion"></span><span id="hist-count" x-text="hist.rows.length"></span><div id="hist-spark" x-html="hist.sparkline"></div><button type="button" data-core-pines-modal-close="1">Cerrar</button>')}
    ${modal('go-banco-import-modal', 'import-title', '<select id="gobp-banco-formato"><option value="csv">CSV</option></select><button type="button" data-core-pines-modal-close="1">Cancelar</button>')}
  </div>
</div></body></html>`, { runScripts: 'outside-only', pretendToBeVisual: true, url: 'http://localhost/' });

const { window } = dom;
const fetchUrls = [];
window.fetch = async (url) => {
  fetchUrls.push(String(url));
  return { json: async () => ({
    codigo: 'E01', descripcion: 'Partida histórica',
    rows: [{ precio_nuevo: 8 }, { precio_nuevo: 10 }], msg: ''
  }) };
};
window.eval(fs.readFileSync(path.join(root, 'assets/js/core-pines.js'), 'utf8'));
window.eval(fs.readFileSync(path.join(root, 'assets/vendor/alpine/alpine.min.js'), 'utf8'));
window.eval(fs.readFileSync(path.join(root, 'assets/js/core-alpine-fragment-components.js'), 'utf8'));
window.gobAlpine = function (name, factory) { window.crmAlpineFactory(name, factory); };
window.eval(fragment[1]);

const tick = () => new Promise((resolve) => window.setTimeout(resolve, 35));

(async () => {
  await tick();
  const doc = window.document;
  const app = doc.getElementById('banco-root');
  const host = window.Alpine.$data(app);
  assert(host, 'Alpine monta la raíz del banco.');

  doc.getElementById('new-trigger').focus();
  window.goBanco.new();
  await tick();
  const formModal = doc.getElementById('go-banco-form-modal');
  assert.strictEqual(formModal.parentNode, doc.body, 'CorePines portaliza el diálogo de edición.');
  assert.strictEqual(formModal.hidden, false, 'La acción Nueva abre el diálogo por CorePines.');
  assert.strictEqual(doc.activeElement.id, 'gobp-banco-codigo', 'El foco inicial cae en el primer campo.');
  const code = doc.getElementById('gobp-banco-codigo');
  code.value = 'E99';
  code.dispatchEvent(new window.Event('input', { bubbles: true }));
  await tick();
  assert.strictEqual(window.Alpine.$data(formModal).form.codigo, 'E99', 'El x-model sigue reactivo dentro del diálogo portalizado.');
  assert.strictEqual(doc.getElementById('form-code').textContent, 'E99', 'La vista reactiva sigue actualizándose dentro del portal.');
  formModal.querySelector('[data-core-pines-modal-backdrop="1"]').click();
  assert.strictEqual(formModal.hidden, false, 'Un clic en backdrop no descarta el formulario.');
  doc.dispatchEvent(new window.KeyboardEvent('keydown', { key: 'Escape', bubbles: true }));
  await tick();
  assert.strictEqual(formModal.hidden, true, 'Escape cierra el formulario mediante CorePines.');
  assert.strictEqual(formModal.parentNode, app, 'Al cerrar, CorePines restaura el formulario en su raíz.');
  assert.strictEqual(doc.activeElement.id, 'new-trigger', 'El cierre restaura el foco al disparador.');

  window.goBanco.edit({ id: 17, codigo: 'E17', descripcion: 'Edición seleccionada', unidad: 'm2', precio_base: '12.5', fuente: 'propio' });
  await tick();
  assert.strictEqual(host.form.id, 17, 'La edición conserva el identificador del elemento seleccionado.');
  assert.strictEqual(host.form.codigo, 'E17', 'La edición conserva los datos seleccionados.');
  assert.strictEqual(doc.getElementById('gobp-banco-codigo').value, 'E17', 'La edición seleccionada se proyecta en el formulario portalizado.');
  window.CorePines.closeModal(formModal);

  window.goBanco.historico(23);
  await tick();
  const historyModal = doc.getElementById('go-banco-hist-modal');
  assert.strictEqual(historyModal.hidden, false, 'La acción histórico abre el modal correspondiente.');
  assert.strictEqual(historyModal.parentNode, doc.body, 'El histórico también se portaliza.');
  assert(fetchUrls.includes('router.php?view=gobp_banco_precios&action=gobp_banco_historico&ajax=1&item_id=23'), 'El histórico conserva el endpoint y el parámetro del elemento.');
  assert.strictEqual(fetchUrls.length, 1, 'Abrir un histórico ejecuta una sola petición.');
  assert.strictEqual(doc.getElementById('hist-code').textContent, 'E01', 'El resultado asíncrono actualiza el estado tras el portal.');
  assert.strictEqual(doc.getElementById('hist-description').textContent, 'Partida histórica', 'El histórico muestra la descripción recibida.');
  assert.strictEqual(doc.getElementById('hist-count').textContent, '2', 'El histórico muestra las filas recibidas.');
  assert.match(doc.getElementById('hist-spark').innerHTML, /<svg/, 'El sparkline se representa dentro del modal portalizado.');
  window.CorePines.closeModal(historyModal);

  doc.getElementById('import-trigger').focus();
  window.goBanco.importar();
  await tick();
  const importModal = doc.getElementById('go-banco-import-modal');
  assert.strictEqual(importModal.hidden, false, 'La acción Importar abre el modal mediante CorePines.');
  assert.strictEqual(importModal.parentNode, doc.body, 'Importación usa el mismo contrato de portal.');
  assert.strictEqual(doc.activeElement.id, 'gobp-banco-formato', 'Importación dirige el foco al campo de formato.');
  window.CorePines.closeModal(importModal);

  console.log('gob_presupuestos_banco_precios_modal_runtime_test: OK');
})().catch((error) => {
  console.error(error);
  process.exitCode = 1;
});
