(() => {
  if (window.CoreSplit) return;
  const makeGutter = (direction = 'horizontal') => {
    const el = document.createElement('div');
    el.className = `core-split-gutter core-split-gutter-${direction}`;
    return el;
  };

  const init = (selectors, options = {}) => {
    if (typeof window.Split !== 'function') return null;
    const merged = Object.assign({
      direction: 'horizontal',
      gutterSize: 10,
      minSize: [320, 320],
      sizes: [58, 42],
      gutter: (_idx, direction) => makeGutter(direction),
    }, options || {});
    return window.Split(selectors, merged);
  };

  window.CoreSplit = { init };
})();
