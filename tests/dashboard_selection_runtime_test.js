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
        if (selector === '[data-layout-item]') {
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
        return [];
    }
    contains(candidate) {
        if (candidate === this) return true;
        return this.children.some((child) => child.contains(candidate));
    }
}

const makeWidget = (id, profile) => new Element('article', {
    'data-layout-item': id,
    'data-ds-layout-profile': profile,
});

const container = new Element('div');
container.id = 'dashboard-layout';
const first = makeWidget('first', 'kpi');
const second = makeWidget('second', 'panel');
const third = makeWidget('third', 'external');
const kpiGroup = new Element('div', { 'data-dashboard-layout-group': 'kpi' });
const panelGroup = new Element('div', { 'data-dashboard-layout-group': 'panel' });
const externalGroup = new Element('div', { 'data-dashboard-layout-group': 'external' });
kpiGroup.appendChild(first);
panelGroup.appendChild(second);
externalGroup.appendChild(third);
container.appendChild(kpiGroup);
container.appendChild(panelGroup);
container.appendChild(externalGroup);

const editor = new Element('div');
const toggle = new Element('button');
const panel = new Element('div');
panel.classList.add('hidden');
panel.setAttribute('style', 'width:400px');
const close = new Element('button');
const showAll = new Element('button');
const list = new Element('ul');
const status = new Element('p');
editor.selectorMap = {
    '[data-dashboard-grid-toggle="1"]': toggle,
    '[data-dashboard-grid-panel="1"]': panel,
    '[data-dashboard-grid-close="1"]': close,
    '[data-dashboard-grid-show-all="1"]': showAll,
    '[data-dashboard-grid-widgets="1"]': list,
    '[data-dashboard-grid-status="1"]': status,
};
editor.appendChild(toggle);
editor.appendChild(panel);

const body = new Element('body');
body.appendChild(editor);
body.appendChild(container);
const documentListeners = {};
const requests = [];
const document = {
    body,
    getElementById: (id) => id === 'dashboard-layout' ? container : null,
    querySelector: (selector) => selector === '[data-core-dashboard-grid-editor="1"]' ? editor : null,
    createElement: (tag) => new Element(tag),
    addEventListener: (type, handler) => { (documentListeners[type] ||= []).push(handler); },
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

const instance = sandbox.window.CoreDashboardGrid.mountSelection({
    containerId: 'dashboard-layout',
    scope: 'dashboard_main',
    layoutVersion: 3,
    labels: { first: 'Primero', second: 'Segundo', third: 'Tercero' },
    defaultVisibleIds: ['first', 'third'],
});

if (!instance || container.dataset.layoutReady !== '1' || second.hidden !== true || first.hidden !== false) {
    throw new Error('Selection mode did not mount the server-visible catalog directly.');
}

toggle.dispatchEvent({ type: 'click' });
if (!container.classList.contains('core-dashboard-selection--editing')) {
    throw new Error('Personalization did not expose remove controls.');
}

const removeFirst = first.children.find((child) => child.classList.contains('core-dashboard-selection__remove'));
removeFirst.dispatchEvent({ type: 'click', preventDefault() {}, stopPropagation() {} });

Promise.resolve().then(() => Promise.resolve()).then(() => {
    if (!first.hidden || requests.length !== 1 || !requests[0].body.includes('breakpoint=desktop')) {
        throw new Error('Removing a block did not persist a visibility-only desktop layout.');
    }
    const stored = new URLSearchParams(requests[0].body);
    const layout = JSON.parse(stored.get('layout'));
    const firstState = layout.find((item) => item.widget_id === 'first');
    if (!firstState || firstState.visible !== false || layout.some((item) => !Object.hasOwn(item, 'visible'))) {
        throw new Error('The persisted selection is missing explicit visibility.');
    }

    showAll.dispatchEvent({ type: 'click' });
    return new Promise((resolve) => setTimeout(resolve, 0));
}).then(() => {
    if (first.hidden || second.hidden || third.hidden || requests.length !== 2) {
        throw new Error('Show all did not restore and persist every declared block.');
    }
    instance.destroy();
    if (container.dataset.coreDashboardGridMounted !== '' || first.children.some((child) => child.classList.contains('core-dashboard-selection__remove'))) {
        throw new Error('Selection mode did not clean up before an HTMX replacement.');
    }
    console.log('OK Dashboard selection runtime: static flow, visibility persistence and cleanup');
}).catch((error) => {
    console.error(error);
    process.exitCode = 1;
});
