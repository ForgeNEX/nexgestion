(function () {
  if (window.CoreEntitySelect) return;

  var MIN_QUERY_LENGTH = 2;
  var DEFAULT_ENDPOINT = 'router.php?view=module_relations&action=search';

  function endpointFor(root, target, query) {
    var endpoint = String(root.dataset.coreEntitySelectUrl || DEFAULT_ENDPOINT);
    var url = new URL(endpoint, window.location.href);
    url.searchParams.set('target', target);
    url.searchParams.set('q', query);
    return url.toString();
  }

  function rootNodes(scope) {
    var root = scope || document;
    var nodes = [];
    if (root.matches && root.matches('[data-core-entity-select]')) nodes.push(root);
    if (root.querySelectorAll) root.querySelectorAll('[data-core-entity-select]').forEach(function (node) {
      if (nodes.indexOf(node) === -1) nodes.push(node);
    });
    return nodes;
  }

  function mountOne(root) {
    if (!root || root.__coreEntitySelect) return root;
    var target = String(root.dataset.coreEntityTarget || '').trim().toLowerCase();
    var name = String(root.dataset.coreEntityName || '').trim();
    if ((target !== 'client' && target !== 'prospect') || name === '') {
      root.dataset.coreEntitySelectFailed = '1';
      return root;
    }

    var selectedId = String(root.dataset.coreEntityValue || '').trim();
    var selectedLabel = String(root.dataset.coreEntityLabel || '').trim();
    var selectedSecondary = String(root.dataset.coreEntitySecondary || '').trim();
    var abortController = null;
    var debounceTimer = null;

    root.classList.add('core-entity-select');
    root.innerHTML = '';
    var hidden = document.createElement('input');
    hidden.type = 'hidden';
    hidden.name = name;
    hidden.value = selectedId;
    hidden.setAttribute('data-core-entity-select-value', '1');
    var input = document.createElement('input');
    input.type = 'search';
    input.autocomplete = 'off';
    input.className = 'w-full rounded-lg border border-secondary/20 bg-surface px-3 py-2 text-sm text-primary focus:border-tertiary/60 focus:outline-none';
    input.placeholder = root.dataset.coreEntityPlaceholder || (target === 'client' ? 'Buscar cliente…' : 'Buscar prospecto…');
    input.setAttribute('aria-label', input.placeholder);
    input.setAttribute('data-core-entity-select-search', '1');
    var status = document.createElement('p');
    status.className = 'mt-1 text-xs text-secondary';
    status.setAttribute('aria-live', 'polite');
    status.setAttribute('data-core-entity-select-status', '1');
    var list = document.createElement('div');
    list.className = 'mt-1 overflow-hidden rounded-lg border border-secondary/15 bg-surface shadow-sm';
    list.hidden = true;
    list.setAttribute('role', 'listbox');
    list.setAttribute('data-core-entity-select-results', '1');
    root.appendChild(hidden);
    root.appendChild(input);
    root.appendChild(list);
    root.appendChild(status);

    function selectedText() {
      return selectedLabel + (selectedSecondary ? ' · ' + selectedSecondary : '');
    }
    function setStatus(text) { status.textContent = text || ''; }
    function clearResults() { list.hidden = true; list.textContent = ''; }
    function select(item) {
      selectedId = String(item.id || '');
      selectedLabel = String(item.label || '');
      selectedSecondary = String(item.secondary || '');
      hidden.value = selectedId;
      input.value = selectedText();
      root.dataset.coreEntityValue = selectedId;
      root.dataset.coreEntityLabel = selectedLabel;
      root.dataset.coreEntitySecondary = selectedSecondary;
      hidden.dispatchEvent(new Event('change', { bubbles: true }));
      clearResults();
      setStatus('Seleccionado: ' + selectedText());
    }
    function render(items) {
      list.textContent = '';
      if (!items.length) {
        clearResults();
        setStatus('Sin resultados.');
        return;
      }
      items.forEach(function (item) {
        var button = document.createElement('button');
        button.type = 'button';
        button.className = 'block w-full border-b border-secondary/10 px-3 py-2 text-left text-sm text-primary last:border-b-0 hover:bg-tertiary/5';
        button.setAttribute('role', 'option');
        var label = document.createElement('span');
        label.className = 'block font-medium';
        label.textContent = String(item.label || '');
        button.appendChild(label);
        if (item.secondary) {
          var secondary = document.createElement('span');
          secondary.className = 'block text-xs text-secondary';
          secondary.textContent = String(item.secondary);
          button.appendChild(secondary);
        }
        button.addEventListener('click', function () { select(item); });
        list.appendChild(button);
      });
      list.hidden = false;
      setStatus(items.length + ' resultado' + (items.length === 1 ? '' : 's') + '.');
    }
    function lookup(query) {
      if (abortController) abortController.abort();
      if (query.length < MIN_QUERY_LENGTH) {
        clearResults();
        setStatus(query.length ? 'Escribe al menos ' + MIN_QUERY_LENGTH + ' caracteres.' : '');
        return;
      }
      abortController = new AbortController();
      setStatus('Buscando…');
      fetch(endpointFor(root, target, query), {
        credentials: 'same-origin',
        headers: { 'Accept': 'application/json' },
        signal: abortController.signal
      }).then(function (response) {
        if (!response.ok) throw new Error('lookup_failed');
        return response.json();
      }).then(function (payload) {
        if (!payload || payload.ok !== true || !Array.isArray(payload.results)) throw new Error('invalid_payload');
        render(payload.results);
      }).catch(function (error) {
        if (error && error.name === 'AbortError') return;
        clearResults();
        setStatus('No se pudo buscar. Inténtalo de nuevo.');
      });
    }

    input.value = selectedId ? selectedText() : '';
    if (selectedId) setStatus('Seleccionado: ' + selectedText());
    input.addEventListener('input', function () {
      selectedId = '';
      hidden.value = '';
      window.clearTimeout(debounceTimer);
      debounceTimer = window.setTimeout(function () { lookup(String(input.value || '').trim()); }, 180);
    });
    root.__coreEntitySelect = { input: input, hidden: hidden, select: select };
    root.removeAttribute('data-core-entity-select-failed');
    return root;
  }

  function mount(scope) { return rootNodes(scope).map(mountOne); }
  function setValue(root, item) {
    var instance = root && root.__coreEntitySelect;
    if (instance && item) instance.select(item);
  }

  window.CoreEntitySelect = { mount: mount, mountAll: mount, setValue: setValue };
  document.addEventListener('DOMContentLoaded', function () { mount(document); });
  if (document.body) {
    document.body.addEventListener('htmx:afterSwap', function (event) { mount(event.target || document); });
    document.body.addEventListener('htmx:afterSettle', function (event) { mount(event.target || document); });
  }
})();
