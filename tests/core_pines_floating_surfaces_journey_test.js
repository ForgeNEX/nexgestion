const fs = require('fs');
const os = require('os');
const path = require('path');
const { execFileSync } = require('child_process');

/**
 * Ficha flotante y globo de ayuda — no pueden morir en el fotograma en que
 * nacen, ni bajo el dedo de quien los va a usar.
 *
 * QUÉ SE REPORTÓ: "aparecen y desaparecen rápido como en un flash y no se
 * mantienen", en todos los menús y tooltips de CorePines.
 *
 * QUÉ LO CAUSABA. `initContextMenuHooks()` colgaba cuatro oyentes en fase de
 * captura SIN NINGUNA CONDICIÓN: cerrar la ficha y el globo ante cualquier
 * clic y ante cualquier desplazamiento, viniera de donde viniera. Eso es el
 * mismo defecto que mataba al selector de asignación (c417926) y aquí era peor,
 * porque no había ni comprobación de ancla ni de si el evento nacía dentro del
 * propio panel:
 *
 *   - el desplazamiento que provoca la PROPIA apertura -el navegador enfoca el
 *     disparador, desplaza el contenedor `overflow-x-auto` de CoreList para
 *     revelarlo y encola un `scroll` que se entrega cuando el panel ya está
 *     abierto- cerraba el panel recién nacido;
 *   - un clic DENTRO de la ficha -que trae enlaces, copiar y valoración- la
 *     cerraba y además le vaciaba el contenido, así que el botón desaparecía
 *     antes de responder.
 *
 * POR QUÉ ESTAS COMPROBACIONES. El arreglo no puede ser "no cerrar nunca":
 * cerrar sigue siendo correcto cuando el panel queda huérfano. Por eso cada
 * superficie se somete a los dos lados de la regla —lo que NO debe cerrarla y
 * lo que SÍ— y se afirman los dos.
 *
 * POR QUÉ UN NAVEGADOR. El discriminante es "¿se ha movido el ancla?", que se
 * responde con `getBoundingClientRect()`. jsdom devuelve ceros para todo, así
 * que allí el ancla nunca se mueve y la prueba no distinguiría nada. Los
 * eventos `scroll` se emiten de forma sintética a propósito: bajo tiempo
 * virtual los del navegador se entregan con retraso impredecible.
 */

const root = path.resolve(__dirname, '..');
const fixture = path.join(root, 'tests/fixtures/clientes_tag_picker_render.php');

const findChromium = () => [
    process.env.CHROMIUM_BIN,
    '/usr/local/bin/chromium',
    '/usr/bin/chromium',
    '/usr/bin/chromium-browser',
    '/usr/bin/google-chrome',
].filter(Boolean).find((candidate) => {
    try {
        fs.accessSync(candidate, fs.constants.X_OK);
        return true;
    } catch (error) {
        return false;
    }
}) || null;

const chromium = findChromium();
if (!chromium) {
    console.log('core_pines_floating_surfaces_journey_test: SKIPPED (no hay binario de Chromium para medir geometría)');
    process.exit(0);
}

let failures = 0;
const assert = (condition, message) => {
    console.log(`${condition ? '[PASS]' : '[FAIL]'} ${message}`);
    if (!condition) {
        failures += 1;
    }
};

// El globo de ayuda se pide al helper REAL que lo emite en la shell de
// Configuración, para que la prueba no invente su marcado.
const tooltipTrigger = execFileSync('php', ['-r', [
    `require '${root}/vendor/autoload.php';`,
    `require '${root}/helpers.php';`,
    `require '${root}/views/partials/config_ui.php';`,
    `echo crm_config_ui_tooltip('Ayuda de la columna.', 'top');`,
].join(' ')], { encoding: 'utf8' }).trim();

const probe = `
  var salida = {};
  var lista = document.querySelector('[data-core-hover-card="1"]');
  var envoltura = lista ? lista.closest('.overflow-x-auto') : null;
  var globo = document.querySelector('[data-core-pines-tooltip="1"]');
  var raiz = function (id) { return document.getElementById(id); };
  var abierto = function (id) { var r = raiz(id); return !!r && !r.classList.contains('hidden'); };
  var panel = function (id, sel) { var r = raiz(id); return r ? r.querySelector(sel) : null; };
  var fichaAbierta = function () { return abierto('core-pines-hover-card-root'); };
  var globoAbierto = function () { return abierto('core-pines-tooltip-root'); };
  var fichaPanel = function () { return panel('core-pines-hover-card-root', '[data-core-pines-hover-panel="1"]'); };
  var globoPanel = function () { return panel('core-pines-tooltip-root', '[data-core-pines-tooltip-panel="1"]'); };
  var scrollDeLaTabla = function () { envoltura.dispatchEvent(new Event('scroll', { bubbles: true })); };
  var entra = function (nodo) { nodo.dispatchEvent(new MouseEvent('mouseenter', { bubbles: false })); };
  var clic = function (nodo) { nodo.dispatchEvent(new MouseEvent('click', { bubbles: true, cancelable: true })); };

  // La ficha se sirve con el contrato REAL que enlaza openHoverCard: un botón
  // de copiar y otro de abrir. Sin red: la fixture ya no tiene servidor.
  window.fetch = function () {
    return Promise.resolve({
      ok: true,
      text: function () {
        return Promise.resolve('<div class="core-pines-hover-card-title">Acme Norte</div>'
          + '<button type="button" data-copy-value="ana@example.test">Copiar</button>'
          + '<button type="button" data-hover-open-url="router.php?view=clientes">Abrir</button>');
      }
    });
  };

  document.getElementById('main-content').style.width = '760px';
  salida.hayAncla = !!lista;
  salida.hayEnvolturaConScroll = !!envoltura;
  salida.hayGlobo = !!globo;
  salida.tablaDesplazable = !!envoltura && envoltura.scrollWidth > envoltura.clientWidth;
  envoltura.scrollLeft = envoltura.scrollWidth;

  window.setTimeout(function () {
    // ---------------------------------------------------------- FICHA FLOTANTE
    entra(lista);
    salida.fichaAbre = fichaAbierta();
    salida.anclaAlAbrir = Math.round(lista.getBoundingClientRect().left);
    // A) el desplazamiento que provoca su propia apertura no mueve el ancla.
    scrollDeLaTabla();
    salida.fichaSobreviveAlScrollDeSuApertura = fichaAbierta();

    window.setTimeout(function () {
      // B) clic DENTRO: la ficha trae enlaces, no puede morir bajo el dedo.
      var p = fichaPanel();
      var dentro = p ? p.querySelector('[data-copy-value]') : null;
      salida.fichaTraeAcciones = !!dentro;
      if (dentro) clic(dentro);
      salida.fichaSobreviveAlClicDentro = fichaAbierta();

      // C) el ancla se mueve de verdad: la ficha queda huérfana y se cierra.
      if (!fichaAbierta()) entra(lista);
      envoltura.scrollLeft = 0;
      salida.anclaTrasDesplazar = Math.round(lista.getBoundingClientRect().left);
      scrollDeLaTabla();
      salida.fichaCierraCuandoElAnclaSeMueve = !fichaAbierta();

      // D) clic fuera: sigue cerrando.
      envoltura.scrollLeft = envoltura.scrollWidth;
      entra(lista);
      salida.fichaReabre = fichaAbierta();
      clic(document.getElementById('main-content'));
      salida.fichaCierraAlClicFuera = !fichaAbierta();

      // ------------------------------------------------------ GLOBO DE AYUDA
      entra(globo);
      salida.globoAbre = globoAbierto();
      scrollDeLaTabla();
      salida.globoSobreviveAlScrollDeSuApertura = globoAbierto();

      // El clic sobre el disparador es el que ABRE el globo en pantallas
      // táctiles: cerrarlo en captura para reabrirlo en destino es el parpadeo.
      clic(globo);
      salida.globoSobreviveAlClicEnSuDisparador = globoAbierto();

      var pg = globoPanel();
      if (pg) clic(pg);
      salida.globoSobreviveAlClicDentro = globoAbierto();

      clic(document.getElementById('main-content'));
      salida.globoCierraAlClicFuera = !globoAbierto();

      // El cambio de tamaño se mide igual que el desplazamiento. Es la misma
      // pregunta y el mismo falso positivo: el navegador emite un 'resize' sin
      // que la página se recoloque -al preparar una captura, al ocultarse la barra
      // de direcciones del móvil, al abrirse el teclado en pantalla- y cerrar
      // ante cualquiera de ellos hacía desaparecer paneles bien colocados.
      entra(lista);
      entra(globo);
      var yaAbiertos = fichaAbierta() && globoAbierto();
      window.dispatchEvent(new Event('resize'));
      salida.sobrevivenAlResizeQueNoMueveElAncla = yaAbiertos && fichaAbierta() && globoAbierto();

      document.getElementById('probe-out').textContent = JSON.stringify(salida);
    }, 200);
  }, 250);
`;

let page = execFileSync('php', [fixture, 'full', 'page'], { encoding: 'utf8', maxBuffer: 32 * 1024 * 1024 });
// El globo de ayuda entra en la MISMA fila y por tanto dentro del contenedor con
// desplazamiento: es la condición en la que se reportó el parpadeo.
page = page.replace('data-core-hover-card="1"', `data-core-hover-card="1" data-fila-con-globo="1"`);
page = page.replace('</td>', `${tooltipTrigger}</td>`);
page = page.replace('</body>', `<script>window.addEventListener('load', function () {${probe}});</script></body>`);

const file = path.join(fs.mkdtempSync(path.join(os.tmpdir(), 'floating-surfaces-')), 'page.html');
fs.writeFileSync(file, page);
const dom = execFileSync(chromium, [
    '--headless=new', '--disable-gpu', '--no-sandbox', '--hide-scrollbars',
    '--window-size=1200,700', '--virtual-time-budget=8000', '--dump-dom', `file://${file}`,
], { encoding: 'utf8', maxBuffer: 64 * 1024 * 1024, stdio: ['ignore', 'pipe', 'ignore'] });
const match = dom.match(/<pre id="probe-out"[^>]*>([\s\S]*?)<\/pre>/);
if (!match || match[1].trim() === '') {
    console.log('[FAIL] El navegador no devolvió el recorrido de las superficies flotantes.');
    process.exit(1);
}
const r = JSON.parse(match[1].replace(/&quot;/g, '"').replace(/&amp;/g, '&').replace(/&lt;/g, '<').replace(/&gt;/g, '>'));

assert(r.hayAncla, 'La fila trae el ancla real de la ficha flotante.');
assert(r.hayEnvolturaConScroll, 'El ancla vive dentro del contenedor con desplazamiento de CoreList.');
assert(r.tablaDesplazable, 'La tabla se desplaza de verdad en horizontal: es la condición en la que se reportó.');
assert(r.hayGlobo, 'La fila trae el disparador real del globo de ayuda.');

assert(r.fichaAbre, 'La ficha flotante se levanta al apuntar el ancla.');
assert(
    r.fichaSobreviveAlScrollDeSuApertura,
    'LA FICHA SOBREVIVE al desplazamiento que provoca su propia apertura: un scroll que no mueve el ancla no la cierra.'
);
assert(r.fichaTraeAcciones, 'La ficha trae sus acciones: es una superficie, no un aviso.');
assert(r.fichaSobreviveAlClicDentro, 'UN CLIC DENTRO DE LA FICHA no la mata: sus enlaces y su botón de copiar siguen ahí.');
assert(
    r.fichaCierraCuandoElAnclaSeMueve,
    `Y SIGUE CERRÁNDOSE cuando el desplazamiento mueve el ancla de verdad (${r.anclaAlAbrir}px -> ${r.anclaTrasDesplazar}px).`
);
assert(r.fichaReabre, 'La ficha vuelve a abrirse tras cerrarse.');
assert(r.fichaCierraAlClicFuera, 'Y SIGUE CERRÁNDOSE al clicar fuera de ella y de su ancla.');

assert(r.globoAbre, 'El globo de ayuda se levanta al apuntar su disparador.');
assert(
    r.globoSobreviveAlScrollDeSuApertura,
    'EL GLOBO SOBREVIVE al desplazamiento que provoca su propia apertura.'
);
assert(
    r.globoSobreviveAlClicEnSuDisparador,
    'EL GLOBO SOBREVIVE al clic sobre su propio disparador, que es el que lo abre en pantallas táctiles.'
);
assert(r.globoSobreviveAlClicDentro, 'Un clic dentro del propio globo tampoco lo borra.');
assert(r.globoCierraAlClicFuera, 'Y SIGUE CERRÁNDOSE al clicar fuera de él y de su disparador.');

assert(
    r.sobrevivenAlResizeQueNoMueveElAncla,
    'UN `resize` QUE NO MUEVE EL ANCLA no cierra ninguna de las dos: el navegador emite uno al preparar una captura y ahí desaparecían paneles bien colocados.'
);

console.log(failures === 0
    ? 'OK: la ficha y el globo distinguen el evento que los deja huérfanos del que provoca su apertura.'
    : `Failures: ${failures}`);
process.exit(failures === 0 ? 0 : 1);
