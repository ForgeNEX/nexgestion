(function () {
  if (window.CoreList) return;

  var ROOT_SELECTOR = '[data-core-list]';
  var searchTimers = new WeakMap();
  var filterTimers = new WeakMap();
  var panelsToRestore = [];

  function getListRoot(node) {
    return node && node.closest ? node.closest(ROOT_SELECTOR) : null;
  }

  function selectorValue(value) {
    if (window.CSS && typeof window.CSS.escape === 'function') {
      return window.CSS.escape(value);
    }
    return String(value).replace(/["\\\\]/g, '\\$&');
  }

  function readStoredColumns(root) {
    var key = root.dataset.coreListPreferences || '';
    if (!key) return null;
    try {
      var value = JSON.parse(window.localStorage.getItem(key) || 'null');
      return Array.isArray(value) ? value.map(String) : null;
    } catch (error) {
      return null;
    }
  }

  function storeColumns(root, columns) {
    var key = root.dataset.coreListPreferences || '';
    if (!key) return;
    try {
      window.localStorage.setItem(key, JSON.stringify(columns));
    } catch (error) {
      // Storage can be unavailable in strict browser modes; the table remains usable.
    }
  }

  function sortPreferenceKey(root) {
    return root.dataset.coreListSortPreferences || '';
  }

  function storedSort(root) {
    var key = sortPreferenceKey(root);
    if (!key) return '';
    try { return String(window.localStorage.getItem(key) || ''); } catch (error) { return ''; }
  }

  function storeSort(root, value) {
    var key = sortPreferenceKey(root);
    if (!key || !value) return;
    try { window.localStorage.setItem(key, value); } catch (error) {}
  }

  function sortTriggerForValue(root, value) {
    return Array.prototype.slice.call(root.querySelectorAll('[data-core-list-sort-trigger]')).find(function (trigger) {
      var header = trigger.closest('[data-core-list-sort-column]');
      return header && (header.dataset.coreListSortAscValue === value || header.dataset.coreListSortDescValue === value);
    }) || null;
  }

  function navigateSort(root, value, trigger) {
    var header = trigger && trigger.closest('[data-core-list-sort-column]');
    if (!header || !value) return;
    if (root.dataset.coreListSortMode === 'client') {
      storeSort(root, value);
      root.dispatchEvent(new CustomEvent('corelist:sort', {
        bubbles: true,
        detail: { value: value }
      }));
      return;
    }
    var direction = header.dataset.coreListSortAscValue === value ? 'asc' : 'desc';
    var url = header.dataset['coreListSort' + (direction === 'asc' ? 'Asc' : 'Desc') + 'Url'] || '';
    var pushUrl = header.dataset['coreListSort' + (direction === 'asc' ? 'Asc' : 'Desc') + 'PushUrl'] || '';
    if (!url) return;
    storeSort(root, value);
    var target = root.dataset.coreListTarget || '#main-content';
    var swap = root.dataset.coreListSwap || 'innerHTML';
    if (window.htmx && typeof window.htmx.ajax === 'function') {
      window.htmx.ajax('GET', url, { target: target, swap: swap });
      if (pushUrl && window.history && typeof window.history.pushState === 'function') window.history.pushState({}, '', pushUrl);
      return;
    }
    window.location.href = pushUrl || url.replace(/(^|\/)router\.php(?=\?)/, '$1admin.php');
  }

  function restoreSort(root) {
    var value = storedSort(root);
    if (!value || !root.dataset.coreListSortParameter) return;
    try {
      if (new URL(window.location.href).searchParams.has(root.dataset.coreListSortParameter)) return;
    } catch (error) {}
    var trigger = sortTriggerForValue(root, value);
    if (trigger) {
      var currentHeader = trigger.closest('[data-core-list-sort-column]');
      if (currentHeader && currentHeader.dataset.coreListSortCurrent === value) return;
    }
    if (trigger) navigateSort(root, value, trigger);
  }

  function panelStorageKey(panel) {
    return panel.dataset.coreListPanelPreferences || '';
  }

  function panelButton(root, panelName) {
    return root.querySelector('[data-core-list-toggle="' + selectorValue(panelName) + '"]');
  }

  function positionFloatingPanel(button, panel) {
    if (!(button instanceof HTMLElement) || !(panel instanceof HTMLElement)) return;
    if (panel.dataset.coreListFloatingPanel !== '1') return;

    panel.style.position = 'fixed';
    panel.style.right = 'auto';
    panel.style.marginTop = '0px';
    panel.style.left = '8px';
    panel.style.top = '8px';
    panel.style.zIndex = '2500';
    panel.style.maxWidth = 'calc(100vw - 16px)';
    panel.style.maxHeight = 'calc(100vh - 16px)';
    panel.style.overflowY = 'auto';
    panel.style.boxSizing = 'border-box';

    var buttonRect = button.getBoundingClientRect();
    var panelRect = panel.getBoundingClientRect();
    var viewportPadding = 8;
    var viewportWidth = Math.max(document.documentElement.clientWidth || 0, window.innerWidth || 0);
    var viewportHeight = Math.max(document.documentElement.clientHeight || 0, window.innerHeight || 0);
    var maxLeft = Math.max(viewportPadding, viewportWidth - panelRect.width - viewportPadding);
    var left = Math.max(viewportPadding, Math.min(buttonRect.right - panelRect.width, maxLeft));
    var below = buttonRect.bottom + viewportPadding;
    var above = buttonRect.top - panelRect.height - viewportPadding;
    var maxTop = Math.max(viewportPadding, viewportHeight - panelRect.height - viewportPadding);
    var top = below + panelRect.height <= viewportHeight - viewportPadding
      ? below
      : Math.max(viewportPadding, Math.min(above, maxTop));

    panel.style.left = String(Math.round(left)) + 'px';
    panel.style.top = String(Math.round(top)) + 'px';
  }

  function restorePanels(root) {
    root.querySelectorAll('[data-core-list-panel]').forEach(function (panel) {
      var key = panelStorageKey(panel);
      if (!key) return;
      var isOpen = false;
      try {
        isOpen = window.localStorage.getItem(key) === '1';
      } catch (error) {
        // Storage is optional; the server-rendered state remains the fallback.
      }
      panel.classList.toggle('hidden', !isOpen);
      var button = panelButton(root, panel.dataset.coreListPanel || '');
      if (button) button.setAttribute('aria-expanded', String(isOpen));
      if (isOpen) positionFloatingPanel(button, panel);
    });
  }

  function columnControls(root) {
    return Array.prototype.slice.call(root.querySelectorAll('[data-core-list-column-toggle]'));
  }

  function applyColumns(root, visibleColumns) {
    var allowed = new Set(visibleColumns);
    var configurable = new Set(columnControls(root)
      .map(function (control) { return String(control.dataset.coreListColumnToggle || ''); })
      .filter(Boolean));
    root.querySelectorAll('[data-core-list-column], [data-grid-col]').forEach(function (cell) {
      var column = cell.dataset.coreListColumn || cell.dataset.gridCol || '';
      if (!configurable.has(column)) return;
      cell.hidden = !allowed.has(column);
    });
    columnControls(root).forEach(function (control) {
      control.checked = allowed.has(control.dataset.coreListColumnToggle || '');
    });
  }

  function currentColumns(root) {
    return columnControls(root)
      .filter(function (control) { return control.checked; })
      .map(function (control) { return String(control.dataset.coreListColumnToggle || ''); })
      .filter(Boolean);
  }

  function normalizedSearch(value) {
    return String(value || '')
      .normalize('NFD')
      .replace(/[\u0300-\u036f]/g, '')
      .toLocaleLowerCase()
      .trim();
  }

  function applyClientSearch(input) {
    var root = getListRoot(input);
    if (!root) return;
    var query = normalizedSearch(input.value);
    var rows = Array.prototype.slice.call(root.querySelectorAll('[data-core-list-row]'));
    var visible = 0;
    rows.forEach(function (row) {
      var matches = !query || normalizedSearch(row.textContent).indexOf(query) !== -1;
      row.hidden = !matches;
      if (matches) visible += 1;
    });
    var empty = root.querySelector('[data-core-list-client-empty]');
    if (empty) empty.hidden = visible !== 0;
    var summary = root.querySelector('[data-core-list-footer="summary"]');
    if (summary) summary.textContent = 'Mostrando ' + visible + ' de ' + rows.length;
  }

  function submitServerSearch(input) {
    var form = input.form || input.closest('form');
    if (!form) return;
    if (typeof form.requestSubmit === 'function') {
      form.requestSubmit();
      return;
    }
    form.dispatchEvent(new Event('submit', { bubbles: true, cancelable: true }));
  }

  function scheduleSearch(input) {
    var currentTimer = searchTimers.get(input);
    if (currentTimer) window.clearTimeout(currentTimer);
    var delay = Number.parseInt(input.dataset.coreListSearchDebounce || '400', 10);
    if (!Number.isFinite(delay)) delay = 400;
    searchTimers.set(input, window.setTimeout(function () {
      searchTimers.delete(input);
      if (input.dataset.coreListSearch === 'client') {
        applyClientSearch(input);
        return;
      }
      submitServerSearch(input);
    }, Math.max(150, Math.min(delay, 2000))));
  }

  function rememberPanelForSwap(node, panelName) {
    var root = getListRoot(node);
    if (!root || !panelName) return;
    panelsToRestore = panelsToRestore.filter(function (entry) {
      return entry.listId !== root.dataset.coreList || entry.panel !== panelName;
    });
    panelsToRestore.push({ listId: root.dataset.coreList || '', panel: panelName });
  }

  function restorePendingPanels(scope) {
    if (!scope || !scope.querySelectorAll || panelsToRestore.length === 0) return;
    panelsToRestore = panelsToRestore.filter(function (entry) {
      var selector = ROOT_SELECTOR + '[data-core-list="' + selectorValue(entry.listId) + '"]';
      var root = scope.matches && scope.matches(selector) ? scope : scope.querySelector(selector);
      if (!root) return true;
      var panel = root.querySelector('[data-core-list-panel="' + selectorValue(entry.panel) + '"]');
      var button = panelButton(root, entry.panel);
      if (panel) {
        panel.classList.remove('hidden');
        positionFloatingPanel(button, panel);
      }
      if (button) button.setAttribute('aria-expanded', 'true');
      return false;
    });
  }

  function submitFilter(form) {
    rememberPanelForSwap(form, 'filters');
    if (typeof form.requestSubmit === 'function') {
      form.requestSubmit();
      return;
    }
    form.dispatchEvent(new Event('submit', { bubbles: true, cancelable: true }));
  }

  function scheduleFilter(input) {
    var form = input.closest('form[data-core-list-filter-form]');
    if (!form) return;
    var currentTimer = filterTimers.get(input);
    if (currentTimer) window.clearTimeout(currentTimer);
    var delay = Number.parseInt(form.dataset.coreListFilterDebounce || '350', 10);
    if (!Number.isFinite(delay)) delay = 350;
    filterTimers.set(input, window.setTimeout(function () {
      filterTimers.delete(input);
      submitFilter(form);
    }, Math.max(150, Math.min(delay, 2000))));
  }

  function isLiveFilterControl(control) {
    if (!(control instanceof HTMLInputElement) && !(control instanceof HTMLSelectElement) && !(control instanceof HTMLTextAreaElement)) return false;
    if (!control.closest('form[data-core-list-filter-form]') || control.disabled || control.type === 'hidden') return false;
    return true;
  }

  function bulkRows(root) {
    return Array.prototype.slice.call(root.querySelectorAll('[data-core-list-bulk-select]'));
  }

  function bulkSelection(root) {
    if (!root) return { scope: 'page', ids: [], count: 0, pageCount: 0, total: 0 };
    var rows = bulkRows(root);
    var checked = rows.filter(function (input) { return input.checked; });
    var total = Number.parseInt(root.dataset.coreListBulkTotal || '0', 10);
    if (!Number.isFinite(total) || total < 0) total = 0;
    var scope = root.dataset.coreListBulkScope === 'filtered' ? 'filtered' : 'page';
    var ids = checked.map(function (input) { return String(input.value || ''); }).filter(Boolean);
    return {
      scope: scope,
      ids: ids,
      count: scope === 'filtered' ? total : ids.length,
      pageCount: rows.length,
      total: total
    };
  }

  function emitBulkSelection(root, selection) {
    root.dispatchEvent(new CustomEvent('corelist:bulk-selection-change', {
      bubbles: true,
      detail: selection
    }));
  }

  function syncBulkSelection(root) {
    var rows = bulkRows(root);
    if (!rows.length) return;
    var selection = bulkSelection(root);
    var selectAll = root.querySelector('[data-core-list-bulk-select-all]');
    var filtered = root.querySelector('[data-core-list-bulk-select-filtered]');
    var visible = selection.count > 0;
    root.querySelectorAll('[data-core-list-bulk-bar]').forEach(function (bar) {
      bar.classList.toggle('hidden', !visible);
    });
    root.querySelectorAll('[data-core-list-bulk-count]').forEach(function (count) {
      count.textContent = String(selection.count);
      count.classList.toggle('hidden', !visible);
    });
    root.querySelectorAll('[data-core-list-bulk-scope]').forEach(function (label) {
      if (!visible) {
        label.textContent = '';
        return;
      }
      label.textContent = selection.scope === 'filtered'
        ? 'Todos los ' + selection.count + ' resultados filtrados'
        : selection.count + ' seleccionados en esta página';
    });
    if (filtered) {
      var canSelectFiltered = selection.total > selection.pageCount && selection.scope === 'page' && selection.ids.length === selection.pageCount;
      filtered.classList.toggle('hidden', !canSelectFiltered);
    }
    if (selectAll) {
      selectAll.checked = selection.scope === 'page' && selection.ids.length > 0 && selection.ids.length === selection.pageCount;
      selectAll.indeterminate = selection.scope === 'page' && selection.ids.length > 0 && selection.ids.length < selection.pageCount;
    }
    emitBulkSelection(root, selection);
  }

  function clearBulkSelection(root) {
    if (!root) return;
    root.dataset.coreListBulkScope = 'page';
    bulkRows(root).forEach(function (input) { input.checked = false; });
    syncBulkSelection(root);
  }

  function mountOne(root) {
    if (!(root instanceof HTMLElement) || root.dataset.coreListMounted === '1') return;
    root.dataset.coreListMounted = '1';

    var controls = columnControls(root);
    var stored = readStoredColumns(root);
    if (controls.length) {
      applyColumns(root, stored && stored.length ? stored : currentColumns(root));
    }
    restorePanels(root);
    syncBulkSelection(root);
    restoreSort(root);

    if (window.CoreSelect && typeof window.CoreSelect.mount === 'function') {
      window.CoreSelect.mount(root);
    }
    root.querySelectorAll('[data-core-list-search="client"]').forEach(applyClientSearch);
  }

  function mount(scope) {
    var root = scope || document;
    if (root instanceof HTMLElement && root.matches(ROOT_SELECTOR)) mountOne(root);
    if (!root.querySelectorAll) return;
    root.querySelectorAll(ROOT_SELECTOR).forEach(mountOne);
  }

  function togglePanel(button) {
    var root = getListRoot(button);
    if (!root) return;
    var panelName = button.dataset.coreListToggle || '';
    var panel = root.querySelector('[data-core-list-panel="' + selectorValue(panelName) + '"]');
    if (!panel) return;
    var isOpen = !panel.classList.contains('hidden');
    if (!isOpen) {
      root.querySelectorAll('[data-core-list-panel-dismiss-on-outside]').forEach(function (otherPanel) {
        if (otherPanel === panel || otherPanel.classList.contains('hidden')) return;
        otherPanel.classList.add('hidden');
        var otherButton = panelButton(root, otherPanel.dataset.coreListPanel || '');
        if (otherButton) otherButton.setAttribute('aria-expanded', 'false');
        var otherKey = panelStorageKey(otherPanel);
        if (!otherKey) return;
        try {
          window.localStorage.setItem(otherKey, '0');
        } catch (error) {
          // Storage is optional; closing the visible panel is sufficient.
        }
      });
    }
    panel.classList.toggle('hidden', isOpen);
    button.setAttribute('aria-expanded', String(!isOpen));
    if (!isOpen) positionFloatingPanel(button, panel);
    var key = panelStorageKey(panel);
    if (key) {
      try {
        window.localStorage.setItem(key, !isOpen ? '1' : '0');
      } catch (error) {
        // Storage is optional; the panel is still toggled in the current view.
      }
    }
  }

  function resetList(button) {
    var root = getListRoot(button);
    if (!root) return;
    var preferenceKey = root.dataset.coreListPreferences || '';
    if (preferenceKey) {
      try {
        window.localStorage.removeItem(preferenceKey);
      } catch (error) {
        // Storage is optional; the server-rendered defaults remain the fallback.
      }
    }
    var sortKey = sortPreferenceKey(root);
    if (sortKey) { try { window.localStorage.removeItem(sortKey); } catch (error) {} }
    root.querySelectorAll('[data-core-list-panel-preferences]').forEach(function (panel) {
      var key = panel.dataset.coreListPanelPreferences || '';
      if (!key) return;
      try {
        window.localStorage.removeItem(key);
      } catch (error) {
        // Storage is optional.
      }
    });
    var url = button.dataset.coreListResetUrl || '';
    var pushUrl = button.dataset.coreListResetPushUrl || '';
    var target = root.dataset.coreListTarget || '#main-content';
    var swap = root.dataset.coreListSwap || 'innerHTML';
    if (!url) return;
    if (window.htmx && typeof window.htmx.ajax === 'function') {
      window.htmx.ajax('GET', url, { target: target, swap: swap });
      if (pushUrl && window.history && typeof window.history.pushState === 'function') {
        window.history.pushState({}, '', pushUrl);
      }
      return;
    }
    window.location.href = pushUrl || url.replace(/(^|\/)router\.php(?=\?)/, '$1admin.php');
  }

  function pushFormUrl(form) {
    if (!window.history || typeof window.history.pushState !== 'function') return;
    try {
      var url = new URL(form.action, window.location.href);
      url.search = new URLSearchParams(new FormData(form)).toString();
      window.history.pushState({}, '', url.pathname + url.search + url.hash);
    } catch (error) {
      // El submit GET sigue funcionando aunque el historial no pueda actualizarse.
    }
  }

  function closeDismissablePanels(event) {
    var target = event.target instanceof Element ? event.target : null;
    if (!target) return;
    document.querySelectorAll('[data-core-list-panel-dismiss-on-outside]').forEach(function (panel) {
      var root = getListRoot(panel);
      if (!root || panel.classList.contains('hidden') || panel.contains(target)) return;
      var panelName = panel.dataset.coreListPanel || '';
      var button = panelButton(root, panelName);
      if (button && (button === target || button.contains(target))) return;
      panel.classList.add('hidden');
      if (button) button.setAttribute('aria-expanded', 'false');
    });
  }

  function repositionOpenPanels() {
    document.querySelectorAll('[data-core-list-panel-dismiss-on-outside]:not(.hidden)').forEach(function (panel) {
      var root = getListRoot(panel);
      if (!root) return;
      positionFloatingPanel(panelButton(root, panel.dataset.coreListPanel || ''), panel);
    });
  }

  document.addEventListener('DOMContentLoaded', function () {
    mount(document);
  });

  window.addEventListener('resize', repositionOpenPanels);

  document.addEventListener('change', function (event) {
    var control = event.target;
    if (control instanceof HTMLInputElement && control.matches('[data-core-list-bulk-select-all]')) {
      var bulkRoot = getListRoot(control);
      if (!bulkRoot) return;
      bulkRoot.dataset.coreListBulkScope = 'page';
      bulkRows(bulkRoot).forEach(function (input) { input.checked = control.checked; });
      syncBulkSelection(bulkRoot);
      return;
    }
    if (control instanceof HTMLInputElement && control.matches('[data-core-list-bulk-select]')) {
      var rowRoot = getListRoot(control);
      if (!rowRoot) return;
      rowRoot.dataset.coreListBulkScope = 'page';
      syncBulkSelection(rowRoot);
      return;
    }
    if (control instanceof HTMLInputElement && control.matches('[data-core-list-column-toggle]')) {
      var root = getListRoot(control);
      if (!root) return;
      var columns = currentColumns(root);
      if (!columns.length) {
        control.checked = true;
        return;
      }
      applyColumns(root, columns);
      storeColumns(root, columns);
      return;
    }
    if (isLiveFilterControl(control)) submitFilter(control.closest('form[data-core-list-filter-form]'));
  });

  document.addEventListener('input', function (event) {
    var input = event.target;
    if (!(input instanceof HTMLInputElement)) return;
    if (input.matches('[data-core-list-search]')) {
      scheduleSearch(input);
      return;
    }
    if (isLiveFilterControl(input)) scheduleFilter(input);
  });

  document.addEventListener('submit', function (event) {
    var form = event.target;
    if (!(form instanceof HTMLFormElement)) return;
    if (form.matches('[data-core-list-navigation-form]')) pushFormUrl(form);
    if (form.matches('[data-core-list-filter-form]')) rememberPanelForSwap(form, 'filters');
    if (!form.matches('[data-core-list-search-form]')) return;
    var input = form.querySelector('[data-core-list-search="client"]');
    if (!input) return;
    event.preventDefault();
    var timer = searchTimers.get(input);
    if (timer) window.clearTimeout(timer);
    searchTimers.delete(input);
    applyClientSearch(input);
  });

  document.addEventListener('click', function (event) {
    var filteredSelection = event.target instanceof Element ? event.target.closest('[data-core-list-bulk-select-filtered]') : null;
    if (filteredSelection) {
      var bulkRoot = getListRoot(filteredSelection);
      if (!bulkRoot) return;
      event.preventDefault();
      bulkRoot.dataset.coreListBulkScope = 'filtered';
      bulkRows(bulkRoot).forEach(function (input) { input.checked = false; });
      syncBulkSelection(bulkRoot);
      return;
    }
    var button = event.target instanceof Element ? event.target.closest('[data-core-list-toggle]') : null;
    if (button) {
      event.preventDefault();
      togglePanel(button);
      return;
    }
    var resetButton = event.target instanceof Element ? event.target.closest('[data-core-list-reset]') : null;
    if (resetButton) {
      event.preventDefault();
      resetList(resetButton);
      return;
    }
    var sortTrigger = event.target instanceof Element ? event.target.closest('[data-core-list-sort-trigger]') : null;
    if (sortTrigger) {
      event.preventDefault();
      var sortRoot = getListRoot(sortTrigger);
      var sortHeader = sortTrigger.closest('[data-core-list-sort-column]');
      if (!sortRoot || !sortHeader) return;
      var current = sortHeader.dataset.coreListSortCurrent || '';
      var next = current === sortHeader.dataset.coreListSortAscValue
        ? (sortHeader.dataset.coreListSortDescValue || sortHeader.dataset.coreListSortAscValue || '')
        : (sortHeader.dataset.coreListSortAscValue || sortHeader.dataset.coreListSortDescValue || '');
      if (!next || next === current) return;
      navigateSort(sortRoot, next, sortTrigger);
      return;
    }
    var filterClear = event.target instanceof Element ? event.target.closest('[data-core-list-filter-clear]') : null;
    if (filterClear) {
      rememberPanelForSwap(filterClear, 'filters');
      return;
    }
    closeDismissablePanels(event);
  });

  document.body.addEventListener('htmx:afterSwap', function (event) {
    var scope = event.target || document;
    mount(scope);
    restorePendingPanels(scope);
  });

  document.body.addEventListener('htmx:afterSettle', function (event) {
    var scope = event.target || document;
    mount(scope);
    restorePendingPanels(scope);
  });

  window.CoreList = {
    mount: mount,
    applyColumns: applyColumns,
    applyClientSearch: applyClientSearch,
    getBulkSelection: bulkSelection,
    syncBulkSelection: syncBulkSelection,
    clearBulkSelection: clearBulkSelection
  };
})();
