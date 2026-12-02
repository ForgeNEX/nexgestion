const fs = require('fs');
const os = require('os');
const path = require('path');
const { execFileSync } = require('child_process');

/**
 * Selector de etiquetas de la fila — el menú no puede morir en el fotograma en
 * que nace.
 *
 * QUÉ SE REPORTÓ: "clickear saca menú pero en menos de 1ms y se oculta rápido,
 * como si naciera por detrás", y "pasa en todos lados", también con etiquetas
 * creadas. Es un fallo distinto del catálogo vacío que arregló 8538e94.
 *
 * CAUSA QUE FIJA ESTA PRUEBA. El oyente de `scroll` en fase de captura cerraba
 * el selector ante CUALQUIER evento de desplazamiento que no viniera de su
 * panel. El botón de etiquetas vive dentro de la tabla, que tiene
 * `overflow-x-auto`: al pulsarlo, el navegador enfoca el botón y desplaza ese
 * contenedor para dejarlo a la vista, y ENCOLA un evento `scroll` que se
 * entrega en el siguiente repintado -es decir, cuando el menú YA está abierto-.
 * El menú se abría y se cerraba en el mismo fotograma. Como el contenedor con
 * desplazamiento es el de CoreList, ocurría en todas las tablas.
 *
 * POR QUÉ ESTAS TRES COMPROBACIONES Y NO UNA. Cerrar al desplazar es correcto
 * cuando el desplazamiento deja huérfano al panel, así que el arreglo no puede
 * ser "no cerrar nunca": tiene que DISTINGUIR. Por eso se comprueban los tres
 * casos —el desplazamiento que no mueve el ancla, el que sí la mueve, y el de
 * la propia lista del panel— y sólo el del medio debe cerrar.
 *
 * POR QUÉ UN NAVEGADOR. El discriminante es "¿se ha movido el ancla?", que se
 * responde con `getBoundingClientRect()`. jsdom devuelve ceros para todo, así
 * que allí el ancla nunca se mueve y las tres comprobaciones darían igual. Los
 * eventos `scroll` se emiten de forma sintética a propósito: bajo tiempo
 * virtual, los que provoca el propio navegador se entregan con retraso
 * impredecible y la prueba sería intermitente.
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
    console.log('clientes_tag_picker_scroll_journey_test: SKIPPED (no hay binario de Chromium para medir geometría)');
    process.exit(0);
}

let failures = 0;
const assert = (condition, message) => {
    console.log(`${condition ? '[PASS]' : '[FAIL]'} ${message}`);
    if (!condition) {
        failures += 1;
    }
};

const probe = `
  var salida = { pasos: [] };
  var apunta = function (clave, valor) { salida[clave] = valor; salida.pasos.push(clave + '=' + valor); };
  var btn = document.querySelector('[data-client-tag-assign-btn]');
  var envoltura = btn ? btn.closest('.overflow-x-auto') : null;
  var portal = function () { return document.getElementById('core-pines-assignment-picker-root'); };
  var abierto = function () { var r = portal(); return !!r && !r.classList.contains('hidden'); };
  var panel = function () { var r = portal(); return r ? r.querySelector('[data-core-pines-assignment-picker-panel="1"]') : null; };
  var scrollDeLaTabla = function () { envoltura.dispatchEvent(new Event('scroll', { bubbles: true })); };

  // La tabla tiene que desplazarse de verdad: es la condición del usuario.
  document.getElementById('main-content').style.width = '760px';
  salida.hayBoton = !!btn;
  salida.hayEnvolturaConScroll = !!envoltura;
  salida.tablaDesplazable = !!envoltura && envoltura.scrollWidth > envoltura.clientWidth;
  envoltura.scrollLeft = envoltura.scrollWidth;

  window.setTimeout(function () {
    // A) Abrir. Queda pendiente de entregar el scroll que provocó la apertura.
    btn.click();
    salida.abreAlPulsar = abierto();
    var p = panel();
    salida.opciones = p ? p.querySelectorAll('[data-core-pines-assignment-picker-item="1"]').length : 0;
    salida.panelPintado = !!p && p.getBoundingClientRect().width > 0 && p.getBoundingClientRect().height > 0;
    salida.anclaAlAbrir = Math.round(btn.getBoundingClientRect().left);
    scrollDeLaTabla();
    salida.sigueAbiertoTrasScrollPendiente = abierto();

    // B) Desplazamiento REAL: el ancla se mueve y el panel queda huérfano.
    if (!abierto()) btn.click();
    envoltura.scrollLeft = 0;
    salida.anclaTrasDesplazar = Math.round(btn.getBoundingClientRect().left);
    scrollDeLaTabla();
    salida.cierraCuandoElAnclaSeMueve = !abierto();

    // C) Desplazamiento de la propia lista del panel.
    envoltura.scrollLeft = envoltura.scrollWidth;
    btn.click();
    var p2 = panel();
    if (p2) p2.dispatchEvent(new Event('scroll', { bubbles: true }));
    salida.sigueAbiertoTrasScrollInterno = abierto();

    document.getElementById('probe-out').textContent = JSON.stringify(salida);
  }, 250);
`;

const page = execFileSync('php', [fixture, 'full', 'page'], { encoding: 'utf8', maxBuffer: 32 * 1024 * 1024 })
    .replace('</body>', `<script>window.addEventListener('load', function () {${probe}});</script></body>`);
const file = path.join(fs.mkdtempSync(path.join(os.tmpdir(), 'tag-picker-scroll-')), 'page.html');
fs.writeFileSync(file, page);
const dom = execFileSync(chromium, [
    '--headless=new', '--disable-gpu', '--no-sandbox', '--hide-scrollbars',
    '--window-size=1200,700', '--virtual-time-budget=8000', '--dump-dom', `file://${file}`,
], { encoding: 'utf8', maxBuffer: 64 * 1024 * 1024, stdio: ['ignore', 'pipe', 'ignore'] });
const match = dom.match(/<pre id="probe-out"[^>]*>([\s\S]*?)<\/pre>/);
if (!match || match[1].trim() === '') {
    console.log('[FAIL] El navegador no devolvió el recorrido del selector.');
    process.exit(1);
}
const r = JSON.parse(match[1].replace(/&quot;/g, '"').replace(/&amp;/g, '&').replace(/&lt;/g, '<').replace(/&gt;/g, '>'));

assert(r.hayBoton, 'La fila trae el botón que levanta el selector de etiquetas.');
assert(r.hayEnvolturaConScroll, 'El botón vive dentro del contenedor con desplazamiento de CoreList.');
assert(r.tablaDesplazable, 'La tabla se desplaza de verdad en horizontal: es la condición en la que se reportó.');
assert(r.abreAlPulsar, 'El selector se levanta al pulsar el botón real de la fila.');
assert(r.opciones === 2, `El selector trae el catálogo, no una caja vacía (opciones: ${r.opciones}).`);
assert(r.panelPintado, 'El panel tiene caja: no es un contenedor de altura cero.');

assert(
    r.sigueAbiertoTrasScrollPendiente,
    'EL MENÚ SOBREVIVE al desplazamiento que provoca su propia apertura: un scroll que no mueve el ancla no lo cierra.'
);
assert(
    r.cierraCuandoElAnclaSeMueve,
    `Y SIGUE CERRÁNDOSE cuando el desplazamiento mueve el ancla de verdad (${r.anclaAlAbrir}px -> ${r.anclaTrasDesplazar}px): el panel no se queda flotando sobre nada.`
);
assert(
    r.sigueAbiertoTrasScrollInterno,
    'Desplazar la lista del propio panel tampoco lo cierra.'
);

console.log(failures === 0
    ? 'OK: el selector distingue el desplazamiento que lo deja huérfano del que provoca su apertura.'
    : `Failures: ${failures}`);
process.exit(failures === 0 ? 0 : 1);
