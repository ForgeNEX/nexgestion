/**
 * Prueba de RENDER de los iconos migrados a Lucide.
 *
 * El lote retira FontAwesome, que es tipografía y se pinta sola, y lo cambia
 * por Lucide, que monta un SVG con JavaScript. Ese cambio trae dos riesgos que
 * un contrato de cadenas no ve y que esta prueba sí:
 *
 *   1. Que el icono NO se pinte. Si el nombre no existe en el bundle,
 *      `createIcons()` sólo hace `console.warn` y deja el hueco vacío. Aquí se
 *      exige que el nodo tenga un <svg> DENTRO.
 *
 *   2. Que el icono no se pinte TRAS UN SWAP DE HTMX. Los fragmentos que
 *      llegan por HTMX traen `<i data-core-icon>` sin montar; si nadie vuelve
 *      a ejecutar el montaje, el icono no aparece. `core-icons.js` engancha
 *      `htmx:afterSwap` sobre document.body, y eso se comprueba abajo
 *      disparando el evento de verdad.
 *
 * Se monta con el `lucide.min.js` y el `core-icons.js` REALES del repo, no con
 * un doble: la gracia es que falle si el bundle vendorizado no trae un nombre.
 */

import { JSDOM } from 'jsdom';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');

let failures = 0;
const assert = (condition, message) => {
    console.log(`${condition ? '[PASS]' : '[FAIL]'} ${message}`);
    if (!condition) {
        failures += 1;
    }
};

const lucideSource = fs.readFileSync(path.join(root, 'assets/vendor/lucide/lucide.min.js'), 'utf8');
const coreIconsSource = fs.readFileSync(path.join(root, 'assets/js/core-icons.js'), 'utf8');

/** Espera a que el rAF/timeout que agenda `core-icons.js` haya corrido. */
const flush = (dom) => new Promise((resolve) => {
    dom.window.requestAnimationFrame(() => dom.window.setTimeout(resolve, 0));
});

/**
 * Levanta un documento con Lucide y core-icons.js cargados, igual que el shell.
 */
const boot = async (bodyHtml) => {
    const dom = new JSDOM(
        `<!doctype html><html><body>${bodyHtml}</body></html>`,
        { runScripts: 'outside-only', pretendToBeVisual: true }
    );
    dom.window.eval(lucideSource);
    dom.window.eval(coreIconsSource);
    dom.window.document.dispatchEvent(new dom.window.Event('DOMContentLoaded'));
    await flush(dom);
    return dom;
};

/** ¿Ese hueco tiene de verdad un SVG dibujado dentro? */
const isPainted = (dom, selector) => {
    const node = dom.window.document.querySelector(selector);
    if (!node) return false;
    // createIcons() REEMPLAZA el <i> por el <svg>, así que el propio nodo
    // encontrado por el selector puede ser ya el svg.
    if (node.tagName.toLowerCase() === 'svg') {
        return node.querySelector('path, circle, rect, line, polyline, polygon') !== null;
    }
    const svg = node.querySelector('svg');
    return svg !== null && svg.querySelector('path, circle, rect, line, polyline, polygon') !== null;
};

/* -------------------------------------------------------------------------
 * 0. El montaje básico pinta un SVG de verdad.
 * ---------------------------------------------------------------------- */

{
    const dom = await boot('<i data-core-icon="x" class="w-4 h-4" data-test="uno"></i>');
    assert(isPainted(dom, '[data-test="uno"]'), 'Un `data-core-icon` se convierte en un SVG dibujado.');

    const svg = dom.window.document.querySelector('[data-test="uno"]');
    assert(
        svg && svg.getAttribute('class') && svg.getAttribute('class').includes('w-4'),
        'El SVG conserva las clases de tamaño de Tailwind (w-4), que es como se dimensiona.'
    );
    assert(
        svg && svg.getAttribute('stroke') === 'currentColor',
        'El SVG hereda el color del texto (stroke=currentColor), así que las clases text-* siguen valiendo.'
    );
}

/* -------------------------------------------------------------------------
 * 1. Un nombre inexistente NO pinta: la prueba puede distinguirlo.
 *
 * Si esto pintara algo, el resto de la prueba no demostraría nada.
 * ---------------------------------------------------------------------- */

{
    const dom = await boot('<i data-core-icon="no-existe-este-icono" class="w-4 h-4" data-test="malo"></i>');
    assert(
        !isPainted(dom, '[data-test="malo"]'),
        'Un nombre inexistente deja el hueco vacío (por eso hace falta la prueba de nombres).'
    );
}

/* -------------------------------------------------------------------------
 * 2. Los alias históricos de core-icons.js siguen pintando.
 * ---------------------------------------------------------------------- */

{
    const dom = await boot('<i data-core-icon="dashboard" class="w-4 h-4" data-test="alias"></i>');
    assert(isPainted(dom, '[data-test="alias"]'), 'Un alias del catálogo histórico (dashboard) pinta.');
}

/* -------------------------------------------------------------------------
 * 3. Un fragmento REAL de vista migrada se pinta entero.
 *
 * Se toman los iconos tal y como quedan tras la migración, con sus clases de
 * tamaño, para que la prueba se rompa si alguien cambia un nombre por otro que
 * no existe.
 * ---------------------------------------------------------------------- */

{
    const migratedIcons = [
        'x', 'plus', 'check', 'clock', 'loader-circle', 'triangle-alert',
        'send', 'arrow-left', 'square-pen', 'trash-2', 'boxes', 'file-text',
        'contact', 'messages-square', 'bell-off', 'archive', 'circle-help',
        'external-link', 'qr-code', 'printer', 'sliders-horizontal',
        'wand-sparkles', 'spray-can', 'paint-roller', 'receipt-text',
        'file-pen-line', 'folder-tree', 'history', 'package-open',
        'cloud-upload', 'flask-conical', 'list-checks', 'sticky-note',
        'refresh-cw', 'map-pin', 'square-check', 'user-round', 'eraser',
        'graduation-cap', 'radar', 'dog', 'bath', 'bed', 'file-up',
    ];

    const fragment = migratedIcons
        .map((name, index) => `<i data-core-icon="${name}" class="w-4 h-4" data-idx="${index}"></i>`)
        .join('');

    const dom = await boot(`<div id="fragmento">${fragment}</div>`);

    const notPainted = migratedIcons.filter((_, index) => !isPainted(dom, `[data-idx="${index}"]`));
    assert(
        notPainted.length === 0,
        `Los ${migratedIcons.length} iconos migrados se pintan de verdad.`
            + (notPainted.length === 0 ? '' : ` Sin pintar: ${notPainted.join(', ')}`)
    );
}

/* -------------------------------------------------------------------------
 * 4. Un fragmento que llega por HTMX se monta tras el swap.
 *
 * Éste es el riesgo propio del cambio: FontAwesome aparecía solo, Lucide no.
 * ---------------------------------------------------------------------- */

{
    const dom = await boot('<div id="destino"></div>');
    const { document } = dom.window;

    // Llega un fragmento nuevo, como haría HTMX: se inyecta SIN montar.
    const target = document.getElementById('destino');
    target.innerHTML = '<i data-core-icon="square-pen" class="w-4 h-4" data-test="htmx"></i>';

    assert(
        !isPainted(dom, '[data-test="htmx"]'),
        'Antes del swap el icono inyectado todavía no está pintado (la prueba mide el efecto real).'
    );

    // HTMX anuncia el intercambio sobre el nodo intercambiado.
    const swapEvent = new dom.window.Event('htmx:afterSwap', { bubbles: true });
    Object.defineProperty(swapEvent, 'target', { value: target, enumerable: true });
    target.dispatchEvent(swapEvent);
    await flush(dom);

    assert(
        isPainted(dom, '[data-test="htmx"]'),
        'Tras el htmx:afterSwap el icono del fragmento queda pintado.'
    );
}

/* -------------------------------------------------------------------------
 * 5. Un segundo swap sigue montando (el enganche no se pierde ni se duplica).
 * ---------------------------------------------------------------------- */

{
    const dom = await boot('<div id="destino"></div>');
    const { document } = dom.window;
    const target = document.getElementById('destino');

    for (const [turn, iconName] of [[1, 'bell'], [2, 'trash-2']]) {
        target.innerHTML = `<i data-core-icon="${iconName}" class="w-4 h-4" data-test="turno${turn}"></i>`;
        const swapEvent = new dom.window.Event('htmx:afterSwap', { bubbles: true });
        Object.defineProperty(swapEvent, 'target', { value: target, enumerable: true });
        target.dispatchEvent(swapEvent);
        await flush(dom);
        assert(
            isPainted(dom, `[data-test="turno${turn}"]`),
            `El swap número ${turn} deja el icono pintado.`
        );
    }
}

/* -------------------------------------------------------------------------
 * 6. Ninguna vista migrada conserva un <i> de FontAwesome.
 *
 * Comprobación de render sobre el marcado real: se busca en las vistas del
 * núcleo un <i> con clase de FontAwesome, que tras el cambio no pintaría nada
 * porque la hoja ya no se carga.
 * ---------------------------------------------------------------------- */

{
    const viewsDir = path.join(root, 'views');
    const offenders = [];
    for (const entry of fs.readdirSync(viewsDir, { withFileTypes: true, recursive: true })) {
        if (!entry.isFile() || !entry.name.endsWith('.php')) continue;
        const filePath = path.join(entry.parentPath ?? entry.path ?? viewsDir, entry.name);
        const source = fs.readFileSync(filePath, 'utf8');
        if (/<i[^>]*\bclass="[^"]*\b(?:fa-solid|fa-regular|fa-brands|fas|far|fab)\b/.test(source)) {
            offenders.push(path.relative(root, filePath));
        }
    }
    assert(
        offenders.length === 0,
        `Ninguna vista del núcleo conserva un <i> de FontAwesome.${offenders.length === 0 ? '' : ' Quedan: ' + offenders.join(', ')}`
    );
}

console.log(failures === 0
    ? '\nOK: los iconos migrados se pintan, también tras un swap de HTMX.'
    : `\nFALLOS: ${failures}`);

process.exit(failures === 0 ? 0 : 1);
