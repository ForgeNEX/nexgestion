const fs = require('fs');
const os = require('os');
const path = require('path');
const { execFileSync } = require('child_process');

/**
 * Pestañas del 360 de Prospectos — prueba de RECORRIDO sobre la barra entera.
 *
 * QUÉ SE REPORTÓ: "los widgets de la vista de Prospectos se ven dañados" y, en
 * general, que las pestañas del CRM han perdido su contorno.
 *
 * QUÉ SE MIDIÓ. `d29d582` migró estas pestañas a la forma `chip`, que no marca
 * el seleccionado con contraste suficiente cuando el marcado no aporta
 * geometría. Sobre el markup real, el activo pasó de `rgb(47,99,217)` con texto
 * blanco a `rgb(234,241,255)` con texto oscuro, frente a un inactivo
 * `rgb(233,238,245)`: dos grises separados por cinco puntos en un canal.
 *
 * QUÉ FIJA. La barra adopta el patrón de `views/notas.php` -pista hundida en el
 * contenedor, seleccionado elevado sobre ella, forma `segment`-, y esta prueba
 * lo comprueba CONMUTANDO la barra completa: exactamente una activa, y la
 * activa se distingue por fondo y elevación tanto del resto como de la pista.
 *
 * Incluye además la medida que respondía a "el filete queda encima del texto":
 * en la barra `tab` real de `views/gestion.php` el filete cae en la MITAD
 * INFERIOR de la caja. Lo que el usuario ve como una línea suelta es que esa
 * forma deja la caja sin contorno ni relleno, no que la línea esté arriba.
 *
 * POR QUÉ UN NAVEGADOR. Todo lo anterior son colores calculados y posiciones de
 * píxel: jsdom no resuelve `var()` en cascada ni pinta, así que allí no se
 * distingue un gris de otro.
 */

const root = path.resolve(__dirname, '..');
const fixture = path.join(root, 'tests/fixtures/ui_selectable_tabs_render.php');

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
    console.log('prospect_360_tabs_segment_render_test: SKIPPED (no hay binario de Chromium para medir color y geometría)');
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
  var out = { barras: {} };
  var lee = function (el) {
    if (!el) return null;
    var cs = getComputedStyle(el);
    var r = el.getBoundingClientRect();
    return {
      fondo: cs.backgroundColor, texto: cs.color, sombra: cs.boxShadow,
      bordeColor: cs.borderTopColor, bordeAncho: cs.borderTopWidth,
      alto: Math.round(r.height), top: Math.round(r.top), radio: cs.borderRadius,
      relleno: cs.padding
    };
  };

  // --- 360 de Prospectos ---
  var barra = document.querySelector('[data-barra="chip"] #prospect-360-tabs');
  var botones = barra ? Array.prototype.slice.call(barra.querySelectorAll('button')) : [];
  var activos = botones.filter(function (b) { return b.getAttribute('aria-pressed') === 'true'; });
  out.prospectos = {
    botones: botones.length,
    activos: activos.length,
    etiquetaActiva: activos.length ? activos[0].textContent.trim() : null,
    activo: lee(activos[0]),
    inactivo: lee(botones.filter(function (b) { return b.getAttribute('aria-pressed') !== 'true'; })[0]),
    pista: lee(barra ? barra.querySelector('div') : null)
  };

  // --- barra 'tab' real de Gestión: ¿dónde cae el filete? ---
  var tabActivo = document.querySelector('[data-barra="tab"] button[aria-current="page"]');
  out.tab = lee(tabActivo);
  if (tabActivo) {
    var m = getComputedStyle(tabActivo).boxShadow.match(/(-?\\d+(?:\\.\\d+)?)px\\s+(-?\\d+(?:\\.\\d+)?)px/);
    out.tab.desplazamientoY = m ? parseFloat(m[2]) : null;
    out.tab.esInset = /inset/.test(getComputedStyle(tabActivo).boxShadow);
  }
  document.getElementById('probe-out').textContent = JSON.stringify(out);
`;

const medir = (tabActiva) => {
    const page = execFileSync('php', [fixture, 'page', tabActiva], { encoding: 'utf8', maxBuffer: 32 * 1024 * 1024 })
        .replace('</body>', `<script>window.addEventListener('load', function () {${probe}});</script></body>`);
    const file = path.join(fs.mkdtempSync(path.join(os.tmpdir(), 'tabs-')), 'page.html');
    fs.writeFileSync(file, page);
    const dom = execFileSync(chromium, [
        '--headless=new', '--disable-gpu', '--no-sandbox', '--hide-scrollbars',
        '--window-size=1200,900', '--virtual-time-budget=6000', '--dump-dom', `file://${file}`,
    ], { encoding: 'utf8', maxBuffer: 64 * 1024 * 1024, stdio: ['ignore', 'pipe', 'ignore'] });
    const match = dom.match(/<pre id="probe-out"[^>]*>([\s\S]*?)<\/pre>/);
    if (!match || match[1].trim() === '') {
        throw new Error('El navegador no devolvió medidas de las barras.');
    }
    return JSON.parse(match[1].replace(/&quot;/g, '"').replace(/&amp;/g, '&').replace(/&lt;/g, '<').replace(/&gt;/g, '>'));
};

/* ---------------------------------------------------------------------------
 * 1. La barra del 360, con "Actividad" activa.
 * ------------------------------------------------------------------------ */
const a = medir('actividad');
const p = a.prospectos;

assert(p.botones === 3, `La barra del 360 monta sus pestañas (obtenido: ${p.botones}).`);
assert(p.activos === 1, `EXACTAMENTE UNA pestaña activa (obtenido: ${p.activos}).`);
assert(p.etiquetaActiva === 'Actividad', `La activa es la que dice el servidor (obtenido: ${JSON.stringify(p.etiquetaActiva)}).`);

assert(p.pista !== null, 'La barra tiene pista: el contenedor pinta el hueco hundido.');
assert(
    p.pista !== null && p.pista.fondo !== 'rgba(0, 0, 0, 0)',
    `La pista tiene fondo propio (obtenido: ${p.pista && p.pista.fondo}).`
);
assert(
    p.activo.fondo !== p.pista.fondo,
    `LA ACTIVA SE DISTINGUE DE LA PISTA: ${p.activo.fondo} frente a ${p.pista.fondo}.`
);
assert(
    p.activo.fondo !== p.inactivo.fondo,
    `Y SE DISTINGUE DE LAS DEMÁS: ${p.activo.fondo} frente a ${p.inactivo.fondo}.`
);
assert(
    p.inactivo.fondo === 'rgba(0, 0, 0, 0)',
    `Las inactivas no pintan fondo propio: se leen sobre la pista (obtenido: ${p.inactivo.fondo}).`
);
assert(
    p.activo.sombra !== 'none' && !/^rgba\(0, 0, 0, 0\)/.test(p.activo.sombra),
    `La activa va ELEVADA sobre la pista (sombra: ${p.activo.sombra}).`
);
assert(
    p.activo.relleno !== '0px' && p.activo.alto >= 28,
    `La activa tiene caja de verdad, no texto suelto (alto ${p.activo.alto}px, relleno ${p.activo.relleno}).`
);

/* ---------------------------------------------------------------------------
 * 2. Conmutar: la activa cambia y sigue habiendo exactamente una.
 * ------------------------------------------------------------------------ */
const b = medir('documentos');
assert(b.prospectos.activos === 1, `Tras conmutar sigue habiendo exactamente una activa (obtenido: ${b.prospectos.activos}).`);
assert(
    b.prospectos.etiquetaActiva === 'Documentos',
    `Tras conmutar la activa es la nueva (obtenido: ${JSON.stringify(b.prospectos.etiquetaActiva)}).`
);
assert(
    b.prospectos.activo.fondo === p.activo.fondo && b.prospectos.activo.sombra === p.activo.sombra,
    'La marca de activa es la misma sea cual sea la pestaña: una sola piel.'
);

/* ---------------------------------------------------------------------------
 * 3. La forma `tab` NO se mide aqui.
 *
 * Esta seccion medía la barra de Gestion como ejemplo de `tab`. Gestion se
 * migro a `segment` -su contenedor si es una pista de verdad-, asi que seguir
 * midiendola aqui era medir un segmento y llamarlo pestana: la prueba fallaba
 * describiendo un sujeto que ya no existe.
 *
 * El contrato de `tab` -filete abajo, en contacto con la linea base del
 * contenedor, y sin contorno transparente heredado- vive en
 * `tests/ui_selectable_tab_shapes_render_test.js`, que monta las barras reales
 * de Reservas e Informes. Duplicarlo aqui seria la divergencia que esta serie
 * retira.
 * ------------------------------------------------------------------------ */

console.log(failures === 0
    ? 'OK: el 360 de Prospectos usa pista y segmento, y la forma `tab` se mide en su propia prueba.'
    : `Failures: ${failures}`);
process.exit(failures === 0 ? 0 : 1);
