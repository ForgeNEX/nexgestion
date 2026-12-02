const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const { JSDOM } = require('jsdom');

const view = fs.readFileSync(path.join(__dirname, '..', 'views', 'prospectos.php'), 'utf8');
const declarationStart = view.indexOf('const createProspectSubmitController = ({');
const declarationEnd = view.indexOf('    const ensureModalControls = async () => {', declarationStart);

assert.notEqual(declarationStart, -1, 'Debe existir el controlador de submit de Prospectos.');
assert.notEqual(declarationEnd, -1, 'Debe poder aislarse el controlador real para la prueba.');

const controllerSource = view.slice(declarationStart, declarationEnd);
const dom = new JSDOM('<form><button type="submit">Guardar</button></form>');
const context = vm.createContext({
    Promise,
    window: dom.window,
});
vm.runInContext(`${controllerSource}\nthis.factory = createProspectSubmitController;`, context);
const createController = context.factory;

const wait = (milliseconds) => new Promise((resolve) => dom.window.setTimeout(resolve, milliseconds));
const submit = (form, button) => form.dispatchEvent(new dom.window.SubmitEvent('submit', {
    bubbles: true,
    cancelable: true,
    submitter: button,
}));

const run = async () => {
    const form = dom.window.document.querySelector('form');
    const button = dom.window.document.querySelector('button');
    let requestCount = 0;
    let pending = false;
    let completed = 0;
    let blocked = 0;

    createController({
        form,
        syncEditor: () => new Promise(() => {}),
        startRequest: () => {
            requestCount += 1;
            form.dispatchEvent(new dom.window.CustomEvent('htmx:beforeRequest'));
            return new Promise(() => {});
        },
        setPending: (value) => { pending = value; },
        onAfterRequest: () => { completed += 1; },
        onBlocked: () => { blocked += 1; },
        schedule: dom.window.setTimeout.bind(dom.window),
        syncTimeoutMs: 5,
    });

    submit(form, button);
    submit(form, button);
    assert.equal(pending, true, 'El primer submit activa el estado pendiente.');
    await wait(15);
    assert.equal(requestCount, 1, 'Un editor bloqueado no impide iniciar una única petición.');
    assert.equal(pending, true, 'El pendiente continúa mientras HTMX procesa la petición.');

    form.dispatchEvent(new dom.window.CustomEvent('htmx:afterRequest'));
    assert.equal(pending, false, 'La respuesta HTMX restaura el botón.');
    assert.equal(completed, 1, 'La respuesta se entrega al cierre condicional del modal.');
    assert.equal(blocked, 0, 'Una petición iniciada no se marca como bloqueada.');

    const blockedDom = new JSDOM('<form><button type="submit">Guardar</button></form>');
    const blockedForm = blockedDom.window.document.querySelector('form');
    const blockedButton = blockedDom.window.document.querySelector('button');
    let blockedPending = false;
    let blockedCount = 0;

    createController({
        form: blockedForm,
        syncEditor: () => Promise.resolve(),
        startRequest: () => Promise.resolve(),
        setPending: (value) => { blockedPending = value; },
        onAfterRequest: () => {},
        onBlocked: () => { blockedCount += 1; },
        schedule: blockedDom.window.setTimeout.bind(blockedDom.window),
        syncTimeoutMs: 5,
    });

    submit(blockedForm, blockedButton);
    await new Promise((resolve) => blockedDom.window.setTimeout(resolve, 10));
    assert.equal(blockedPending, false, 'Si HTMX no arranca, el botón no queda pensando.');
    assert.equal(blockedCount, 1, 'El bloqueo de inicio se comunica una sola vez.');

    console.log('[PASS] El submit de Prospectos tiene timeout, evita duplicados y recupera el estado pendiente.');
};

run().catch((error) => {
    console.error(error);
    process.exitCode = 1;
});
