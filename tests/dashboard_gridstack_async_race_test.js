const fs = require('fs');
const { JSDOM } = require('jsdom');

function assert(condition, message) {
    if (!condition) throw new Error(message);
}

function markup() {
    return '<div id="main-content"><div id="grid" style="opacity:0;pointer-events:none;"><article data-layout-item="kpi"><strong>KPI</strong></article></div></div>';
}

function createGridStack(window) {
    return {
        init(options, container) {
            const nodes = [];
            return {
                opts: options,
                on() { return this; },
                column(value) { this.currentColumn = value; return this; },
                batchUpdate() { return this; },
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
                destroy() { nodes.length = 0; return this; },
            };
        },
    };
}

function createEnvironment() {
    const dom = new JSDOM(`<!doctype html><html><body>${markup()}</body></html>`, {
        runScripts: 'outside-only', url: 'https://crm.test/admin.php',
    });
    const { window } = dom;
    let viewport = 'desktop';
    const pendingLoads = new Map();
    const posts = [];

    window.requestAnimationFrame = (callback) => window.setTimeout(callback, 0);
    window.cancelAnimationFrame = window.clearTimeout.bind(window);
    window.matchMedia = (query) => ({
        matches: query.includes('767px') ? viewport === 'mobile' : viewport === 'tablet',
    });
    window.ResizeObserver = class { observe() {} disconnect() {} };
    window.GridStack = createGridStack(window);
    window.fetch = (url, options) => {
        if (options && options.method === 'POST') {
            posts.push({ url, options });
            return Promise.resolve({ ok: true, json: () => Promise.resolve({ ok: true }) });
        }
        const breakpoint = new URL(url, window.location.href).searchParams.get('breakpoint');
        return new Promise((resolve) => {
            const queue = pendingLoads.get(breakpoint) || [];
            queue.push((payload) => resolve({ ok: true, json: () => Promise.resolve(payload) }));
            pendingLoads.set(breakpoint, queue);
        });
    };
    window.eval(fs.readFileSync('assets/js/core-dashboard-grid.js', 'utf8'));

    return {
        window,
        posts,
        setViewport(value) { viewport = value; },
        resolveLoad(breakpoint, payload) {
            const queue = pendingLoads.get(breakpoint) || [];
            assert(queue.length > 0, `No existe una petición pendiente para ${breakpoint}.`);
            queue.shift()(payload);
        },
    };
}

function options() {
    return {
        containerId: 'grid', scope: 'async_race', layoutVersion: 1,
        widgets: { kpi: { w: 12, h: 2, minW: 1, minH: 2, maxW: 12, maxH: 4 } },
        labels: { kpi: 'KPI' }, defaultVisibleIds: ['kpi'], initialBreakpoint: 'desktop',
    };
}

const currentMeta = (columns) => ({
    layout_version: 1,
    grid_policy_version: 5,
    height_policy_version: 3,
    columns,
});

async function flush() {
    await new Promise((resolve) => setTimeout(resolve, 15));
}

async function destroyedInstanceMustNotPersist() {
    const env = createEnvironment();
    const instance = env.window.CoreDashboardGrid.mount(options());
    instance.destroy();
    env.resolveLoad('desktop', { ok: true, layout: [], meta: {} });
    await instance.ready;
    await flush();
    assert(env.posts.length === 0, 'Una carga resuelta después de destruir la instancia no debe guardar una migración obsoleta.');
}

async function newestBreakpointMustWin() {
    const env = createEnvironment();
    const instance = env.window.CoreDashboardGrid.mount(options());
    await flush();

    env.setViewport('mobile');
    env.window.dispatchEvent(new env.window.Event('resize'));
    env.resolveLoad('mobile', {
        ok: true,
        layout: [{ widget_id: 'kpi', x: 0, y: 0, w: 1, h: 2, visible: true }],
        meta: currentMeta(1),
    });
    await flush();
    assert(env.window.document.querySelector('#grid > .grid-stack-item'), 'La respuesta móvil vigente debe mostrar el widget.');

    env.resolveLoad('desktop', {
        ok: true,
        layout: [{ widget_id: 'kpi', x: 0, y: 0, w: 12, h: 2, visible: false }],
        meta: currentMeta(12),
    });
    await instance.ready;
    await flush();
    assert(env.window.document.querySelector('#grid > .grid-stack-item'), 'Una respuesta desktop antigua no debe sustituir la composición móvil vigente.');
}

Promise.resolve()
    .then(destroyedInstanceMustNotPersist)
    .then(newestBreakpointMustWin)
    .then(() => console.log('OK GridStack async races: destroyed and stale loads are ignored'))
    .catch((error) => {
        console.error(error.stack || error.message || error);
        process.exit(1);
    });
