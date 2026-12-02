(function () {
  'use strict';

  if (window.CoreThemeRuntime) return;

  var allowedAttributes = [
    'data-ds-v2', 'data-ds-theme', 'data-ds-appearance', 'data-ds-preset',
    'data-ds-button', 'data-ds-card', 'data-ds-table', 'data-ds-layout-shell',
    'data-ds-navigation-surface', 'data-ds-dashboard-surface', 'data-ds-dashboard-kpi',
    'data-ds-dashboard-panels', 'data-ds-layout-dashboard', 'data-ds-list',
    'data-ds-detail', 'data-ds-form', 'data-ds-overlay', 'data-ds-density',
    'data-ds-layout-list', 'data-ds-layout-detail', 'data-ds-layout-mode'
  ];

  function ensureStyle() {
    var style = document.getElementById('theme-v2-runtime-inline');
    if (!style) {
      style = document.createElement('style');
      style.id = 'theme-v2-runtime-inline';
      document.head.appendChild(style);
    }
    return style;
  }

  function ensureFontsLink() {
    var link = document.getElementById('theme-fonts-link');
    if (!link) {
      link = document.createElement('link');
      link.id = 'theme-fonts-link';
      link.rel = 'stylesheet';
      document.head.appendChild(link);
    }
    return link;
  }

  function apply(payload) {
    if (!payload || typeof payload !== 'object') return false;

    var root = document.documentElement;
    var attributes = payload.attributes && typeof payload.attributes === 'object' ? payload.attributes : {};
    allowedAttributes.forEach(function (name) {
      if (Object.prototype.hasOwnProperty.call(attributes, name)) {
        root.setAttribute(name, String(attributes[name]));
      }
    });

    var variables = payload.variables && typeof payload.variables === 'object' ? payload.variables : {};
    Object.keys(variables).forEach(function (name) {
      if (/^--[a-z0-9-]+$/i.test(name) && String(variables[name] || '').trim() !== '') {
        root.style.setProperty(name, String(variables[name]));
      }
    });

    ensureStyle().textContent = String(payload.css || '');

    var fontsHref = String(payload.fontsHref || '').trim();
    if (fontsHref) ensureFontsLink().setAttribute('href', fontsHref);

    var browserColor = String(payload.browserColor || '').trim();
    if (/^#[0-9a-f]{6}$/i.test(browserColor)) {
      var themeColor = document.querySelector('meta[name="theme-color"]');
      if (!themeColor) {
        themeColor = document.createElement('meta');
        themeColor.name = 'theme-color';
        document.head.appendChild(themeColor);
      }
      themeColor.content = browserColor;
    }

    var logoColor = String(payload.logoColor || '').trim();
    if (document.body && logoColor) {
      document.body.style.setProperty('--crm-logo-color', logoColor);
    }

    document.dispatchEvent(new CustomEvent('crm:theme-applied', {
      detail: {
        slug: String(payload.slug || ''),
        appearance: String(payload.appearance || '')
      }
    }));
    return true;
  }

  function refreshTopbar(url) {
    var target = document.getElementById('topbar-icons-container');
    if (!url || !target || !window.htmx || typeof window.htmx.ajax !== 'function') return;
    window.htmx.ajax('GET', url, { target: '#topbar-icons-container', swap: 'innerHTML' });
  }

  async function toggle(button) {
    if (!button || button.disabled) return false;
    var slug = String(button.getAttribute('data-theme-toggle-slug') || '').trim();
    var url = String(button.getAttribute('data-theme-toggle-url') || '').trim();
    if (!slug || !url) return false;

    button.disabled = true;
    button.setAttribute('aria-busy', 'true');
    try {
      var response = await window.fetch(url, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ key: 'theme_slug', value: slug })
      });
      var payload = await response.json();
      if (!response.ok || !payload || !payload.ok || !payload.theme_runtime || !apply(payload.theme_runtime)) {
        throw new Error((payload && payload.error) || 'No se pudo cambiar el modo visual.');
      }
      refreshTopbar(String(button.getAttribute('data-theme-toggle-refresh-url') || '').trim());
      if (window.CorePines && typeof window.CorePines.toast === 'function') {
        window.CorePines.toast(payload.theme_runtime.appearance === 'dark' ? 'Modo oscuro activado.' : 'Modo claro activado.', 'success');
      }
      return true;
    } catch (error) {
      if (window.CorePines && typeof window.CorePines.toast === 'function') {
        window.CorePines.toast((error && error.message) || 'No se pudo cambiar el modo visual.', 'error');
      }
      return false;
    } finally {
      button.disabled = false;
      button.removeAttribute('aria-busy');
    }
  }

  document.addEventListener('click', function (event) {
    var button = event.target && event.target.closest ? event.target.closest('[data-theme-toggle="1"]') : null;
    if (!button) return;
    event.preventDefault();
    toggle(button);
  });

  window.CoreThemeRuntime = { version: 2, apply: apply, toggle: toggle };
})();
