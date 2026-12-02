(function () {
  if (window.CoreIdentityProfile) return;

  var DOCUMENT_LABELS = {
    dni: 'DNI',
    nie: 'NIE',
    passport: 'Pasaporte',
    cif: 'CIF'
  };
  var DOCUMENT_PLACEHOLDERS = {
    dni: '12345678Z',
    nie: 'X1234567L',
    passport: 'Número de pasaporte',
    cif: 'A12345678'
  };

  function normalizePartyType(value) {
    var normalized = String(value || '').trim().toLowerCase();
    return ['persona', 'autonomo', 'empresa'].indexOf(normalized) !== -1 ? normalized : 'persona';
  }

  function normalizeDocumentType(value) {
    var normalized = String(value || '').trim().toLowerCase();
    if (normalized === 'pasaporte') return 'passport';
    return Object.prototype.hasOwnProperty.call(DOCUMENT_LABELS, normalized) ? normalized : '';
  }

  function catalogFor(select) {
    var catalog = window.CoreSelect && typeof window.CoreSelect.getOptions === 'function'
      ? window.CoreSelect.getOptions(select)
      : Array.from(select.options || []);
    var byValue = Object.create(null);
    catalog.forEach(function (option) {
      var value = normalizeDocumentType(option && option.value);
      if (!value || byValue[value]) return;
      byValue[value] = {
        label: String(option.label || option.textContent || DOCUMENT_LABELS[value]),
        value: value,
        disabled: false
      };
    });
    Object.keys(DOCUMENT_LABELS).forEach(function (value) {
      if (!byValue[value]) byValue[value] = { label: DOCUMENT_LABELS[value], value: value, disabled: false };
    });
    return byValue;
  }

  function setValue(select, value) {
    if (window.CoreSelect && typeof window.CoreSelect.setValue === 'function') {
      window.CoreSelect.setValue(select, value);
      return;
    }
    select.value = value;
  }

  function setOptions(select, options, selectedValue) {
    if (window.CoreSelect && typeof window.CoreSelect.setOptions === 'function') {
      window.CoreSelect.setOptions(select, options, selectedValue);
      return;
    }
    select.replaceChildren();
    options.forEach(function (item) {
      var option = document.createElement('option');
      option.value = item.value;
      option.textContent = item.label;
      select.appendChild(option);
    });
    select.value = selectedValue;
  }

  function apply(controls, requested) {
    controls = controls || {};
    requested = requested || {};
    var partySelect = controls.partyType;
    var documentSelect = controls.documentType;
    if (!(partySelect instanceof HTMLSelectElement) || !(documentSelect instanceof HTMLSelectElement)) return null;

    var partyType = normalizePartyType(
      typeof requested.partyType !== 'undefined' ? requested.partyType : partySelect.value
    );
    var documentType = normalizeDocumentType(
      typeof requested.documentType !== 'undefined' ? requested.documentType : documentSelect.value
    );
    var allowed = partyType === 'empresa' ? ['cif'] : ['dni', 'nie', 'passport'];
    if (partyType === 'empresa') documentType = 'cif';
    else if (allowed.indexOf(documentType) === -1) documentType = '';

    var catalog = catalogFor(documentSelect);
    var options = [];
    if (partyType !== 'empresa') options.push({ label: 'Seleccionar…', value: '', disabled: false });
    allowed.forEach(function (value) { options.push(catalog[value]); });

    setValue(partySelect, partyType);
    setOptions(documentSelect, options, documentType);

    var needsNationality = partyType !== 'empresa' && documentType === 'nie';
    if (controls.nationalityWrap) controls.nationalityWrap.hidden = !needsNationality;
    if (controls.nationality) {
      controls.nationality.required = needsNationality;
      controls.nationality.setAttribute('aria-required', needsNationality ? 'true' : 'false');
      if (!needsNationality) controls.nationality.value = '';
    }
    if (controls.identifierLabel) {
      controls.identifierLabel.textContent = partyType === 'empresa'
        ? DOCUMENT_LABELS.cif
        : (DOCUMENT_LABELS[documentType] || 'DNI/NIE/Pasaporte');
    }
    if (controls.identifierInput) {
      controls.identifierInput.placeholder = DOCUMENT_PLACEHOLDERS[documentType] || '';
    }

    return { partyType: partyType, documentType: documentType, needsNationality: needsNationality };
  }

  window.CoreIdentityProfile = {
    apply: apply,
    normalizePartyType: normalizePartyType,
    normalizeDocumentType: normalizeDocumentType
  };
})();
