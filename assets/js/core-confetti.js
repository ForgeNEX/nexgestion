(function () {
  if (window.CoreConfetti) return;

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
      if (localStorage.getItem('crm_ui_confetti_enabled') === '0') return false;
    } catch (_) {}
    return !reducedMotion();
  }

  function fire(opts) {
    if (!enabled()) return;
    if (typeof window.confetti !== 'function') {
      if (window.CRMAssetLoader && typeof window.CRMAssetLoader.load === 'function') {
        window.CRMAssetLoader.load('confetti').then(function () {
          fire(opts);
        }).catch(function (error) {
          console.warn('CoreConfetti no pudo cargar canvas-confetti', error);
        });
      }
      return;
    }
    try {
      window.confetti(Object.assign({
        particleCount: 80,
        spread: 65,
        startVelocity: 35,
        origin: { y: 0.72 }
      }, opts || {}));
    } catch (_) {}
  }

  function success() {
    fire({ particleCount: 65, spread: 58, origin: { x: 0.46, y: 0.72 } });
    fire({ particleCount: 65, spread: 58, origin: { x: 0.54, y: 0.72 } });
  }

  document.addEventListener('crm:celebrate', function () { success(); });

  document.body.addEventListener('htmx:afterSwap', function (event) {
    const target = event && event.target instanceof HTMLElement ? event.target : null;
    if (!target) return;
    const marker = target.querySelector('[data-confetti-once="1"]');
    if (!marker || marker.dataset.confettiDone === '1') return;
    marker.dataset.confettiDone = '1';
    success();
  });

  window.CoreConfetti = {
    fire: fire,
    success: success
  };
})();
