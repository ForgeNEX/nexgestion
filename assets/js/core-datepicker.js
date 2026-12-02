(function () {
  if (window.CoreDatepicker) return;

  var AUTO_SELECTOR = 'input[type="date"]:not([data-core-datepicker-skip-auto])';
  var MANUAL_SELECTOR = 'input[data-core-datepicker]';
  // Flatpickr puede estar presente porque otra vista cargó solo el bundle
  // principal. Mantener el locale aquí evita pasar la cadena "es" cuando
  // flatpickr.l10ns.es aún no existe.
  var SPANISH_LOCALE = {
    weekdays: {
      shorthand: ['Dom', 'Lun', 'Mar', 'Mié', 'Jue', 'Vie', 'Sáb'],
      longhand: ['Domingo', 'Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado']
    },
    months: {
      shorthand: ['Ene', 'Feb', 'Mar', 'Abr', 'May', 'Jun', 'Jul', 'Ago', 'Sep', 'Oct', 'Nov', 'Dic'],
      longhand: ['Enero', 'Febrero', 'Marzo', 'Abril', 'Mayo', 'Junio', 'Julio', 'Agosto', 'Septiembre', 'Octubre', 'Noviembre', 'Diciembre']
    },
    ordinal: function () { return 'º'; },
    firstDayOfWeek: 1,
    rangeSeparator: ' a ',
    time_24hr: true
  };

  function asBool(value, fallback) {
    if (value === undefined || value === null || value === '') return fallback;
    var normalized = String(value).trim().toLowerCase();
    return normalized === '1' || normalized === 'true' || normalized === 'yes';
  }

  function asInt(value, fallback) {
    var parsed = parseInt(String(value || ''), 10);
    return Number.isFinite(parsed) ? parsed : fallback;
  }

  function readOptions(el) {
    var ds = el.dataset || {};
    var autoEnhanced = ds.coreDatepickerAuto === '1';
    return {
      altFormat: String(ds.coreDatepickerAltFormat || 'd/m/Y'),
      dateFormat: String(ds.coreDatepickerValueFormat || 'Y-m-d'),
      enableTime: asBool(ds.coreDatepickerEnableTime, false),
      noCalendar: asBool(ds.coreDatepickerNoCalendar, false),
      minuteIncrement: asInt(ds.coreDatepickerMinuteStep, 5),
      time_24hr: asBool(ds.coreDatepickerTime24hr, true),
      allowInput: asBool(ds.coreDatepickerAllowInput, false),
      clickOpens: asBool(ds.coreDatepickerClickOpens, true),
      defaultDate: String(ds.coreDatepickerDefaultDate || '').trim(),
      minDate: String(ds.coreDatepickerMinDate || '').trim(),
      maxDate: String(ds.coreDatepickerMaxDate || '').trim(),
      mode: String(ds.coreDatepickerMode || 'single').trim(),
      placeholder: String(ds.coreDatepickerPlaceholder || el.getAttribute('placeholder') || '').trim(),
      compact: asBool(ds.coreDatepickerCompact, false),
      clearable: asBool(ds.coreDatepickerClearable, !el.required),
      presets: String(ds.coreDatepickerPresets || '').trim(),
      appendTo: String(ds.coreDatepickerAppendTo || '').trim(),
      autoEnhanced: autoEnhanced
    };
  }

  function prepareAutoDatepicker(el) {
    if (!el || !(el instanceof HTMLInputElement)) return;
    if (el.dataset.coreDatepicker === '1' || el.hasAttribute('data-core-datepicker')) return;

    el.setAttribute('data-core-datepicker', '1');
    el.dataset.coreDatepickerAuto = '1';

    if (!el.dataset.coreDatepickerAltFormat) {
      el.dataset.coreDatepickerAltFormat = 'd/m/Y';
    }
    if (!el.dataset.coreDatepickerValueFormat) {
      el.dataset.coreDatepickerValueFormat = 'Y-m-d';
    }
    if (!el.dataset.coreDatepickerPlaceholder) {
      el.dataset.coreDatepickerPlaceholder = String(el.getAttribute('placeholder') || 'Selecciona fecha').trim();
    }
    if (!el.dataset.coreDatepickerClearable && !el.required) {
      el.dataset.coreDatepickerClearable = 'true';
    }

    if (String(el.type || '').toLowerCase() === 'date') {
      el.dataset.coreDatepickerOriginalType = 'date';
      try {
        el.type = 'text';
      } catch (error) {
      }
    }
  }

  function resolveLocale() {
    if (window.flatpickr && window.flatpickr.l10ns && window.flatpickr.l10ns.es) {
      return window.flatpickr.l10ns.es;
    }
    if (window.es && window.es.Spanish) {
      return window.es.Spanish;
    }
    if (window.es && window.es.default && window.es.default.es) {
      return window.es.default.es;
    }
    if (window.es && window.es.default && window.es.default.weekdays) {
      return window.es.default;
    }
    return SPANISH_LOCALE;
  }

  function dispatchFieldEvents(el) {
    el.dispatchEvent(new Event('input', { bubbles: true }));
    el.dispatchEvent(new Event('change', { bubbles: true }));
  }

  function buildAltInputClassName(el) {
    var originalClasses = String(el.className || '')
      .split(/\s+/)
      .filter(Boolean)
      .filter(function (name) {
        return name !== 'flatpickr-input' && name !== 'active';
      });

    if (!originalClasses.includes('core-datepicker-input')) {
      originalClasses.push('core-datepicker-input');
    }

    return originalClasses.join(' ');
  }

  function roundMinutes(date, increment) {
    var base = new Date(date.getTime());
    var step = Math.max(1, parseInt(increment || 5, 10) || 5);
    base.setSeconds(0, 0);
    var minutes = base.getMinutes();
    var rounded = Math.ceil(minutes / step) * step;
    if (rounded >= 60) {
      base.setHours(base.getHours() + 1, 0, 0, 0);
    } else {
      base.setMinutes(rounded, 0, 0);
    }
    return base;
  }

  function shiftDate(date, unit, amount) {
    var base = new Date(date.getTime());
    if (unit === 'd') {
      base.setDate(base.getDate() + amount);
    } else if (unit === 'h') {
      base.setHours(base.getHours() + amount);
    } else if (unit === 'm') {
      base.setMonth(base.getMonth() + amount);
    }
    return base;
  }

  function parsePresetTokens(raw) {
    return String(raw || '')
      .split(',')
      .map(function (token) { return String(token || '').trim(); })
      .filter(Boolean);
  }

  function createShell(fp, opts) {
    if (!fp.altInput || !(fp.altInput instanceof HTMLElement)) return null;
    var shell = document.createElement('div');
    shell.className = 'core-datepicker-shell';
    if (opts.compact) shell.classList.add('is-compact');
    if (opts.clearable) shell.classList.add('is-clearable');
    fp.altInput.parentNode.insertBefore(shell, fp.altInput);
    shell.appendChild(fp.altInput);
    return shell;
  }

  function syncShellState(el) {
    var fp = el && el._coreDatepickerInstance;
    var shell = el && el._coreDatepickerShell;
    if (!fp || !shell) return;
    var hasValue = String(el.value || '').trim() !== '';
    shell.classList.toggle('has-value', hasValue);
    var clearBtn = shell.querySelector('[data-core-datepicker-clear]');
    if (clearBtn instanceof HTMLButtonElement) {
      clearBtn.hidden = !hasValue;
      clearBtn.disabled = !hasValue;
    }
  }

  function applyPreset(token, el, opts) {
    var fp = el && el._coreDatepickerInstance;
    if (!fp) return;
    var now = roundMinutes(new Date(), opts.minuteIncrement);
    var lower = String(token || '').trim().toLowerCase();
    if (lower === 'clear') {
      fp.clear();
      dispatchFieldEvents(el);
      syncShellState(el);
      return;
    }

    var next = null;
    if (lower === 'today') next = now;
    else if (lower === 'tomorrow') next = shiftDate(now, 'd', 1);
    else if (lower === 'now') next = now;
    else if (lower === 'next-week') next = shiftDate(now, 'd', 7);
    else if (lower === 'month-end') {
      next = new Date(now.getFullYear(), now.getMonth() + 1, 0, now.getHours(), now.getMinutes(), 0, 0);
    } else {
      var match = lower.match(/^([+-]\d+)([dhm])$/);
      if (match) {
        next = shiftDate(now, match[2], parseInt(match[1], 10));
      }
    }

    if (!next) return;
    fp.setDate(next, true);
    if (fp.open && opts.noCalendar) {
      fp.close();
    }
    syncShellState(el);
  }

  function buildPresetLabel(token) {
    var lower = String(token || '').trim().toLowerCase();
    var labels = {
      today: 'Hoy',
      tomorrow: 'Mañana',
      now: 'Ahora',
      'next-week': '+7d',
      'month-end': 'Fin de mes',
      clear: 'Limpiar'
    };
    if (labels[lower]) return labels[lower];
    var match = lower.match(/^([+-]\d+)([dhm])$/);
    if (!match) return token;
    var suffix = match[2] === 'd' ? 'd' : (match[2] === 'h' ? 'h' : 'm');
    return match[1] + suffix;
  }

  function buildControls(el, opts) {
    var fp = el && el._coreDatepickerInstance;
    var shell = el && el._coreDatepickerShell;
    if (!fp || !shell) return;

    if (opts.clearable) {
      var clearBtn = document.createElement('button');
      clearBtn.type = 'button';
      clearBtn.className = 'core-datepicker-clear';
      clearBtn.setAttribute('data-core-datepicker-clear', '1');
      clearBtn.setAttribute('aria-label', 'Limpiar fecha');
      clearBtn.innerHTML = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>';
      clearBtn.addEventListener('click', function (event) {
        event.preventDefault();
        event.stopPropagation();
        fp.clear();
        dispatchFieldEvents(el);
        syncShellState(el);
      });
      shell.appendChild(clearBtn);
    }

    var tokens = parsePresetTokens(opts.presets);
    if (tokens.length > 0) {
      var presets = document.createElement('div');
      presets.className = 'core-datepicker-presets';
      tokens.forEach(function (token) {
        var btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'core-datepicker-preset';
        btn.textContent = buildPresetLabel(token);
        btn.addEventListener('click', function (event) {
          event.preventDefault();
          applyPreset(token, el, opts);
        });
        presets.appendChild(btn);
      });
      shell.insertAdjacentElement('afterend', presets);
      el._coreDatepickerPresets = presets;
    }
  }

  function initOne(el) {
    if (!el || !(el instanceof HTMLInputElement)) return null;
    if (String(el.type || '').toLowerCase() === 'date' && el.dataset.coreDatepickerAuto !== '1') {
      prepareAutoDatepicker(el);
    }
    if (el.dataset.coreDatepickerMounted === '1') return el._coreDatepickerInstance || el;
    if (typeof window.flatpickr !== 'function') return null;

    var opts = readOptions(el);
    var appendTarget = null;
    if (opts.appendTo) {
      try {
        appendTarget = document.querySelector(opts.appendTo);
      } catch (error) {
        appendTarget = null;
      }
    }
    var instance = window.flatpickr(el, {
      locale: resolveLocale(),
      dateFormat: opts.dateFormat,
      altInput: true,
      altFormat: opts.altFormat,
      altInputClass: 'core-datepicker-input',
      enableTime: opts.enableTime,
      noCalendar: opts.noCalendar,
      minuteIncrement: opts.minuteIncrement,
      time_24hr: opts.time_24hr,
      allowInput: opts.allowInput,
      clickOpens: opts.clickOpens,
      mode: opts.mode,
      defaultDate: opts.defaultDate || undefined,
      minDate: opts.minDate || undefined,
      maxDate: opts.maxDate || undefined,
      appendTo: appendTarget || undefined,
      disableMobile: true,
      prevArrow: '<svg viewBox="0 0 24 24" aria-hidden="true" class="h-4 w-4"><path d="M15 18l-6-6 6-6" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>',
      nextArrow: '<svg viewBox="0 0 24 24" aria-hidden="true" class="h-4 w-4"><path d="M9 6l6 6-6 6" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>',
      onReady: function (selectedDates, dateStr, fp) {
        el.dataset.coreDatepickerMounted = '1';
        el._coreDatepickerInstance = fp;
        if (fp.altInput) {
          fp.altInput.className = buildAltInputClassName(el);
          fp.altInput.removeAttribute('readonly');
          fp.altInput.setAttribute('data-core-datepicker-alt-input', '1');
          if (opts.placeholder) {
            fp.altInput.setAttribute('placeholder', opts.placeholder);
          }
        }
        el._coreDatepickerShell = createShell(fp, opts);
        buildControls(el, opts);
        syncShellState(el);
      },
      onChange: function () {
        dispatchFieldEvents(el);
        syncShellState(el);
      },
      onValueUpdate: function () {
        dispatchFieldEvents(el);
        syncShellState(el);
      },
      onClose: function () {
        dispatchFieldEvents(el);
        syncShellState(el);
      }
    });

    el.dataset.coreDatepickerMounted = '1';
    el._coreDatepickerInstance = instance;
    return instance;
  }

  function destroyOne(el) {
    if (!el || !(el instanceof HTMLInputElement)) return;
    if (el._coreDatepickerInstance && typeof el._coreDatepickerInstance.destroy === 'function') {
      el._coreDatepickerInstance.destroy();
    }
    if (el._coreDatepickerPresets && el._coreDatepickerPresets.parentNode) {
      el._coreDatepickerPresets.parentNode.removeChild(el._coreDatepickerPresets);
    }
    if (el._coreDatepickerShell && el._coreDatepickerShell.parentNode) {
      el._coreDatepickerShell.parentNode.removeChild(el._coreDatepickerShell);
    }
    delete el._coreDatepickerShell;
    delete el._coreDatepickerPresets;
    delete el._coreDatepickerInstance;
    el.removeAttribute('data-core-datepicker-mounted');
  }

  function setValue(el, value, triggerChange) {
    if (!el || !(el instanceof HTMLInputElement)) return;
    var nextValue = String(value || '').trim();
    el.value = nextValue;
    var instance = el._coreDatepickerInstance || initOne(el);
    if (!instance) return;
    if (nextValue === '') {
      if (typeof instance.clear === 'function') instance.clear();
    } else if (typeof instance.setDate === 'function') {
      instance.setDate(nextValue, triggerChange === true);
    }
    syncShellState(el);
  }

  function mount(root) {
    var scope = root || document;
    scope.querySelectorAll(AUTO_SELECTOR).forEach(prepareAutoDatepicker);
    var inputs = Array.from(scope.querySelectorAll(MANUAL_SELECTOR));
    if (inputs.length === 0) return Promise.resolve([]);

    if (!window.CRMAssetLoader || typeof window.CRMAssetLoader.load !== 'function') {
      inputs.forEach(initOne);
      return Promise.resolve(inputs);
    }

    return window.CRMAssetLoader.load('flatpickr').then(function () {
      inputs.forEach(initOne);
      return inputs;
    }).catch(function (error) {
      console.warn('CoreDatepicker no pudo cargar Flatpickr', error);
      return [];
    });
  }

  function remount(root) {
    var scope = root || document;
    scope.querySelectorAll(AUTO_SELECTOR).forEach(prepareAutoDatepicker);
    return mount(scope).then(function () {
      scope.querySelectorAll(MANUAL_SELECTOR).forEach(function (el) {
        destroyOne(el);
        initOne(el);
      });
    });
  }

  window.CoreDatepicker = {
    mount: mount,
    remount: remount,
    initOne: initOne,
    destroyOne: destroyOne,
    setValue: setValue
  };

  document.addEventListener('DOMContentLoaded', function () {
    mount(document);
  });

  var bindAfterSwap = function () {
    if (!document.body || document.body.dataset.coreDatepickerBound === '1') return;
    document.body.dataset.coreDatepickerBound = '1';
    document.body.addEventListener('htmx:afterSwap', function (evt) {
      mount(evt.target || document);
    });
  };
  bindAfterSwap();
  document.addEventListener('DOMContentLoaded', bindAfterSwap, { once: true });
})();
