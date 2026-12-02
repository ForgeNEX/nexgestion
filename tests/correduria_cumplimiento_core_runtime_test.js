const fs = require('fs');
const path = require('path');
const { JSDOM } = require('jsdom');

const root = path.resolve(__dirname, '..');
const source = fs.readFileSync(path.join(root, 'modules/correduria_seguros/views/cumplimiento.php'), 'utf8');
const fragment = source.match(/<script data-fragment-script="cs-cumplimiento">([\s\S]*?)<\/script>/);
if (!fragment) throw new Error('No se encontró el script de Cumplimiento.');

const dom = new JSDOM(`<!doctype html><body>
  <form id="cs-cum-filters"><select name="cli" data-core-select data-core-select-search="true"><option value="">Todos</option><option value="7">Asegurado Siete</option></select><select name="tp" data-core-select><option value="">Todos</option><option value="ipid">IPID</option></select><select name="st" data-core-select><option value="">Todos</option><option value="pendiente">Pendiente</option></select><select name="fi" data-core-select><option value="">Todos</option><option value="con">Con fichero</option></select><select name="cad" data-core-select><option value="">Todas</option><option value="cad">Caducados</option></select></form>
  <form id="cs-rgpd-filters"><select name="g" data-core-select><option value="">Todos</option><option value="con">Con consentimiento</option></select></form>
  <div id="cs-cum-save-modal" class="hidden"><span id="cs-cum-save-title"></span></div>
  <form id="cs-cum-save-form">
    <input type="hidden" name="id" value="0">
    <select name="doc_type" data-core-select data-core-select-search="true"><option value="otros">Otros</option><option value="ipid">IPID</option></select>
    <select name="status" data-core-select data-core-select-search="true"><option value="pendiente">Pendiente</option><option value="firmado">Firmado</option></select>
    <select name="client_id" data-core-select data-core-select-search="true"><option value="0">Selecciona asegurado</option><option value="7">Asegurado Siete</option></select>
    <select name="policy_id" data-core-select data-core-select-search="true"><option value="0">Sin póliza</option><option value="19">Póliza 19</option></select>
    <input name="expiry_date" type="date"><textarea name="notes"></textarea>
    <input type="file" name="file" accept=".pdf,.jpg,.jpeg,.png,.docx,.xlsx,.csv,.txt" data-core-filepond data-core-filepond-store-as-file="true" data-core-filepond-multiple="false" data-core-filepond-max-files="1" data-core-filepond-max-file-size="20MB" data-core-filepond-allow-image-preview="false" data-core-filepond-accepted-file-types=".pdf,.jpg,.jpeg,.png,.docx,.xlsx,.csv,.txt">
  </form>
  <button id="edit-doc" data-doc='{"id":61,"doc_type":"ipid","status":"firmado","client_id":7,"policy_id":19,"expiry_date":"2027-04-05","notes":"Conservar nota"}'></button>
  <div id="cs-cum-sign-modal" class="hidden"><span id="cs-cum-sign-label"></span></div>
  <form id="cs-cum-sign-form"><input type="hidden" name="id" value="0"><input type="date" name="signed_date" value="2026-09-23"><input name="signer"></form>
  <button id="sign-doc" data-id="61" data-label="IPID"></button>
  <div id="cs-cum-grant-modal" class="hidden"><span id="cs-cum-grant-count"></span></div>
  <form id="cs-cum-grant-form"><input type="date" name="date" value="2026-09-23"></form>
  <div id="cs-cum-tpl-modal" class="hidden"></div>
  <form id="cs-cum-tpl-form"><select name="type" data-core-select><option value="ipid">IPID</option><option value="dip">DIP</option></select><select name="client_id" data-core-select data-core-select-search="true"><option value="0">Plantilla en blanco</option><option value="7">Asegurado Siete</option></select><select name="policy_id" data-core-select data-core-select-search="true"><option value="0">Sin póliza</option><option value="19">Póliza 19</option></select></form>
  <form id="dgsfp-form"><input name="settings[dgsfp_registration]" value="J-123"><input name="settings[dgsfp_rc_policy]" value="RC-456"><input name="settings[dgsfp_financial_capacity]" value="80000"></form>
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
window.csToast = () => {};
window.csConfirm = (_message, callback) => { window.confirmCallback = callback; };
window.htmx = { ajax: (...args) => { window.lastHtmxAjax = args; } };
window.open = (url, target) => { window.opened = { url, target }; };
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
  assert(Array.from(doc.querySelectorAll('select[data-core-select]')).every((select) => select.dataset.coreSelectMounted === '1'), 'Todos los selects visibles del fragmento se montan con CoreSelect.');

  const upload = doc.querySelector('#cs-cum-save-form [name=file]');
  const initialPond = upload._coreFilePondInstance;
  assert(initialPond.config.storeAsFile && initialPond.config.maxFileSize === '20MB' && initialPond.config.acceptedFileTypes.length === 8, 'CoreFilePond aplica el almacenamiento multipart, límite y ocho tipos permitidos.');
  assert(initialPond.config.allowImagePreview === false, 'La carga conserva la presentación previa sin preview de imagen.');

  const filter = doc.querySelector('#cs-cum-filters [name=cli]');
  window.CoreSelect.setValue(filter, '7');
  assert(new window.FormData(doc.getElementById('cs-cum-filters')).get('cli') === '7', 'El filtro PineUI conserva el parámetro cli de HTMX.');

  window.csCumOpenEdit(doc.getElementById('edit-doc'));
  await new Promise((resolve) => window.setTimeout(resolve, 0));
  const saveForm = doc.getElementById('cs-cum-save-form');
  let data = new window.FormData(saveForm);
  assert(data.get('id') === '61' && data.get('doc_type') === 'ipid' && data.get('status') === 'firmado', 'Editar restablece tipo y estado tras el reset asíncrono de CoreSelect.');
  assert(data.get('client_id') === '7' && data.get('policy_id') === '19' && data.get('expiry_date') === '2027-04-05' && data.get('notes') === 'Conservar nota', 'Editar conserva vínculos, fecha y notas en FormData.');
  assert(saveForm.elements.client_id.__coreSelectPinesWrapper.querySelector('[data-core-select-pines-label]').textContent === 'Asegurado Siete', 'El trigger PineUI y el valor fuente muestran el mismo cliente.');
  assert(upload._coreFilePondInstance !== initialPond && initialPond.destroyed === 1, 'Abrir alta/edición reinicia el upload con CoreFilePond.remount.');

  window.csCumSaveSubmit({ preventDefault() {}, target: saveForm });
  assert(window.lastPost.url.endsWith('action=cum_save') && window.lastPost.payload.get('client_id') === '7' && window.lastPost.payload.get('policy_id') === '19', 'Guardar conserva la acción y los vínculos serializados.');
  assert(window.lastReload === '#cs-cum-region', 'Guardar recarga la región documental original.');

  window.csCumOpenNew();
  await new Promise((resolve) => window.setTimeout(resolve, 0));
  data = new window.FormData(saveForm);
  assert(data.get('id') === '0' && data.get('status') === 'pendiente' && data.get('client_id') === '0', 'Nuevo conserva defaults de alta después del reset del core.');

  window.csCumOpenSign(doc.getElementById('sign-doc'));
  const signForm = doc.getElementById('cs-cum-sign-form');
  window.csCumSignSubmit({ preventDefault() {}, target: signForm });
  assert(window.lastPost.url.endsWith('action=cum_sign') && window.lastPost.payload.get('id') === '61' && window.lastPost.payload.get('signed_date') === '2026-09-23', 'La firma mantiene endpoint, id y fecha en su multipart/form payload.');

  window.csCumGrantOpen([7, 8]);
  const grantForm = doc.getElementById('cs-cum-grant-form');
  window.csCumGrantSubmit({ preventDefault() {}, target: grantForm });
  assert(window.lastPost.url.endsWith('action=cum_gdpr_bulk') && window.lastPost.payload.op === 'grant' && window.lastPost.payload.ids.join(',') === '7,8', 'El consentimiento masivo conserva la operación y la lista de IDs.');

  window.csCumOpenTpl();
  const tplForm = doc.getElementById('cs-cum-tpl-form');
  window.CoreSelect.setValue(tplForm.elements.client_id, '7');
  window.CoreSelect.setValue(tplForm.elements.policy_id, '19');
  window.csCumTplSubmit({ preventDefault() {}, target: tplForm });
  assert(window.opened.url.includes('&type=ipid&client_id=7&policy_id=19') && window.opened.target === '_blank', 'Generar plantilla serializa las opciones CoreSelect sin cambiar la URL.');

  window.csCumDgsfpSave({ preventDefault() {}, target: doc.getElementById('dgsfp-form') });
  assert(window.lastPost.url.endsWith('action=settings_save') && window.lastPost.payload.get('settings[dgsfp_registration]') === 'J-123', 'El registro DGSFP conserva el envelope settings[clave].');
  assert(window.lastHtmxAjax[0] === 'GET' && window.lastHtmxAjax[2].target === '#main-content', 'Tras guardar, el refresh DGSFP conserva su navegación HTMX.');
})().catch((error) => {
  process.stderr.write(`${error.stack || error}\n`);
  process.exitCode = 1;
});
