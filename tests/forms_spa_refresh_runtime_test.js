const fs = require('fs');
const { JSDOM } = require('jsdom');

function assert(condition, message) {
    if (!condition) throw new Error(message);
}

function extractAssignment(source, marker) {
    const start = source.indexOf(marker);
    assert(start >= 0, `No se encontró ${marker}.`);
    const bodyStart = source.indexOf('{', start);
    let depth = 0;
    for (let index = bodyStart; index < source.length; index += 1) {
        if (source[index] === '{') depth += 1;
        if (source[index] === '}') depth -= 1;
        if (depth === 0) return source.slice(start, index + 2);
    }
    throw new Error(`No se pudo extraer ${marker}.`);
}

function runScenario(config, spacesHandlesRequest) {
    const source = fs.readFileSync(config.file, 'utf8');
    const assignment = extractAssignment(source, `window.${config.functionName} = function ()`);
    const dom = new JSDOM(`<!doctype html><body><section
        data-core-list="${config.listId}"
        data-core-list-target="#forms-fragment"
        data-core-list-swap="outerHTML"
        ${config.reloadAttribute}="router.php?view=${config.view}&amp;page=3&amp;search=activo"
        ${config.pushAttribute}="admin.php?view=${config.view}&amp;page=3&amp;search=activo"
    ></section><main id="forms-fragment"></main></body>`, {
        runScripts: 'outside-only',
        url: `https://crm.test/admin.php?view=${config.view}`,
    });
    const { window } = dom;
    const root = window.document.querySelector(`[data-core-list="${config.listId}"]`);
    const spacesCalls = [];
    const htmxCalls = [];
    window.CRMSpaces = {
        reload(...args) {
            spacesCalls.push(args);
            return spacesHandlesRequest;
        },
    };
    window.htmx = {
        ajax(...args) {
            htmxCalls.push(args);
        },
    };

    new Function('window', 'root', assignment)(window, root);
    window[config.functionName]();

    const expectedReload = `router.php?view=${config.view}&page=3&search=activo`;
    const expectedPush = `admin.php?view=${config.view}&page=3&search=activo`;
    assert(spacesCalls.length === 1, `${config.view}: debe intentar conservar el shell de Espacios.`);
    assert(spacesCalls[0][0] === expectedReload, `${config.view}: debe conservar filtros y página en la recarga.`);
    assert(spacesCalls[0][1] === expectedPush, `${config.view}: debe conservar la URL visible equivalente.`);
    assert(spacesCalls[0][2].swap === 'outerHTML', `${config.view}: Espacios debe recibir el swap de CoreList.`);

    if (spacesHandlesRequest) {
        assert(htmxCalls.length === 0, `${config.view}: no debe duplicar la petición manejada por Espacios.`);
    } else {
        assert(htmxCalls.length === 1, `${config.view}: debe usar HTMX cuando no está embebida en Espacios.`);
        assert(htmxCalls[0][0] === 'GET' && htmxCalls[0][1] === expectedReload, `${config.view}: HTMX debe solicitar la URL de estado actual.`);
        assert(htmxCalls[0][2].target === '#forms-fragment', `${config.view}: HTMX debe respetar el target de CoreList.`);
        assert(htmxCalls[0][2].swap === 'outerHTML', `${config.view}: HTMX debe respetar el swap de CoreList.`);
    }

    dom.window.close();
}

const scenarios = [
    {
        file: 'views/formularios/manage.php',
        functionName: 'formulariosManageRefresh',
        listId: 'formularios-manage',
        view: 'formularios_manage',
        reloadAttribute: 'data-formularios-manage-reload',
        pushAttribute: 'data-formularios-manage-push-url',
    },
    {
        file: 'views/formularios/submissions.php',
        functionName: 'formulariosSubmissionsRefresh',
        listId: 'formularios-submissions',
        view: 'formularios_submissions',
        reloadAttribute: 'data-formularios-submissions-reload',
        pushAttribute: 'data-formularios-submissions-push-url',
    },
];

scenarios.forEach((scenario) => {
    runScenario(scenario, true);
    runScenario(scenario, false);
});

console.log('OK Forms SPA refresh: CoreList state and Spaces shell are preserved');
