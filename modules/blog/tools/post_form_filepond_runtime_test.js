const assert = require('assert');
const fs = require('fs');
const path = require('path');
const { JSDOM } = require('jsdom');

const root = path.resolve(__dirname, '../../..');
const view = fs.readFileSync(path.join(__dirname, '../views/post_form.php'), 'utf8');
const fragment = view.match(/<script data-fragment-script="blog-post-form-def">([\s\S]*?)<\/script>/);
const mountScript = view.match(/<script data-fragment-script="blog-post-form-filepond">([\s\S]*?)<\/script>/);
if (!fragment || !mountScript) throw new Error('Faltan los scripts del formulario de post.');

const dom = new JSDOM('<!doctype html><form id="nxbg-post-form"><input id="nxbg-gallery-upload" type="file" data-core-filepond></form>', {
  runScripts: 'dangerously',
  pretendToBeVisual: true,
  url: 'https://crm.example.test/'
});
const { window } = dom;
const requests = [];
let mountedRoot = null;
window.crmAlpineFactory = () => {};
window.CoreFilePond = { mount(rootEl) { mountedRoot = rootEl; } };
window.FormData = class {
  constructor() { this.values = new Map(); }
  append(key, value) { this.values.set(key, value); }
  get(key) { return this.values.get(key); }
};
window.fetch = (url, options) => {
  requests.push({ url, options });
  return Promise.resolve({ json: () => Promise.resolve({ ok: true, path: 'uploads/gallery-test.jpg' }) });
};
window.eval(fragment[1]);
window.eval(mountScript[1]);

(async () => {
  assert.strictEqual(mountedRoot, window.document.getElementById('nxbg-post-form'), 'FilePond monta limitado al formulario fragmento.');
  const pond = { removed: null, removeFile(id) { this.removed = id; } };
  const fileItem = { id: 'gallery-1', file: new window.File(['image'], 'gallery.jpg', { type: 'image/jpeg' }) };
  const component = window.bgPostForm({ coverMode: 'url', gallery: [], mediaBase: '', apiBase: '/blog/api?op=staff_action&ajax=1', aiBase: '', saveUrl: '', blogId: 1 });
  component.toast = () => {};
  component.handleGalleryFilePond({ detail: { input: window.document.getElementById('nxbg-gallery-upload'), pond, fileItem } });
  await new Promise((resolve) => window.setTimeout(resolve, 0));

  assert.strictEqual(requests.length, 1, 'La selección de galería inicia una única petición.');
  assert.strictEqual(requests[0].url, '/blog/api?op=staff_action&ajax=1&do=blog_upload_image', 'Se conserva el endpoint JSON de subida Blog.');
  assert.strictEqual(requests[0].options.body.get('file'), fileItem.file, 'El endpoint recibe el campo multipart file existente.');
  assert.deepStrictEqual(component.gallery, ['uploads/gallery-test.jpg'], 'La ruta devuelta se añade a gallery_json.');
  assert.strictEqual(pond.removed, fileItem.id, 'FilePond se limpia tras concluir la petición.');
  dom.window.close();
  console.log('OK: La galería CoreFilePond conserva endpoint, payload y estado del editor.');
})().catch((error) => {
  console.error(error);
  dom.window.close();
  process.exitCode = 1;
});
