const fs = require('fs');
const { JSDOM } = require('jsdom');

function assert(condition, message) {
    if (!condition) throw new Error(message);
}

function markup() {
    return '<div id="main-content"><div data-core-dashboard-grid-editor="1"><button data-dashboard-grid-toggle="1">Personalizar</button><div data-dashboard-grid-panel="1" class="hidden"><button data-dashboard-grid-close="1">Cerrar</button><select data-dashboard-grid-breakpoint="1"><option value="desktop">Desktop</option></select><button data-dashboard-grid-save="1">Guardar</button><button data-dashboard-grid-compact="1">Compactar</button><button data-dashboard-grid-reset="1">Restablecer</button><div data-dashboard-grid-reset-confirm="1" class="hidden"><button data-dashboard-grid-reset-cancel="1">Cancelar</button><button data-dashboard-grid-reset-confirm-action="1">Confirmar</button></div><ul data-dashboard-grid-widgets="1"></ul><p data-dashboard-grid-status="1"></p></div></div><div id="grid" style="opacity:0;pointer-events:none;"><article data-layout-item="kpi"><strong>KPI</strong></article></div></div>';
}

function createGridStack(window) {
    let sequence = 0;
    return {
        init(options, container) {
            const styleId = `gs-test-${++sequence}`;
            const style = window.document.createElement('style');
            style.setAttribute('gs-style-id', styleId);
            window.document.head.appendChild(style);
            container.classList.add('grid-stack', 'gs-12');
            container.classList.add(styleId);
            const nodes = [];
            return {
                opts: options,
                on() { return this; },
                column() { return this; },
                addWidget(item, node) {
                    container.appendChild(item);
                    item.gridstackNode = Object.assign({}, node, { el: item });
                    nodes.push(item.gridstackNode);
                    return item;
                },
                removeWidget(item) {
                    const index = nodes.findIndex((node) => node.el === item);
                    if (index >= 0) nodes.splice(index, 1);
                    item.remove();
                    return this;
                },
                save() { return nodes.map((node) => Object.assign({}, node)); },
                setAnimation() { return this; },
                enableMove() { return this; },
                enableResize() { return this; },
                destroy() {
                    style.remove();
                    container.classList.remove('grid-stack', 'gs-12', styleId);
                    return this;
                },
            };
        },
    };
}

async function main() {
    const dom = new JSDOM(`<!doctype html><html><body>${markup()}</body></html>`, {
        runScripts: 'outside-only', url: 'https://crm.test/admin.php',
    });
    const { window } = dom;
    window.requestAnimationFrame = (callback) => window.setTimeout(callback, 0);
    window.cancelAnimationFrame = window.clearTimeout.bind(window);
    window.matchMedia = () => ({ matches: false });
    window.ResizeObserver = class { observe() {} disconnect() {} };
    window.fetch = () => Promise.resolve({ ok: true, json: () => Promise.resolve({ ok: true, layout: [], meta: {} }) });
    window.GridStack = createGridStack(window);
    window.eval(fs.readFileSync('assets/js/core-dashboard-grid.js', 'utf8'));

    const options = {
        containerId: 'grid', scope: 'spa_lifecycle', layoutVersion: 1,
        widgets: { kpi: { w: 3, h: 4, minW: 3, minH: 4, maxW: 12, maxH: 4 } },
        labels: { kpi: 'KPI' }, defaultVisibleIds: ['kpi'], initialBreakpoint: 'desktop', cellHeight: 24,
    };
    const first = window.CoreDashboardGrid.mount(options);
    assert(first && first.ready, 'El montaje debe exponer una promesa de disponibilidad.');
    assert(await first.ready, 'El primer montaje debe completarse.');
    const firstGrid = window.document.getElementById('grid');
    assert(firstGrid.classList.contains('grid-stack') && firstGrid.dataset.layoutReady === '1', 'El primer dashboard debe revelarse solo después del montaje.');
    assert(window.document.querySelector('style[gs-style-id]'), 'GridStack debe crear su hoja dinámica inicial.');

    const beforeSwap = new window.Event('htmx:beforeSwap');
    Object.defineProperty(beforeSwap, 'target', { value: window.document.getElementById('main-content') });
    window.document.dispatchEvent(beforeSwap);
    assert(firstGrid.dataset.coreDashboardGridMounted !== '1', 'La salida SPA debe desmontar la instancia anterior.');
    assert(!window.document.querySelector('style[gs-style-id]'), 'La salida SPA debe retirar la hoja dinámica anterior.');
    assert(window.document.querySelector('#main-content [data-dashboard-grid-panel="1"]'), 'La salida SPA debe devolver el panel portalizado al fragmento antes de guardar historial.');

    const historySnapshot = window.document.getElementById('main-content').outerHTML;
    window.document.getElementById('main-content').outerHTML = historySnapshot;
    const second = window.CoreDashboardGrid.mount(options);
    assert(second && second.ready, 'La vuelta SPA debe crear una instancia nueva.');
    assert(await second.ready, 'La vuelta SPA debe completar el montaje nuevo.');
    const secondGrid = window.document.getElementById('grid');
    assert(secondGrid.classList.contains('grid-stack') && secondGrid.dataset.layoutReady === '1', 'La vuelta SPA debe restaurar la cuadrícula antes de revelarla.');
    assert(secondGrid.querySelector('.grid-stack-item') && secondGrid.querySelector('.grid-stack-item').gridstackNode, 'La vuelta SPA debe rehidratar todos los widgets en GridStack.');
    assert(window.document.querySelector('style[gs-style-id]'), 'La vuelta SPA debe recrear la hoja dinámica de GridStack.');
    window.document.querySelector('[data-dashboard-grid-toggle="1"]').click();
    assert(!window.document.querySelector('[data-dashboard-grid-panel="1"]').classList.contains('hidden'), 'El botón del editor restaurado desde historial debe abrir su panel sin excepción.');
    console.log('OK GridStack SPA lifecycle: destroy and remount remain visually mountable');
}

main().catch((error) => {
    console.error(error.stack || error.message || error);
    process.exit(1);
});
