const fs = require('fs');
const os = require('os');
const path = require('path');
const { execFileSync } = require('child_process');

/**
 * Tabla de Formularios recibidos — prueba de RECORRIDO con medidas reales.
 *
 * Reproduce lo reportado: con dos filas, la tabla saca barra de desplazamiento
 * horizontal y corta la columna ACCIONES en una ventana ancha.
 *
 * POR QUÉ UN NAVEGADOR Y NO jsdom. Esto es un problema de REPARTO DE ANCHO: hay
 * que comparar el ancho intrínseco que exigen nueve columnas contra el del
 * contenedor. jsdom no hace layout de tablas -`scrollWidth` y `clientWidth` son
 * siempre 0-, así que una prueba en jsdom sólo podría mirar cadenas de clases,
 * que es exactamente lo que no distingue "cabe" de "desborda". Aquí se abre el
 * markup REAL (vista + CoreList + Theme V2 + el CSS compilado) en Chromium
 * headless y se miden anchos.
 *
 * QUÉ FIJA. 1) A un ancho de contenido realista de pantalla ancha -1120 px, que
 * es lo que deja una ventana de 1440 con el lateral desplegado- la tabla CABE:
 * su ancho de desplazamiento no supera al del cliente. Antes del arreglo el
 * mínimo intrínseco era 1282 px y desbordaba. 2) A 640 px el desplazamiento
 * horizontal SIGUE disponible, y ocurre DENTRO del contenedor de la tabla, no
 * en el cuerpo de la página, que es lo que prohíbe AGENTS.md.
 */

const root = path.resolve(__dirname, '..');
const fixture = path.join(root, 'tests/fixtures/formularios_submissions_table_render.php');

const findChromium = () => {
    const candidates = [
        process.env.CHROMIUM_BIN,
        '/usr/local/bin/chromium',
        '/usr/bin/chromium',
        '/usr/bin/chromium-browser',
        '/usr/bin/google-chrome',
    ].filter(Boolean);
    return candidates.find((candidate) => {
        try {
            fs.accessSync(candidate, fs.constants.X_OK);
            return true;
        } catch (error) {
            return false;
        }
    }) || null;
};

const chromium = findChromium();
if (!chromium) {
    console.log('formularios_submissions_table_fit_test: SKIPPED (no hay binario de Chromium para medir layout)');
    process.exit(0);
}

let failures = 0;
const assert = (condition, message) => {
    console.log(`${condition ? '[PASS]' : '[FAIL]'} ${message}`);
    if (!condition) {
        failures += 1;
    }
};

// El ancho de contenido de una ventana ancha: 1440 menos el rail + panel del
// lateral y el relleno de página. Es el punto donde el usuario ve el corte.
const WIDE_CONTENT = 1120;
const NARROW_CONTENT = 640;

const probe = `
  var host = document.getElementById('main-content');
  var scroll = document.querySelector('[data-ds-component="core-table"] > div');
  var table = document.querySelector('table[data-ds-component="table"]');
  var ths = Array.prototype.slice.call(table.querySelectorAll('thead th'));
  var out = { columnas: ths.length, etiquetas: ths.map(function (th) { return th.textContent.trim(); }) };

  host.style.width = '2400px';
  var prevMin = table.style.minWidth;
  table.style.minWidth = '0px';
  table.style.width = 'min-content';
  out.minimos = ths.map(function (th) { return Math.round(th.getBoundingClientRect().width); });
  out.minimoTotal = out.minimos.reduce(function (a, b) { return a + b; }, 0);
  table.style.minWidth = prevMin;
  table.style.width = '';

  out.medidas = {};
  [${WIDE_CONTENT}, ${NARROW_CONTENT}].forEach(function (w) {
    host.style.width = w + 'px';
    out.medidas[w] = {
      scrollWidth: Math.round(scroll.scrollWidth),
      clientWidth: Math.round(scroll.clientWidth),
      overflowX: getComputedStyle(scroll).overflowX,
      docScrollWidth: Math.round(document.documentElement.scrollWidth),
      docClientWidth: Math.round(document.documentElement.clientWidth),
      accionesVisible: (function () {
        var cell = table.querySelector('tbody td[data-core-list-column="acciones"]');
        if (!cell) return false;
        var r = cell.getBoundingClientRect();
        var s = scroll.getBoundingClientRect();
        return r.right <= s.right + 1;
      })()
    };
  });
  host.style.width = '';
  document.getElementById('probe-out').textContent = JSON.stringify(out);
`;

const measure = (rowsMode) => {
    const page = execFileSync('php', [fixture, rowsMode, 'page'], { encoding: 'utf8', maxBuffer: 32 * 1024 * 1024 });
    const withProbe = page.replace('</body>', `<script>window.addEventListener('load', function () {${probe}});</script></body>`);
    const file = path.join(fs.mkdtempSync(path.join(os.tmpdir(), 'core-list-fit-')), 'page.html');
    fs.writeFileSync(file, withProbe);
    const dom = execFileSync(chromium, [
        '--headless=new', '--disable-gpu', '--no-sandbox', '--hide-scrollbars',
        '--window-size=2600,900', '--virtual-time-budget=6000', '--dump-dom', `file://${file}`,
    ], { encoding: 'utf8', maxBuffer: 64 * 1024 * 1024, stdio: ['ignore', 'pipe', 'ignore'] });
    const match = dom.match(/<pre id="probe-out"[^>]*>([\s\S]*?)<\/pre>/);
    if (!match) {
        throw new Error('El navegador no devolvió medidas de la tabla.');
    }
    const decoded = match[1]
        .replace(/&quot;/g, '"').replace(/&amp;/g, '&').replace(/&lt;/g, '<').replace(/&gt;/g, '>');
    return JSON.parse(decoded);
};

const long = measure('long');

assert(long.columnas === 9, `La tabla renderiza sus nueve columnas (obtenido: ${long.columnas}).`);
console.log(`       mínimo intrínseco por columna: ${long.etiquetas.map((label, i) => `${label}=${long.minimos[i]}`).join(' | ')}`);
console.log(`       mínimo intrínseco total: ${long.minimoTotal}px`);

// El número que manda: mientras el mínimo intrínseco supere el ancho de
// contenido de una pantalla ancha, la tabla desborda por mucho `w-full` que
// lleve. Antes del arreglo eran 1282 px.
assert(
    long.minimoTotal <= WIDE_CONTENT,
    `EL ANCHO MÍNIMO QUE EXIGEN LAS CELDAS CABE en un área de contenido de pantalla ancha: ${long.minimoTotal}px <= ${WIDE_CONTENT}px.`
);

const wide = long.medidas[WIDE_CONTENT];
assert(
    wide.scrollWidth <= wide.clientWidth + 1,
    `A ${WIDE_CONTENT}px de contenido la tabla CABE y se estira: scrollWidth=${wide.scrollWidth} <= clientWidth=${wide.clientWidth}.`
);
assert(wide.accionesVisible, 'A pantalla ancha la columna Acciones queda entera dentro del contenedor.');
assert(
    wide.docScrollWidth <= wide.docClientWidth + 1,
    'A pantalla ancha el cuerpo de la página tampoco se desplaza en horizontal.'
);

const narrow = long.medidas[NARROW_CONTENT];
assert(
    narrow.overflowX === 'auto' || narrow.overflowX === 'scroll',
    `El contenedor de la tabla conserva su desplazamiento horizontal propio (overflow-x: ${narrow.overflowX}).`
);
assert(
    narrow.scrollWidth > narrow.clientWidth,
    `A ${NARROW_CONTENT}px el desplazamiento sigue disponible: scrollWidth=${narrow.scrollWidth} > clientWidth=${narrow.clientWidth}.`
);
assert(
    narrow.docScrollWidth <= narrow.docClientWidth + 1,
    'En estrecho el desbordamiento vive DENTRO del contenedor de la tabla, no en el cuerpo de la página.'
);

// Con datos cortos no puede aparecer barra alguna en pantalla ancha.
const short = measure('short');
const shortWide = short.medidas[WIDE_CONTENT];
assert(
    shortWide.scrollWidth <= shortWide.clientWidth + 1,
    `Con una sola fila corta tampoco hay barra en pantalla ancha: scrollWidth=${shortWide.scrollWidth} <= clientWidth=${shortWide.clientWidth}.`
);

console.log(failures === 0
    ? 'OK: la tabla de Formularios recibidos se estira en pantalla ancha y conserva su desplazamiento en estrecho.'
    : `Failures: ${failures}`);
process.exit(failures === 0 ? 0 : 1);
