/**
 * RENDER de la insignia en jsdom, contra el CSS compilado de verdad.
 *
 * El contrato PHP (`tests/ui_badge_primitive_contract_test.php`) comprueba las
 * CADENAS que emite la primitiva. Esta prueba comprueba lo que el navegador
 * hace con ellas, que es donde se rompen las cosas de este repositorio:
 *
 *   1. La insignia de PUNTO no tiene relleno ni borde, y su color vive SÓLO en
 *      el `::before`. Es la variante de las referencias del usuario (chips de
 *      texto, color únicamente en la marca más pequeña).
 *   2. La insignia SUAVE pinta con los tokens `--ds-semantic-status-*`: la
 *      declaración compilada es `var(--ds-semantic-status-success-surface,
 *      #ECFDF3)`, donde el hexadecimal es SÓLO el respaldo de una página sin
 *      Theme V2. Si alguien vuelve a escribir el literal a secas, esto falla.
 *
 * jsdom ni evalúa `::before` ni sustituye `var()` al calcular estilos, así que
 * las dos comprobaciones se hacen leyendo las reglas reales de `compiled.css`.
 * Para que ese detector no sea vacío, la variante suave hace de control
 * positivo: con el mismo detector, sí se le encuentra relleno.
 */

import { JSDOM } from 'jsdom';
import fs from 'node:fs';
import path from 'node:path';
import { execFileSync } from 'node:child_process';
import { fileURLToPath } from 'node:url';

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
const compiled = fs.readFileSync(path.join(root, 'assets/css/compiled.css'), 'utf8');

let failures = 0;
const assert = (condition, message) => {
    console.log(`${condition ? '[PASS]' : '[FAIL]'} ${message}`);
    if (!condition) {
        failures += 1;
    }
};

/** Pide a PHP la cadena de clases real de la primitiva. */
const badgeClasses = (tone, variant, size = 'sm', roundedFull = false) => execFileSync(
    'php',
    [
        '-r',
        `require "${path.join(root, 'helpers.php').replace(/\\/g, '/')}";`
        + ` echo ui_badge_classes(${JSON.stringify(tone)}, ${JSON.stringify(variant)},`
        + ` ${JSON.stringify(size)}, ${roundedFull ? 'true' : 'false'});`,
    ],
    { encoding: 'utf8' },
).trim();

/** Escapa una clase de Tailwind como lo hace el CSS compilado. */
const escapeClass = (name) => name.replace(/([[\]().,#:'/])/g, '\\$1');

/** Cuerpo de la regla de una clase concreta en compiled.css (o null). */
const ruleFor = (className, pseudo = '') => {
    const selector = `.${escapeClass(className)}${pseudo}`;
    const index = compiled.indexOf(`${selector}{`);
    if (index === -1) {
        return null;
    }
    const start = index + selector.length + 1;
    return compiled.slice(start, compiled.indexOf('}', start));
};

/* -------------------------------------------------------------------------
 * 1. La insignia de punto: sin relleno, color sólo en el punto.
 * ---------------------------------------------------------------------- */

const dotClasses = badgeClasses('success', 'dot');

const dom = new JSDOM(`<!doctype html><html><head><style>${compiled}</style></head><body>
  <span id="dot" class="${dotClasses}">Calificado</span>
  <span id="soft" class="${badgeClasses('success', 'soft')}">Calificado</span>
  <span id="neutral-dot" class="${badgeClasses('neutral', 'dot')}">Nuevo</span>
</body></html>`, { pretendToBeVisual: true });

const { document, getComputedStyle } = dom.window;
const dotEl = document.getElementById('dot');
const softEl = document.getElementById('soft');

const transparent = (value) => value === ''
    || value === 'transparent'
    || value === 'rgba(0, 0, 0, 0)'
    || value === 'initial';

const dotStyle = getComputedStyle(dotEl);
assert(
    transparent(dotStyle.backgroundColor),
    `La insignia de punto no tiene relleno (background-color = "${dotStyle.backgroundColor}").`,
);
assert(
    dotStyle.borderStyle === '' || dotStyle.borderStyle === 'none' || dotStyle.borderWidth === '' || dotStyle.borderWidth === '0px',
    `La insignia de punto no dibuja borde (border-width = "${dotStyle.borderWidth}", style = "${dotStyle.borderStyle}").`,
);
assert(
    dotStyle.textTransform === '' || dotStyle.textTransform === 'none',
    `La insignia de punto no fuerza mayúsculas (text-transform = "${dotStyle.textTransform}").`,
);

// Ninguna clase de la variante de punto, salvo las `before:`, pinta un fondo.
const dotFillingClasses = dotClasses
    .split(/\s+/)
    .filter((name) => name !== '' && !name.startsWith('before:'))
    .filter((name) => {
        const body = ruleFor(name);
        return body !== null && /(?:^|;)\s*background(?:-color)?\s*:/.test(body);
    });
assert(
    dotFillingClasses.length === 0,
    `El color de la insignia de punto vive sólo en el punto (clases que rellenan: ${JSON.stringify(dotFillingClasses)}).`,
);

// Y el punto existe de verdad: hay una regla ::before con su color de estado.
const dotColorClass = dotClasses.split(/\s+/).find((name) => name.startsWith('before:bg-'));
const dotRule = dotColorClass ? ruleFor(dotColorClass, ':before') : null;
assert(
    dotRule !== null && /background-color:\s*var\(--ds-semantic-status-success/.test(dotRule),
    `El punto se pinta en ::before con el token de estado (regla = ${JSON.stringify(dotRule)}).`,
);
const dotSizeClass = dotClasses.split(/\s+/).find((name) => /^before:w-/.test(name));
assert(
    dotSizeClass !== undefined && ruleFor(dotSizeClass, ':before') !== null,
    'El punto tiene tamaño propio declarado en ::before.',
);

// El punto neutro es distinto del de éxito: el tono sigue informando.
const neutralDotClass = badgeClasses('neutral', 'dot').split(/\s+/).find((name) => name.startsWith('before:bg-'));
assert(
    neutralDotClass !== dotColorClass,
    'El punto neutro y el de éxito no son el mismo color.',
);

/* -------------------------------------------------------------------------
 * 2. La insignia suave usa los tokens del tema, no literales.
 * ---------------------------------------------------------------------- */

// CONTROL POSITIVO. jsdom no sustituye `var()` al calcular estilos, así que un
// `getComputedStyle().backgroundColor` sale transparente incluso cuando la
// regla SÍ pinta. Por eso la comprobación de "el punto no rellena" se hace
// sobre las reglas de compiled.css, y aquí se demuestra que ese detector no es
// vacío: la variante suave, con el mismo detector, sí encuentra relleno.
const softFillingClasses = badgeClasses('success', 'soft')
    .split(/\s+/)
    .filter((name) => name !== '')
    .filter((name) => {
        const body = ruleFor(name);
        return body !== null && /(?:^|;)\s*background(?:-color)?\s*:/.test(body);
    });
assert(
    softFillingClasses.length > 0,
    `La insignia suave sí tiene superficie, y el detector la ve (${JSON.stringify(softFillingClasses)}).`,
);
assert(
    softEl.className.includes('rounded-md') && !dotEl.className.includes('rounded-md'),
    'La suave conserva la geometría de píldora y la de punto no la necesita.',
);

for (const [role, prefix, token] of [
    ['fondo', 'bg-', '--ds-semantic-status-success-surface'],
    ['texto', 'text-', '--ds-semantic-status-success'],
    ['borde', 'border-', '--ds-semantic-status-success-border'],
]) {
    const className = badgeClasses('success', 'soft')
        .split(/\s+/)
        .find((name) => name.startsWith(prefix) && name.includes('[var('));
    const body = className ? ruleFor(className) : null;
    assert(
        body !== null && body.includes(`var(${token}`),
        `El ${role} de la insignia suave sale de ${token} (clase = ${className}).`,
    );
}

// El tema manda: la declaración es un `var()` del token y el hexadecimal es
// SÓLO el respaldo para una página sin Theme V2 (formularios públicos). Si
// alguien invierte el orden y escribe el literal, esto falla.
const softSurfaceClass = badgeClasses('success', 'soft')
    .split(/\s+/)
    .find((name) => name.startsWith('bg-[var('));
const softSurfaceRule = softSurfaceClass ? ruleFor(softSurfaceClass) : null;
assert(
    softSurfaceRule !== null
        && /^background-color:\s*var\(--ds-semantic-status-success-surface,\s*#[0-9a-f]{6}\)$/i.test(softSurfaceRule.trim()),
    `El color de la insignia suave lo decide el token y el literal es sólo respaldo (regla = ${JSON.stringify(softSurfaceRule)}).`,
);

// Y ese token existe de verdad en el esquema de temas: si no, el respaldo sería
// lo único que se ve nunca y la insignia no seguiría al tema.
const themeSchema = fs.readFileSync(path.join(root, 'src/Themes/ThemeSchema.php'), 'utf8');
for (const token of ['success_surface', 'success_border', 'warning_surface', 'danger_surface', 'info_surface', 'special_surface']) {
    assert(
        themeSchema.includes(`'${token}'`),
        `ThemeSchema declara ${token}, así que el tema puede mandar sobre la insignia.`,
    );
}

// Y no queda ningún matiz de la paleta de Tailwind en la cadena.
const tailwindHue = /\b(?:bg|text|border)-(?:slate|gray|zinc|stone|red|orange|amber|yellow|lime|green|emerald|teal|cyan|sky|blue|indigo|violet|purple|fuchsia|pink|rose)-\d{2,3}\b/;
for (const tone of ['neutral', 'info', 'success', 'warning', 'danger', 'special']) {
    for (const variant of ['dot', 'soft', 'solid']) {
        const classes = badgeClasses(tone, variant);
        assert(
            !tailwindHue.test(classes),
            `${variant}/${tone} no usa ningún matiz literal de Tailwind.`,
        );
    }
}

console.log('');
console.log(failures === 0
    ? 'OK: la insignia se pinta como dice que se pinta.'
    : `FALLOS: ${failures}`);

process.exit(failures === 0 ? 0 : 1);
