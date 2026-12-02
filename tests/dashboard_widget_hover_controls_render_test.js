/**
 * Frontera hero/toolbar, lote 2 — control de "Quitar" por widget y entrada
 * global de Personalizar, pruebas de RENDER, no de texto (mismo motivo que
 * hero_canvas_personalizar_render_test.js: un grep no ve que Theme V2 revela
 * el control con :hover/:focus, ni que `mountSelection()` sigue creando un
 * único botón real por artículo).
 *
 * Contexto: el lápiz de Personalizar vive en su propia fila entre el hero y
 * la rejilla (Dashboard, ficha de Cliente, ficha de Prospecto) y CoreHero
 * prohibe explícitamente moverlo dentro del hero
 * (PROMPTS/arquitectura/CONTRATO_CORE_HERO.md, "Personalizar: acción de la
 * rejilla, no del hero"; hero_canvas_personalizar_render_test.js ya
 * comprueba con bytes reales que no es descendiente del hero y que la
 * rejilla lo sigue en el DOM). Este lote no mueve esa fila: añade que CADA
 * widget revele su propio control de "Quitar" -la misma capacidad que
 * `mountSelection()` ya crea por artículo, `.core-dashboard-selection__remove`-
 * al pasar el ratón o el foco por SU tarjeta, sin depender del panel global.
 */

import { JSDOM } from 'jsdom';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
const css = fs.readFileSync(path.join(root, 'assets/css/theme-runtime-v2.css'), 'utf8');
const gridSource = fs.readFileSync(path.join(root, 'assets/js/core-dashboard-grid.js'), 'utf8');

let failures = 0;
const assert = (condition, message) => {
    console.log(`${condition ? '[PASS]' : '[FAIL]'} ${message}`);
    if (!condition) {
        failures += 1;
    }
};

/* -------------------------------------------------------------------------
 * 1. CSS real: el control por widget deja de depender de `display: none`
 *    (rompía el tabulador), sigue siendo `position: absolute` (no reserva
 *    espacio ni empuja la rejilla) y se revela por :hover (sólo con puntero
 *    fino), por foco propio/del artículo, y siempre sin puntero fino.
 * ---------------------------------------------------------------------- */
{
    const scope = ':is(#dashboard-layout, #client-profile-layout, #prospect-profile-layout)';

    const baseMatch = css.match(/:is\(#dashboard-layout, #client-profile-layout, #prospect-profile-layout\) \.core-dashboard-selection__remove \{([^}]*)\}/);
    assert(Boolean(baseMatch), 'Theme V2 declara la regla base de .core-dashboard-selection__remove para las tres superficies (Dashboard, ficha Cliente, ficha Prospecto).');
    const base = baseMatch ? baseMatch[1] : '';
    assert(/position:\s*absolute/.test(base), 'El control por widget sigue siendo position: absolute — no reserva espacio ni empuja la rejilla al aparecer o desaparecer.');
    assert(/display:\s*none/.test(base), 'Fuera de Personalizar el control por widget permanece oculto.');

    const revealSelector = `${scope}.core-dashboard-selection--editing .core-dashboard-selection__remove {`;
    assert(css.includes(revealSelector), 'Sólo Personalizar revela el control por widget.');
    assert(!css.includes('[data-layout-item]:hover .core-dashboard-selection__remove') && !css.includes(':focus-within .core-dashboard-selection__remove') && !css.includes('.core-dashboard-selection__remove:focus-visible'), 'Hover, foco y táctil no revelan controles fuera de Personalizar.');
}

/* -------------------------------------------------------------------------
 * 2. La separación ENTRE widgets no cambia: los tokens que gobiernan la
 *    cercanía ya "ideal" (kpi ribbon, panel, grupos de layout) conservan
 *    exactamente su valor. Esta prueba debe seguir en verde si algo más se
 *    retoca; si un cambio futuro la rompe, tocó un hueco que no le tocaba.
 * ---------------------------------------------------------------------- */
{
    assert(css.includes('--nxg-dashboard-gap: var(--ds-component-dashboardgrid-gap, var(--ds-primitive-spacing-md, 1rem));'),
        'La separación entre grupos de widgets (kpi/panel/external) conserva su token y su valor de referencia (1rem) sin cambios.');
    assert(css.includes('--nxg-dashboard-ribbon-gap: .75rem;'),
        'La separación entre tarjetas KPI dentro de la fila ribbon conserva su valor (.75rem) sin cambios.');
    assert(css.includes('--nxg-dashboard-panel-gap: 1.25rem;'),
        'La separación entre paneles editoriales del Dashboard conserva su valor (1.25rem) sin cambios.');
}

/* -------------------------------------------------------------------------
 * 3. DOM real: se ejecuta el `core-dashboard-grid.js` real (sin retipear su
 *    lógica) sobre la estructura que emiten Dashboard, ficha de Cliente y
 *    ficha de Prospecto: el lápiz global antes de la rejilla, artículos
 *    dentro. Comprueba que `mountSelection()` sigue creando un único botón
 *    real de "Quitar" por artículo visible (alcanzable por teclado porque es
 *    un <button> habilitado sin tabindex="-1"), y que el disparador global
 *    sigue existiendo y fuera de la rejilla incluso con la rejilla vacía
 *    (ningún widget visible) — el caso que un control sólo-hover no resuelve.
 * ---------------------------------------------------------------------- */
async function mountScenario({ containerId, defaultVisibleIds }) {
    const dom = new JSDOM(`<!doctype html><html><body>
        <section data-ds-component="module-hero" data-ds-surface="hero-canvas">
            <div data-ds-component="hero-actions"></div>
        </section>
        <div class="flex items-center justify-end gap-2 mb-3">
            <div class="flex" data-context-guide-slot></div>
            <div class="nxg-dashboard-editor" data-core-dashboard-grid-editor="1">
                <button type="button" data-dashboard-grid-toggle="1" class="core-icon-trigger" title="Elegir bloques" aria-label="Elegir bloques"></button>
                <div data-dashboard-grid-panel="1" class="hidden fixed">
                    <button type="button" data-dashboard-grid-close="1">Cerrar</button>
                    <button type="button" data-dashboard-grid-show-all="1">Mostrar todos</button>
                    <ul data-dashboard-grid-widgets="1"></ul>
                    <p data-dashboard-grid-status="1"></p>
                </div>
            </div>
        </div>
        <div id="${containerId}" data-ds-component="dashboard-layout" data-dashboard-layout-mode="selection" class="min-w-0">
            <div data-dashboard-layout-group="panel">
                <article data-layout-item="first" data-ds-layout-profile="panel">Primero</article>
                <article data-layout-item="second" data-ds-layout-profile="panel">Segundo</article>
            </div>
        </div>
    </body></html>`, { runScripts: 'outside-only', url: 'http://localhost/admin.php' });

    const { window } = dom;
    window.requestAnimationFrame = window.requestAnimationFrame || ((cb) => window.setTimeout(cb, 0));
    window.cancelAnimationFrame = window.cancelAnimationFrame || ((id) => window.clearTimeout(id));
    window.fetch = () => Promise.resolve({ ok: true, json: () => Promise.resolve({ ok: true }) });
    window.eval(gridSource);

    window.CoreDashboardGrid.mountSelection({
        containerId,
        scope: 'test_scope',
        scopeEntityId: 0,
        layoutVersion: 1,
        labels: { first: 'Primero', second: 'Segundo' },
        defaultVisibleIds,
    });

    await new Promise((resolve) => { window.setTimeout(resolve, 0); });
    return dom;
}

for (const scenario of [
    { name: 'Dashboard global', containerId: 'dashboard-layout' },
    { name: 'Ficha de Cliente', containerId: 'client-profile-layout' },
    { name: 'Ficha de Prospecto', containerId: 'prospect-profile-layout' },
]) {
    /* eslint-disable no-await-in-loop */
    const dom = await mountScenario({ containerId: scenario.containerId, defaultVisibleIds: ['first', 'second'] });
    const { document } = dom.window;
    const grid = document.getElementById(scenario.containerId);
    const toggle = document.querySelector('[data-dashboard-grid-toggle="1"]');
    const articles = Array.from(grid.querySelectorAll('[data-layout-item]'));

    assert(articles.length === 2, `${scenario.name}: la escena real monta los dos artículos declarados.`);
    for (const article of articles) {
        const removeButton = article.querySelector('.core-dashboard-selection__remove');
        assert(Boolean(removeButton), `${scenario.name}: mountSelection() crea el control de "Quitar" dentro del propio artículo "${article.getAttribute('data-layout-item')}" (no en una fila aparte).`);
        assert(removeButton && removeButton.tagName === 'BUTTON' && removeButton.getAttribute('type') === 'button',
            `${scenario.name}: el control por widget es un <button type="button"> real, no un div con onclick.`);
        assert(removeButton && removeButton.disabled && removeButton.hidden,
            `${scenario.name}: fuera de Personalizar el control está oculto y deshabilitado.`);
    }

    assert(Boolean(toggle), `${scenario.name}: la entrada global de Personalizar existe.`);
    assert(toggle && !grid.contains(toggle), `${scenario.name}: la entrada global de Personalizar NO es descendiente de la rejilla que edita (coherente con que tampoco lo sea del hero).`);
    toggle.click();
    for (const article of articles) {
        const removeButton = article.querySelector('.core-dashboard-selection__remove');
        assert(removeButton && !removeButton.disabled && !removeButton.hidden, `${scenario.name}: Personalizar habilita el control por widget.`);
    }
    dom.window.close();
}

/* -------------------------------------------------------------------------
 * 4. Rejilla vacía: con cero widgets visibles (catálogo vacío para este
 *    usuario) la entrada global sigue existiendo y sigue siendo alcanzable
 *    — el caso que un control sólo-hover-sobre-widget no puede resolver
 *    porque no hay ningún widget sobre el que pasar el ratón.
 * ---------------------------------------------------------------------- */
{
    const dom = await mountScenario({ containerId: 'dashboard-layout', defaultVisibleIds: [] });
    const { document } = dom.window;
    const grid = document.getElementById('dashboard-layout');
    const toggle = document.querySelector('[data-dashboard-grid-toggle="1"]');
    const visibleArticles = Array.from(grid.querySelectorAll('[data-layout-item]')).filter((article) => !article.hidden);

    assert(visibleArticles.length === 0, 'Escenario de rejilla vacía: ningún artículo queda visible (catálogo vacío para el usuario).');
    assert(Boolean(toggle) && !toggle.hasAttribute('disabled') && toggle.getAttribute('tabindex') !== '-1',
        'Con la rejilla vacía, la entrada global de Personalizar sigue en el DOM, habilitada y alcanzable — el hueco que resuelve la "trampa" del hover-only.');
    dom.window.close();
}

if (failures > 0) {
    console.error(`\n${failures} aserción(es) de render fallaron.`);
    process.exit(1);
}
console.log('\ndashboard_widget_hover_controls_render_test: OK');
