(function () {
  if (window.CoreFilePond) return;

  var pluginsRegistered = false;

  function asBool(value, fallback) {
    if (value === undefined || value === null || value === '') return fallback;
    var normalized = String(value).trim().toLowerCase();
    return normalized === '1' || normalized === 'true' || normalized === 'yes';
  }

  function asInt(value, fallback) {
    var parsed = parseInt(String(value || ''), 10);
    return Number.isFinite(parsed) ? parsed : fallback;
  }

  function parseAcceptedTypes(value) {
    return String(value || '')
      .split(',')
      .map(function (item) { return item.trim(); })
      .filter(function (item) { return item !== ''; });
  }

  function registerPlugins() {
    if (pluginsRegistered) return;
    if (!window.FilePond || typeof window.FilePond.registerPlugin !== 'function') return;

    var pluginList = [
      window.FilePondPluginImageExifOrientation,
      window.FilePondPluginFileValidateType,
      window.FilePondPluginFileValidateSize,
      window.FilePondPluginImagePreview
    ].filter(Boolean);

    if (pluginList.length > 0) {
      window.FilePond.registerPlugin.apply(window.FilePond, pluginList);
    }

    pluginsRegistered = true;
  }

  function readOptions(input) {
    var ds = input.dataset || {};
    var accepted = parseAcceptedTypes(ds.coreFilepondAcceptedFileTypes || ds.coreFilepondAccepted || input.getAttribute('accept') || '');
    var allowMultiple = asBool(ds.coreFilepondMultiple, !!input.multiple);
    var maxFiles = asInt(ds.coreFilepondMaxFiles, allowMultiple ? 20 : 1);
    var processUrl = String(ds.coreFilepondProcessUrl || '').trim();
    var revertUrl = String(ds.coreFilepondRevertUrl || '').trim();
    var restoreUrl = String(ds.coreFilepondRestoreUrl || '').trim();
    var fetchUrl = String(ds.coreFilepondFetchUrl || '').trim();
    var loadUrl = String(ds.coreFilepondLoadUrl || '').trim();

    return {
      allowMultiple: allowMultiple,
      acceptedFileTypes: accepted,
      maxFiles: maxFiles,
      maxFileSize: String(ds.coreFilepondMaxFileSize || '8MB'),
      imagePreviewHeight: asInt(ds.coreFilepondPreviewHeight, 180),
      labelIdle: String(ds.coreFilepondLabelIdle || 'Arrastra imágenes aquí o <span class=\"filepond--label-action\">explora tu equipo</span>'),
      labelFileTypeNotAllowed: String(ds.coreFilepondLabelTypeError || 'Formato no permitido'),
      fileValidateTypeLabelExpectedTypes: String(ds.coreFilepondExpectedTypes || 'Admite JPG, PNG y WEBP'),
      labelMaxFileSizeExceeded: String(ds.coreFilepondLabelMaxFileSizeExceeded || 'Archivo demasiado grande'),
      labelMaxFileSize: String(ds.coreFilepondLabelMaxFileSize || 'Tamaño máximo: {filesize}'),
      storeAsFile: asBool(ds.coreFilepondStoreAsFile, true),
      instantUpload: asBool(ds.coreFilepondInstantUpload, false),
      allowReorder: asBool(ds.coreFilepondAllowReorder, false),
      allowImagePreview: asBool(ds.coreFilepondAllowImagePreview, true),
      processUrl: processUrl,
      revertUrl: revertUrl,
      restoreUrl: restoreUrl,
      fetchUrl: fetchUrl,
      loadUrl: loadUrl
    };
  }

  function readServerConfig(options) {
    if (!options.processUrl && !options.revertUrl && !options.restoreUrl && !options.fetchUrl && !options.loadUrl) {
      return null;
    }
    var server = {};
    if (options.processUrl) server.process = options.processUrl;
    if (options.revertUrl) server.revert = options.revertUrl;
    if (options.restoreUrl) server.restore = options.restoreUrl;
    if (options.fetchUrl) server.fetch = options.fetchUrl;
    if (options.loadUrl) server.load = options.loadUrl;
    return server;
  }

  function dispatch(name, detail) {
    try {
      window.dispatchEvent(new CustomEvent(name, { detail: detail || {} }));
    } catch (_err) {}
  }

  function initOne(input) {
    if (!input || !(input instanceof HTMLInputElement) || input.type !== 'file') return null;
    if (input.dataset.coreFilepondMounted === '1') return input._coreFilePondInstance || null;
    if (!window.FilePond || typeof window.FilePond.create !== 'function') return null;

    registerPlugins();

    var options = readOptions(input);
    var config = {
      allowMultiple: options.allowMultiple,
      acceptedFileTypes: options.acceptedFileTypes,
      maxFiles: options.maxFiles,
      maxFileSize: options.maxFileSize,
      imagePreviewHeight: options.imagePreviewHeight,
      labelIdle: options.labelIdle,
      labelFileTypeNotAllowed: options.labelFileTypeNotAllowed,
      fileValidateTypeLabelExpectedTypes: options.fileValidateTypeLabelExpectedTypes,
      labelMaxFileSizeExceeded: options.labelMaxFileSizeExceeded,
      labelMaxFileSize: options.labelMaxFileSize,
      storeAsFile: options.storeAsFile,
      instantUpload: options.instantUpload,
      allowReorder: options.allowReorder,
      allowImagePreview: options.allowImagePreview,
      credits: false,
      dropOnPage: false,
      dropOnElement: true,
      allowPaste: false
    };

    var server = readServerConfig(options);
    if (server) {
      config.server = server;
    }

    var pond = window.FilePond.create(input, config);
    input._coreFilePondInstance = pond;
    input.dataset.coreFilepondMounted = '1';

    pond.on('addfile', function (error, fileItem) {
      dispatch('core:filepond:addfile', { input: input, pond: pond, error: error || null, fileItem: fileItem || null });
    });
    pond.on('removefile', function (error, fileItem) {
      dispatch('core:filepond:removefile', { input: input, pond: pond, error: error || null, fileItem: fileItem || null });
    });
    pond.on('updatefiles', function (items) {
      dispatch('core:filepond:updatefiles', { input: input, pond: pond, files: items || [] });
    });

    dispatch('core:filepond:ready', { input: input, pond: pond });
    return pond;
  }

  function destroyOne(input) {
    if (!input || !(input instanceof HTMLInputElement)) return;
    if (input._coreFilePondInstance && typeof input._coreFilePondInstance.destroy === 'function') {
      try {
        input._coreFilePondInstance.destroy();
      } catch (_err) {}
    }
    delete input._coreFilePondInstance;
    input.removeAttribute('data-core-filepond-mounted');
  }

  function mount(root) {
    var scope = root || document;
    var inputs = Array.from(scope.querySelectorAll('input[type="file"][data-core-filepond]'));
    if (inputs.length === 0) return Promise.resolve([]);

    if (!window.CRMAssetLoader || typeof window.CRMAssetLoader.load !== 'function') {
      inputs.forEach(initOne);
      return Promise.resolve(inputs);
    }

    return window.CRMAssetLoader.load('filepond').then(function () {
      inputs.forEach(initOne);
      return inputs;
    }).catch(function (error) {
      console.warn('CoreFilePond no pudo cargar sus dependencias', error);
      return [];
    });
  }

  function remount(root) {
    var scope = root || document;
    return mount(scope).then(function () {
      scope.querySelectorAll('input[type="file"][data-core-filepond]').forEach(function (input) {
        destroyOne(input);
        initOne(input);
      });
    });
  }

  window.CoreFilePond = {
    mount: mount,
    remount: remount,
    initOne: initOne,
    destroyOne: destroyOne
  };

  document.addEventListener('DOMContentLoaded', function () {
    mount(document);
  });

  document.body.addEventListener('htmx:afterSwap', function (evt) {
    mount(evt.target || document);
  });
})();
