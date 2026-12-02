const fs = require('fs');
const { JSDOM } = require('jsdom');

function assert(condition, message) {
    if (!condition) throw new Error(message);
}

async function main() {
    const ids = ['small_a', 'large_a', 'small_b', 'large_b', 'medium_a', 'natural_a'];
    const articles = ids.map((id) => `<article data-layout-item="${id}"><div>${id}</div></article>`).join('');
    const pageMarkup = `
        <div data-core-dashboard-grid-editor="1">
            <button data-dashboard-grid-toggle="1"></button>
            <div data-dashboard-grid-panel="1" class="hidden">
                <button data-dashboard-grid-close="1"></button>
                <select data-dashboard-grid-breakpoint="1"><option value="desktop">Desktop</option></select>
            <button data-dashboard-grid-save="1"></button>
            <button data-dashboard-grid-compact="1"></button>
            <button data-dashboard-grid-reset="1"></button>
                <div data-dashboard-grid-reset-confirm="1" class="hidden"><button data-dashboard-grid-reset-cancel="1"></button><button data-dashboard-grid-reset-confirm-action="1"></button></div>
                <ul data-dashboard-grid-widgets="1"></ul>
                <p data-dashboard-grid-status="1"></p>
            </div>
        </div>
        <div id="grid">${articles}</div>
    `;
    const dom = new JSDOM(`<!doctype html><html><body>${pageMarkup}</body></html>`, { runScripts: 'outside-only', url: 'https://crm.test/admin.php' });
    const { window } = dom;
    const frames = [];
    const posts = [];
    const updates = [];
    let compactCalls = 0;
    let getPayload = null;
    let failInit = false;

    window.requestAnimationFrame = (callback) => { frames.push(callback); return frames.length; };
    window.cancelAnimationFrame = () => {};
    window.matchMedia = () => ({ matches: false });
    window.confirm = () => true;
    window.ResizeObserver = class { observe() {} disconnect() {} };
    window.fetch = (url, options) => {
        if (!options || options.method !== 'POST') {
            if (!getPayload) return new Promise(() => {});
            return Promise.resolve({ ok: true, json: () => Promise.resolve(getPayload) });
        }
        posts.push({ url, options });
        return Promise.resolve({ ok: true, json: () => Promise.resolve({ ok: true }) });
    };

    const grid = {
        nodes: [],
        handlers: {},
        animationStates: [],
        column() { return this; },
        addWidget(el, options) {
            window.document.getElementById('grid').appendChild(el);
            const node = Object.assign({}, options, { el });
            el.gridstackNode = node;
            this.nodes.push(node);
            return el;
        },
        removeWidget(el) {
            this.nodes = this.nodes.filter((node) => node.el !== el);
            el.remove();
            return this;
        },
        save() { return this.nodes.map((node) => Object.assign({}, node)); },
        resizeToContent() {},
        update(el, options) { Object.assign(el.gridstackNode, options); updates.push({ id: el.gridstackNode.id, options }); return this; },
        compact(mode) { compactCalls += mode === 'compact' ? 1 : 0; return this; },
        enableMove() { return this; },
        enableResize() { return this; },
        setAnimation(value) { this.animationStates.push(value); return this; },
        on(events, handler) { this.handlers[events] = handler; return this; },
        destroy() {},
    };
    window.GridStack = { init: (options) => { if (failInit) throw new Error('simulated GridStack init failure'); grid.initOptions = options; return grid; } };
    window.eval(fs.readFileSync('assets/js/core-dashboard-grid.js', 'utf8'));

    const widgets = {
        small_a: { w: 3, h: 8, minW: 3, minH: 8, maxW: 12, maxH: 8, heightMode: 'fixed', resizable: true, widthPresets: [3, 6, 12], factoryGroup: 1 },
        large_a: { w: 6, h: 16, minW: 6, minH: 16, maxW: 12, maxH: 16, heightMode: 'fixed', resizable: true, widthPresets: [6, 12], factoryGroup: 2 },
        small_b: { w: 3, h: 8, minW: 3, minH: 8, maxW: 12, maxH: 8, heightMode: 'fixed', resizable: true, widthPresets: [3, 6, 12], factoryGroup: 1 },
        large_b: { w: 6, h: 16, minW: 6, minH: 16, maxW: 12, maxH: 16, heightMode: 'fixed', resizable: true, widthPresets: [6, 12], factoryGroup: 2 },
        medium_a: { w: 12, h: 8, minW: 12, minH: 1, maxW: 12, maxH: 100, heightMode: 'content', resizable: false, widthPresets: [12], factoryGroup: 3 },
        natural_a: { w: 12, h: 8, minW: 12, minH: 1, maxW: 12, maxH: 100, heightMode: 'content', widthPresets: [12], factoryGroup: 3 },
    };
    const failedContainer = window.document.createElement('div');
    failedContainer.id = 'failed-grid';
    failedContainer.innerHTML = '<article data-layout-item="failed_widget"><div>failed</div></article>';
    window.document.body.appendChild(failedContainer);
    failInit = true;
    let failedMount = false;
    try {
        window.CoreDashboardGrid.mount({
            containerId: 'failed-grid', scope: 'failed_mount_test', layoutVersion: 1,
            widgets: { failed_widget: { w: 12, h: 2 } }, labels: {}, defaultVisibleIds: ['failed_widget'], initialBreakpoint: 'desktop',
        });
    } catch (_) {
        failedMount = true;
    }
    assert(failedMount, 'Una excepción al inicializar GridStack debe propagarse al llamador.');
    assert(failedContainer.dataset.coreDashboardGridMounted !== '1', 'Un montaje fallido no debe bloquear futuros reintentos.');
    assert(failedContainer.querySelector('[data-layout-item="failed_widget"]'), 'Un montaje fallido debe conservar los widgets originales para reintentar.');
    failInit = false;
    const instance = window.CoreDashboardGrid.mount({
        containerId: 'grid', scope: 'factory_test', layoutVersion: 1,
        widgets, labels: {}, defaultVisibleIds: ids, initialBreakpoint: 'desktop',
        cellHeight: 24, resizeHandles: 'e,w', snapToWidthPresets: true,
        resetMode: 'preset',
    });

    assert(grid.initOptions.cellHeight === 24, 'El piloto debe usar una cuadrícula vertical fina de 24px.');
    assert(grid.initOptions.resizable.handles === 'e,w', 'El resize debe quedar limitado al eje horizontal.');
    const naturalItem = Array.from(window.document.querySelectorAll('.grid-stack-item')).find((item) => item.gridstackNode && item.gridstackNode.id === 'natural_a');
    const fixedItem = Array.from(window.document.querySelectorAll('.grid-stack-item')).find((item) => item.gridstackNode && item.gridstackNode.id === 'small_a');
    assert(naturalItem.gridstackNode.sizeToContent === true && naturalItem.gridstackNode.noResize === true, 'Un widget que declara heightMode content debe adoptar la altura natural sin reservar blanco sobrante.');
    assert(fixedItem.gridstackNode.sizeToContent === false && fixedItem.gridstackNode.noResize === false, 'Un widget con heightMode fijo debe conservar su shell redimensionable.');

    const smallItem = Array.from(window.document.querySelectorAll('.grid-stack-item')).find((item) => item.gridstackNode && item.gridstackNode.id === 'small_a');
    smallItem.gridstackNode.w = 5;
    grid.handlers.resizestop(null, smallItem);
    assert(updates.some((entry) => entry.id === 'small_a' && entry.options.w === 6), 'El resize debe encajar el KPI en el preset de 6 columnas.');

    window.document.querySelector('[data-dashboard-grid-compact="1"]').click();
    for (let turn = 0; turn < 20; turn += 1) {
        while (frames.length) frames.shift()();
        await Promise.resolve();
    }
    assert(compactCalls === 1, 'Compactar debe invocar una sola vez el compactador oficial.');

    window.document.querySelector('[data-dashboard-grid-toggle="1"]').click();
    window.document.querySelector('[data-dashboard-grid-reset="1"]').click();
    assert(!window.document.querySelector('[data-dashboard-grid-reset-confirm="1"]').classList.contains('hidden'), 'Restablecer debe pedir confirmación dentro del editor sin cerrar el panel.');
    window.document.querySelector('[data-dashboard-grid-reset-confirm-action="1"]').click();
    for (let turn = 0; turn < 30; turn += 1) {
        while (frames.length) frames.shift()();
        await Promise.resolve();
    }

    assert(posts.length === 1, 'Aceptar debe restaurar la composición sin cerrar ni persistir todavía el editor.');
    assert(!window.document.querySelector('[data-dashboard-grid-panel="1"]').classList.contains('hidden'), 'Aceptar debe dejar abierto el editor para guardar la composición restablecida.');
    assert(window.document.querySelector('[data-dashboard-grid-status="1"]').textContent === 'Restablecido. Pulsa «Guardar» para persistirlo.', 'Aceptar debe indicar que la composición está lista para guardarse.');
    window.document.querySelector('[data-dashboard-grid-save="1"]').click();
    for (let turn = 0; turn < 10; turn += 1) {
        while (frames.length) frames.shift()();
        await Promise.resolve();
    }
    assert(posts.length === 2, 'Guardar debe persistir la composición restablecida después de aceptar.');
    const body = new URLSearchParams(posts[1].options.body);
    const saved = JSON.parse(body.get('layout'));
    const rows = new Map();
    saved.filter((node) => node.visible !== false).forEach((node) => {
        if (!rows.has(node.y)) rows.set(node.y, []);
        rows.get(node.y).push(node);
    });
    const orderedRows = Array.from(rows.entries()).sort((a, b) => a[0] - b[0]);
    let expectedY = 0;
    orderedRows.forEach(([y, row]) => {
        assert(y === expectedY, `Fila huérfana detectada: se esperaba y=${expectedY}, recibido y=${y}.`);
        assert(new Set(row.map((node) => node.h)).size === 1, 'Una fila mezcla widgets de alturas diferentes.');
        row.sort((a, b) => a.x - b.x);
        let expectedX = 0;
        row.forEach((node) => {
            assert(node.x === expectedX, `Hueco interno detectado en la fila y=${y}.`);
            expectedX += node.w;
        });
        expectedY += row[0].h;
    });
    assert(saved.find((node) => node.widget_id === 'small_a').y === 0, 'Los KPI deben encabezar la composición de fábrica.');
    assert(saved.find((node) => node.widget_id === 'large_a').y > saved.find((node) => node.widget_id === 'small_a').y, 'Los paneles deben aparecer después de los KPI.');
    assert(saved.find((node) => node.widget_id === 'medium_a').w === 12, 'El mount legacy debe ocupar el ancho completo.');
    assert(grid.animationStates[0] === false && grid.animationStates.includes(true), 'La medición debe desactivar y restaurar las animaciones.');
    assert(window.document.querySelector('[data-dashboard-grid-reset="1"]').disabled === false, 'El botón debe reactivarse al terminar.');
    assert(!window.document.querySelector('[data-dashboard-grid-panel="1"]').classList.contains('hidden'), 'Restablecer debe dejar abierto el editor para confirmar o guardar de nuevo.');

    const embeddedRoot = window.document.createElement('div');
    embeddedRoot.id = 'espacios-module-content';
    window.document.body.appendChild(embeddedRoot);
    embeddedRoot.appendChild(window.document.getElementById('grid'));
    const beforeSwap = new window.Event('htmx:beforeSwap');
    Object.defineProperty(beforeSwap, 'target', { value: embeddedRoot });
    window.document.dispatchEvent(beforeSwap);
    assert(window.document.getElementById('grid').dataset.coreDashboardGridMounted !== '1', 'Un swap HTMX de una región embebida debe desmontar su GridStack.');

    getPayload = { ok: true, layout: saved, meta: JSON.parse(body.get('meta')) };
    instance.destroy();
    window.document.body.innerHTML = pageMarkup;
    grid.nodes = [];
    grid.handlers = {};
    window.CoreDashboardGrid.mount({
        containerId: 'grid', scope: 'factory_test', layoutVersion: 1,
        widgets, labels: {}, defaultVisibleIds: ids, initialBreakpoint: 'desktop',
        cellHeight: 24, resizeHandles: 'e,w', snapToWidthPresets: true,
        resetMode: 'preset',
    });
    for (let turn = 0; turn < 20; turn += 1) {
        while (frames.length) frames.shift()();
        await Promise.resolve();
    }
    saved.forEach((expected) => {
        const actual = grid.nodes.find((node) => node.id === expected.widget_id);
        assert(actual && actual.x === expected.x && actual.y === expected.y && actual.w === expected.w && actual.h === expected.h, `La recarga debe conservar la posición de ${expected.widget_id}.`);
    });
    console.log('OK GridStack pilot: preset resize, compact, deterministic reset');
}

main().catch((error) => {
    console.error(error.stack || error.message || error);
    process.exit(1);
});
