const fs = require('fs');
const { execFileSync } = require('child_process');
const { JSDOM } = require('jsdom');

function assert(condition, message) {
    if (!condition) throw new Error(message);
}

async function main() {
    const admin = fs.readFileSync('admin.php', 'utf8');
    assert(
        /<script defer src="<\?php echo s\(\$asset_url\('assets\/vendor\/tagify\/tagify\.min\.js'\)\); \?>"><\/script>/.test(admin),
        'Tagify debe conservar el orden del shell sin bloquear el parser.'
    );
    assert(
        /<script defer src="<\?php echo s\(\$asset_url\('assets\/vendor\/lucide\/lucide\.min\.js'\)\); \?>"><\/script>/.test(admin),
        'Lucide debe conservar el orden del shell sin bloquear el parser.'
    );
    assert(
        !admin.includes("$asset_url('assets/vendor/driverjs/driver.js')")
            && !admin.includes("$asset_url('assets/vendor/driverjs/driver.css')"),
        'Driver.js debe salir de la carga inicial del shell.'
    );

    execFileSync(process.execPath, ['scripts/audit-shell-performance.mjs', '--check'], {
        cwd: process.cwd(),
        stdio: 'pipe',
    });

    const dom = new JSDOM('<!doctype html><html><body><main data-guide-target>Contenido</main></body></html>', {
        runScripts: 'outside-only',
        url: 'http://localhost/admin.php?view=dashboard',
    });
    const { window } = dom;
    window.document.querySelector('[data-guide-target]').getClientRects = () => [{ width: 100, height: 40 }];
    const loads = [];
    let drives = 0;
    window.CRM_CONTEXT_GUIDES_ENDPOINT = 'router.php?view=context_guides';
    window.CRMAssetLoader = {
        load(name) {
            loads.push(name);
            window.driver = {
                js: {
                    driver() {
                        return { drive() { drives += 1; } };
                    },
                },
            };
            return Promise.resolve();
        },
    };
    window.fetch = (url) => Promise.resolve({
        ok: true,
        json: () => Promise.resolve(String(url).includes('&guide=')
            ? { steps: [{ target: '[data-guide-target]', title: 'Paso', text: 'Detalle' }] }
            : { guides: { dashboard: { mount: 'main', title: 'Guía' } } }),
    });
    window.eval(fs.readFileSync('assets/js/context-guides.js', 'utf8'));

    assert(loads.length === 0, 'Driver.js no debe cargarse al inicializar el shell.');
    window.CRMContextGuides.start('dashboard');
    await new Promise((resolve) => window.setTimeout(resolve, 0));
    await new Promise((resolve) => window.setTimeout(resolve, 0));
    assert(loads.length === 1 && loads[0] === 'driverjs', 'La guía debe solicitar Driver.js bajo demanda.');
    assert(drives === 1, 'La guía debe arrancar después de cargar Driver.js.');
    dom.window.close();

    console.log('shell_performance_contract_test: OK');
}

main().catch((error) => {
    console.error(error.stack || error.message || error);
    process.exit(1);
});
