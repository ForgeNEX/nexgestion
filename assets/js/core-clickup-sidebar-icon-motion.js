(function () {
    var SHELL_SELECTOR = '#sidebar-clickup-shell';
    var ICON_PARTS_SELECTOR = 'svg:not(.clickup-line-md-icon) path, svg:not(.clickup-line-md-icon) circle, svg:not(.clickup-line-md-icon) ellipse, svg:not(.clickup-line-md-icon) line, svg:not(.clickup-line-md-icon) polyline, svg:not(.clickup-line-md-icon) polygon, svg:not(.clickup-line-md-icon) rect';
    var activeAnimations = new WeakMap();

    function motionAllowed() {
        return !window.matchMedia || !window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    }

    function interactiveTarget(source) {
        if (!(source instanceof Element)) {
            return null;
        }
        var target = source.closest('a, button');
        return target && target.closest(SHELL_SELECTOR) ? target : null;
    }

    function animatePart(part) {
        if (typeof part.getTotalLength !== 'function' || typeof part.animate !== 'function') {
            return;
        }
        var length;
        try {
            length = Math.ceil(part.getTotalLength());
        } catch (_) {
            return;
        }
        if (!Number.isFinite(length) || length <= 0) {
            return;
        }
        var previous = activeAnimations.get(part);
        if (previous) {
            previous.cancel();
        }
        var animation = part.animate([
            { strokeDasharray: String(length), strokeDashoffset: String(length), opacity: 0.45 },
            { strokeDasharray: String(length), strokeDashoffset: '0', opacity: 1 }
        ], {
            duration: 420,
            easing: 'ease-out',
            fill: 'none'
        });
        activeAnimations.set(part, animation);
        animation.onfinish = animation.oncancel = function () {
            if (activeAnimations.get(part) === animation) {
                activeAnimations.delete(part);
            }
        };
    }

    function animateTrigger(target) {
        if (!motionAllowed() || !target) {
            return;
        }
        target.querySelectorAll(ICON_PARTS_SELECTOR).forEach(animatePart);
    }

    function onPointerOver(event) {
        var target = interactiveTarget(event.target);
        if (!target || (event.relatedTarget instanceof Node && target.contains(event.relatedTarget))) {
            return;
        }
        animateTrigger(target);
    }

    function onFocusIn(event) {
        animateTrigger(interactiveTarget(event.target));
    }

    function bind() {
        if (!document.documentElement || document.documentElement.dataset.clickupIconMotionBound === '1') {
            return;
        }
        document.documentElement.dataset.clickupIconMotionBound = '1';
        document.addEventListener('pointerover', onPointerOver);
        document.addEventListener('focusin', onFocusIn);
    }

    window.CoreClickupSidebarIconMotion = { animate: animateTrigger };
    bind();
})();
