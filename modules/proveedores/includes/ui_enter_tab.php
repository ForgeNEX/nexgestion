<?php
/**
 * NEXGESTION · Proveedores — Enter = tabulador en formularios del módulo
 *
 * Al pulsar Enter en un input/select dentro de cualquier vista del módulo,
 * el foco salta al siguiente campo visible del formulario en vez de enviarlo.
 * En el último campo, Enter envía el formulario (comportamiento natural).
 * Excepciones: textarea (salto de línea) y botones (acción propia).
 *
 * Uso: require_once + prov_enter_tab_js() al final de cada vista.
 */

// ── Primitivas de piel del core (helpers.php del core, cargado por router.php) ──
// Fuera del core (harness de preview) no existen: estos shims reproducen la piel
// legacy de la suite para que las vistas rendericen igual. En producción NO se
// ejecutan: gana la primitiva real (modules/STACK_CORE_UI.md, «Primitivas de piel»).
if (!function_exists('ui_button_classes')) {
    function ui_button_classes(string $variant = 'secondary', string $size = 'md', bool $iconOnly = false): string {
        $base = 'inline-flex items-center gap-1.5 rounded-lg border font-semibold transition-colors';
        $sz = $iconOnly ? ($size === 'sm' ? 'p-1.5' : 'p-2') : ($size === 'sm' ? 'px-3 py-1.5 text-[12.5px]' : 'px-3.5 py-2 text-[13px]');
        $v = match ($variant) {
            'primary' => 'bg-slate-900 text-white hover:bg-slate-700 border-slate-900',
            'danger'  => 'bg-red-600 text-white hover:bg-red-500 border-red-600',
            'ghost'   => 'border-transparent text-secondary hover:bg-slate-100 hover:text-primary',
            default   => 'bg-surface text-primary hover:bg-slate-50 border-slate-300',
        };
        return "$base $sz $v";
    }
}
if (!function_exists('ui_field_classes')) {
    function ui_field_classes(string $variant = 'text', string $size = 'md', string $width = 'block', string $family = 'body'): string {
        if ($variant === 'choice') return 'w-4 h-4 rounded border-slate-300 text-indigo-600 focus:ring-indigo-200';
        $base = 'rounded-lg border border-slate-300 bg-white focus:outline-hidden focus:ring-2 focus:ring-indigo-100 focus:border-indigo-400 transition-shadow disabled:bg-slate-50 disabled:text-slate-400';
        $sz = $size === 'sm' ? 'px-2.5 py-1.5 text-[13px]' : 'px-3 py-2 text-[13px]';
        return $base . ' ' . $sz . ($width === 'auto' ? '' : ' w-full') . ($family === 'mono' ? ' font-mono' : ' font-sans');
    }
}
if (!function_exists('ui_field_label_classes')) {
    function ui_field_label_classes(string $size = 'md'): string {
        return 'block text-[11.5px] font-semibold text-slate-600 normal-case tracking-normal ' . ($size === 'sm' ? 'mb-0.5' : 'mb-1');
    }
}
if (!function_exists('ui_field_help_classes')) {
    function ui_field_help_classes(string $size = 'md'): string {
        return 'text-[11px] text-slate-400 ' . ($size === 'sm' ? 'mt-0.5' : 'mt-1');
    }
}
if (!function_exists('ui_badge_classes')) {
    function ui_badge_classes(string $tone = 'neutral', string $variant = 'soft', string $size = 'sm'): string {
        $t = match ($tone) {
            'success' => 'bg-emerald-50 text-emerald-700 border-emerald-200',
            'info'    => 'bg-blue-50 text-blue-700 border-blue-200',
            'warning' => 'bg-amber-50 text-amber-700 border-amber-300',
            'danger'  => 'bg-red-50 text-red-700 border-red-200',
            'special' => 'bg-indigo-50 text-indigo-700 border-indigo-200',
            default   => 'bg-slate-100 text-slate-600 border-slate-200',
        };
        $sz = $size === 'xs' ? 'px-1.5 py-0.5 text-[10px]' : 'px-2 py-0.5 text-[11px]';
        return "inline-flex items-center gap-1 rounded-full border font-semibold whitespace-nowrap $sz $t";
    }
}
if (!function_exists('ui_render_badge')) {
    function ui_render_badge(string $label, string $tone = 'neutral', string $variant = 'soft', string $size = 'sm'): string {
        return '<span class="' . s(ui_badge_classes($tone, $variant, $size)) . '">' . s($label) . '</span>';
    }
}
if (!function_exists('ui_selectable_classes')) {
    function ui_selectable_classes(string $shape = 'chip'): string { return 'ui-selectable ui-selectable--' . preg_replace('/[^a-z]/', '', $shape); }
}
if (!function_exists('ui_selected_attribute')) {
    function ui_selected_attribute(bool $activo, string $modo = 'selected'): string {
        return match ($modo) {
            'pressed' => 'aria-pressed="' . ($activo ? 'true' : 'false') . '"',
            'current' => $activo ? 'aria-current="page"' : '',
            'data'    => $activo ? 'data-selected="1"' : '',
            default   => 'aria-selected="' . ($activo ? 'true' : 'false') . '"',
        };
    }
}

if (!function_exists('prov_enter_tab_js')) {
    function prov_enter_tab_js(): void {
        if (!empty($GLOBALS['__prov_enter_tab_js'])) return;
        $GLOBALS['__prov_enter_tab_js'] = true;
        ?>
<script data-fragment-script="prov-enter-tab">
(function () {
    if (window.__provEnterTab) return;
    window.__provEnterTab = true;

    document.addEventListener('keydown', function (e) {
        if (e.key !== 'Enter' || e.shiftKey || e.ctrlKey || e.metaKey || e.altKey) return;

        var el = e.target;
        // Solo dentro de las vistas del módulo proveedores
        if (!el.closest || !el.closest('[data-module-root="proveedores"], [data-module-root="prov_section_settings"], [data-module-root="proveedores_historial"]')) return;

        var tag = el.tagName;
        if (tag === 'TEXTAREA' || tag === 'BUTTON') return;
        if (tag === 'INPUT' && (el.type === 'submit' || el.type === 'button' || el.type === 'reset' || el.type === 'file')) return;
        if (tag !== 'INPUT' && tag !== 'SELECT') return;

        var form  = el.closest('form');
        var scope = form || el.closest('[data-module-root]');
        if (!scope) return;

        // Campos enfocables visibles, en orden de documento
        var fields = Array.prototype.filter.call(
            scope.querySelectorAll('input, select, textarea'),
            function (f) {
                return !f.disabled && !f.readOnly && f.type !== 'hidden'
                    && f.type !== 'submit' && f.type !== 'button' && f.type !== 'reset'
                    && f.offsetParent !== null;
            }
        );
        var idx = fields.indexOf(el);
        if (idx === -1) return;

        e.preventDefault();

        var next = fields[idx + 1];
        if (next) {
            next.focus();
            if (next.tagName === 'INPUT' && typeof next.select === 'function') {
                try { next.select(); } catch (err) {}
            }
        } else if (form) {
            // Último campo: Enter envía el formulario
            if (typeof form.requestSubmit === 'function') form.requestSubmit();
            else form.submit();
        }
    });
})();
</script>
        <?php
    }
}
