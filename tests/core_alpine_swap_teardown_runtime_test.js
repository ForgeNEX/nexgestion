/**
 * La primitiva de desmontaje, ejecutada de verdad contra el Alpine real.
 *
 * Comprueba las dos mitades del contrato de
 * assets/js/core-alpine-swap-teardown.js:
 *  - desmonta los componentes que HTMX va a retirar (los DESCENDIENTES del
 *    objetivo), que es el problema que cuatro modulos intentaban resolver por
 *    su cuenta: efectos huerfanos que revientan a mitad del swap;
 *  - deja intacto EL OBJETIVO, que en un swap `innerHTML` sobrevive. Destruirlo
 *    era lo que mataba el componente del lateral del CRM.
 */

const fs = require('fs');
const path = require('path');
const { JSDOM } = require('jsdom');

const read = (...p) => fs.readFileSync(path.join(__dirname, '..', ...p), 'utf8');
const alpineSource = read('assets', 'vendor', 'alpine', 'alpine.min.js');
const teardownSource = read('assets', 'js', 'core-alpine-swap-teardown.js');

let failures = 0;
const assert = (ok, message) => {
  if (!ok) { failures++; console.log(`[FAIL] ${message}`); return; }
  console.log(`[PASS] ${message}`);
};

const dom = new JSDOM(`<!doctype html>
<html><body>
  <div id="contenedor" x-data="{ vivo: true }" :class="vivo ? 'is-on' : 'is-off'">
    <div id="hijo" x-data="{ n: 0 }" :class="n > 0 ? 'hijo-on' : 'hijo-off'"></div>
  </div>
</body></html>`, { runScripts: 'outside-only', pretendToBeVisual: true, url: 'http://localhost/admin.php' });

const { window } = dom;
window.eval(alpineSource);
window.eval(teardownSource);

const settle = () => new Promise((resolve) => window.setTimeout(resolve, 0));

(async () => {
  await settle();
  const contenedor = window.document.getElementById('contenedor');
  const hijo = window.document.getElementById('hijo');
  assert(contenedor.classList.contains('is-on'), 'Arranque: el contenedor proyecta su estado.');
  assert(hijo._x_effects && hijo._x_effects.size > 0, 'Arranque: el hijo tiene efectos reactivos vivos.');

  // El swap que dispara HTMX sobre #contenedor (innerHTML).
  window.document.dispatchEvent(new window.CustomEvent('htmx:beforeSwap', {
    detail: { target: contenedor },
  }));

  // destroyTree deja el dataStack pero VACIA los efectos: eso es lo que evita
  // que un x-for huerfano dispare sobre un nodo ya retirado.
  assert(!!hijo._x_effects && hijo._x_effects.size === 0,
    'El descendiente queda sin efectos antes del swap: es lo que se venia a arreglar.');
  const hijoData = hijo._x_dataStack && hijo._x_dataStack[0];
  const claseHijo = hijo.className;
  if (hijoData) { hijoData.n = 5; }
  await settle();
  assert(hijo.className === claseHijo, 'Y ya no reacciona: su binding esta muerto de verdad.');

  // Y el objetivo sigue vivo: su binding reacciona despues del gancho.
  const data = contenedor._x_dataStack && contenedor._x_dataStack[0];
  assert(!!data, 'El objetivo conserva su componente.');
  if (data) {
    data.vivo = false;
    await settle();
    const apagado = contenedor.classList.contains('is-off');
    data.vivo = true;
    await settle();
    assert(apagado && contenedor.classList.contains('is-on'),
      'El objetivo sigue proyectando su estado en los dos sentidos tras el gancho.');
  }

  // Idempotente: cargarla dos veces no duplica el gancho ni revienta.
  window.eval(teardownSource);
  window.document.dispatchEvent(new window.CustomEvent('htmx:beforeSwap', { detail: { target: contenedor } }));
  assert(!!(contenedor._x_dataStack && contenedor._x_dataStack[0]), 'Cargarla dos veces no cambia nada: es idempotente.');

  console.log(`\nFailures: ${failures}`);
  process.exit(failures > 0 ? 1 : 0);
})();
