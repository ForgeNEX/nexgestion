const fs = require('fs');
const path = require('path');
const { JSDOM } = require('jsdom');

/**
 * Navegar empieza por el principio; refrescar, no.
 *
 * ---------------------------------------------------------------------------
 * QUE PASABA
 * ---------------------------------------------------------------------------
 * `core-scroll-preservation.js` guardaba la posicion de #main-content antes de
 * cada peticion HTMX y la devolvia despues del swap. Para un filtro o una
 * pagina de tabla eso es lo correcto. Para el MENU DE LA IZQUIERDA no: el
 * usuario pulsaba una seccion estando abajo del todo y la pantalla siguiente
 * aparecia tambien abajo del todo, saltandose el encabezado.
 *
 * Las superficies de navegacion se marcan con `data-scroll-allow-top="1"` -el
 * shell de la barra lateral y el indice de Configuracion- y la primitive, en
 * vez de restaurar, lleva el contenedor al principio.
 *
 * Esta prueba ejerce la primitive DE VERDAD sobre un DOM real: dispara los
 * eventos de htmx que emite el navegador y mira el scroll resultante. No
 * comprueba cadenas de texto en el fichero.
 */

const fuente = fs.readFileSync(path.join(__dirname, '..', 'assets', 'js', 'core-scroll-preservation.js'), 'utf8');

let fallos = 0;
const comprobar = (condicion, mensaje) => {
  console.log((condicion ? '[PASS] ' : '[FAIL] ') + mensaje);
  if (!condicion) fallos++;
};

function montar() {
  const dom = new JSDOM(`<!doctype html><html><body>
    <div id="sidebar-clickup-shell" data-scroll-allow-top="1">
      <a id="enlace-menu" href="#">Clientes</a>
    </div>
    <div id="main-content">
      <aside data-admin-settings-nav="1" data-scroll-allow-top="1">
        <button id="enlace-ajustes" type="button">Auditoria</button>
      </aside>
      <section id="config-seccion">
        <button id="filtro" type="button">Aplicar filtros</button>
      </section>
    </div>
  </body></html>`, { runScripts: 'outside-only' });

  const { window } = dom;
  const main = window.document.getElementById('main-content');

  // jsdom no hace layout: el scroll del contenedor se simula a mano.
  let posicion = 0;
  Object.defineProperty(main, 'scrollTop', {
    configurable: true,
    get: () => posicion,
    set: (valor) => { posicion = Number(valor) || 0; },
  });
  Object.defineProperty(main, 'scrollLeft', { configurable: true, get: () => 0, set: () => {} });
  Object.defineProperty(main, 'scrollHeight', { configurable: true, get: () => 4000 });
  Object.defineProperty(main, 'clientHeight', { configurable: true, get: () => 800 });
  Object.defineProperty(main, 'scrollWidth', { configurable: true, get: () => 800 });
  Object.defineProperty(main, 'clientWidth', { configurable: true, get: () => 800 });

  window.eval(fuente);

  const viaje = (origen, destino) => {
    const xhr = {};
    origen.dispatchEvent(new window.CustomEvent('htmx:beforeRequest', {
      bubbles: true,
      detail: { target: destino, xhr },
    }));
    main.scrollTop = 0; // el navegador reemplaza el nodo y el scroll cae solo
    destino.dispatchEvent(new window.CustomEvent('htmx:afterSwap', {
      bubbles: true,
      detail: { target: destino, xhr },
    }));
    return main.scrollTop;
  };

  return {
    window,
    main,
    posicionar: (valor) => { main.scrollTop = valor; },
    viaje,
    elemento: (id) => window.document.getElementById(id),
  };
}

const caso = montar();

comprobar(typeof caso.window.CoreScrollPreservation === 'object', 'La primitive se publica y se engancha sola.');

/* 1. El menu de la izquierda */
caso.posicionar(1840);
let resultado = caso.viaje(caso.elemento('enlace-menu'), caso.main);
comprobar(resultado === 0, `Pulsar el menu lateral abre la vista por arriba (scroll ${resultado}).`);

/* 2. El indice de Configuracion, que no reemplaza toda la pagina */
caso.posicionar(1200);
resultado = caso.viaje(caso.elemento('enlace-ajustes'), caso.elemento('config-seccion'));
comprobar(resultado === 0, `Cambiar de seccion en Ajustes tambien empieza arriba (scroll ${resultado}).`);

/* 3. Lo que NO es navegacion sigue donde estaba */
caso.posicionar(1560);
resultado = caso.viaje(caso.elemento('filtro'), caso.elemento('config-seccion'));
comprobar(resultado === 1560, `Aplicar un filtro conserva la posicion (scroll ${resultado}).`);

/* 4. Deteccion de dano: sin la marca, el menu volveria a dejarte a media vista */
const sinMarca = montar();
sinMarca.elemento('sidebar-clickup-shell').removeAttribute('data-scroll-allow-top');
sinMarca.posicionar(1840);
resultado = sinMarca.viaje(sinMarca.elemento('enlace-menu'), sinMarca.main);
comprobar(resultado === 1840, 'DETECCION DE DANO: quitar la marca de navegacion reproduce el fallo.');

console.log('');
console.log(fallos === 0
  ? 'OK: navegar empieza por el principio y refrescar conserva el sitio.'
  : `FALLOS: ${fallos}`);

process.exit(fallos === 0 ? 0 : 1);
