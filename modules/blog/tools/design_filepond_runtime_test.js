const assert = require('assert');
const fs = require('fs');
const path = require('path');
const { JSDOM } = require('jsdom');

const root = path.resolve(__dirname, '../../..');
const view = fs.readFileSync(path.join(__dirname, '../views/design.php'), 'utf8');
const fragment = view.match(/<script data-fragment-script="blog-design">([\s\S]*?)<\/script>/);
if (!fragment) throw new Error('No se encontró el script de blog_design.');

const dom = new JSDOM(`<!doctype html><html><body>
  <div id="nxbg-design" data-module-root="blog">
    <form id="nxbg-design-form" data-api-upload="/modules/blog/api.php?action=blog_upload_image">
      <input id="nxbg-bg-img" name="theme_bg_image">
      <input id="nxbg-header-img" name="theme_header_image">
      <input id="nxbg-bg-upload" type="file" data-core-filepond data-core-filepond-store-as-file="false" data-core-filepond-max-file-size="25MB" data-core-filepond-accepted-file-types=".jpg,.jpeg,.png,.gif,.webp,.avif,.svg">
      <input id="nxbg-header-upload" type="file" data-core-filepond data-core-filepond-store-as-file="false" data-core-filepond-max-file-size="25MB" data-core-filepond-accepted-file-types=".jpg,.jpeg,.png,.gif,.webp,.avif,.svg">
    </form>
  </div>
</body></html>`, { runScripts: 'dangerously', pretendToBeVisual: true, url: 'http://localhost/' });

const { window } = dom;
const document = window.document;
const ponds = [];
const requests = [];
window.CRMAssetLoader = { load: () => Promise.resolve() };
window.FilePond = {
  registerPlugin() {},
  create(input, config) {
    const pond = {
      input,
      config,
      handlers: {},
      on(name, callback) { this.handlers[name] = callback; },
      removeFile(id) { this.removed = id; },
      destroy() {}
    };
    ponds.push(pond);
    return pond;
  }
};
window.fetch = (url, options) => {
  requests.push({ url, options });
  return Promise.resolve({ json: () => Promise.resolve({ ok: true, path: 'uploads/design-test.jpg' }) });
};

window.eval(fs.readFileSync(path.join(root, 'assets/js/core-filepond.js'), 'utf8'));
window.eval(fragment[1]);
const tick = () => new Promise((resolve) => window.setTimeout(resolve, 20));

(async () => {
  await window.CoreFilePond.mount(document.getElementById('nxbg-design'));
  assert.strictEqual(ponds.length, 2, 'CoreFilePond monta los dos inputs del módulo.');
  assert(ponds.every((pond) => pond.config.storeAsFile === false && pond.config.maxFileSize === '25MB'), 'La subida instantánea propia conserva el límite de 25 MB sin usar el submit del formulario.');
  assert(ponds.every((pond) => pond.config.server === undefined), 'El upload mantiene el endpoint JSON existente fuera del protocolo server.process de FilePond.');

  const file = new window.File(['image'], 'fondo.jpg', { type: 'image/jpeg' });
  const item = { id: 'pond-bg-1', file };
  ponds[0].handlers.addfile(null, item);
  await tick();

  assert.strictEqual(requests.length, 1, 'core:filepond:addfile inicia una sola carga.');
  assert.strictEqual(requests[0].url, '/modules/blog/api.php?action=blog_upload_image', 'Se conserva el endpoint Blog.');
  assert.strictEqual(requests[0].options.body.get('file'), file, 'Se conserva el campo multipart `file`.');
  assert.strictEqual(document.getElementById('nxbg-bg-img').value, 'uploads/design-test.jpg', 'La respuesta actual del endpoint rellena la URL de fondo.');
  assert.strictEqual(ponds[0].removed, item.id, 'La superficie FilePond se limpia después de la respuesta.');
  assert.strictEqual(ponds[1].removed, undefined, 'La carga de fondo no limpia el pond del banner.');

  console.log('OK: CoreFilePond conserva el upload JSON de Blog, su payload multipart y el destino del campo.');
  dom.window.close();
})().catch((error) => {
  console.error(error);
  dom.window.close();
  process.exitCode = 1;
});
