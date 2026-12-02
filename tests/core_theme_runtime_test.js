const fs = require('fs');
const { JSDOM } = require('jsdom');

function assert(condition, message) {
    if (!condition) throw new Error(message);
}

const dom = new JSDOM('<!doctype html><html data-ds-v2="0"><head><meta name="theme-color" content="#000000"><link id="theme-fonts-link" href="old.css"></head><body></body></html>', {
    runScripts: 'outside-only',
    url: 'https://crm.test/admin.php'
});

const { window } = dom;
window.eval(fs.readFileSync('assets/js/core-theme-runtime.js', 'utf8'));

let appliedEvent = null;
window.document.addEventListener('crm:theme-applied', (event) => {
    appliedEvent = event.detail;
});

const ok = window.CoreThemeRuntime.apply({
    slug: 'nexo-foundation',
    appearance: 'light',
    browserColor: '#F4F7FB',
    logoColor: '#315DDC',
    fontsHref: 'fonts-v2.css',
    css: ':root { --ds-semantic-surface-canvas: #F4F7FB; }',
    attributes: {
        'data-ds-v2': '1',
        'data-ds-theme': 'nexo-foundation',
        'data-ds-appearance': 'light',
        'data-ds-card': 'elevated'
    },
    variables: {
        '--color-primary': '#101828',
        '--sidebar-clickup-bg': '#04132C'
    }
});

assert(ok === true, 'El runtime debe aceptar un payload válido.');
assert(window.document.documentElement.dataset.dsTheme === 'nexo-foundation', 'Debe actualizar el slug del tema.');
assert(window.document.documentElement.dataset.dsCard === 'elevated', 'Debe actualizar las recetas data-ds.');
assert(window.document.documentElement.style.getPropertyValue('--sidebar-clickup-bg') === '#04132C', 'Debe actualizar variables compatibles.');
assert(window.document.getElementById('theme-v2-runtime-inline').textContent.includes('--ds-semantic-surface-canvas'), 'Debe reemplazar el CSS V2 compilado.');
assert(window.document.getElementById('theme-fonts-link').getAttribute('href') === 'fonts-v2.css', 'Debe actualizar las fuentes.');
assert(window.document.querySelector('meta[name="theme-color"]').content === '#F4F7FB', 'Debe actualizar theme-color.');
assert(window.document.body.style.getPropertyValue('--crm-logo-color') === '#315DDC', 'Debe sincronizar el color del logotipo.');
assert(appliedEvent && appliedEvent.slug === 'nexo-foundation', 'Debe emitir el evento contractual de aplicación.');

window.document.body.innerHTML = '<button data-theme-toggle="1" data-theme-toggle-slug="nexo-foundation-dark" data-theme-toggle-url="/settings" data-theme-toggle-refresh-url="">Cambiar</button>';
window.fetch = async (url, options) => {
    assert(url === '/settings', 'El conmutador debe usar su endpoint declarado.');
    assert(JSON.parse(options.body).value === 'nexo-foundation-dark', 'El conmutador debe persistir el tema par.');
    return {
        ok: true,
        json: async () => ({
            ok: true,
            theme_runtime: {
                slug: 'nexo-foundation-dark',
                appearance: 'dark',
                browserColor: '#0C1422',
                attributes: {
                    'data-ds-v2': '1',
                    'data-ds-theme': 'nexo-foundation-dark',
                    'data-ds-appearance': 'dark'
                },
                variables: { '--color-primary': '#E8EEF8' },
                css: ':root { --ds-semantic-surface-canvas: #0C1422; }'
            }
        })
    };
};

window.CoreThemeRuntime.toggle(window.document.querySelector('[data-theme-toggle="1"]')).then((toggled) => {
    assert(toggled === true, 'El conmutador debe confirmar la aplicación del tema par.');
    assert(window.document.documentElement.dataset.dsTheme === 'nexo-foundation-dark', 'El conmutador debe aplicar el tema oscuro en vivo.');
    console.log('core_theme_runtime_test: OK');
    dom.window.close();
}).catch((error) => {
    console.error(error);
    process.exitCode = 1;
    dom.window.close();
});
