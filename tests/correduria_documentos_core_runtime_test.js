const fs = require('fs');
const path = require('path');
const { JSDOM } = require('jsdom');

const root = path.resolve(__dirname, '..');
const source = fs.readFileSync(path.join(root, 'modules/correduria_seguros/views/documentos.php'), 'utf8');
const fragment = source.match(/<script data-fragment-script="cs-documentos">([\s\S]*?)<\/script>/);
if (!fragment) throw new Error('No se encontró el script de Gestión Documental.');

const dom = new JSDOM(`<!doctype html><body>
  <form id="cs-doc-filters"><select name="cli" data-core-select data-core-select-search="true"><option value="">Todos</option><option value="12">Cliente Doce</option></select></form>
  <select id="cs-doc-bulk-vis" data-core-select><option value="">Visibilidad</option><option value="1">Mostrar</option></select>
  <select id="cs-doc-bulk-type" data-core-select><option value="">Tipo</option><option value="poliza">Póliza</option></select>
  <div id="cs-doc-upload-modal" class="hidden"></div><form id="cs-doc-upload-form"><input type="file" name="file" accept=".pdf,.jpg,.jpeg,.png,.docx,.xlsx,.csv,.txt" data-core-filepond data-core-filepond-store-as-file="true" data-core-filepond-multiple="false" data-core-filepond-max-files="1" data-core-filepond-max-file-size="20MB" data-core-filepond-allow-image-preview="false" data-core-filepond-accepted-file-types=".pdf,.jpg,.jpeg,.png,.docx,.xlsx,.csv,.txt"><input name="title"></form>
  <div id="cs-doc-nv-modal" class="hidden"></div><form id="cs-doc-nv-form"><input type="hidden" name="id"><input type="file" name="file" data-core-filepond data-core-filepond-store-as-file="true" data-core-filepond-max-file-size="20MB"><input name="title"></form>
  <div id="cs-doc-edit-modal" class="hidden"></div><form id="cs-doc-edit-form"><input type="hidden" name="id"><input name="title"><select name="document_type" data-core-select><option value="otro">Otro</option><option value="poliza">Póliza</option></select><select name="client_id" data-core-select data-core-select-search="true"><option value="0">Ninguno</option><option value="12">Cliente Doce</option></select><select name="policy_id" data-core-select data-core-select-search="true"><option value="0">Ninguna</option><option value="34">Póliza 34</option></select><select name="siniestro_id" data-core-select data-core-select-search="true"><option value="0">Ninguno</option><option value="56">Siniestro 56</option></select><input name="expiry_date" type="date"><textarea name="notes"></textarea><input type="hidden" name="is_client_visible" value="0"><input type="checkbox" name="is_client_visible" value="1"></form>
  <button id="edit-doc" data-doc='{"id":71,"title":"Anexo","document_type":"poliza","client_id":12,"policy_id":34,"siniestro_id":56,"expiry_date":"2027-03-04","notes":"Nota","is_client_visible":1}'></button>
</body>`, { runScripts: 'dangerously', pretendToBeVisual: true, url: 'http://localhost/' });

const { window } = dom;
const ponds = [];
window.FilePond = {
  registerPlugin() {},
  create(input, config) {
    const pond = { input, config, handlers: {}, destroyed: 0, on(event, handler) { this.handlers[event] = handler; }, destroy() { this.destroyed += 1; } };
    ponds.push(pond);
    return pond;
  }
};
window.csPost = (url, payload, callback) => { window.lastPost = { url, payload }; if (callback) callback({ ok: true }); };
window.csReload = (target) => { window.lastReload = target; };
window.csSelectedIds = () => [71, 72];
window.csToast = () => {};
window.csConfirm = () => {};
window.eval(fs.readFileSync(path.join(root, 'assets/js/core-select.js'), 'utf8'));
window.eval(fs.readFileSync(path.join(root, 'assets/js/core-filepond.js'), 'utf8'));
window.eval(fragment[1]);

function assert(condition, message) {
  if (!condition) throw new Error(message);
  process.stdout.write(`[PASS] ${message}\n`);
}

(async () => {
  const doc = window.document;
  await window.CoreSelect.mount(doc);
  await window.CoreFilePond.mount(doc);

  const uploadInput = doc.querySelector('#cs-doc-upload-form input[type=file]');
  const firstPond = uploadInput._coreFilePondInstance;
  assert(firstPond.config.storeAsFile && firstPond.config.maxFileSize === '20MB' && firstPond.config.acceptedFileTypes.includes('.pdf'), 'CoreFilePond recibe el contrato de tamaño, formatos y envío como archivo.');
  assert(firstPond.config.allowImagePreview === false, 'CoreFilePond conserva desactivada la previsualización de imagen.');

  firstPond.handlers.addfile(null, { file: { name: 'condiciones.pdf' } });
  assert(doc.querySelector('#cs-doc-upload-form [name=title]').value === 'condiciones', 'El evento core:filepond:addfile prefija el título sin extensión.');
  doc.querySelector('#cs-doc-upload-form [name=title]').value = 'Título manual';
  firstPond.handlers.addfile(null, { file: { name: 'otro.pdf' } });
  assert(doc.querySelector('#cs-doc-upload-form [name=title]').value === 'Título manual', 'El nombre de archivo no pisa un título escrito por el usuario.');

  window.csDocOpenUpload();
  await new Promise((resolve) => window.setTimeout(resolve, 0));
  assert(uploadInput._coreFilePondInstance !== firstPond && firstPond.destroyed === 1, 'Abrir subida reinicia el control mediante CoreFilePond.remount.');

  window.csDocOpenEdit(doc.getElementById('edit-doc'));
  await new Promise((resolve) => window.setTimeout(resolve, 0));
  const editForm = doc.getElementById('cs-doc-edit-form');
  const payload = new window.FormData(editForm);
  assert(payload.get('document_type') === 'poliza' && payload.get('client_id') === '12' && payload.get('policy_id') === '34' && payload.get('siniestro_id') === '56', 'La edición rehidrata selects CoreSelect después del reset y los serializa correctamente.');
  assert(payload.get('expiry_date') === '2027-03-04' && payload.get('notes') === 'Nota' && payload.getAll('is_client_visible').join(',') === '0,1', 'La edición conserva metadatos y contrato de visibilidad.');
  assert(editForm.querySelector('[name=client_id]').__coreSelectPinesWrapper.querySelector('[data-core-select-pines-label]').textContent === 'Cliente Doce', 'El trigger PineUI refleja el vínculo enviado.');

  const typeSelect = doc.getElementById('cs-doc-bulk-type');
  typeSelect.value = 'poliza';
  typeSelect.dispatchEvent(new window.Event('change', { bubbles: true }));
  assert(window.lastPost.url.endsWith('action=doc_bulk') && window.lastPost.payload.type === 'poliza' && window.lastPost.payload.ids.join(',') === '71,72', 'La acción masiva conserva endpoint, operación y seleccionados.');
  assert(typeSelect.value === '', 'Limpiar una acción masiva resincroniza el control nativo CoreSelect.');

  assert(!doc.querySelector('[data-cs-dropzone]'), 'El DOM usa FilePond sin zona drag-and-drop paralela.');
})().catch((error) => {
  process.stderr.write(`${error.stack || error}\n`);
  process.exitCode = 1;
});
