/**
 * "El color comunica" — prueba de RENDER general, no vista por vista.
 *
 * Hermana de `dashboard_surface_render_test.js`, que fija el criterio sólo para
 * `views/dashboard.php` (el piloto). Ésta lo generaliza a toda la aplicación,
 * porque el defecto no era del Dashboard: era del mecanismo.
 *
 * El mecanismo, demostrado abajo con el CSS real:
 *
 *   `data-ds-tone` dispara `html[data-ds-v2="1"] [data-ds-tone] { background:
 *   var(--ds-tone-surface) !important }`. Eso RELLENA la superficie entera y
 *   gana a la superficie de tarjeta. `data-ds-accent`, en cambio, sólo resuelve
 *   `--ds-accent`, que la receta `recipes.dashboard.kpi = "accented"` pinta como
 *   una barra lateral de 3px.
 *
 * De ahí las tres reglas que esta prueba vigila:
 *
 *   1. La mayoría neutra crea el contraste: si todas las tarjetas de un catálogo
 *      llevan color, ninguna señala. Se exige mayoría neutra y como mucho dos
 *      tonos distintos con color por catálogo.
 *   2. El color se confina a la marca más pequeña: ninguna superficie de widget
 *      o tarjeta puede emitir `data-ds-tone`, que la rellena entera.
 *   3. Las superficies conservan fondo: la regresión histórica de este repo
 *      —tres lotes seguidos con widgets transparentes— nace de emitir un tono
 *      sin mapear, así que se comprueba también aquí, para el Dashboard y para
 *      el slot del mini dashboard.
 */

import { JSDOM } from 'jsdom';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
const css = fs.readFileSync(path.join(root, 'assets/css/theme-runtime-v2.css'), 'utf8');

let failures = 0;
const assert = (condition, message) => {
    console.log(`${condition ? '[PASS]' : '[FAIL]'} ${message}`);
    if (!condition) {
        failures += 1;
    }
};

/** Separa una lista de selectores por comas de nivel superior, respetando `:is(...)`. */
const splitTopLevel = (selector) => {
    const parts = [];
    let depth = 0;
    let current = '';
    for (const char of selector) {
        if (char === '(') depth += 1;
        if (char === ')') depth -= 1;
        if (char === ',' && depth === 0) {
            parts.push(current);
            current = '';
            continue;
        }
        current += char;
    }
    parts.push(current);
    return parts;
};

/** Reglas de `background` que casan realmente con el elemento dado. */
const backgroundRulesFor = (element, document) => {
    const rules = [];
    for (const [, rawSelector, body] of css.matchAll(/([^{}]+)\{([^{}]*)\}/g)) {
        if (!/background\s*:/.test(body)) continue;
        const selector = rawSelector.replace(/\/\*[\s\S]*?\*\//g, '').trim();
        if (selector === '' || selector.startsWith('@')) continue;
        for (const candidate of splitTopLevel(selector)) {
            const one = candidate.trim();
            if (one === '') continue;
            try {
                if ([...document.querySelectorAll(one)].includes(element)) {
                    rules.push({ selector: one, declaration: body.match(/background[^;]*/)[0].trim() });
                }
            } catch {
                // Selector que jsdom no sabe evaluar: no participa en esta comprobación.
            }
        }
    }
    return rules;
};

/* ---------------------------------------------------------------------------
 * Recorrido de fuentes: vistas del núcleo y de los módulos.
 * ------------------------------------------------------------------------ */

const skipDirectories = new Set(['node_modules', '.git', 'vendor', 'graphify-out', 'PROMPTS', 'tests']);

const collectPhpFiles = (directory) => {
    const found = [];
    let entries = [];
    try {
        entries = fs.readdirSync(directory, { withFileTypes: true });
    } catch {
        return found;
    }
    for (const entry of entries) {
        const full = path.join(directory, entry.name);
        if (entry.isDirectory()) {
            if (skipDirectories.has(entry.name)) continue;
            found.push(...collectPhpFiles(full));
            continue;
        }
        if (entry.isFile() && entry.name.endsWith('.php')) {
            found.push(full);
        }
    }
    return found;
};

const sources = [
    ...collectPhpFiles(path.join(root, 'views')),
    ...collectPhpFiles(path.join(root, 'modules')),
].map((file) => ({ file: path.relative(root, file), text: fs.readFileSync(file, 'utf8') }));

assert(sources.length > 0, `Hay vistas que auditar (${sources.length} ficheros PHP en views/ y modules/).`);

/* ---------------------------------------------------------------------------
 * 1. El mecanismo: `data-ds-tone` rellena la superficie; `data-ds-accent` no.
 *    Se demuestra con el CSS real para que las reglas 2 y 3 no sean dogma.
 * ------------------------------------------------------------------------ */

const probe = (attributes) => {
    const dom = new JSDOM(`<html data-ds-v2="1" data-ds-card="elevated" data-ds-dashboard-kpi="accented"><body>
        <div id="dashboard-layout" data-ds-component="dashboard-layout" data-dashboard-layout-mode="selection" class="min-w-0">
            <div data-dashboard-layout-group="kpi">
                <article data-layout-item="probe" data-ds-widget-kind="kpi" data-ds-layout-profile="kpi" ${attributes} class="nxg-dashboard__widget min-w-0"></article>
            </div>
        </div>
    </body></html>`);
    const element = dom.window.document.querySelector('[data-layout-item]');
    return { element, document: dom.window.document };
};

const toned = probe('data-ds-tone="info"');
const tonedBackground = backgroundRulesFor(toned.element, toned.document);
assert(
    tonedBackground.some((rule) => rule.declaration.includes('--ds-tone-surface') && rule.declaration.includes('!important')),
    'Emitir data-ds-tone rellena la superficie entera con !important (mecanismo que esta prueba vigila).'
);

const accented = probe('data-ds-accent="info"');
const accentedBackground = backgroundRulesFor(accented.element, accented.document);
assert(
    !accentedBackground.some((rule) => rule.declaration.includes('--ds-tone-surface')),
    'Emitir sólo data-ds-accent no rellena nada: el color queda confinado al acento lateral de 3px.'
);

/* ---------------------------------------------------------------------------
 * 2. Ninguna superficie de widget o tarjeta emite `data-ds-tone`.
 * ------------------------------------------------------------------------ */

/** Devuelve la etiqueta completa que contiene el índice dado. */
const tagAround = (text, index) => {
    const open = text.lastIndexOf('<', index);
    if (open < 0) return '';
    const close = text.indexOf('>', index);
    return text.slice(open, close < 0 ? index : close + 1);
};

/** Marcas de "yo soy una superficie de tarjeta o de widget". */
const surfaceMarkers = [
    'data-ds-widget-kind',
    'data-layout-item',
    'data-ds-surface="card"',
    'bg-surface',
    'bg-white',
];

const surfaceToneOffenders = [];
for (const { file, text } of sources) {
    for (const match of text.matchAll(/data-ds-tone\s*=/g)) {
        const tag = tagAround(text, match.index);
        if (tag === '') continue;
        const marker = surfaceMarkers.find((candidate) => tag.includes(candidate));
        if (!marker) continue;
        const line = text.slice(0, match.index).split('\n').length;
        surfaceToneOffenders.push(`${file}:${line} (${marker})`);
    }
}

assert(
    surfaceToneOffenders.length === 0,
    `Ninguna superficie de widget o tarjeta emite data-ds-tone (relleno completo). Infractores: ${surfaceToneOffenders.join(', ') || 'ninguno'}.`
);

/* ---------------------------------------------------------------------------
 * 3. El tono de una tarjeta no es una paleta repartida por posición.
 *
 *    Se leen los catálogos de tarjetas métricas —el patrón `'card' => …(…,
 *    'tono')` del mini dashboard Core y los mapas de tono literales por id de
 *    widget— y se exige mayoría neutra y como mucho dos tonos con color. Un
 *    catálogo donde cada bloque lleva su propio color es exactamente el defecto
 *    que el piloto del Dashboard corrigió: con color en todas partes, ninguna
 *    tarjeta señala.
 * ------------------------------------------------------------------------ */

const tones = ['neutral', 'info', 'success', 'warning', 'attention', 'danger', 'special'];
const toneLiteral = new RegExp(`'(${tones.join('|')})'`);

const paletteOffenders = [];
for (const { file, text } of sources) {
    const lines = text.split('\n');
    const collected = [];
    lines.forEach((line, index) => {
        // Dos formas del mismo patrón, y sólo esas dos: el catálogo de tarjetas
        // del mini dashboard Core (`'id' => ['label' => …, 'card' => $factory(…,
        // 'tono', …)]`) y el mapa literal de tono POR ID DE WIDGET
        // (`'kpi_users' => 'info',`), que es el que reparte una paleta por
        // posición. Un mapa de ESTADO de dominio (`'entregado' => 'success'`,
        // `'payment' => 'success'`) no entra: ahí el tono sí comunica, y además
        // suele viajar a una insignia o a un icono, no a una superficie.
        const isCardLine = line.includes("'card' =>");
        const widgetToneMapLine = line.match(/^\s*'((?:kpi|widget|block|panel|card|tile)_[a-z0-9_]*)'\s*=>\s*'([a-z]+)',\s*$/);
        if (!isCardLine && !widgetToneMapLine) return;
        const found = isCardLine
            ? line.match(new RegExp(`,\\s*${toneLiteral.source}\\s*[,)]`))
            : (tones.includes(widgetToneMapLine[2]) ? [null, widgetToneMapLine[2]] : null);
        if (!found) return;
        collected.push({ line: index + 1, tone: found[1] });
    });
    if (collected.length < 3) continue;

    // Un grupo es una tanda contigua de entradas de catálogo (hueco <= 3 líneas).
    const groups = [];
    let current = [collected[0]];
    for (const entry of collected.slice(1)) {
        if (entry.line - current[current.length - 1].line <= 3) {
            current.push(entry);
            continue;
        }
        groups.push(current);
        current = [entry];
    }
    groups.push(current);

    for (const group of groups) {
        if (group.length < 3) continue;
        const colored = group.filter((entry) => entry.tone !== 'neutral');
        const distinct = [...new Set(colored.map((entry) => entry.tone))];
        if (colored.length > group.length - colored.length || distinct.length > 2) {
            paletteOffenders.push(
                `${file}:${group[0].line}-${group[group.length - 1].line} → ${group.map((entry) => entry.tone).join('/')}`
            );
        }
    }
}

assert(
    paletteOffenders.length === 0,
    `Ningún catálogo de tarjetas reparte una paleta por posición (mayoría neutra, máximo dos tonos con color). Infractores: ${paletteOffenders.join(' | ') || 'ninguno'}.`
);

/* ---------------------------------------------------------------------------
 * 4. Las superficies conservan fondo (regresión histórica del repositorio).
 * ------------------------------------------------------------------------ */

const dashboardPanel = probe('');
const dashboardPanelBackground = backgroundRulesFor(dashboardPanel.element, dashboardPanel.document);
assert(
    dashboardPanelBackground.some((rule) => rule.declaration.includes('--nxg-dashboard-widget-background')),
    'Un widget del Dashboard sin tono conserva la superficie de tarjeta.'
);

const miniDom = new JSDOM(`<html data-ds-v2="1" data-ds-card="elevated" data-ds-dashboard-kpi="accented"><body>
    <section class="core-mini-dashboard" data-core-mini-dashboard="1">
        <div class="core-mini-dashboard__grid" data-ds-component="dashboard-layout" data-core-mini-dashboard-grid="1">
            <article data-layout-item="probe" data-ds-widget-kind="kpi" data-ds-layout-profile="kpi" data-ds-accent="neutral" data-ds-surface="card" class="core-mini-dashboard__slot"></article>
        </div>
    </section>
</body></html>`);
const miniSlot = miniDom.window.document.querySelector('.core-mini-dashboard__slot');
const miniSlotBackground = backgroundRulesFor(miniSlot, miniDom.window.document);

assert(
    miniSlotBackground.some((rule) => rule.declaration.includes('--core-mini-dashboard-slot-background')),
    'El slot del mini dashboard conserva su propia superficie de tarjeta.'
);
assert(
    !miniSlotBackground.some((rule) => rule.declaration.includes('--ds-tone-surface')),
    'El slot del mini dashboard no recibe relleno de tono: su color viaja como acento lateral.'
);

/* ---------------------------------------------------------------------------
 * 5. Paleta de grafico: una sola, derivada de tokens, sin literales en la vista.
 *
 *    Un <canvas> no resuelve `var()`, asi que cada vista repetia hexadecimales
 *    y el resultado era un color por POSICION de serie. `core-echarts.js`
 *    resuelve ahora los tokens una vez y las vistas piden intencion por nombre.
 * ------------------------------------------------------------------------ */

const chartRuntime = fs.readFileSync(path.join(root, 'assets/js/core-echarts.js'), 'utf8');

/* Tema minimo con los tokens que la paleta lee, para comprobar que resuelve
   desde el tema y no desde constantes escritas en el runtime. */
const paletteDom = new JSDOM('<html><body></body></html>', { runScripts: 'outside-only' });
paletteDom.window.document.documentElement.style.setProperty('--ds-component-chart-seriesprimary', '#2F63D9');
paletteDom.window.document.documentElement.style.setProperty('--color-surface', '#FFFFFF');
paletteDom.window.document.documentElement.style.setProperty('--ds-semantic-status-success', '#16794A');
paletteDom.window.document.documentElement.style.setProperty('--ds-semantic-status-danger', '#C43737');
paletteDom.window.document.documentElement.style.setProperty('--ds-semantic-content-tertiary', '#6D7A91');
paletteDom.window.eval(chartRuntime);
const charts = paletteDom.window.CRMECharts;

assert(!!charts && typeof charts.palette === 'function', 'El runtime de gráficos publica su paleta única.');

const hue = (color) => {
    const [, r, g, b] = String(color).match(/^#(..)(..)(..)$/i).map((part, index) => index === 0 ? part : parseInt(part, 16));
    const max = Math.max(r, g, b);
    const min = Math.min(r, g, b);
    if (max === min) return 0;
    const d = max - min;
    const h = max === r ? ((g - b) / d) % 6 : (max === g ? ((b - r) / d) + 2 : ((r - g) / d) + 4);
    return Math.round(((h * 60) + 360) % 360);
};

/* Si el runtime pierde la paleta, la aserción de arriba ya lo dice; el resto se
   salta en vez de reventar la prueba entera con un TypeError. */
if (charts && typeof charts.palette === 'function') {
    const defaultFive = charts.palette(null, 5);
    assert(defaultFive.length === 5, `La paleta por defecto se dimensiona al número de series (${defaultFive.length}).`);
    assert(
        defaultFive[0].toUpperCase() === '#2F63D9',
        `La serie principal lleva el acento del tema activo (${defaultFive[0]}).`
    );

    /* Un grado de holgura: la mezcla trabaja en enteros de 0-255 y redondea. Lo
       que se vigila es que no haya CINCO matices distintos, que era el arcoíris. */
    const defaultHues = defaultFive.map(hue);
    assert(
        Math.max(...defaultHues) - Math.min(...defaultHues) <= 3,
        `Las series por defecto comparten un solo matiz, no un color por posición (matices: ${defaultHues.join(', ')}).`
    );

    const rampSix = charts.palette(['ramp'], 6);
    const rampHues = rampSix.map(hue);
    assert(
        rampSix.length === 6 && Math.max(...rampHues) - Math.min(...rampHues) <= 3,
        `Una categoría pide "ramp" y recibe una rampa de un solo matiz del tamaño que necesita (${rampSix.length} pasos).`
    );

    const semantic = charts.palette(['neutral', 'positive', 'negative'], 3);
    assert(
        semantic[1].toUpperCase() === '#16794A' && semantic[2].toUpperCase() === '#C43737',
        `Un estado pide su token semántico y recibe el del tema activo (${semantic.join(', ')}).`
    );
}

/* Y las vistas del núcleo ya no escriben hexadecimales de serie: si vuelven a
   hacerlo, el tema deja de mandar y reaparece el color por posición. */
const chartHexOffenders = [];
for (const { file, text } of sources) {
    if (!file.startsWith('views/')) continue;
    for (const match of text.matchAll(/'colors'\s*=>\s*\[[^\]]*#[0-9a-f]{3,8}/gi)) {
        // `'stroke' => ['colors' => …]` es configuración muerta heredada de
        // ApexCharts: `core-echarts.js` no lee `stroke` en ningún sitio, así que
        // ese hexadecimal no pinta nada y no es un color de serie.
        if (/'stroke'\s*=>\s*\[\s*$/.test(text.slice(Math.max(0, match.index - 24), match.index))) continue;
        chartHexOffenders.push(`${file}:${text.slice(0, match.index).split('\n').length}`);
    }
}
assert(
    chartHexOffenders.length === 0,
    `Ninguna vista del núcleo declara colores de serie en hexadecimal. Infractores: ${chartHexOffenders.join(', ') || 'ninguno'}.`
);

console.log(`\nFailures: ${failures}`);
process.exit(failures === 0 ? 0 : 1);
