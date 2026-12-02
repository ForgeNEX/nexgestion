const mountedRoots = new WeakMap();

const severityRank = { info: 1, low: 2, medium: 3, high: 4, critical: 5 };

const zoneLayout = {
    engine: { shape: 'rect', x: 230, y: 58, width: 140, height: 78, radius: 16 },
    transmission: { shape: 'rect', x: 260, y: 316, width: 80, height: 52, radius: 18 },
    front_left_wheel: { shape: 'wheel', x: 176, y: 164, radius: 35 },
    front_right_wheel: { shape: 'wheel', x: 424, y: 164, radius: 35 },
    rear_left_wheel: { shape: 'wheel', x: 176, y: 596, radius: 35 },
    rear_right_wheel: { shape: 'wheel', x: 424, y: 596, radius: 35 },
    front_brakes: { shape: 'circle', x: 300, y: 164, radius: 24 },
    rear_brakes: { shape: 'circle', x: 300, y: 596, radius: 21 },
    front_bumper: { shape: 'line', points: [[226, 32], [374, 32]] },
    rear_bumper: { shape: 'line', points: [[226, 728], [374, 728]] },
    hood: { shape: 'rect', x: 218, y: 136, width: 164, height: 86, radius: 18 },
    roof: { shape: 'rect', x: 204, y: 232, width: 192, height: 300, radius: 42 },
    left_front_door: { shape: 'rect', x: 206, y: 278, width: 90, height: 110, radius: 10 },
    right_front_door: { shape: 'rect', x: 304, y: 278, width: 90, height: 110, radius: 10 },
    left_rear_door: { shape: 'rect', x: 206, y: 396, width: 90, height: 112, radius: 10 },
    right_rear_door: { shape: 'rect', x: 304, y: 396, width: 90, height: 112, radius: 10 },
    windshield: { shape: 'rect', x: 224, y: 224, width: 152, height: 30, radius: 9 },
    front_lights: { shape: 'rect', x: 222, y: 42, width: 48, height: 22, radius: 8 },
    rear_lights: { shape: 'rect', x: 222, y: 696, width: 48, height: 22, radius: 8 },
    interior: { shape: 'rect', x: 238, y: 338, width: 124, height: 142, radius: 24 },
    underbody: { shape: 'rect', x: 252, y: 506, width: 96, height: 44, radius: 12 },
};

function normalizeBodyColor(value) {
    const candidate = String(value || '').trim().toLowerCase();
    return /^#[0-9a-f]{6}$/.test(candidate) ? candidate : '#587083';
}

function setFallbackVisibility(root, visible) {
    const fallback = root.querySelector('[data-vehicle-fallback]');
    if (!fallback) return;
    fallback.classList.toggle('hidden', !visible);
    fallback.classList.toggle('flex', visible);
    if (visible) fallback.removeAttribute('hidden');
    else fallback.setAttribute('hidden', 'hidden');
}

function parseFindings(root) {
    const payload = root.querySelector('[data-vehicle-findings]');
    if (!payload) return [];
    try {
        const parsed = JSON.parse(payload.textContent || '[]');
        return Array.isArray(parsed) ? parsed : [];
    } catch (_) {
        return [];
    }
}

function aggregateFindings(findings) {
    const grouped = new Map();
    findings.forEach((finding) => {
        const key = String(finding.component_key || '');
        if (!key) return;
        const status = String(finding.status || 'open');
        const severity = String(finding.severity || 'medium');
        const candidate = {
            status,
            severity,
            rank: severityRank[severity] || severityRank.medium,
            fault: !['resolved', 'not_reproducible'].includes(status),
        };
        const current = grouped.get(key);
        if (!current || candidate.fault > current.fault || candidate.rank > current.rank) {
            grouped.set(key, candidate);
        }
    });
    return grouped;
}

function roundRectPath(context, x, y, width, height, radius) {
    const r = Math.min(Math.max(0, radius), Math.min(width, height) / 2);
    context.beginPath();
    context.moveTo(x + r, y);
    context.arcTo(x + width, y, x + width, y + height, r);
    context.arcTo(x + width, y + height, x, y + height, r);
    context.arcTo(x, y + height, x, y, r);
    context.arcTo(x, y, x + width, y, r);
    context.closePath();
}

function hexToRgba(hex, alpha) {
    const value = normalizeBodyColor(hex).slice(1);
    const red = parseInt(value.slice(0, 2), 16);
    const green = parseInt(value.slice(2, 4), 16);
    const blue = parseInt(value.slice(4, 6), 16);
    return `rgba(${red}, ${green}, ${blue}, ${alpha})`;
}

function zoneState(states, componentKey, selectedComponent) {
    const state = states.get(componentKey);
    const fault = Boolean(state?.fault);
    return {
        fill: fault ? 'rgba(239, 68, 68, .22)' : 'rgba(34, 197, 94, .16)',
        stroke: selectedComponent === componentKey ? '#2563eb' : fault ? '#dc2626' : '#16a34a',
        lineWidth: selectedComponent === componentKey ? 4 : 2,
    };
}

function drawZone(context, layout, state) {
    context.save();
    context.fillStyle = state.fill;
    context.strokeStyle = state.stroke;
    context.lineWidth = state.lineWidth;
    context.setLineDash([]);

    if (layout.shape === 'circle' || layout.shape === 'wheel') {
        context.beginPath();
        context.arc(layout.x, layout.y, layout.radius, 0, Math.PI * 2);
        context.fill();
        context.stroke();
        if (layout.shape === 'wheel') {
            context.beginPath();
            context.arc(layout.x, layout.y, layout.radius - 8, 0, Math.PI * 2);
            context.strokeStyle = state.stroke;
            context.lineWidth = 1;
            context.stroke();
        }
    } else if (layout.shape === 'line') {
        context.beginPath();
        context.moveTo(layout.points[0][0], layout.points[0][1]);
        layout.points.slice(1).forEach(([x, y]) => context.lineTo(x, y));
        context.lineCap = 'round';
        context.lineWidth = state.lineWidth + 4;
        context.stroke();
    } else {
        roundRectPath(context, layout.x, layout.y, layout.width, layout.height, layout.radius || 0);
        context.fill();
        context.stroke();
    }

    if (layout === zoneLayout.front_brakes || layout === zoneLayout.rear_brakes) {
        context.beginPath();
        context.arc(layout.x, layout.y, layout.radius - 7, 0, Math.PI * 2);
        context.setLineDash([3, 3]);
        context.lineWidth = 1.5;
        context.stroke();
    }
    context.restore();
}

function drawBlueprint(context, width, height, bodyColor, states, selectedComponent) {
    const designWidth = 600;
    const designHeight = 760;
    const scale = Math.min(width / designWidth, height / designHeight);
    const offsetX = (width - designWidth * scale) / 2;
    const offsetY = (height - designHeight * scale) / 2;
    context.setTransform(scale, 0, 0, scale, offsetX, offsetY);
    context.clearRect(0, 0, designWidth, designHeight);

    context.fillStyle = '#f8fafc';
    context.fillRect(0, 0, designWidth, designHeight);
    context.strokeStyle = 'rgba(100, 116, 139, .12)';
    context.lineWidth = 1;
    for (let grid = 20; grid < designWidth; grid += 20) {
        context.beginPath();
        context.moveTo(grid, 0);
        context.lineTo(grid, designHeight);
        context.stroke();
    }
    for (let grid = 20; grid < designHeight; grid += 20) {
        context.beginPath();
        context.moveTo(0, grid);
        context.lineTo(designWidth, grid);
        context.stroke();
    }

    context.fillStyle = hexToRgba(bodyColor, .12);
    context.strokeStyle = bodyColor;
    context.lineWidth = 3;
    roundRectPath(context, 190, 25, 220, 710, 76);
    context.fill();
    context.stroke();

    context.strokeStyle = 'rgba(71, 85, 105, .45)';
    context.lineWidth = 1.5;
    context.setLineDash([5, 5]);
    context.beginPath();
    context.moveTo(300, 44);
    context.lineTo(300, 716);
    context.stroke();
    context.setLineDash([]);

    Object.entries(zoneLayout).forEach(([componentKey, layout]) => {
        drawZone(context, layout, zoneState(states, componentKey, selectedComponent));
    });

    context.fillStyle = 'rgba(51, 65, 85, .7)';
    context.font = '500 11px Assistant, sans-serif';
    context.textAlign = 'center';
    context.fillText('TURISMO · BLUEPRINT 2D', 300, 388);
    context.fillStyle = '#475569';
    context.font = '600 12px Assistant, sans-serif';
    context.textAlign = 'center';
    context.fillText('FRENTE', 300, 18);
    context.fillText('TRASERA', 300, 753);
    context.setTransform(1, 0, 0, 1, 0, 0);
}

function mount(root) {
    if (!root || mountedRoots.has(root)) return mountedRoots.get(root) || null;
    const canvas = root.querySelector('[data-vehicle-canvas]');
    if (!canvas || typeof canvas.getContext !== 'function') {
        const fallbackInstance = { destroy() {} };
        setFallbackVisibility(root, true);
        mountedRoots.set(root, fallbackInstance);
        return fallbackInstance;
    }
    const context = canvas.getContext('2d');
    if (!context) {
        setFallbackVisibility(root, true);
        const fallbackInstance = { destroy() {} };
        mountedRoots.set(root, fallbackInstance);
        return fallbackInstance;
    }
    setFallbackVisibility(root, false);

    const states = aggregateFindings(parseFindings(root));
    const bodyColor = normalizeBodyColor(root.dataset.vehicleBodyColor);
    let selectedComponent = String(root.dataset.vehicleActiveComponent || '');
    let destroyed = false;
    let resizeObserver = null;

    function resize() {
        if (destroyed) return;
        const bounds = canvas.getBoundingClientRect();
        const width = Math.max(320, Math.round(bounds.width || 600));
        const height = Math.max(320, Math.round(bounds.height || 600));
        const pixelRatio = Math.min(window.devicePixelRatio || 1, 2);
        canvas.width = Math.round(width * pixelRatio);
        canvas.height = Math.round(height * pixelRatio);
        canvas.style.aspectRatio = `${width} / ${height}`;
        context.setTransform(pixelRatio, 0, 0, pixelRatio, 0, 0);
        drawBlueprint(context, width, height, bodyColor, states, selectedComponent);
    }

    function selectComponent(componentKey) {
        selectedComponent = String(componentKey || '');
        root.dataset.vehicleActiveComponent = selectedComponent;
        resize();
        root.dispatchEvent(new CustomEvent('tr:vehicle-component-selected', {
            bubbles: true,
            detail: { componentKey: selectedComponent },
        }));
    }

    function resetView() {
        selectComponent('');
        root.dataset.vehiclePendingComponent = '';
    }

    const resetButton = root.querySelector('[data-vehicle-reset]');
    const parentObserver = root.parentElement ? new MutationObserver(() => {
        if (!root.isConnected) destroy();
    }) : null;

    function destroy() {
        if (destroyed) return;
        destroyed = true;
        resizeObserver?.disconnect();
        parentObserver?.disconnect();
        resetButton?.removeEventListener('click', resetView);
        mountedRoots.delete(root);
    }

    resetButton?.addEventListener('click', resetView);
    if (parentObserver && root.parentElement) parentObserver.observe(root.parentElement, { childList: true });
    if (typeof ResizeObserver === 'function') {
        resizeObserver = new ResizeObserver(resize);
        resizeObserver.observe(canvas);
    }
    resize();

    const instance = { destroy, selectComponent, resetView };
    mountedRoots.set(root, instance);
    return instance;
}

function mountAll(scope = document) {
    const roots = [];
    if (scope?.matches?.('[data-tr-vehicle-map]')) roots.push(scope);
    scope?.querySelectorAll?.('[data-tr-vehicle-map]').forEach((root) => roots.push(root));
    return roots.map(mount).filter(Boolean);
}

window.TallerVehiculo3D = { mount, mountAll };
