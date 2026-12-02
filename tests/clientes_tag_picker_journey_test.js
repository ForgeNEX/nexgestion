const fs = require('fs');
const path = require('path');
const { execFileSync } = require('child_process');
const { JSDOM } = require('jsdom');

/**
 * Selector de etiquetas de la tabla de Clientes — prueba de RECORRIDO.
 *
 * Reproduce lo reportado: "los menús que levantan contenido, por ejemplo
 * etiquetas, no levantan; flashea pero no carga nada". El menú es el botón de
 * icono de la columna ETIQUETAS de cada fila
 * (`views/partials/clientes/lista.php`, `data-client-tag-assign-btn`), que
 * levanta `CorePines.openAssignmentPicker`.
 *
 * CAUSA QUE FIJA ESTA PRUEBA. La primitiva cerraba EN SILENCIO cuando el
 * catálogo venía vacío y quien llamaba no pasaba `emptyMessage`: el botón
 * respondía al clic y no aparecía nada, sin error ni rastro en el DOM. En un
 * inquilino sin etiquetas creadas -todas las filas dicen "Sin etiquetas"- eso
 * es exactamente el síntoma.
 *
 * POR QUÉ EL CONTENEDOR ENTERO Y NO LA FUNCIÓN. Ya existe
 * tests/core_pines_assignment_picker_runtime_test.js, que llama a
 * `openAssignmentPicker()` directamente: por eso no vio esto, porque el fallo
 * está en el CAMINO -qué opciones compone la vista y qué no le pasa a la
 * primitiva-, no dentro de la función. Aquí se monta el markup REAL del partial
 * (renderizado por PHP en tests/fixtures/clientes_tag_picker_render.php), se
 * ejecutan los <script> REALES de la vista y del runtime, se pulsa el botón
 * REAL de la fila y se afirma sobre TODOS los hijos del panel: que existe, que
 * es visible, qué dice, que ofrece salida y que sigue abierto después del ciclo
 * de eventos.
 */

const root = path.resolve(__dirname, '..');
const fixture = path.join(root, 'tests/fixtures/clientes_tag_picker_render.php');

let failures = 0;
const assert = (condition, message) => {
    console.log(`${condition ? '[PASS]' : '[FAIL]'} ${message}`);
    if (!condition) {
        failures += 1;
    }
};

const render = (catalogMode) => execFileSync('php', [fixture, catalogMode], {
    encoding: 'utf8',
    maxBuffer: 32 * 1024 * 1024,
});

const mount = (catalogMode) => {
    const fragment = render(catalogMode);
    const dom = new JSDOM(
        `<!doctype html><html><body><div id="main-content">${fragment}</div></body></html>`,
        { runScripts: 'outside-only', pretendToBeVisual: true, url: 'http://localhost/admin.php?view=clientes' }
    );
    const { window } = dom;
    const errors = [];

    // El caparazón que admin.php da a la vista, reducido a lo que el fragmento
    // toca: HTMX y fetch se doblan para que ninguna acción salga a la red.
    window.alert = (message) => errors.push(`alert: ${message}`);
    window.confirm = () => true;
    window.htmx = { ajax: () => {}, process: () => {}, trigger: () => {} };
    window.fetch = () => Promise.resolve({ ok: true, json: () => Promise.resolve({ ok: true }) });

    for (const runtime of ['assets/js/core-pines.js', 'assets/js/core-select.js', 'assets/js/core-list.js']) {
        window.eval(fs.readFileSync(path.join(root, runtime), 'utf8'));
    }
    // Las islas del fragmento, en su orden real.
    window.document.querySelectorAll('script:not([src])').forEach((node, index) => {
        const type = (node.getAttribute('type') || '').toLowerCase();
        if (type && !/javascript|module/.test(type)) return;
        try {
            window.eval(node.textContent);
        } catch (error) {
            errors.push(`isla ${index}: ${error.constructor.name}: ${error.message}`);
        }
    });

    return { window, document: window.document, errors };
};

const tick = (window) => new Promise((resolve) => window.setTimeout(resolve, 0));
// El selector se coloca y toma el foco dentro de un requestAnimationFrame, que
// en jsdom corre sobre un temporizador de ~16 ms: sin esperar el fotograma, la
// prueba miraría el panel antes de que la primitiva termine de abrirlo.
const frame = (window) => new Promise((resolve) => window.requestAnimationFrame(() => window.setTimeout(resolve, 0)));

(async () => {
    /* ---------------------------------------------------------------------
     * 1. Catálogo VACÍO: el caso reportado.
     * ------------------------------------------------------------------ */
    {
        const { window, document, errors } = mount('empty');
        assert(errors.length === 0, `El fragmento monta sin errores de JavaScript (${errors.join(' | ') || 'ninguno'}).`);

        const rows = Array.from(document.querySelectorAll('[data-client-row="1"]'));
        assert(rows.length > 0, 'La tabla renderiza al menos una fila de cliente.');
        assert(
            document.body.textContent.includes('Sin etiquetas'),
            'La columna Etiquetas declara el vacío, que es el estado del inquilino reportado.'
        );

        const trigger = document.querySelector('[data-client-tag-assign-btn]');
        assert(trigger instanceof window.HTMLElement, 'La fila trae el botón que levanta el selector de etiquetas.');
        trigger.getBoundingClientRect = () => ({ left: 1146, right: 1178, top: 288, bottom: 320, width: 32, height: 32 });

        trigger.click();
        await frame(window);

        const portal = document.getElementById('core-pines-assignment-picker-root');
        assert(portal !== null, 'EL MENÚ SE LEVANTA AUNQUE NO HAYA NINGUNA ETIQUETA: el portal existe en el DOM.');
        if (portal) {
            assert(!portal.classList.contains('hidden'), 'El portal queda visible, no oculto.');

            const panel = portal.querySelector('[data-core-pines-assignment-picker-panel="1"]');
            assert(panel !== null, 'El panel del selector está montado dentro del portal.');

            const children = Array.from(panel ? panel.children : []);
            assert(children.length >= 2, `El panel trae contenido, no una caja vacía (hijos: ${children.length}).`);

            const title = panel.querySelector('.core-pines-assignment-picker__title');
            assert(title !== null && title.textContent.trim() === 'Etiquetas', 'El panel se presenta con su título.');

            const empty = panel.querySelector('.core-pines-assignment-picker__empty');
            assert(empty !== null, 'El panel dice que no hay nada que elegir en lugar de desaparecer.');
            assert(
                empty !== null && empty.textContent.trim() !== '',
                `El mensaje de vacío no está en blanco (obtenido: ${JSON.stringify(empty ? empty.textContent.trim() : null)}).`
            );

            const action = panel.querySelector('[data-core-pines-assignment-picker-empty-action="1"]');
            assert(action !== null, 'El vacío ofrece salida: crear la primera etiqueta sin salir del menú.');
            assert(
                action !== null && document.activeElement === action,
                'El foco aterriza en la salida del vacío, de modo que el teclado no se queda sin destino.'
            );

            // Ningún hijo del panel puede estar oculto por clase.
            const hiddenChildren = children.filter((child) => child.classList.contains('hidden'));
            assert(hiddenChildren.length === 0, 'Ningún hijo del panel se pinta oculto.');

            // El ciclo de eventos no lo cierra por detrás (clic fuera, foco, rAF).
            await tick(window);
            await tick(window);
            assert(
                !document.getElementById('core-pines-assignment-picker-root').classList.contains('hidden'),
                'El menú SIGUE ABIERTO tras el ciclo de eventos: no es un parpadeo.'
            );

            if (action) {
                action.click();
                await tick(window);
                const manager = document.getElementById('clients-tags-modal');
                assert(
                    manager !== null && !manager.classList.contains('hidden'),
                    'La salida del vacío abre el gestor de etiquetas de la vista.'
                );
                assert(
                    document.getElementById('core-pines-assignment-picker-root').classList.contains('hidden'),
                    'Al ir al gestor, el selector se retira en lugar de quedar flotando sobre el modal.'
                );
            }
        }
    }

    /* ---------------------------------------------------------------------
     * 2. CONTRATO DE LA PRIMITIVA: un selector con ancla abre SIEMPRE.
     *
     * La vista ya pasa su propio `emptyMessage`, así que el bloque anterior no
     * puede ver por sí solo la regresión de origen. Aquí se llama a la
     * primitiva con el ancla REAL de la fila y sin `emptyMessage`, que es la
     * forma en la que llamaban Clientes y Prospectos cuando el menú no
     * levantaba: si la primitiva vuelve a cerrarse en silencio, esto falla.
     * ------------------------------------------------------------------ */
    {
        const { window, document } = mount('empty');
        const trigger = document.querySelector('[data-client-tag-assign-btn]');
        trigger.getBoundingClientRect = () => ({ left: 1146, right: 1178, top: 288, bottom: 320, width: 32, height: 32 });

        window.CorePines.openAssignmentPicker({ anchor: trigger, title: 'Etiquetas', items: [], onToggle: () => {} });
        await frame(window);

        const portal = document.getElementById('core-pines-assignment-picker-root');
        assert(
            portal !== null && !portal.classList.contains('hidden'),
            'SIN `emptyMessage` Y SIN OPCIONES, la primitiva abre igualmente en lugar de cerrarse en silencio.'
        );
        const panel = portal ? portal.querySelector('[data-core-pines-assignment-picker-panel="1"]') : null;
        const empty = panel ? panel.querySelector('.core-pines-assignment-picker__empty') : null;
        assert(
            empty !== null && empty.textContent.trim() !== '',
            'La primitiva pone un mensaje de vacío por defecto: `emptyMessage` es personalización, no requisito.'
        );
    }

    /* ---------------------------------------------------------------------
     * 3. Catálogo LLENO: el arreglo no cambia el camino que ya funcionaba.
     * ------------------------------------------------------------------ */
    {
        const { window, document, errors } = mount('full');
        assert(errors.length === 0, `Con catálogo lleno el fragmento sigue montando sin errores (${errors.join(' | ') || 'ninguno'}).`);

        const trigger = document.querySelector('[data-client-tag-assign-btn]');
        trigger.getBoundingClientRect = () => ({ left: 1146, right: 1178, top: 288, bottom: 320, width: 32, height: 32 });
        trigger.click();
        await frame(window);

        const portal = document.getElementById('core-pines-assignment-picker-root');
        assert(portal !== null && !portal.classList.contains('hidden'), 'Con etiquetas, el menú se levanta igual que antes.');

        const panel = portal.querySelector('[data-core-pines-assignment-picker-panel="1"]');
        const items = Array.from(panel.querySelectorAll('[data-core-pines-assignment-picker-item="1"]'));
        assert(items.length === 2, `El menú lista el catálogo completo (obtenido: ${items.length}).`);
        assert(
            items.map((item) => item.querySelector('.core-pines-assignment-picker__label').textContent).join(',') === 'VIP,Moroso',
            'Las opciones llevan el nombre real de cada etiqueta.'
        );
        assert(
            items[0].getAttribute('aria-pressed') === 'true' && items[1].getAttribute('aria-pressed') === 'false',
            'La etiqueta ya asignada llega marcada y la otra no.'
        );
        assert(
            panel.querySelector('.core-pines-assignment-picker__empty') === null,
            'Con catálogo lleno no se cuela el estado de vacío.'
        );

        await tick(window);
        assert(
            !document.getElementById('core-pines-assignment-picker-root').classList.contains('hidden'),
            'Con catálogo lleno el menú también sigue abierto tras el ciclo de eventos.'
        );
    }

    console.log(failures === 0
        ? 'OK: el selector de etiquetas de la fila se levanta con catálogo lleno y con catálogo vacío.'
        : `Failures: ${failures}`);
    process.exit(failures === 0 ? 0 : 1);
})();
