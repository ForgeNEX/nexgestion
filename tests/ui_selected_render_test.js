/**
 * RECORRIDO del estado seleccionado, en las TRES familias.
 *
 * ---------------------------------------------------------------------------
 * POR QUÉ ESTA PRUEBA NO SE PARECE A UN CONTRATO DE CADENAS
 * ---------------------------------------------------------------------------
 * En este repositorio han pasado lotes con el contrato en verde y la pantalla
 * rota, porque la prueba aislaba la función arreglada en vez de ejercitar el
 * contenedor entero. Aquí NO se retipea ni una clase ni una expresión: cada
 * fragmento se EXTRAE del fichero real, se renderiza con el PHP real y se
 * conmuta como lo hace el usuario. Las afirmaciones se hacen sobre TODOS los
 * hijos del contenedor, no sobre los que el código enumera.
 *
 * Y la afirmación que de verdad importa en un grupo de selección: después de
 * conmutar queda EXACTAMENTE UNO activo.
 *
 * ---------------------------------------------------------------------------
 * LAS TRES FAMILIAS
 * ---------------------------------------------------------------------------
 *   A) SERVIDOR  `views/notas.php` — el conmutador de modo que destapó el lote.
 *                Conmutar es volver a renderizar con otro `$mode`, que es
 *                literalmente lo que hace el intercambio de HTMX.
 *   B) ALPINE    `views/booking_panel.php` — la barra de pestañas. Alpine no se
 *                puede cargar aquí, así que se leen del DOM las expresiones
 *                REALES de `:aria-selected` y se evalúan contra el estado, que
 *                es lo único que Alpine hace con ellas.
 *   C) JAVASCRIPT `views/configuracion_facturacion.php` — se extrae el `<script>`
 *                real del fichero y se ejecuta; el clic es un clic de verdad.
 */

import { JSDOM } from 'jsdom';
import fs from 'node:fs';
import os from 'node:os';
import path from 'node:path';
import { execFileSync } from 'node:child_process';
import { fileURLToPath } from 'node:url';

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');

let failures = 0;
const assert = (condition, message) => {
    console.log(`${condition ? '[PASS]' : '[FAIL]'} ${message}`);
    if (!condition) {
        failures += 1;
    }
};

const read = (relative) => fs.readFileSync(path.join(root, relative), 'utf8');

/**
 * El trozo del fichero REAL que va de `startNeedle` al primer `endNeedle`
 * posterior, ambos incluidos. Nunca se retipea marcado.
 */
const sliceOf = (source, startNeedle, endNeedle) => {
    const from = source.indexOf(startNeedle);
    if (from === -1) {
        return null;
    }
    const to = source.indexOf(endNeedle, from + startNeedle.length);
    if (to === -1) {
        return null;
    }
    return source.slice(from, to + endNeedle.length);
};

/** Renderiza un fragmento PHP real con un preludio de estado. */
const renderPhp = (prelude, fragment) => {
    const file = path.join(fs.mkdtempSync(path.join(os.tmpdir(), 'ui-selected-')), 'fragment.php');
    const helpers = path.join(root, 'helpers.php').replace(/\\/g, '/');
    fs.writeFileSync(file, `<?php require ${JSON.stringify(helpers)}; ${prelude} ?>\n${fragment}`, 'utf8');
    try {
        return execFileSync('php', [file], { encoding: 'utf8' });
    } finally {
        fs.rmSync(path.dirname(file), { recursive: true, force: true });
    }
};

const dom = (html) => new JSDOM(`<!doctype html><html><body>${html}</body></html>`, { runScripts: 'outside-only' });

/** Los cuatro accionadores que la piel acepta, leídos del CSS compilado. */
const compiled = read('assets/css/compiled.css');
const selectedSelector = (() => {
    const match = compiled.match(/\.ui-selectable:is\(([^)]*\)[^{]*)\{/);
    return match ? match[0].slice(0, -1) : null;
})();

assert(
    selectedSelector !== null,
    `El CSS compilado declara el selector de estado de la primitiva: ${selectedSelector ?? '(no encontrado)'}`,
);

/** ¿Este elemento está seleccionado SEGÚN EL CSS COMPILADO, no según mi idea? */
const isSelected = (element) => (selectedSelector === null ? false : element.matches(selectedSelector));

/* =========================================================================
 * A) FAMILIA SERVIDOR — el conmutador de modo de Notas.
 * ====================================================================== */

const notas = read('views/notas.php');
/*
 * EL ANCLA ERA UNA CADENA LITERAL Y SE QUEDO OBSOLETA — y no fallo por lo que
 * parecia. Buscaba `<div class="inline-flex h-10 ...` y el conmutador ya no
 * empieza asi: la pista del seleccionado le anadio `ui-selectable-track`
 * DELANTE, asi que `sliceOf` devolvia `null` y las dos comprobaciones se
 * ponian rojas sin haber mirado el conmutador ni una vez. Es decir, esta
 * prueba llevaba desde entonces sin comprobar nada de lo que dice comprobar.
 *
 * Se ancla ahora en la CLASE DE LA PISTA, que es lo que la primitiva emite y
 * lo unico que no puede desaparecer sin que el conmutador deje de ser el
 * conmutador; y se acepta cualquier orden de utilidades detras.
 */
const notasSwitcherFrom = notas.indexOf('ui-selectable-track');
const notasSwitcher = notasSwitcherFrom === -1
    ? null
    : sliceOf(notas.slice(notas.lastIndexOf('<div', notasSwitcherFrom)), '<div', '</div>');

assert(notasSwitcher !== null, 'Se localiza el conmutador de modo REAL en views/notas.php.');
assert(
    notasSwitcher !== null && notasSwitcher.includes('ui_selectable_classes('),
    'El conmutador de Notas pasa por la primitiva y no por una piel escrita a mano.',
);

const renderNotas = (mode) => {
    const html = renderPhp(`$mode = ${JSON.stringify(mode)};`, notasSwitcher);
    const document = dom(html).window.document;
    return document.body.firstElementChild;
};

for (const mode of ['lista', 'cuadricula']) {
    const container = renderNotas(mode);
    // TODOS los hijos, no los que enumere el código.
    const children = Array.from(container.children);
    assert(children.length >= 2, `Notas · modo "${mode}": el conmutador renderiza ${children.length} hermanos.`);

    const withoutHook = children.filter((child) => !child.classList.contains('ui-selectable'));
    assert(
        withoutHook.length === 0,
        `Notas · modo "${mode}": los ${children.length} hermanos llevan el gancho de la primitiva.`
            + (withoutHook.length ? ` Sin gancho: ${withoutHook.map((n) => n.outerHTML.slice(0, 90)).join(' | ')}` : ''),
    );

    const withoutAttribute = children.filter((child) => !child.hasAttribute('aria-pressed'));
    assert(
        withoutAttribute.length === 0,
        `Notas · modo "${mode}": los ${children.length} hermanos declaran el atributo de estado, también en falso.`,
    );

    const selected = children.filter(isSelected);
    assert(
        selected.length === 1,
        `Notas · modo "${mode}": queda EXACTAMENTE UNO seleccionado (encontrados ${selected.length}).`,
    );
    assert(
        selected.length === 1 && selected[0].getAttribute('data-notes-view-mode') === mode,
        `Notas · modo "${mode}": el seleccionado es el del modo pedido.`,
    );

    // La piel no puede seguir escrita en el marcado, o ganaría a la primitiva
    // por orden de capa y el atributo dejaría de mandar.
    const painted = children.filter((child) => /(^|\s)(bg-tertiary|text-white|border-tertiary)(\s|$)/.test(child.className));
    assert(
        painted.length === 0,
        `Notas · modo "${mode}": ningún hermano conserva la pintura de estado en su atributo class.`,
    );

    // El comportamiento no se ha perdido por el camino.
    const withoutBehaviour = children.filter((child) => !child.hasAttribute('hx-get') || !child.hasAttribute('hx-target'));
    assert(
        withoutBehaviour.length === 0,
        `Notas · modo "${mode}": los hermanos conservan sus atributos de HTMX.`,
    );
}

// Conmutar de verdad mueve la selección de un hermano al otro.
const notasLista = renderNotas('lista');
const notasCuadricula = renderNotas('cuadricula');
const selectedMode = (container) => {
    const hit = Array.from(container.children).find(isSelected);
    return hit ? hit.getAttribute('data-notes-view-mode') : null;
};
assert(
    selectedMode(notasLista) === 'lista' && selectedMode(notasCuadricula) === 'cuadricula',
    'Notas · conmutar el estado en servidor mueve la selección al hermano correcto.',
);

/* =========================================================================
 * B) FAMILIA ALPINE — la barra de pestañas de la agenda.
 * ====================================================================== */

const booking = read('views/booking_panel.php');
const bookingTabs = sliceOf(
    booking,
    '<div class="flex flex-wrap border-b border-secondary/10 gap-6">',
    '</div>',
);

assert(bookingTabs !== null, 'Se localiza la barra de pestañas REAL en views/booking_panel.php.');

const bookingHtml = renderPhp(
    '$isRestaurantProfile = true; $activeCapabilities = ["supports_diary" => true, "resources" => true]; $capabilities = ["ui" => ["supports_diary" => true]];',
    bookingTabs,
);
const bookingContainer = dom(bookingHtml).window.document.body.firstElementChild;
const bookingButtons = Array.from(bookingContainer.querySelectorAll('button'));

assert(bookingButtons.length === 6, `Agenda: la barra renderiza sus ${bookingButtons.length} pestañas.`);
assert(
    bookingButtons.every((button) => button.classList.contains('ui-selectable')),
    'Agenda: las seis pestañas llevan el gancho de la primitiva.',
);
assert(
    bookingButtons.every((button) => button.getAttribute('role') === 'tab'),
    'Agenda: las seis pestañas declaran el papel que hace válido `aria-selected`.',
);

/**
 * Alpine no está aquí, pero su trabajo con `:aria-selected` es exactamente
 * éste: evaluar la expresión y escribir true/false. Las expresiones se leen
 * del DOM renderizado; no hay ninguna retipeada.
 */
const applyAlpine = (tab) => {
    bookingButtons.forEach((button) => {
        const expression = button.getAttribute(':aria-selected');
        // eslint-disable-next-line no-new-func
        const value = Boolean(new Function('tab', `return (${expression});`)(tab));
        button.setAttribute('aria-selected', value ? 'true' : 'false');
    });
};

assert(
    bookingButtons.every((button) => typeof button.getAttribute(':aria-selected') === 'string'),
    'Agenda: las seis pestañas enlazan el atributo de estado con Alpine.',
);

for (const tab of ['agenda', 'services', 'settings']) {
    applyAlpine(tab);
    const selected = bookingButtons.filter(isSelected);
    assert(
        selected.length === 1,
        `Agenda · pestaña "${tab}": queda EXACTAMENTE UNA seleccionada (encontradas ${selected.length}).`,
    );
    assert(
        selected.length === 1 && selected[0].getAttribute(':aria-selected').includes(`'${tab}'`),
        `Agenda · pestaña "${tab}": la seleccionada es la que corresponde.`,
    );
    const painted = bookingButtons.filter((button) => /(^|\s)(border-primary|text-primary)(\s|$)/.test(button.className));
    assert(
        painted.length === 0,
        `Agenda · pestaña "${tab}": ninguna pestaña conserva la pintura de estado en su class.`,
    );
}

/* =========================================================================
 * C) FAMILIA JAVASCRIPT — las pestañas fiscales.
 * ====================================================================== */

const fiscal = read('views/configuracion_facturacion.php');
const fiscalNav = sliceOf(
    fiscal,
    '<nav class="rounded-[24px] border border-neutral bg-white/90 p-3 shadow-xs" aria-label="Áreas de configuración fiscal">',
    '</nav>',
);
const fiscalScript = sliceOf(fiscal, '<script data-fragment-script="configuracion-facturacion-tabs">', '</script>');

assert(fiscalNav !== null, 'Se localiza la barra de pestañas fiscal REAL en views/configuracion_facturacion.php.');
assert(fiscalScript !== null, 'Se extrae el runtime REAL de las pestañas fiscales; no se retipea.');

const fiscalNavHtml = renderPhp('$canManageBillingConfig = false;', fiscalNav);

// Los paneles existen en el fichero real; se toman sus nombres de allí.
const panelNames = Array.from(new Set(
    Array.from(fiscal.matchAll(/data-fiscal-tab-panel="([a-z]+)"/g)).map((match) => match[1]),
));
assert(panelNames.length >= 4, `Las pestañas fiscales tienen ${panelNames.length} paneles declarados en la vista.`);

const fiscalDom = dom(
    `<div data-fiscal-tabs-root="1">${fiscalNavHtml}`
    + panelNames.map((name) => `<section data-fiscal-tab-panel="${name}"></section>`).join('')
    + '</div>',
);
const fiscalWindow = fiscalDom.window;
fiscalWindow.eval(fiscalScript.replace(/^<script[^>]*>/, '').replace(/<\/script>$/, ''));

const tablist = fiscalWindow.document.querySelector('[role="tablist"]');
const fiscalTabs = Array.from(tablist.querySelectorAll('[role="tab"]'));

assert(fiscalTabs.length >= 5, `Fiscal: la barra renderiza sus ${fiscalTabs.length} pestañas.`);
assert(
    fiscalTabs.every((tab) => tab.classList.contains('ui-selectable')),
    'Fiscal: todas las pestañas llevan el gancho de la primitiva.',
);

const clickAndCheck = (name) => {
    const target = fiscalTabs.find((tab) => tab.getAttribute('data-fiscal-tab-trigger') === name);
    target.dispatchEvent(new fiscalWindow.MouseEvent('click', { bubbles: true }));
    const selected = fiscalTabs.filter(isSelected);
    assert(
        selected.length === 1,
        `Fiscal · clic en "${name}": queda EXACTAMENTE UNA seleccionada (encontradas ${selected.length}).`,
    );
    assert(
        selected.length === 1 && selected[0] === target,
        `Fiscal · clic en "${name}": la seleccionada es la pulsada.`,
    );
    const painted = fiscalTabs.filter((tab) => /(^|\s)(bg-tertiary|text-white|bg-white|border-neutral)(\s|$)/.test(tab.className));
    assert(
        painted.length === 0,
        `Fiscal · clic en "${name}": ninguna pestaña conserva la pintura de estado en su class.`,
    );
};

// El runtime arranca solo y ya deja una elegida.
assert(
    fiscalTabs.filter(isSelected).length === 1,
    'Fiscal: al montar, el runtime deja EXACTAMENTE UNA pestaña seleccionada.',
);

clickAndCheck('emisor');
clickAndCheck('certificado');
clickAndCheck('resumen');

/* =========================================================================
 * D) EL HUECO QUE LA GUARDA DE TEXTO NO PUEDE VER.
 *
 * La guarda lee etiquetas con expresiones regulares y no ve una etiqueta cuyo
 * `<` se abre dentro de una isla PHP. Aquí se comprueba por COMPORTAMIENTO que
 * la piel llega igual: se mira el CSS compilado de verdad.
 * ====================================================================== */

const componentsLayer = compiled.indexOf('.ui-selectable');
const utilitiesMarker = compiled.indexOf('@layer utilities');

assert(componentsLayer !== -1, 'La piel del seleccionado llega al CSS compilado.');
assert(
    utilitiesMarker === -1 || componentsLayer < utilitiesMarker,
    'La piel del seleccionado se emite ANTES que las utilidades, así que una utilidad la sobreescribe por capa.',
);

const restRule = compiled.slice(componentsLayer, compiled.indexOf('.ui-selectable--tab'));
assert(
    !/\b(?:slate|gray|zinc|neutral|stone|red|orange|amber|yellow|lime|green|emerald|teal|cyan|sky|blue|indigo|violet|purple|fuchsia|pink|rose)-\d{2,3}\b/.test(restRule),
    'La piel compilada no contiene ningún matiz de la paleta de Tailwind: sale de los tokens del tema.',
);

console.log('');
console.log(failures === 0 ? 'OK: el recorrido del seleccionado funciona en las tres familias.' : `FALLOS: ${failures}`);
process.exit(failures === 0 ? 0 : 1);
