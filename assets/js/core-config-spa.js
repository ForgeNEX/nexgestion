(function () {
  'use strict';

  var shellSelector = '[data-admin-settings-shell="1"]';
  var targetSelector = '#config-seccion';

  function isElement(value) {
    return typeof Element !== 'undefined' && value instanceof Element;
  }

  function isConfigurationElement(value) {
    if (isElement(value) && value.closest(shellSelector + ', ' + targetSelector + ', [data-config-spa="1"]')) {
      return true;
    }

    try {
      return new URL(window.location.href).searchParams.get('view') === 'configuracion';
    } catch (_) {
      return false;
    }
  }

  function getTarget() {
    return document.querySelector(targetSelector);
  }

  function request(routerUrl, options) {
    var url = String(routerUrl || '').trim();
    var opts = options && typeof options === 'object' ? options : {};
    var target = String(opts.target || targetSelector);
    var pushUrl = String(opts.pushUrl || '').trim();
    var indicator = String(opts.indicator || '').trim();

    if (!url) {
      return false;
    }

    if (typeof window.crmOpenView === 'function') {
      return window.crmOpenView(url, {
        target: target,
        swap: String(opts.swap || 'innerHTML'),
        fresh: opts.fresh !== false,
        replaceUrl: pushUrl,
        fallbackUrl: pushUrl,
        indicator: indicator
      });
    }

    if (pushUrl || indicator || !window.htmx || typeof window.htmx.ajax !== 'function') {
      return false;
    }

    window.htmx.ajax('GET', url, {
      target: target,
      swap: String(opts.swap || 'innerHTML')
    });
    return true;
  }

  function reload(routerUrl, pushUrl) {
    return request(routerUrl, {
      pushUrl: pushUrl,
      target: targetSelector,
      swap: 'innerHTML'
    });
  }

  function reloadCurrentSection(section, extraParams) {
    var current;
    try {
      current = new URL(window.location.href);
    } catch (_) {
      return false;
    }

    var sectionName = String(section || current.searchParams.get('section') || 'configuracion_temas').trim();
    if (!sectionName) {
      sectionName = 'configuracion_temas';
    }

    var routerUrl = new URL('router.php', current);
    var pushUrl = new URL('admin.php', current);
    current.searchParams.forEach(function (value, key) {
      if (key !== 'view' && key !== 'section') {
        routerUrl.searchParams.set(key, value);
        if (key.charAt(0) !== '_') {
          pushUrl.searchParams.set(key, value);
        }
      }
    });
    routerUrl.searchParams.set('view', sectionName);
    routerUrl.searchParams.set('section', sectionName);
    pushUrl.searchParams.set('view', 'configuracion');
    pushUrl.searchParams.set('section', sectionName);

    if (extraParams && typeof extraParams === 'object') {
      Object.keys(extraParams).forEach(function (key) {
        var value = extraParams[key];
        if (value === null || typeof value === 'undefined' || value === '') {
          routerUrl.searchParams.delete(key);
          pushUrl.searchParams.delete(key);
          return;
        }
        routerUrl.searchParams.set(key, String(value));
        if (key.charAt(0) === '_') {
          pushUrl.searchParams.delete(key);
        } else {
          pushUrl.searchParams.set(key, String(value));
        }
      });
    }

    return reload(routerUrl.pathname + routerUrl.search, pushUrl.pathname + pushUrl.search);
  }

  window.CoreConfigSpa = {
    targetSelector: targetSelector,
    getTarget: getTarget,
    isConfigurationElement: isConfigurationElement,
    request: request,
    reload: reload,
    reloadCurrentSection: reloadCurrentSection
  };

  document.addEventListener('htmx:afterSwap', function (event) {
    var target = event && event.target;
    if (typeof HTMLElement === 'undefined' || !(target instanceof HTMLElement)) {
      return;
    }
    if (target.id !== 'config-seccion' && !target.closest(targetSelector)) {
      return;
    }
    document.body.dispatchEvent(new CustomEvent('crm:configuration-updated', {
      detail: { target: target }
    }));
  });

  document.body.addEventListener('htmx:beforeSwap', function (event) {
    var detail = event && event.detail ? event.detail : {};
    var target = detail.target;
    if (!isElement(target) || target.id !== 'config-seccion') {
      return;
    }
    var path = String((detail.requestConfig && detail.requestConfig.path) || (detail.pathInfo && detail.pathInfo.requestPath) || '').toLowerCase();
    var isPermissionToggle = (path.indexOf('action=toggle_access') !== -1 || path.indexOf('action=toggle_permission') !== -1)
      && (path.indexOf('view=configuracion_seguridad') !== -1 || path.indexOf('view=configuracion_modulos') !== -1);
    if (isPermissionToggle) {
      // Compatibilidad defensiva: una respuesta antigua que intente devolver
      // toda Seguridad no puede anidarse dentro de #config-seccion.
      detail.shouldSwap = false;
    }
  });
})();
