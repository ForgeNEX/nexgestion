/**
 * RENDER de los botones migrados, en jsdom y contra el CSS compilado.
 *
 * El contrato PHP (`tests/ui_button_primitive_contract_test.php`) comprueba las
 * CADENAS que emite la primitiva. Esta prueba comprueba las dos cosas que la
 * migración podía romper de verdad:
 *
 *   1. QUE EL BOTÓN SIGUE FUNCIONANDO. Migrar una insignia sólo cambia cómo se
 *      ve; migrar un botón puede dejarlo muerto. Se toman botones REALES de las
 *      vistas migradas y se exige que conserven intactos sus atributos de
 *      comportamiento: `type`, `id`, `hx-*`, `@click` de Alpine, `data-*`,
 *      `title` y `aria-*`. Si la migración se hubiera comido uno, aquí se ve.
 *
 *   2. QUE LA ALTURA ES LA DECLARADA. `ui_button_heights()` dice 40 px y 32 px;
 *      la clase que sale de la primitiva tiene que valer eso en el CSS
 *      compilado de verdad, no en la intención.
 *
 * jsdom no resuelve `calc(var(--spacing) * 10)` al calcular estilos, así que la
 * altura se lee de la regla real de `compiled.css` y se compara con la escala
 * de espaciado que el propio fichero declara. jsdom se usa para lo que sí sabe
 * hacer: parsear el marcado y confirmar que el elemento lleva esa clase y que
 * conserva sus atributos.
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

const php = (code) => execFileSync('php', ['-r', code], { encoding: 'utf8' });

const helpers = path.join(root, 'helpers.php').replace(/\\/g, '/');
const buttonClasses = (variant, size, iconOnly = false) => php(
    `require "${helpers}"; echo ui_button_classes(${JSON.stringify(variant)}, ${JSON.stringify(size)}, ${iconOnly ? 'true' : 'false'});`,
).trim();
const declaredHeights = JSON.parse(php(`require "${helpers}"; echo json_encode(ui_button_heights());`));

/** Escapa una clase de Tailwind como lo hace el CSS compilado. */
const escapeClass = (name) => name.replace(/([[\]().,#:'/])/g, '\\$1');

/** Cuerpo de la regla de una clase concreta en compiled.css (o null). */
const ruleFor = (className) => {
    const selector = `.${escapeClass(className)}`;
    const index = compiled.indexOf(`${selector}{`);
    if (index === -1) {
        return null;
    }
    const start = index + selector.length + 1;
    return compiled.slice(start, compiled.indexOf('}', start));
};

/* -------------------------------------------------------------------------
 * 0. La escala de espaciado que usa el CSS compilado.
 * ---------------------------------------------------------------------- */

const spacingMatch = compiled.match(/--spacing:\s*([\d.]+)rem/);
assert(spacingMatch !== null, 'compiled.css declara la escala de espaciado de Tailwind.');
const spacingPx = spacingMatch ? parseFloat(spacingMatch[1]) * 16 : 0;

/* -------------------------------------------------------------------------
 * 1. La altura de cada tamaño vale lo que la primitiva declara.
 * ---------------------------------------------------------------------- */

const variants = ['primary', 'secondary', 'danger', 'ghost'];

for (const [size, expectedPx] of Object.entries(declaredHeights)) {
    const classes = buttonClasses('primary', size);
    const heightClass = classes.split(/\s+/).find((name) => /^h-\d+$/.test(name));
    const body = heightClass ? ruleFor(heightClass) : null;
    const factor = body ? Number((body.match(/calc\(var\(--spacing\)\s*\*\s*([\d.]+)\)/) || [])[1]) : NaN;
    const actualPx = Number.isFinite(factor) ? factor * spacingPx : NaN;
    assert(
        actualPx === expectedPx,
        `El tamaño ${size} mide ${expectedPx}px en compiled.css (clase ${heightClass}, medido ${actualPx}px).`,
    );
}

// LA ESCALA ES LA MISMA PARA LAS CUATRO VARIANTES. Es lo que cierra el desfase
// que dejó la fase 1: si `secondary` midiera distinto que `primary`, el pie de
// modal seguiría escalonado por mucho que ambos pasen por la primitiva.
for (const size of Object.keys(declaredHeights)) {
    const heightClasses = new Set(
        variants.map((variant) => buttonClasses(variant, size).split(/\s+/).find((n) => /^h-\d+$/.test(n))),
    );
    assert(
        heightClasses.size === 1,
        `Las cuatro variantes miden lo mismo en ${size}: ${[...heightClasses].join(' / ')}.`,
    );
}

// Y el botón de icono conserva esa misma altura, para quedar a ras en la barra.
for (const size of Object.keys(declaredHeights)) {
    const icon = buttonClasses('primary', size, true);
    const h = icon.split(/\s+/).find((name) => /^h-\d+$/.test(name));
    const w = icon.split(/\s+/).find((name) => /^w-\d+$/.test(name));
    assert(
        ruleFor(h) !== null && ruleFor(w) !== null && ruleFor(h).replace('height', 'x') === ruleFor(w).replace('width', 'x'),
        `El botón de icono ${size} es un cuadrado real en el CSS compilado (${h} / ${w}).`,
    );
}

/* -------------------------------------------------------------------------
 * 2. Botones REALES de vistas migradas: atributos y altura.
 *
 * Cada caso apunta a un botón concreto por un atributo que lo identifica, no
 * por número de línea. Si alguien lo borra, la prueba lo dice.
 * ---------------------------------------------------------------------- */

const cases = [
    {
        file: 'views/prospectos.php',
        marker: 'id="prospect-open-create"',
        size: 'md',
        iconOnly: true,
        element: 'button',
        keeps: ['type="button"', 'id="prospect-open-create"', 'title="Nuevo prospecto"', 'aria-label="Crear prospecto"'],
    },
    {
        file: 'views/partials/clientes/lista.php',
        marker: 'id="client-open-create"',
        size: 'md',
        iconOnly: true,
        element: 'button',
        keeps: ['type="button"', 'id="client-open-create"', 'title="Alta manual"'],
    },
    {
        file: 'views/extracciones.php',
        marker: 'scope=records&batch_id=',
        size: 'md',
        iconOnly: false,
        element: 'button',
        keeps: ['type="button"', 'hx-get=', 'hx-target="#main-content"', 'hx-push-url='],
    },
    {
        file: 'views/booking_panel.php',
        marker: 'activeResource = {id:0',
        size: 'md',
        iconOnly: false,
        element: 'button',
        keeps: ['type="button"', '@click='],
    },
    {
        file: 'views/tareas.php',
        marker: 'id="task-submit-button"',
        size: 'md',
        iconOnly: false,
        element: 'button',
        keeps: ['type="submit"', 'id="task-submit-button"'],
        keepsClasses: ['crm-mobile-fill'],
    },
    {
        file: 'views/tareas.php',
        marker: 'id="task-thread-send"',
        size: 'md',
        iconOnly: false,
        element: 'button',
        keeps: ['type="submit"', 'id="task-thread-send"'],
        keepsClasses: ['crm-mobile-fill'],
    },
    {
        file: 'views/partials/profile_activity_hub.php',
        marker: 'data-profile-activity-open-interaction=',
        size: 'sm',
        iconOnly: false,
        element: 'button',
        keeps: ['type="button"', 'data-profile-activity-open-interaction='],
    },
    {
        file: 'views/partials/campaigns_email_dashboard.php',
        marker: 'view=mensajes&modo=crear',
        size: 'md',
        iconOnly: false,
        element: 'a',
        keeps: ['href=', 'hx-get=', 'hx-target="#main-content"', 'hx-swap="innerHTML"'],
    },

    // --- Fase 2: secundarios, discretos y destructivos ---------------------
    {
        file: 'views/tareas.php',
        marker: 'id="task-modal-cancel"',
        variant: 'secondary',
        size: 'md',
        iconOnly: false,
        element: 'button',
        keeps: ['type="button"', 'id="task-modal-cancel"'],
        keepsClasses: ['crm-mobile-fill'],
    },
    {
        file: 'views/partials/entity_documents_panel.php',
        marker: 'hx-get="router.php?view=propuestas_presupuestos"',
        variant: 'secondary',
        size: 'sm',
        iconOnly: false,
        element: 'button',
        keeps: ['type="button"', 'hx-get=', 'hx-target="#main-content"'],
    },
    {
        file: 'views/partials/gestion_gastos.php',
        marker: 'data-expense-pdf-payload=',
        variant: 'secondary',
        size: 'sm',
        iconOnly: true,
        element: 'button',
        keeps: ['type="button"', 'data-expense-pdf', 'data-expense-pdf-payload=', 'title="Descargar PDF"'],
    },
    {
        file: 'views/tareas.php',
        marker: '&action=delete_category',
        variant: 'danger',
        size: 'sm',
        iconOnly: false,
        element: 'button',
        keeps: ['type="submit"', 'hx-post=', 'hx-target="#main-content"', 'hx-swap="innerHTML"', 'hx-confirm=', 'name="id"'],
    },
    {
        file: 'views/prospectos.php',
        marker: 'data-route-remove="1"',
        variant: 'danger',
        size: 'sm',
        iconOnly: false,
        element: 'button',
        keeps: ['type="button"', 'data-route-remove="1"'],
    },
    {
        file: 'admin.php',
        marker: 'data-spotlight-open="1"',
        variant: 'ghost',
        size: 'sm',
        iconOnly: true,
        element: 'button',
        keeps: ['data-spotlight-open="1"', 'title="Buscar"'],
    },
];

/**
 * Etiqueta de apertura completa del elemento pedido que contiene el marcador.
 *
 * Se busca hacia atrás el `<elemento` que abre —no un `<` cualquiera, que
 * podría ser una isla PHP dentro de otro atributo— y hacia delante el `>` de
 * cierre contando comillas DESDE el principio de la etiqueta, para que la
 * paridad de comillas sea la real.
 */
const openingTagWith = (source, element, marker) => {
    const at = source.indexOf(marker);
    if (at === -1) {
        return null;
    }
    const opener = new RegExp(`<${element}[\\s>]`, 'gi');
    let start = -1;
    let found;
    while ((found = opener.exec(source)) !== null) {
        if (found.index > at) {
            break;
        }
        start = found.index;
    }
    if (start === -1) {
        return null;
    }
    let end = start;
    let quote = null;
    while (end < source.length) {
        const ch = source[end];
        if (quote) {
            if (ch === quote) {
                quote = null;
            }
        } else if (ch === '"' || ch === "'") {
            quote = ch;
        } else if (ch === '>' && end > start) {
            break;
        }
        end += 1;
    }
    return end < at ? null : source.slice(start, end + 1);
};

for (const item of cases) {
    const source = fs.readFileSync(path.join(root, item.file), 'utf8');
    const tag = openingTagWith(source, item.element, item.marker);
    const label = `${item.file} :: ${item.marker}`;

    if (tag === null) {
        assert(false, `${label}: el botón sigue existiendo en la vista.`);
        continue;
    }

    // El elemento no ha cambiado: un <button> sigue siendo <button>.
    assert(
        new RegExp(`^<${item.element}\\b`, 'i').test(tag),
        `${label}: sigue siendo <${item.element}>.`,
    );

    // La clase la escribe la primitiva, con el tamaño que este lote decidió.
    const variant = item.variant || 'primary';
    const expectedCall = `ui_button_classes('${variant}', '${item.size}'${item.iconOnly ? ', true' : ''})`;
    assert(
        tag.includes(expectedCall),
        `${label}: la clase la decide ${expectedCall}.`,
    );
    assert(
        !/\bbg-tertiary\b/.test(tag) && !/\bborder-secondary\/\d+/.test(tag) && !/\btext-red-\d{3}\b/.test(tag),
        `${label}: ya no queda pintura de variante escrita a mano.`,
    );

    // Los atributos de comportamiento siguen ahí, literales.
    for (const attribute of item.keeps) {
        assert(
            tag.includes(attribute),
            `${label}: conserva ${attribute}`,
        );
    }

    // Y se monta de verdad: jsdom lo parsea y el elemento lleva la clase de
    // altura del tamaño declarado.
    const resolved = tag.replace(
        /<\?php\s+echo\s+ui_button_classes\([^)]*\);\s*\?>/,
        buttonClasses(variant, item.size, item.iconOnly),
    ).replace(/<\?(?:php|=)[\s\S]*?\?>/g, 'X');

    const dom = new JSDOM(
        `<!doctype html><html><head><style>${compiled}</style></head><body>${resolved}</body></html>`,
        { pretendToBeVisual: true },
    );
    const el = dom.window.document.querySelector(item.element);
    assert(el !== null, `${label}: jsdom parsea el marcado migrado.`);
    if (el === null) {
        continue;
    }

    const heightClass = `h-${declaredHeights[item.size] / spacingPx}`;
    assert(
        el.classList.contains(heightClass),
        `${label}: el elemento lleva ${heightClass} (${declaredHeights[item.size]}px).`,
    );
    assert(
        el.matches(`.${escapeClass(heightClass)}`),
        `${label}: el selector de altura del CSS compilado le aplica.`,
    );

    for (const extra of item.keepsClasses || []) {
        assert(
            el.classList.contains(extra),
            `${label}: conserva la clase de maquetación ${extra}.`,
        );
    }

    // Los atributos siguen siendo atributos del elemento, no texto perdido.
    for (const attribute of item.keeps) {
        const name = attribute.replace(/=.*$/, '').replace(/"/g, '');
        assert(
            el.hasAttribute(name),
            `${label}: ${name} llega al DOM como atributo.`,
        );
    }
}

/* -------------------------------------------------------------------------
 * 3. EL DESFASE DE 4 px ESTÁ CERRADO.
 *
 * La fase 1 dejó declarado el efecto: el primario pasaba a 40 px y su vecino
 * «Cancelar», escrito a mano, se quedaba en 36. Aquí se lee el pie de modal
 * REAL y se exige que los dos botones resuelvan a la MISMA altura declarada.
 * Si alguien vuelve a escribir uno de los dos a mano, o le cambia el tamaño,
 * el escalón reaparece y esta prueba lo dice.
 * ---------------------------------------------------------------------- */

const footerSource = fs.readFileSync(path.join(root, 'views/tareas.php'), 'utf8');
const footerPair = [
    { marker: 'id="task-modal-cancel"', expected: 'secondary' },
    { marker: 'id="task-submit-button"', expected: 'primary' },
].map(({ marker, expected }) => {
    const tag = openingTagWith(footerSource, 'button', marker);
    const call = tag && tag.match(/ui_button_classes\('([a-z]+)',\s*'([a-z]+)'/);
    return { marker, expected, variant: call && call[1], size: call && call[2] };
});

for (const item of footerPair) {
    assert(
        item.variant === item.expected,
        `Pie de modal de tareas :: ${item.marker}: lo pinta la primitiva como ${item.expected} (leído: ${item.variant}).`,
    );
}
assert(
    footerPair[0].size !== null && footerPair[0].size === footerPair[1].size,
    `Pie de modal de tareas: «Cancelar» y «Guardar» comparten altura (${footerPair[0].size} / ${footerPair[1].size}); el desfase de 4px de la fase 1 queda cerrado.`,
);

console.log('');
console.log(failures === 0
    ? 'OK: los botones migrados conservan su comportamiento y su altura, y el pie de modal ya no escalona.'
    : `FALLOS: ${failures}`);

process.exit(failures === 0 ? 0 : 1);
