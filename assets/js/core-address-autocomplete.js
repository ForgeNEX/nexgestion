(function () {
  'use strict';

  const instances = new WeakMap();

  const debounce = (fn, wait) => {
    let t = null;
    return (...args) => {
      if (t) clearTimeout(t);
      t = setTimeout(() => fn(...args), wait);
    };
  };

  const fetchSuggestions = async (q, limit, countryCodes) => {
    const base = document.baseURI || window.location.href;
    const url = new URL('router.php', base);
    url.searchParams.set('view', 'address_autocomplete');
    url.searchParams.set('action', 'search');
    url.searchParams.set('q', q);
    url.searchParams.set('limit', String(limit));
    if (countryCodes) {
      url.searchParams.set('country_codes', countryCodes);
    }

    const res = await fetch(url.toString(), {
      method: 'GET',
      credentials: 'same-origin',
      headers: {
        'X-Requested-With': 'XMLHttpRequest',
      },
    });
    if (!res.ok) return [];
    const json = await res.json();
    if (!json || json.ok !== true || !Array.isArray(json.suggestions)) {
      return [];
    }
    return json.suggestions;
  };

  const ensureDatalist = (input) => {
    let listId = input.getAttribute('list');
    if (!listId) {
      listId = 'addr-auto-' + Math.random().toString(36).slice(2, 10);
      input.setAttribute('list', listId);
    }
    let datalist = document.getElementById(listId);
    if (!datalist) {
      datalist = document.createElement('datalist');
      datalist.id = listId;
      document.body.appendChild(datalist);
    }
    return datalist;
  };

  const renderOptions = (datalist, suggestions) => {
    datalist.innerHTML = '';
    suggestions.forEach((s) => {
      const opt = document.createElement('option');
      opt.value = String(s.address || s.label || '').trim();
      opt.label = String(s.label || s.address || '').trim();
      datalist.appendChild(opt);
    });
  };

  const normalize = (v) => String(v || '').trim().toLowerCase();

  const applySuggestion = (input, suggestion) => {
    const zipSel = input.dataset.addrZipTarget || '';
    const citySel = input.dataset.addrCityTarget || '';
    const provinceSel = input.dataset.addrProvinceTarget || '';
    const countrySel = input.dataset.addrCountryTarget || '';
    const latSel = input.dataset.addrLatTarget || '';
    const lonSel = input.dataset.addrLonTarget || '';

    const zipEl = zipSel ? document.querySelector(zipSel) : null;
    const cityEl = citySel ? document.querySelector(citySel) : null;
    const provinceEl = provinceSel ? document.querySelector(provinceSel) : null;
    const countryEl = countrySel ? document.querySelector(countrySel) : null;
    const latEl = latSel ? document.querySelector(latSel) : null;
    const lonEl = lonSel ? document.querySelector(lonSel) : null;

    if (zipEl && suggestion.zip_code) zipEl.value = String(suggestion.zip_code);
    if (cityEl && suggestion.city) cityEl.value = String(suggestion.city);
    if (provinceEl && suggestion.province) provinceEl.value = String(suggestion.province);
    if (countryEl && suggestion.country) countryEl.value = String(suggestion.country);
    if (latEl && suggestion.lat !== null && suggestion.lat !== undefined && suggestion.lat !== '') latEl.value = String(suggestion.lat);
    if (lonEl && suggestion.lon !== null && suggestion.lon !== undefined && suggestion.lon !== '') lonEl.value = String(suggestion.lon);

    if (input.dataset.addrApplyStreet !== '0' && suggestion.address) {
      input.value = String(suggestion.address);
    }

    input.dispatchEvent(new CustomEvent('address:resolved', {
      bubbles: true,
      detail: { suggestion }
    }));
  };

  const matchSuggestion = (suggestions, value) => {
    const val = normalize(value);
    if (!val) return null;
    return (
      suggestions.find((s) => normalize(s.address) === val) ||
      suggestions.find((s) => normalize(s.label) === val) ||
      null
    );
  };

  const initInput = (input) => {
    if (instances.has(input)) return;

    const minChars = Math.max(2, parseInt(input.dataset.addrMinChars || '3', 10) || 3);
    const limit = Math.max(1, Math.min(10, parseInt(input.dataset.addrLimit || '8', 10) || 8));
    const countryCodes = String(input.dataset.addrCountryCodes || 'es').trim();
    const datalist = ensureDatalist(input);
    const state = { suggestions: [] };

    const run = debounce(async () => {
      const q = String(input.value || '').trim();
      if (q.length < minChars) {
        state.suggestions = [];
        renderOptions(datalist, []);
        return;
      }
      try {
        const suggestions = await fetchSuggestions(q, limit, countryCodes);
        state.suggestions = suggestions;
        renderOptions(datalist, suggestions);
      } catch (e) {
      }
    }, 280);

    input.addEventListener('input', run);
    input.addEventListener('change', () => {
      const pick = matchSuggestion(state.suggestions, input.value);
      if (pick) applySuggestion(input, pick);
    });
    input.addEventListener('blur', () => {
      const pick = matchSuggestion(state.suggestions, input.value);
      if (pick) applySuggestion(input, pick);
    });

    instances.set(input, { datalist });
  };

  const initAll = (root) => {
    const scope = root && root.querySelectorAll ? root : document;
    const inputs = scope.querySelectorAll('[data-address-autocomplete="1"]');
    inputs.forEach(initInput);
  };

  document.addEventListener('DOMContentLoaded', () => initAll(document));
  document.body.addEventListener('htmx:afterSwap', (event) => {
    initAll(event.target || document);
  });

  window.CoreAddressAutocomplete = { initAll };
})();
