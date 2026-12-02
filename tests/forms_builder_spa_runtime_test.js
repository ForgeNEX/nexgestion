const fs = require('fs');
const http = require('http');
const { JSDOM } = require('jsdom');

function assert(condition, message) {
    if (!condition) throw new Error(message);
}

function extractFunction(source, functionName) {
    const marker = `function ${functionName}(`;
    const start = source.indexOf(marker);
    assert(start >= 0, `No se encontró ${functionName}.`);
    const bodyStart = source.indexOf('{', start);
    let depth = 0;
    for (let index = bodyStart; index < source.length; index += 1) {
        if (source[index] === '{') depth += 1;
        if (source[index] === '}') depth -= 1;
        if (depth === 0) return source.slice(start, index + 1);
    }
    throw new Error(`No se pudo extraer ${functionName}.`);
}

function listen(server) {
    return new Promise((resolve, reject) => {
        server.once('error', reject);
        server.listen(0, '127.0.0.1', () => resolve(server.address()));
    });
}

function installNavigate(window, source) {
    const declaration = extractFunction(source, 'formulariosNavigateAfterSave');
    new Function('window', 'document', `${declaration}; window.formulariosNavigateAfterSave = formulariosNavigateAfterSave;`)(window, window.document);
}

async function verifySpaces(source) {
    const dom = new JSDOM('<!doctype html><body><main id="main-content"></main></body>', {
        runScripts: 'outside-only',
        url: 'https://crm.test/admin.php?view=espacios&area=formularios&modo=builder',
    });
    const calls = [];
    dom.window.CRMSpaces = {
        navigate(...args) {
            calls.push(args);
            return true;
        },
    };
    dom.window.htmx = { ajax() { throw new Error('HTMX global no debe ejecutarse dentro de Espacios.'); } };
    installNavigate(dom.window, source);

    assert(dom.window.formulariosNavigateAfterSave('admin.php?view=formularios_builder&id=42'), 'La navegación alojada debe manejar el redirect.');
    assert(calls.length === 1, 'Espacios debe recibir una sola navegación.');
    assert(calls[0][0] === 'router.php?view=formularios_builder&id=42', 'Espacios debe recibir la ruta de fragmento con el ID guardado.');
    assert(calls[0][1] === 'admin.php?view=formularios_builder&id=42', 'Espacios debe recibir la URL canónica del redirect.');
    dom.window.close();
}

async function verifyHtmxHistory(source) {
    const server = http.createServer((request, response) => {
        if (request.url === '/router.php?view=formularios_builder&id=42') {
            response.writeHead(200, { 'Content-Type': 'text/html; charset=utf-8' });
            response.end('<section id="saved-builder">Formulario 42</section>');
            return;
        }
        response.writeHead(404);
        response.end('Not found');
    });
    const address = await listen(server);
    const dom = new JSDOM('<!doctype html><body><main id="main-content">Nuevo formulario</main></body>', {
        runScripts: 'outside-only',
        url: `http://127.0.0.1:${address.port}/admin.php?view=formularios_builder`,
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
        window.eval(fs.readFileSync('assets/vendor/htmx/htmx.min.js', 'utf8'));
        installNavigate(window, source);

        const pushed = new Promise((resolve, reject) => {
            const timeout = window.setTimeout(() => reject(new Error('HTMX no actualizó el historial del Builder.')), 2000);
            window.document.body.addEventListener('htmx:pushedIntoHistory', () => {
                window.clearTimeout(timeout);
                resolve();
            }, { once: true });
        });

        assert(window.formulariosNavigateAfterSave('admin.php?view=formularios_builder&id=42'), 'HTMX debe manejar el redirect fuera de Espacios.');
        await pushed;
        await new Promise((resolve) => window.setTimeout(resolve, 0));

        assert(window.document.getElementById('saved-builder'), 'HTMX debe intercambiar el fragmento del formulario guardado.');
        assert(window.location.pathname === '/admin.php' && window.location.search === '?view=formularios_builder&id=42', 'HTMX debe dejar la URL canónica del formulario guardado.');
        assert(!window.document.querySelector('a[hx-push-url]'), 'El origen efímero de navegación debe limpiarse después de la petición.');
    } finally {
        dom.window.close();
        await new Promise((resolve) => server.close(resolve));
    }
}

async function main() {
    const source = fs.readFileSync('views/formularios/builder.php', 'utf8');
    await verifySpaces(source);
    await verifyHtmxHistory(source);
    console.log('OK Forms Builder SPA: Spaces shell, fragment swap and HTMX history are preserved');
}

main().catch((error) => {
    console.error(error.stack || error.message || error);
    process.exit(1);
});
