const fs = require('fs');
const { JSDOM } = require('jsdom');

function assert(condition, message) {
    if (!condition) throw new Error(message);
}

async function main() {
    const dom = new JSDOM(`<!doctype html><html><body>
      <div id="grid">
        <section data-layout-item="kpis" data-ds-widget-kind="kpi_group"><div>KPIs adaptables</div></section>
        <section data-layout-item="panel"><div>Panel posterior</div></section>
      </div>
    </body></html>`, { runScripts: 'outside-only', url: 'https://crm.test/admin.php' });
    const { window } = dom;
    window.requestAnimationFrame = (callback) => window.setTimeout(callback, 0);
    window.cancelAnimationFrame = window.clearTimeout.bind(window);
    window.matchMedia = () => ({ matches: false });
    window.ResizeObserver = class { observe() {} disconnect() {} };
    window.fetch = () => Promise.resolve({
        ok: true,
        json: () => Promise.resolve({
            ok: true,
            layout: [
                { widget_id: 'kpis', x: 0, y: 0, w: 12, h: 2, visible: true },
                { widget_id: 'panel', x: 0, y: 2, w: 12, h: 4, visible: true },
            ],
            meta: { layout_version: 1, grid_policy_version: 5, height_policy_version: 3, columns: 12 },
        }),
    });

    const nodes = [];
    const grid = {
        opts: {},
        on() { return this; },
        column() { return this; },
        batchUpdate() { return this; },
        addWidget(item, options) {
            window.document.getElementById('grid').appendChild(item);
            item.gridstackNode = Object.assign({}, options, { el: item });
            nodes.push(item.gridstackNode);
            if (options.id === 'panel') {
                const group = nodes.find((node) => node.id === 'kpis');
                group.y = 4;
                item.gridstackNode.y = 0;
            }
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
        resizeToContent(item) {
            const group = item.gridstackNode;
            const panel = nodes.find((node) => node.id === 'panel');
            group.h = 5;
            if (panel) panel.y = 0;
        },
        update(item, position) {
            Object.assign(item.gridstackNode, position);
            if (item.gridstackNode.id === 'kpis') {
                const panel = nodes.find((node) => node.id === 'panel');
                panel.y = item.gridstackNode.y + item.gridstackNode.h;
            }
            return this;
        },
        destroy() { return this; },
    };
    window.GridStack = { init: () => grid };
    window.eval(fs.readFileSync('assets/js/core-dashboard-grid.js', 'utf8'));

    const instance = window.CoreDashboardGrid.mount({
        containerId: 'grid', scope: 'content_anchor', layoutVersion: 1,
        widgets: {
            kpis: { w: 12, h: 2, minW: 4, minH: 1, maxW: 12, maxH: 20, heightMode: 'content', resizable: false },
            panel: { w: 12, h: 4, minW: 4, minH: 4, maxW: 12, maxH: 8 },
        },
        labels: { kpis: 'KPIs', panel: 'Panel' },
        defaultVisibleIds: ['kpis', 'panel'], initialBreakpoint: 'desktop',
    });
    await instance.ready;
    await new Promise((resolve) => setTimeout(resolve, 25));

    const group = nodes.find((node) => node.id === 'kpis');
    const panel = nodes.find((node) => node.id === 'panel');
    assert(group.y === 0, 'El widget que crece por contenido debe conservar su ancla superior.');
    assert(panel.y >= group.y + group.h, 'Los widgets posteriores deben desplazarse debajo del contenido ya medido.');
    console.log('OK GridStack content sizing preserves the source anchor');
}

main().catch((error) => {
    console.error(error.stack || error.message || error);
    process.exit(1);
});
