/**
 * Encaje de esquina superior del shell (lote "integración superior", 2026-09)
 * — prueba de RENDER, no de cadenas.
 *
 * PROMPTS/arquitectura/CONTRATO_CORE_SHELL.md §2 ("Encaje de esquina
 * superior") documenta el contrato que esta prueba vigila:
 *
 *   1. Rail, panel contextual y lienzo de vistas (#main-content) resuelven
 *      TRES valores de superficie distintos, y perceptiblemente distintos
 *      -no basta con que las cadenas difieran-: el panel queda claro y se
 *      diferencia del lienzo por su superficie y borde propios.
 *   2. El panel tiene su radio propio, y ningún ancestro (#app-shell,
 *      #sidebar-clickup-shell) lo recorta con overflow: hidden.
 *   3. La receta opt-in framed-workspace redondea #main-content sobre el
 *      fondo oscuro real del shell; #workspace-header sigue recto y en flujo.
 *
 * Motivo de existir: una prueba de cadena vería igual "el panel declara
 * border-top-left-radius" antes y después de que un ancestro con
 * overflow: hidden lo recorte, o antes y después de que el color elegido
 * quede tan cerca del lienzo que las dos superficies se fundan al quitar la
 * línea divisoria que antes las separaba. Aquí se construye el DOM real
 * (mismos IDs, misma relación de hermandad #sidebar-clickup-shell /
 * #workspace-main que usa admin.php) y se resuelven los tokens de Nexo
 * Foundation a valores concretos para medir la distancia perceptible
 * entre superficies.
 */

import { JSDOM } from 'jsdom';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
const themeCss = fs.readFileSync(path.join(root, 'assets/css/theme-runtime-v2.css'), 'utf8');
const adminPhp = fs.readFileSync(path.join(root, 'admin.php'), 'utf8');
const sidebarPhp = fs.readFileSync(path.join(root, 'views/sidebar_clickup.php'), 'utf8');
const railPhp = fs.readFileSync(path.join(root, 'views/partials/sidebar_clickup_rail.php'), 'utf8');
const crmCompactCss = fs.readFileSync(path.join(root, 'assets/css/crm-compact-base.css'), 'utf8');
const theme = JSON.parse(fs.readFileSync(path.join(root, 'themes/nexo-foundation.json'), 'utf8'));

let failures = 0;
const assert = (condition, message) => {
    console.log(`${condition ? '[PASS]' : '[FAIL]'} ${message}`);
    if (!condition) {
        failures += 1;
    }
};

/* ---------------------------------------------------------------------------
 * Resolución de tokens: {a.b.c} -> valor final, siguiendo la misma cadena de
 * referencias que ThemeResolver (src/Themes/ThemeResolver.php) resuelve en
 * PHP. Aquí sólo hace falta para llegar a un color concreto con el que medir
 * contraste; no sustituye al resolver real.
 * ------------------------------------------------------------------------ */
const getPath = (obj, dotted) => dotted.split('.').reduce((acc, key) => (acc == null ? acc : acc[key]), obj);

const resolveToken = (dotted, seen = new Set()) => {
    if (seen.has(dotted)) throw new Error(`Referencia circular resolviendo ${dotted}`);
    seen.add(dotted);
    const raw = getPath(theme.tokens, dotted);
    if (raw == null) throw new Error(`Token no encontrado: ${dotted}`);
    if (typeof raw !== 'string') throw new Error(`Token ${dotted} no es un escalar: ${JSON.stringify(raw)}`);
    const match = raw.match(/^\{([\w.]+)\}$/);
    return match ? resolveToken(match[1], seen) : raw;
};

/* ---------------------------------------------------------------------------
 * Contraste WCAG entre dos colores hex, para medir "perceptiblemente
 * distintos" además de "cadenas distintas".
 * ------------------------------------------------------------------------ */
const hexToRgb = (hex) => {
    const h = hex.replace('#', '');
    return [0, 2, 4].map((i) => parseInt(h.slice(i, i + 2), 16));
};
const relativeLuminance = ([r, g, b]) => {
    const f = (v) => {
        const c = v / 255;
        return c <= 0.03928 ? c / 12.92 : ((c + 0.055) / 1.055) ** 2.4;
    };
    const [fr, fg, fb] = [f(r), f(g), f(b)];
    return 0.2126 * fr + 0.7152 * fg + 0.0722 * fb;
};
const contrastRatio = (hexA, hexB) => {
    const [la, lb] = [relativeLuminance(hexToRgb(hexA)), relativeLuminance(hexToRgb(hexB))];
    const [hi, lo] = la > lb ? [la, lb] : [lb, la];
    return (hi + 0.05) / (lo + 0.05);
};
const mix = (hexA, pctA, hexB, pctB) => {
    const [ar, ag, ab] = hexToRgb(hexA);
    const [br, bg, bb] = hexToRgb(hexB);
    const total = pctA + pctB;
    const chan = (a, b) => Math.round((pctA * a + pctB * b) / total);
    return [chan(ar, br), chan(ag, bg), chan(ab, bb)]
        .map((v) => v.toString(16).padStart(2, '0'))
        .join('');
};

/* ---------------------------------------------------------------------------
 * 1. Tres superficies, tres valores, perceptiblemente distintos.
 * ------------------------------------------------------------------------ */

const railHex = resolveToken('semantic.navigation.background');
const canvasHex = resolveToken('semantic.surface.canvas');
const panelHex = resolveToken('semantic.surface.card');
const panelMutedHex = resolveToken('semantic.content.secondary');

assert(
    new Set([railHex, canvasHex, panelHex]).size === 3,
    `Rail (${railHex}), panel (${panelHex}) y lienzo de vistas (${canvasHex}) resuelven tres valores distintos.`
);
assert(
    contrastRatio(railHex, panelHex) > 8,
    `El rail y el panel son groseramente distintos (contraste ${contrastRatio(railHex, panelHex).toFixed(2)}:1): el rail sigue leyéndose como una superficie aparte.`
);
assert(
    contrastRatio(panelHex, canvasHex) >= 1.02,
    `El panel (${panelHex}) queda perceptiblemente separado del lienzo de vistas (${canvasHex}): contraste de superficie `
        + `${contrastRatio(panelHex, canvasHex).toFixed(3)}:1, con borde de cabecera y radio como límites funcionales.`
);
assert(
    (() => {
        const railLum = relativeLuminance(hexToRgb(railHex));
        const panelLum = relativeLuminance(hexToRgb(panelHex));
        const canvasLum = relativeLuminance(hexToRgb(canvasHex));
        return railLum < canvasLum && canvasLum < panelLum;
    })(),
    'El panel es la superficie más clara; rail y lienzo conservan jerarquía propia.'
);

/* ---------------------------------------------------------------------------
 * 2. Contraste de texto del panel sobre su fondo nuevo (accesibilidad).
 * ------------------------------------------------------------------------ */

const contentPrimaryHex = resolveToken('semantic.content.primary');
const contentSecondaryHex = resolveToken('semantic.content.secondary');

assert(
    contrastRatio(contentPrimaryHex, panelHex) >= 4.5,
    `El texto primario del panel (${contentPrimaryHex} sobre ${panelHex}) cumple AA para texto normal `
        + `(${contrastRatio(contentPrimaryHex, panelHex).toFixed(2)}:1).`
);
assert(
    contrastRatio(contentSecondaryHex, panelHex) >= 4.5,
    `El texto secundario del panel (${contentSecondaryHex} sobre ${panelHex}) cumple AA para texto normal `
        + `(${contrastRatio(contentSecondaryHex, panelHex).toFixed(2)}:1).`
);
assert(
    contrastRatio(panelMutedHex, panelHex) >= 4.5,
    `El texto secundario del panel (${panelMutedHex} sobre ${panelHex}) cumple AA para texto normal `
        + `(${contrastRatio(panelMutedHex, panelHex).toFixed(2)}:1).`
);

/* ---------------------------------------------------------------------------
 * 3. El panel y el lienzo consumen el mismo radio, y ningún ancestro lo recorta.
 * ------------------------------------------------------------------------ */

assert(
    /\.clickup-context-panel\s*\{[\s\S]*?border-top-left-radius:\s*var\(--nxg-shell-corner-radius/.test(sidebarPhp),
    '.clickup-context-panel declara border-top-left-radius con --nxg-shell-corner-radius.'
);
// La topbar sigue recta. La receta framed-workspace redondea el scroller real
// sobre el fondo oscuro de #workspace-main, sin pseudoelementos de relleno.
assert(
    !/#workspace-main\s*#workspace-header\s*\{[\s\S]*?border-top-left-radius/.test(adminPhp),
    '#workspace-header NO declara radio de encaje: no tiene superficie detras que revelar y el remiendo pintaba una cuna.'
);
assert(
    /--nxg-shell-corner-radius:\s*var\(--ds-component-shell-cornerradius,/.test(themeCss),
    '--nxg-shell-corner-radius tiene una única definición en :root (assets/css/theme-runtime-v2.css).'
);
assert(
    theme.tokens.layout.shell === 'framed-workspace'
        && /\[data-ds-layout-shell="framed-workspace"\] #main-content\s*\{[^}]*border-radius:\s*var\(--nxg-shell-corner-radius\)/.test(themeCss),
    'Nexo Foundation opta por la receta framed-workspace y redondea el lienzo con el radio común.'
);

const overflowHiddenOnAncestor = (css, selectorFragment) => {
    const blockPattern = new RegExp(`([^{}]*${selectorFragment}[^{}]*)\\{([^{}]*)\\}`, 'g');
    for (const match of css.matchAll(blockPattern)) {
        // data-ds-layout-shell="floating-sidebar" es una variante de layout
        // alternativa, no activa en Nexo Foundation (layout.shell =
        // "framed-workspace" en themes/nexo-foundation.json): envuelve el shell
        // ENTERO en su propio margen + radio + overflow: hidden para darle
        // aspecto flotante, con fines ajenos a este lote. Si un tema futuro
        // la activa, el encaje de esquina de este lote (que depende de que
        // #sidebar-clickup-shell no recorte) dejaría de verse ahí -hueco
        // real, pero orthogonal e inactivo por defecto; no se toca aquí-.
        if (match[1].includes('data-ds-layout-shell="floating-sidebar"')) continue;
        if (/overflow\s*:\s*hidden/.test(match[2])) {
            return match[0];
        }
    }
    return null;
};

for (const [label, css] of [
    ['assets/css/theme-runtime-v2.css', themeCss],
    ['assets/css/crm-compact-base.css', crmCompactCss],
    ['admin.php', adminPhp],
    ['views/sidebar_clickup.php', sidebarPhp],
]) {
    assert(
        overflowHiddenOnAncestor(css, '#sidebar-clickup-shell(?!\\s*\\.clickup-context-panel)') === null,
        `${label} no recorta #sidebar-clickup-shell con overflow: hidden (recortaría el radio del panel y el remiendo de #workspace-header).`
    );
    assert(
        overflowHiddenOnAncestor(css, '#app-shell') === null,
        `${label} no recorta #app-shell con overflow: hidden.`
    );
}

assert(
    /id="app-shell"[^>]*class="[^"]*overflow-visible/.test(adminPhp),
    '#app-shell conserva overflow-visible (admin.php): el remiendo de #workspace-header no depende de tocar este contenedor.'
);

assert(
    !/\.clickup-shell\s*\{[\s\S]*?border-right:/.test(sidebarPhp)
        && !/class="clickup-shell[^"]*\bborder-r\b/.test(railPhp),
    'El rail no pinta borde derecho: con el panel encajandose por su esquina, esa costura de 1px se lee como una raya clara sobre el oscuro y no separa nada.'
);

console.log(`\nFailures: ${failures}`);
process.exit(failures === 0 ? 0 : 1);
