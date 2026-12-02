const assert = require('assert');
const fs = require('fs');
const path = require('path');
const { JSDOM } = require('jsdom');

const root = path.resolve(__dirname, '..');
const view = fs.readFileSync(path.join(root, 'modules/google_bussines/views/fotos.php'), 'utf8');
const fragment = view.match(/<script data-fragment-script="gb-fotos">([\s\S]*?)<\/script>/);
if (!fragment) throw new Error('No se encontró el script de gb_fotos.');

const dom = new JSDOM(`<!doctype html><html><body>
  <button id="menu-trigger" type="button" data-foto-id="17" data-foto-index="0" data-foto-category="interior" data-foto-date="" data-foto-name="<img src=x onerror=1>.jpg">Menú</button>
  <div data-module-root="google_bussines">
    <div id="gb-fotos-region" x-data="gbFotosGaleria([])" @gb-fotos-open-lightbox.window="abrir($event.detail.index)">
      <section id="upload-component" x-data="gbFotosUpload(12)" @core:filepond:updatefiles.window="syncFiles($event.detail)">
      <form id="upload-form" x-ref="form" @submit.prevent="subir()">
        <input type="hidden" name="listing_id" value="12">
        <select name="categoria"><option value="interior" selected>Interior</option></select>
        <input type="date" name="fecha_programada" value="2026-10-03">
        <input id="gb-fotos-upload-input" type="file" name="fotos[]" multiple data-core-filepond data-core-filepond-multiple="true" data-core-filepond-store-as-file="true" data-core-filepond-accepted-file-types=".jpg,.jpeg,.png,.webp,.gif,.svg" data-core-filepond-max-file-size="10MB" data-core-filepond-allow-image-preview="false" x-ref="fileInput">
        <button id="upload-submit" type="submit" :disabled="files.length === 0 || subiendo">Subir</button>
      </form>
      </section>
    </div>
    <script id="gb-fotos-menu-categories" type="application/json">[{"id":"interior","label":"Interior"},{"id":"equipo","label":"Equipo"}]</script>
    <div id="gb-foto-programar-modal" data-core-pines-modal-root="1" data-core-pines-modal-variant="settings" hidden aria-hidden="true" class="core-pines-modal core-pines-modal--settings">
      <div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div><div class="core-pines-modal__viewport"><section role="dialog" aria-modal="true" aria-labelledby="gb-foto-programar-title" tabindex="-1" data-core-pines-modal-dialog="1" class="core-pines-modal__dialog"><header class="core-pines-modal__header"><h3 id="gb-foto-programar-title">Programar foto</h3><button type="button" data-core-pines-modal-close="1">Cerrar</button></header><div class="core-pines-modal__body"><input id="gb-foto-programar-id" type="hidden" value="0"><input id="gb-foto-programar-fecha" type="date" value=""></div></section></div>
    </div>
  </div>
</body></html>`, { runScripts: 'dangerously', pretendToBeVisual: true, url: 'http://localhost/' });

const { window } = dom;
const document = window.document;
const ponds = [];
const NativeFormData = window.FormData;
window.FormData = class RecordingFormData {
  constructor(form) { this.form = form; this.native = new NativeFormData(form); }
  get(name) { return this.native.get(name); }
};
window.CRMAssetLoader = { load: () => Promise.resolve() };
window.FilePond = {
  registerPlugin() {},
  create(input, config) {
    const files = [];
    const pond = {
      input, config, files, handlers: {},
      on(event, handler) { this.handlers[event] = handler; },
      getFiles() { return this.files; },
      removeFile(id) { this.files = this.files.filter((item) => item.id !== id); this.handlers.updatefiles?.(this.files); },
      removeFiles() { this.files = []; this.handlers.updatefiles?.(this.files); },
      destroy() {}
    };
    ponds.push(pond);
    return pond;
  }
};
window.gbToast = (message, type) => { window.lastToast = { message, type }; };
window.gbReload = (selector) => { window.lastReload = selector; };
window.gbConfirm = (message, onOk, options) => { window.lastConfirm = { message, onOk, options }; };
window.gbPost = (url, data, callback) => {
  window.lastPost = { url, data };
  callback({ ok: true, msg: 'OK' });
};

window.eval(fs.readFileSync(path.join(root, 'assets/js/core-pines.js'), 'utf8'));
window.eval(fs.readFileSync(path.join(root, 'assets/js/core-select.js'), 'utf8'));
window.eval(fs.readFileSync(path.join(root, 'assets/js/core-filepond.js'), 'utf8'));
window.eval(fragment[1]);
window.eval(fs.readFileSync(path.join(root, 'assets/vendor/alpine/alpine.min.js'), 'utf8'));

const tick = () => new Promise((resolve) => window.setTimeout(resolve, 25));

(async () => {
  await tick();
  const input = document.getElementById('gb-fotos-upload-input');
  assert.strictEqual(ponds.length, 1, 'CoreFilePond monta el input de fotos.');
  assert.strictEqual(ponds[0].config.allowMultiple, true, 'La galería mantiene subida múltiple.');
  assert.strictEqual(ponds[0].config.storeAsFile, true, 'CoreFilePond conserva el input para FormData.');
  assert.strictEqual(ponds[0].config.maxFileSize, '10MB', 'El límite de cliente coincide con el servidor.');

  const file = new window.File(['foto'], 'fachada.jpg', { type: 'image/jpeg' });
  const item = { id: 'pond-file-1', file };
  const upload = window.Alpine.$data(document.getElementById('upload-component'));
  upload.categoria = 'interior';
  upload.fechaProg = '2026-10-03';
  assert.strictEqual(document.getElementById('upload-submit').disabled, true, 'El envío permanece deshabilitado sin archivos.');
  ponds[0].files.push(item);
  ponds[0].handlers.updatefiles(ponds[0].getFiles());
  await tick();
  assert.strictEqual(upload.files.length, 1, 'El evento CoreFilePond alimenta la cola visible.');
  assert.strictEqual(document.getElementById('upload-submit').disabled, false, 'El evento habilita el envío con archivos.');
  document.getElementById('upload-submit').click();
  assert(window.lastPost.url.includes('action=foto_upload'), 'La subida conserva foto_upload.');
  assert(window.lastPost.data instanceof window.FormData, 'La acción recibe FormData multipart.');
  assert.strictEqual(window.lastPost.data.form, upload.$refs.form, 'FormData se construye desde el form contractual completo.');
  assert.strictEqual(window.lastPost.data.get('listing_id'), '12', 'Se conserva listing_id.');
  assert.strictEqual(window.lastPost.data.get('categoria'), 'interior', 'Se conserva categoria.');
  assert.strictEqual(window.lastPost.data.get('fecha_programada'), '2026-10-03', 'Se conserva fecha_programada opcional.');
  assert.strictEqual(ponds[0].getFiles().length, 0, 'El éxito limpia los ficheros de CoreFilePond.');
  assert.strictEqual(window.lastReload, '#gb-fotos-region', 'El éxito refresca la misma región HTMX.');

  const menuTrigger = document.getElementById('menu-trigger');
  window.gbFotosOpenMenu(menuTrigger);
  const menu = document.querySelector('[data-core-pines-context-menu-panel="1"]');
  assert(menu && menu.getAttribute('role') === 'menu', 'CorePines abre el menú accesible anclado.');
  assert(menu.textContent.includes('Mover a Equipo'), 'El menú conserva las categorías disponibles.');
  const move = Array.from(menu.querySelectorAll('[role="menuitem"]')).find((button) => button.textContent === 'Mover a Equipo');
  move.click();
  assert(window.lastPost.url.includes('action=foto_categoria'), 'Mover categoría conserva su action.');
  assert.deepStrictEqual({ ...window.lastPost.data }, { id: 17, categoria: 'equipo' }, 'Mover categoría conserva id/categoria.');

  window.gbFotosOpenMenu(menuTrigger);
  const viewItem = Array.from(document.querySelectorAll('[role="menuitem"]')).find((button) => button.textContent === 'Ver grande');
  window.addEventListener('gb-fotos-open-lightbox', (event) => { window.lightboxIndex = event.detail.index; }, { once: true });
  viewItem.click();
  assert.strictEqual(window.lightboxIndex, 0, 'El menú abre el lightbox local por su índice actual.');

  window.gbFotoProgramarAbrir(17, '2026-10-05');
  await tick();
  const modal = document.getElementById('gb-foto-programar-modal');
  assert.strictEqual(modal.hidden, false, 'CorePines abre el modal de programación.');
  assert.strictEqual(modal.parentNode, document.body, 'CorePines portaliza el modal fuera del contenedor.');
  assert.strictEqual(document.getElementById('gb-foto-programar-id').value, '17', 'El modal conserva el id de la foto.');
  assert.strictEqual(document.getElementById('gb-foto-programar-fecha').value, '2026-10-05', 'El modal conserva la fecha al reprogramar.');
  assert.strictEqual(document.activeElement.id, 'gb-foto-programar-fecha', 'El foco inicial llega a la fecha programada.');
  modal.querySelector('[data-core-pines-modal-backdrop="1"]').click();
  assert.strictEqual(modal.hidden, false, 'El backdrop no descarta accidentalmente la programación.');
  window.gbFotoProgramarGuardar();
  assert(window.lastPost.url.includes('action=foto_programar'), 'Programar conserva foto_programar.');
  assert.deepStrictEqual({ ...window.lastPost.data }, { id: 17, fecha: '2026-10-05' }, 'Programar conserva id/fecha.');
  assert.strictEqual(modal.hidden, true, 'El éxito cierra el modal CorePines.');

  window.gbFotoDelete(17, '<img src=x onerror=1>');
  assert(!window.lastConfirm.message.includes('<img'), 'El texto de confirmación no inserta HTML de nombre.');
  assert(window.lastConfirm.message.includes('&lt;img'), 'El nombre dinámico se escapa como texto.');
  process.stdout.write('google_bussines_fotos_runtime_test: OK\n');
})().catch((error) => {
  process.stderr.write(error.stack + '\n');
  process.exitCode = 1;
});
