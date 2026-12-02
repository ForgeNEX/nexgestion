(function () {
  if (window.CoreSelect) return;

  var DEFAULT_PLACEHOLDER = 'Selecciona una opcion';

  function asInt(value, fallback) {
    var parsed = parseInt(String(value || ''), 10);
    return Number.isFinite(parsed) ? parsed : fallback;
  }

  function resolveLiveElement(el) {
    if (!el) return null;
    var id = String(el.id || '').trim();
    if (id !== '') {
      var current = document.getElementById(id);
      if (current) return current;
    }
    return el instanceof HTMLSelectElement ? el : null;
  }

  function optionListFromSelect(el) {
    if (!(el instanceof HTMLSelectElement)) return [];
    return Array.from(el.options || []).map(function (opt) {
      return {
        label: opt.textContent || opt.label || '',
        value: opt.value,
        selected: !!opt.selected,
        disabled: !!opt.disabled
      };
    });
  }

  function selectedValueFromSelect(el, multiple) {
    if (!(el instanceof HTMLSelectElement)) return multiple ? [] : '';
    if (multiple) {
      return Array.from(el.selectedOptions || []).map(function (opt) { return opt.value; });
    }
    return el.value || '';
  }

  function cloneOptions(options) {
    return (Array.isArray(options) ? options : []).map(function (opt) {
      return Object.assign({}, opt);
    });
  }

  function optionCatalog(el) {
    var live = resolveLiveElement(el);
    if (!live) return [];
    if (Array.isArray(live.__coreSelectOptionCatalog)) {
      return cloneOptions(live.__coreSelectOptionCatalog);
    }
    return optionListFromSelect(live);
  }

  function currentOptions(el) {
    var live = resolveLiveElement(el);
    if (!live) return [];
    if (Array.isArray(live.__coreSelectActiveOptions)) {
      return cloneOptions(live.__coreSelectActiveOptions);
    }
    return optionListFromSelect(live);
  }

  function replaceNativeOptions(select, options) {
    if (!(select instanceof HTMLSelectElement)) return;
    select.innerHTML = '';
    cloneOptions(options).forEach(function (item) {
      var option = document.createElement('option');
      option.value = String(item.value == null ? '' : item.value);
      option.textContent = String(item.label || '');
      option.disabled = !!item.disabled;
      option.selected = !!item.selected;
      select.appendChild(option);
    });
  }

  function explicitEngine(el) {
    var live = resolveLiveElement(el);
    if (!(live instanceof HTMLSelectElement)) return '';
    var own = String(live.dataset.coreSelectEngine || '').trim().toLowerCase();
    if (own === 'native' || own === 'pines') return own;
    var boundary = live.closest ? live.closest('[data-core-select-engine]') : null;
    if (boundary && boundary !== live) {
      var inherited = String(boundary.dataset.coreSelectEngine || '').trim().toLowerCase();
      if (inherited === 'native' || inherited === 'pines') return inherited;
    }
    if (live.multiple) return 'native';
    if (String(live.dataset.coreSelectSearch || '').trim().toLowerCase() === 'true') return 'pines';
    if (asInt(live.dataset.coreSelectOptionsCount, 0) >= 12 || optionListFromSelect(live).length >= 12) return 'pines';
    return 'native';
  }

  function selectedLabels(select) {
    var options = Array.from(select.selectedOptions || []);
    if (options.length === 0) return '';
    return options.map(function (option) { return option.textContent || option.label || option.value; }).join(', ');
  }

  function placeholderFor(select) {
    return String(
      select.dataset.coreSelectPlaceholder ||
      select.getAttribute('placeholder') ||
      DEFAULT_PLACEHOLDER
    );
  }

  function pinesWrapperFor(select) {
    return select && select.__coreSelectPinesWrapper ? select.__coreSelectPinesWrapper : null;
  }

  function closePines(wrapper) {
    if (!wrapper) return;
    wrapper.classList.remove('is-open');
    var menu = wrapper.querySelector('[data-core-select-pines-menu]');
    var trigger = wrapper.querySelector('[data-core-select-pines-trigger]');
    if (menu) menu.hidden = true;
    if (trigger) trigger.setAttribute('aria-expanded', 'false');
  }

  function closeOtherPines(except) {
    document.querySelectorAll('.core-select-pines.is-open').forEach(function (wrapper) {
      if (wrapper !== except) closePines(wrapper);
    });
  }

  function renderPines(select) {
    var wrapper = pinesWrapperFor(select);
    if (!wrapper) return;
    var triggerLabel = wrapper.querySelector('[data-core-select-pines-label]');
    var trigger = wrapper.querySelector('[data-core-select-pines-trigger]');
    var search = wrapper.querySelector('[data-core-select-pines-search]');
    var list = wrapper.querySelector('[data-core-select-pines-list]');
    if (!triggerLabel || !list) return;
    if (trigger) trigger.disabled = !!select.disabled;

    var selected = selectedLabels(select);
    triggerLabel.textContent = selected || placeholderFor(select);
    triggerLabel.classList.toggle('is-placeholder', selected === '');
    var query = search ? String(search.value || '').trim().toLocaleLowerCase() : '';
    var selectedState = selectedValueFromSelect(select, !!select.multiple);
    var selectedValues = Array.isArray(selectedState) ? selectedState : [selectedState];
    var options = currentOptions(select).map(function (option) {
      option.selected = selectedValues.map(String).indexOf(String(option.value == null ? '' : option.value)) !== -1;
      return option;
    }).filter(function (option) {
      if (!query) return true;
      return String(option.label || '').toLocaleLowerCase().indexOf(query) !== -1;
    });
    list.innerHTML = '';
    if (options.length === 0) {
      var empty = document.createElement('div');
      empty.className = 'core-select-pines__empty';
      empty.textContent = 'Sin resultados';
      list.appendChild(empty);
      return;
    }
    options.forEach(function (option) {
      var item = document.createElement('button');
      item.type = 'button';
      item.className = 'core-select-pines__option';
      item.setAttribute('role', 'option');
      item.dataset.value = String(option.value == null ? '' : option.value);
      item.setAttribute('aria-selected', option.selected ? 'true' : 'false');
      item.disabled = !!option.disabled;
      if (option.selected) item.classList.add('is-selected');
      item.textContent = String(option.label || '');
      item.addEventListener('click', function (event) {
        event.stopPropagation();
        var multiple = !!select.multiple;
        if (multiple) {
          var values = selectedValueFromSelect(select, true);
          var value = String(option.value == null ? '' : option.value);
          var next = values.indexOf(value) >= 0
            ? values.filter(function (itemValue) { return itemValue !== value; })
            : values.concat([value]);
          setValue(select, next);
        } else {
          setValue(select, option.value);
        }
        select.dispatchEvent(new Event('change', { bubbles: true }));
        if (!multiple) closePines(wrapper);
        renderPines(select);
      });
      list.appendChild(item);
    });
  }

  function openPines(select) {
    var wrapper = pinesWrapperFor(select);
    if (!wrapper) return;
    closeOtherPines(wrapper);
    wrapper.classList.add('is-open');
    var menu = wrapper.querySelector('[data-core-select-pines-menu]');
    var trigger = wrapper.querySelector('[data-core-select-pines-trigger]');
    var search = wrapper.querySelector('[data-core-select-pines-search]');
    if (menu) menu.hidden = false;
    if (trigger) trigger.setAttribute('aria-expanded', 'true');
    renderPines(select);
    if (search) {
      search.focus();
      search.select();
    }
  }

  function initPinesOne(el) {
    var select = resolveLiveElement(el);
    if (!(select instanceof HTMLSelectElement)) return null;
    if (!Array.isArray(select.__coreSelectOptionCatalog)) {
      select.__coreSelectOptionCatalog = optionListFromSelect(select);
    }
    if (!Object.prototype.hasOwnProperty.call(select, '__coreSelectDefaultValue')) {
      select.__coreSelectDefaultValue = selectedValueFromSelect(select, !!select.multiple);
    }
    var wrapper = pinesWrapperFor(select);
    if (!wrapper) {
      wrapper = document.createElement('div');
      wrapper.className = 'core-select-pines';
      wrapper.setAttribute('data-core-select-pines', '1');
      Array.from(select.classList || []).filter(function (className) {
        return /^mt-(?:[0-9]+|px|auto)$/.test(className);
      }).forEach(function (className) { wrapper.classList.add(className); });
      if (select.parentNode) select.parentNode.insertBefore(wrapper, select);
      wrapper.appendChild(select);

      var trigger = document.createElement('button');
      trigger.type = 'button';
      trigger.className = 'core-select-pines__trigger';
      trigger.setAttribute('data-core-select-pines-trigger', '1');
      trigger.setAttribute('aria-haspopup', 'listbox');
      trigger.setAttribute('aria-expanded', 'false');
      trigger.setAttribute('aria-label', placeholderFor(select));
      var label = document.createElement('span');
      label.className = 'core-select-pines__label';
      label.setAttribute('data-core-select-pines-label', '1');
      var arrow = document.createElement('span');
      arrow.className = 'core-select-pines__arrow';
      arrow.setAttribute('aria-hidden', 'true');
      arrow.textContent = '⌄';
      trigger.appendChild(label);
      trigger.appendChild(arrow);

      var menu = document.createElement('div');
      menu.className = 'core-select-pines__menu';
      menu.setAttribute('data-core-select-pines-menu', '1');
      menu.hidden = true;
      var search = document.createElement('input');
      search.type = 'search';
      search.className = 'core-select-pines__search';
      search.setAttribute('data-core-select-pines-search', '1');
      search.setAttribute('aria-label', 'Buscar opciones');
      search.placeholder = 'Buscar…';
      var list = document.createElement('div');
      list.className = 'core-select-pines__list';
      list.setAttribute('data-core-select-pines-list', '1');
      list.setAttribute('role', 'listbox');
      if (select.multiple) list.setAttribute('aria-multiselectable', 'true');
      menu.appendChild(search);
      menu.appendChild(list);
      wrapper.appendChild(trigger);
      wrapper.appendChild(menu);
      select.__coreSelectPinesWrapper = wrapper;
      select.__coreSelectPinesOriginalTabIndex = select.getAttribute('tabindex');
      select.__coreSelectPinesOriginalAriaHidden = select.getAttribute('aria-hidden');
      select.classList.add('core-select-pines-source');
      select.setAttribute('aria-hidden', 'true');
      select.tabIndex = -1;
      trigger.addEventListener('click', function () {
        if (wrapper.classList.contains('is-open')) closePines(wrapper);
        else openPines(select);
      });
      trigger.addEventListener('keydown', function (event) {
        if (event.key === 'ArrowDown' || event.key === 'Enter' || event.key === ' ') {
          event.preventDefault();
          openPines(select);
        }
        if (event.key === 'Escape') closePines(wrapper);
      });
      search.addEventListener('input', function () { renderPines(select); });
      search.addEventListener('keydown', function (event) {
        if (event.key === 'Escape') {
          event.preventDefault();
          closePines(wrapper);
          trigger.focus();
        }
        if (event.key === 'ArrowDown') {
          var first = list.querySelector('.core-select-pines__option:not(:disabled)');
          if (first) {
            event.preventDefault();
            first.focus();
          }
        }
      });
    }
    select.dataset.coreSelectMounted = '1';
    select.dataset.coreSelectEngine = 'pines';
    select.removeAttribute('data-core-select-failed');
    renderPines(select);
    return select;
  }

  function initNativeOne(el) {
    var live = resolveLiveElement(el);
    if (!(live instanceof HTMLSelectElement)) return null;
    if (!Array.isArray(live.__coreSelectOptionCatalog)) {
      live.__coreSelectOptionCatalog = optionListFromSelect(live);
    }
    if (!Object.prototype.hasOwnProperty.call(live, '__coreSelectDefaultValue')) {
      live.__coreSelectDefaultValue = selectedValueFromSelect(live, !!live.multiple);
    }
    live.dataset.coreSelectMounted = '1';
    live.dataset.coreSelectEngine = 'native';
    live.removeAttribute('data-core-select-failed');
    return live;
  }

  function initOne(el) {
    return explicitEngine(el) === 'pines' ? initPinesOne(el) : initNativeOne(el);
  }

  function selectNodes(root) {
    var scope = root || document;
    var nodes = [];
    if (scope instanceof HTMLSelectElement && scope.matches('select[data-core-select]')) nodes.push(scope);
    if (scope.querySelectorAll) {
      scope.querySelectorAll('select[data-core-select]').forEach(function (node) {
        if (nodes.indexOf(node) === -1) nodes.push(node);
      });
    }
    return nodes;
  }

  function mount(root) {
    var nodes = selectNodes(root);
    nodes.forEach(initOne);
    return Promise.resolve(nodes);
  }

  function remount(root) {
    var nodes = selectNodes(root);
    nodes.forEach(function (node) {
      destroyOne(node);
      initOne(node);
    });
    return Promise.resolve(nodes);
  }

  function sync(root) {
    selectNodes(root).forEach(function (node) {
      var live = initOne(node);
      if (!live) return;
      setValue(live, selectedValueFromSelect(live, !!live.multiple));
    });
  }

  function getValue(el) {
    var live = resolveLiveElement(el);
    return selectedValueFromSelect(live, !!(live && live.multiple));
  }

  function setValue(el, value) {
    var live = resolveLiveElement(el);
    if (!(live instanceof HTMLSelectElement)) return;
    if (live.multiple) {
      var selectedValues = (Array.isArray(value) ? value : [value]).map(function (item) {
        return String(item == null ? '' : item);
      });
      Array.from(live.options || []).forEach(function (option) {
        option.selected = selectedValues.indexOf(String(option.value)) !== -1;
      });
    } else {
      live.value = value == null ? '' : String(value);
    }
    var hasSelection = Array.isArray(value)
      ? value.some(function (item) { return String(item == null ? '' : item).trim() !== ''; })
      : String(value == null ? '' : value).trim() !== '';
    if (hasSelection && live.classList) {
      live.classList.remove('has-error');
      live.removeAttribute('aria-invalid');
    }
    if (explicitEngine(live) === 'pines') renderPines(live);
  }

  function setOptions(el, options, selectedValue) {
    if (!Array.isArray(options)) return;
    var live = resolveLiveElement(el);
    if (!(live instanceof HTMLSelectElement)) return;
    if (!Array.isArray(live.__coreSelectOptionCatalog)) {
      live.__coreSelectOptionCatalog = optionListFromSelect(live);
    }
    live.__coreSelectActiveOptions = cloneOptions(options);
    replaceNativeOptions(live, options);
    if (typeof selectedValue !== 'undefined') setValue(live, selectedValue);
    else if (explicitEngine(live) === 'pines') renderPines(live);
  }

  function reset(root) {
    selectNodes(root).forEach(function (node) {
      var live = initOne(node);
      if (!live || !Object.prototype.hasOwnProperty.call(live, '__coreSelectDefaultValue')) return;
      setValue(live, live.__coreSelectDefaultValue);
    });
  }

  function destroyOne(el) {
    var live = resolveLiveElement(el);
    if (!(live instanceof HTMLSelectElement)) return;
    var wrapper = pinesWrapperFor(live);
    if (wrapper && wrapper.parentNode) {
      wrapper.parentNode.insertBefore(live, wrapper);
      wrapper.parentNode.removeChild(wrapper);
      live.__coreSelectPinesWrapper = null;
      live.classList.remove('core-select-pines-source');
      if (live.__coreSelectPinesOriginalAriaHidden === null) live.removeAttribute('aria-hidden');
      else if (typeof live.__coreSelectPinesOriginalAriaHidden !== 'undefined') live.setAttribute('aria-hidden', live.__coreSelectPinesOriginalAriaHidden);
      if (live.__coreSelectPinesOriginalTabIndex === null) live.removeAttribute('tabindex');
      else if (typeof live.__coreSelectPinesOriginalTabIndex !== 'undefined') live.setAttribute('tabindex', live.__coreSelectPinesOriginalTabIndex);
    }
    live.removeAttribute('data-core-select-mounted');
    live.removeAttribute('data-core-select-failed');
  }

  window.CoreSelect = {
    mount: mount,
    mountAll: mount,
    remount: remount,
    refresh: remount,
    sync: sync,
    reset: reset,
    getValue: getValue,
    getOptions: optionCatalog,
    setValue: setValue,
    setOptions: setOptions,
    engineFor: function (el) { return explicitEngine(el); },
    initOne: initOne,
    destroyOne: destroyOne
  };

  document.addEventListener('DOMContentLoaded', function () { mount(document); });
  document.addEventListener('click', function (event) {
    if (!event.target.closest || !event.target.closest('.core-select-pines')) {
      closeOtherPines(null);
    }
  });
  document.addEventListener('reset', function (event) {
    var form = event.target;
    window.setTimeout(function () { reset(form); }, 0);
  });
  if (document.body) {
    document.body.addEventListener('htmx:afterSwap', function (evt) { mount(evt.target || document); });
    document.body.addEventListener('htmx:afterSettle', function (evt) { mount(evt.target || document); });
  }
})();
