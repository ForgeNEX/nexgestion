/* Contrato de los cuatro slots reemplazables de CoreDashboardGrid.mountSelection().
 * Comprueba el tope de capacidad, la ausencia de «Añadir» con los slots llenos,
 * la atomicidad del reemplazo (un único POST con `y` = índice de slot) y la
 * limpieza al desmontar. El DOM falso es deliberadamente mínimo: sólo cubre lo
 * que el runtime usa en modo selección. */
const fs = require('fs');
const vm = require('vm');

class ClassList {
    constructor(initial = '') { this.values = new Set(initial.split(/\s+/).filter(Boolean)); }
    add(...names) { names.forEach((name) => this.values.add(name)); }
    remove(...names) { names.forEach((name) => this.values.delete(name)); }
    contains(name) { return this.values.has(name); }
    toggle(name, force) {
        const enabled = force === undefined ? !this.contains(name) : Boolean(force);
        enabled ? this.add(name) : this.remove(name);
        return enabled;
    }
}

class Element {
    constructor(tag = 'div', attrs = {}) {
        this.tagName = tag.toUpperCase();
        this.attributes = new Map(Object.entries(attrs));
        this.children = [];
        this.parentElement = null;
        this.dataset = {};
        this.classList = new ClassList();
        this.style = {};
        this.hidden = false;
        this.isConnected = true;
        this.listeners = {};
        this.textContent = '';
    }
    set className(value) { this.classList = new ClassList(value); }
    get className() { return Array.from(this.classList.values).join(' '); }
    // El runtime vacía la lista de candidatos con innerHTML = '' antes de
    // volver a pintarla; sin esta semántica el DOM falso acumularía filas.
    set innerHTML(value) {
        if (String(value) !== '') throw new Error('El DOM falso sólo soporta innerHTML = "".');
        this.children.forEach((child) => { child.parentElement = null; });
        this.children = [];
    }
    get innerHTML() { return ''; }
    setAttribute(name, value) { this.attributes.set(name, String(value)); }
    getAttribute(name) { return this.attributes.has(name) ? this.attributes.get(name) : null; }
    removeAttribute(name) { this.attributes.delete(name); }
    appendChild(child) {
        if (child.parentElement) child.parentElement.children = child.parentElement.children.filter((item) => item !== child);
        this.children.push(child);
        child.parentElement = this;
        return child;
    }
    insertBefore(child, sibling) {
        if (child.parentElement) child.parentElement.children = child.parentElement.children.filter((item) => item !== child);
        const index = this.children.indexOf(sibling);
        this.children.splice(index < 0 ? this.children.length : index, 0, child);
        child.parentElement = this;
        return child;
    }
    remove() {
        if (this.parentElement) this.parentElement.children = this.parentElement.children.filter((item) => item !== this);
        this.parentElement = null;
        this.isConnected = false;
    }
    addEventListener(type, handler) { (this.listeners[type] ||= []).push(handler); }
    removeEventListener(type, handler) { this.listeners[type] = (this.listeners[type] || []).filter((item) => item !== handler); }
    dispatchEvent(event) { (this.listeners[event.type] || []).slice().forEach((handler) => handler(event)); return true; }
    querySelector(selector) { return (this.selectorMap && this.selectorMap[selector]) || null; }
    querySelectorAll(selector) {
        if (selector !== '[data-layout-item]') return [];
        const matches = [];
        const visit = (element) => {
            element.children.forEach((child) => {
                if (child.getAttribute('data-layout-item')) matches.push(child);
                visit(child);
            });
        };
        visit(this);
        return matches;
    }
    contains(candidate) {
        if (candidate === this) return true;
        return this.children.some((child) => child.contains(candidate));
    }
}

const slotIds = ['visibles', 'nuevos', 'pendientes', 'cerrados', 'respondidos', 'reabiertos'];
const container = new Element('div');
container.id = 'tickets-mini-dashboard';
const widgets = new Map();
slotIds.forEach((id) => {
    const article = new Element('article', { 'data-layout-item': id, 'data-ds-layout-profile': 'kpi' });
    widgets.set(id, article);
    container.appendChild(article);
});

const editor = new Element('div');
editor.id = 'tickets-mini-dashboard-editor';
const toggle = new Element('button');
const panel = new Element('div');
panel.classList.add('hidden');
const close = new Element('button');
const list = new Element('ul');
const status = new Element('p');
editor.selectorMap = {
    '[data-dashboard-grid-toggle="1"]': toggle,
    '[data-dashboard-grid-panel="1"]': panel,
    '[data-dashboard-grid-close="1"]': close,
    '[data-dashboard-grid-show-all="1"]': null,
    '[data-dashboard-grid-widgets="1"]': list,
    '[data-dashboard-grid-status="1"]': status,
};
editor.appendChild(toggle);
editor.appendChild(panel);

const body = new Element('body');
body.appendChild(editor);
body.appendChild(container);
const requests = [];
const foreignEditor = new Element('div');
const document = {
    body,
    getElementById: (id) => {
        if (id === 'tickets-mini-dashboard') return container;
        if (id === 'tickets-mini-dashboard-editor') return editor;
        return null;
    },
    // Una vista Core embebida convive con el editor del dashboard anfitrión:
    // la búsqueda global nunca debe ganar cuando se declara `editorId`.
    querySelector: (selector) => selector === '[data-core-dashboard-grid-editor="1"]' ? foreignEditor : null,
    createElement: (tag) => new Element(tag),
    addEventListener: () => {},
};
const windowObject = {
    innerWidth: 1600,
    requestAnimationFrame: (callback) => { callback(); return 1; },
    cancelAnimationFrame: () => {},
    addEventListener: () => {},
    removeEventListener: () => {},
    dispatchEvent: () => true,
};
const sandbox = {
    window: windowObject,
    document,
    CustomEvent: class { constructor(type, init) { this.type = type; this.detail = init && init.detail; } },
    Event: class { constructor(type) { this.type = type; } },
    URLSearchParams,
    fetch: (url, options) => {
        requests.push({ url, body: String(options.body) });
        return Promise.resolve({ ok: true, json: () => Promise.resolve({ ok: true }) });
    },
    console,
    setTimeout,
    clearTimeout,
};
vm.runInNewContext(fs.readFileSync('assets/js/core-dashboard-grid.js', 'utf8'), sandbox);

if (Number(sandbox.window.CoreDashboardGrid.version || 0) < 20) {
    throw new Error('El runtime debe publicar la revisión con capacidad fija.');
}

const readyEvents = [];
container.addEventListener('crm:layout-ready', (event) => readyEvents.push(event.detail));

const instance = sandbox.window.CoreDashboardGrid.mountSelection({
    containerId: 'tickets-mini-dashboard',
    editorId: 'tickets-mini-dashboard-editor',
    scope: 'tickets_mini',
    layoutVersion: 1,
    capacity: 4,
    replaceOnly: true,
    labels: {
        visibles: 'Visibles', nuevos: 'Nuevos', pendientes: 'Pendientes',
        cerrados: 'Cerrados', respondidos: 'Respondidos', reabiertos: 'Reabiertos',
    },
    defaultVisibleIds: ['visibles', 'nuevos', 'pendientes', 'cerrados'],
});

const domOrder = () => container.querySelectorAll('[data-layout-item]').map((article) => article.getAttribute('data-layout-item'));
const visibleOrder = () => container.querySelectorAll('[data-layout-item]')
    .filter((article) => !article.hidden)
    .map((article) => article.getAttribute('data-layout-item'));

if (!instance || container.dataset.layoutReady !== '1') {
    throw new Error('El mini dashboard no se montó en modo selección.');
}
if (visibleOrder().join(',') !== 'visibles,nuevos,pendientes,cerrados') {
    throw new Error('El montaje debe dejar exactamente cuatro slots visibles en el orden declarado.');
}
if (readyEvents.length !== 1 || readyEvents[0].capacity !== 4 || readyEvents[0].mode !== 'selection') {
    throw new Error('crm:layout-ready debe publicar la capacidad de la superficie.');
}
if (requests.length !== 0) {
    throw new Error('Resolver la selección en servidor no debe provocar un guardado al montar.');
}

toggle.dispatchEvent({ type: 'click' });
if (!container.classList.contains('core-dashboard-selection--editing')) {
    throw new Error('Personalizar debe exponer los controles de reemplazo.');
}
if (list.children.some((row) => row.children.some((child) => child.textContent === 'Añadir'))) {
    throw new Error('Con los cuatro slots ocupados no puede existir una acción «Añadir».');
}

const slot = widgets.get('nuevos');
const replaceControl = slot.children.find((child) => child.classList.contains('core-dashboard-selection__replace'));
if (!replaceControl || replaceControl.getAttribute('aria-label') !== 'Cambiar Nuevos') {
    throw new Error('Cada slot debe ofrecer reemplazo, no la acción de quitar.');
}
replaceControl.dispatchEvent({ type: 'click', preventDefault() {}, stopPropagation() {} });

// El vocabulario paso de «Reemplazar» a «Cambiar» en `f5988fb`; lo que esta
// prueba vigila es el FLUJO -elegir un slot lista los candidatos ocultos y
// elegir uno los intercambia-, no la palabra.
const candidateRow = list.children.find((row) => row.children.some((child) => child.textContent === 'Cambiar'));
if (!candidateRow) {
    throw new Error('Elegir un slot debe listar los candidatos ocultos como reemplazo.');
}
candidateRow.children.find((child) => child.textContent === 'Cambiar').dispatchEvent({ type: 'click' });

Promise.resolve().then(() => Promise.resolve()).then(() => {
    if (visibleOrder().join(',') !== 'visibles,respondidos,pendientes,cerrados') {
        throw new Error('El candidato debe ocupar la posición DOM exacta del slot sustituido.');
    }
    if (!slot.hidden || widgets.get('respondidos').hidden) {
        throw new Error('El reemplazo debe alternar la visibilidad de ambos bloques.');
    }
    if (domOrder().indexOf('respondidos') !== domOrder().indexOf('nuevos') - 1) {
        throw new Error('El bloque saliente debe quedar inmediatamente detrás del entrante.');
    }
    if (requests.length !== 1) {
        throw new Error('Un reemplazo atómico debe producir exactamente un POST.');
    }

    const stored = new URLSearchParams(requests[0].body);
    if (stored.get('breakpoint') !== 'desktop' || stored.get('scope') !== 'tickets_mini') {
        throw new Error('El guardado debe conservar scope y breakpoint del contrato.');
    }
    const layout = JSON.parse(stored.get('layout'));
    if (layout.length !== 6) {
        throw new Error('El guardado debe enviar el catálogo completo con su visibilidad.');
    }
    const visible = layout.filter((item) => item.visible !== false);
    if (visible.length !== 4) {
        throw new Error('El layout persistido nunca puede superar ni bajar de la capacidad.');
    }
    const slots = visible.map((item) => item.y).sort((a, b) => a - b);
    if (slots.join(',') !== '0,1,2,3') {
        throw new Error('Los visibles deben ocupar índices de slot contiguos desde 0.');
    }
    const byId = new Map(layout.map((item) => [item.widget_id, item]));
    if (byId.get('respondidos').y !== 1 || byId.get('respondidos').visible !== true) {
        throw new Error('El bloque entrante debe persistirse en el índice del slot que ocupa.');
    }
    if (byId.get('nuevos').visible !== false || byId.get('nuevos').y < 4) {
        throw new Error('El catálogo oculto debe persistirse por encima de la capacidad.');
    }
    if (layout.some((item) => item.w !== 3 || item.h !== 1)) {
        throw new Error('La serialización debe conservar w/h por compatibilidad con los layouts guardados.');
    }

    instance.destroy();
    if (container.dataset.coreDashboardGridMounted !== ''
        || Array.from(widgets.values()).some((article) => article.children.some((child) => child.classList.contains('core-dashboard-selection__replace')))) {
        throw new Error('El desmontaje debe retirar los controles antes de un reemplazo HTMX.');
    }
    console.log('OK Dashboard selection capacity: cuatro slots, reemplazo atómico y persistencia por slot');
}).catch((error) => {
    console.error(error);
    process.exitCode = 1;
});
