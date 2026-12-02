const fs = require('fs');
const os = require('os');
const path = require('path');
const { execFileSync } = require('child_process');

/**
 * LA PISTA DE CADA BARRA `segment` DEL CORE — prueba de contraste medida.
 *
 * QUÉ SE REPORTÓ. "Universalizar las pestañas": que cambiar la primitiva cambie
 * todas las barras.
 *
 * QUÉ SE MIDIÓ. Migrar el BOTÓN a `segment` no basta. `.ui-selectable--segment`
 * marca lo seleccionado pintándolo de `--ds-semantic-surface-card` -blanco- y
 * elevándolo; eso sólo se lee sobre una pista HUNDIDA. Medidas sobre los
 * contenedores reales, ONCE de las veintiuna barras `segment` del core tenían el
 * contenedor pintado de blanco -`bg-white/70`, `bg-surface`, `bg-surface/90`,
 * `bg-white/80`, `admin-soft-panel`, o directamente sin fondo-, así que activa y
 * pista salían EXACTAMENTE del mismo color y sólo las separaba una sombra de
 * 1px: `ayuda`, `auditoria`, `facturacion`, `general`, `temas`, `extracciones`,
 * `gestion`, `propuestas`, `knowledge/_manage`, `mensajes` y las dos filas del
 * navegador de `configuracion_api`. Barras "migradas" que no se veían.
 *
 * QUÉ FIJA. Todas pasan a pista hundida, y esta prueba lo mide: monta el
 * CONTENEDOR REAL de cada barra -su atributo `class` extraído literalmente del
 * fichero de la vista- con dos botones de la primitiva dentro, y exige que el
 * fondo del seleccionado se separe del de la pista.
 *
 * POR QUÉ NO ES UNA MAQUETA. Lo único que decide este contraste es el par
 * (clases del contenedor, piel de la primitiva). Las dos salen del código real;
 * no se copia ni un color. Si un contenedor deja de encontrarse, la fixture
 * aborta y la prueba lo dice: la vista cambió y hay que volver a mirarla.
 *
 * POR QUÉ UN NAVEGADOR. `bg-surface/90` sobre una tarjeta blanca, un degradado
 * de `admin.php` o un contenedor transparente sólo se resuelven componiendo:
 * jsdom no compone fondos.
 */

const root = path.resolve(__dirname, '..');
const fixture = path.join(root, 'tests/fixtures/ui_selectable_tracks_render.php');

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
    console.log('ui_selectable_track_contrast_render_test: SKIPPED (no hay binario de Chromium para componer fondos)');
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
  // La primitiva anima el fondo: sin desactivar la transición getComputedStyle
  // devuelve el valor interpolado del fotograma anterior.
  var s = document.createElement('style');
  s.textContent = '*{transition:none !important}';
  document.head.appendChild(s);

  // Fondo EFECTIVO: el primero que pinta de verdad subiendo por los ancestros.
  // Un contenedor transparente hereda el de su tarjeta, y es ese el que compite
  // con el blanco del seleccionado.
  var efectivo = function (el) {
    while (el) {
      var cs = getComputedStyle(el);
      if (cs.backgroundImage && cs.backgroundImage !== 'none') return cs.backgroundImage;
      if (cs.backgroundColor && cs.backgroundColor !== 'rgba(0, 0, 0, 0)') return cs.backgroundColor;
      el = el.parentElement;
    }
    return 'ninguno';
  };

  var out = {};
  document.querySelectorAll('[data-barra]').forEach(function (caja) {
    var pista = caja.querySelector('[data-pista]');
    var botones = pista.querySelectorAll('button');
    out[caja.getAttribute('data-barra')] = {
      pista: efectivo(pista),
      activa: getComputedStyle(botones[0]).backgroundColor,
      inactiva: getComputedStyle(botones[1]).backgroundColor,
      sombra: getComputedStyle(botones[0]).boxShadow
    };
  });
  document.getElementById('probe-out').textContent = JSON.stringify(out);
`;

let page;
try {
    page = execFileSync('php', [fixture, 'page'], { encoding: 'utf8', maxBuffer: 32 * 1024 * 1024 });
} catch (error) {
    assert(false, `La fixture no localizó alguna barra en su vista: ${String(error.stderr || error.message).trim()}`);
    console.log(`Failures: ${failures}`);
    process.exit(1);
}
page = page.replace('</body>', `<script>window.addEventListener('load', function () {${probe}});</script></body>`);
const file = path.join(fs.mkdtempSync(path.join(os.tmpdir(), 'tracks-')), 'page.html');
fs.writeFileSync(file, page);
const dom = execFileSync(chromium, [
    '--headless=new', '--disable-gpu', '--no-sandbox', '--hide-scrollbars',
    '--window-size=1400,2600', '--virtual-time-budget=6000', '--dump-dom', `file://${file}`,
], { encoding: 'utf8', maxBuffer: 64 * 1024 * 1024, stdio: ['ignore', 'pipe', 'ignore'] });
const match = dom.match(/<pre id="probe-out"[^>]*>([\s\S]*?)<\/pre>/);
if (!match || match[1].trim() === '') {
    throw new Error('El navegador no devolvió medidas de las pistas.');
}
const medidas = JSON.parse(match[1].replace(/&quot;/g, '"').replace(/&amp;/g, '&').replace(/&lt;/g, '<').replace(/&gt;/g, '>'));

const canales = (valor) => (String(valor).match(/\d+/g) || []).slice(0, 3).map(Number);
const separacion = (a, b) => {
    const A = canales(a);
    const B = canales(b);
    if (A.length < 3 || B.length < 3) return null;
    return Math.abs(A[0] - B[0]) + Math.abs(A[1] - B[1]) + Math.abs(A[2] - B[2]);
};

// Separación mínima aceptada, en suma de canales RGB. La pista buena del
// precedente (`bg-neutral` frente al blanco del seleccionado) da 39; el fallo
// que esta prueba retira daba 0. El umbral se pone por encima del ruido de un
// degradado y muy por debajo del patrón bueno.
const MINIMA = 18;

const nombres = Object.keys(medidas);
assert(nombres.length >= 20, `Se miden todas las barras \`segment\` del core (obtenido: ${nombres.length}).`);

nombres.forEach((nombre) => {
    const m = medidas[nombre];

    assert(
        !/gradient|image/i.test(m.pista) || separacion(m.activa, m.pista) !== null,
        `${nombre}: la pista tiene un fondo medible (obtenido: ${String(m.pista).slice(0, 60)}).`
    );

    const sep = separacion(m.activa, m.pista);
    assert(
        sep !== null && sep >= MINIMA,
        `${nombre}: LA SELECCIONADA SE DISTINGUE DE LA PISTA (activa ${m.activa}, pista ${String(m.pista).slice(0, 46)}, separación ${sep}).`
    );

    assert(
        m.inactiva === 'rgba(0, 0, 0, 0)',
        `${nombre}: las no seleccionadas no pintan fondo propio: se leen sobre la pista (obtenido: ${m.inactiva}).`
    );

    assert(
        m.sombra !== 'none' && !/^rgba\(0, 0, 0, 0\) 0px 0px 0px 0px/.test(m.sombra),
        `${nombre}: la seleccionada va elevada sobre la pista (sombra: ${m.sombra}).`
    );
});

console.log(failures === 0
    ? `OK: las ${nombres.length} barras \`segment\` del core tienen pista hundida y la seleccionada se despega de ella.`
    : `Failures: ${failures}`);
process.exit(failures === 0 ? 0 : 1);
