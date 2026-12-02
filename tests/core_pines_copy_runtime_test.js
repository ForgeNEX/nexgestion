const assert = require('assert');
const fs = require('fs');
const path = require('path');
const { JSDOM } = require('jsdom');

const root = path.resolve(__dirname, '..');
const corePinesJs = fs.readFileSync(path.join(root, 'assets/js/core-pines.js'), 'utf8');
const ticketView = fs.readFileSync(path.join(root, 'views/tickets_view.php'), 'utf8');

function createRuntime() {
  const dom = new JSDOM('<!doctype html><html><body><button id="trigger" type="button">Copiar</button></body></html>', {
    runScripts: 'outside-only',
    pretendToBeVisual: true,
    url: 'https://crm.test/admin.php?view=tickets_view&id=42',
  });
  dom.window.eval(corePinesJs);
  return dom;
}

(async () => {
  let dom = createRuntime();
  let copied = '';
  Object.defineProperty(dom.window.navigator, 'clipboard', {
    configurable: true,
    value: {
      writeText: async (value) => {
        copied = value;
      },
    },
  });
  const clipboardResult = await dom.window.CorePines.copyText({
    value: 'https://crm.test/admin.php?view=tickets_view&id=42',
    successMessage: 'Enlace copiado.',
  });
  assert.strictEqual(clipboardResult, true, 'copyText resuelve true cuando Clipboard API copia correctamente.');
  assert.strictEqual(copied, 'https://crm.test/admin.php?view=tickets_view&id=42', 'copyText entrega el valor exacto al portapapeles.');
  assert.strictEqual(
    dom.window.document.querySelector('.core-pines-toast__msg').textContent,
    'Enlace copiado.',
    'copyText usa el feedback único de CorePines.'
  );
  dom.window.close();

  dom = createRuntime();
  let fallbackValue = '';
  Object.defineProperty(dom.window.navigator, 'clipboard', {
    configurable: true,
    value: {
      writeText: async () => {
        throw new Error('denied');
      },
    },
  });
  dom.window.document.execCommand = (command) => {
    fallbackValue = dom.window.document.querySelector('textarea')?.value || '';
    return command === 'copy';
  };
  const fallbackResult = await dom.window.CorePines.copyText({
    value: 'PIN 1234',
    successMessage: false,
  });
  assert.strictEqual(fallbackResult, true, 'copyText usa textarea como fallback cuando Clipboard API falla.');
  assert.strictEqual(fallbackValue, 'PIN 1234', 'El fallback copia el texto solicitado.');
  assert.strictEqual(dom.window.document.querySelector('textarea'), null, 'El textarea temporal se elimina después de copiar.');
  dom.window.close();

  dom = createRuntime();
  Object.defineProperty(dom.window.navigator, 'clipboard', {
    configurable: true,
    value: undefined,
  });
  dom.window.document.execCommand = () => false;
  const failedResult = await dom.window.CorePines.copyText({
    value: 'sin soporte',
    errorMessage: 'No se pudo copiar el enlace.',
  });
  assert.strictEqual(failedResult, false, 'copyText resuelve false cuando no hay mecanismo de copia disponible.');
  assert.strictEqual(
    dom.window.document.querySelector('.core-pines-toast__msg').textContent,
    'No se pudo copiar el enlace.',
    'copyText muestra el mensaje de error del dominio.'
  );
  dom.window.close();

  assert.match(ticketView, /CorePines\.copyText\(\{/);
  assert.doesNotMatch(
    ticketView.slice(ticketView.indexOf("label: 'Copiar enlace'"), ticketView.indexOf("label: 'Volver a lista'")),
    /navigator\.clipboard/,
    'Tickets delega la copia de enlaces en CorePines y no conserva Clipboard API local.'
  );

  console.log('core_pines_copy_runtime_test: OK');
})().catch((error) => {
  console.error(error);
  process.exitCode = 1;
});
