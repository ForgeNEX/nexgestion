(function () {
  'use strict';
  if (window.CoreFloatingView) return;

  var root, titleNode, bodyNode, lastTrigger;

  function ensureRoot() {
    if (root) return root;
    root = document.createElement('div');
    root.id = 'core-floating-view-root';
    root.className = 'core-floating-view';
    root.hidden = true;
    root.innerHTML = '<div class="core-floating-view__backdrop" data-core-floating-view-close></div>' +
      '<section class="core-floating-view__dialog" role="dialog" aria-modal="true" aria-labelledby="core-floating-view-title">' +
      '<header class="core-floating-view__header"><div><p class="label-mono text-[10px] text-tertiary">HERRAMIENTA CONTEXTUAL</p><h2 id="core-floating-view-title" class="core-floating-view__title"></h2></div>' +
      '<div class="core-floating-view__actions"><a class="core-floating-view__full" target="_blank" rel="noopener">Abrir en página</a><button type="button" class="core-floating-view__close" aria-label="Cerrar" data-core-floating-view-close>×</button></div></header>' +
      '<div class="core-floating-view__body" data-core-floating-view-body></div></section>';
    document.body.appendChild(root);
    titleNode = root.querySelector('.core-floating-view__title');
    bodyNode = root.querySelector('[data-core-floating-view-body]');
    root.addEventListener('click', function (event) {
      if (event.target.closest('[data-core-floating-view-close]')) close();
    });
    return root;
  }

  function enhance(scope) {
    // HTMX ejecuta scripts de fragmento al hacer swap. Al usar fetch para un
    // modal debemos conservar ese contrato para vistas interactivas (calendarios,
    // gráficos, etc.) sin evaluar scripts ajenos al fragmento.
    scope.querySelectorAll('script[data-fragment-script]').forEach(function (source) {
      var executable = document.createElement('script');
      executable.text = source.textContent || '';
      document.body.appendChild(executable);
      executable.remove();
      source.remove();
    });
    if (window.CoreIcons && typeof window.CoreIcons.mount === 'function') window.CoreIcons.mount(scope);
    if (window.CoreSelect && typeof window.CoreSelect.mount === 'function') window.CoreSelect.mount(scope);
    document.body.dispatchEvent(new CustomEvent('htmx:afterSwap', { bubbles: true, detail: { target: scope } }));
  }

  function load(url, title) {
    ensureRoot();
    var requestUrl = String(url || '');
    if (!requestUrl) return;
    titleNode.textContent = title || 'Herramienta';
    root.querySelector('.core-floating-view__full').href = requestUrl.replace(/([?&])modal=1(?:&|$)/, '$1').replace(/[?&]$/, '');
    bodyNode.innerHTML = '<div class="core-floating-view__loading">Cargando…</div>';
    root.hidden = false;
    root.classList.add('is-open');
    document.body.classList.add('core-floating-view-open');
    fetch(requestUrl, { credentials: 'same-origin', headers: { 'HX-Request': 'true', 'X-Requested-With': 'XMLHttpRequest' } })
      .then(function (response) { if (!response.ok) throw new Error('No se pudo abrir la vista.'); return response.text(); })
      .then(function (html) { bodyNode.innerHTML = html; enhance(bodyNode); })
      .catch(function () { bodyNode.innerHTML = '<div class="core-floating-view__error">No se pudo cargar esta herramienta. Inténtalo de nuevo.</div>'; });
  }

  function open(options) {
    options = options || {};
    load(options.url, options.title);
  }

  function close() {
    if (!root || root.hidden) return;
    root.hidden = true;
    root.classList.remove('is-open');
    document.body.classList.remove('core-floating-view-open');
    if (lastTrigger && typeof lastTrigger.focus === 'function') lastTrigger.focus();
  }

  document.addEventListener('click', function (event) {
    var trigger = event.target.closest('[data-core-floating-view]');
    if (!trigger) return;
    event.preventDefault();
    event.stopImmediatePropagation();
    lastTrigger = trigger;
    open({ url: trigger.dataset.coreFloatingViewUrl || trigger.getAttribute('href'), title: trigger.dataset.coreFloatingViewTitle || trigger.getAttribute('data-view-title') || trigger.textContent.trim() });
  }, true);

  document.addEventListener('submit', function (event) {
    var form = event.target.closest('form[data-core-floating-view-form]');
    if (!form) return;
    event.preventDefault();
    var query = new URLSearchParams(new FormData(form));
    var separator = form.action.indexOf('?') === -1 ? '?' : '&';
    load(form.action + separator + query.toString(), titleNode ? titleNode.textContent : 'Herramienta');
  });

  document.addEventListener('keydown', function (event) { if (event.key === 'Escape') close(); });
  window.CoreFloatingView = { open: open, close: close };
})();
