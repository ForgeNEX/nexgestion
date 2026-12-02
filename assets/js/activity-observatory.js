(function () {
    'use strict';

    if (window.CRMActivityObservatory) return;

    const palette = ['#0f766e', '#2563eb', '#9333ea', '#c2410c', '#be123c', '#047857', '#b45309', '#4338ca'];
    const mountedRoots = new WeakMap();

    function escapeHtml(value) {
        return String(value == null ? '' : value)
            .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;').replace(/'/g, '&#039;');
    }

    function hash(value) {
        let result = 0;
        String(value).split('').forEach(function (char) { result = ((result << 5) - result) + char.charCodeAt(0); result |= 0; });
        return Math.abs(result);
    }

    function asDate(value) {
        const raw = String(value || '');
        const date = new Date(raw.includes('T') ? raw : raw.replace(' ', 'T'));
        return Number.isNaN(date.getTime()) ? null : date;
    }

    function formatTime(value) {
        const date = asDate(value);
        return date ? date.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' }) : 'sin fecha';
    }

    function formatAge(seconds) {
        const age = Number(seconds);
        if (!Number.isFinite(age)) return 'sin sesión reciente';
        if (age < 60) return 'hace menos de 1 min';
        return 'hace ' + Math.floor(age / 60) + ' min';
    }

    function formatDuration(seconds) {
        const value = Number(seconds);
        if (!Number.isFinite(value) || value < 0) return '';
        if (value < 60) return 'menos de 1 min';
        const minutes = Math.floor(value / 60);
        if (minutes < 60) return minutes + ' min';
        const hours = Math.floor(minutes / 60);
        const rest = minutes % 60;
        return hours + ' h' + (rest > 0 ? ' ' + rest + ' min' : '');
    }

    function presenceTimingLabel(presence) {
        const data = presence || {};
        if (data.client_type === 'agent') {
            return data.state === 'present'
                ? 'Agente activo · evento reciente'
                : (Number.isFinite(Number(data.age_seconds))
                    ? 'Última actividad IA ' + formatAge(data.age_seconds)
                    : 'Sin actividad IA registrada');
        }
        const source = data.client_type === 'mobile'
            ? ' · App móvil'
            : (data.client_type === 'mixed' ? ' · Web + móvil' : ' · Web');
        if (data.state === 'present') {
            const since = data.connected_since ? 'desde ' + formatTime(data.connected_since) : 'sesión reciente';
            const duration = formatDuration(data.online_seconds);
            return 'Conectado ' + since + (duration ? ' · ' + duration : '') + source;
        }
        return Number.isFinite(Number(data.age_seconds))
            ? 'Última conexión ' + formatAge(data.age_seconds) + source
            : 'Sin última conexión registrada' + source;
    }

    function detailHtml(payload) {
        const detail = payload && payload.detail ? payload.detail : {};
        const user = detail.user || detail.agent || {};
        const isAgent = !!detail.agent;
        const character = detail.character || {};
        const presence = character.presence || {};
        const events = Array.isArray(detail.events) ? detail.events : [];
        const eventHtml = events.length ? events.map(function (event) {
            const resourceLink = event.resource_url
                ? '<a class="label-mono text-[9px] text-tertiary hover:underline" href="' + escapeHtml(event.resource_url) + '">Abrir registro</a>'
                : '';
            return '<li class="activity-observatory-event" data-source="' + escapeHtml(event.source || 'audit') + '" data-attention="' + (event.attention ? '1' : '0') + '">' +
                '<div class="flex items-start justify-between gap-3"><span class="text-sm font-semibold text-primary">' + escapeHtml(event.summary || 'Actividad registrada') + '</span><time class="label-mono shrink-0 text-[9px] text-secondary">' + escapeHtml(formatTime(event.created_at)) + '</time></div>' +
                '<div class="mt-1 flex items-center justify-between gap-2"><p class="label-mono text-[9px] text-secondary">' + escapeHtml(event.actor_type === 'agent' ? 'Agente IA' : (event.actor_type || 'Sistema')) + (event.resource_type ? ' · ' + escapeHtml(event.resource_type) : '') + '</p>' + resourceLink + '</div>' +
                '</li>';
        }).join('') : '<li class="label-mono text-[10px] text-secondary">No hay actividad reciente asociada.</li>';

        return '<div class="space-y-5">' +
            '<div class="rounded-2xl border border-secondary/10 bg-neutral/30 p-4"><div class="flex items-start justify-between gap-3"><div><p class="label-mono text-[9px] text-secondary">' + (isAgent ? 'Perfil de agente IA #' : 'Usuario CRM #') + escapeHtml(user.id || '') + '</p><h4 class="mt-1 text-2xl font-display font-bold uppercase text-primary">' + escapeHtml(user.name || (isAgent ? 'Agente IA' : 'Usuario')) + '</h4><p class="mt-1 text-sm text-secondary">' + escapeHtml(isAgent ? (user.description || 'Perfil agentico conectado al CRM') : (user.email || '')) + '</p></div><span class="rounded-full border border-secondary/15 px-2 py-1 label-mono text-[9px] text-primary">' + escapeHtml(isAgent ? 'Agente IA' : (user.group_name || 'Sin grupo')) + '</span></div>' +
            '<div class="mt-3 flex flex-wrap gap-2"><span class="rounded-full border border-secondary/15 px-2 py-1 label-mono text-[9px] text-primary">Dpto: ' + escapeHtml(user.department || (isAgent ? 'Agentes de IA' : 'Sin departamento')) + '</span>' + (isAgent ? '' : '<span class="rounded-full border border-secondary/15 px-2 py-1 label-mono text-[9px] text-primary">Sexo: ' + escapeHtml(user.sex_label || 'No especificado') + '</span>') + '</div>' +
            '<div class="mt-4 grid grid-cols-1 gap-2 text-center sm:grid-cols-3"><div class="rounded-xl border border-secondary/10 bg-surface p-3"><p class="label-mono text-[9px] text-secondary">Estado</p><p class="mt-1 text-sm font-bold text-primary">' + escapeHtml(presence.label || 'Fuera de línea') + '</p></div><div class="rounded-xl border border-secondary/10 bg-surface p-3"><p class="label-mono text-[9px] text-secondary">Tiempo</p><p class="mt-1 text-sm font-bold text-primary">' + escapeHtml(presenceTimingLabel(presence)) + '</p></div><div class="rounded-xl border border-secondary/10 bg-surface p-3"><p class="label-mono text-[9px] text-secondary">Sesiones</p><p class="mt-1 text-sm font-bold text-primary">' + escapeHtml(presence.session_count || 0) + '</p></div></div></div>' +
            '<div><h5 class="font-display font-bold uppercase text-primary">Actividad reciente</h5><ul class="mt-3 space-y-2">' + eventHtml + '</ul></div>' +
            '<p class="label-mono text-[9px] text-secondary">La actividad es una lectura retrasada de auditoría y registros agenticos. No se pueden ejecutar acciones desde este panel.</p>' +
            '</div>';
    }

    function openCharacterDetail(endpoint, entityId, entityType) {
        if (!window.CorePines || typeof window.CorePines.openSlideover !== 'function') return;
        window.CorePines.openSlideover({ title: entityType === 'agent' ? 'Situación del agente IA' : 'Situación del usuario', html: '<p class="label-mono text-[10px] text-secondary">Cargando actividad…</p>' });
        const query = entityType === 'agent'
            ? 'agent_profile_id=' + encodeURIComponent(entityId)
            : 'user_id=' + encodeURIComponent(entityId);
        fetch(endpoint + '?' + query + '&limit=30', { credentials: 'same-origin', headers: { Accept: 'application/json' } })
            .then(function (response) {
                return response.json().then(function (body) {
                    if (!response.ok || !body.ok) throw new Error(body.error || 'No se pudo cargar el detalle.');
                    return body;
                });
            })
            .then(function (body) {
                const root = document.getElementById('core-pines-slideover-root');
                const node = root && root.querySelector('[data-core-pines-slideover-body="1"]');
                if (node) node.innerHTML = detailHtml(body);
            })
            .catch(function (error) {
                const root = document.getElementById('core-pines-slideover-root');
                const node = root && root.querySelector('[data-core-pines-slideover-body="1"]');
                if (node) node.innerHTML = '<p class="text-sm text-red-700">' + escapeHtml(error.message || 'No se pudo cargar el detalle.') + '</p>';
            });
    }

    function mount(root) {
        if (!(root instanceof HTMLElement) || root.dataset.observatoryMounted === '1') return;
        root.dataset.observatoryMounted = '1';
        const endpoint = root.dataset.observatoryEndpoint || '';
        const viewport = root.querySelector('[data-observatory-viewport]');
        const world = root.querySelector('[data-observatory-world]');
        const charactersNode = root.querySelector('[data-observatory-characters]');
        const directoryNode = root.querySelector('[data-observatory-directory]');
        const feedNode = root.querySelector('[data-observatory-feed]');
        const connectionNode = root.querySelector('[data-observatory-connection]');
        const state = { characters: [], events: [], cursors: { audit_id: 0, agent_activity_id: 0 }, zoom: 1, x: 0, y: 0, paused: false, interval: null, dragging: false, startX: 0, startY: 0 };
        if (!endpoint || !viewport || !world || !charactersNode || !directoryNode || !feedNode) return;

        function setConnection(label, tone) {
            if (!connectionNode) return;
            const color = tone === 'ok' ? '#10b981' : (tone === 'error' ? '#ef4444' : '#94a3b8');
            connectionNode.innerHTML = '<span class="h-2 w-2 rounded-full" style="background:' + color + '"></span>' + escapeHtml(label);
        }

        function applyWorldTransform() { world.style.transform = 'translate(' + state.x + 'px,' + state.y + 'px) scale(' + state.zoom + ')'; }
        function setZoom(value) { state.zoom = Math.max(.72, Math.min(1.65, value)); applyWorldTransform(); }

        function render() {
            const characters = state.characters.slice().sort(function (a, b) { return (Number(a.id) || 0) - (Number(b.id) || 0); });
            const present = characters.filter(function (item) { return item.presence && item.presence.state === 'present'; }).length;
            const notes = characters.reduce(function (total, item) { return total + Number((item.metrics || {}).recent_notes || 0); }, 0);
            const totalNode = root.querySelector('[data-observatory-total]');
            const presentNode = root.querySelector('[data-observatory-present]');
            const notesNode = root.querySelector('[data-observatory-notes]');
            if (totalNode) totalNode.textContent = String(characters.length);
            if (presentNode) presentNode.textContent = String(present);
            if (notesNode) notesNode.textContent = String(notes);

            const departmentMap = new Map();
            characters.forEach(function (character) {
                const department = String(character.department || 'Sin departamento').trim() || 'Sin departamento';
                if (!departmentMap.has(department)) departmentMap.set(department, []);
                departmentMap.get(department).push(character);
            });

            function characterMarkup(character) {
                const presence = character.presence || {};
                const metrics = character.metrics || {};
                const accent = palette[hash(character.id) % palette.length];
                const noteCount = Number(metrics.recent_notes || 0);
                const present = presence.state === 'present';
                const mobileSource = presence.client_type === 'mobile' || presence.client_type === 'mixed';
                const entityType = character.entity_type || 'user';
                const entityId = entityType === 'agent' ? character.agent_profile_id : character.id;
                const avatarUrl = String(character.avatar_url || '');
                const fallbackFigure = '<span class="activity-observatory-character__figure" aria-hidden="true"><span class="activity-observatory-character__head"></span><span class="activity-observatory-character__body"></span><span class="activity-observatory-character__feet"></span></span>';
                const avatar = present
                    ? (avatarUrl ? '<img class="activity-observatory-character__avatar" src="' + escapeHtml(avatarUrl) + '" alt="" loading="lazy">' : fallbackFigure)
                    : '<span class="activity-observatory-character__empty-seat" aria-hidden="true"></span>';
                const deviceBadge = present && mobileSource
                    ? '<span class="activity-observatory-character__device" title="Conectado desde la app móvil" aria-hidden="true">▣</span>'
                    : '';
                return '<button type="button" class="activity-observatory-character activity-observatory-character--in-room' + (entityType === 'agent' ? ' activity-observatory-character--agent' : '') + '" data-observatory-entity-type="' + escapeHtml(entityType) + '" data-observatory-entity-id="' + escapeHtml(entityId) + '" data-presence="' + escapeHtml(presence.state || 'offline') + '" style="--character-accent:' + accent + '" aria-label="Abrir situación de ' + escapeHtml(character.name || 'Usuario') + ', ' + escapeHtml(presenceTimingLabel(presence)) + '">' +
                    (present ? '<span class="activity-observatory-character__pulse" aria-hidden="true"></span>' : '') +
                    '<span class="activity-observatory-character__desk" aria-hidden="true"></span>' + avatar + deviceBadge +
                    (noteCount > 0 ? '<span class="activity-observatory-character__note-count" title="' + noteCount + ' notas recientes">' + noteCount + '</span>' : '') +
                    '<span class="activity-observatory-character__label">' + escapeHtml(character.name || 'Usuario') + '</span><span class="activity-observatory-character__status">' + escapeHtml(presenceTimingLabel(presence)) + (Number(metrics.recent_activity || 0) > 0 ? ' · ' + metrics.recent_activity + ' eventos' : '') + '</span></button>';
            }

            charactersNode.innerHTML = Array.from(departmentMap.entries()).sort(function (a, b) {
                return a[0].localeCompare(b[0], 'es');
            }).map(function (entry, index) {
                const department = entry[0];
                const members = entry[1];
                const accent = palette[index % palette.length];
                return '<section class="activity-observatory-room" style="--department-accent:' + accent + '" aria-label="Departamento ' + escapeHtml(department) + '">' +
                    '<div class="activity-observatory-room__header"><span>' + escapeHtml(department) + '</span><small>' + members.length + ' ' + (members.length === 1 ? 'persona' : 'personas') + '</small></div>' +
                    '<div class="activity-observatory-room__members">' + members.map(characterMarkup).join('') + '</div></section>';
            }).join('') || '<p class="activity-observatory-empty">No hay usuarios para representar.</p>';

            directoryNode.innerHTML = characters.map(function (character) {
                const presence = character.presence || {};
                const metrics = character.metrics || {};
                const timing = presenceTimingLabel(presence);
                const entityType = character.entity_type || 'user';
                const entityId = entityType === 'agent' ? character.agent_profile_id : character.id;
                return '<button type="button" class="activity-observatory-directory-item" data-observatory-entity-type="' + escapeHtml(entityType) + '" data-observatory-entity-id="' + escapeHtml(entityId) + '"><span class="min-w-0"><strong class="block truncate text-sm text-primary">' + escapeHtml(character.name || 'Usuario') + '</strong><span class="label-mono text-[9px] text-secondary">' + escapeHtml(character.department || 'Sin departamento') + ' · ' + escapeHtml(character.group_name || 'Sin grupo') + '</span></span><span class="shrink-0 text-right"><span class="block label-mono text-[9px] text-primary">' + escapeHtml(timing) + '</span><span class="label-mono text-[9px] text-secondary">' + Number(entityType === 'agent' ? (metrics.recent_activity || 0) : (metrics.recent_notes || 0)) + (entityType === 'agent' ? ' eventos IA' : ' notas') + '</span></span></button>';
            }).join('');

            const events = state.events.slice(0, 50);
            feedNode.innerHTML = events.length ? events.map(function (event) {
                return '<article class="activity-observatory-event" data-source="' + escapeHtml(event.source || 'audit') + '" data-attention="' + (event.attention ? '1' : '0') + '"><div class="flex items-start justify-between gap-3"><p class="text-sm font-semibold text-primary">' + escapeHtml(event.summary || 'Actividad registrada') + '</p><time class="label-mono shrink-0 text-[9px] text-secondary">' + escapeHtml(formatTime(event.created_at)) + '</time></div><p class="mt-1 label-mono text-[9px] text-secondary">' + escapeHtml(event.actor_name || event.actor_type || 'Sistema') + ' · ' + escapeHtml(event.source === 'agent' ? 'Agente IA' : 'Auditoría') + '</p></article>';
            }).join('') : '<p class="px-2 py-8 text-center label-mono text-[10px] text-secondary">Sin actividad registrada en la ventana reciente.</p>';
        }

        function loadSnapshot(initial) {
            if (state.paused && !initial) return Promise.resolve();
            const params = new URLSearchParams({ limit: '50' });
            if (!initial) {
                if (state.cursors.audit_id > 0) params.set('since_audit_id', String(state.cursors.audit_id));
                if (state.cursors.agent_activity_id > 0) params.set('since_agent_activity_id', String(state.cursors.agent_activity_id));
            }
            return fetch(endpoint + '?' + params.toString(), { credentials: 'same-origin', headers: { Accept: 'application/json' } })
                .then(function (response) {
                    return response.json().then(function (body) {
                        if (!response.ok || !body.ok) throw new Error(body.error || 'No se pudo actualizar el observatorio.');
                        return body.snapshot || {};
                    });
                })
                .then(function (snapshot) {
                    state.characters = Array.isArray(snapshot.characters) ? snapshot.characters : state.characters;
                    const incoming = Array.isArray(snapshot.events) ? snapshot.events : [];
                    const eventMap = new Map(state.events.map(function (item) { return [item.id, item]; }));
                    incoming.forEach(function (item) { if (item && item.id) eventMap.set(item.id, item); });
                    state.events = Array.from(eventMap.values()).sort(function (a, b) { return (asDate(b.created_at)?.getTime() || 0) - (asDate(a.created_at)?.getTime() || 0); }).slice(0, 100);
                    const cursors = snapshot.cursors || {};
                    if (Number(cursors.audit_id || 0) > 0) state.cursors.audit_id = Number(cursors.audit_id);
                    if (Number(cursors.agent_activity_id || 0) > 0) state.cursors.agent_activity_id = Number(cursors.agent_activity_id);
                    const updatedNode = root.querySelector('[data-observatory-updated]');
                    if (updatedNode) updatedNode.textContent = formatTime(snapshot.updated_at);
                    setConnection('Actualizado · retraso intencionado', 'ok');
                    render();
                })
                .catch(function () { setConnection('Lectura no disponible', 'error'); });
        }

        root.addEventListener('click', function (event) {
            const targetElement = event.target instanceof Element ? event.target : null;
            const character = targetElement && targetElement.closest('[data-observatory-entity-type]');
            const target = character;
            if (target) openCharacterDetail(endpoint, target.getAttribute('data-observatory-entity-id'), target.getAttribute('data-observatory-entity-type') || 'user');
        });
        root.querySelector('[data-observatory-zoom-in]')?.addEventListener('click', function () { setZoom(state.zoom + .12); });
        root.querySelector('[data-observatory-zoom-out]')?.addEventListener('click', function () { setZoom(state.zoom - .12); });
        root.querySelector('[data-observatory-zoom-reset]')?.addEventListener('click', function () { state.x = 0; state.y = 0; setZoom(1); });
        root.querySelector('[data-observatory-pause]')?.addEventListener('click', function (event) { state.paused = !state.paused; event.currentTarget.textContent = state.paused ? 'Reanudar' : 'Pausar'; setConnection(state.paused ? 'Pausado por el usuario' : 'Reanudando lectura…', state.paused ? 'idle' : 'ok'); });
        viewport.addEventListener('pointerdown', function (event) { if (event.target instanceof Element && event.target.closest('[data-observatory-entity-type]')) return; state.dragging = true; state.startX = event.clientX - state.x; state.startY = event.clientY - state.y; viewport.setPointerCapture(event.pointerId); });
        viewport.addEventListener('pointermove', function (event) { if (!state.dragging) return; state.x = event.clientX - state.startX; state.y = event.clientY - state.startY; applyWorldTransform(); });
        viewport.addEventListener('pointerup', function () { state.dragging = false; });
        viewport.addEventListener('pointercancel', function () { state.dragging = false; });
        viewport.addEventListener('wheel', function (event) { event.preventDefault(); setZoom(state.zoom + (event.deltaY < 0 ? .08 : -.08)); }, { passive: false });

        loadSnapshot(true);
        state.interval = window.setInterval(function () { loadSnapshot(false); }, 10000);
        state.visibilityHandler = function () { if (!document.hidden) loadSnapshot(false); };
        document.addEventListener('visibilitychange', state.visibilityHandler);
        state.destroy = function () {
            if (state.interval) window.clearInterval(state.interval);
            document.removeEventListener('visibilitychange', state.visibilityHandler);
            mountedRoots.delete(root);
        };
        mountedRoots.set(root, state);
        applyWorldTransform();
    }

    function cleanupWithin(scope) {
        if (!(scope instanceof HTMLElement)) return;
        const roots = [];
        if (scope.matches('[data-activity-observatory="1"]')) roots.push(scope);
        scope.querySelectorAll('[data-activity-observatory="1"]').forEach(function (root) { roots.push(root); });
        roots.forEach(function (root) {
            const state = mountedRoots.get(root);
            if (state && typeof state.destroy === 'function') state.destroy();
        });
    }

    function mountAll(scope) {
        const root = scope instanceof HTMLElement && scope.matches('[data-activity-observatory="1"]') ? scope : document;
        root.querySelectorAll('[data-activity-observatory="1"]').forEach(mount);
    }

    window.CRMActivityObservatory = { mount: mountAll };
    document.addEventListener('DOMContentLoaded', function () { mountAll(document); });
    document.body.addEventListener('htmx:beforeSwap', function (event) { cleanupWithin(event.target); });
    document.body.addEventListener('htmx:afterSwap', function (event) { mountAll(event.target); });
})();
