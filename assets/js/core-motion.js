(function () {
  if (window.CoreMotion) return;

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

  function animateFn() {
    if (typeof window.animate === 'function') return window.animate;
    if (window.Motion && typeof window.Motion.animate === 'function') return window.Motion.animate;
    return null;
  }

  function loadMotion() {
    if (!window.CRMAssetLoader || typeof window.CRMAssetLoader.load !== 'function') {
      return Promise.resolve(false);
    }
    return window.CRMAssetLoader.load('motion').then(function () { return true; }).catch(function (error) {
      console.warn('CoreMotion no pudo cargar Motion', error);
      return false;
    });
  }

  function pop(el) {
    const animate = animateFn();
    if (!enabled() || !el || !(el instanceof HTMLElement)) return;
    if (!animate) {
      loadMotion().then(function (loaded) { if (loaded) pop(el); });
      return;
    }
    try {
      animate(el, { transform: ['scale(1)', 'scale(0.96)', 'scale(1)'] }, { duration: 0.28, easing: 'ease-out' });
    } catch (_) {}
  }

  function reveal(el) {
    const animate = animateFn();
    if (el && el instanceof HTMLElement && el.matches('[data-layout-item]')) return;
    if (!enabled() || !el || !(el instanceof HTMLElement)) return;
    if (el.dataset.motionRevealDone === '1') return;
    if (!animate) {
      loadMotion().then(function (loaded) { if (loaded) reveal(el); });
      return;
    }
    try {
      animate(el, { opacity: [0, 1], transform: ['translateY(8px)', 'translateY(0px)'] }, { duration: 0.24, easing: 'ease-out' });
      el.dataset.motionRevealDone = '1';
    } catch (_) {}
  }

  function bindPop(selector) {
    document.querySelectorAll(selector).forEach(function (node) {
      if (!(node instanceof HTMLElement) || node.dataset.motionPopReady === '1') return;
      node.dataset.motionPopReady = '1';
      node.addEventListener('click', function () { pop(node); }, { passive: true });
    });
  }

  function autoMount(root) {
    const scope = root instanceof HTMLElement ? root : document;
    scope.querySelectorAll('[data-motion-reveal]').forEach(function (node) { reveal(node); });
    bindPop('[data-motion-pop]');
  }

  document.addEventListener('DOMContentLoaded', function () {
    autoMount(document);
  });

  document.body.addEventListener('htmx:afterSwap', function (event) {
    const target = event && event.target instanceof HTMLElement ? event.target : null;
    autoMount(target || document);
  });

  window.CoreMotion = {
    pop: pop,
    reveal: reveal,
    autoMount: autoMount
  };
})();
