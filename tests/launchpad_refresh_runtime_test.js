const fs = require('fs');
const http = require('http');
const { JSDOM, VirtualConsole } = require('jsdom');

function assert(condition, message) {
    if (!condition) throw new Error(message);
}

function listen(server) {
    return new Promise((resolve, reject) => {
        server.once('error', reject);
        server.listen(0, '127.0.0.1', () => resolve(server.address()));
    });
}

async function verifyConcurrentRefreshes() {
    let requestCount = 0;
    const server = http.createServer((request, response) => {
        requestCount += 1;
        const currentRequest = requestCount;
        const delay = currentRequest === 1 ? 30 : 5;
        setTimeout(() => {
            response.writeHead(200, { 'Content-Type': 'text/html; charset=utf-8' });
            response.end('<div id="launchpad-catalog"><div data-launchpad-version="' + currentRequest + '">Catálogo</div></div>');
        }, delay);
    });
    const address = await listen(server);
    const runtimeErrors = [];
    const virtualConsole = new VirtualConsole();
    virtualConsole.on('jsdomError', (error) => runtimeErrors.push(error));
    const dom = new JSDOM('<!doctype html><body><div id="launchpad-catalog"><div>Inicial</div></div></body>', {
        runScripts: 'outside-only',
        url: `http://127.0.0.1:${address.port}/admin.php`,
        virtualConsole,
    });

    try {
        const { window } = dom;
        const nativeEvaluate = window.document.evaluate.bind(window.document);
        window.document.evaluate = function (expression, contextNode, resolver, resultType, result) {
            return nativeEvaluate(
                expression,
                contextNode,
                resolver || null,
                typeof resultType === 'number' ? resultType : window.XPathResult.ANY_TYPE,
                result || null
            );
        };
        window.scrollTo = function () {};
        window.addEventListener('error', (event) => {
            runtimeErrors.push(event.error || new Error(event.message));
            event.preventDefault();
        });
        window.eval(fs.readFileSync('assets/vendor/htmx/htmx.min.js', 'utf8'));
        await new Promise((resolve) => window.setTimeout(resolve, 0));

        const options = {
            target: '#launchpad-catalog',
            swap: 'innerHTML',
            select: '#launchpad-catalog > *',
        };
        await Promise.allSettled([
            window.htmx.ajax('GET', '/launchpad?request=1', options),
            window.htmx.ajax('GET', '/launchpad?request=2', options),
        ]);
        await new Promise((resolve) => window.setTimeout(resolve, 40));

        assert(runtimeErrors.length === 0, 'Dos refrescos concurrentes no deben ejecutar un swap sobre una raíz desconectada.');
        assert(window.document.querySelectorAll('#launchpad-catalog').length === 1, 'La raíz persistente del Launchpad no debe duplicarse ni reemplazarse.');
        assert(window.document.querySelector('[data-launchpad-version]'), 'El contenido del catálogo debe actualizarse dentro de la raíz estable.');
    } finally {
        dom.window.close();
        await new Promise((resolve) => server.close(resolve));
    }
}

async function main() {
    const adminSource = fs.readFileSync('admin.php', 'utf8');
    assert(
        adminSource.includes("target: '#launchpad-catalog', swap: 'innerHTML', select: '#launchpad-catalog > *'"),
        'El runtime real debe conservar la raíz del Launchpad durante sus refrescos.'
    );
    assert(
        !adminSource.includes("path.indexOf('view=tareas')"),
        'Tareas debe reutilizar la única revalidación global posterior al swap.'
    );
    await verifyConcurrentRefreshes();
    console.log('OK Launchpad refresh: stable root and concurrent HTMX responses');
}

main().catch((error) => {
    console.error(error.stack || error.message || error);
    process.exit(1);
});
