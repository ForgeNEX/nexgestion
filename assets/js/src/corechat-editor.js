import { Editor, Extension, Node } from '@tiptap/core';
import StarterKit from '@tiptap/starter-kit';
import Placeholder from '@tiptap/extension-placeholder';
import Mention from '@tiptap/extension-mention';

function escapeHtml(value) {
  return String(value || '')
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;')
    .replace(/'/g, '&#039;');
}

function normalizeRemoteUrl(value) {
  const raw = String(value || '').trim();
  if (!raw) {
    return '';
  }
  try {
    const parsed = new URL(raw);
    if (parsed.protocol !== 'http:' && parsed.protocol !== 'https:') {
      return '';
    }
    return parsed.toString();
  } catch (_) {
    return '';
  }
}

function normalizeRemoteImageUrl(value) {
  const url = normalizeRemoteUrl(value);
  if (!url) {
    return '';
  }
  try {
    const parsed = new URL(url);
    const path = parsed.pathname || '';
    if (!/\.(png|jpe?g|gif|webp|avif)$/i.test(path)) {
      return '';
    }
    return parsed.toString();
  } catch (_) {
    return '';
  }
}

function parseYoutubeUrl(value) {
  const url = normalizeRemoteUrl(value);
  if (!url) {
    return null;
  }
  try {
    const parsed = new URL(url);
    const host = parsed.hostname.replace(/^www\./, '').toLowerCase();
    const segments = parsed.pathname.split('/').filter(Boolean);
    let videoId = '';

    if (host === 'youtu.be') {
      videoId = segments[0] || '';
    } else if (['youtube.com', 'm.youtube.com', 'music.youtube.com', 'youtube-nocookie.com'].includes(host)) {
      if ((segments[0] || '') === 'watch') {
        videoId = parsed.searchParams.get('v') || '';
      } else if (['embed', 'shorts', 'live'].includes(segments[0] || '')) {
        videoId = segments[1] || '';
      }
    }

    if (!/^[A-Za-z0-9_-]{11}$/.test(videoId)) {
      return null;
    }

    return {
      videoId,
      watchUrl: `https://www.youtube.com/watch?v=${videoId}`,
      embedUrl: `https://www.youtube-nocookie.com/embed/${videoId}`,
    };
  } catch (_) {
    return null;
  }
}

function createSuggestionRenderer() {
  let root = null;
  let propsRef = null;

  function positionRoot() {
    if (!root || !propsRef) {
      return;
    }
    const rect = propsRef.clientRect ? propsRef.clientRect() : null;
    if (!rect) {
      return;
    }
    const scrollX = window.scrollX || window.pageXOffset || 0;
    const scrollY = window.scrollY || window.pageYOffset || 0;
    const viewportWidth = window.innerWidth || document.documentElement.clientWidth || 0;
    const viewportHeight = window.innerHeight || document.documentElement.clientHeight || 0;
    const rootWidth = root.offsetWidth || 320;
    const rootHeight = root.offsetHeight || 220;
    const margin = 12;

    let left = rect.left + scrollX;
    const maxLeft = scrollX + viewportWidth - rootWidth - margin;
    if (left > maxLeft) {
      left = Math.max(scrollX + margin, maxLeft);
    }

    let top = rect.bottom + scrollY + 8;
    const bottomOverflow = top + rootHeight - (scrollY + viewportHeight);
    if (bottomOverflow > 0) {
      const aboveTop = rect.top + scrollY - rootHeight - 8;
      top = aboveTop >= scrollY + margin ? aboveTop : Math.max(scrollY + margin, top - bottomOverflow - margin);
    }

    root.style.left = `${left}px`;
    root.style.top = `${top}px`;
  }

  function destroy() {
    if (root && root.parentNode) {
      root.parentNode.removeChild(root);
    }
    root = null;
    propsRef = null;
  }

  function render() {
    if (!root || !propsRef) {
      return;
    }
    const items = Array.isArray(propsRef.items) ? propsRef.items : [];
    if (items.length === 0) {
      root.innerHTML = '<div class="corechat-editor-suggest__item"><span class="corechat-editor-suggest__title">Sin resultados</span></div>';
      return;
    }
    root.innerHTML = items.map((item, index) => {
      const activeClass = index === propsRef.selectedIndex ? ' is-active' : '';
      return `
        <button type="button" class="corechat-editor-suggest__item${activeClass}" data-index="${index}">
          <span class="corechat-editor-suggest__title">${escapeHtml(item.label)}</span>
          <span class="corechat-editor-suggest__subtitle">${escapeHtml(item.subtitle || '')}</span>
        </button>
      `;
    }).join('');

    root.querySelectorAll('[data-index]').forEach((node) => {
      node.addEventListener('mousedown', (event) => {
        event.preventDefault();
        const index = Number(node.getAttribute('data-index') || 0);
        const item = items[index];
        if (item) {
          propsRef.command(item);
        }
      });
    });
  }

  return {
    onStart(props) {
      propsRef = props;
      root = document.createElement('div');
      root.className = 'corechat-editor-suggest';
      document.body.appendChild(root);
      this.onUpdate(props);
    },
    onUpdate(props) {
      propsRef = props;
      if (!root) {
        return;
      }
      render();
      positionRoot();
    },
    onKeyDown(props) {
      propsRef = props;
      if (props.event.key === 'Escape') {
        destroy();
        return true;
      }
      return false;
    },
    onExit() {
      destroy();
    },
  };
}

const MentionEntity = Mention.extend({
  name: 'mentionEntity',
  addAttributes() {
    return {
      kind: { default: 'entity' },
      entityType: { default: '' },
      entityId: { default: null },
      label: { default: null },
      href: { default: '' },
      subtitle: { default: '' },
      versionToken: { default: '' },
    };
  },
  renderHTML({ node, HTMLAttributes }) {
    const kind = node.attrs.kind === 'user' ? 'user' : 'entity';
    const attrs = {
      ...HTMLAttributes,
      class: kind === 'user' ? 'corechat-inline-mention corechat-inline-mention--user' : 'corechat-inline-mention corechat-inline-mention--entity',
      'data-entity-type': node.attrs.entityType || '',
      'data-entity-id': node.attrs.entityId || '',
      'data-mention-kind': kind,
      href: node.attrs.href || null,
    };
    const tag = node.attrs.href ? 'a' : 'span';
    return [tag, attrs, node.attrs.label || '@mention'];
  },
}).configure({
  HTMLAttributes: {},
  suggestion: {
    char: '@',
    items: async ({ query }) => {
      const response = await fetch(`router.php?view=corechat&action=mention_lookup&q=${encodeURIComponent(query)}&limit=8`, {
        headers: {
          Accept: 'application/json',
          'X-Requested-With': 'XMLHttpRequest',
        },
        credentials: 'same-origin',
      });
      const payload = await response.json().catch(() => ({ ok: false, items: [] }));
      return payload && payload.ok && Array.isArray(payload.items) ? payload.items : [];
    },
    render: createSuggestionRenderer,
    command: ({ editor, range, props }) => {
      editor
        .chain()
        .focus()
        .insertContentAt(range, [{
          type: 'mentionEntity',
          attrs: {
            kind: props.kind || 'entity',
            entityType: props.entity_type || '',
            entityId: props.entity_id || null,
            label: props.label || '@mention',
            href: props.href || '',
            subtitle: props.subtitle || '',
            versionToken: props.version_token || '',
          },
        }, { type: 'text', text: ' ' }])
        .run();
    },
  },
});

const HashtagEntity = Mention.extend({
  name: 'hashtagEntity',
  addAttributes() {
    return {
      slug: { default: '' },
      label: { default: null },
    };
  },
  renderHTML({ node, HTMLAttributes }) {
    const slug = String(node.attrs.slug || '').trim();
    const label = String(node.attrs.label || '').trim() || (slug ? `#${slug}` : '#tag');
    return ['a', {
      ...HTMLAttributes,
      href: '#',
      class: 'corechat-inline-hashtag',
      'data-hashtag-slug': slug,
      'data-hashtag-label': label,
    }, label];
  },
}).configure({
  HTMLAttributes: {},
  suggestion: {
    char: '#',
    items: async ({ query }) => {
      const response = await fetch(`router.php?view=corechat&action=hashtag_lookup&q=${encodeURIComponent(query)}&limit=8`, {
        headers: {
          Accept: 'application/json',
          'X-Requested-With': 'XMLHttpRequest',
        },
        credentials: 'same-origin',
      });
      const payload = await response.json().catch(() => ({ ok: false, items: [] }));
      return payload && payload.ok && Array.isArray(payload.items) ? payload.items : [];
    },
    render: createSuggestionRenderer,
    command: ({ editor, range, props }) => {
      const slug = String(props.slug || '').trim();
      const label = String(props.label || '').trim() || (slug ? `#${slug}` : '#tag');
      editor
        .chain()
        .focus()
        .insertContentAt(range, [{
          type: 'hashtagEntity',
          attrs: {
            slug,
            label,
          },
        }, { type: 'text', text: ' ' }])
        .run();
    },
  },
});

const RemoteImageNode = Node.create({
  name: 'remoteImage',
  group: 'block',
  atom: true,
  selectable: true,
  draggable: false,
  addAttributes() {
    return {
      src: { default: '' },
    };
  },
  parseHTML() {
    return [{ tag: 'figure[data-corechat-remote-image]' }];
  },
  renderHTML({ node }) {
    const src = normalizeRemoteImageUrl(node.attrs.src || '');
    if (!src) {
      return ['figure', { 'data-corechat-remote-image': '1', class: 'corechat-media-embed corechat-media-embed--image is-invalid' }];
    }
    return ['figure', { 'data-corechat-remote-image': '1', class: 'corechat-media-embed corechat-media-embed--image' },
      ['a', { class: 'corechat-media-embed__frame', href: src, target: '_blank', rel: 'noopener noreferrer nofollow' },
        ['img', { class: 'corechat-media-embed__image', src, alt: 'Imagen compartida en el chat', loading: 'lazy' }],
      ],
      ['figcaption', { class: 'corechat-media-embed__meta' },
        ['a', { href: src, target: '_blank', rel: 'noopener noreferrer nofollow' }, 'Ver imagen completa'],
      ],
    ];
  },
  addCommands() {
    return {
      insertRemoteImage: (src) => ({ commands }) => {
        const normalized = normalizeRemoteImageUrl(src);
        if (!normalized) {
          return false;
        }
        return commands.insertContent([
          { type: 'remoteImage', attrs: { src: normalized } },
          { type: 'paragraph' },
        ]);
      },
    };
  },
});

const YoutubeEmbedNode = Node.create({
  name: 'youtubeEmbed',
  group: 'block',
  atom: true,
  selectable: true,
  draggable: false,
  addAttributes() {
    return {
      src: { default: '' },
      videoId: { default: '' },
    };
  },
  parseHTML() {
    return [{ tag: 'figure[data-corechat-youtube-embed]' }];
  },
  renderHTML({ node }) {
    const youtube = parseYoutubeUrl(node.attrs.src || '');
    if (!youtube) {
      return ['figure', { 'data-corechat-youtube-embed': '1', class: 'corechat-media-embed corechat-media-embed--youtube is-invalid' }];
    }
    return ['figure', { 'data-corechat-youtube-embed': '1', class: 'corechat-media-embed corechat-media-embed--youtube' },
      ['div', { class: 'corechat-media-embed__frame corechat-media-embed__frame--video' },
        ['iframe', {
          class: 'corechat-media-embed__iframe',
          src: youtube.embedUrl,
          title: 'Video de YouTube compartido en el chat',
          loading: 'lazy',
          allow: 'accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share',
          allowfullscreen: 'allowfullscreen',
          referrerpolicy: 'strict-origin-when-cross-origin',
        }],
      ],
      ['figcaption', { class: 'corechat-media-embed__meta' },
        ['a', { href: youtube.watchUrl, target: '_blank', rel: 'noopener noreferrer nofollow' }, 'Abrir en YouTube'],
      ],
    ];
  },
  addCommands() {
    return {
      insertYoutubeEmbed: (src) => ({ commands }) => {
        const youtube = parseYoutubeUrl(src);
        if (!youtube) {
          return false;
        }
        return commands.insertContent([
          { type: 'youtubeEmbed', attrs: { src: youtube.watchUrl, videoId: youtube.videoId } },
          { type: 'paragraph' },
        ]);
      },
    };
  },
});

window.CoreChatEditor = {
  validateRemoteImageUrl(value) {
    return normalizeRemoteImageUrl(value);
  },
  validateYoutubeUrl(value) {
    return parseYoutubeUrl(value);
  },
  mount(options = {}) {
    const element = options.element;
    if (!(element instanceof HTMLElement)) {
      return null;
    }
    const editor = new Editor({
      element,
      extensions: [
        StarterKit.configure({
          heading: { levels: [3] },
        }),
        Placeholder.configure({
          placeholder: options.placeholder || 'Escribe un mensaje. Usa @ para citar y añade imagen o YouTube por enlace.',
        }),
        MentionEntity,
        HashtagEntity,
        RemoteImageNode,
        YoutubeEmbedNode,
      ],
      editorProps: {
        attributes: {
          class: 'corechat-prosemirror',
        },
        handleKeyDown: (_view, event) => {
          if (event.key === 'Enter' && (event.ctrlKey || event.metaKey)) {
            event.preventDefault();
            if (typeof options.onSubmit === 'function') {
              options.onSubmit();
            }
            return true;
          }
          if (event.key === 'Escape' && typeof options.onEscape === 'function') {
            options.onEscape();
          }
          return false;
        },
      },
      content: {
        type: 'doc',
        content: [{ type: 'paragraph' }],
      },
      onUpdate: ({ editor: instance }) => {
        if (typeof options.onUpdate === 'function') {
          options.onUpdate({
            json: instance.getJSON(),
            html: instance.getHTML(),
            text: instance.getText(),
          });
        }
      },
    });
    return editor;
  },
};
