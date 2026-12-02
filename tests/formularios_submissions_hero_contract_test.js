const path = require('path');
const { execFileSync } = require('child_process');
const { JSDOM } = require('jsdom');

/**
 * Formularios recibidos — la cabecera sale de CoreHero, no de marcado propio.
 *
 * La vista traía un `<section class="rounded-2xl border border-slate-200
 * bg-white p-6">` escrito a mano con título, descripción y tres acciones: la
 * misma superficie que `views/partials/module_hero.php` ya resuelve, y con dos
 * matices de Tailwind (`border-slate-200`, `bg-white`) en vez de tokens del
 * tema.
 *
 * POR QUÉ RENDER Y NO CADENA. Lo que hay que fijar no es que el fichero
 * contenga el `include`, sino que en el DOM resultante la cabecera sea el
 * componente del partial, que las tres acciones sigan ahí con sus atributos
 * HTMX EXACTOS, y que sigan apareciendo y desapareciendo según el permiso.
 * Eso se comprueba sobre el markup renderizado por PHP, no sobre el fuente.
 */

const root = path.resolve(__dirname, '..');
const fixture = path.join(root, 'tests/fixtures/formularios_submissions_table_render.php');

let failures = 0;
const assert = (condition, message) => {
    console.log(`${condition ? '[PASS]' : '[FAIL]'} ${message}`);
    if (!condition) {
        failures += 1;
    }
};

const render = (mode) => {
    try {
        return execFileSync('php', [fixture, mode], { encoding: 'utf8', maxBuffer: 32 * 1024 * 1024, stdio: ['ignore', 'pipe', 'pipe'] });
    } catch (error) {
        // Antes de la migración no existe el `include` de CoreHero, así que la
        // fixture no encuentra el tramo de cabecera. Se informa como fallo de
        // contrato, no como excepción del proceso.
        console.log('[FAIL] La vista no compone CoreHero: no hay tramo de cabecera que renderizar.');
        console.log(`       (${String(error.stderr || '').trim() || error.message})`);
        process.exit(1);
    }
};
const parse = (html) => new JSDOM(`<!doctype html><html><body><div id="main-content">${html}</div></body></html>`).window.document;

/* --------------------------------------------------------------------------
 * 1. Con los tres permisos: hero del partial y las tres acciones intactas.
 * ----------------------------------------------------------------------- */
const html = render('hero');
const document = parse(html);

const hero = document.querySelector('[data-ds-component="module-hero"]');
assert(hero !== null, 'LA CABECERA SALE DEL PARTIAL: publica data-ds-component="module-hero".');
assert(
    hero !== null && hero.getAttribute('data-ds-surface') === 'hero-canvas',
    `Adopta la variante por defecto de las vistas Core (obtenido: ${hero && hero.getAttribute('data-ds-surface')}).`
);

const title = hero && hero.querySelector('[data-ds-component="hero-heading"] h1');
assert(
    title !== null && title.textContent.trim() === 'Formularios recibidos',
    `El título es el de la superficie (obtenido: ${JSON.stringify(title && title.textContent.trim())}).`
);
const description = hero && hero.querySelector('.module-hero__subtitle');
assert(
    description !== null && description.textContent.trim().startsWith('Respuestas públicas'),
    'La descripción de la superficie se conserva.'
);

// La piel ya no la escribe la vista: ni matices de Tailwind ni caja propia.
assert(
    !/border-slate-200|bg-white/.test(hero ? hero.outerHTML : ''),
    'La cabecera ya no arrastra matices de Tailwind (border-slate-200 / bg-white).'
);

const actions = hero && hero.querySelector('[data-ds-component="hero-actions"]');
assert(actions !== null, 'Las acciones viven en el slot del partial.');
const buttons = actions ? Array.from(actions.querySelectorAll('button')) : [];
assert(buttons.length === 3, `Las tres acciones siguen ahí (obtenido: ${buttons.length}).`);

const manage = buttons.find((b) => /Gestionar formularios/.test(b.textContent));
assert(manage !== undefined, 'Sigue estando "Gestionar formularios".');
assert(
    manage !== undefined
    && manage.getAttribute('hx-get') === 'router.php?view=formularios_manage'
    && manage.getAttribute('hx-target') === '#main-content'
    && manage.getAttribute('hx-push-url') === 'admin.php?view=formularios_manage',
    'Gestionar formularios conserva ruta, target y push-url de HTMX.'
);

const create = buttons.find((b) => /Nuevo formulario/.test(b.textContent));
assert(create !== undefined, 'Sigue estando "Nuevo formulario".');
assert(
    create !== undefined
    && create.getAttribute('hx-get') === 'router.php?view=formularios_builder'
    && create.getAttribute('hx-target') === '#main-content'
    && create.getAttribute('hx-push-url') === 'admin.php?view=formularios_builder',
    'Nuevo formulario conserva ruta, target y push-url de HTMX.'
);

const statuses = buttons.find((b) => /Editar estados/.test(b.textContent));
assert(statuses !== undefined, 'Sigue estando "Editar estados".');
assert(
    statuses !== undefined
    && statuses.getAttribute('type') === 'button'
    && statuses.getAttribute('onclick') === 'formulariosOpenStatusesManager()',
    'Editar estados conserva su disparador local.'
);

// La piel de los botones sale de la primitiva, que es lo que exige la guarda.
assert(
    buttons.every((b) => b.classList.contains('ui-btn')),
    'Los tres botones se pintan desde `ui_button_classes()`.'
);

/* --------------------------------------------------------------------------
 * 2. Sin permisos: la migración no cambia qué ve cada rol.
 * ----------------------------------------------------------------------- */
const sinPermisos = parse(render('hero-sin-permisos'));
const heroSinPermisos = sinPermisos.querySelector('[data-ds-component="module-hero"]');
assert(heroSinPermisos !== null, 'Sin permisos la cabecera sigue siendo la del partial.');
assert(
    heroSinPermisos !== null && heroSinPermisos.querySelectorAll('[data-ds-component="hero-actions"] button').length === 0,
    'Sin permisos no se cuela ninguna de las tres acciones.'
);
assert(
    heroSinPermisos !== null
    && heroSinPermisos.querySelector('[data-ds-component="hero-actions"]').className.includes('hero-actions--empty'),
    'El slot vacío se declara como tal, que es como el partial lo trata.'
);

console.log(failures === 0
    ? 'OK: Formularios recibidos compone CoreHero y conserva sus tres acciones y sus permisos.'
    : `Failures: ${failures}`);
process.exit(failures === 0 ? 0 : 1);
