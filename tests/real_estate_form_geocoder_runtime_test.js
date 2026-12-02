const assert = require('assert');
const { execFileSync } = require('child_process');
const fs = require('fs');
const path = require('path');
const { JSDOM } = require('jsdom');

const base = path.resolve(__dirname, '..');
const html = execFileSync('php', ['tests/real_estate_form_uix_contract_test.php', '--render'], {
  cwd: base,
  encoding: 'utf8',
  maxBuffer: 8 * 1024 * 1024,
});
const pines = fs.readFileSync(path.join(base, 'assets/js/core-pines.js'), 'utf8');
const mountedRoots = [];
const maliciousName = '<img id="geocoder-xss" src=x onerror="window.__xss = true"> <script>window.__xss = true</script>';

const dom = new JSDOM(`<!doctype html><html><body><main id="main-content">${html}</main></body></html>`, {
  runScripts: 'outside-only',
  pretendToBeVisual: true,
  url: 'http://localhost/admin.php',
});

async function main() {
  const { window } = dom;
  window.eval(pines);
  for (const name of ['CoreSelect', 'CoreFilePond', 'CoreDatepicker', 'CoreMask']) {
    window[name] = { mount(root) { mountedRoots.push(root); } };
  }
  window.CoreTagify = { initInput() { return null; } };
  window.CoreRichEditor = {
    createEditor: async () => ({}),
    syncHidden: async () => {},
  };
  window.CRMAssetLoader = { load: async () => {} };
  window.CoreGeoMap = {
    create(node, options) {
      window.__map = {
        options,
        points: [],
        setPoints(points) { this.points = points; },
        map: { setView() {}, invalidateSize() {} },
      };
      return window.__map;
    },
  };
  Object.defineProperty(window.HTMLElement.prototype, 'clientWidth', { configurable: true, get: () => 500 });
  Object.defineProperty(window.HTMLElement.prototype, 'clientHeight', { configurable: true, get: () => 420 });
  window.fetch = async () => ({
    ok: true,
    status: 200,
    json: async () => ({
      ok: true,
      items: [{ display_name: maliciousName, type: 'house', lat: '40.1234567', lon: '-3.1234567', address: {} }],
    }),
  });
  const root = window.document.querySelector('[data-real-estate-form-root="1"]');
  assert(root, 'El fragmento real del formulario se renderiza.');
  window.document.querySelectorAll('script[data-fragment-script]').forEach((script) => window.eval(script.textContent));
  assert(mountedRoots.length === 4 && mountedRoots.every((item) => item === root), 'Las primitivas se montan dentro de la raíz del fragmento.');

  const locationTab = root.querySelector('#re-property-tab-location');
  const locationPanel = root.querySelector('#re-property-panel-location');
  locationTab.click();
  assert(locationTab.getAttribute('aria-selected') === 'true' && !locationPanel.hidden, 'CorePines activa la pestaña de ubicación y su panel.');

  const address = root.querySelector('#re-address-input');
  address.value = 'Calle de prueba 12, Madrid';
  address.dispatchEvent(new window.Event('input', { bubbles: true }));
  await new Promise((resolve) => window.setTimeout(resolve, 380));

  const suggestion = root.querySelector('#re-address-suggestions button');
  assert(suggestion, 'El geocoder muestra la respuesta simulada.');
  assert(suggestion.textContent.includes(maliciousName), 'El contenido remoto aparece como texto literal.');
  assert(!root.querySelector('#geocoder-xss') && !window.__xss, 'La respuesta remota no crea HTML ejecutable ni elementos inyectados.');
  suggestion.click();

  assert(root.querySelector('input[name="latitude"]').value === '40.1234567', 'La sugerencia actualiza la latitud.');
  assert(root.querySelector('input[name="longitude"]').value === '-3.1234567', 'La sugerencia actualiza la longitud.');
  assert(window.__map && window.__map.points[0].lat === 40.1234567, 'El evento local mueve el pin del mapa.');
  assert(!root.querySelector('#re-address-suggestions button'), 'Al elegir una sugerencia se limpia la lista.');

  dom.window.close();
  console.log('real_estate_form_geocoder_runtime_test: OK (JSDOM, CorePines, XSS y mapa)');
}

main().catch((error) => {
  dom.window.close();
  console.error(error);
  process.exitCode = 1;
});
