(function () {
  if (window.CoreAutoAnimate) return;
  var loaderPromise = null;
  var moduleAutoAnimate = null;

  function reducedMotion() {
    try {
      return document.documentElement.dataset.a11yReduceMotion === 'true'
        || !!(window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches);
    } catch (_) {
      return false;
    }
  }

  function enabled() {
    try {
      if (localStorage.getItem('crm_ui_motion_enabled') === '0') return false;
    } catch (_) {}
    return !reducedMotion();
  }

  function getFn() {
    if (typeof window.autoAnimate === 'function') return window.autoAnimate;
    if (window.AutoAnimate && typeof window.AutoAnimate.autoAnimate === 'function') {
      return window.AutoAnimate.autoAnimate;
    }
    if (typeof moduleAutoAnimate === 'function') return moduleAutoAnimate;
    return null;
  }

  function ensureLoaded() {
    if (getFn()) return Promise.resolve(getFn());
    if (loaderPromise) return loaderPromise;
    loaderPromise = import('../vendor/auto-animate/auto-animate.min.js')
      .then(function (mod) {
        moduleAutoAnimate = (mod && typeof mod.default === 'function') ? mod.default : null;
        return getFn();
      })
      .catch(function () {
        moduleAutoAnimate = null;
        return null;
      });
    return loaderPromise;
  }

  function mount(el) {
    if (!enabled() || !el || !(el instanceof HTMLElement)) return false;
    if (el.dataset.autoAnimateReady === '1') return true;
    const fn = getFn();
    if (!fn) return false;
    try {
      fn(el, { duration: 180, easing: 'ease-out' });
      el.dataset.autoAnimateReady = '1';
      return true;
    } catch (_) {
      return false;
    }
  }

  function autoMount(root) {
    if (!enabled()) return;
    const scope = root instanceof HTMLElement ? root : document;
    scope.querySelectorAll('[data-auto-animate]').forEach(function (node) { mount(node); });
  }

  document.addEventListener('DOMContentLoaded', function () {
    ensureLoaded().finally(function () {
      autoMount(document);
    });
  });

  document.body.addEventListener('htmx:afterSwap', function (event) {
    const target = event && event.target instanceof HTMLElement ? event.target : null;
    ensureLoaded().finally(function () {
      autoMount(target || document);
    });
  });

  window.CoreAutoAnimate = {
    mount: mount,
    autoMount: autoMount
  };
})();
