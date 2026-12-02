(function (window, document) {
  'use strict';

  const existing = window.__workspaceBreadcrumbRuntime;
  if (existing) {
    existing.update();
    return;
  }

  const runtime = {
    bound: false,
    catalog: null,

    readCatalog() {
      if (this.catalog) return this.catalog;
      const source = document.getElementById('workspace-breadcrumb-catalog');
      try {
        this.catalog = JSON.parse(source?.textContent || '{}');
      } catch (_) {
        this.catalog = {};
      }
      return this.catalog;
    },

    currentView() {
      try {
        return String(new URLSearchParams(window.location.search).get('view') || 'dashboard').toLowerCase();
      } catch (_) {
        return 'dashboard';
      }
    },

    fallbackLabel(view) {
      return String(view || 'dashboard')
        .replace(/[_-]+/g, ' ')
        .replace(/\b\w/g, (letter) => letter.toUpperCase());
    },

    entityLabel() {
      const source = document.querySelector('#main-content [data-workspace-breadcrumb-label]');
      return String(source?.getAttribute('data-workspace-breadcrumb-label') || '').trim();
    },

    update() {
      const root = document.getElementById('workspace-breadcrumb');
      if (!root) return;

      const view = this.currentView();
      const context = this.readCatalog()[view] || {
        module_label: 'CRM',
        view_label: this.fallbackLabel(view),
        home_view: 'dashboard',
        root_view: 'dashboard',
        parent_view: 'dashboard',
        parent_label: 'CRM',
      };
      const moduleLabel = String(context.module_label || 'CRM');
      const viewLabel = String(context.view_label || this.fallbackLabel(view));
      const currentLabel = this.entityLabel() || viewLabel;
      const rootView = String(context.root_view || 'dashboard').toLowerCase();
      const parentView = String(context.parent_view || context.root_view || 'dashboard').toLowerCase();
      const parentLabel = String(context.parent_label || moduleLabel);
      const homeView = String(context.home_view || 'dashboard').toLowerCase();
      const rootRouter = `router.php?view=${encodeURIComponent(homeView)}`;
      const rootPush = `admin.php?view=${encodeURIComponent(homeView)}`;
      const parentRouter = `router.php?view=${encodeURIComponent(parentView)}`;
      const parentPush = `admin.php?view=${encodeURIComponent(parentView)}`;
      const hasVisibleAncestor = parentView !== '' && parentView !== view && parentView !== rootView;
      const contextNav = document.getElementById('workspace-context-nav');
      if (contextNav) {
        const isCrmDashboard = view === 'dashboard' && rootView === 'dashboard';
        contextNav.classList.toggle('workspace-context-nav--placeholder', isCrmDashboard);
        contextNav.setAttribute('aria-hidden', isCrmDashboard ? 'true' : 'false');
      }

      root.querySelectorAll('[data-workspace-breadcrumb-module]')
        .forEach((node) => { node.textContent = moduleLabel; });
      root.querySelectorAll('[data-workspace-breadcrumb-view]')
        .forEach((node) => { node.textContent = currentLabel; });

      const rootLink = root.querySelector('[data-workspace-breadcrumb-root-link]');
      if (rootLink) {
        rootLink.setAttribute('href', rootPush);
        rootLink.setAttribute('hx-get', rootRouter);
        rootLink.setAttribute('hx-push-url', rootPush);
        rootLink.setAttribute('aria-label', 'Ir al Panel');
      }

      const ancestorItem = root.querySelector('[data-workspace-breadcrumb-ancestor-item]');
      if (ancestorItem) ancestorItem.hidden = !hasVisibleAncestor;
      const ancestorSeparator = root.querySelector('[data-workspace-breadcrumb-ancestor-separator]');
      if (ancestorSeparator) ancestorSeparator.hidden = !hasVisibleAncestor;
      const ancestorLink = root.querySelector('[data-workspace-breadcrumb-ancestor-link]');
      if (ancestorLink) {
        ancestorLink.textContent = hasVisibleAncestor ? parentLabel : '';
        ancestorLink.setAttribute('href', parentPush);
        ancestorLink.setAttribute('hx-get', parentRouter);
        ancestorLink.setAttribute('hx-push-url', parentPush);
      }
    },

    scheduleUpdate() {
      window.requestAnimationFrame(() => this.update());
    },

    navigate(event) {
      if (event.defaultPrevented
        || event.button !== 0
        || event.metaKey
        || event.ctrlKey
        || event.shiftKey
        || event.altKey) {
        return;
      }

      const target = event.target;
      const link = target instanceof Element
        ? target.closest('a[data-workspace-breadcrumb-root-link], a[data-workspace-breadcrumb-ancestor-link]')
        : null;
      if (!link || !link.closest('#workspace-breadcrumb')) return;

      const htmx = window.htmx;
      const routerUrl = String(link.getAttribute('hx-get') || '').trim();
      if (routerUrl === '' || !htmx || typeof htmx.ajax !== 'function') return;

      // La topbar no se reemplaza durante un swap. HTMX registra la URL de
      // `hx-get` al montar el enlace, así que cambiar sólo el atributo dejaría
      // su listener apuntando a la primera vista del shell. Esta captura usa
      // la URL resuelta en el clic y conserva `href` como fallback sin HTMX.
      event.preventDefault();
      event.stopPropagation();
      htmx.ajax('GET', routerUrl, {
        source: link,
        target: '#main-content',
        swap: 'innerHTML',
      });
    },

    bind() {
      if (this.bound) return;
      this.bound = true;
      document.addEventListener('DOMContentLoaded', () => this.update());
      document.addEventListener('click', (event) => this.navigate(event), true);
      document.body.addEventListener('htmx:afterSwap', (event) => {
        const swapTarget = event.detail?.target || event.target;
        if (swapTarget?.id === 'main-content') this.scheduleUpdate();
      });
      window.addEventListener('popstate', () => this.scheduleUpdate());
    },
  };

  window.__workspaceBreadcrumbRuntime = runtime;
  runtime.bind();
  runtime.update();
})(window, document);
