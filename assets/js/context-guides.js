(function () {
    'use strict';

    const endpoint = String(window.CRM_CONTEXT_GUIDES_ENDPOINT || 'router.php?view=context_guides');
    let trigger = null;
    let indexPromise = null;

    const currentGuideId = function () {
        const params = new URLSearchParams(window.location.search);
        const section = String(params.get('section') || '').trim();
        return section || String(params.get('view') || '').trim();
    };

    const loadIndex = function () {
        if (!indexPromise) {
            indexPromise = fetch(endpoint, { credentials: 'same-origin' })
                .then(function (response) { return response.ok ? response.json() : { guides: {} }; })
                .catch(function () { return { guides: {} }; });
        }
        return indexPromise;
    };

    const loadDriver = function () {
        const api = window.driver && window.driver.js;
        if (api && typeof api.driver === 'function') {
            return Promise.resolve(api);
        }
        if (!window.CRMAssetLoader || typeof window.CRMAssetLoader.load !== 'function') {
            return Promise.resolve(null);
        }
        return window.CRMAssetLoader.load('driverjs').then(function () {
            const loadedApi = window.driver && window.driver.js;
            return loadedApi && typeof loadedApi.driver === 'function' ? loadedApi : null;
        });
    };

    // guide.mount es normalmente un único selector CSS. Cuando una misma guía
    // (mismo `view=`) sirve a más de un fragmento HTMX con estructuras
    // distintas -hoy clientes/prospectos, compartidos entre su lista y su
    // ficha- admite una lista separada por comas: a diferencia de un selector
    // CSS compuesto (que devuelve el primer match en orden de DOCUMENTO), aquí
    // el ORDEN DECLARADO manda y se usa el primer candidato que exista en el
    // fragmento cargado. Un selector sin comas se comporta igual que antes.
    const resolveMount = function (mountSelector) {
        const candidates = String(mountSelector).split(',');
        for (let i = 0; i < candidates.length; i += 1) {
            const selector = candidates[i].trim();
            if (selector === '') continue;
            const found = document.querySelector(selector);
            if (found instanceof HTMLElement) return found;
        }
        return null;
    };

    const refreshTrigger = function () {
        loadIndex().then(function (index) {
            const guide = (index && index.guides ? index.guides[currentGuideId()] : null);
            if (trigger instanceof HTMLElement) {
                trigger.closest('[data-context-guide-host="1"]')?.remove();
                trigger = null;
            }
            if (!guide || typeof guide.mount !== 'string') return;
            const mount = resolveMount(guide.mount);
            if (!(mount instanceof HTMLElement)) return;
            mount.classList.remove('hero-actions--empty');
            const host = document.createElement('div');
            host.dataset.contextGuideHost = '1';
            host.className = 'crm-context-guide-host';
            trigger = document.createElement('button');
            trigger.type = 'button';
            trigger.dataset.contextGuideTrigger = '1';
            // La forma (caja, radio, borde, fondo, foco) vive en `.core-icon-trigger`
            // (assets/css/theme-runtime-v2.css), compartida con el disparador de
            // Personalizar para que se lean como la misma pareja de controles.
            trigger.className = 'crm-context-guide-trigger core-icon-trigger';
            trigger.title = String(guide.title || 'Guía de esta pantalla');
            trigger.setAttribute('aria-label', String(guide.title || 'Guía de esta pantalla'));
            trigger.innerHTML = '<i data-core-icon="circle-help" class="w-4 h-4" aria-hidden="true"></i>';
            trigger.addEventListener('click', start);
            host.appendChild(trigger);
            mount.prepend(host);
        });
    };

    const start = function (requestedGuideId, options) {
        const guideId = typeof requestedGuideId === 'string' && requestedGuideId.trim() !== ''
            ? requestedGuideId.trim()
            : currentGuideId();
        const config = options && typeof options === 'object' ? options : {};
        loadDriver().then(function (api) {
            if (!api) return null;
            return loadIndex().then(function (index) {
                const entry = index && index.guides ? index.guides[guideId] : null;
                if (!entry) return;
                return fetch(endpoint + '&guide=' + encodeURIComponent(guideId), { credentials: 'same-origin' })
                    .then(function (response) { return response.ok ? response.json() : null; })
                    .then(function (guide) {
                        const steps = Array.isArray(guide && guide.steps) ? guide.steps.filter(function (step) {
                            const target = step && typeof step.target === 'string' ? document.querySelector(step.target) : null;
                            return target instanceof HTMLElement && target.getClientRects().length > 0;
                        }) : [];
                        if (steps.length === 0) return;
                        api.driver({
                            steps: steps.map(function (step) {
                                return {
                                    element: step.target,
                                    popover: {
                                        title: String(step.title || ''),
                                        description: String(step.text || ''),
                                        side: String(step.side || 'bottom'),
                                        align: 'start'
                                    }
                                };
                            }),
                            animate: true,
                            smoothScroll: true,
                            showProgress: true,
                            progressText: 'Paso {{current}} de {{total}}',
                            nextBtnText: 'Siguiente',
                            prevBtnText: 'Anterior',
                            doneBtnText: 'Finalizar',
                            overlayOpacity: 0.52,
                            stagePadding: 8,
                            stageRadius: 12,
                            popoverClass: 'crm-context-guide',
                            onDestroyed: function () {
                                if (typeof config.onDone === 'function') config.onDone();
                            }
                        }).drive();
                    });
            });
        }).catch(function (error) {
            console.error('[Context guides]', error);
        });
    };

    const open = function (guideId, options) {
        const config = options && typeof options === 'object' ? options : {};
        loadIndex().then(function (index) {
            const entry = index && index.guides ? index.guides[guideId] : null;
            if (!entry || typeof entry.router_url !== 'string' || entry.router_url === '') return;
            const launch = function () { start(guideId, config); };
            if (!window.htmx || typeof window.htmx.process !== 'function') {
                window.location.assign(entry.push_url || entry.router_url);
                return;
            }
            const link = document.createElement('a');
            link.href = entry.push_url || entry.router_url;
            link.setAttribute('hx-get', entry.router_url);
            link.setAttribute('hx-target', '#main-content');
            link.setAttribute('hx-swap', 'innerHTML');
            link.setAttribute('hx-push-url', entry.push_url || entry.router_url);
            link.hidden = true;
            document.body.appendChild(link);
            const onSettle = function (event) {
                if (event.detail && event.detail.target && event.detail.target.id !== 'main-content') return;
                document.body.removeEventListener('htmx:afterSettle', onSettle);
                link.remove();
                launch();
            };
            document.body.addEventListener('htmx:afterSettle', onSettle);
            window.htmx.process(link);
            link.click();
        });
    };

    document.addEventListener('DOMContentLoaded', refreshTrigger);
    document.body.addEventListener('htmx:afterSettle', refreshTrigger);
    window.addEventListener('popstate', function () { window.setTimeout(refreshTrigger, 0); });
    window.CRMContextGuides = { refresh: refreshTrigger, start: start, open: open };
})();
