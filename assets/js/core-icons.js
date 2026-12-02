(function () {
    var DEFAULT_ICON = 'circle';
    var ICON_SELECTOR = '[data-core-icon]';
    var mountScheduled = false;
    // El catálogo histórico del sidebar usa claves cortas (chart, calendar,
    // clients, ...), mientras Lucide espera nombres de iconos reales.
    // Normalizar aquí evita que un módulo antiguo rompa el montaje global.
    var ICON_ALIASES = {
        dashboard: 'layout-dashboard',
        chart: 'chart-column',
        clients: 'users',
        prospects: 'target',
        tasks: 'list-checks',
        calendar: 'calendar-days',
        modules: 'blocks',
        notes: 'sticky-note',
        briefcase: 'briefcase-business',
        file: 'file-text'
    };

    function safeAttr(value, fallback) {
        var raw = (value || '').toString().trim();
        return raw === '' ? fallback : raw;
    }

    function normalizeIconName(value) {
        var raw = safeAttr(value, DEFAULT_ICON).toLowerCase();
        return ICON_ALIASES[raw] || raw;
    }

    function renderPendingIcons() {
        mountScheduled = false;
        if (!window.lucide || typeof window.lucide.createIcons !== 'function') {
            return;
        }
        var nodes = document.querySelectorAll(ICON_SELECTOR);
        if (!nodes.length) {
            return;
        }
        nodes.forEach(function (node) {
            var name = normalizeIconName(node.getAttribute('data-core-icon'));
            node.setAttribute('data-lucide', name);
            if (!node.getAttribute('stroke-width')) {
                node.setAttribute('stroke-width', safeAttr(node.getAttribute('data-core-icon-stroke'), '1.9'));
            }
        });
        window.lucide.createIcons({ attrs: { 'stroke-linecap': 'round', 'stroke-linejoin': 'round' } });
    }

    function mount(root) {
        if (!window.lucide || typeof window.lucide.createIcons !== 'function') {
            return;
        }
        var scope = root instanceof HTMLElement ? root : document;
        if (!scope.querySelector(ICON_SELECTOR) || mountScheduled) {
            return;
        }
        mountScheduled = true;
        (window.requestAnimationFrame || window.setTimeout)(renderPendingIcons);
    }

    window.CoreIcons = {
        mount: mount
    };

    document.addEventListener('DOMContentLoaded', function () { mount(document); });
    // Este runtime se carga a veces de forma dinámica mientras el documento
    // todavía no tiene body (por ejemplo, durante un swap HTMX temprano).
    // El listener debe esperar a que exista para no convertir el montaje de
    // iconos en un error global.
    var bindAfterSwap = function () {
        if (!document.body || document.body.dataset.coreIconsBound === '1') {
            return;
        }
        document.body.dataset.coreIconsBound = '1';
        document.body.addEventListener('htmx:afterSwap', function (evt) { mount(evt && evt.target ? evt.target : document); });
    };
    bindAfterSwap();
    document.addEventListener('DOMContentLoaded', bindAfterSwap, { once: true });
})();
