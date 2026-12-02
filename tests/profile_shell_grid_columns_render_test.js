const fs = require('fs');
const os = require('os');
const path = require('path');
const { execFileSync } = require('child_process');

/**
 * Rejilla de las FICHAS de Prospecto y Cliente — prueba de RECORRIDO sobre el
 * contenedor entero, midiendo anchos reales.
 *
 * QUÉ SE REPORTÓ: en el perfil de prospecto "los widgets salen todos aplastados
 * en una franja estrecha".
 *
 * QUÉ SE MIDIÓ. `#prospect-profile-shell` declara TRES columnas
 * (`18rem minmax(0,1fr) 2.75rem`: barra lateral, cuerpo y carril de contexto
 * plegado) y colgaba CUATRO hijos de rejilla: la barra lateral, la fila de
 * herramientas (guía de contexto + editor de bloques), el contenedor de
 * widgets y el carril. Por autocolocación el tercer hijo -los widgets- caía en
 * la columna de 2.75rem = 44 px, y el carril bajaba a una segunda fila.
 *
 * QUÉ FIJA. El cuerpo de la ficha pasa a ser UN solo hijo de rejilla, igual que
 * `#client-profile-main` en la ficha de cliente, que ya lo hacía bien. Esta
 * prueba mide los anchos calculados de los hijos reales en los dos estados de
 * la transición (carril plegado y desplegado) y afirma que ningún widget cae
 * en la columna estrecha y que la barra lateral conserva sus 18rem.
 *
 * POR QUÉ UN NAVEGADOR. La autocolocación de CSS Grid y los anchos resultantes
 * no existen fuera de un motor de maquetación: jsdom no reparte columnas.
 */

const root = path.resolve(__dirname, '..');
const fixture = path.join(root, 'tests/fixtures/profile_shell_grid_render.php');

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
    console.log('profile_shell_grid_columns_render_test: SKIPPED (no hay binario de Chromium para medir anchos de rejilla)');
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
  var out = {};
  var mide = function (shellId, anchoWidgets) {
    var shell = document.getElementById(shellId);
    if (!shell) return null;
    var cs = getComputedStyle(shell);
    var hijos = Array.prototype.slice.call(shell.children).filter(function (el) {
      return getComputedStyle(el).display !== 'none';
    }).map(function (el) {
      var r = el.getBoundingClientRect();
      var c = getComputedStyle(el);
      return {
        etiqueta: el.tagName.toLowerCase(),
        id: el.id || null,
        clase: (el.getAttribute('class') || '').slice(0, 60),
        ancho: Math.round(r.width),
        columna: c.gridColumnStart + ' / ' + c.gridColumnEnd,
        filaTop: Math.round(r.top),
        widgetsDentro: el.querySelectorAll('[data-layout-item]').length
      };
    });
    var widgets = Array.prototype.slice.call(shell.querySelectorAll('[data-layout-item]'))
      .filter(function (el) { return getComputedStyle(el).display !== 'none'; })
      .map(function (el) {
        return { item: el.getAttribute('data-layout-item'), ancho: Math.round(el.getBoundingClientRect().width) };
      });
    return {
      columnas: cs.gridTemplateColumns,
      hijos: hijos,
      widgets: widgets,
      anchoBarraLateral: Math.round((document.getElementById(anchoWidgets) || { getBoundingClientRect: function () { return { width: 0 }; } }).getBoundingClientRect().width)
    };
  };
  out.prospecto = mide('prospect-profile-shell', 'prospect-profile-sidebar');
  out.cliente = mide('client-profile-shell', 'client-profile-sidebar');
  document.getElementById('probe-out').textContent = JSON.stringify(out);
`;

const medir = (estado) => {
    const args = [fixture, 'page'];
    if (estado) args.push(estado);
    const page = execFileSync('php', args, { encoding: 'utf8', maxBuffer: 64 * 1024 * 1024 })
        .replace('</body>', `<script>window.addEventListener('load', function () {${probe}});</script></body>`);
    const file = path.join(fs.mkdtempSync(path.join(os.tmpdir(), 'shell-')), 'page.html');
    fs.writeFileSync(file, page);
    const dom = execFileSync(chromium, [
        '--headless=new', '--disable-gpu', '--no-sandbox', '--hide-scrollbars',
        '--window-size=1600,1200', '--virtual-time-budget=8000', '--dump-dom', `file://${file}`,
    ], { encoding: 'utf8', maxBuffer: 128 * 1024 * 1024, stdio: ['ignore', 'pipe', 'ignore'] });
    const match = dom.match(/<pre id="probe-out"[^>]*>([\s\S]*?)<\/pre>/);
    if (!match || match[1].trim() === '') {
        throw new Error('El navegador no devolvió medidas de la rejilla.');
    }
    return JSON.parse(match[1].replace(/&quot;/g, '"').replace(/&amp;/g, '&').replace(/&lt;/g, '<').replace(/&gt;/g, '>'));
};

// Anchura de la columna estrecha declarada por las dos vistas: 2.75rem = 44px.
const COLUMNA_ESTRECHA = 44;

const revisar = (etiqueta, ficha, idBarraLateral, idCuerpo) => {
    assert(ficha !== null, `${etiqueta}: la ficha monta su rejilla.`);
    if (!ficha) return;

    assert(
        /^18[0-9.]*px/.test(ficha.columnas) || ficha.columnas.startsWith('288px'),
        `${etiqueta}: la rejilla declara sus tres columnas en xl (obtenido: ${ficha.columnas}).`
    );

    const detalle = ficha.hijos.map((h) => `${h.id || h.etiqueta}=${h.ancho}px@col${h.columna}`).join(', ');

    assert(
        ficha.hijos.length === 3,
        `${etiqueta}: la rejilla cuelga EXACTAMENTE tres hijos, uno por columna (obtenido ${ficha.hijos.length}: ${detalle}).`
    );

    const lateral = ficha.hijos.find((h) => h.id === idBarraLateral);
    assert(
        lateral !== undefined && lateral.ancho === 288,
        `${etiqueta}: la barra lateral conserva sus 18rem = 288px (obtenido: ${lateral ? lateral.ancho : 'ausente'}px).`
    );

    const cuerpo = ficha.hijos.find((h) => h.id === idCuerpo);
    assert(
        cuerpo !== undefined && cuerpo.ancho > 400,
        `${etiqueta}: el cuerpo se lleva la columna flexible, no una franja (obtenido: ${cuerpo ? cuerpo.ancho : 'ausente'}px).`
    );

    assert(
        ficha.hijos.every((h) => h.filaTop === ficha.hijos[0].filaTop),
        `${etiqueta}: los tres hijos comparten fila; ninguno se descuelga a una segunda (obtenido: ${detalle}).`
    );

    assert(
        ficha.widgets.length > 0,
        `${etiqueta}: hay widgets montados que medir (obtenido: ${ficha.widgets.length}).`
    );

    const aplastados = ficha.widgets.filter((w) => w.ancho <= COLUMNA_ESTRECHA + 4);
    assert(
        aplastados.length === 0,
        `${etiqueta}: NINGÚN widget cae en la columna estrecha de ${COLUMNA_ESTRECHA}px (aplastados: ${JSON.stringify(aplastados)}).`
    );

    const minimo = Math.min(...ficha.widgets.map((w) => w.ancho));
    assert(
        minimo > 200,
        `${etiqueta}: el widget más estrecho sigue siendo una tarjeta legible (obtenido: ${minimo}px).`
    );
};

/* ---------------------------------------------------------------------------
 * 1. Carril de contexto PLEGADO: `18rem minmax(0,1fr) 2.75rem`.
 * ------------------------------------------------------------------------ */
const medirOMorir = (estado) => {
    try {
        return medir(estado);
    } catch (error) {
        assert(false, `No se pudo montar la ficha desde la vista real: ${error.message.split('\n')[0]}.`);
        console.log(`Failures: ${failures}`);
        process.exit(1);
    }
};

const plegado = medirOMorir(null);
revisar('Prospecto (carril plegado)', plegado.prospecto, 'prospect-profile-sidebar', 'prospect-profile-main');
revisar('Cliente (carril plegado)', plegado.cliente, 'client-profile-sidebar', 'client-profile-main');

/* ---------------------------------------------------------------------------
 * 2. Carril DESPLEGADO: `18rem minmax(0,1fr) minmax(20rem,25vw)`. El cuerpo
 *    encoge, pero sigue siendo el cuerpo quien encoge y no los widgets quienes
 *    caen fuera de su columna.
 * ------------------------------------------------------------------------ */
const abierto = medirOMorir('abierto');
revisar('Prospecto (carril desplegado)', abierto.prospecto, 'prospect-profile-sidebar', 'prospect-profile-main');
revisar('Cliente (carril desplegado)', abierto.cliente, 'client-profile-sidebar', 'client-profile-main');

const cuerpoAbierto = (abierto.prospecto ? abierto.prospecto.hijos : []).find((h) => h.id === 'prospect-profile-main');
const cuerpoPlegado = (plegado.prospecto ? plegado.prospecto.hijos : []).find((h) => h.id === 'prospect-profile-main');
assert(
    cuerpoAbierto !== undefined && cuerpoPlegado !== undefined && cuerpoAbierto.ancho < cuerpoPlegado.ancho,
    `Prospecto: al desplegar el carril es el CUERPO el que cede ancho, que es lo que anima la transición `
    + `(plegado: ${cuerpoPlegado ? cuerpoPlegado.ancho : 'ausente'}px, desplegado: ${cuerpoAbierto ? cuerpoAbierto.ancho : 'ausente'}px).`
);

console.log(failures === 0
    ? 'OK: las dos fichas cuelgan un hijo por columna y ningún widget queda en la columna de 44px.'
    : `Failures: ${failures}`);
process.exit(failures === 0 ? 0 : 1);
