const fs = require('fs');
const path = require('path');
const { JSDOM } = require('jsdom');

const root = path.resolve(__dirname, '..');
const source = fs.readFileSync(path.join(root, 'modules/correduria_seguros/views/importacion.php'), 'utf8');
const fragment = source.match(/<script data-fragment-script="cs-importacion">([\s\S]*?)<\/script>/);
if (!fragment) throw new Error('No se encontró el script de Importación.');

const body = fragment[1]
  .replace(/<\?= htmlspecialchars\(ui_button_classes\('primary', 'sm'\), ENT_QUOTES\) \?>/g, 'ui-button-primary-sm')
  .replace(/<\?= htmlspecialchars\(ui_button_classes\('secondary', 'sm'\), ENT_QUOTES\) \?>/g, 'ui-button-secondary-sm')
  .replace(/<\?= htmlspecialchars\(ui_badge_classes\('([^']+)', '([^']+)', '([^']+)'\), ENT_QUOTES\) \?>/g, 'ui-badge-$1-$2-$3')
  .replace(/<\?= htmlspecialchars\(ui_badge_skin_classes\('([^']+)', '([^']+)'\), ENT_QUOTES\) \?>/g, 'ui-badge-skin-$1-$2');
const dom = new JSDOM(`<!doctype html><body>
  <label><input type="radio" name="cs-imp-entity" value="clientes" checked onchange="csImpReset()"></label>
  <label><input type="radio" name="cs-imp-entity" value="polizas" onchange="csImpReset()"></label>
  <input type="file" id="cs-imp-file" accept=".csv,.txt" data-core-filepond data-core-filepond-allow-image-preview="false" data-core-filepond-store-as-file="true" data-core-filepond-multiple="false" data-core-filepond-max-files="1" data-core-filepond-max-file-size="16MB">
  <div id="cs-imp-preview" class="hidden"></div><div id="cs-imp-placeholder"></div>
</body>`, { runScripts: 'dangerously', pretendToBeVisual: true, url: 'http://localhost/' });

const { window } = dom;
const ponds = [];
window.FilePond = {
  registerPlugin() {},
  create(input, config) {
    const pond = { input, config, handlers: {}, on(event, handler) { this.handlers[event] = handler; }, destroy() {} };
    ponds.push(pond);
    return pond;
  }
};
window.csToast = () => {};
window.htmx = { ajax: (...args) => { window.lastHtmx = args; } };
window.open = (url, target) => { window.lastOpen = { url, target }; };
window.fetch = (url, options) => {
  window.lastFetch = { url, options };
  return Promise.resolve({ json: () => Promise.resolve(window.previewResponse) });
};
window.csPost = (url, payload, callback) => { window.lastPost = { url, payload }; callback({ ok: true }); };
window.eval(fs.readFileSync(path.join(root, 'assets/js/core-filepond.js'), 'utf8'));
window.eval(body);

function assert(condition, message) {
  if (!condition) throw new Error(message);
  process.stdout.write(`[PASS] ${message}\n`);
}

(async () => {
  await window.CoreFilePond.mount(window.document.body);
  const input = window.document.getElementById('cs-imp-file');
  assert(ponds.length === 1 && ponds[0].config.storeAsFile && ponds[0].config.allowMultiple === false && ponds[0].config.maxFiles === 1, 'CoreFilePond monta un único archivo conservando el input fuente multipart.');
  assert(ponds[0].config.acceptedFileTypes.join(',') === '.csv,.txt' && ponds[0].config.maxFileSize === '16MB' && ponds[0].config.allowImagePreview === false, 'CoreFilePond limita el control a CSV/TXT sin previsualización de imagen.');

  const file = new window.File(['nombre,email\nAna,ana@example.test'], 'clientes.csv', { type: 'text/csv' });
  Object.defineProperty(input, 'files', { configurable: true, value: [file] });
  window.document.querySelector('input[name="cs-imp-entity"][value="polizas"]').checked = true;
  window.previewResponse = { ok: true, token: 'preview-token', entity_label: 'Pólizas', counts: { total: 2, valid: 1, duplicates: 1, errors: 0 }, capped: true, sample: [['POL-1']], errors: [{ line: 3, reason: 'Duplicada', kind: 'duplicate' }] };
  window.csImpAnalyze();
  await new Promise((resolve) => window.setTimeout(resolve, 0));
  const upload = window.lastFetch.options.body;
  assert(window.lastFetch.url.includes('action=imp_preview') && window.lastFetch.options.method === 'POST', 'El análisis conserva imp_preview por POST.');
  assert(upload.get('entity') === 'polizas' && upload.get('file').name === 'clientes.csv', 'La entidad seleccionada y el archivo siguen en el FormData con nombres entity/file.');
  assert(window.document.getElementById('cs-imp-placeholder').classList.contains('hidden'), 'El placeholder se oculta durante la previsualización.');
  assert(window.document.querySelector('#cs-imp-preview button[onclick="csImpCommit()"]').className === 'ui-button-primary-sm', 'La acción dinámica de confirmar consume la clase oficial primaria.');
  assert(window.document.querySelector('#cs-imp-preview button[onclick="csImpReset()"]').className === 'ui-button-secondary-sm', 'La acción dinámica de cancelar consume la clase oficial secundaria.');
  assert(window.document.querySelector('#cs-imp-preview a[href*="action=imp_errors"]').className === 'ui-button-secondary-sm', 'La descarga dinámica de rechazadas consume la clase oficial secundaria.');
  const rejectedLine = window.document.querySelector('#cs-imp-preview li span');
  assert(rejectedLine.className.includes('ui-badge-skin-neutral-soft') && rejectedLine.textContent === 'L3', 'La línea rechazada conserva número monoespaciado y delega la piel neutral al core.');
  assert(window.document.querySelector('#cs-imp-preview [data-ds-tone="warning"]')?.textContent.includes('5.000 filas'), 'El aviso de límite conserva su condición y declara tono warning de Theme V2.');
  assert(window.document.querySelector('#cs-imp-preview [data-ds-accent="danger"][data-ds-accent-role="text"]')?.textContent === 'Filas rechazadas', 'El encabezado de filas rechazadas declara tono danger sin paleta fija.');

  window.csImpTemplate();
  assert(window.lastOpen.url.includes('action=imp_template&entity=polizas') && window.lastOpen.target === '_blank', 'La plantilla conserva entidad y navegación en pestaña nueva.');
  window.csImpCommit();
  assert(window.lastPost.url.includes('action=imp_commit') && window.lastPost.payload.token === 'preview-token', 'La confirmación conserva imp_commit y el token validado.');
  assert(window.lastHtmx[0] === 'GET' && window.lastHtmx[1].includes('tab=historial') && window.lastHtmx[2].target === '#main-content', 'El éxito mantiene la recarga HTMX del historial en main-content.');
})().catch((error) => {
  process.stderr.write(`${error.stack || error}\n`);
  process.exitCode = 1;
});
