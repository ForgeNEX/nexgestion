(function () {
  if (window.CoreTagify) return;

  function parseCsv(value) {
    return String(value || '')
      .split(',')
      .map(function (item) { return item.trim(); })
      .filter(function (item) { return item !== ''; });
  }

  function initInput(input, options) {
    if (!input || typeof window.Tagify !== 'function') return null;
    if (input._coreTagifyInstance) return input._coreTagifyInstance;

    const whitelist = Array.isArray(options && options.whitelist) ? options.whitelist : [];
    const tagTextProp = String(options && options.tagTextProp || 'value');
    const dropdownEnabledRaw = parseInt(String((options && options.dropdownEnabled) ?? '1'), 10);
    const dropdownEnabled = Number.isFinite(dropdownEnabledRaw) ? Math.max(0, dropdownEnabledRaw) : 1;
    const initial = parseCsv(input.value || '');
    const instance = new window.Tagify(input, {
      trim: true,
      duplicates: false,
      enforceWhitelist: false,
      tagTextProp: tagTextProp,
      whitelist: whitelist,
      maxTags: Math.max(1, parseInt(String(options && options.maxTags || '50'), 10) || 50),
      dropdown: {
        enabled: dropdownEnabled,
        closeOnSelect: false,
        fuzzySearch: true,
        searchKeys: ['name', 'searchBy', 'email', 'value'],
        maxItems: 20
      }
    });

    // Tagify replaces the source input with its own scope. Mark that generated
    // control as a Core primitive so its visual adapter is independent from
    // the utility classes the source input happened to have before mounting.
    if (instance && instance.DOM && instance.DOM.scope instanceof HTMLElement) {
      instance.DOM.scope.setAttribute('data-core-tagify', '1');
    }
    input.setAttribute('data-core-tagify-source', '1');

    if (initial.length > 0) {
      instance.removeAllTags();
      instance.addTags(initial);
    }

    input._coreTagifyInstance = instance;
    return instance;
  }

  window.CoreTagify = {
    initInput: initInput,
    parseCsv: parseCsv
  };
})();
