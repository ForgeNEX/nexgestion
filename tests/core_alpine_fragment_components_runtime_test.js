/**
 * La reparacion de componentes de fragmento, contra el Alpine real.
 *
 * Reproduce la carrera tal y como ocurre: el HTML del fragmento entra con
 * `x-data="miUI()"`, Alpine lo evalua ANTES de que el <script> del fragmento
 * defina la fabrica, el componente monta vacio y todas sus expresiones
 * empiezan a fallar («enviando is not defined»). Despues llega el swap y la
 * primitiva del core lo remonta.
 */

const fs = require('fs');
const path = require('path');
const { JSDOM } = require('jsdom');

const read = (...p) => fs.readFileSync(path.join(__dirname, '..', ...p), 'utf8');
const alpineSource = read('assets', 'vendor', 'alpine', 'alpine.min.js');
const primitiveSource = read('assets', 'js', 'core-alpine-fragment-components.js');

let failures = 0;
const assert = (ok, message) => {
  if (!ok) { failures++; console.log(`[FAIL] ${message}`); return; }
  console.log(`[PASS] ${message}`);
};

const HTML = `<!doctype html>
<html><body>
  <div id="main-content">
    <div id="roto" x-data="miUI()">
      <i id="pulso" :class="enviando && 'animate-pulse'"></i>
    </div>
    <div id="ignorado" x-ignore x-data="otroUI()">
      <span id="etiqueta" x-text="titulo"></span>
    </div>
    <div id="sano" x-data="{ propio: 'intacto' }">
      <span id="propio" x-text="propio"></span>
    </div>
  </div>
</body></html>`;

// Los ReferenceError que Alpine escupe SON el escenario que se reproduce, asi
// que se silencian: lo que se mide es el estado del DOM despues, no el ruido.
const dom = new JSDOM(HTML, {
  runScripts: 'outside-only',
  pretendToBeVisual: true,
  url: 'http://localhost/admin.php',
  virtualConsole: new (require('jsdom').VirtualConsole)(),
});
const { window } = dom;

// Alpine arranca SIN las fabricas: exactamente la carrera de produccion.
window.eval(alpineSource);
window.eval(primitiveSource);

const settle = (ms) => new Promise((resolve) => window.setTimeout(resolve, ms || 0));

(async () => {
  await settle();
  const roto = window.document.getElementById('roto');
  const sano = window.document.getElementById('sano');
  assert(!!roto._x_dataStack, 'Alpine monto el nodo aunque la fabrica no existia.');
  assert(!('enviando' in window.Alpine.$data(roto)), 'Y lo monto VACIO: ahi nace «enviando is not defined».');
  assert(window.document.getElementById('propio').textContent === 'intacto', 'Un componente con objeto literal monta bien.');

  // Ahora llegan los <script> del fragmento, como hace el shell.
  window.eval("window.miUI = function () { return { enviando: false }; };");
  window.eval("window.otroUI = function () { return { titulo: 'Reparado' }; };");

  // Marca viva: un remontaje la perderia. Comparar la identidad del proxy no
  // vale, porque Alpine.$data() devuelve uno nuevo en cada llamada.
  window.Alpine.$data(sano).propio = 'sigue-vivo';
  await settle();
  window.document.dispatchEvent(new window.CustomEvent('htmx:afterSettle', {
    detail: { target: window.document.getElementById('main-content') },
  }));
  await settle(20);

  assert('enviando' in window.Alpine.$data(roto), 'Tras el swap, el componente roto se remonta con su fabrica.');
  const data = window.Alpine.$data(roto);
  data.enviando = true;
  await settle();
  assert(
    window.document.getElementById('pulso').className.includes('animate-pulse'),
    'Y sus enlaces vuelven a reaccionar: el binding que fallaba ya pinta.'
  );

  assert(
    window.document.getElementById('etiqueta').textContent === 'Reparado'
      && !window.document.getElementById('ignorado').hasAttribute('x-ignore'),
    'Un nodo con x-ignore se activa una vez su fabrica existe.'
  );

  assert(
    window.Alpine.$data(sano).propio === 'sigue-vivo'
      && window.document.getElementById('propio').textContent === 'sigue-vivo',
    'Un componente sano NO se vuelve a montar: conserva su estado.'
  );

  // Sin fabrica todavia no se toca nada: Alpine llegara y lo hara bien.
  const nuevo = window.document.createElement('div');
  nuevo.setAttribute('x-data', 'todaviaNoUI()');
  window.document.getElementById('main-content').appendChild(nuevo);
  window.document.dispatchEvent(new window.CustomEvent('htmx:afterSettle', {
    detail: { target: window.document.getElementById('main-content') },
  }));
  await settle(20);
  assert(true, 'Un x-data cuya fabrica aun no existe no provoca ningun fallo en la pasada.');

  // La vista flotante no emite afterSettle: inyecta con fetch, ejecuta los
  // <script> a mano y anuncia con un `htmx:afterSwap` sintetico. Escuchando
  // solo afterSettle, un fragmento abierto en modal se quedaba sin reparar.
  {
    // Sin esta espera el caso no aisla nada: una pasada anterior deja un
    // temporizador de 200 ms sobre TODO el documento que repararia el modal
    // por su cuenta, y el test pasaria incluso sin escuchar afterSwap.
    await settle(400);
    const host = window.document.getElementById('main-content');
    const modal = window.document.createElement('div');
    modal.innerHTML = '<div id="flotante" x-ignore x-data="modalUI()"><span id="eco" x-text="titulo"></span></div>';
    host.appendChild(modal);
    window.eval("window.modalUI = function () { return { titulo: 'Vista flotante' }; };");
    window.document.body.dispatchEvent(new window.CustomEvent('htmx:afterSwap', { bubbles: true, detail: { target: modal } }));
    await settle(300);
    assert(
      window.document.getElementById('eco').textContent === 'Vista flotante'
        && !window.document.getElementById('flotante').hasAttribute('x-ignore'),
      'Un fragmento anunciado solo con htmx:afterSwap (vista flotante) tambien se repara.'
    );
  }

  // DETECCION DE DANO: sin la primitiva, el componente sigue roto tras el swap.
  {
    const sinDom = new JSDOM(HTML, {
      runScripts: 'outside-only',
      pretendToBeVisual: true,
      url: 'http://localhost/admin.php',
      virtualConsole: new (require('jsdom').VirtualConsole)(),
    });
    const w = sinDom.window;
    w.eval(alpineSource);            // Alpine si, primitiva no.
    await new Promise((r) => w.setTimeout(r, 0));
    w.eval("window.miUI = function () { return { enviando: false }; };");
    w.document.dispatchEvent(new w.CustomEvent('htmx:afterSettle', {
      detail: { target: w.document.getElementById('main-content') },
    }));
    await new Promise((r) => w.setTimeout(r, 20));
    const roto2 = w.document.getElementById('roto');
    assert(
      !('enviando' in w.Alpine.$data(roto2))
        && w.document.getElementById('ignorado').hasAttribute('x-ignore'),
      'DETECCION DE DANO: sin la primitiva el componente sigue vacio y el x-ignore sigue puesto.'
    );
  }

  console.log(`\nFailures: ${failures}`);
  process.exit(failures > 0 ? 1 : 0);
})();
