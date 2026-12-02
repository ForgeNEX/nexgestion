/* Interactive main-dashboard grid. Deliberately framework-free so fragments
 * loaded by HTMX keep the same behaviour as a full page render. */
(function () {
    'use strict';

    var BREAKPOINT_COLUMNS = { desktop: 12, tablet: 8, mobile: 1 };
    var BREAKPOINTS = ['desktop', 'tablet', 'mobile'];
    var MAX_GRID_ROWS = 100;
    // Revisiones de la política visual compartida. Se guarda junto al layout
    // para normalizar una vez composiciones antiguas, sin reordenar cada
    // ajuste manual que haga el usuario a partir de entonces.
    // v5 normaliza los resúmenes de KPI que una revisión anterior ya había
    // marcado como vigentes con una altura de tres celdas. Sin esta revisión,
    // el primer render compacto se sustituía al cargar por ese layout remoto.
    var GRID_POLICY_VERSION = 5;
    // Revisión independiente de la altura. A diferencia de GRID_POLICY_VERSION,
    // nunca reorganiza un layout manual: solo normaliza alturas que superan los
    // límites declarados por cada widget.
    // v3 revierte la revisión v2: el alto natural implícito dejó a ECharts
    // sin un contenedor medible y recortó KPI/gráficos. La altura por contenido
    // vuelve a ser una decisión explícita de cada widget.
    var HEIGHT_POLICY_VERSION = 3;

    function clamp(value, min, max) {
        return Math.max(min, Math.min(max, Number(value) || min));
    }

    function requestJson(url, options) {
        return fetch(url, options).then(function (response) {
            return response.json().catch(function () { return { ok: false, error: 'Respuesta inválida del servidor.' }; }).then(function (payload) {
                if (!response.ok && payload && payload.ok !== true) {
                    payload.error = payload.error || 'No se pudo completar la operación (' + response.status + ').';
                }
                return payload;
            });
        });
    }

    function pack(nodes, columns) {
        var x = 0;
        var y = 0;
        var rowHeight = 0;
        return nodes.map(function (node) {
            var next = Object.assign({}, node);
            next.w = clamp(next.w, 1, columns);
            next.h = clamp(next.h, 1, MAX_GRID_ROWS);
            if (x + next.w > columns) {
                x = 0;
                y += rowHeight || 1;
                rowHeight = 0;
            }
            next.x = x;
            next.y = y;
            x += next.w;
            rowHeight = Math.max(rowHeight, next.h);
            return next;
        });
    }

    function packByFactoryGroup(nodes, columns, stretchRows) {
        var hidden = [];
        var ordered = [];
        nodes.forEach(function (source, index) {
            var node = Object.assign({}, source, {
                w: clamp(source.w, 1, columns),
                h: clamp(source.h, 1, MAX_GRID_ROWS),
                _factoryOrder: index,
            });
            if (node.visible === false) hidden.push(node);
            else ordered.push(node);
        });
        // La composición de fábrica separa familias contractuales antes de
        // empaquetar. Así un KPI, un panel y un mount externo nunca comparten
        // una fila solo porque casualmente tengan la misma altura.
        ordered.sort(function (a, b) {
            return Number(a.factoryGroup || 0) - Number(b.factoryGroup || 0)
                || a.h - b.h || b.w - a.w || a._factoryOrder - b._factoryOrder;
        });

        var y = 0;
        var packed = [];
        var row = [];
        var used = 0;
        var rowHeight = 0;
        function flushRow() {
            if (!row.length) return;
            var remaining = Math.max(0, columns - used);
            if (stretchRows !== false) {
                for (var index = row.length - 1; index >= 0 && remaining > 0; index -= 1) {
                    var candidate = row[index];
                    var allowedWidths = Array.isArray(candidate.factoryWidths) ? candidate.factoryWidths : [];
                    var presetTarget = allowedWidths.filter(function (width) {
                        return width >= candidate.w && width - candidate.w <= remaining;
                    }).pop();
                    var gain = allowedWidths.length
                        ? (presetTarget !== undefined ? presetTarget - candidate.w : 0)
                        : Math.min(remaining, Math.max(0, Number(candidate.maxW || columns) - candidate.w));
                    candidate.w += gain;
                    remaining -= gain;
                }
            }
            var x = 0;
            row.forEach(function (node) {
                node.x = x;
                node.y = y;
                delete node._factoryOrder;
                x += node.w;
                packed.push(node);
            });
            y += rowHeight || 1;
            row = [];
            used = 0;
            rowHeight = 0;
        }
        ordered.forEach(function (node) {
            if (row.length && (Number(node.factoryGroup || 0) !== Number(row[0].factoryGroup || 0)
                || node.h !== rowHeight || used + node.w > columns)) flushRow();
            row.push(node);
            used += node.w;
            rowHeight = node.h;
        });
        flushRow();
        hidden.forEach(function (node) { delete node._factoryOrder; });
        return packed.concat(hidden);
    }

    function isLegacyLayout(layout, meta) {
        var storedColumns = Number(meta && meta.columns || 0);
        if (storedColumns > 0 && storedColumns <= 4) return true;
        var visible = layout.filter(function (node) { return node.visible !== false; });
        // The pre-GridStack serializer stored every widget at x=0. A GridStack
        // user can legitimately build a single-column composition too, so do
        // not mistake a versioned coordinate layout for its legacy predecessor.
        var layoutVersion = Number(meta && meta.layout_version || 1);
        return storedColumns === 0 && layoutVersion < 2 && visible.length > 2 && visible.every(function (node) { return Number(node.x || 0) === 0; });
    }

    function isVisibleByDefault(spec, breakpoint) {
        if (!spec || !spec.visible || typeof spec.visible !== 'object') return true;
        return spec.visible[breakpoint] !== false;
    }

    function refreshCharts(container) {
        window.requestAnimationFrame(function () {
            window.requestAnimationFrame(function () {
                try {
                    if (window.CRMECharts && typeof window.CRMECharts.destroyWithin === 'function' && typeof window.CRMECharts.autoMount === 'function') {
                        window.CRMECharts.destroyWithin(container);
                        window.CRMECharts.autoMount(container);
                    }
                } catch (_) {}
                try {
                    if (window.CRMECharts && typeof window.CRMECharts.resizeAll === 'function') {
                        window.CRMECharts.resizeAll();
                    }
                } catch (_) {}
                window.dispatchEvent(new Event('resize'));
            });
        });
    }

    function widgetKind(item) {
        var article = item && item.querySelector('[data-layout-item]');
        if (!article) return 'module';
        var declared = String(article.getAttribute('data-ds-widget-kind') || '').trim().toLowerCase();
        if (declared && declared !== 'module') {
            // Los resúmenes de KPI suelen ser un único item que contiene
            // varias tarjetas. No deben heredar la altura de una tarjeta.
            var children = Array.prototype.slice.call(article.children || []);
            var hasKpiGrid = children.some(function (child) {
                return child.classList && child.classList.contains('grid') && child.children.length >= 3;
            });
            return declared === 'kpi' && hasKpiGrid ? 'kpi_group' : declared;
        }
        var directChildren = Array.prototype.slice.call(article.children || []);
        var hasGridOfCards = directChildren.some(function (child) {
            return child.classList && child.classList.contains('grid') && child.children.length >= 3;
        });
        if (hasGridOfCards) return 'kpi_group';
        if (article.querySelector('[data-crm-chart]')) return 'chart';
        if (article.querySelector('table')) return 'table';
        return 'module';
    }

    function breakpointValue(spec, key, breakpoint, fallback) {
        var byBreakpoint = spec && spec[key + 'ByBreakpoint'];
        if (byBreakpoint && typeof byBreakpoint === 'object' && byBreakpoint[breakpoint] !== undefined) {
            return Number(byBreakpoint[breakpoint]);
        }
        return Number(spec && spec[key] !== undefined ? spec[key] : fallback);
    }

    function heightLimits(spec, breakpoint) {
        var minH = clamp(breakpointValue(spec, 'minH', breakpoint, 1), 1, MAX_GRID_ROWS);
        // Ocho filas es el máximo seguro para un widget nuevo. Las superficies
        // que necesiten más deben declararlo expresamente en su contrato.
        var maxH = clamp(breakpointValue(spec, 'maxH', breakpoint, 8), minH, MAX_GRID_ROWS);
        return { minH: minH, maxH: maxH };
    }

    function widthPresets(spec, breakpoint, columns) {
        var configured = spec && spec.widthPresetsByBreakpoint && spec.widthPresetsByBreakpoint[breakpoint];
        var source = Array.isArray(configured) ? configured : (spec && spec.widthPresets);
        return (Array.isArray(source) ? source : [])
            .map(function (value) { return clamp(value, 1, columns); })
            .filter(function (value, index, values) { return values.indexOf(value) === index; })
            .sort(function (a, b) { return a - b; });
    }

    function widthLimits(spec, breakpoint, columns) {
        var presets = widthPresets(spec, breakpoint, columns);
        if (presets.length) return { minW: presets[0], maxW: presets[presets.length - 1], presets: presets };
        if (breakpoint === 'mobile') return { minW: 1, maxW: 1, presets: [1] };
        return {
            minW: clamp(breakpointValue(spec, 'minW', breakpoint, 1), 1, columns),
            maxW: clamp(breakpointValue(spec, 'maxW', breakpoint, columns), 1, columns),
            presets: [],
        };
    }

    function widgetSizingPolicy(spec) {
        // GridStack necesita una altura estable para gráficos y paneles. El
        // contenido natural es opt-in porque su medición asíncrona no es una
        // fuente de tamaño fiable para todos los renderizadores.
        var contentSized = !!spec && (spec.heightMode === 'content' || spec.sizeToContent === true);
        return {
            contentSized: contentSized,
            // Un widget cuyo alto lo gobierna su contenido no puede aceptar a
            // la vez un alto manual: ambas fuentes de verdad se contradirían.
            resizable: !contentSized && (!spec || spec.resizable !== false),
        };
    }

    function policyHeight(id, spec, item, breakpoint) {
        var limits = heightLimits(spec, breakpoint);
        var current = clamp(breakpointValue(spec, 'h', breakpoint, 4), limits.minH, limits.maxH);
        var kind = widgetKind(item);
        if (kind === 'kpi') return clamp(2, limits.minH, limits.maxH);
        // Un grupo de KPI no tiene una altura universal: una fila de cinco
        // tarjetas necesita dos unidades, mientras que una composición en
        // dos filas necesita más. La vista conoce ese contenido y lo declara
        // en `h`; forzarlo aquí a 3 creaba una fila vacía bajo el resumen.
        if (kind === 'kpi_group') return current;
        if (kind === 'chart' || kind === 'table' || kind === 'list') return clamp(Math.max(5, current), limits.minH, limits.maxH);
        return current;
    }

    function resizeCharts(container) {
        window.requestAnimationFrame(function () {
            try {
                if (window.CRMECharts && typeof window.CRMECharts.resizeAll === 'function') {
                    window.CRMECharts.resizeAll();
                }
            } catch (_) {}
            window.dispatchEvent(new Event('resize'));
        });
    }

    function resolveThemeGridGap(container, options) {
        var explicit = options && options.margin;
        if (explicit !== undefined && explicit !== null && String(explicit).trim() !== '') {
            var configured = Number(explicit);
            if (Number.isFinite(configured) && configured >= 0) return Math.min(configured, 48);
        }
        try {
            var themed = Number.parseFloat(window.getComputedStyle(container).getPropertyValue('--ds-component-dashboardgrid-gap'));
            if (Number.isFinite(themed) && themed >= 0) return Math.min(themed, 48);
        } catch (_) {}
        return 2;
    }

    // El editor de selección se busca globalmente por compatibilidad. Una
    // superficie con capacidad fija (mini dashboard de área) puede convivir con
    // otro editor en la misma página — por ejemplo embebida en Espacios — y
    // declara el suyo con `editorId`/`editor` para no capturar el ajeno.
    function resolveSelectionEditor(options) {
        var declared = options && (options.editor || options.editorId);
        if (declared && typeof declared === 'object' && typeof declared.querySelector === 'function') return declared;
        var editorId = String(declared || '').trim();
        if (editorId !== '') return document.getElementById(editorId);
        return document.querySelector('[data-core-dashboard-grid-editor="1"]');
    }

    // Menús compactos dentro de un widget: el runtime centraliza el cierre por
    // clic fuera/Escape y su cleanup junto al montaje del Dashboard. El dominio
    // sólo declara trigger, panel y, opcionalmente, campos restablecibles.
    function mountWidgetMenus(container) {
        if (!container) return function () {};
        var openMenu = null;
        var openTrigger = null;

        function closeMenu(restoreFocus) {
            if (!openMenu) return;
            var panel = openMenu.querySelector('[data-dashboard-widget-menu-panel]');
            if (panel) panel.hidden = true;
            if (openTrigger) openTrigger.setAttribute('aria-expanded', 'false');
            var trigger = openTrigger;
            openMenu = null;
            openTrigger = null;
            if (restoreFocus && trigger && typeof trigger.focus === 'function') trigger.focus();
        }

        function openMenuFor(menu, trigger) {
            if (!menu || !trigger) return;
            if (openMenu === menu) {
                closeMenu(false);
                return;
            }
            closeMenu(false);
            var panel = menu.querySelector('[data-dashboard-widget-menu-panel]');
            if (!panel) return;
            panel.hidden = false;
            trigger.setAttribute('aria-expanded', 'true');
            openMenu = menu;
            openTrigger = trigger;
        }

        function onContainerClick(event) {
            var target = event.target instanceof Element ? event.target : null;
            if (!target) return;
            var trigger = target.closest('[data-dashboard-widget-menu-trigger]');
            if (trigger && container.contains(trigger)) {
                event.preventDefault();
                openMenuFor(trigger.closest('[data-dashboard-widget-menu]'), trigger);
                return;
            }
            var clear = target.closest('[data-dashboard-widget-menu-clear]');
            if (!clear || !container.contains(clear)) return;
            var menu = clear.closest('[data-dashboard-widget-menu]');
            if (!menu) return;
            menu.querySelectorAll('[data-dashboard-widget-menu-field]').forEach(function (field) {
                if (field.tagName === 'SELECT') {
                    var defaultOption = Array.prototype.slice.call(field.options || []).find(function (option) { return option.defaultSelected; });
                    field.value = defaultOption ? defaultOption.value : (field.options[0] ? field.options[0].value : '');
                } else {
                    field.value = field.defaultValue;
                }
                field.dispatchEvent(new Event('change', { bubbles: true }));
            });
            closeMenu(false);
        }

        function onDocumentPointerDown(event) {
            var target = event.target instanceof Element ? event.target : null;
            if (!openMenu || (target && openMenu.contains(target))) return;
            closeMenu(false);
        }

        function onDocumentKeyDown(event) {
            if (event.key !== 'Escape' || !openMenu) return;
            event.preventDefault();
            closeMenu(true);
        }

        container.addEventListener('click', onContainerClick);
        if (typeof document.addEventListener === 'function') {
            document.addEventListener('pointerdown', onDocumentPointerDown);
            document.addEventListener('keydown', onDocumentKeyDown);
        }
        return function () {
            closeMenu(false);
            container.removeEventListener('click', onContainerClick);
            if (typeof document.removeEventListener === 'function') {
                document.removeEventListener('pointerdown', onDocumentPointerDown);
                document.removeEventListener('keydown', onDocumentKeyDown);
            }
        };
    }

    // Selection mode keeps CoreDashboardGrid's catalog and persistence
    // boundary without mounting GridStack. The browser owns responsive flow;
    // users only decide which declared blocks are visible.
    function mountSelection(options) {
        var container = document.getElementById(options.containerId);
        var editor = resolveSelectionEditor(options);
        if (!container || container.dataset.coreDashboardGridMounted === '1') return null;
        container.dataset.coreDashboardGridMounted = '1';

        var toggle = editor && editor.querySelector('[data-dashboard-grid-toggle="1"]');
        var panel = editor && editor.querySelector('[data-dashboard-grid-panel="1"]');
        var close = editor && editor.querySelector('[data-dashboard-grid-close="1"]');
        var showAll = editor && editor.querySelector('[data-dashboard-grid-show-all="1"]');
        var widgetList = editor && editor.querySelector('[data-dashboard-grid-widgets="1"]');
        var status = editor && editor.querySelector('[data-dashboard-grid-status="1"]');
        var articles = Array.prototype.slice.call(container.querySelectorAll('[data-layout-item]'));
        var editControls = new Map();
        var destroyed = false;
        var editing = false;
        var saveSequence = 0;
        var saveChain = Promise.resolve();
        var resizeFrame = null;
        var panelOrigin = panel && panel.parentElement;
        var panelNextSibling = panel && panel.nextSibling;
        var panelOriginalStyle = panel && panel.getAttribute('style');
        // `capacity` fija el número de slots reemplazables. 0 o ausente conserva
        // el modo abierto original: mostrar/ocultar sin tope. Con capacidad,
        // `defaultVisibleIds` deja de ser un conjunto y pasa a ser el orden de
        // slots; `replaceOnly` sustituye «quitar» por «reemplazar».
        var capacity = Math.max(0, Math.trunc(Number(options.capacity || 0)) || 0);
        var replaceOnly = capacity > 0 && options.replaceOnly === true;
        // El catálogo abierto puede ofrecer intercambio además de quitar. Es
        // opt-in para no cambiar el flujo de las superficies existentes.
        var allowReplace = !replaceOnly && options.allowReplace === true;
        var pendingSlot = null;
        var showAllOriginallyHidden = showAll ? showAll.hidden : false;
        var destroyWidgetMenus = mountWidgetMenus(container);

        function articleById(id) {
            var wanted = String(id || '').trim();
            if (wanted === '') return null;
            for (var index = 0; index < articles.length; index += 1) {
                if (articleId(articles[index]) === wanted) return articles[index];
            }
            return null;
        }

        function syncArticleOrder() {
            if (capacity <= 0) return;
            articles = Array.prototype.slice.call(container.querySelectorAll('[data-layout-item]'));
        }

        // Coloca los slots declarados al frente del contenedor en el orden
        // pedido. El SSR ya emite ese orden, así que en el montaje normal esto
        // es idempotente; sólo corrige un payload heredado desordenado.
        function applySlotOrder(ids) {
            var slots = [];
            (Array.isArray(ids) ? ids : []).forEach(function (id) {
                if (slots.length >= capacity) return;
                var article = articleById(id);
                if (article && slots.indexOf(article) < 0) slots.push(article);
            });
            for (var index = slots.length - 1; index >= 0; index -= 1) {
                var article = slots[index];
                var parent = article.parentElement;
                if (!parent) continue;
                var anchor = slots[index + 1];
                if (anchor && anchor.parentElement === parent) parent.insertBefore(article, anchor);
                else if (parent.children[0] && parent.children[0] !== article) parent.insertBefore(article, parent.children[0]);
            }
            articles.forEach(function (article) { article.hidden = slots.indexOf(article) < 0; });
            syncArticleOrder();
        }

        if (Array.isArray(options.defaultVisibleIds)) {
            if (capacity > 0) {
                applySlotOrder(options.defaultVisibleIds);
            } else {
                articles.forEach(function (article) {
                    article.hidden = options.defaultVisibleIds.indexOf(articleId(article)) < 0;
                });
            }
        }

        function setStatus(message, isError) {
            if (!status) return;
            status.textContent = message || '';
            status.classList.toggle('text-red-600', !!isError);
            status.classList.toggle('text-secondary', !isError);
        }

        function positionPanel() {
            if (!panel || panel.classList.contains('hidden')) return;
            panel.style.right = '16px';
            panel.style.left = 'auto';
            // La cabecera del shell mide --nxg-topbar-height (Theme V2). El panel
            // se portaliza a body, donde la variable sigue resolviéndose desde
            // :root, así que la posición deriva del token y no de un literal.
            panel.style.top = 'calc(var(--nxg-topbar-height, 44px) + 1rem)';
        }

        function restoreEditorPanel() {
            if (!panel || !panelOrigin) return;
            panel.classList.add('hidden');
            panel.removeAttribute('data-dashboard-grid-panel-portal');
            if (panelOriginalStyle === null) panel.removeAttribute('style');
            else panel.setAttribute('style', panelOriginalStyle);
            if (panelNextSibling && panelNextSibling.parentNode === panelOrigin) panelOrigin.insertBefore(panel, panelNextSibling);
            else panelOrigin.appendChild(panel);
        }

        function articleId(article) {
            return String(article && article.getAttribute('data-layout-item') || '').trim();
        }

        function visibleIds() {
            return articles.filter(function (article) { return !article.hidden; }).map(articleId);
        }

        function balanceKpiTail() {
            // Con capacidad fija la fila nunca queda incompleta: los slots son
            // siempre `capacity` y el grid CSS ya reparte el ancho.
            if (capacity > 0) return;
            var viewportWidth = Number(window.innerWidth || 0);
            var columns = viewportWidth >= 1280 ? 4 : (viewportWidth >= 1024 ? 3 : (viewportWidth >= 640 ? 2 : 1));
            var kpis = articles.filter(function (article) {
                article.removeAttribute('data-dashboard-kpi-tail');
                return !article.hidden && article.getAttribute('data-ds-layout-profile') === 'kpi';
            });
            var remainder = kpis.length % columns;
            if (!remainder) return;
            kpis.slice(-remainder).forEach(function (article) {
                article.setAttribute('data-dashboard-kpi-tail', String(remainder));
            });
        }

        function labelFor(article) {
            var id = articleId(article);
            return String((options.labels || {})[id] || id);
        }

        function freeSlots() {
            if (capacity <= 0) return -1;
            return Math.max(0, capacity - visibleIds().length);
        }

        function listNotice(message) {
            var empty = document.createElement('li');
            empty.className = 'rounded-lg border border-secondary/10 bg-neutral/20 px-3 py-3 text-xs text-secondary';
            empty.textContent = message;
            widgetList.appendChild(empty);
        }

        // Un reemplazo debe ser atómico: el candidato entra en la posición DOM
        // del slot y el bloque saliente se oculta en la misma tarea, de forma
        // que nunca se observan tres ni cinco bloques y sólo se persiste una vez.
        function replaceSlot(slot, candidate) {
            if (destroyed || !slot || !candidate || slot === candidate || slot.hidden || !candidate.hidden) return;
            var parent = slot.parentElement;
            if (parent) parent.insertBefore(candidate, slot);
            candidate.hidden = false;
            slot.hidden = true;
            pendingSlot = null;
            syncArticleOrder();
            renderWidgetList();
            persistVisibility();
        }

        function occupyFreeSlot(article) {
            if (destroyed || !article || !article.hidden) return;
            if (capacity > 0 && freeSlots() <= 0) return;
            article.hidden = false;
            pendingSlot = null;
            syncArticleOrder();
            balanceKpiTail();
            renderWidgetList();
            persistVisibility();
        }

        function renderWidgetList() {
            if (!widgetList) return;
            widgetList.innerHTML = '';
            var hiddenArticles = articles.filter(function (article) { return article.hidden; });
            if (pendingSlot && (pendingSlot.hidden || articles.indexOf(pendingSlot) < 0)) pendingSlot = null;
            if (!hiddenArticles.length) {
                listNotice(replaceOnly
                    ? 'No quedan bloques alternativos en el catálogo.'
                    : 'Todos los bloques están visibles.');
                return;
            }
            // Con `replaceOnly` y todos los slots ocupados no existe «Añadir»:
            // el catálogo oculto sólo se ofrece como destino de un reemplazo.
            if (replaceOnly && !pendingSlot && freeSlots() === 0) {
                listNotice('Elige el bloque que quieres cambiar con el control ⇄ de cada tarjeta.');
                return;
            }
            if ((replaceOnly || allowReplace) && pendingSlot) listNotice('Sustituye «' + labelFor(pendingSlot) + '» por:');
            var slot = pendingSlot;
            hiddenArticles.forEach(function (article) {
                var row = document.createElement('li');
                row.className = 'flex items-center justify-between gap-3 rounded-lg border border-secondary/10 bg-neutral/20 px-3 py-2';
                var label = document.createElement('span');
                label.className = 'min-w-0 text-xs text-primary';
                label.textContent = labelFor(article);
                var add = document.createElement('button');
                add.type = 'button';
                add.className = 'shrink-0 rounded-md border border-secondary/20 px-3 py-1.5 text-xs font-semibold text-primary hover:border-tertiary/40';
                add.textContent = slot ? 'Cambiar' : 'Añadir';
                add.addEventListener('click', function () {
                    if (slot) replaceSlot(slot, article);
                    else occupyFreeSlot(article);
                }, { once: true });
                row.appendChild(label);
                row.appendChild(add);
                widgetList.appendChild(row);
            });
        }

        function serializedVisibility() {
            var visible = visibleIds();
            var hiddenSequence = 0;
            return articles.map(function (article, index) {
                var id = articleId(article);
                var isKpi = article.getAttribute('data-ds-layout-profile') === 'kpi';
                var isExternal = article.getAttribute('data-ds-layout-profile') === 'external';
                var slotIndex = visible.indexOf(id);
                // `sanitizeLayoutItems` sólo conserva widget_id/x/y/w/h/span/visible,
                // así que `y` es el índice de slot: 0..capacity-1 para lo visible y
                // capacity+n para el catálogo oculto. `w`/`h` se mantienen por
                // compatibilidad con los layouts ya persistidos.
                return {
                    widget_id: id,
                    x: 0,
                    y: capacity > 0
                        ? (slotIndex >= 0 ? slotIndex : capacity + (hiddenSequence++))
                        : index,
                    w: isExternal ? 12 : (isKpi ? 3 : 6),
                    h: 1,
                    visible: slotIndex >= 0,
                };
            });
        }

        function persistVisibility() {
            if (destroyed) return Promise.resolve(false);
            var sequence = ++saveSequence;
            var layout = serializedVisibility();
            setStatus('Guardando…');
            saveChain = saveChain.catch(function () { return false; }).then(function () {
                return requestJson('router.php?view=layout&action=save', {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: {
                        'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
                        'HX-Request': 'true',
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    body: new URLSearchParams({
                        scope: options.scope,
                        scope_entity_id: String(Math.max(0, Number(options.scopeEntityId || 0))),
                        breakpoint: 'desktop',
                        layout: JSON.stringify(layout),
                        meta: JSON.stringify({ columns: 12, layout_version: Number(options.layoutVersion || 1) }),
                    }),
                });
            }).then(function (response) {
                if (!response || response.ok === false) throw new Error((response && response.error) || 'No se pudo guardar la selección.');
                if (!destroyed && sequence === saveSequence) setStatus('Guardado.');
                return true;
            }).catch(function (error) {
                if (!destroyed && sequence === saveSequence) setStatus(error && error.message ? error.message : 'No se pudo guardar.', true);
                return false;
            });
            return saveChain;
        }

        function setEditMode(enabled) {
            editing = !!enabled;
            container.classList.toggle('core-dashboard-selection--editing', editing);
            editControls.forEach(function (buttons) {
                buttons.forEach(function (button) {
                    button.hidden = !editing;
                    button.disabled = !editing;
                });
            });
        }

        function openEditor() {
            if (destroyed || !panel || !panel.isConnected) return;
            panel.classList.remove('hidden');
            setEditMode(true);
            renderWidgetList();
            positionPanel();
        }

        function closeEditor() {
            if (panel) panel.classList.add('hidden');
            pendingSlot = null;
            setEditMode(false);
        }

        function toggleEditor() {
            if (panel && !panel.classList.contains('hidden')) closeEditor();
            else {
                pendingSlot = null;
                openEditor();
            }
        }

        articles.forEach(function (article) {
            var controls = [];
            var openReplace = function (event) {
                event.preventDefault();
                event.stopPropagation();
                pendingSlot = article;
                openEditor();
            };
            if (!replaceOnly) {
                var remove = document.createElement('button');
                remove.type = 'button';
                remove.className = 'core-dashboard-selection__remove';
                remove.setAttribute('aria-label', 'Quitar ' + labelFor(article));
                remove.textContent = '×';
                remove.hidden = true;
                remove.disabled = true;
                remove.addEventListener('click', function (event) {
                    event.preventDefault();
                    event.stopPropagation();
                    pendingSlot = null;
                    article.hidden = true;
                    balanceKpiTail();
                    renderWidgetList();
                    persistVisibility();
                });
                article.appendChild(remove);
                controls.push(remove);
            }
            if (replaceOnly || allowReplace) {
                var replace = document.createElement('button');
                replace.type = 'button';
                replace.className = 'core-dashboard-selection__replace' + (replaceOnly ? ' core-dashboard-selection__replace--only' : '');
                replace.setAttribute('aria-label', 'Cambiar ' + labelFor(article));
                replace.textContent = replaceOnly ? '⇄' : 'Cambiar';
                replace.hidden = true;
                replace.disabled = true;
                replace.addEventListener('click', openReplace);
                article.appendChild(replace);
                controls.push(replace);
            }
            if (controls.length) {
                editControls.set(article, controls);
            }
        });

        if (panel && panel.parentElement !== document.body) {
            panel.dataset.dashboardGridPanelPortal = '1';
            panel.style.zIndex = '10000';
            document.body.appendChild(panel);
        }

        var showAllHandler = function () {
            articles.forEach(function (article) { article.hidden = false; });
            balanceKpiTail();
            renderWidgetList();
            persistVisibility();
        };
        var resizeHandler = function () {
            if (resizeFrame !== null) window.cancelAnimationFrame(resizeFrame);
            resizeFrame = window.requestAnimationFrame(function () {
                resizeFrame = null;
                balanceKpiTail();
                resizeCharts(container);
            });
        };
        toggle && toggle.addEventListener('click', toggleEditor);
        close && close.addEventListener('click', closeEditor);
        // «Mostrar todos» contradice un tope fijo de slots: se retira en vez de
        // dejar una acción capaz de superar la capacidad.
        if (showAll && replaceOnly) showAll.hidden = true;
        else if (showAll) showAll.addEventListener('click', showAllHandler);
        window.addEventListener('resize', resizeHandler);

        function destroy() {
            if (destroyed) return;
            destroyed = true;
            saveSequence += 1;
            closeEditor();
            toggle && toggle.removeEventListener('click', toggleEditor);
            close && close.removeEventListener('click', closeEditor);
            if (showAll && replaceOnly) showAll.hidden = showAllOriginallyHidden;
            else if (showAll) showAll.removeEventListener('click', showAllHandler);
            window.removeEventListener('resize', resizeHandler);
            if (resizeFrame !== null) window.cancelAnimationFrame(resizeFrame);
            destroyWidgetMenus();
            editControls.forEach(function (buttons) {
                buttons.forEach(function (button) {
                    button.remove();
                });
            });
            editControls.clear();
            restoreEditorPanel();
            container.dataset.coreDashboardGridMounted = '';
            delete container.dataset.layoutReady;
            var instances = window.__coreDashboardGridInstances;
            if (Array.isArray(instances)) {
                var index = instances.indexOf(destroy);
                if (index >= 0) instances.splice(index, 1);
            }
        }

        destroy.container = container;
        if (!Array.isArray(window.__coreDashboardGridInstances)) window.__coreDashboardGridInstances = [];
        window.__coreDashboardGridInstances.push(destroy);
        if (!window.__coreDashboardGridBeforeSwapBound) {
            window.__coreDashboardGridBeforeSwapBound = true;
            var destroyInstancesInside = function (target) {
                if (!target || typeof target.contains !== 'function') return;
                (window.__coreDashboardGridInstances || []).slice().forEach(function (instanceDestroy) {
                    var instanceContainer = instanceDestroy && instanceDestroy.container;
                    if (target.id === 'main-content' || (instanceContainer && target.contains(instanceContainer))) instanceDestroy();
                });
            };
            document.addEventListener('htmx:beforeSwap', function (event) { destroyInstancesInside(event && event.target); });
            document.addEventListener('htmx:beforeCleanupElement', function (event) { destroyInstancesInside(event && event.target); });
        }

        balanceKpiTail();
        renderWidgetList();
        container.dataset.layoutReady = '1';
        resizeCharts(container);
        container.dispatchEvent(new CustomEvent('crm:layout-ready', { detail: { scope: options.scope, mode: 'selection', capacity: capacity } }));
        return { destroy: destroy, ready: Promise.resolve(true) };
    }

    function mount(options) {
        var container = document.getElementById(options.containerId);
        var editor = document.querySelector('[data-core-dashboard-grid-editor="1"]');
        if (!container || !window.GridStack || container.dataset.coreDashboardGridMounted === '1') return null;
        container.dataset.coreDashboardGridMounted = '1';

        var toggle = editor && editor.querySelector('[data-dashboard-grid-toggle="1"]');
        var panel = editor && editor.querySelector('[data-dashboard-grid-panel="1"]');
        var close = editor && editor.querySelector('[data-dashboard-grid-close="1"]');
        var breakpointSelect = editor && editor.querySelector('[data-dashboard-grid-breakpoint="1"]');
        var saveButton = editor && editor.querySelector('[data-dashboard-grid-save="1"]');
        var compactButton = editor && editor.querySelector('[data-dashboard-grid-compact="1"]');
        var resetButton = editor && editor.querySelector('[data-dashboard-grid-reset="1"]');
        var resetConfirm = editor && editor.querySelector('[data-dashboard-grid-reset-confirm="1"]');
        var resetCancelButton = editor && editor.querySelector('[data-dashboard-grid-reset-cancel="1"]');
        var resetConfirmButton = editor && editor.querySelector('[data-dashboard-grid-reset-confirm-action="1"]');
        var widgetList = editor && editor.querySelector('[data-dashboard-grid-widgets="1"]');
        var status = editor && editor.querySelector('[data-dashboard-grid-status="1"]');
        var hiddenBin = document.createDocumentFragment();
        var wrappers = new Map();
        var layouts = {};
        var scopeEntityId = Math.max(0, Number(options.scopeEntityId || 0));
        var activeBreakpoint = BREAKPOINTS.indexOf(options.initialBreakpoint) >= 0 ? options.initialBreakpoint : 'desktop';
        var grid = null;
        var gridGap = resolveThemeGridGap(container, options);
        var editMode = false;
        var saveTimer = null;
        var contentFitFrame = null;
        var pendingContentFits = new Set();
        var contentFitAnchors = new Map();
        var contentResizeObserver = null;
        var destroyed = false;
        var layoutLoadSequence = 0;
        var resizeHandler = null;
        var originalContainerClassName = container.className;
        var originalContainerStyle = container.getAttribute('style');
        var originalArticles = Array.prototype.slice.call(container.querySelectorAll(':scope > [data-layout-item]'));
        var originalArticleState = new Map(originalArticles.map(function (article) {
            return [article, { className: article.className, style: article.getAttribute('style') }];
        }));
        var panelOrigin = panel && panel.parentElement;
        var panelNextSibling = panel && panel.nextSibling;
        var panelOriginalStyle = panel && panel.getAttribute('style');

        function restoreEditorPanel() {
            if (!panel || !panelOrigin) return;
            // El panel vive temporalmente en body para escapar del stacking
            // context de GridStack. Antes de un swap debe volver al fragmento:
            // HTMX puede guardar ese fragmento como snapshot de historial.
            panel.classList.add('hidden');
            panel.removeAttribute('data-dashboard-grid-panel-portal');
            if (panelOriginalStyle === null) panel.removeAttribute('style');
            else panel.setAttribute('style', panelOriginalStyle);
            if (panelNextSibling && panelNextSibling.parentNode === panelOrigin) panelOrigin.insertBefore(panel, panelNextSibling);
            else panelOrigin.appendChild(panel);
        }

        function restoreOriginalMarkup() {
            originalArticles.forEach(function (article) {
                var state = originalArticleState.get(article);
                if (!state) return;
                article.className = state.className;
                if (state.style === null) article.removeAttribute('style');
                else article.setAttribute('style', state.style);
                container.appendChild(article);
            });
            Array.prototype.slice.call(container.querySelectorAll(':scope > .grid-stack-item')).forEach(function (item) {
                item.remove();
            });
            container.className = originalContainerClassName;
            if (originalContainerStyle === null) container.removeAttribute('style');
            else container.setAttribute('style', originalContainerStyle);
            restoreEditorPanel();
        }

        function releaseMountMarker() {
            // El marcador se escribe antes de inicializar GridStack para
            // evitar carreras. Si una librería o un widget falla de forma
            // síncrona durante ese arranque, no debe dejar el contenedor
            // bloqueado para los reintentos posteriores.
            if (container.dataset.coreDashboardGridMounted === '1') {
                delete container.dataset.coreDashboardGridMounted;
            }
        }

        try {
            // Inicializar antes de sustituir los artículos por wrappers hace
            // que un fallo síncrono deje el DOM original disponible para un
            // reintento. Los artículos normales no son nodos GridStack y el
            // primer render los incorpora explícitamente más abajo.
            grid = window.GridStack.init({
                column: 12, cellHeight: Number(options.cellHeight || 72), margin: gridGap, float: false, animate: false,
                disableOneColumnMode: true, disableDrag: true, disableResize: true,
                draggable: { handle: '.core-dashboard-grid__content' },
                resizable: { handles: String(options.resizeHandles || 'se') },
            }, container);
            if (!grid || typeof grid.on !== 'function') {
                throw new Error('GridStack no devolvió una instancia válida.');
            }
        } catch (error) {
            releaseMountMarker();
            throw error;
        }

        // The dashboard animation and GridStack both create stacking contexts.
        // Portal the editor panel to the document root so it is never painted
        // below a widget while the user is editing.
        if (panel && panel.parentElement !== document.body) {
            document.querySelectorAll('[data-dashboard-grid-panel-portal="1"]').forEach(function (stalePanel) {
                stalePanel.remove();
            });
            panel.dataset.dashboardGridPanelPortal = '1';
            panel.style.zIndex = '10000';
            document.body.appendChild(panel);
        }

        try {
            originalArticles.forEach(function (article) {
                var id = String(article.getAttribute('data-layout-item') || '').trim();
                if (!id) return;
                var item = document.createElement('div');
                item.className = 'grid-stack-item';
                item.setAttribute('gs-id', id);
                item.dataset.gsId = id;
                var content = document.createElement('div');
                content.className = 'grid-stack-item-content core-dashboard-grid__content';
                // Algunos perfiles 360 conservaban `hidden` en la raíz de sus
                // bloques porque el serializador anterior manejaba la visibilidad con CSS.
                // Desde aquí la única fuente de verdad es `node.visible`: dejar
                // esa clase activa hacía que GridStack reservara un hueco vacío.
                article.classList.remove('hidden');
                article.classList.add('core-dashboard-grid__widget');
                var sizing = widgetSizingPolicy((options.widgets || {})[id] || {});
                var profile = String(((options.widgets || {})[id] || {}).layoutProfile || '').trim();
                if (profile) {
                    item.dataset.dsLayoutProfile = profile;
                    article.dataset.dsLayoutProfile = profile;
                }
                if (sizing.contentSized) {
                    item.classList.add('core-dashboard-grid__item--size-to-content');
                    article.classList.add('core-dashboard-grid__widget--size-to-content');
                    // Las vistas históricas suelen declarar height:100% con gran
                    // especificidad. El inline deja que GridStack mida la altura
                    // natural real en todas ellas sin obligarlas a duplicar CSS.
                    article.style.height = 'auto';
                    article.style.minHeight = '0';
                }
                item.appendChild(content);
                container.replaceChild(item, article);
                content.appendChild(article);
                wrappers.set(id, item);
            });
            container.classList.add('grid-stack', 'core-dashboard-grid');
        } catch (error) {
            try { grid.destroy(false); } catch (_) {}
            grid = null;
            restoreOriginalMarkup();
            releaseMountMarker();
            throw error;
        }

        function queueContentFit(item) {
            if (!item || destroyed) return;
            pendingContentFits.add(item);
            if (contentFitFrame !== null) return;
            contentFitFrame = window.requestAnimationFrame(function () {
                contentFitFrame = null;
                if (!grid || destroyed) {
                    pendingContentFits.clear();
                    return;
                }
                fitContentItemsNow(Array.from(pendingContentFits));
                pendingContentFits.clear();
                syncNodesFromGrid();
                resizeCharts(container);
            });
        }

        function fitContentItemsNow(items) {
            if (!grid || destroyed) return;
            var anchors = [];
            var batched = typeof grid.batchUpdate === 'function';
            if (batched) grid.batchUpdate();
            try {
                (items || []).forEach(function (candidate) {
                    if (!candidate || candidate.parentElement !== container || !candidate.gridstackNode
                        || !candidate.classList.contains('core-dashboard-grid__item--size-to-content')) return;
                    var intendedAnchor = contentFitAnchors.get(candidate);
                    anchors.push({
                        item: candidate,
                        x: intendedAnchor ? intendedAnchor.x : Number(candidate.gridstackNode.x || 0),
                        y: intendedAnchor ? intendedAnchor.y : Number(candidate.gridstackNode.y || 0),
                    });
                    try { grid.resizeToContent(candidate); } catch (_) {}
                });
                // GridStack puede resolver el crecimiento moviendo el propio
                // widget por debajo de su vecino. La composición guardada define
                // su ancla; reponerla hace que el motor desplace los widgets que
                // vienen después, sin inventar un orden distinto según el timing.
                anchors.sort(function (a, b) { return a.y - b.y || a.x - b.x; }).forEach(function (anchor) {
                    var node = anchor.item.gridstackNode;
                    contentFitAnchors.delete(anchor.item);
                    if (!node || (Number(node.x || 0) === anchor.x && Number(node.y || 0) === anchor.y)) return;
                    try { grid.update(anchor.item, { x: anchor.x, y: anchor.y }); } catch (_) {}
                });
            } finally {
                if (batched) grid.batchUpdate(false);
            }
        }

        function afterGridPaint() {
            return new Promise(function (resolve) {
                window.requestAnimationFrame(function () {
                    window.requestAnimationFrame(resolve);
                });
            });
        }

        if (typeof window.ResizeObserver === 'function') {
            contentResizeObserver = new window.ResizeObserver(function (entries) {
                entries.forEach(function (entry) {
                    var content = entry.target && entry.target.parentElement;
                    var item = content && content.parentElement;
                    if (item && item.classList.contains('core-dashboard-grid__item--size-to-content')) {
                        queueContentFit(item);
                    }
                });
            });
            wrappers.forEach(function (item) {
                var article = item.querySelector('.core-dashboard-grid__widget--size-to-content');
                if (article) contentResizeObserver.observe(article);
            });
        }

        function setStatus(message, isError) {
            if (!status) return;
            status.textContent = message || '';
            status.classList.toggle('text-red-600', !!isError);
            status.classList.toggle('text-secondary', !isError);
        }

        function positionPanel() {
            if (!panel || panel.classList.contains('hidden')) return;
            panel.style.right = '16px';
            panel.style.left = 'auto';
            panel.style.top = '86px';
        }

        function defaultNodes(breakpoint) {
            var columns = BREAKPOINT_COLUMNS[breakpoint];
            var visible = Array.isArray(options.defaultVisibleIds) ? options.defaultVisibleIds : [];
            var nodes = Object.keys(options.widgets || {}).map(function (id) {
                var spec = options.widgets[id] || {};
                var isMobile = breakpoint === 'mobile';
                var isTablet = breakpoint === 'tablet';
                var widths = widthLimits(spec, breakpoint, columns);
                return {
                    widget_id: id,
                    w: isMobile ? 1 : Math.min(columns, isTablet ? Math.max(2, Math.round(Number(spec.w || 4) * 0.67)) : Number(spec.w || 4)),
                    h: policyHeight(id, spec, wrappers.get(id), breakpoint),
                    minW: widths.minW,
                    minH: heightLimits(spec, breakpoint).minH,
                    maxW: widths.maxW,
                    maxH: heightLimits(spec, breakpoint).maxH,
                    factoryGroup: Number(spec.factoryGroup || 0),
                    factoryWidths: widths.presets,
                    visible: visible.indexOf(id) >= 0 && isVisibleByDefault(spec, breakpoint),
                };
            });
            return packByFactoryGroup(nodes.filter(function (node) { return node.visible; }), columns, true)
                .concat(nodes.filter(function (node) { return !node.visible; }));
        }

        function adaptiveNodes(breakpoint) {
            var columns = BREAKPOINT_COLUMNS[breakpoint];
            var nodes = Object.keys(options.widgets || {}).map(function (id) {
                var spec = options.widgets[id] || {};
                var isMobile = breakpoint === 'mobile';
                var isTablet = breakpoint === 'tablet';
                var widths = widthLimits(spec, breakpoint, columns);
                return {
                    widget_id: id,
                    w: isMobile ? 1 : Math.min(columns, isTablet ? Math.max(2, Math.round(Number(spec.w || 4) * 0.67)) : Number(spec.w || 4)),
                    h: policyHeight(id, spec, wrappers.get(id), breakpoint),
                    minW: widths.minW,
                    minH: heightLimits(spec, breakpoint).minH,
                    maxW: widths.maxW,
                    maxH: heightLimits(spec, breakpoint).maxH,
                    factoryGroup: Number(spec.factoryGroup || 0),
                    factoryWidths: widths.presets,
                    visible: isVisibleByDefault(spec, breakpoint),
                };
            });
            return packByFactoryGroup(nodes, columns, true);
        }

        function normalizeLayout(raw, meta, breakpoint) {
            var columns = BREAKPOINT_COLUMNS[breakpoint];
            var byId = {};
            (Array.isArray(raw) ? raw : []).forEach(function (node) {
                if (node && options.widgets && options.widgets[node.widget_id]) byId[node.widget_id] = node;
            });
            var hasStored = Object.keys(byId).length > 0;
            var legacy = hasStored && isLegacyLayout(Object.keys(byId).map(function (id) { return byId[id]; }), meta || {});
            var layoutOutdated = Number(meta && meta.layout_version || 1) < Number(options.layoutVersion || 1)
                || Number(meta && meta.grid_policy_version || 0) < GRID_POLICY_VERSION;
            var legacyColumns = clamp(Number(meta && meta.columns) || 3, 1, 4);
            var rollbackImplicitContentHeight = Number(meta && meta.height_policy_version || 0) === 2;
            var result = Object.keys(options.widgets || {}).map(function (id) {
                var spec = options.widgets[id] || {};
                var node = byId[id];
                if (!node) {
                    var fallback = defaultNodes(breakpoint).filter(function (candidate) { return candidate.widget_id === id; })[0];
                    return fallback;
                }
                var w = Number(node.w || spec.w || 4);
                var limits = heightLimits(spec, breakpoint);
                var widths = widthLimits(spec, breakpoint, columns);
                if (legacy) w = Math.max(1, Math.round((Number(node.span || Math.max(1, Math.round(w / 4))) * columns) / legacyColumns));
                return {
                    widget_id: id,
                    x: legacy ? 0 : clamp(node.x, 0, Math.max(0, columns - 1)),
                    y: legacy ? 0 : clamp(node.y, 0, 1000),
                    w: clamp(w, widths.minW, widths.maxW),
                    h: rollbackImplicitContentHeight && !widgetSizingPolicy(spec).contentSized
                        ? policyHeight(id, spec, wrappers.get(id), breakpoint)
                        : clamp(node.h || policyHeight(id, spec, wrappers.get(id), breakpoint), limits.minH, limits.maxH),
                    minW: widths.minW,
                    minH: limits.minH,
                    maxW: widths.maxW,
                    maxH: limits.maxH,
                    factoryGroup: Number(spec.factoryGroup || 0),
                    factoryWidths: widths.presets,
                    visible: node.visible !== false,
                };
            });
            // The previous serializer stored a linear list. Do not preserve
            // its gaps or old hidden defaults: migrate it to the adaptive grid.
            if (!hasStored) return defaultNodes(breakpoint);
            if (legacy || layoutOutdated) {
                var migrated = adaptiveNodes(breakpoint).map(function (node) {
                    var stored = byId[node.widget_id];
                    return stored ? Object.assign({}, node, { visible: stored.visible !== false }) : node;
                });
                return packByFactoryGroup(migrated, columns, true);
            }
            var visible = result.filter(function (node) { return node.visible; });
            return visible.concat(result.filter(function (node) { return !node.visible; }));
        }

        function requiresHeightNormalization(raw, breakpoint) {
            return (Array.isArray(raw) ? raw : []).some(function (node) {
                if (!node || !options.widgets || !options.widgets[node.widget_id]) return false;
                var spec = options.widgets[node.widget_id] || {};
                var limits = heightLimits(spec, breakpoint);
                var savedHeight = Number(node.h || policyHeight(node.widget_id, spec, wrappers.get(node.widget_id), breakpoint));
                return savedHeight !== clamp(savedHeight, limits.minH, limits.maxH);
            });
        }

        function currentNodes() {
            return (layouts[activeBreakpoint] || []).map(function (node) { return Object.assign({}, node); });
        }

        function layoutSignature(nodes) {
            return (nodes || []).map(function (node) {
                return [node.widget_id, node.x || 0, node.y || 0, node.w || 1, node.h || 1, node.visible !== false ? 1 : 0].join(':');
            }).join('|');
        }

        function syncNodesFromGrid() {
            if (!grid) return;
            var positions = {};
            grid.save(false).forEach(function (node) { positions[String(node.id || '')] = node; });
            layouts[activeBreakpoint] = currentNodes().map(function (node) {
                var position = positions[node.widget_id];
                return position && node.visible !== false ? Object.assign({}, node, {
                    x: Number(position.x || 0), y: Number(position.y || 0), w: Number(position.w || node.w), h: Number(position.h || node.h),
                }) : node;
            });
        }

        function detachAll() {
            wrappers.forEach(function (item) {
                contentFitAnchors.delete(item);
                if (grid && item.parentElement === container) grid.removeWidget(item, false);
                hiddenBin.appendChild(item);
            });
        }

        function renderGrid() {
            if (!grid) return;
            var columns = BREAKPOINT_COLUMNS[activeBreakpoint];
            grid.column(columns);
            detachAll();
            // GridStack puede compactar una composición cuando los widgets se
            // insertan en el orden del catálogo y no en su orden espacial. Eso
            // hacía que un layout correctamente guardado volviera visualmente
            // desorganizado al recargar el perfil. Hidrata siempre de arriba a
            // abajo y de izquierda a derecha, dentro de un único batch.
            var visibleNodes = currentNodes()
                .filter(function (node) { return node.visible !== false; })
                .sort(function (a, b) {
                    return Number(a.y || 0) - Number(b.y || 0)
                        || Number(a.x || 0) - Number(b.x || 0)
                        || String(a.widget_id).localeCompare(String(b.widget_id));
                });
            var batched = grid && typeof grid.batchUpdate === 'function';
            if (batched) grid.batchUpdate();
            try {
                visibleNodes.forEach(function (node) {
                    var item = wrappers.get(node.widget_id);
                    if (!item) return;
                    var sizing = widgetSizingPolicy((options.widgets || {})[node.widget_id] || {});
                    item.classList.remove('hidden');
                    if (sizing.contentSized) {
                        // GridStack puede medir `sizeToContent` durante
                        // addWidget y resolver la colisión antes de terminar
                        // el batch. Conserva la coordenada contractual para
                        // que el ajuste diferido no adopte ese movimiento.
                        contentFitAnchors.set(item, { x: Number(node.x || 0), y: Number(node.y || 0) });
                    }
                    grid.addWidget(item, {
                        id: node.widget_id, x: node.x, y: node.y, w: node.w, h: node.h,
                        minW: node.minW, minH: node.minH, maxW: node.maxW, maxH: node.maxH,
                        sizeToContent: sizing.contentSized,
                        noResize: !sizing.resizable,
                    });
                    if (sizing.contentSized) queueContentFit(item);
                });
            } finally {
                if (batched) grid.batchUpdate(false);
            }
            syncNodesFromGrid();
            renderWidgetList();
            refreshCharts(container);
        }

        function alignMeasuredFactoryLayout(remainingPasses) {
            if (!grid || destroyed) return Promise.resolve();
            fitContentItemsNow(Array.from(wrappers.values()));
            syncNodesFromGrid();
            var before = currentNodes();
            var organized = packByFactoryGroup(before, BREAKPOINT_COLUMNS[activeBreakpoint], false);
            var changed = layoutSignature(before) !== layoutSignature(organized);
            layouts[activeBreakpoint] = organized;
            if (!changed || remainingPasses <= 0) return Promise.resolve();
            renderGrid();
            return afterGridPaint().then(function () {
                return alignMeasuredFactoryLayout(remainingPasses - 1);
            });
        }

        function restoreFactoryLayout() {
            if (!grid || destroyed) return Promise.resolve(false);
            grid.setAnimation(false);
            layouts[activeBreakpoint] = adaptiveNodes(activeBreakpoint);
            renderGrid();
            if (options.resetMode === 'preset') {
                return afterGridPaint()
                    .then(function () { syncNodesFromGrid(); renderWidgetList(); refreshCharts(container); return true; })
                    .finally(function () {
                        if (grid && !destroyed) grid.setAnimation(true, true);
                    });
            }
            return afterGridPaint()
                .then(function () { return alignMeasuredFactoryLayout(3); })
                .then(function () { syncNodesFromGrid(); renderWidgetList(); refreshCharts(container); return true; })
                .finally(function () {
                    if (grid && !destroyed) grid.setAnimation(true, true);
                });
        }

        function renderWidgetList() {
            if (!widgetList) return;
            widgetList.innerHTML = '';
            currentNodes().sort(function (a, b) { return (a.visible === false) - (b.visible === false) || a.y - b.y; }).forEach(function (node) {
                var li = document.createElement('li');
                li.className = 'flex items-center justify-between gap-3 rounded-lg border border-secondary/10 bg-neutral/20 px-3 py-2';
                var label = document.createElement('span');
                label.className = 'text-xs text-primary';
                label.textContent = String((options.labels || {})[node.widget_id] || node.widget_id);
                var control = document.createElement('label');
                control.className = 'inline-flex items-center gap-2 label-mono text-[10px] text-secondary cursor-pointer';
                var input = document.createElement('input');
                input.type = 'checkbox';
                input.checked = node.visible !== false;
                input.addEventListener('change', function () {
                    syncNodesFromGrid();
                    layouts[activeBreakpoint] = currentNodes().map(function (candidate) {
                        return candidate.widget_id === node.widget_id ? Object.assign({}, candidate, { visible: input.checked }) : candidate;
                    });
                    renderGrid();
                });
                control.appendChild(input);
                control.appendChild(document.createTextNode(input.checked ? 'Visible' : 'Oculto'));
                li.appendChild(label);
                li.appendChild(control);
                widgetList.appendChild(li);
            });
        }

        function setEditMode(enabled) {
            editMode = !!enabled;
            container.classList.toggle('core-dashboard-grid--editing', editMode);
            wrappers.forEach(function (item) {
                var content = item.querySelector('.core-dashboard-grid__content');
                if (!content) return;
                // El modo edición convierte toda la tarjeta en zona de
                // arrastre. Evita depender de un icono que puede quedar
                // tapado por paneles, gráficos o controles internos.
                content.classList.toggle('core-dashboard-grid__drag-surface', editMode);
                content.style.cursor = editMode ? 'grab' : '';
            });
            if (grid) grid.enableMove(editMode).enableResize(editMode);
        }

        function loadBreakpoint(breakpoint) {
            var requestedBreakpoint = BREAKPOINTS.indexOf(breakpoint) >= 0 ? breakpoint : 'desktop';
            var requestSequence = ++layoutLoadSequence;
            var isCurrentLoad = function () {
                return !destroyed
                    && requestSequence === layoutLoadSequence
                    && activeBreakpoint === requestedBreakpoint;
            };
            activeBreakpoint = requestedBreakpoint;
            if (breakpointSelect) breakpointSelect.value = activeBreakpoint;
            setStatus('Cargando composición…');
            var url = 'router.php?view=layout&action=load&scope=' + encodeURIComponent(options.scope) + '&scope_entity_id=' + encodeURIComponent(String(scopeEntityId)) + '&breakpoint=' + encodeURIComponent(requestedBreakpoint);
            return requestJson(url).then(function (response) {
                if (!isCurrentLoad()) return false;
                if (!response || response.ok === false) throw new Error((response && response.error) || 'No se pudo cargar la composición.');
                var storedLayout = Array.isArray(response.layout) ? response.layout : [];
                var requiresLayoutMigration = storedLayout.length === 0
                    || isLegacyLayout(storedLayout, response.meta || {})
                    || Number((response.meta || {}).layout_version || 1) < Number(options.layoutVersion || 1)
                    || Number((response.meta || {}).grid_policy_version || 0) < GRID_POLICY_VERSION;
                var storedHeightPolicy = Number((response.meta || {}).height_policy_version || 0);
                var requiresHeightRollback = storedHeightPolicy === 2;
                var requiresHeightMigration = requiresHeightRollback || (storedHeightPolicy < HEIGHT_POLICY_VERSION
                    && requiresHeightNormalization(storedLayout, requestedBreakpoint));
                layouts[requestedBreakpoint] = normalizeLayout(response.layout, response.meta, requestedBreakpoint);
                renderGrid();
                if (requiresLayoutMigration || requiresHeightMigration) {
                    setStatus(requiresLayoutMigration ? 'Optimizando la composición heredada…' : 'Recuperando alturas contractuales…');
                    return afterGridPaint().then(function () {
                        if (!isCurrentLoad()) return false;
                        syncNodesFromGrid();
                        return save();
                    }).then(function (saved) {
                        if (isCurrentLoad()) setStatus('');
                        return saved;
                    });
                }
                setStatus('');
                return true;
            }).catch(function (error) {
                if (!isCurrentLoad()) return false;
                layouts[requestedBreakpoint] = defaultNodes(requestedBreakpoint);
                renderGrid();
                setStatus(error && error.message ? error.message : 'Se mostró la composición predeterminada.', true);
                return false;
            });
        }

        function save() {
            if (destroyed || !grid) return Promise.resolve(false);
            syncNodesFromGrid();
            var layout = currentNodes().map(function (node) {
                return { widget_id: node.widget_id, x: node.x || 0, y: node.y || 0, w: node.w, h: node.h, visible: node.visible !== false };
            });
            setStatus('Guardando…');
            return requestJson('router.php?view=layout&action=save', {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
                    'HX-Request': 'true',
                    'X-Requested-With': 'XMLHttpRequest',
                },
                body: new URLSearchParams({ scope: options.scope, scope_entity_id: String(scopeEntityId), breakpoint: activeBreakpoint, layout: JSON.stringify(layout), meta: JSON.stringify({ columns: BREAKPOINT_COLUMNS[activeBreakpoint], compact_mode: true, layout_version: Number(options.layoutVersion || 1), grid_policy_version: GRID_POLICY_VERSION, height_policy_version: HEIGHT_POLICY_VERSION }) }),
            }).then(function (response) {
                if (!response || response.ok === false) throw new Error((response && response.error) || 'No se pudo guardar la composición.');
                setStatus('Guardado.');
                if (saveButton) {
                    var originalLabel = saveButton.textContent;
                    saveButton.textContent = 'Guardado ✓';
                    window.setTimeout(function () { saveButton.textContent = originalLabel; }, 1400);
                }
                return true;
            }).catch(function (error) {
                setStatus(error && error.message ? error.message : 'No se pudo guardar.', true);
                return false;
            });
        }

        function widthPresetsFor(id) {
            var spec = (options.widgets || {})[id] || {};
            return widthPresets(spec, activeBreakpoint, BREAKPOINT_COLUMNS[activeBreakpoint]);
        }

        function snapWidgetWidth(item) {
            if (!options.snapToWidthPresets || !item || !item.gridstackNode) return;
            var id = String(item.gridstackNode.id || item.getAttribute('gs-id') || '');
            var presets = widthPresetsFor(id);
            if (!presets.length) return;
            var currentWidth = Number(item.gridstackNode.w || 1);
            var targetWidth = presets.reduce(function (best, candidate) {
                return Math.abs(candidate - currentWidth) < Math.abs(best - currentWidth) ? candidate : best;
            }, presets[0]);
            if (targetWidth !== currentWidth) grid.update(item, { w: targetWidth });
            syncNodesFromGrid();
            resizeCharts(container);
        }

        function compactLayout() {
            if (!grid || destroyed) return Promise.resolve(false);
            syncNodesFromGrid();
            grid.compact('compact');
            syncNodesFromGrid();
            renderWidgetList();
            resizeCharts(container);
            return save();
        }

        grid.on('change', function () {
            if (saveTimer) window.clearTimeout(saveTimer);
            saveTimer = window.setTimeout(function () { syncNodesFromGrid(); resizeCharts(container); }, 80);
        });
        grid.on('resizestop', function (event, item) {
            snapWidgetWidth(item);
        });

        // Primer pintado síncrono. El contenedor permanece oculto hasta que
        // loadBreakpoint haya aplicado la composición definitiva, para que el
        // usuario no vea la transición entre catálogo y layout guardado.
        try {
            layouts[activeBreakpoint] = defaultNodes(activeBreakpoint);
            renderGrid();
        } catch (error) {
            try { grid.destroy(false); } catch (_) {}
            grid = null;
            restoreOriginalMarkup();
            releaseMountMarker();
            throw error;
        }

        toggle && toggle.addEventListener('click', function () {
            // Defensivo para snapshots creados antes de que el panel fuese
            // restaurado al fragmento. No puede romper la navegación global.
            if (destroyed || !panel || !panel.isConnected) return;
            var isOpen = panel && !panel.classList.contains('hidden');
            if (isOpen) { panel.classList.add('hidden'); setEditMode(false); return; }
            panel.classList.remove('hidden');
            setEditMode(true);
            positionPanel();
        });
        close && close.addEventListener('click', function () { panel.classList.add('hidden'); setEditMode(false); });
        breakpointSelect && breakpointSelect.addEventListener('change', function () { syncNodesFromGrid(); loadBreakpoint(breakpointSelect.value); });
        saveButton && saveButton.addEventListener('click', save);
        compactButton && compactButton.addEventListener('click', function () {
            compactButton.disabled = true;
            setStatus('Compactando huecos…');
            compactLayout().catch(function (error) {
                setStatus(error && error.message ? error.message : 'No se pudo compactar la composición.', true);
            }).finally(function () {
                if (compactButton) compactButton.disabled = false;
            });
        });
        function setResetConfirmation(visible) {
            if (!resetConfirm) return;
            resetConfirm.classList.toggle('hidden', !visible);
            if (visible && resetConfirmButton && typeof resetConfirmButton.focus === 'function') {
                resetConfirmButton.focus();
            }
        }
        function runFactoryReset() {
            if (resetButton) resetButton.disabled = true;
            if (resetConfirmButton) resetConfirmButton.disabled = true;
            setStatus('Restableciendo composición de fábrica…');
            restoreFactoryLayout().then(function (saved) {
                if (saved) {
                    setResetConfirmation(false);
                    setStatus('Restablecido. Pulsa «Guardar» para persistirlo.');
                    if (panel) {
                        panel.classList.remove('hidden');
                        positionPanel();
                    }
                    setEditMode(true);
                }
            }).catch(function (error) {
                setStatus(error && error.message ? error.message : 'No se pudo restablecer la composición.', true);
            }).finally(function () {
                if (resetButton) resetButton.disabled = false;
                if (resetConfirmButton) resetConfirmButton.disabled = false;
            });
        }
        resetButton && resetButton.addEventListener('click', function () {
            if (resetConfirm) {
                setResetConfirmation(true);
                return;
            }
            // Fallback para montajes antiguos que no incluyan el bloque inline.
            if (!window.confirm('¿Restablecer de fábrica todos los widgets de este dispositivo? Se volverán a mostrar los widgets ocultos.')) return;
            runFactoryReset();
        });
        resetCancelButton && resetCancelButton.addEventListener('click', function () { setResetConfirmation(false); });
        resetConfirmButton && resetConfirmButton.addEventListener('click', runFactoryReset);
        resizeHandler = function () {
            positionPanel();
            if (editMode) return;
            var viewportBreakpoint = window.matchMedia('(max-width: 767px)').matches
                ? 'mobile'
                : (window.matchMedia('(max-width: 1023px)').matches ? 'tablet' : 'desktop');
            if (viewportBreakpoint !== activeBreakpoint) loadBreakpoint(viewportBreakpoint);
        };
        window.addEventListener('resize', resizeHandler, { passive: true });
        function destroy() {
            if (destroyed) return;
            destroyed = true;
            layoutLoadSequence += 1;
            if (saveTimer) window.clearTimeout(saveTimer);
            if (contentFitFrame !== null) window.cancelAnimationFrame(contentFitFrame);
            pendingContentFits.clear();
            contentFitAnchors.clear();
            if (contentResizeObserver) contentResizeObserver.disconnect();
            window.removeEventListener('resize', resizeHandler);
            if (grid) {
                try { grid.destroy(false); } catch (_) {}
                grid = null;
            }
            // HTMX puede capturar el fragmento justo después de beforeSwap.
            // Dejar wrappers GridStack o el panel portalizado fuera del root
            // produce snapshots incompletos al usar Atrás/Adelante.
            restoreOriginalMarkup();
            container.dataset.coreDashboardGridMounted = '';
            var instances = window.__coreDashboardGridInstances;
            if (Array.isArray(instances)) {
                var index = instances.indexOf(destroy);
                if (index >= 0) instances.splice(index, 1);
            }
        }
        destroy.container = container;
        if (!Array.isArray(window.__coreDashboardGridInstances)) {
            window.__coreDashboardGridInstances = [];
        }
        window.__coreDashboardGridInstances.push(destroy);
        if (!window.__coreDashboardGridBeforeSwapBound) {
            window.__coreDashboardGridBeforeSwapBound = true;
            var destroyInstancesInside = function (target) {
                if (!target || typeof target.contains !== 'function') return;
                (window.__coreDashboardGridInstances || []).slice().forEach(function (instanceDestroy) {
                    var instanceContainer = instanceDestroy && instanceDestroy.container;
                    if (target.id === 'main-content' || (instanceContainer && target.contains(instanceContainer))) {
                        instanceDestroy();
                    }
                });
            };
            document.addEventListener('htmx:beforeSwap', function (event) {
                destroyInstancesInside(event && event.target);
            });
            document.addEventListener('htmx:beforeCleanupElement', function (event) {
                destroyInstancesInside(event && event.target);
            });
        }
        // A dashboard must never remain visually blank because an optional
        // layout request or a third-party widget failed during its first paint.
        // The profile shells are especially sensitive because their container
        // starts transparent while the side panels are already visible.
        function revealContainer() {
            container.style.removeProperty('opacity');
            container.style.removeProperty('pointer-events');
            container.dataset.layoutReady = '1';
        }

        var ready = loadBreakpoint(activeBreakpoint).then(function () {
            if (destroyed || !grid) return false;
            // Deja que GridStack aplique atributos y altura antes de mostrarlo.
            return afterGridPaint().then(function () {
                if (destroyed || !grid) return false;
                if (grid.opts) grid.opts.animate = true;
                if (typeof grid.setAnimation === 'function') grid.setAnimation(true);
                revealContainer();
                resizeCharts(container);
                container.dispatchEvent(new CustomEvent('crm:layout-ready', { detail: { scope: options.scope } }));
                return true;
            });
        }).catch(function (error) {
            console.error('[Dashboard grid] No se pudo montar la composición.', error);
            destroy();
            restoreOriginalMarkup();
            releaseMountMarker();
            container.dataset.dashboardGridFallback = '1';
            container.style.removeProperty('opacity');
            container.style.removeProperty('pointer-events');
            setStatus('No se pudo aplicar la composición. Se mostró la vista disponible.', true);
            return false;
        });
        return { destroy: destroy, ready: ready };
    }

    // La revisión 23 invalida la caché de la versión con referencias de
    // controles obsoletas durante destroy() tras un swap HTMX.
    window.CoreDashboardGrid = { version: 23, mount: mount, mountSelection: mountSelection };
})();
