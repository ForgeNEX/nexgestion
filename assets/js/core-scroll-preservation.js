(function () {
  'use strict';

  var state = {
    latest: null,
    snapshots: typeof WeakMap !== 'undefined' ? new WeakMap() : null
  };

  function isElement(value) {
    return typeof Element !== 'undefined' && value instanceof Element;
  }

  function isHtmlElement(value) {
    return typeof HTMLElement !== 'undefined' && value instanceof HTMLElement;
  }

  function getScrollOwner(target) {
    var mainContent = document.getElementById('main-content');
    if (!isHtmlElement(mainContent)) {
      return null;
    }
    if (target === mainContent || (isElement(target) && (target.id === 'main-content' || target.closest('#main-content')))) {
      return mainContent;
    }
    return null;
  }

  function capture(target) {
    var owner = getScrollOwner(target);
    if (!isHtmlElement(owner)) {
      return null;
    }
    return {
      top: owner.scrollTop,
      left: owner.scrollLeft
    };
  }

  function resetToTop() {
    var owner = document.getElementById('main-content');
    if (!isHtmlElement(owner)) {
      return;
    }
    owner.scrollTop = 0;
    owner.scrollLeft = 0;
  }

  function restore(snapshot) {
    if (!snapshot) {
      return;
    }
    var owner = document.getElementById('main-content');
    if (!isHtmlElement(owner)) {
      return;
    }
    var maxTop = Math.max(0, owner.scrollHeight - owner.clientHeight);
    var maxLeft = Math.max(0, owner.scrollWidth - owner.clientWidth);
    owner.scrollTop = Math.min(Math.max(0, Number(snapshot.top) || 0), maxTop);
    owner.scrollLeft = Math.min(Math.max(0, Number(snapshot.left) || 0), maxLeft);
  }

  function getSnapshot(detail) {
    var xhr = detail && detail.xhr;
    if (xhr && state.snapshots) {
      var snapshot = state.snapshots.get(xhr);
      if (snapshot) {
        return snapshot;
      }
    }
    return state.latest;
  }

  function getSourceSwap(source) {
    if (!isElement(source)) {
      return '';
    }
    return source.getAttribute('hx-swap') || source.getAttribute('data-hx-swap') || '';
  }

  function restoreAfterLayout(detail) {
    if (!detail || !getScrollOwner(detail.target)) {
      return;
    }
    var snapshot = getSnapshot(detail);
    if (!snapshot || snapshot.skip) {
      return;
    }
    // NAVEGAR EMPIEZA POR EL PRINCIPIO. Preservar el scroll es lo correcto
    // cuando la pantalla se refresca sobre si misma -un filtro, una pagina de
    // tabla, un formulario-, pero NO cuando se cambia de pantalla: el menu de
    // la izquierda dejaba al usuario a mitad de la vista siguiente, a la
    // altura exacta desde la que habia pulsado.
    if (snapshot.allowTop) {
      resetToTop();
      if (typeof window.requestAnimationFrame === 'function') {
        window.requestAnimationFrame(resetToTop);
      }
      window.setTimeout(resetToTop, 0);
      return;
    }
    restore(snapshot);
    if (typeof window.requestAnimationFrame === 'function') {
      window.requestAnimationFrame(function () { restore(snapshot); });
    }
    window.setTimeout(function () { restore(snapshot); }, 0);
    window.setTimeout(function () { restore(snapshot); }, 60);
  }

  function sanitizeTopShow(detail) {
    var source = detail && detail.elt;
    var snapshot = getSnapshot(detail);
    if (snapshot && snapshot.allowTop) {
      return;
    }
    if (isElement(source) && source.closest('[data-scroll-allow-top="1"]')) {
      return;
    }

    var swap = '';
    if (detail && typeof detail.swapOverride === 'string') {
      swap = detail.swapOverride;
    } else if (detail && detail.etc && typeof detail.etc.swapOverride === 'string') {
      swap = detail.etc.swapOverride;
    } else if (isElement(source)) {
      swap = source.getAttribute('hx-swap') || source.getAttribute('data-hx-swap') || '';
    }
    if (!swap && snapshot && typeof snapshot.swap === 'string') {
      swap = snapshot.swap;
    }
    if (!/show:window:top/i.test(swap)) {
      return;
    }

    var sanitized = swap.replace(/\s+show:window:top\b/ig, '').trim();
    detail.swapOverride = sanitized || 'innerHTML';
  }

  function bind() {
    if (window.__crmScrollPreservationBound) {
      return;
    }
    window.__crmScrollPreservationBound = true;

    document.body.addEventListener('htmx:beforeRequest', function (event) {
      var detail = event && event.detail ? event.detail : {};
      var snapshot = capture(detail.target);
      if (!snapshot) {
        return;
      }
      var source = event && event.target;
      snapshot.swap = getSourceSwap(source);
      snapshot.allowTop = isElement(source) && !!source.closest('[data-scroll-allow-top="1"]');
      snapshot.skip = isElement(source) && !!source.closest('[data-scroll-preserve="false"]');
      state.latest = snapshot;
      if (detail.xhr && state.snapshots) {
        state.snapshots.set(detail.xhr, snapshot);
      }
    });

    document.body.addEventListener('htmx:beforeSwap', function (event) {
      sanitizeTopShow(event && event.detail ? event.detail : {});
    });

    document.body.addEventListener('htmx:afterSwap', function (event) {
      restoreAfterLayout(event && event.detail ? event.detail : {});
    });

    document.body.addEventListener('htmx:afterSettle', function (event) {
      var detail = event && event.detail ? event.detail : {};
      restoreAfterLayout(detail);
      if (detail.xhr && state.snapshots) {
        state.snapshots.delete(detail.xhr);
      }
    });
  }

  window.CoreScrollPreservation = {
    capture: capture,
    restore: restore,
    resetToTop: resetToTop,
    sanitizeTopShow: sanitizeTopShow,
    bind: bind
  };

  if (document.body) {
    bind();
  } else {
    document.addEventListener('DOMContentLoaded', bind, { once: true });
  }
})();
