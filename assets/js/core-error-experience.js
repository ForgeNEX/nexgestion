(function () {
    'use strict';

    if (window.__crmErrorExperienceBootstrapped) return;
    window.__crmErrorExperienceBootstrapped = true;

    function responseText(detail) {
        return String(detail && detail.xhr && detail.xhr.responseText ? detail.xhr.responseText : '');
    }

    function isRenderedError(detail) {
        return responseText(detail).indexOf('data-crm-error-root="1"') !== -1;
    }

    function jsonMessage(detail) {
        var raw = responseText(detail).trim();
        if (!raw || raw.charAt(0) !== '{') return '';
        try {
            var payload = JSON.parse(raw);
            return String(payload.message || payload.error || '').trim();
        } catch (_) {
            return '';
        }
    }

    if (!window.htmx || !document.body) return;

    document.body.addEventListener('htmx:beforeSwap', function (event) {
        var detail = event && event.detail ? event.detail : {};
        var xhr = detail.xhr || null;
        var status = xhr && typeof xhr.status === 'number' ? xhr.status : 0;
        if (status >= 400 && isRenderedError(detail)) {
            detail.shouldSwap = true;
            detail.isError = false;
        }
    });

    document.body.addEventListener('htmx:responseError', function (event) {
        var detail = event && event.detail ? event.detail : {};
        if (isRenderedError(detail)) return;
        var xhr = detail.xhr || null;
        var status = xhr && typeof xhr.status === 'number' ? xhr.status : 0;
        var message = jsonMessage(detail);
        if (typeof window.crmNotify === 'function') {
            window.crmNotify(message || (status >= 500 ? 'Error interno del servidor. Puedes reintentarlo o reportarlo.' : 'No se pudo completar la operación.'), 'error', 7500);
        }
    });
}());
