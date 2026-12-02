(function () {
  if (window.CoreRichEditor) return;

  function stripHtml(value) {
    const src = String(value || '');
    const div = document.createElement('div');
    div.innerHTML = src;
    return (div.textContent || div.innerText || '').replace(/\s+/g, ' ').trim();
  }

  function htmlToBlocks(html) {
    const plain = stripHtml(html);
    if (plain === '') {
      return { time: Date.now(), blocks: [], version: 'core-1' };
    }
    return {
      time: Date.now(),
      blocks: [{ type: 'paragraph', data: { text: plain } }],
      version: 'core-1'
    };
  }

  function coerceTool(maybeTool) {
    if (!maybeTool) return null;
    if (typeof maybeTool === 'function') return maybeTool;
    if (typeof maybeTool === 'object' && typeof maybeTool.default === 'function') {
      return maybeTool.default;
    }
    return null;
  }

  function buildTools() {
    const tools = {};
    const paragraph = coerceTool(window.Paragraph);
    const header = coerceTool(window.Header);
    const list = coerceTool(window.List || window.EditorjsList);
    const checklist = coerceTool(window.Checklist);
    const quote = coerceTool(window.Quote);
    const marker = coerceTool(window.Marker);
    const underline = coerceTool(window.Underline);
    const inlineCode = coerceTool(window.InlineCode);

    if (paragraph) tools.paragraph = { class: paragraph, inlineToolbar: true };
    if (header) tools.header = { class: header, inlineToolbar: true };
    if (list) tools.list = { class: list, inlineToolbar: true };
    if (checklist) tools.checklist = { class: checklist, inlineToolbar: true };
    if (quote) tools.quote = { class: quote, inlineToolbar: true };
    if (marker) tools.marker = { class: marker };
    if (underline) tools.underline = { class: underline };
    if (inlineCode) tools.inlineCode = { class: inlineCode };
    tools.image = {
      class: SimpleImageTool,
      inlineToolbar: true,
      toolbox: {
        title: 'Imagen',
        icon: '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg"><rect x="3" y="5" width="18" height="14" rx="2" stroke="currentColor" stroke-width="1.6"/><path d="M7 14L10 11L14 15L16 13L19 16" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/><circle cx="9" cy="9" r="1.3" fill="currentColor"/></svg>'
      }
    };
    return tools;
  }

  function fileToDataUrl(file) {
    return new Promise(function (resolve, reject) {
      try {
        const reader = new FileReader();
        reader.onload = function () { resolve(String(reader.result || '')); };
        reader.onerror = function () { reject(new Error('No se pudo leer la imagen')); };
        reader.readAsDataURL(file);
      } catch (_) {
        reject(new Error('No se pudo procesar la imagen'));
      }
    });
  }

  class SimpleImageTool {
    static get isReadOnlySupported() { return true; }
    constructor(_ref) {
      const data = _ref && _ref.data ? _ref.data : {};
      this.data = {
        url: String((data.file && data.file.url) || data.url || '').trim(),
        caption: String(data.caption || '')
      };
      this.wrapper = null;
      this.imgEl = null;
      this.captionEl = null;
      this.fileInput = null;
      this.urlInput = null;
    }

    _updatePreview() {
      if (!this.imgEl) return;
      if (this.data.url) {
        this.imgEl.src = this.data.url;
        this.imgEl.style.display = '';
      } else {
        this.imgEl.removeAttribute('src');
        this.imgEl.style.display = 'none';
      }
    }

    render() {
      const wrap = document.createElement('div');
      wrap.className = 'ce-simple-image';
      wrap.style.display = 'flex';
      wrap.style.flexDirection = 'column';
      wrap.style.gap = '8px';

      const actions = document.createElement('div');
      actions.style.display = 'flex';
      actions.style.gap = '8px';
      actions.style.flexWrap = 'wrap';

      const uploadBtn = document.createElement('button');
      uploadBtn.type = 'button';
      uploadBtn.textContent = 'Subir imagen';
      uploadBtn.style.border = '1px solid rgba(148,163,184,.35)';
      uploadBtn.style.borderRadius = '8px';
      uploadBtn.style.padding = '6px 10px';
      uploadBtn.style.background = '#fff';

      const fileInput = document.createElement('input');
      fileInput.type = 'file';
      fileInput.accept = 'image/*';
      fileInput.style.display = 'none';
      this.fileInput = fileInput;

      const urlInput = document.createElement('input');
      urlInput.type = 'url';
      urlInput.placeholder = 'Pegar URL de imagen https://...';
      urlInput.value = this.data.url || '';
      urlInput.style.flex = '1';
      urlInput.style.minWidth = '240px';
      urlInput.style.border = '1px solid rgba(148,163,184,.35)';
      urlInput.style.borderRadius = '8px';
      urlInput.style.padding = '6px 10px';
      this.urlInput = urlInput;

      const applyUrlBtn = document.createElement('button');
      applyUrlBtn.type = 'button';
      applyUrlBtn.textContent = 'Vincular';
      applyUrlBtn.style.border = '1px solid rgba(148,163,184,.35)';
      applyUrlBtn.style.borderRadius = '8px';
      applyUrlBtn.style.padding = '6px 10px';
      applyUrlBtn.style.background = '#fff';

      const img = document.createElement('img');
      img.style.maxWidth = '100%';
      img.style.borderRadius = '8px';
      img.style.border = '1px solid rgba(148,163,184,.25)';
      img.style.display = 'none';
      this.imgEl = img;

      const caption = document.createElement('input');
      caption.type = 'text';
      caption.placeholder = 'Leyenda (opcional)';
      caption.value = this.data.caption || '';
      caption.style.border = '1px solid rgba(148,163,184,.35)';
      caption.style.borderRadius = '8px';
      caption.style.padding = '6px 10px';
      this.captionEl = caption;

      uploadBtn.addEventListener('click', () => fileInput.click());
      fileInput.addEventListener('change', async () => {
        const file = fileInput.files && fileInput.files[0] ? fileInput.files[0] : null;
        if (!file) return;
        try {
          this.data.url = await fileToDataUrl(file);
          if (this.urlInput) this.urlInput.value = this.data.url;
          this._updatePreview();
        } catch (_) {}
      });
      applyUrlBtn.addEventListener('click', () => {
        this.data.url = String(urlInput.value || '').trim();
        this._updatePreview();
      });
      urlInput.addEventListener('change', () => {
        this.data.url = String(urlInput.value || '').trim();
        this._updatePreview();
      });
      caption.addEventListener('input', () => {
        this.data.caption = String(caption.value || '');
      });

      actions.appendChild(uploadBtn);
      actions.appendChild(fileInput);
      actions.appendChild(urlInput);
      actions.appendChild(applyUrlBtn);
      wrap.appendChild(actions);
      wrap.appendChild(img);
      wrap.appendChild(caption);
      this.wrapper = wrap;
      this._updatePreview();
      return wrap;
    }

    save() {
      const caption = this.captionEl ? String(this.captionEl.value || '') : String(this.data.caption || '');
      const url = this.urlInput ? String(this.urlInput.value || '').trim() : String(this.data.url || '').trim();
      return {
        file: { url: url },
        url: url,
        caption: caption
      };
    }

    validate(savedData) {
      return !!(savedData && String((savedData.file && savedData.file.url) || savedData.url || '').trim());
    }
  }

  function buildParagraphDataFromAny(data) {
    const textParts = [];
    const blocks = data && Array.isArray(data.blocks) ? data.blocks : [];
    blocks.forEach(function (block) {
      if (!block || typeof block !== 'object') return;
      const d = block.data || {};
      const type = String(block.type || '').toLowerCase();
      if (type === 'paragraph' || type === 'header' || type === 'quote') {
        const text = String(d.text || '').trim();
        if (text) textParts.push(text);
        return;
      }
      if (type === 'list') {
        const items = Array.isArray(d.items) ? d.items : [];
        items.forEach(function (item) {
          const text = String(item || '').trim();
          if (text) textParts.push(text);
        });
        return;
      }
      if (type === 'checklist') {
        const items = Array.isArray(d.items) ? d.items : [];
        items.forEach(function (item) {
          const text = String((item && item.text) || '').trim();
          if (text) textParts.push(text);
        });
      }
    });
    const text = textParts.join('\n').trim();
    return {
      time: Date.now(),
      blocks: text === '' ? [] : [{ type: 'paragraph', data: { text: text } }],
      version: 'core-1'
    };
  }

  function normalizeInitialData(data, defaultBlock, availableTools) {
    const safeBlock = defaultBlock || 'paragraph';
    const allowed = new Set(['paragraph'].concat(Object.keys(availableTools || {})));
    if (!data || !Array.isArray(data.blocks)) {
      return { time: Date.now(), blocks: [{ type: safeBlock, data: { text: '' } }], version: 'core-1' };
    }
    const normalizedBlocks = [];
    data.blocks.forEach(function (block) {
      if (!block || typeof block !== 'object') return;
      const type = String(block.type || '').toLowerCase();
      const dataObj = block.data && typeof block.data === 'object' ? block.data : {};
      if (allowed.has(type)) {
        if (type === 'paragraph') {
          normalizedBlocks.push({ type: 'paragraph', data: { text: String(dataObj.text || '') } });
          return;
        }
        if (type === 'header') {
          const level = parseInt(String(dataObj.level || '2'), 10);
          normalizedBlocks.push({
            type: 'header',
            data: {
              text: String(dataObj.text || ''),
              level: Number.isInteger(level) && level >= 1 && level <= 6 ? level : 2
            }
          });
          return;
        }
        if (type === 'list') {
          const items = Array.isArray(dataObj.items) ? dataObj.items.map(function (x) { return String(x || ''); }) : [];
          normalizedBlocks.push({
            type: 'list',
            data: {
              style: String(dataObj.style || 'unordered') === 'ordered' ? 'ordered' : 'unordered',
              items: items
            }
          });
          return;
        }
        if (type === 'checklist') {
          const items = Array.isArray(dataObj.items) ? dataObj.items : [];
          normalizedBlocks.push({
            type: 'checklist',
            data: {
              items: items.map(function (item) {
                if (item && typeof item === 'object') {
                  return {
                    text: String(item.text || ''),
                    checked: !!item.checked
                  };
                }
                return { text: String(item || ''), checked: false };
              })
            }
          });
          return;
        }
        if (type === 'quote') {
          normalizedBlocks.push({
            type: 'quote',
            data: {
              text: String(dataObj.text || ''),
              caption: String(dataObj.caption || ''),
              alignment: String(dataObj.alignment || 'left')
            }
          });
          return;
        }
        normalizedBlocks.push({ type: type, data: dataObj });
        return;
      }
      const text = String(
        dataObj.text ||
        (Array.isArray(dataObj.items) ? dataObj.items.join(' ') : '')
      ).trim();
      normalizedBlocks.push({ type: 'paragraph', data: { text: text } });
    });
    if (normalizedBlocks.length === 0) {
      return { time: Date.now(), blocks: [], version: String(data.version || 'core-1') };
    }
    return {
      time: typeof data.time === 'number' ? data.time : Date.now(),
      version: String(data.version || 'core-1'),
      blocks: normalizedBlocks
    };
  }

  function safeParse(jsonValue) {
    const raw = String(jsonValue || '').trim();
    if (raw === '') return null;
    try {
      const parsed = JSON.parse(raw);
      if (!parsed || !Array.isArray(parsed.blocks)) return null;
      return parsed;
    } catch (e) {
      return null;
    }
  }

  async function createEditor(options) {
    if (typeof window.EditorJS !== 'function') {
      if (!window.CRMAssetLoader || typeof window.CRMAssetLoader.load !== 'function') {
        throw new Error('EditorJS no cargado');
      }
      await window.CRMAssetLoader.load('editorjs');
      if (typeof window.EditorJS !== 'function') {
        throw new Error('EditorJS no cargado');
      }
    }

    const holder = options.holder;
    const holderElement = typeof holder === 'string' ? document.getElementById(holder) : holder;
    if (holderElement instanceof HTMLElement) {
      holderElement.setAttribute('data-core-rich-editor', '1');
    }
    const initialJson = safeParse(options.initialJson);
    const initialDataRaw = initialJson || htmlToBlocks(options.initialHtml || '');
    const tools = buildTools();
    const defaultBlock = 'paragraph';
    const initialData = normalizeInitialData(initialDataRaw, defaultBlock, tools);

    let editor = null;
    try {
      editor = new window.EditorJS({
        holder: holder,
        autofocus: !!options.autofocus,
        minHeight: 180,
        defaultBlock: defaultBlock,
        inlineToolbar: true,
        placeholder: 'Escribe tu nota...',
        tools: tools,
        tunes: [],
        i18n: {
          messages: {
            ui: {
              blockTunes: {
                toggler: {
                  'Click to tune': 'Configurar bloque',
                  'or drag to move': 'o arrastra para mover'
                }
              },
              inlineToolbar: {
                converter: {
                  'Convert to': 'Convertir a'
                }
              },
              toolbar: {
                toolbox: {
                  Add: 'Añadir'
                }
              },
              popover: {
                Filter: 'Filtrar',
                'Nothing found': 'Sin resultados'
              }
            },
            toolNames: {
              Text: 'Texto',
              Heading: 'Encabezado',
              List: 'Lista',
              Checklist: 'Checklist',
              Quote: 'Cita',
              Marker: 'Resaltado',
              Underline: 'Subrayado',
              'Inline Code': 'Código en línea',
              Image: 'Imagen'
            },
            tools: {
              image: {
                'Select an Image': 'Seleccionar imagen',
                'With border': 'Con borde',
                'With background': 'Con fondo',
                Stretched: 'Estirada',
                Caption: 'Leyenda'
              },
              link: {
                'Add a link': 'Añadir enlace'
              },
              stub: {
                'The block can not be displayed correctly.': 'El bloque no puede mostrarse correctamente.'
              }
            },
            blockTunes: {
              delete: {
                Delete: 'Eliminar'
              },
              moveUp: {
                'Move up': 'Mover arriba'
              },
              moveDown: {
                'Move down': 'Mover abajo'
              }
            }
          }
        },
        data: initialData,
        onReady: function () {
          if (typeof options.onReady === 'function') options.onReady();
        },
        onChange: function () {
          if (typeof options.onChange === 'function') options.onChange(editor);
        }
      });
      if (editor && editor.isReady && typeof editor.isReady.then === 'function') {
        await editor.isReady;
      }
      return editor;
    } catch (firstError) {
      // Safe mode: retry without custom tools to force built-in paragraph rendering.
      const safeTools = {};
      const safeDefaultBlock = 'paragraph';
      const safeDataRaw = buildParagraphDataFromAny(initialData);
      const safeData = normalizeInitialData(safeDataRaw, safeDefaultBlock, safeTools);
      editor = new window.EditorJS({
        holder: holder,
        autofocus: !!options.autofocus,
        minHeight: 180,
        defaultBlock: safeDefaultBlock,
        inlineToolbar: true,
        placeholder: 'Escribe tu nota...',
        tools: safeTools,
        i18n: {
          messages: {
            ui: {
              toolbar: { toolbox: { Add: 'Añadir' } },
              popover: { Filter: 'Filtrar', 'Nothing found': 'Sin resultados' }
            }
          }
        },
        data: safeData,
        onReady: function () {
          if (typeof options.onReady === 'function') options.onReady();
        },
        onChange: function () {
          if (typeof options.onChange === 'function') options.onChange(editor);
        }
      });
      if (editor && editor.isReady && typeof editor.isReady.then === 'function') {
        await editor.isReady;
      }
      return editor;
    }
  }

  async function syncHidden(editor, hiddenHtmlInput, hiddenJsonInput) {
    if (!editor || !hiddenHtmlInput || !hiddenJsonInput || typeof editor.save !== 'function') return;
    const data = await editor.save();
    const htmlParts = [];
    (data.blocks || []).forEach(function (block) {
      if (!block || !block.data) return;
      const type = String(block.type || '').toLowerCase();
      const d = block.data || {};
      if (type === 'paragraph') {
        htmlParts.push('<p>' + String(d.text || '') + '</p>');
        return;
      }
      if (type === 'header') {
        const lvl = parseInt(String(d.level || '2'), 10);
        const safeLvl = Number.isInteger(lvl) && lvl >= 1 && lvl <= 6 ? lvl : 2;
        htmlParts.push('<h' + safeLvl + '>' + String(d.text || '') + '</h' + safeLvl + '>');
        return;
      }
      if (type === 'quote') {
        const txt = String(d.text || '');
        const cap = String(d.caption || '');
        htmlParts.push('<blockquote><p>' + txt + '</p>' + (cap ? '<cite>' + cap + '</cite>' : '') + '</blockquote>');
        return;
      }
      if (type === 'list') {
        const style = String(d.style || 'unordered') === 'ordered' ? 'ol' : 'ul';
        const items = Array.isArray(d.items) ? d.items : [];
        const inner = items.map(function (item) { return '<li>' + String(item || '') + '</li>'; }).join('');
        htmlParts.push('<' + style + '>' + inner + '</' + style + '>');
        return;
      }
      if (type === 'checklist') {
        const items = Array.isArray(d.items) ? d.items : [];
        const inner = items.map(function (item) {
          const text = String((item && item.text) || '');
          const checked = item && item.checked ? ' checked' : '';
          return '<li><label><input type="checkbox" disabled' + checked + '> <span>' + text + '</span></label></li>';
        }).join('');
        htmlParts.push('<ul class="ce-checklist-readonly">' + inner + '</ul>');
        return;
      }
      if (type === 'image') {
        const src = String((d.file && d.file.url) || d.url || '').trim();
        const cap = String(d.caption || '').trim();
        if (src) {
          htmlParts.push('<figure><img src="' + src.replace(/"/g, '&quot;') + '" alt="">' + (cap ? '<figcaption>' + cap + '</figcaption>' : '') + '</figure>');
        }
      }
    });

    hiddenHtmlInput.value = htmlParts.join('\n').trim();
    hiddenJsonInput.value = JSON.stringify(data);
  }

  window.CoreRichEditor = {
    createEditor: createEditor,
    syncHidden: syncHidden,
    safeParse: safeParse,
    htmlToBlocks: htmlToBlocks
  };
})();
