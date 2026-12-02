const assert = require('assert');
const fs = require('fs');
const path = require('path');
const { JSDOM } = require('jsdom');

const root = path.resolve(__dirname, '..');
const view = fs.readFileSync(path.join(root, 'modules/google_bussines/views/listings.php'), 'utf8');
const fragment = view.match(/<script data-fragment-script="gb-listings">([\s\S]*?)<\/script>/);
if (!fragment) throw new Error('No se encontró el script de gb_listings.');
const script = fragment[1].replace("<?= $altaAbierto === 'true' ? 'true' : 'false' ?>", 'false');

const dom = new JSDOM(`<!doctype html><html><body>
  <button id="open-create" onclick="gbListingsOpenModal('gb-listing-create-modal')">Nueva ficha</button>
  <button id="open-import" onclick="gbListingsOpenModal('gb-listing-import-modal')">Importar CSV</button>
  <div id="gb-listing-create-modal" data-core-pines-modal-root="1" hidden aria-hidden="true">
    <div data-core-pines-modal-backdrop="1"></div><div class="core-pines-modal__viewport">
      <section role="dialog" aria-modal="true" aria-labelledby="create-title" tabindex="-1" data-core-pines-modal-dialog="1">
        <h2 id="create-title">Nueva ficha</h2><input name="nombre"><button data-core-pines-modal-close="1">Cerrar</button>
      </section>
    </div>
  </div>
  <div id="gb-listing-import-modal" data-core-pines-modal-root="1" hidden aria-hidden="true">
    <div data-core-pines-modal-backdrop="1"></div><div class="core-pines-modal__viewport">
      <section role="dialog" aria-modal="true" aria-labelledby="import-title" tabindex="-1" data-core-pines-modal-dialog="1">
        <h2 id="import-title">Importar CSV</h2>
        <div class="core-pines-modal__body">
          <input id="gb-listings-csv-file" type="file" data-core-filepond data-core-filepond-store-as-file="true"
            data-core-filepond-multiple="false" data-core-filepond-max-files="1" data-core-filepond-max-file-size="5MB"
            data-core-filepond-allow-image-preview="false" accept=".csv,.txt">
          <button id="preview" type="button">Previsualizar</button>
        </div>
        <footer><button data-core-pines-modal-close="1">Cerrar</button></footer>
      </section>
    </div>
  </div>
</body></html>`, { runScripts: 'dangerously', pretendToBeVisual: true, url: 'http://localhost/' });

const { window } = dom;
const document = window.document;
const ponds = [];
window.CRMAssetLoader = { load: () => Promise.resolve() };
window.FilePond = {
  registerPlugin() {},
  create(input, config) {
    const pond = {
      input,
      config,
      handlers: {},
      removeCount: 0,
      on(event, handler) { this.handlers[event] = handler; },
      removeFiles() { this.removeCount += 1; },
      destroy() {}
    };
    ponds.push(pond);
    return pond;
  }
};
window.crmAlpineFactory = () => {};
window.gbToast = (message, type) => { window.lastToast = { message, type }; };
window.gbConfirm = () => {};
window.gbReload = () => {};
window.gbPost = (url, data, callback) => {
  window.lastPost = { url, data };
  callback({ ok: true, validas: [{ fila: 2, nombre: 'Negocio' }], errores: [], total: 1, insertadas: 1, omitidas: 0, msg: 'Importada' });
  return Promise.resolve();
};

window.eval(fs.readFileSync(path.join(root, 'assets/js/core-pines.js'), 'utf8'));
window.eval(fs.readFileSync(path.join(root, 'assets/js/core-filepond.js'), 'utf8'));
window.eval(script);

async function tick() {
  await new Promise((resolve) => window.setTimeout(resolve, 25));
}

(async () => {
  const createTrigger = document.getElementById('open-create');
  createTrigger.focus();
  createTrigger.click();
  const createModal = document.getElementById('gb-listing-create-modal');
  assert.strictEqual(createModal.hidden, false, 'El alta se abre mediante CorePines.');
  assert.strictEqual(createModal.parentNode, document.body, 'El modal de alta se portaliza al body.');
  await tick();
  assert.strictEqual(document.activeElement.name, 'nombre', 'El alta dirige el foco inicial al primer campo.');
  createModal.querySelector('[data-core-pines-modal-close="1"]').click();
  assert.strictEqual(createModal.hidden, true, 'El cierre explícito cierra el modal de alta.');

  const importTrigger = document.getElementById('open-import');
  importTrigger.focus();
  importTrigger.click();
  const importModal = document.getElementById('gb-listing-import-modal');
  await tick();
  const input = document.getElementById('gb-listings-csv-file');
  assert.strictEqual(importModal.hidden, false, 'La importación se abre mediante CorePines.');
  assert.strictEqual(importModal.parentNode, document.body, 'El modal de importación se portaliza al body.');
  assert.strictEqual(ponds.length, 2, 'FilePond remonta el input después de portalizar el modal.');
  assert.strictEqual(ponds[1].config.maxFileSize, '5MB', 'El límite de 5 MB se aplica en CoreFilePond.');
  assert.strictEqual(ponds[1].config.storeAsFile, true, 'CoreFilePond conserva el input fuente para FormData.');
  assert.strictEqual(ponds[1].config.allowMultiple, false, 'La importación admite un solo CSV.');

  const file = new window.File(['cuenta;nombre\nCuenta;Negocio'], 'fichas.csv', { type: 'text/csv' });
  Object.defineProperty(input, 'files', { configurable: true, value: [file] });
  const component = window.gbImportWizard();
  component.$refs = { fichero: input };
  component.previsualizar();
  await tick();
  assert(window.lastPost.url.includes('action=listing_import_preview'), 'El preview conserva su acción.');
  assert.strictEqual(window.lastPost.data.get('fichero').name, 'fichas.csv', 'El archivo mantiene el campo multipart fichero.');
  assert.strictEqual(component.paso, 2, 'El wizard avanza a preview con la respuesta.');

  component.confirmar();
  assert(window.lastPost.url.includes('action=listing_import_commit'), 'El commit conserva su acción.');
  assert.strictEqual(JSON.parse(window.lastPost.data.rows)[0].nombre, 'Negocio', 'El commit conserva el payload JSON de filas validadas.');
  assert.strictEqual(component.paso, 3, 'El wizard conserva la pantalla de resultado.');

  importModal.querySelector('[data-core-pines-modal-backdrop="1"]').dispatchEvent(new window.MouseEvent('click', { bubbles: true }));
  assert.strictEqual(importModal.hidden, false, 'El backdrop no descarta un import a medio proceso.');
  document.dispatchEvent(new window.KeyboardEvent('keydown', { key: 'Escape', bubbles: true }));
  assert.strictEqual(importModal.hidden, true, 'Escape cierra el modal de importación.');
  assert.strictEqual(document.activeElement, importTrigger, 'El cierre devuelve el foco al disparador.');

  component.reiniciar();
  assert(ponds[1].removeCount > 0, 'Reiniciar limpia el estado visual de CoreFilePond.');
  process.stdout.write('google_bussines_listings_modal_runtime_test: OK\n');
})().catch((error) => {
  process.stderr.write(error.stack + '\n');
  process.exitCode = 1;
});
