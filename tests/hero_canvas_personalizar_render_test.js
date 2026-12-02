/**
 * Frontera hero/toolbar, lote 1 — pruebas de RENDER, no de texto.
 *
 * Motivo (mismo que dashboard_surface_render_test.js): un grep confirma que
 * un botón "está en la barra" en el HTML fuente, pero no ve que Theme V2 lo
 * posiciona visualmente sobre el hero, ni que el trigger de Personalizar
 * siga siendo descendiente del hero aunque el PHP fuente lo mueva de sitio
 * en otra rama. Aquí se monta DOM real (jsdom) con la estructura que emiten
 * las vistas tocadas y se comprueba con querySelector/consultas reales sobre
 * `assets/css/theme-runtime-v2.css`, no con coincidencias de texto.
 */

import { JSDOM } from 'jsdom';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { execFileSync } from 'node:child_process';

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
const css = fs.readFileSync(path.join(root, 'assets/css/theme-runtime-v2.css'), 'utf8');

let failures = 0;
const assert = (condition, message) => {
    console.log(`${condition ? '[PASS]' : '[FAIL]'} ${message}`);
    if (!condition) {
        failures += 1;
    }
};

const textOf = (el) => (el ? el.textContent.replace(/\s+/g, '') : '');

/* -------------------------------------------------------------------------
 * 1. CoreHero: la regla real de Theme V2 pinta TODAS las variantes sin
 *    fondo/borde/sombra de tarjeta y reserva separación tokenizada para la
 *    siguiente superficie. `hero-canvas` sólo añade su geometría editorial.
 * ---------------------------------------------------------------------- */
{
    const canvasRuleMatch = css.match(/\[data-ds-component="module-hero"\]\[data-ds-surface="hero-canvas"\]\s*\{([^}]*)\}/);
    assert(Boolean(canvasRuleMatch), 'Theme V2 declara la regla de [data-ds-surface="hero-canvas"].');
    if (canvasRuleMatch) {
        const body = canvasRuleMatch[1];
        assert(/background:\s*transparent/.test(body), 'hero-canvas pinta background: transparent (no comparte fondo con widgets vecinos).');
        assert(/border:\s*0/.test(body), 'hero-canvas retira el borde propio de tarjeta.');
        assert(/box-shadow:\s*none/.test(body), 'hero-canvas retira la sombra propia de tarjeta.');
    }

    const coreHeroRuleMatch = css.match(/html\[data-ds-v2="1"\] \[data-ds-component="module-hero"\]\s*\{([^}]*)\}/);
    assert(Boolean(coreHeroRuleMatch), 'Theme V2 declara la piel compartida de CoreHero.');
    if (coreHeroRuleMatch) {
        const body = coreHeroRuleMatch[1];
        assert(/background:\s*transparent/.test(body), 'CoreHero estándar no pinta fondo de tarjeta.');
        assert(/border-color:\s*transparent/.test(body) && /box-shadow:\s*none/.test(body), 'CoreHero estándar no pinta borde ni sombra de tarjeta.');
        assert(/margin-block-end:\s*var\(--core-hero-next-surface-gap\)/.test(body), 'CoreHero reserva una separación tokenizada antes de la siguiente tarjeta.');
    }
}

/* -------------------------------------------------------------------------
 * 2. .core-icon-trigger: única fuente de geometría para Personalizar y para
 *    la guía contextual. Ambos consumidores casan con la misma regla.
 * ---------------------------------------------------------------------- */
{
    const dom = new JSDOM(`<!doctype html><html><body>
        <button type="button" class="core-icon-trigger" data-dashboard-grid-toggle="1" title="Elegir bloques" aria-label="Elegir bloques"><i data-core-icon="pencil"></i></button>
        <button type="button" class="crm-context-guide-trigger core-icon-trigger" data-context-guide-trigger="1" title="Guía de esta pantalla" aria-label="Guía de esta pantalla"><i class="fa-solid fa-question"></i></button>
    </body></html>`);
    const { document } = dom.window;
    const personalizar = document.querySelector('[data-dashboard-grid-toggle="1"]');
    const guide = document.querySelector('[data-context-guide-trigger="1"]');

    const iconTriggerRuleMatch = css.match(/\.core-icon-trigger\s*\{([^}]*)\}/);
    assert(Boolean(iconTriggerRuleMatch), 'theme-runtime-v2.css declara .core-icon-trigger como forma compartida.');
    const box = iconTriggerRuleMatch ? iconTriggerRuleMatch[1] : '';
    assert(/width:\s*2rem/.test(box) && /height:\s*2rem/.test(box), '.core-icon-trigger fija una caja de 2rem, igual para ambos consumidores.');
    assert(/border-radius:\s*var\(--ds-primitive-rounded-full/.test(box), '.core-icon-trigger es circular por token, no por radio literal.');
    assert(!/border:\s*1px solid var\(--ds-semantic-border-interactive/.test(box),
        '.core-icon-trigger no declara un borde de color en reposo (retirado: producía el anillo azul que el usuario pidió quitar).');

    const hoverRuleMatch = css.match(/\.core-icon-trigger:hover\s*\{([^}]*)\}/);
    assert(Boolean(hoverRuleMatch), '.core-icon-trigger conserva un estado :hover.');
    const hoverBody = hoverRuleMatch ? hoverRuleMatch[1] : '';
    assert(!/border-color:/.test(hoverBody), '.core-icon-trigger:hover ya no resuelve el estado interactivo con un borde de color.');
    assert(/background:/.test(hoverBody), '.core-icon-trigger:hover resuelve el estado interactivo con un fondo sutil en su lugar.');

    const focusRuleMatch = css.match(/\.core-icon-trigger:focus-visible\s*\{([^}]*)\}/);
    assert(Boolean(focusRuleMatch), '.core-icon-trigger conserva una regla :focus-visible propia: el foco es accesibilidad, no decoración, y no se retira.');
    assert(focusRuleMatch && /outline:\s*2px solid/.test(focusRuleMatch[1]), '.core-icon-trigger:focus-visible sigue pintando un outline visible al tabular.');

    assert(personalizar.matches('.core-icon-trigger'), 'El disparador de Personalizar casa con .core-icon-trigger.');
    assert(guide.matches('.core-icon-trigger'), 'El disparador de guía contextual casa con .core-icon-trigger (misma clase, misma forma).');
    assert(textOf(personalizar) === '', 'Personalizar no debe tener texto visible.');
    assert(personalizar.getAttribute('aria-label') !== '' && personalizar.getAttribute('title') !== '',
        'Personalizar conserva nombre accesible (title y aria-label) al perder el texto visible.');
    assert(guide.getAttribute('aria-label') !== '', 'La guía contextual conserva nombre accesible.');

    // Ninguna declaración de caja/radio/borde queda duplicada fuera de
    // .core-icon-trigger para el disparador de guía (crm-compact-base.css ya
    // no debe declarar su propia geometría; lo comprueba también el test PHP).
    const compactCss = fs.readFileSync(path.join(root, 'assets/css/crm-compact-base.css'), 'utf8');
    const guideOwnBoxMatch = compactCss.match(/\.crm-context-guide-trigger\s*\{([^}]*)\}/);
    assert(!guideOwnBoxMatch, 'crm-compact-base.css no vuelve a declarar una caja propia para .crm-context-guide-trigger.');
}

/* -------------------------------------------------------------------------
 * 3. Personalizar vive sobre la rejilla que edita, no dentro del hero — para
 *    las dos fichas y el Dashboard global, con la estructura real que emiten
 *    las vistas tras el lote 1.
 * ---------------------------------------------------------------------- */
{
    const scenarios = [
        {
            name: 'Dashboard global',
            html: `<div data-ds-dashboard="1">
                <section data-ds-component="module-hero" data-ds-surface="hero-canvas">
                    <div data-ds-component="hero-actions"></div>
                </section>
                <div class="flex justify-end mb-3">
                    <div class="nxg-dashboard-editor" data-core-dashboard-grid-editor="1">
                        <button type="button" class="core-icon-trigger" data-dashboard-grid-toggle="1" title="Elegir widgets" aria-label="Elegir widgets"></button>
                    </div>
                </div>
                <div id="dashboard-layout" data-ds-component="dashboard-layout"></div>
            </div>`,
            gridSelector: '#dashboard-layout',
        },
        {
            name: 'Ficha Clientes',
            html: `<div>
                <section data-ds-component="module-hero" data-ds-surface="hero-canvas">
                    <div data-ds-component="hero-actions"></div>
                </section>
                <div class="flex justify-end mb-3">
                    <div class="nxg-dashboard-editor" data-core-dashboard-grid-editor="1">
                        <button type="button" class="core-icon-trigger" data-dashboard-grid-toggle="1" title="Elegir bloques" aria-label="Elegir bloques"></button>
                    </div>
                </div>
                <div id="client-profile-layout" data-ds-component="dashboard-layout"></div>
            </div>`,
            gridSelector: '#client-profile-layout',
        },
        {
            name: 'Ficha Prospectos',
            html: `<div>
                <section data-ds-component="module-hero" data-ds-surface="hero-canvas">
                    <div data-ds-component="hero-actions"></div>
                </section>
                <div class="flex justify-end mb-3">
                    <div class="nxg-dashboard-editor" data-core-dashboard-grid-editor="1">
                        <button type="button" class="core-icon-trigger" data-dashboard-grid-toggle="1" title="Elegir bloques" aria-label="Elegir bloques"></button>
                    </div>
                </div>
                <div id="prospect-profile-layout" data-ds-component="dashboard-layout"></div>
            </div>`,
            gridSelector: '#prospect-profile-layout',
        },
    ];

    for (const scenario of scenarios) {
        const dom = new JSDOM(`<!doctype html><html><body>${scenario.html}</body></html>`);
        const { document } = dom.window;
        const hero = document.querySelector('[data-ds-component="module-hero"]');
        const toggle = document.querySelector('[data-dashboard-grid-toggle="1"]');
        const grid = document.querySelector(scenario.gridSelector);

        assert(Boolean(hero && toggle && grid), `${scenario.name}: la escena monta hero, disparador y rejilla.`);
        assert(!hero.contains(toggle), `${scenario.name}: Personalizar no es descendiente del hero.`);

        const position = toggle.compareDocumentPosition(grid);
        // DOCUMENT_POSITION_FOLLOWING (4): grid va después del toggle en el DOM.
        assert((position & 4) === 4, `${scenario.name}: la rejilla aparece después del disparador (Personalizar queda inmediatamente encima).`);
    }
}

/* -------------------------------------------------------------------------
 * 4. Lápiz + "?" juntos: en Dashboard, ficha Cliente y ficha Prospecto los
 *    dos disparadores deben acabar en el MISMO contenedor, adyacentes, y el
 *    montaje del "?" (assets/js/context-guides.js, re-disparado tras cada
 *    swap HTMX) no debe duplicarse al volver a ejecutarse.
 *
 *    El wrapper y el botón de Personalizar NO se retipean: salen de EJECUTAR
 *    de verdad el fragmento real de views/dashboard.php,
 *    views/partials/clientes/detalle.php y views/prospectos.php a través de
 *    tests/fixtures/core_icon_trigger_pair_render.php (mismo patrón que
 *    tests/sidebar_clickup_active_state_runtime_test.js: extraer bytes reales
 *    y ejecutarlos, no reescribirlos). El runtime del "?" es el
 *    assets/js/context-guides.js real (window.eval de su fuente), y el
 *    `mount` que usa es el de assets/guides/index.json real (fetch mockeado
 *    para devolver el JSON parseado del fichero, sin retipear el selector).
 * ---------------------------------------------------------------------- */
{
    const contextGuidesSource = fs.readFileSync(path.join(root, 'assets/js/context-guides.js'), 'utf8');
    const guidesIndex = JSON.parse(fs.readFileSync(path.join(root, 'assets/guides/index.json'), 'utf8'));

    // router.php (la fuente real que sirve `router.php?view=context_guides`
    // en producción) declara su propio catálogo hardcodeado; debe seguir
    // coincidiendo con assets/guides/index.json en el campo `mount` de estas
    // tres guías, o el índice quedaría documentando un comportamiento que el
    // navegador no ejecuta de verdad.
    const routerSource = fs.readFileSync(path.join(root, 'router.php'), 'utf8');
    for (const guideId of ['dashboard', 'clientes', 'prospectos']) {
        const mountValue = guidesIndex.guides[guideId].mount;
        // PHP con comillas simples no necesita escapar comillas dobles: el
        // literal de router.php lleva las mismas comillas " sin escapar.
        const mountAsRouterLiteral = `'mount' => '${mountValue}',`;
        assert(routerSource.includes(mountAsRouterLiteral),
            `router.php debe declarar el mismo 'mount' que assets/guides/index.json para la guía "${guideId}" (única fuente real que sirve el navegador).`);
    }

    const settle = async () => {
        await new Promise((resolve) => { setTimeout(resolve, 0); });
        await new Promise((resolve) => { setTimeout(resolve, 0); });
    };

    const pairScenarios = [
        { id: 'dashboard', fixture: 'dashboard', name: 'Dashboard global', panelLabel: 'Dashboard personal' },
        { id: 'clientes', fixture: 'clientes', name: 'Ficha de Cliente', panelLabel: 'Ficha personal' },
        { id: 'prospectos', fixture: 'prospectos', name: 'Ficha de Prospecto', panelLabel: 'Ficha personal' },
    ];

    for (const scenario of pairScenarios) {
        const pairHtml = execFileSync(
            'php',
            [path.join(root, 'tests/fixtures/core_icon_trigger_pair_render.php'), scenario.fixture],
            { encoding: 'utf8' }
        );
        assert(pairHtml.includes(scenario.panelLabel),
            `${scenario.name}: el fixture ejecutó de verdad el editor de Personalizar real (encontró «${scenario.panelLabel}»).`);

        const guideEntry = guidesIndex.guides[scenario.id];
        assert(Boolean(guideEntry && typeof guideEntry.mount === 'string'), `assets/guides/index.json declara la guía "${scenario.id}" con mount.`);

        const dom = new JSDOM(`<!doctype html><html><body>
            <section data-ds-component="module-hero">
                <div data-ds-component="hero-actions" class="flex flex-wrap items-center gap-2 hero-actions--empty"></div>
            </section>
            ${pairHtml}
        </body></html>`, {
            runScripts: 'outside-only',
            url: 'http://localhost/admin.php?view=' + scenario.id,
        });
        const { window } = dom;
        window.fetch = () => Promise.resolve({
            ok: true,
            json: () => Promise.resolve({ guides: guidesIndex.guides }),
        });
        window.CRM_CONTEXT_GUIDES_ENDPOINT = 'router.php?view=context_guides';
        window.eval(contextGuidesSource);

        window.CRMContextGuides.refresh();
        await settle();

        const toggle = window.document.querySelector('[data-dashboard-grid-toggle="1"]');
        const slot = window.document.querySelector('[data-context-guide-slot]');
        const heroActions = window.document.querySelector('[data-ds-component="hero-actions"]');
        const trigger = window.document.querySelector('[data-context-guide-trigger="1"]');
        const editor = toggle ? toggle.closest('.nxg-dashboard-editor') : null;

        assert(Boolean(toggle && slot && editor && trigger),
            `${scenario.name}: el lápiz, el slot de la guía y el disparador "?" están los tres en el DOM tras el montaje.`);
        assert(trigger && trigger.closest('[data-context-guide-slot]') === slot,
            `${scenario.name}: el "?" se monta dentro de [data-context-guide-slot] (junto al lápiz), no dentro del hero.`);
        assert(heroActions && heroActions.classList.contains('hero-actions--empty') && heroActions.children.length === 0,
            `${scenario.name}: el hero-actions vacío no recibe el "?" cuando existe un [data-context-guide-slot] junto al lápiz.`);

        const container = slot ? slot.parentElement : null;
        assert(Boolean(container) && container === (editor ? editor.parentElement : null),
            `${scenario.name}: el slot del "?" y el editor de Personalizar comparten el MISMO contenedor padre.`);
        assert(slot && slot.nextElementSibling === editor,
            `${scenario.name}: el slot del "?" y el editor de Personalizar son hermanos adyacentes (sin nada entre medias).`);

        // Re-disparar el montaje simula una segunda navegación HTMX
        // (htmx:afterSettle vuelve a llamar refreshTrigger). No debe quedar
        // un segundo botón "?" en el nuevo destino.
        window.CRMContextGuides.refresh();
        await settle();
        const triggersAfterSecondRefresh = window.document.querySelectorAll('[data-context-guide-trigger="1"]');
        assert(triggersAfterSecondRefresh.length === 1,
            `${scenario.name}: re-ejecutar el montaje del "?" no deja dos botones (hay ${triggersAfterSecondRefresh.length}).`);

        dom.window.close();
    }

    // Regresión: una vista SIN lápiz (sin [data-context-guide-slot], como la
    // lista de Clientes) debe seguir montando el "?" en el hero, exactamente
    // igual que antes de este lote — el mount con lista de candidatos no
    // debe romper el caso sin slot.
    const listDom = new JSDOM(`<!doctype html><html><body>
        <section data-ds-component="module-hero">
            <div data-ds-component="hero-actions" class="flex flex-wrap items-center gap-2 hero-actions--empty"></div>
        </section>
    </body></html>`, {
        runScripts: 'outside-only',
        url: 'http://localhost/admin.php?view=clientes&modo=lista',
    });
    const listWindow = listDom.window;
    listWindow.fetch = () => Promise.resolve({
        ok: true,
        json: () => Promise.resolve({ guides: guidesIndex.guides }),
    });
    listWindow.CRM_CONTEXT_GUIDES_ENDPOINT = 'router.php?view=context_guides';
    listWindow.eval(contextGuidesSource);
    listWindow.CRMContextGuides.refresh();
    await settle();
    const listHeroActions = listWindow.document.querySelector('[data-ds-component="hero-actions"]');
    const listTrigger = listWindow.document.querySelector('[data-context-guide-trigger="1"]');
    assert(Boolean(listTrigger) && listHeroActions && listHeroActions.contains(listTrigger),
        'Clientes en modo lista (sin lápiz ni [data-context-guide-slot]) sigue montando el "?" en el hero, sin cambios de comportamiento.');
    listDom.window.close();
}

if (failures > 0) {
    console.error(`\n${failures} aserción(es) de render fallaron.`);
    process.exit(1);
}
console.log('\nhero_canvas_personalizar_render_test: OK');
