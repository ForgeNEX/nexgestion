const fs = require('fs');
const http = require('http');
const { JSDOM } = require('jsdom');

function assert(condition, message) {
    if (!condition) throw new Error(message);
}

function listen(server) {
    return new Promise((resolve, reject) => {
        server.once('error', reject);
        server.listen(0, '127.0.0.1', () => resolve(server.address()));
    });
}

async function main() {
    const admin = fs.readFileSync('admin.php', 'utf8');
    assert(
        admin.includes('window.htmx.config.allowScriptTags = true'),
        'El shell debe conservar la ejecución nativa de scripts de fragmento de HTMX.'
    );
    assert(
        !admin.includes("querySelectorAll('script[data-fragment-script]')")
            && !admin.includes('dataset.fragmentExecuted'),
        'El shell no debe volver a evaluar manualmente scripts ya ejecutados por HTMX.'
    );

    const server = http.createServer((request, response) => {
        if (request.url === '/fragment') {
            response.writeHead(200, { 'Content-Type': 'text/html; charset=utf-8' });
            response.end('<section id="fragment-loaded">Listo</section><script data-fragment-script>window.__fragmentRuns = (window.__fragmentRuns || 0) + 1;</script>');
            return;
        }
        response.writeHead(404);
        response.end('Not found');
    });
    const address = await listen(server);
    const dom = new JSDOM('<!doctype html><html><body><main id="main-content"></main></body></html>', {
        runScripts: 'outside-only',
        url: `http://127.0.0.1:${address.port}/admin.php`,
    });

    try {
        const { window } = dom;
        // JSDOM no ejecuta scripts al moverlos desde el fragmento de HTMX al
        // documento. Este puente reproduce únicamente esa semántica del navegador.
        const nativeInsertBefore = window.Node.prototype.insertBefore;
        const executedScripts = new window.WeakSet();
        window.Node.prototype.insertBefore = function (node, referenceNode) {
            const inserted = nativeInsertBefore.call(this, node, referenceNode);
            if (
                this.isConnected
                && node.nodeType === window.Node.ELEMENT_NODE
                && node.tagName === 'SCRIPT'
                && !executedScripts.has(node)
            ) {
                executedScripts.add(node);
                window.eval(node.textContent || '');
            }
            return inserted;
        };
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
        window.htmx.config.allowScriptTags = true;
        window.htmx.config.allowEval = true;

        const swapped = new Promise((resolve, reject) => {
            const timeout = window.setTimeout(() => reject(new Error('HTMX no completó el swap de prueba.')), 2000);
            window.document.body.addEventListener('htmx:afterSwap', (event) => {
                if (event.target && event.target.id === 'main-content') {
                    window.clearTimeout(timeout);
                    resolve();
                }
            }, { once: true });
        });

        window.htmx.ajax('GET', '/fragment', { target: '#main-content', swap: 'innerHTML' });
        await swapped;

        assert(window.document.getElementById('fragment-loaded'), 'HTMX debe insertar el fragmento solicitado.');
        assert(
            window.__fragmentRuns === 1,
            `Cada script de fragmento debe ejecutarse exactamente una vez por swap (actual: ${String(window.__fragmentRuns)}).`
        );
        console.log('OK HTMX fragment scripts: native execution runs exactly once');
    } finally {
        dom.window.close();
        await new Promise((resolve) => server.close(resolve));
    }
}

main().catch((error) => {
    console.error(error.stack || error.message || error);
    process.exit(1);
});
