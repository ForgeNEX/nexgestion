const fs = require('fs');
const os = require('os');
const path = require('path');
const { execFileSync } = require('child_process');

/**
 * LA VALORACIÓN LLEGA MARCADA DESDE EL SERVIDOR, SIN EJECUTAR JAVASCRIPT.
 *
 * QUÉ FALLABA. `assets/css/core-pines.css` pintaba TODAS las
 * `[data-star-value]` del color apagado y sólo las encendía con `.is-active`,
 * que escribía `mountRatings()` al montar. Esa hoja va SIN CAPA y lo no acapado
 * gana a `@layer utilities`, así que el `text-yellow-400` que escribía el
 * servidor estaba MUERTO: con valoración 3, las cinco estrellas computaban
 * rgb(109,122,145) -el mismo gris- hasta que arrancaba el JavaScript. La ficha
 * mostraba la valoración vacía.
 *
 * QUÉ FIJA. El estado pasa a ser `aria-pressed`, que es lo que el JavaScript ya
 * escribía además de la clase, y que ahora imprime también el servidor con
 * `ui_selected_attribute()`. La piel se acciona por atributo. Una sola forma de
 * decir "encendida", y la marca viaja en el HTML.
 *
 * POR QUÉ ESTA PRUEBA NO CARGA JAVASCRIPT. Ése es el fallo entero. Una prueba
 * que montara el runtime primero vería las estrellas correctas y taparía el
 * problema: `mountRatings()` las arregla. Lo que hay que afirmar es el estado
 * ANTES de que exista runtime, y por eso la fixture no enlaza ni un `.js`.
 *
 * POR QUÉ UN NAVEGADOR. La cuestión es cuál de dos reglas gana la cascada
 * -una sin capa contra una utilidad de `@layer utilities`-, y eso sólo lo
 * resuelve un motor de estilo.
 */

const root = path.resolve(__dirname, '..');
const fixture = path.join(root, 'tests/fixtures/profile_full_render.php');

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
    console.log('rating_stars_server_state_render_test: SKIPPED (no hay binario de Chromium)');
    process.exit(0);
}

let failures = 0;
const assert = (condition, message) => {
    console.log(`${condition ? '[PASS]' : '[FAIL]'} ${message}`);
    if (!condition) {
        failures += 1;
    }
};

/* ---------------------------------------------------------------------------
 * 1. Sobre el fuente: una sola forma de decir el estado.
 * ------------------------------------------------------------------------ */
const corePinesJs = fs.readFileSync(path.join(root, 'assets/js/core-pines.js'), 'utf8');
const bloqueRating = corePinesJs.slice(
    corePinesJs.indexOf('function applyRatingGroupState'),
    corePinesJs.indexOf('function mountRatings')
);
assert(bloqueRating !== '', 'Se localiza el conmutador de la valoración en core-pines.js.');
assert(
    /setAttribute\("aria-pressed"/.test(bloqueRating),
    'El conmutador escribe el ATRIBUTO de estado.'
);
assert(
    !/classList\.toggle\("is-active"/.test(bloqueRating),
    'Y ya NO escribe además `is-active`: el estado no se dice dos veces.'
);

const corePinesCss = fs.readFileSync(path.join(root, 'assets/css/core-pines.css'), 'utf8');
assert(
    corePinesCss.includes('[data-pines-rating-group="1"] [data-star-value][aria-pressed="true"]'),
    'La piel de la estrella encendida se acciona por ATRIBUTO, que es lo que el servidor puede imprimir.'
);
assert(
    !corePinesCss.includes('[data-star-value].is-active'),
    'Y ya no se acciona por clase, que era lo que obligaba a esperar al JavaScript.'
);

// Ninguna vista puede volver a escribir el color de la estrella a mano: esa
// utilidad no llega a pintar y deja la marca en manos del runtime.
const vistasConEstrellas = [
    'views/prospectos.php',
    'views/partials/clientes/detalle.php',
    'views/partials/hover_card_entity.php',
];
vistasConEstrellas.forEach((rel) => {
    const source = fs.readFileSync(path.join(root, rel), 'utf8');
    const botones = source.match(/<button[\s\S]{0,400}?data-star-value=[\s\S]{0,200}?>/g) || [];
    assert(botones.length > 0, `${rel}: se localizan sus estrellas (obtenido: ${botones.length}).`);
    botones.forEach((tag, i) => {
        assert(
            !/(text|bg)-(yellow|amber|secondary)/.test(tag),
            `${rel} [estrella ${i + 1}]: no pinta su color a mano; la piel la pone la hoja por atributo.`
        );
        assert(
            /ui_selected_attribute\(/.test(tag),
            `${rel} [estrella ${i + 1}]: el servidor imprime su estado.`
        );
    });
});

/* ---------------------------------------------------------------------------
 * 2. Medido: el HTML del servidor ya trae la valoración pintada.
 * ------------------------------------------------------------------------ */
const probe = `
  var st = document.createElement('style');
  st.textContent = '*{transition:none !important}';
  document.head.appendChild(st);
  var grupos = Array.prototype.map.call(document.querySelectorAll('[data-pines-rating-group="1"]'), function (g) {
    return {
      valorDeclarado: parseInt(g.getAttribute('data-rating-value') || '0', 10),
      estrellas: Array.prototype.map.call(g.querySelectorAll('[data-star-value]'), function (el) {
        return {
          valor: parseInt(el.getAttribute('data-star-value') || '0', 10),
          atributo: el.getAttribute('aria-pressed'),
          color: getComputedStyle(el).color
        };
      })
    };
  });
  document.getElementById('probe-out').textContent = JSON.stringify({
    grupos: grupos,
    scripts: document.querySelectorAll('script[src]').length,
    runtimeMontado: typeof window.CorePines !== 'undefined'
  });
`;

const medir = (quien, pestana, gruposEsperados) => {
    let page;
    try {
        page = execFileSync('php', [fixture, quien, pestana], { encoding: 'utf8', maxBuffer: 64 * 1024 * 1024 });
    } catch (error) {
        assert(false, `No se pudo montar ${quien}/${pestana}: ${String(error.stderr || error.message).split('\n')[0]}`);
        return;
    }
    page = page.replace('</body>', `<script>window.addEventListener('load', function () {${probe}});</script></body>`);
    const file = path.join(fs.mkdtempSync(path.join(os.tmpdir(), 'stars-')), 'page.html');
    fs.writeFileSync(file, page);
    const dom = execFileSync(chromium, [
        '--headless=new', '--disable-gpu', '--no-sandbox', '--hide-scrollbars',
        '--window-size=1400,1600', '--virtual-time-budget=6000', '--dump-dom', `file://${file}`,
    ], { encoding: 'utf8', maxBuffer: 128 * 1024 * 1024, stdio: ['ignore', 'pipe', 'ignore'] });
    const match = dom.match(/<pre id="probe-out"[^>]*>([\s\S]*?)<\/pre>/);
    if (!match || match[1].trim() === '') {
        assert(false, `El navegador no devolvió medidas de ${quien}/${pestana}.`);
        return;
    }
    const m = JSON.parse(match[1].replace(/&quot;/g, '"').replace(/&amp;/g, '&').replace(/&lt;/g, '<').replace(/&gt;/g, '>'));

    assert(
        m.scripts === 0 && m.runtimeMontado === false,
        `${quien}/${pestana}: NO hay runtime en la página: lo que se mide es lo que entrega el servidor (scripts=${m.scripts}).`
    );
    // La ficha de cliente lleva DOS valoraciones -barra lateral y versión móvil-,
    // así que se comprueba grupo a grupo y no sobre el total.
    assert(
        m.grupos.length === gruposEsperados,
        `${quien}/${pestana}: monta sus ${gruposEsperados} valoraciones (obtenido: ${m.grupos.length}).`
    );

    m.grupos.forEach((grupo, i) => {
        const donde = `${quien}/${pestana} · valoración ${i + 1}`;
        assert(grupo.estrellas.length === 5, `${donde}: monta las cinco estrellas (obtenido: ${grupo.estrellas.length}).`);

        const encendidas = grupo.estrellas.filter((e) => e.atributo === 'true');
        assert(
            encendidas.length === grupo.valorDeclarado,
            `${donde}: el servidor marca tantas estrellas como dice su valor (declarado ${grupo.valorDeclarado}, marcadas ${encendidas.length}).`
        );
        assert(
            encendidas.every((e) => e.valor <= grupo.valorDeclarado),
            `${donde}: y marca LAS PRIMERAS, no unas cualesquiera.`
        );

        const apagadas = grupo.estrellas.filter((e) => e.atributo !== 'true');
        const coloresEncendidas = new Set(encendidas.map((e) => e.color));
        const coloresApagadas = new Set(apagadas.map((e) => e.color));
        assert(
            coloresEncendidas.size === 1 && coloresApagadas.size === 1,
            `${donde}: encendidas y apagadas tienen cada una un solo color (${[...coloresEncendidas]} / ${[...coloresApagadas]}).`
        );
        assert(
            [...coloresEncendidas][0] !== [...coloresApagadas][0],
            `${donde}: LA VALORACIÓN SE VE SIN JAVASCRIPT: encendidas ${[...coloresEncendidas][0]}, apagadas ${[...coloresApagadas][0]}.`
        );
    });
};

// La ficha de prospecto monta una valoración; la de cliente, dos.
medir('prospecto', 'vista_general', 1);
medir('cliente', 'vista_general', 2);

console.log(failures === 0
    ? 'OK: la valoración llega marcada en el HTML y se distingue antes de que exista runtime.'
    : `Failures: ${failures}`);
process.exit(failures === 0 ? 0 : 1);
