(() => {
  // modules/gestion_taller/assets/js/vehicle_3d.js (generado: envoltura IIFE del fuente)
const mountedRoots = new WeakMap();

const severityRank = { info: 1, low: 2, medium: 3, high: 4, critical: 5 };

// Zonas por familia de vehículo (claves = catálogo de lib/vehicle_components.php).
// Cada familia tiene su lienzo de diseño (w × h) y su silueta.
const familyLayouts = {
    coche: {
        w: 600, h: 760, title: 'VISTA EN PLANTA', front: 'FRENTE', back: 'TRASERA', orientation: 'vertical',
        zones: {
            engine: { shape: 'rect', x: 230, y: 58, width: 140, height: 78, radius: 16 },
            transmission: { shape: 'rect', x: 260, y: 316, width: 80, height: 52, radius: 18 },
            front_left_wheel: { shape: 'wheel', x: 176, y: 164, radius: 35 },
            front_right_wheel: { shape: 'wheel', x: 424, y: 164, radius: 35 },
            rear_left_wheel: { shape: 'wheel', x: 176, y: 596, radius: 35 },
            rear_right_wheel: { shape: 'wheel', x: 424, y: 596, radius: 35 },
            front_brakes: { shape: 'circle', x: 300, y: 164, radius: 24, brake: true },
            rear_brakes: { shape: 'circle', x: 300, y: 596, radius: 21, brake: true },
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
        },
    },
    moto: {
        w: 760, h: 480, title: 'MOTO \u00B7 PERFIL', front: 'FRENTE \u2192', back: '', orientation: 'horizontal',
        zones: {
            rear_wheel: { shape: 'wheel', x: 170, y: 340, radius: 82 },
            front_wheel: { shape: 'wheel', x: 590, y: 340, radius: 82 },
            rear_brakes: { shape: 'circle', x: 170, y: 340, radius: 28, brake: true },
            front_brakes: { shape: 'circle', x: 590, y: 340, radius: 30, brake: true },
            engine: { shape: 'rect', x: 300, y: 262, width: 140, height: 88, radius: 14 },
            transmission: { shape: 'line', points: [[182, 350], [330, 336]] },
            fork: { shape: 'line', points: [[586, 332], [540, 150]] },
            handlebar: { shape: 'line', points: [[505, 118], [540, 138], [585, 122]] },
            fairing: { shape: 'rect', x: 470, y: 150, width: 90, height: 108, radius: 26 },
            fuel_tank: { shape: 'rect', x: 330, y: 176, width: 130, height: 58, radius: 22 },
            exhaust: { shape: 'rect', x: 150, y: 382, width: 180, height: 20, radius: 10 },
            front_lights: { shape: 'rect', x: 566, y: 164, width: 32, height: 26, radius: 8 },
            rear_lights: { shape: 'rect', x: 60, y: 214, width: 34, height: 22, radius: 7 },
            electronics: { shape: 'rect', x: 232, y: 196, width: 82, height: 46, radius: 10 },
        },
        silhouette(ctx) {
            ctx.beginPath();
            ctx.moveTo(80, 230); ctx.lineTo(230, 180); ctx.lineTo(330, 170); ctx.lineTo(470, 170);
            ctx.lineTo(540, 150); ctx.lineTo(560, 230); ctx.lineTo(450, 350); ctx.lineTo(300, 356);
            ctx.lineTo(190, 300); ctx.closePath();
        },
    },
    bici: {
        w: 760, h: 480, title: 'BICICLETA \u00B7 PERFIL', front: 'FRENTE \u2192', back: '', orientation: 'horizontal',
        zones: {
            rear_wheel: { shape: 'wheel', x: 170, y: 330, radius: 108 },
            front_wheel: { shape: 'wheel', x: 590, y: 330, radius: 108 },
            rear_brakes: { shape: 'circle', x: 170, y: 330, radius: 24, brake: true },
            front_brakes: { shape: 'circle', x: 590, y: 330, radius: 24, brake: true },
            frame: { shape: 'line', points: [[170, 330], [300, 170], [520, 170], [350, 330], [170, 330]] },
            fork: { shape: 'line', points: [[590, 330], [525, 170]] },
            headset: { shape: 'circle', x: 520, y: 158, radius: 14 },
            handlebar: { shape: 'line', points: [[520, 144], [540, 110], [580, 104]] },
            saddle: { shape: 'rect', x: 250, y: 96, width: 90, height: 20, radius: 9 },
            transmission: { shape: 'line', points: [[350, 348], [170, 352]] },
            front_derailleur: { shape: 'rect', x: 318, y: 290, width: 26, height: 24, radius: 5 },
            rear_derailleur: { shape: 'rect', x: 152, y: 362, width: 28, height: 32, radius: 6 },
            engine: { shape: 'circle', x: 350, y: 330, radius: 30 },
            battery: { shape: 'rect', x: 385, y: 228, width: 100, height: 30, radius: 12 },
            display: { shape: 'rect', x: 548, y: 78, width: 36, height: 22, radius: 5 },
            sensor: { shape: 'circle', x: 212, y: 300, radius: 11 },
        },
    },
    patinete: {
        w: 760, h: 480, title: 'PATINETE \u00B7 PERFIL', front: 'FRENTE \u2192', back: '', orientation: 'horizontal',
        zones: {
            rear_wheel: { shape: 'wheel', x: 170, y: 380, radius: 56 },
            front_wheel: { shape: 'wheel', x: 600, y: 380, radius: 56 },
            engine: { shape: 'circle', x: 600, y: 380, radius: 22 },
            brakes: { shape: 'circle', x: 170, y: 380, radius: 22, brake: true },
            deck: { shape: 'rect', x: 220, y: 322, width: 330, height: 30, radius: 10 },
            battery: { shape: 'rect', x: 260, y: 356, width: 200, height: 22, radius: 8 },
            controller: { shape: 'rect', x: 474, y: 356, width: 62, height: 22, radius: 6 },
            handlebar: { shape: 'line', points: [[586, 330], [562, 96], [515, 90], [612, 90]] },
            display: { shape: 'rect', x: 544, y: 60, width: 40, height: 20, radius: 5 },
            front_lights: { shape: 'rect', x: 572, y: 150, width: 26, height: 20, radius: 6 },
            rear_lights: { shape: 'rect', x: 150, y: 318, width: 30, height: 16, radius: 5 },
        },
    },
    agricola: {
        w: 760, h: 480, title: 'TRACTOR \u00B7 PERFIL', front: 'FRENTE \u2192', back: '', orientation: 'horizontal',
        zones: {
            rear_wheel: { shape: 'wheel', x: 230, y: 330, radius: 110 },
            front_wheel: { shape: 'wheel', x: 600, y: 368, radius: 72 },
            brakes: { shape: 'circle', x: 230, y: 330, radius: 30, brake: true },
            engine: { shape: 'rect', x: 430, y: 196, width: 240, height: 104, radius: 16 },
            cabin: { shape: 'rect', x: 210, y: 70, width: 180, height: 150, radius: 14 },
            steering: { shape: 'circle', x: 370, y: 150, radius: 18 },
            transmission: { shape: 'rect', x: 340, y: 282, width: 120, height: 48, radius: 10 },
            hydraulics: { shape: 'rect', x: 108, y: 206, width: 62, height: 58, radius: 8 },
            pto: { shape: 'circle', x: 88, y: 318, radius: 16 },
            three_point_hitch: { shape: 'line', points: [[120, 270], [60, 300], [120, 356]] },
            implements: { shape: 'rect', x: 14, y: 376, width: 70, height: 44, radius: 8 },
            electrical: { shape: 'rect', x: 610, y: 150, width: 52, height: 32, radius: 6 },
        },
        silhouette(ctx) {
            ctx.beginPath();
            ctx.moveTo(120, 230); ctx.lineTo(200, 230); ctx.lineTo(200, 60); ctx.lineTo(400, 60);
            ctx.lineTo(400, 190); ctx.lineTo(680, 190); ctx.lineTo(690, 310); ctx.lineTo(120, 310); ctx.closePath();
        },
    },
    remolque: {
        w: 600, h: 760, title: 'REMOLQUE \u00B7 PLANTA', front: 'ENGANCHE', back: 'TRASERA', orientation: 'vertical',
        zones: {
            hitch: { shape: 'line', points: [[300, 40], [300, 130]] },
            chassis: { shape: 'rect', x: 190, y: 130, width: 220, height: 560, radius: 14 },
            cargo: { shape: 'rect', x: 215, y: 160, width: 170, height: 250, radius: 10 },
            axles: { shape: 'line', points: [[140, 470], [460, 470]] },
            brakes: { shape: 'circle', x: 300, y: 470, radius: 22, brake: true },
            rear_lights: { shape: 'rect', x: 210, y: 690, width: 180, height: 24, radius: 8 },
        },
    },
    otro: {
        w: 600, h: 760, title: 'VISTA GEN\u00C9RICA', front: 'FRENTE', back: 'TRASERA', orientation: 'vertical',
        zones: {
            chassis: { shape: 'rect', x: 200, y: 90, width: 200, height: 580, radius: 30 },
            engine: { shape: 'rect', x: 240, y: 130, width: 120, height: 90, radius: 14 },
            wheels: { shape: 'wheels', circles: [[170, 200, 32], [430, 200, 32], [170, 560, 32], [430, 560, 32]] },
            brakes: { shape: 'circle', x: 300, y: 560, radius: 22, brake: true },
            electrical: { shape: 'rect', x: 250, y: 300, width: 100, height: 60, radius: 10 },
            other: { shape: 'rect', x: 240, y: 420, width: 120, height: 90, radius: 14 },
        },
    },
};
familyLayouts.bici_electrica = familyLayouts.bici;

function familyLayout(family) {
    return familyLayouts[String(family || '')] || familyLayouts.coche;
}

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

    if (layout.shape === 'wheels') {
        layout.circles.forEach(([x, y, r]) => {
            context.beginPath();
            context.arc(x, y, r, 0, Math.PI * 2);
            context.fill();
            context.stroke();
        });
    } else if (layout.shape === 'circle' || layout.shape === 'wheel') {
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

    if (layout.brake) {
        context.beginPath();
        context.arc(layout.x, layout.y, layout.radius - 7, 0, Math.PI * 2);
        context.setLineDash([3, 3]);
        context.lineWidth = 1.5;
        context.stroke();
    }
    context.restore();
}

function drawBlueprint(context, width, height, bodyColor, states, selectedComponent, family) {
    const plan = familyLayout(family);
    const designWidth = plan.w;
    const designHeight = plan.h;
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
    if (typeof plan.silhouette === 'function') {
        plan.silhouette(context);
        context.fill();
        context.stroke();
    } else if (plan === familyLayouts.coche) {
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
    }

    Object.entries(plan.zones).forEach(([componentKey, layout]) => {
        drawZone(context, layout, zoneState(states, componentKey, selectedComponent));
    });

    context.fillStyle = 'rgba(51, 65, 85, .7)';
    context.font = '500 11px Assistant, sans-serif';
    context.textAlign = 'center';
    context.fillStyle = '#475569';
    context.font = '600 12px Assistant, sans-serif';
    if (plan.orientation === 'vertical') {
        context.fillText(plan.title + ' \u00B7 BLUEPRINT 2D', designWidth / 2, designHeight / 2 + 8);
        context.fillText(plan.front, designWidth / 2, 18);
        context.fillText(plan.back, designWidth / 2, designHeight - 7);
    } else {
        context.fillText(plan.title + ' \u00B7 BLUEPRINT 2D', designWidth / 2, 28);
        context.textAlign = 'right';
        context.fillText(plan.front, designWidth - 12, designHeight - 14);
    }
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
    const family = String(root.dataset.vehicleFamily || 'coche');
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
        drawBlueprint(context, width, height, bodyColor, states, selectedComponent, family);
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
    if (scope?.matches?.('[data-gt-vehicle-map]')) roots.push(scope);
    scope?.querySelectorAll?.('[data-gt-vehicle-map]').forEach((root) => roots.push(root));
    return roots.map(mount).filter(Boolean);
}

window.GestionTallerVehiculo3D = { mount, mountAll };

})();
