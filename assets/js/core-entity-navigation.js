(function () {
    const buildRouterUrl = (entity, id) => {
        const safeId = Number(id || 0);
        if (!safeId) return '';
        if (entity === 'client') return `router.php?view=cliente_ficha&id=${encodeURIComponent(String(safeId))}`;
        if (entity === 'prospect') return `router.php?view=prospecto_ficha&id=${encodeURIComponent(String(safeId))}`;
        return '';
    };

    const buildAdminUrl = (entity, id) => {
        const safeId = Number(id || 0);
        if (!safeId) return '';
        if (entity === 'client') return `admin.php?view=cliente_ficha&id=${encodeURIComponent(String(safeId))}`;
        if (entity === 'prospect') return `admin.php?view=prospecto_ficha&id=${encodeURIComponent(String(safeId))}`;
        return '';
    };

    window.crmOpenEntityDetail = function (entity, id, options) {
        const opts = options && typeof options === 'object' ? options : {};
        const target = typeof opts.target === 'string' && opts.target.trim() !== '' ? opts.target.trim() : '#main-content';
        const swap = typeof opts.swap === 'string' && opts.swap.trim() !== '' ? opts.swap.trim() : 'innerHTML';
        const routerUrl = buildRouterUrl(String(entity || '').toLowerCase(), id);
        if (routerUrl === '') return false;
        if (typeof window.crmOpenView === 'function') {
            return window.crmOpenView(routerUrl, { target, swap });
        }
        if (window.htmx && typeof window.htmx.ajax === 'function') {
            window.htmx.ajax('GET', routerUrl, { target, swap });
            return true;
        }
        const adminUrl = buildAdminUrl(String(entity || '').toLowerCase(), id);
        if (adminUrl !== '') {
            window.location.href = adminUrl;
            return true;
        }
        return false;
    };
})();
