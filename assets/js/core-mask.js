(function () {
  if (window.CoreMask) return;

  function maskDniNie(raw) {
    var value = String(raw || '').toUpperCase().replace(/[^0-9A-Z]/g, '');
    return value.slice(0, 9);
  }

  function sanitizeEmail(raw) {
    return String(raw || '').trim().toLowerCase().replace(/\s+/g, '');
  }

  // El IBAN se almacena sin separadores; en pantalla se muestra por bloques
  // de cuatro para que se pueda contrastar cómodamente con un mandato SEPA.
  // No se limita a ES: el validador de servidor decide si el IBAN es válido.
  function maskIban(raw) {
    var value = String(raw || '').toUpperCase().replace(/[^A-Z0-9]/g, '').slice(0, 34);
    return value.replace(/(.{4})/g, '$1 ').trim();
  }

  function bindSanitizer(input, fn) {
    if (!input || input._coreMaskSanitizerBound) return;
    var handler = function () {
      var pos = input.selectionStart;
      var next = fn(input.value);
      if (next !== input.value) {
        input.value = next;
        try {
          input.setSelectionRange(pos - 1, pos - 1);
        } catch (e) {
          // noop
        }
      }
    };
    input.addEventListener('input', handler);
    input.addEventListener('blur', handler);
    handler();
    input._coreMaskSanitizerBound = true;
  }

  function initOne(input) {
    if (!input || input._coreMaskMounted) return;
    var type = String((input.dataset && input.dataset.coreMask) || '').trim().toLowerCase();
    if (!type) return;

    if (type === 'dni_nie') {
      if (window.IMask) {
        input._coreMaskInstance = window.IMask(input, {
          mask: /^[A-Za-z0-9]{0,9}$/
        });
      } else {
        bindSanitizer(input, maskDniNie);
      }
    } else if (type === 'phone_es') {
      if (window.IMask) {
        input._coreMaskInstance = window.IMask(input, {
          mask: '+{34} 000 000 000'
        });
      }
    } else if (type === 'postal_es') {
      if (window.IMask) {
        input._coreMaskInstance = window.IMask(input, {
          mask: '00000'
        });
      }
    } else if (type === 'email_sanitize') {
      bindSanitizer(input, sanitizeEmail);
    } else if (type === 'iban') {
      // Una máscara rígida de IMask sería incorrecta para IBAN no españoles.
      // Conservamos IMask para los formatos de longitud fija y normalizamos
      // aquí de forma genérica, sin alterar el país del titular.
      bindSanitizer(input, maskIban);
    }

    input._coreMaskMounted = true;
  }

  function mount(root) {
    var scope = root || document;
    var nodes = Array.from(scope.querySelectorAll('input[data-core-mask]'));
    if (nodes.length === 0) return Promise.resolve([]);

    if (!window.CRMAssetLoader || typeof window.CRMAssetLoader.load !== 'function') {
      nodes.forEach(initOne);
      return Promise.resolve(nodes);
    }

    return window.CRMAssetLoader.load('imask').then(function () {
      nodes.forEach(initOne);
      return nodes;
    }).catch(function (error) {
      console.warn('CoreMask no pudo cargar IMask', error);
      return [];
    });
  }

  window.CoreMask = {
    mount: mount,
    initOne: initOne
  };

  document.addEventListener('DOMContentLoaded', function () {
    mount(document);
  });

  document.body.addEventListener('htmx:afterSwap', function (evt) {
    mount(evt.target || document);
  });
})();
