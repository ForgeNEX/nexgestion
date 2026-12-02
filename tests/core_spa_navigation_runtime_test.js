const fs = require('fs');
const http = require('http');
const { JSDOM } = require('jsdom');

function assert(condition, message) {
    if (!condition) throw new Error(message);
}

function extractFunctionAssignment(source, marker) {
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

function extractInlineScript(source, marker) {
    const markerIndex = source.indexOf(marker);
    assert(markerIndex >= 0, `No se encontró ${marker}.`);
    const scriptStart = source.lastIndexOf('<script', markerIndex);
    const bodyStart = source.indexOf('>', scriptStart) + 1;
    const scriptEnd = source.indexOf('</script>', markerIndex);
    assert(scriptStart >= 0 && bodyStart > scriptStart && scriptEnd > bodyStart, `No se pudo extraer el script de ${marker}.`);
    return source.slice(bodyStart, scriptEnd);
}

function installCoreNavigation(window, adminSource, htmx) {
    const declarations = [
        'const appendFreshQueryParam = function',
        'const toAdminViewUrl = function',
        'const createProgrammaticHtmxSource = function',
        'window.crmOpenView = function',
    ].map((marker) => extractFunctionAssignment(adminSource, marker)).join('\n');
    new Function('window', 'document', 'htmx', declarations)(window, window.document, htmx);
}

function listen(server) {
    return new Promise((resolve, reject) => {
        server.once('error', reject);
        server.listen(0, '127.0.0.1', () => resolve(server.address()));
    });
}

function waitForEvent(window, name) {
    return new Promise((resolve, reject) => {
        const timeout = window.setTimeout(() => reject(new Error(`No se recibió ${name}.`)), 2000);
        window.document.body.addEventListener(name, (event) => {
            window.clearTimeout(timeout);
            resolve(event);
        }, { once: true });
    });
}

async function verifyCoreNavigation(adminSource) {
    const requests = [];
    const server = http.createServer((request, response) => {
        requests.push(request.url);
        response.writeHead(200, { 'Content-Type': 'text/html; charset=utf-8' });
        response.end(request.url.includes('refresh=1')
            ? '<section id="config-refreshed">Refrescado</section>'
            : '<section id="config-loaded">Configuración</section>');
    });
    const address = await listen(server);
    const dom = new JSDOM('<!doctype html><body><div id="indicator"></div><main id="main-content" hx-history-elt>Dashboard</main></body>', {
        runScripts: 'outside-only',
        url: `http://127.0.0.1:${address.port}/admin.php?view=dashboard`,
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
        window.eval(fs.readFileSync('assets/vendor/htmx/htmx.min.js', 'utf8'));
        window.htmx.config.historyCacheSize = 10;
        installCoreNavigation(window, adminSource, window.htmx);

        let indicatorWasActive = false;
        window.document.body.addEventListener('htmx:beforeSend', () => {
            indicatorWasActive = window.document.getElementById('indicator').classList.contains('htmx-request');
        }, { once: true });
        const pushed = waitForEvent(window, 'htmx:pushedIntoHistory');
        assert(window.crmOpenView('/router.php?view=configuracion_temas', {
            target: '#main-content',
            swap: 'innerHTML',
            indicator: '#indicator',
        }), 'crmOpenView debe iniciar la navegación SPA.');
        await pushed;
        await new Promise((resolve) => window.setTimeout(resolve, 0));

        assert(window.document.getElementById('config-loaded'), 'La navegación debe intercambiar el fragmento solicitado.');
        assert(window.location.search === '?view=configuracion_temas', 'La navegación debe derivar y publicar la URL documental canónica.');
        assert(window.history.state && window.history.state.htmx === true, 'El historial debe pertenecer al runtime nativo de HTMX.');
        assert(requests[0].includes('_ts='), 'La petición programática debe evitar una respuesta dinámica obsoleta.');
        assert(indicatorWasActive, 'El indicador declarado debe activarse durante la petición.');
        assert(!window.document.querySelector('a[hx-push-url], a[hx-indicator]'), 'El origen HTMX efímero debe limpiarse.');

        const restoredDashboard = waitForEvent(window, 'htmx:historyRestore');
        window.history.back();
        await restoredDashboard;
        assert(window.location.search === '?view=dashboard', 'Atrás debe restaurar la URL anterior sin recarga documental.');
        assert(window.document.getElementById('main-content').textContent === 'Dashboard', 'Atrás debe restaurar sólo el workspace cacheado.');

        const restoredConfig = waitForEvent(window, 'htmx:historyRestore');
        window.history.forward();
        await restoredConfig;
        assert(window.location.search === '?view=configuracion_temas', 'Adelante debe recuperar la URL canónica de la navegación.');
        assert(window.document.getElementById('config-loaded'), 'Adelante debe recuperar el fragmento de Configuración.');
        assert(requests.length === 1, 'Atrás y adelante deben restaurar el workspace cacheado sin nuevas peticiones documentales.');

        const historyLength = window.history.length;
        const refreshed = waitForEvent(window, 'htmx:replacedInHistory');
        assert(window.crmOpenView('/router.php?view=configuracion_temas&refresh=1', {
            target: '#main-content',
            swap: 'innerHTML',
            fresh: false,
            replaceUrl: '/admin.php?view=configuracion_temas',
        }), 'crmOpenView debe iniciar un refresco sin historial.');
        await refreshed;

        assert(window.document.getElementById('config-refreshed'), 'El refresco debe actualizar el mismo destino.');
        assert(window.history.length === historyLength, 'Un refresco sin pushUrl no debe crear otra entrada de historial.');
        assert(window.location.search === '?view=configuracion_temas', 'Un refresco no debe alterar la URL visible.');
    } finally {
        dom.window.close();
        await new Promise((resolve) => server.close(resolve));
    }
}

async function verifyDocumentHistoryCacheIsolation(adminSource) {
    const requests = [];
    const server = http.createServer((request, response) => {
        requests.push(request.url);
        response.writeHead(200, { 'Content-Type': 'text/html; charset=utf-8' });
        response.end('<main id="main-content" hx-history-elt><section id="dashboard-reloaded">Dashboard recargado</section></main>');
    });
    const address = await listen(server);
    const dom = new JSDOM('<!doctype html><body><main id="main-content" hx-history-elt><section id="config-loaded">Configuración</section></main></body>', {
        runScripts: 'outside-only',
        url: `http://127.0.0.1:${address.port}/admin.php?view=dashboard`,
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
        window.localStorage.setItem('htmx-history-cache', JSON.stringify([{
            url: '/admin.php?view=dashboard',
            content: '<div id="initial-loader">Iniciando interfaz...</div>',
            title: '',
            scroll: 0,
        }]));
        window.history.replaceState({ htmx: true }, '', '/admin.php?view=dashboard');
        window.history.pushState({ htmx: true }, '', '/admin.php?view=configuracion_temas');

        window.eval(fs.readFileSync('assets/vendor/htmx/htmx.min.js', 'utf8'));
        window.eval(extractInlineScript(adminSource, 'window.htmx.config.historyCacheSize = 10;'));
        await new Promise((resolve) => window.setTimeout(resolve, 0));

        assert(window.localStorage.getItem('htmx-history-cache') === null, 'Una carga documental debe descartar snapshots HTMX de documentos anteriores.');
        const restoredDashboard = waitForEvent(window, 'htmx:historyRestore');
        window.history.back();
        await restoredDashboard;

        assert(window.document.getElementById('dashboard-reloaded'), 'Atrás debe recuperar la vista cuando el snapshot anterior ya no es válido.');
        assert(!window.document.getElementById('initial-loader'), 'Atrás no debe restaurar el loader inicial como contenido definitivo.');
        assert(requests.some((url) => url.includes('view=dashboard')), 'La ausencia de snapshot debe rehidratar la vista solicitada.');
    } finally {
        dom.window.close();
        await new Promise((resolve) => server.close(resolve));
    }
}

function verifyDocumentFallback(adminSource) {
    const fakeWindow = {
        location: {
            href: 'https://crm.test/admin.php?view=dashboard',
            origin: 'https://crm.test',
        },
    };
    installCoreNavigation(fakeWindow, adminSource, undefined);
    assert(fakeWindow.crmOpenView('router.php?view=tickets', {
        fallbackUrl: 'admin.php?view=tickets',
    }), 'La navegación documental segura debe permanecer disponible.');
    assert(fakeWindow.location.href === 'admin.php?view=tickets', 'El fallback debe abrir admin.php y nunca el fragmento router.php.');
}

function verifyConfigurationAdapter() {
    const dom = new JSDOM('<!doctype html><body><section id="config-seccion"></section></body>', {
        runScripts: 'outside-only',
        url: 'https://crm.test/admin.php?view=configuracion&section=configuracion_temas&studio_slug=nexo&_theme_refresh=old',
    });
    const calls = [];
    dom.window.crmOpenView = function (...args) {
        calls.push(args);
        return true;
    };
    dom.window.eval(fs.readFileSync('assets/js/core-config-spa.js', 'utf8'));

    assert(dom.window.CoreConfigSpa.reload('router.php?view=configuracion_temas', 'admin.php?view=configuracion&section=configuracion_temas'), 'CoreConfigSpa debe delegar su recarga al runtime global.');
    assert(calls[0][1].target === '#config-seccion' && calls[0][1].swap === 'innerHTML', 'CoreConfigSpa debe conservar su destino y swap canónicos.');
    assert(calls[0][1].replaceUrl === 'admin.php?view=configuracion&section=configuracion_temas', 'CoreConfigSpa debe reemplazar la URL visible sin duplicar historial durante una recarga.');
    assert(calls[0][1].fallbackUrl === calls[0][1].replaceUrl && calls[0][1].fresh === true, 'CoreConfigSpa debe conservar fallback documental y petición fresca.');

    assert(dom.window.CoreConfigSpa.reloadCurrentSection('configuracion_temas', {
        _theme_refresh: 'new',
        studio_slug: 'nexo',
    }), 'La recarga de Theme Studio debe construir ambas URLs.');
    const routerUrl = new URL(calls[1][0], dom.window.location.href);
    const visibleUrl = new URL(calls[1][1].replaceUrl, dom.window.location.href);
    assert(routerUrl.searchParams.get('_theme_refresh') === 'new', 'El cache buster debe viajar en la petición al router.');
    assert(!visibleUrl.searchParams.has('_theme_refresh'), 'Los parámetros transitorios no deben contaminar la URL visible.');
    assert(visibleUrl.searchParams.get('studio_slug') === 'nexo', 'El contexto persistente de Theme Studio debe conservarse.');
    dom.window.close();
}

async function main() {
    const adminSource = fs.readFileSync('admin.php', 'utf8');
    await verifyCoreNavigation(adminSource);
    await verifyDocumentHistoryCacheIsolation(adminSource);
    verifyDocumentFallback(adminSource);
    verifyConfigurationAdapter();
    console.log('OK Core SPA navigation: native history, refresh isolation and safe fallback');
}

main().catch((error) => {
    console.error(error.stack || error.message || error);
    process.exit(1);
});
