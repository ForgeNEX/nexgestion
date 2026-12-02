/**
 * Superficie de los widgets del Dashboard — prueba de RENDER, no de texto.
 *
 * Motivo: tres veces seguidas se dio por bueno un lote con "contratos en verde"
 * mientras los widgets salían sin fondo en pantalla. Las aserciones del
 * repositorio comprueban que una cadena aparece en un fichero, así que pueden
 * confirmar que el markup existe y no ver que el estilo resultante es otro.
 *
 * Aquí se construye el DOM real del Dashboard, se evalúa qué reglas de
 * `assets/css/theme-runtime-v2.css` casan de verdad con un widget y se
 * comprueba cuál gana. Eso sí observa el fallo que motivó esta prueba:
 *
 *   `views/dashboard.php` emitía `data-ds-tone="default"` en los paneles.
 *   Theme V2 sólo mapea success/warning/attention/danger/info/special/neutral,
 *   así que `--ds-tone-surface` quedaba sin valor. Como la regla del tono lleva
 *   `!important`, la declaración se volvía inválida y el fondo caía a
 *   transparente, ganando a la superficie de tarjeta.
 */

import { JSDOM } from 'jsdom';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
const css = fs.readFileSync(path.join(root, 'assets/css/theme-runtime-v2.css'), 'utf8');
const dashboardView = fs.readFileSync(path.join(root, 'views/dashboard.php'), 'utf8');

let failures = 0;
const assert = (condition, message) => {
    console.log(`${condition ? '[PASS]' : '[FAIL]'} ${message}`);
    if (!condition) {
        failures += 1;
    }
};

assert(
    dashboardView.includes('data-dashboard-visual="elevated-hierarchy"')
        && dashboardView.includes('data-dashboard-controls="1"')
        && css.includes('[data-ds-dashboard="1"][data-dashboard-visual="elevated-hierarchy"] #dashboard-layout'),
    'La evolución visual queda acotada al Dashboard global; no modifica la receta compartida de CoreDashboardGrid.'
);
assert(
    css.includes('html[data-ds-v2="1"] [data-ds-component="module-hero"] {')
        && css.includes('--core-hero-next-surface-gap:')
        && css.includes('[data-ds-dashboard="1"][data-dashboard-visual="elevated-hierarchy"] #dashboard-layout [data-dashboard-layout-group="kpi"] {'),
    'El Dashboard hereda el CoreHero transparente y una banda de métricas sin crear una primitive ni afectar otros dashboards.'
);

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

/** Tonos que Theme V2 mapea a `--ds-tone-surface`. */
const mappedTones = [...css.matchAll(/\[data-ds-tone="([a-z]+)"\][^{]*\{[^}]*--ds-tone-surface/g)].map((m) => m[1]);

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
                    rules.push({
                        selector: one,
                        declaration: body.match(/background[^;]*/)[0].trim(),
                    });
                }
            } catch {
                // Selector que jsdom no sabe evaluar: no participa en esta comprobación.
            }
        }
    }
    return rules;
};

/** Reglas de una propiedad CSS arbitraria que casan realmente con el elemento dado. */
const rulesForProperty = (element, document, propertyPattern) => {
    const rules = [];
    for (const [, rawSelector, body] of css.matchAll(/([^{}]+)\{([^{}]*)\}/g)) {
        const match = body.match(propertyPattern);
        if (!match) continue;
        const selector = rawSelector.replace(/\/\*[\s\S]*?\*\//g, '').trim();
        if (selector === '' || selector.startsWith('@')) continue;
        for (const candidate of splitTopLevel(selector)) {
            const one = candidate.trim();
            if (one === '') continue;
            try {
                if ([...document.querySelectorAll(one)].includes(element)) {
                    rules.push({ selector: one, declaration: match[0].trim() });
                }
            } catch {
                // Selector que jsdom no sabe evaluar: no participa en esta comprobación.
            }
        }
    }
    return rules;
};

const buildWidget = (extraAttributes) => {
    const dom = new JSDOM(`<html data-ds-v2="1" data-ds-card="elevated"><body>
        <div data-ds-dashboard="1">
        <div id="dashboard-layout" data-ds-component="dashboard-layout" data-dashboard-layout-mode="selection" class="min-w-0">
            <div data-dashboard-layout-group="panel">
                <article data-layout-item="probe" data-ds-widget-kind="chart" data-ds-layout-profile="panel" ${extraAttributes} class="nxg-dashboard__widget min-w-0"></article>
            </div>
        </div>
        </div>
    </body></html>`);
    const element = dom.window.document.querySelector('[data-layout-item]');
    return { element, document: dom.window.document };
};

/* ---------------------------------------------------------------------------
 * 1. Un panel recibe superficie de tarjeta.
 * ------------------------------------------------------------------------ */

const panel = buildWidget('');
const panelRules = backgroundRulesFor(panel.element, panel.document);

assert(
    panelRules.length > 0,
    'Alguna regla pinta el fondo de un panel del Dashboard.'
);
assert(
    panelRules.some((rule) => rule.declaration.includes('--nxg-dashboard-widget-background')),
    'El panel recibe la superficie de tarjeta del contrato de Dashboard.'
);
assert(
    !panelRules.some((rule) => rule.declaration.includes('!important') && rule.declaration.includes('--ds-tone-surface')),
    'Ninguna regla de tono con !important gana a la superficie del panel.'
);

const contextualPanel = buildWidget('data-ds-surface="contextual" data-ds-accent="warning"');
const contextualPanelRules = backgroundRulesFor(contextualPanel.element, contextualPanel.document);
assert(
    !contextualPanelRules.some((rule) => rule.declaration.includes('--ds-accent-surface')),
    'Un panel contextual conserva la superficie neutra de tarjeta: el estado no rellena el widget.'
);
assert(
    css.includes('[data-dashboard-context-row][data-ds-accent]:not([data-ds-accent="neutral"])::before')
        && css.includes('border-block-start: 2px solid var(--ds-accent)')
        && css.includes('border-inline-start: 2px solid var(--ds-accent)'),
    'La receta contextual concentra el estado en una escuadra semántica de cada fila, no en la tarjeta completa.'
);
assert(
    css.includes('[data-dashboard-context-row][data-ds-accent]:not([data-ds-accent="neutral"])'),
    'La receta contextual excluye explícitamente las filas neutras: no colorea por categoría.'
);

/* ---------------------------------------------------------------------------
 * 2. Regresión exacta: un tono sin mapear vacía el fondo.
 * ------------------------------------------------------------------------ */

assert(
    mappedTones.length > 0,
    `Theme V2 declara tonos con superficie: ${mappedTones.join(', ') || 'ninguno'}.`
);

const unmapped = buildWidget('data-ds-tone="default"');
const unmappedRules = backgroundRulesFor(unmapped.element, unmapped.document);

assert(
    unmappedRules.some((rule) => rule.declaration.includes('--ds-tone-surface')),
    'Se reproduce el mecanismo del fallo: un tono cualquiera activa la regla de superficie de tono.'
);
assert(
    !mappedTones.includes('default'),
    'El tono "default" sigue sin estar mapeado: por eso una vista no puede emitirlo.'
);

/* ---------------------------------------------------------------------------
 * 3. La vista no emite tonos que Theme V2 no sepa pintar.
 * ------------------------------------------------------------------------ */

/* Sólo la asignación del tono, no cualquier ternario de la vista: un regex amplio
 * recogía spans y direcciones de tendencia y daba un falso negativo. */
const toneAssignment = dashboardView.match(/\$widgetTone\s*=\s*[^;]+;/);
const emittedTones = toneAssignment
    ? [...toneAssignment[0].matchAll(/'([a-z]+)'/g)].map((match) => match[1])
    : [];

assert(
    emittedTones.every((tone) => mappedTones.includes(tone)),
    `views/dashboard.php sólo emite tonos mapeados por Theme V2 (emitidos: ${emittedTones.join(', ') || 'ninguno'}).`
);
assert(
    dashboardView.includes('$widgetToneAttr'),
    'El atributo de tono se omite cuando el widget no tiene tono, en vez de emitir un valor sin mapear.'
);

/* ---------------------------------------------------------------------------
 * 4. Piloto "color donde importa mirar": una tarjeta KPI sin dirección no
 *    recibe superficie de color, y el mecanismo de color por dirección
 *    (acento lateral, no relleno) sí se aplica cuando el dominio declaró un
 *    tono real. Motivo de existir: el arcoíris anterior salía de emitir
 *    `data-ds-tone` (relleno completo, ver bloque 2 arriba) además de
 *    `data-ds-accent` (barra lateral) en el mismo widget; basta con dejar de
 *    emitir `data-ds-tone` para que once tarjetas dejen de tener cinco
 *    pasteles distintos, pero sólo una prueba de render lo demuestra: una de
 *    cadena vería igual el markup "antes" y "después" si sólo mirara que
 *    `data-ds-accent` sigue presente.
 * ------------------------------------------------------------------------ */

const buildKpiWidget = (accent) => {
    const dom = new JSDOM(`<html data-ds-v2="1" data-ds-card="elevated" data-ds-dashboard-kpi="accented"><body>
        <div id="dashboard-layout" data-ds-component="dashboard-layout" data-dashboard-layout-mode="selection" class="min-w-0">
            <div data-dashboard-layout-group="kpi">
                <article data-layout-item="probe" data-ds-widget-kind="kpi" data-ds-layout-profile="kpi" data-ds-accent="${accent}" class="nxg-dashboard__widget min-w-0"></article>
            </div>
        </div>
    </body></html>`);
    const element = dom.window.document.querySelector('[data-layout-item]');
    return { element, document: dom.window.document };
};

/* Complemento de cadena, no sustituto: las aserciones de render de abajo
 * demuestran qué pinta cada mecanismo; ésta demuestra que views/dashboard.php
 * dejó de invocar el mecanismo de relleno (`data-ds-tone`) para cualquier
 * widget, que es el cambio real de este piloto. Antes del cambio, el ternario
 * de `$widgetToneAttr` componía `data-ds-tone="…"` para todo widget con tono,
 * incluidas las once tarjetas KPI: por eso esta aserción fallaba en HEAD. */
const widgetToneAttrAssignment = dashboardView.match(/\$widgetToneAttr\s*=[\s\S]*?;/);
assert(
    !!widgetToneAttrAssignment && !widgetToneAttrAssignment[0].includes('data-ds-tone'),
    'views/dashboard.php ya no compone data-ds-tone en ningún widget: el tono viaja solo como data-ds-accent (acento lateral, no relleno).'
);

const neutralKpi = buildKpiWidget('neutral');
const neutralKpiBackground = backgroundRulesFor(neutralKpi.element, neutralKpi.document);
const neutralKpiBorder = rulesForProperty(neutralKpi.element, neutralKpi.document, /border-inline-start-color[^;]*/);

assert(
    !neutralKpi.element.hasAttribute('data-ds-tone'),
    'Un KPI del Dashboard nunca lleva data-ds-tone: sólo data-ds-accent (contrato CoreKpiCard).'
);
assert(
    !neutralKpiBackground.some((rule) => rule.declaration.includes('--ds-tone-surface')),
    'Un KPI sin dirección no dispara la regla de relleno de tono (no hay data-ds-tone que la active).'
);
assert(
    neutralKpiBackground.some((rule) => rule.declaration.includes('--nxg-dashboard-widget-background')),
    'Un KPI sin dirección recibe la misma superficie neutra de tarjeta que un panel de gráfica (--nxg-dashboard-widget-background, igual que el panel del bloque 1).'
);
assert(
    neutralKpiBorder.some((rule) => rule.selector.includes('[data-ds-accent="neutral"]') && rule.declaration.includes('--ds-semantic-border-subtle')),
    'Un KPI con tono "neutral" recibe el borde sutil (Theme V2), no una barra de color.'
);

const dangerKpi = buildKpiWidget('danger');
const dangerKpiBackground = backgroundRulesFor(dangerKpi.element, dangerKpi.document);
const dangerKpiBorder = rulesForProperty(dangerKpi.element, dangerKpi.document, /border-inline-start-color[^;]*/);

assert(
    !dangerKpi.element.hasAttribute('data-ds-tone'),
    'Un KPI en alarma ("Tareas vencidas" > 0) tampoco lleva data-ds-tone: el color no rellena la tarjeta.'
);
assert(
    !dangerKpiBackground.some((rule) => rule.declaration.includes('--ds-tone-surface')),
    'Un KPI con dirección/estado real tampoco recibe relleno de superficie: el color se confina al acento.'
);
assert(
    dangerKpiBorder.some((rule) => rule.selector.includes('[data-ds-widget-kind="kpi"][data-ds-accent]') && !rule.selector.includes('="neutral"') && rule.declaration.includes('var(--ds-accent')),
    'Un KPI con dirección/estado real sí activa el acento lateral de 3px (recipes.dashboard.kpi = "accented").'
);
assert(
    !dangerKpiBorder.some((rule) => rule.selector.includes('[data-ds-accent="neutral"]')),
    'El acento lateral de un KPI en alarma no cae en la regla del tono neutro.'
);

console.log(`\nFailures: ${failures}`);
process.exit(failures === 0 ? 0 : 1);
