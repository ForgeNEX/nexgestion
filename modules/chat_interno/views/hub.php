<?php
$canModerate = false;
if (isset($gestor_modulos) && isset($current_group_id)) {
    $canModerate = $gestor_modulos->tienePermiso('chat_interno', 'chat_interno_hub.anuncios_moderar', (int) $current_group_id);
}
?>
<div id="chat-interno-root" data-module-root="chat_interno" class="wf-chat-root">
  <style>
    [data-module-root="chat_interno"].wf-chat-root {
      display: grid !important;
      grid-template-columns: 260px 1fr 220px;
      height: calc(100vh - 160px);
      background: #ffffff;
      border: 1px solid #e5e7eb;
      border-radius: 12px;
      overflow: hidden;
      font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Helvetica, Arial, sans-serif;
      margin-top: 10px;
    }

    /* Sidebar Izquierda */
    [data-module-root="chat_interno"] .chat-sidebar-left {
      background: #f9fafb;
      border-right: 1px solid #e5e7eb;
      display: flex;
      flex-direction: column;
      overflow: hidden;
    }

    /* Área Central */
    [data-module-root="chat_interno"] .chat-main {
      display: flex;
      flex-direction: column;
      background: #fff;
      overflow: hidden;
    }

    /* Sidebar Derecha */
    [data-module-root="chat_interno"] .chat-sidebar-right {
      background: #f9fafb;
      border-left: 1px solid #e5e7eb;
      display: flex;
      flex-direction: column;
      overflow: hidden;
    }

    /* Cabeceras */
    [data-module-root="chat_interno"] .chat-header {
      height: 56px;
      min-height: 56px;
      padding: 0 16px;
      display: flex;
      align-items: center;
      border-bottom: 1px solid #e5e7eb;
      font-weight: 700;
      font-size: 15px;
      color: #111827;
      background: #fff;
    }

    /* Secciones de la sidebar */
    [data-module-root="chat_interno"] .sidebar-section-title {
      padding: 16px 16px 8px;
      font-size: 11px;
      font-weight: 700;
      color: #6b7280;
      text-transform: uppercase;
      letter-spacing: 0.05em;
    }
    [data-module-root="chat_interno"] .left-tabs {
      display: grid;
      grid-template-columns: 1fr 1fr;
      gap: 6px;
      padding: 10px 12px 2px;
      border-bottom: 1px solid #e5e7eb;
      background: #fff;
    }
    [data-module-root="chat_interno"] .left-tab-btn {
      border: 1px solid #e5e7eb;
      background: #fff;
      color: #4b5563;
      border-radius: 8px;
      padding: 7px 10px;
      font-size: 12px;
      font-weight: 600;
      cursor: pointer;
    }
    [data-module-root="chat_interno"] .left-tab-btn.active {
      background: #eef2ff;
      color: #4338ca;
      border-color: #c7d2fe;
    }

    /* Items de Lista */
    [data-module-root="chat_interno"] .list-item {
      padding: 8px 12px;
      margin: 2px 8px;
      border-radius: 6px;
      cursor: pointer;
      font-size: 14px;
      display: flex;
      align-items: center;
      gap: 10px;
      color: #4b5563;
      transition: all 0.15s ease;
      white-space: nowrap;
      overflow: hidden;
    }
    [data-module-root="chat_interno"] .list-item:hover { background: #f3f4f6; color: #111827; }
    [data-module-root="chat_interno"] .list-item.active { background: #e0e7ff; color: #4338ca; font-weight: 600; }

    /* Mensajes */
    [data-module-root="chat_interno"] .message-list {
      flex-grow: 1;
      overflow-y: auto;
      padding: 20px;
      display: flex;
      flex-direction: column;
      gap: 12px;
    }
    [data-module-root="chat_interno"] .message-row { display: flex; gap: 12px; margin-bottom: 4px; }
    [data-module-root="chat_interno"] .avatar {
      width: 38px; height: 38px;
      background: #4338ca; color: #fff;
      border-radius: 8px;
      display: flex; align-items: center; justify-content: center;
      font-weight: 700; font-size: 14px; flex-shrink: 0;
      overflow: hidden;
      border: 1px solid #e5e7eb;
    }
    [data-module-root="chat_interno"] .avatar img {
      width: 100%;
      height: 100%;
      object-fit: cover;
    }
    [data-module-root="chat_interno"] .message-body { flex-grow: 1; min-width: 0; }
    [data-module-root="chat_interno"] .message-header { display: flex; align-items: baseline; gap: 8px; margin-bottom: 2px; }
    [data-module-root="chat_interno"] .sender-name { font-weight: 700; color: #111827; font-size: 14px; }
    [data-module-root="chat_interno"] .message-time { font-size: 11px; color: #9ca3af; }
    [data-module-root="chat_interno"] .message-bubble {
      border: 1px solid #e5e7eb;
      border-left-width: 4px;
      border-radius: 10px;
      background: #ffffff;
      padding: 8px 10px;
    }
    [data-module-root="chat_interno"] .message-text { font-size: 14px; color: #374151; line-height: 1.5; word-wrap: break-word; }

    /* Input */
    [data-module-root="chat_interno"] .chat-input-area { padding: 16px; border-top: 1px solid #e5e7eb; }
    [data-module-root="chat_interno"] .chat-input-wrapper {
      display: flex; align-items: center; background: #f3f4f6;
      border-radius: 10px; padding: 4px 12px; gap: 8px; border: 1px solid transparent;
    }
    [data-module-root="chat_interno"] .chat-input-wrapper:focus-within { border-color: #c7d2fe; background: #fff; box-shadow: 0 0 0 2px rgba(199, 210, 254, 0.5); }
    [data-module-root="chat_interno"] .chat-input {
      flex-grow: 1; background: transparent; border: none; outline: none;
      padding: 10px 0; font-size: 14px; color: #111827;
    }

    /* Online */
    [data-module-root="chat_interno"] .status-dot { width: 8px; height: 8px; border-radius: 50%; background: #d1d5db; border: 2px solid #fff; box-shadow: 0 0 0 1px #e5e7eb; }
    [data-module-root="chat_interno"] .status-dot.online { background: #10b981; }

    /* Scrollbars */
    [data-module-root="chat_interno"] *::-webkit-scrollbar { width: 6px; }
    [data-module-root="chat_interno"] *::-webkit-scrollbar-track { background: transparent; }
    [data-module-root="chat_interno"] *::-webkit-scrollbar-thumb { background: #d1d5db; border-radius: 10px; }

    @media (max-width: 1024px) {
      [data-module-root="chat_interno"].wf-chat-root { grid-template-columns: 200px 1fr; }
      [data-module-root="chat_interno"] .chat-sidebar-right { display: none; }
    }
  </style>

  <!-- Columna 1: Navegación -->
  <aside class="chat-sidebar-left">
    <div class="chat-header">Hub de Chat</div>
    <div class="left-tabs">
      <button type="button" id="chat-left-tab-channels" class="left-tab-btn active">Canales</button>
      <button type="button" id="chat-left-tab-dm" class="left-tab-btn">Privados</button>
    </div>
    <div class="overflow-y-auto grow">
      <div id="chat-channels-wrap">
        <div class="sidebar-section-title">Salas Públicas</div>
        <div id="chat-channels-list"></div>
      </div>
      <div id="chat-dm-wrap" style="display:none;">
        <div class="sidebar-section-title">Mensajes Directos</div>
        <div id="chat-dm-list"></div>
      </div>
    </div>
  </aside>

  <!-- Columna 2: Chat -->
  <main class="chat-main">
    <div class="chat-header" id="chat-active-title"># Selecciona una sala</div>
    <div id="chat-messages" class="message-list">
      <div class="text-center text-secondary py-20 opacity-50">Bienvenido al chat interno.</div>
    </div>
    <div class="chat-input-area">
      <form id="chat-global-form" class="chat-input-wrapper">
        <input id="chat-global-input" type="text" class="chat-input" placeholder="Escribe un mensaje aquí..." autocomplete="off">
        <button type="submit" class="bg-indigo-600 hover:bg-indigo-700 text-white px-4 py-2 rounded-lg text-sm font-bold transition-colors">Enviar</button>
      </form>
    </div>
  </main>

  <!-- Columna 3: Miembros -->
  <aside class="chat-sidebar-right">
    <div class="chat-header">Miembros</div>
    <div class="sidebar-section-title">En línea</div>
    <div id="chat-online-list" class="overflow-y-auto"></div>
  </aside>

  <script data-fragment-script="chat-interno-hub">
  (() => {
    const scriptEl = document.currentScript;
    const root = (scriptEl && scriptEl.closest('[data-module-root="chat_interno"]'))
      || document.getElementById('chat-interno-root');
    if (!root) {
      return;
    }
    const apiUrl = 'router.php?view=chat_interno_hub&action=api';
    const actionBase = 'router.php?view=chat_interno_hub&action=';
    const myId = <?php echo (int)($_SESSION['user_id'] ?? 0); ?>;

    const state = {
      people: [],
      channels: [],
      activeId: null,
      activeType: 'channel',
      leftMode: 'channels',
      messages: []
    };

    const tabChannels = root.querySelector('#chat-left-tab-channels');
    const tabDm = root.querySelector('#chat-left-tab-dm');
    const channelsWrap = root.querySelector('#chat-channels-wrap');
    const dmWrap = root.querySelector('#chat-dm-wrap');
    const channelsList = root.querySelector('#chat-channels-list');
    const dmList = root.querySelector('#chat-dm-list');
    const onlineList = root.querySelector('#chat-online-list');
    const messageBox = root.querySelector('#chat-messages');
    const activeTitle = root.querySelector('#chat-active-title');
    const chatForm = root.querySelector('#chat-global-form');
    const chatInput = root.querySelector('#chat-global-input');
    if (!tabChannels || !tabDm || !channelsWrap || !dmWrap || !channelsList || !dmList || !onlineList || !messageBox || !activeTitle || !chatForm || !chatInput) {
      return;
    }

    const setLeftMode = (mode) => {
      state.leftMode = mode === 'dm' ? 'dm' : 'channels';
      const showChannels = state.leftMode === 'channels';
      channelsWrap.style.display = showChannels ? '' : 'none';
      dmWrap.style.display = showChannels ? 'none' : '';
      tabChannels.classList.toggle('active', showChannels);
      tabDm.classList.toggle('active', !showChannels);
    };

    const parseJsonSafe = async (response) => {
      const raw = await response.text();
      try {
        return JSON.parse(raw);
      } catch (e) {
        return {
          ok: false,
          error: 'Respuesta no JSON del servidor.',
          status: response.status,
          raw_preview: String(raw || '').slice(0, 240)
        };
      }
    };

    const get = async (params) => {
      const r = await fetch(apiUrl + '&' + new URLSearchParams(params).toString(), {
        headers: {
          'Accept': 'application/json',
          'X-Requested-With': 'XMLHttpRequest'
        }
      });
      return parseJsonSafe(r);
    };

    const post = async (action, payload) => {
      const r = await fetch(actionBase + action, {
        method: 'POST',
        headers: {
          'Accept': 'application/json',
          'X-Requested-With': 'XMLHttpRequest',
          'Content-Type': 'application/x-www-form-urlencoded'
        },
        body: new URLSearchParams(payload)
      });
      return parseJsonSafe(r);
    };

    const userColor = (id) => {
      const palette = ['#2563eb','#7c3aed','#0891b2','#059669','#d97706','#db2777','#e11d48','#0ea5e9'];
      return palette[Math.abs(Number(id || 0)) % palette.length];
    };

    const renderList = () => {
      channelsList.innerHTML = state.channels.map(c => `
        <div onclick="window.wfChat.setChat(${c.id}, 'channel')" class="list-item ${state.activeId == c.id && state.activeType == 'channel' ? 'active' : ''}">
          <span class="opacity-40">#</span> <span class="truncate">${c.name}</span>
          ${Number(c.unread || 0) > 0 ? '<span class="ml-auto w-2 h-2 rounded-full bg-red-500 animate-pulse"></span>' : ''}
        </div>
      `).join('');

      dmList.innerHTML = state.people.filter(p => !p.is_me).map(p => `
        <div onclick="window.wfChat.setChat(${p.id}, 'dm')" class="list-item ${state.activeId == p.id && state.activeType == 'dm' ? 'active' : ''}">
          <span class="avatar" style="width:22px;height:22px;border-color:${userColor(p.id)};"><img src="${p.avatar_url || ''}" alt="${(p.name || '').replace(/\"/g, '&quot;')}"></span>
          <span class="status-dot ${p.online ? 'online' : ''}"></span> <span class="truncate">${p.name}</span>
          ${Number(p.unread_dm || 0) > 0 ? '<span class="ml-auto w-2 h-2 rounded-full bg-red-500 animate-pulse"></span>' : ''}
        </div>
      `).join('');

      onlineList.innerHTML = state.people.filter(p => p.online).map(p => `
        <div class="list-item">
          <span class="avatar" style="width:22px;height:22px;border-color:${userColor(p.id)};"><img src="${p.avatar_url || ''}" alt="${(p.name || '').replace(/\"/g, '&quot;')}"></span>
          <span class="status-dot online"></span>
          <span class="truncate font-medium">${p.name}${p.is_me ? ' (Tú)' : ''}</span>
        </div>
      `).join('');
    };

    const renderMessages = () => {
      if (!state.activeId) return;
      if (state.messages.length === 0) {
        messageBox.innerHTML = '<div class="text-center py-20 opacity-30 text-sm italic">No hay mensajes aún. ¡Comienza la conversación!</div>';
        return;
      }
      messageBox.innerHTML = state.messages.map(m => {
        const initials = (m.sender_name || '?')[0].toUpperCase();
        const borderColor = userColor(m.sender_user_id);
        return `
          <div class="message-row">
            <div class="avatar" style="border-color:${borderColor}">
              ${m.avatar_url ? `<img src="${m.avatar_url}" alt="${(m.sender_name || '').replace(/\"/g, '&quot;')}">` : initials}
            </div>
            <div class="message-body">
              <div class="message-header">
                <span class="sender-name">${m.sender_name}</span>
                <span class="message-time">${m.created_at.split(' ')[1].substring(0, 5)}</span>
              </div>
              <div class="message-bubble" style="border-left-color:${borderColor}">
                <div class="message-text">${(m.message_text || '').replace(/</g, '&lt;')}</div>
              </div>
            </div>
          </div>
        `;
      }).join('');
      messageBox.scrollTop = messageBox.scrollHeight;
    };

    window.wfChat = {
      setChat: async (id, type) => {
        state.activeId = id;
        state.activeType = type;
        setLeftMode(type === 'dm' ? 'dm' : 'channels');
        const chatObj = type === 'channel' ? state.channels.find(c => c.id == id) : state.people.find(p => p.id == id);
        activeTitle.textContent = (type === 'channel' ? '# ' : '@ ') + (chatObj?.name || 'Chat');

        renderList();
        await window.wfChat.refreshMessages();
      },
      refreshMessages: async () => {
        if (!state.activeId) return;
        let data;
        if (state.activeType === 'channel') {
          data = await get({ mode: 'channel_messages', channel_id: String(state.activeId) });
        } else {
          const res = await post('open_dm', { target_user_id: String(state.activeId) });
          if (res.ok) {
            data = await get({ mode: 'conversation', conversation_id: String(res.conversation_id) });
          }
        }
        if (data?.ok) {
          state.messages = data.messages || [];
          renderMessages();
        }
      }
    };

    const sync = async () => {
      const data = await get({ mode: 'snapshot' });
      if (data.ok) {
        state.people = data.people || [];
        state.channels = (data.channels || []).filter(c => !Number(c.is_announcement_board));
        renderList();
        if (!state.activeId && state.channels.length > 0) {
          window.wfChat.setChat(state.channels[0].id, 'channel');
        } else {
          await window.wfChat.refreshMessages();
        }
      } else if (messageBox) {
        messageBox.innerHTML = '<div class="text-center py-8 text-red-600 text-sm">Error de chat: ' + (data.error || 'No se pudo sincronizar.') + '</div>';
      }
    };

    chatForm.onsubmit = async (e) => {
      e.preventDefault();
      const text = chatInput.value.trim();
      if (!text || !state.activeId) return;

      chatInput.value = '';
      let res;
      if (state.activeType === 'channel') {
        res = await post('send_channel_message', { channel_id: String(state.activeId), message: text });
      } else {
        res = await post('send_dm', { target_user_id: String(state.activeId), message: text });
      }

      if (res.ok) {
        await window.wfChat.refreshMessages();
      } else if (messageBox) {
        messageBox.innerHTML = '<div class="text-center py-8 text-red-600 text-sm">Error enviando mensaje: ' + (res.error || 'Acción no disponible.') + '</div>';
      }
    };

    tabChannels.addEventListener('click', () => setLeftMode('channels'));
    tabDm.addEventListener('click', () => setLeftMode('dm'));

    if (window.__chatInternoTimer) clearInterval(window.__chatInternoTimer);
    setLeftMode('channels');
    sync();
    window.__chatInternoTimer = setInterval(sync, 5000);
  })();
  </script>
</div>
