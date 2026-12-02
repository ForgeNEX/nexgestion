(function () {
    if (window.CRMAssetLoader) {
        return;
    }

    const assets = {
        echarts: { scripts: ['assets/vendor/echarts/echarts.min.js?v=610'] },
        corechatEditor: { scripts: ['assets/js/corechat-editor.bundle.js?v=2'] },
        filepond: {
            styles: [
                'assets/vendor/filepond/filepond.min.css?v=1',
                'assets/vendor/filepond/filepond-plugin-image-preview.min.css?v=1',
                'assets/css/core-filepond.css?v=1'
            ],
            scripts: [
                'assets/vendor/filepond/filepond.min.js?v=1',
                'assets/vendor/filepond/filepond-plugin-image-exif-orientation.min.js?v=1',
                'assets/vendor/filepond/filepond-plugin-file-validate-type.min.js?v=1',
                'assets/vendor/filepond/filepond-plugin-file-validate-size.min.js?v=1',
                'assets/vendor/filepond/filepond-plugin-image-preview.min.js?v=1'
            ]
        },
        flatpickr: {
            styles: ['assets/css/vendor/flatpickr/flatpickr.min.css?v=1'],
            scripts: [
                'assets/js/vendor/flatpickr/flatpickr.min.js?v=1',
                'assets/js/vendor/flatpickr/es.js?v=1'
            ]
        },
        tabulator: {
            styles: ['assets/vendor/tabulator/tabulator.min.css?v=1'],
            scripts: ['assets/vendor/tabulator/tabulator.min.js?v=1']
        },
        fullCalendar: {
            scripts: ['assets/js/fullcalendar.global.min.js?v=1']
        },
        gridstack: {
            styles: [
                'assets/vendor/gridstack/gridstack.min.css?v=1',
                'assets/vendor/gridstack/gridstack-cols-fallback.css?v=1'
            ],
            scripts: ['assets/vendor/gridstack/gridstack-all.js?v=1']
        },
        dashboardGrid: {
            scripts: ['assets/js/core-dashboard-grid.js?v=23']
        },
        editorjs: {
            scripts: [
                'assets/vendor/editorjs/editorjs.umd.js?v=1',
                'assets/vendor/editorjs/paragraph.umd.js?v=1',
                'assets/vendor/editorjs/header.umd.js?v=1',
                'assets/vendor/editorjs/list.umd.js?v=1',
                'assets/vendor/editorjs/checklist.umd.js?v=1',
                'assets/vendor/editorjs/quote.umd.js?v=1',
                'assets/vendor/editorjs/marker.umd.js?v=1',
                'assets/vendor/editorjs/underline.umd.js?v=1',
                'assets/vendor/editorjs/inline-code.umd.js?v=1'
            ]
        },
        geo: {
            styles: [
                'assets/vendor/leaflet/leaflet.css?v=1',
                'assets/css/core-geo.css?v=1'
            ],
            scripts: [
                'assets/vendor/leaflet/leaflet.js?v=1',
                'assets/js/core-geo.js?v=3'
            ]
        },
        qr: { scripts: ['assets/js/core-qr.bundle.js?v=1'] },
        three: { scripts: ['assets/js/core-three.js?v=1'] },
        motion: { scripts: ['assets/vendor/motion/motion.js?v=1'] },
        confetti: { scripts: ['assets/vendor/canvas-confetti/confetti.browser.js?v=1'] },
        imask: { scripts: ['assets/vendor/imask/imask.min.js?v=1'] },
        driverjs: {
            styles: ['assets/vendor/driverjs/driver.css?v=1'],
            scripts: ['assets/vendor/driverjs/driver.js?v=1']
        }
    };
    const pending = new Map();

    function versionedUrl(url) {
        const version = String(window.CRM_ASSET_VERSION || '').trim();
        if (!version) {
            return url;
        }
        return url + (url.indexOf('?') >= 0 ? '&' : '?') + 'build=' + encodeURIComponent(version);
    }

    function hasRuntime(name) {
        if (name === 'echarts') {
            return !!(window.echarts && typeof window.echarts.init === 'function');
        }
        if (name === 'corechatEditor') {
            return !!window.CoreChatEditor;
        }
        if (name === 'filepond') {
            return !!(window.FilePond && typeof window.FilePond.create === 'function');
        }
        if (name === 'flatpickr') {
            return typeof window.flatpickr === 'function'
                && !!(window.flatpickr.l10ns && window.flatpickr.l10ns.es);
        }
        if (name === 'tabulator') {
            return typeof window.Tabulator === 'function';
        }
        if (name === 'fullCalendar') {
            return !!(window.FullCalendar && typeof window.FullCalendar.Calendar === 'function');
        }
        if (name === 'gridstack') {
            return !!(window.GridStack && typeof window.GridStack.init === 'function');
        }
        if (name === 'dashboardGrid') {
            return !!(window.CoreDashboardGrid && Number(window.CoreDashboardGrid.version || 0) >= 23 && typeof window.CoreDashboardGrid.mount === 'function');
        }
        if (name === 'editorjs') {
            return typeof window.EditorJS === 'function';
        }
        if (name === 'geo') {
            return !!(window.L && typeof window.L.map === 'function' && window.CoreGeoMap);
        }
        if (name === 'qr') {
            return !!(window.CoreQr && typeof window.CoreQr.renderToCanvas === 'function');
        }
        if (name === 'three') {
            return !!(window.CoreThree && typeof window.CoreThree.load === 'function');
        }
        if (name === 'motion') {
            return !!(window.Motion && typeof window.Motion.animate === 'function');
        }
        if (name === 'confetti') {
            return typeof window.confetti === 'function';
        }
        if (name === 'imask') {
            return typeof window.IMask === 'function';
        }
        if (name === 'driverjs') {
            return !!(window.driver && window.driver.js && typeof window.driver.js.driver === 'function');
        }
        return false;
    }

    function assetPath(url) {
        try {
            return new URL(url, document.baseURI).pathname;
        } catch (_) {
            return String(url || '').split('?')[0];
        }
    }

    function findStyleLink(url) {
        const expectedPath = assetPath(url);
        return Array.from(document.querySelectorAll('link[rel~="stylesheet"]')).find(function (link) {
            return assetPath(link.href || link.getAttribute('href') || '') === expectedPath;
        }) || null;
    }

    function hasLoadedStyle(url) {
        const link = findStyleLink(url);
        return !!(link && link.sheet);
    }

    function hasAsset(name) {
        const asset = assets[name];
        return hasRuntime(name) && (!asset || (asset.styles || []).every(hasLoadedStyle));
    }

    function loadStyle(href) {
        href = versionedUrl(href);
        const existing = findStyleLink(href);
        if (existing && existing.sheet) {
            return Promise.resolve();
        }

        if (existing) {
            return new Promise(function (resolve, reject) {
                existing.addEventListener('load', resolve, { once: true });
                existing.addEventListener('error', function () {
                    reject(new Error('No se pudo cargar el estilo CRM: ' + href));
                }, { once: true });
            });
        }

        return new Promise(function (resolve, reject) {
            const link = document.createElement('link');
            link.rel = 'stylesheet';
            link.href = href;
            link.dataset.crmAssetStyle = href;
            link.onload = resolve;
            link.onerror = function () {
                link.remove();
                reject(new Error('No se pudo cargar el estilo CRM: ' + href));
            };
            document.head.appendChild(link);
        });
    }

    function loadScript(src, name) {
        src = versionedUrl(src);
        return new Promise(function (resolve, reject) {
            const script = document.createElement('script');
            script.src = src;
            script.async = true;
            script.dataset.crmAsset = name;
            script.onload = resolve;
            script.onerror = function () {
                script.remove();
                reject(new Error('No se pudo cargar el asset CRM: ' + src));
            };
            document.head.appendChild(script);
        });
    }

    function load(name) {
        if (hasAsset(name)) {
            return Promise.resolve();
        }
        if (pending.has(name)) {
            return pending.get(name);
        }
        const asset = assets[name];
        if (!asset) {
            return Promise.reject(new Error('Asset CRM desconocido: ' + name));
        }

        const promise = Promise.all((asset.styles || []).map(loadStyle))
            .then(function () {
                if (hasRuntime(name)) {
                    return;
                }
                return (asset.scripts || []).reduce(function (chain, src) {
                    return chain.then(function () {
                        // Algunas vistas cargan el bundle principal directamente.
                        // En ese caso solo falta el locale y no debemos descargar
                        // Flatpickr dos veces para poder cargar es.js.
                        if (name === 'flatpickr'
                            && src.indexOf('flatpickr.min.js') >= 0
                            && typeof window.flatpickr === 'function') {
                            return undefined;
                        }
                        return loadScript(src, name);
                    });
                }, Promise.resolve());
            })
            .then(function () {
                if (!hasAsset(name)) {
                    throw new Error('El asset CRM no expuso la API esperada: ' + name);
                }
            })
            .finally(function () {
            if (!hasAsset(name)) {
                pending.delete(name);
            }
        });

        pending.set(name, promise);
        return promise;
    }

    window.CRMAssetLoader = { load: load };
})();
