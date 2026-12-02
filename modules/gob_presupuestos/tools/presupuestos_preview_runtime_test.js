const assert = require('assert');
const fs = require('fs');
const path = require('path');
const { JSDOM } = require('jsdom');

const root = path.resolve(__dirname, '../../..');
const view = fs.readFileSync(path.join(__dirname, '../views/presupuestos.php'), 'utf8');
const fragment = view.match(/<script data-fragment-script="go-presupuestos-list">([\s\S]*?)<\/script>/);
assert(fragment, 'La vista conserva el script del listado como fragmento.');

const dom = new JSDOM(`<!doctype html><html><body>
  <div id="main-content">
    <div id="budget-root" data-module-root="gob_presupuestos" x-data="{ pvUrl: '', pvId: 0, pvLabel: 'Enviar' }">
      <button id="trigger" type="button">Enviar presupuesto</button>
      <div id="go-pre-preview-modal" x-data="Object.create($data)" data-core-pines-modal-root="1" hidden aria-hidden="true">
        <div id="backdrop" data-core-pines-modal-backdrop="1"></div>
        <div class="core-pines-modal__viewport">
          <section role="dialog" aria-modal="true" aria-labelledby="go-pre-preview-title" tabindex="-1" data-core-pines-modal-dialog="1">
            <h3 id="go-pre-preview-title">Vista previa antes de <span id="preview-label" x-text="pvLabel.toLowerCase()"></span></h3>
            <iframe id="preview-pdf" title="Vista previa del presupuesto" :src="pvUrl"></iframe>
            <button id="go-pre-preview-cancel" type="button" data-core-pines-modal-close="1">Cancelar</button>
          </section>
        </div>
      </div>
    </div>
  </div>
</body></html>`, { runScripts: 'outside-only', pretendToBeVisual: true });

const { window } = dom;
window.eval(fs.readFileSync(path.join(root, 'assets/js/core-pines.js'), 'utf8'));
window.eval(fs.readFileSync(path.join(root, 'assets/vendor/alpine/alpine.min.js'), 'utf8'));
window.eval(fragment[1]);

const tick = () => new Promise((resolve) => window.setTimeout(resolve, 30));

(async () => {
  await tick();
  const modal = window.document.getElementById('go-pre-preview-modal');
  const host = window.Alpine.$data(window.document.getElementById('budget-root'));
  assert(host, 'Alpine monta la raíz de presupuestos.');

  window.document.getElementById('trigger').focus();
  window.goPre.openEnviarPreview(7, 'PRE-7', 'Solicitar aprobación');
  await tick();
  assert.strictEqual(modal.parentNode, window.document.body, 'CorePines portaliza el preview.');
  assert.strictEqual(modal.hidden, false, 'CorePines abre el preview.');
  assert.strictEqual(host.pvId, 7, 'El preview conserva el identificador seleccionado.');
  assert.strictEqual(window.document.getElementById('preview-pdf').getAttribute('src'), 'router.php?view=gobp_presupuestos&action=gobp_pre_pdf&id=7', 'El iframe conserva el endpoint PDF y su parámetro id.');
  assert.strictEqual(window.document.getElementById('preview-label').textContent, 'solicitar aprobación', 'El label reactivo sobrevive al portal.');
  assert.strictEqual(window.document.activeElement.id, 'go-pre-preview-cancel', 'El foco inicial cae en la acción segura de cancelar.');

  window.document.getElementById('backdrop').click();
  await tick();
  assert.strictEqual(modal.hidden, false, 'Un clic en el fondo no descarta la vista previa.');

  window.document.dispatchEvent(new window.KeyboardEvent('keydown', { key: 'Escape', bubbles: true }));
  await tick();
  assert.strictEqual(modal.hidden, true, 'Escape cierra la vista previa mediante CorePines.');
  assert.strictEqual(modal.parentNode.id, 'budget-root', 'Al cerrar, CorePines restaura el modal en la vista.');
  assert.strictEqual(window.document.activeElement.id, 'trigger', 'El cierre restaura el foco al disparador.');

  console.log('gob_presupuestos_presupuestos_preview_runtime_test: OK');
})().catch((error) => {
  console.error(error);
  process.exitCode = 1;
});
