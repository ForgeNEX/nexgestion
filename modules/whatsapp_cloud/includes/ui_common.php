<?php
/**
 * whatsapp · Shell visual compartido de las vistas "de gestión" del módulo
 * (Contactos, Etiquetas, Dashboard, Configuración). La bandeja (inbox.php) es
 * una superficie de pantalla completa y mantiene su propia cabecera.
 *
 *  wa_shell_open($pdo, ['active' => 'wa_contactos', 'title' => '…', 'description' => '…', 'actions_html' => '…'])
 *  wa_shell_close()   → cierra el root y emite el JS compartido (una vez por documento)
 *
 * JS compartido (prefijo wa): waPost(url, data) → Promise<json> (añade ajax=1),
 * waToast(msg, ok), waConfirm(msg, opts) → Promise<bool> (modal accesible, nunca
 * window.confirm), waGo(url) (navegación dentro del shell del CRM), waReload(),
 * waIcons(). Delegaciones: <form class="wa-ajax-form" hx-boost="false" action="…">
 * y <button data-wa-action="url" data-wa-params='{}' data-wa-confirm="¿…?">.
 */

require_once __DIR__ . '/helpers.php';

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

if (!function_exists('wa_nav_tabs')) {
    /** vista => [icono lucide, etiqueta, solo_admin] */
    function wa_nav_tabs(): array {
        return [
            'wa_inbox'         => ['message-circle', 'Bandeja',       false],
            'wa_contactos'     => ['users',          'Contactos',     false],
            'wa_etiquetas'     => ['tag',            'Etiquetas',     false],
            'wa_dashboard'     => ['bar-chart-3',    'Dashboard',     false],
            'wa_configuracion' => ['settings-2',     'Configuración', true],
        ];
    }
}

if (!function_exists('wa_nav_attrs')) {
    /** Atributos de navegación interna (href + htmx hacia #main-content). */
    function wa_nav_attrs(string $url): string {
        $u = htmlspecialchars($url, ENT_QUOTES, 'UTF-8');
        return 'href="' . $u . '" hx-get="' . $u . '" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"';
    }
}

if (!function_exists('wa_avatar_html')) {
    function wa_avatar_html(string $nombre, int $px = 32, string $bg = '#128C7E'): string {
        return '<span style="width:' . $px . 'px;height:' . $px . 'px;border-radius:9999px;background:' . htmlspecialchars($bg, ENT_QUOTES)
            . ';color:#fff;display:inline-flex;align-items:center;justify-content:center;font-weight:600;font-size:' . (int) ($px * 0.4) . 'px;flex:none">'
            . htmlspecialchars(wa_iniciales($nombre), ENT_QUOTES) . '</span>';
    }
}

if (!function_exists('wa_tag_chip')) {
    function wa_tag_chip(string $nombre, string $color): string {
        $c = preg_match('/^#[0-9a-fA-F]{6}$/', $color) ? $color : '#25D366';
        return '<span class="inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-xs font-medium" style="background:' . $c . '1f;color:' . $c . ';border:1px solid ' . $c . '55">'
            . '<span style="width:7px;height:7px;border-radius:9999px;background:' . $c . ';display:inline-block"></span>'
            . htmlspecialchars($nombre, ENT_QUOTES) . '</span>';
    }
}

if (!function_exists('wa_shell_open')) {
    function wa_shell_open(PDO $pdo, array $ctx = []): void {
        $active = (string) ($ctx['active'] ?? 'wa_inbox');
        $agent = wa_current_agent($pdo, wa_current_user_id());
        $flash = $GLOBALS['module_action_result'] ?? null;

        $qs = $_GET;
        unset($qs['action'], $qs['ajax'], $qs['partial'], $qs['_wa']);
        $qs['view'] = $qs['view'] ?? $active;
        $selfUrl = 'router.php?' . http_build_query($qs);

        echo '<div data-module-root="whatsapp" data-wa-url="' . htmlspecialchars($selfUrl, ENT_QUOTES) . '" class="p-4" style="max-width:1400px;margin:0 auto;--wa-green:#25D366;--wa-dark:#128C7E;--wa-teal:#075E54">';

        // Cabecera de superficie: parcial común del core si existe, si no cabecera local equivalente.
        $moduleHeroKey = 'default';
        $moduleHeroTitle = (string) ($ctx['title'] ?? 'WhatsApp');
        $moduleHeroDescription = (string) ($ctx['description'] ?? '');
        $moduleHeroActionsHtml = (string) ($ctx['actions_html'] ?? '');
        $heroPartial = __DIR__ . '/../../../views/partials/module_hero.php';
        if (is_file($heroPartial)) {
            include $heroPartial;
        } else {
            echo '<div class="flex flex-wrap items-center gap-3 mb-3">'
               . '<span style="width:42px;height:42px;border-radius:12px;background:var(--wa-dark);display:inline-flex;align-items:center;justify-content:center;color:#fff"><i data-lucide="message-circle" style="width:22px;height:22px"></i></span>'
               . '<div><h1 class="text-lg font-semibold" style="color:#0f172a;margin:0">' . htmlspecialchars($moduleHeroTitle, ENT_QUOTES) . '</h1>'
               . ($moduleHeroDescription !== '' ? '<p class="text-sm" style="color:#64748b;margin:0">' . htmlspecialchars($moduleHeroDescription, ENT_QUOTES) . '</p>' : '')
               . '</div><div class="ml-auto flex items-center gap-2">' . $moduleHeroActionsHtml . '</div></div>';
        }

        // Pestañas del módulo
        // Primer arranque (sin agentes): configuracion.php deja entrar para darse de alta como
        // administrador, así que la pestaña también debe verse o no hay forma de llegar.
        $primerArranque = false;
        if ($agent['rol'] !== 'admin') {
            try { $primerArranque = (int) $pdo->query('SELECT COUNT(*) FROM wa_agentes')->fetchColumn() === 0; } catch (Throwable $e) {}
        }
        echo '<div class="flex flex-wrap gap-1 mb-4" style="overflow-x:auto">';
        foreach (wa_nav_tabs() as $view => [$icon, $label, $soloAdmin]) {
            if ($soloAdmin && $agent['rol'] !== 'admin' && !$primerArranque) { continue; }
            $is = $view === $active;
            $style = $is
                ? 'background:var(--wa-dark);color:#fff;font-weight:600'
                : 'background:#fff;color:#334155;border:1px solid #e2e8f0';
            echo '<a ' . wa_nav_attrs('router.php?view=' . $view) . ' class="inline-flex items-center gap-1.5 rounded-lg px-3 py-1.5 text-sm" style="' . $style . '">'
               . '<i data-lucide="' . $icon . '" style="width:15px;height:15px"></i>' . htmlspecialchars($label, ENT_QUOTES) . '</a>';
        }
        echo '</div>';

        // Flash de acción (respuesta no-ajax)
        if (is_array($flash) && array_key_exists('ok', $flash)) {
            if (!empty($flash['ok'])) {
                $msg = (string) ($flash['mensaje'] ?? $flash['message'] ?? 'Operación realizada correctamente.');
                echo '<div class="rounded-xl px-4 py-3 mb-4 text-sm flex items-center gap-2" style="background:#dcfce7;color:#166534" role="status">'
                   . '<i data-lucide="check-circle-2" style="width:16px;height:16px"></i>' . htmlspecialchars($msg, ENT_QUOTES) . '</div>';
            } else {
                echo '<div class="rounded-xl px-4 py-3 mb-4 text-sm flex items-center gap-2" style="background:#fee2e2;color:#b91c1c" role="alert">'
                   . '<i data-lucide="alert-circle" style="width:16px;height:16px"></i>' . htmlspecialchars((string) ($flash['error'] ?? 'Error desconocido.'), ENT_QUOTES) . '</div>';
            }
        }
    }
}

if (!function_exists('wa_shell_close')) {
    function wa_shell_close(): void {
        echo '</div>';
        wa_shared_js();
    }
}

if (!function_exists('wa_shared_js')) {
    function wa_shared_js(): void {
        static $done = false;
        if ($done) { return; }
        $done = true;
        ?>
<script data-fragment-script="wa-shared">
(function () {
    // Guard VERSIONADO: el shell del CRM no recarga entre vistas; si cambia la
    // versión se desmontan los manejadores anteriores antes de registrar los nuevos.
    var WA_JS = '1.0.0';
    if (window.__waSharedVersion === WA_JS) { if (window.waIcons) window.waIcons(); return; }
    if (window.__waTeardown) { window.__waTeardown.forEach(function (off) { try { off(); } catch (e) {} }); }
    window.__waTeardown = [];
    window.__waSharedVersion = WA_JS;

    function on(target, tipo, fn, captura) {
        target.addEventListener(tipo, fn, captura);
        window.__waTeardown.push(function () { target.removeEventListener(tipo, fn, captura); });
    }

    window.waIcons = function () {
        try { if (window.lucide && lucide.createIcons) lucide.createIcons(); } catch (e) {}
        try { if (window.CoreIcons && CoreIcons.mount) CoreIcons.mount(); } catch (e) {}
    };
    waIcons();
    on(document, 'htmx:afterSwap', waIcons);
    on(document, 'htmx:afterSettle', waIcons);

    window.waToast = function (msg, ok) {
        if (window.CorePines && CorePines.toast) {
            try { CorePines.toast({ type: ok === false ? 'error' : 'success', message: msg }); return; } catch (e) {}
        }
        var t = document.createElement('div');
        t.setAttribute('role', 'status');
        t.textContent = msg;
        t.style.cssText = 'position:fixed;bottom:20px;right:20px;z-index:9999;padding:10px 16px;border-radius:10px;font-size:14px;color:#fff;box-shadow:0 8px 24px rgba(0,0,0,.18);transition:opacity .3s;background:' + (ok === false ? '#dc2626' : '#128C7E');
        document.body.appendChild(t);
        setTimeout(function () { t.style.opacity = '0'; }, 2600);
        setTimeout(function () { t.remove(); }, 3000);
    };

    // Modal de confirmación propio (accesible). Devuelve una PROMESA.
    window.waConfirm = function (msg, opts) {
        opts = opts || {};
        var texto = msg || '¿Seguro? Esta acción no se puede deshacer.';
        var peligro = opts.tone === 'danger' || (opts.tone !== 'safe' && /elimin|borra|desconect|revoc|retir|cancel|descart|archiv/i.test(texto));
        return new Promise(function (resolve) {
            var previo = document.activeElement;
            var overlay = document.createElement('div');
            overlay.setAttribute('data-wa-modal', 'confirm');
            overlay.style.cssText = 'position:fixed;inset:0;z-index:10000;display:flex;align-items:center;justify-content:center;padding:20px;background:rgba(15,23,42,.55);backdrop-filter:blur(2px)';
            var card = document.createElement('div');
            card.setAttribute('role', 'alertdialog'); card.setAttribute('aria-modal', 'true');
            card.setAttribute('aria-labelledby', 'wa-modal-title'); card.setAttribute('aria-describedby', 'wa-modal-desc');
            card.style.cssText = 'background:#fff;border-radius:16px;max-width:440px;width:100%;box-shadow:0 20px 50px rgba(0,0,0,.25);padding:22px;font-size:14px;color:#1e293b';
            var h = document.createElement('h2'); h.id = 'wa-modal-title';
            h.textContent = opts.title || (peligro ? 'Confirmar acción' : '¿Continuar?');
            h.style.cssText = 'margin:0 0 8px;font-size:17px;font-weight:600';
            var p = document.createElement('p'); p.id = 'wa-modal-desc'; p.textContent = texto;
            p.style.cssText = 'margin:0 0 18px;color:#475569;line-height:1.5';
            var acciones = document.createElement('div'); acciones.style.cssText = 'display:flex;gap:8px;justify-content:flex-end';
            var cancelar = document.createElement('button'); cancelar.type = 'button'; cancelar.setAttribute('data-wa-confirm-cancel', '');
            cancelar.textContent = opts.cancelLabel || 'Cancelar';
            cancelar.style.cssText = 'border:1px solid #e2e8f0;background:#fff;color:#334155;border-radius:10px;padding:9px 16px;font-size:14px;cursor:pointer';
            var aceptar = document.createElement('button'); aceptar.type = 'button'; aceptar.setAttribute('data-wa-confirm-accept', '');
            aceptar.textContent = opts.okLabel || (peligro ? 'Sí, continuar' : 'Aceptar');
            aceptar.style.cssText = 'border:0;border-radius:10px;padding:9px 16px;font-size:14px;font-weight:600;cursor:pointer;color:#fff;background:' + (peligro ? '#dc2626' : '#128C7E');
            acciones.appendChild(cancelar); acciones.appendChild(aceptar);
            card.appendChild(h); card.appendChild(p); card.appendChild(acciones); overlay.appendChild(card);
            var scrollPrevio = document.body.style.overflow;
            var cerrar = function (valor) {
                document.removeEventListener('keydown', teclado, true);
                overlay.remove(); document.body.style.overflow = scrollPrevio;
                if (previo && previo.focus) { try { previo.focus(); } catch (e) {} }
                resolve(valor);
            };
            var teclado = function (ev) {
                if (ev.key === 'Escape') { ev.preventDefault(); cerrar(false); return; }
                if (ev.key !== 'Tab') { return; }
                var focos = [cancelar, aceptar]; var i = focos.indexOf(document.activeElement);
                ev.preventDefault(); focos[(i + (ev.shiftKey ? focos.length - 1 : 1)) % focos.length].focus();
            };
            cancelar.addEventListener('click', function () { cerrar(false); });
            aceptar.addEventListener('click', function () { cerrar(true); });
            overlay.addEventListener('click', function (ev) { if (ev.target === overlay) { cerrar(false); } });
            document.addEventListener('keydown', teclado, true);
            document.body.style.overflow = 'hidden';
            document.body.appendChild(overlay);
            aceptar.focus();
        });
    };

    // POST a una acción del módulo. Añade ajax=1 SIEMPRE (contrato del core).
    window.waPost = function (url, data) {
        if (url.indexOf('ajax=1') === -1) url += (url.indexOf('?') === -1 ? '?' : '&') + 'ajax=1';
        var body = data instanceof FormData ? data : (function () {
            var fd = new FormData();
            Object.keys(data || {}).forEach(function (k) {
                var v = data[k];
                if (Array.isArray(v)) v.forEach(function (x) { fd.append(k + '[]', x); });
                else if (v !== undefined && v !== null) fd.append(k, v);
            });
            return fd;
        })();
        return fetch(url, { method: 'POST', body: body, headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
            .then(function (r) { return r.text(); })
            .then(function (txt) {
                try { return JSON.parse(txt); }
                catch (e) {
                    var m = txt.match(/"ok"\s*:\s*(true|false)/);
                    return { ok: m ? m[1] === 'true' : false, error: m ? null : 'Respuesta no válida del servidor' };
                }
            })
            .catch(function (e) { return { ok: false, error: 'Error de red: ' + e }; });
    };
    window.waGet = function (url) {
        if (url.indexOf('ajax=1') === -1) url += (url.indexOf('?') === -1 ? '?' : '&') + 'ajax=1';
        return fetch(url, { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
            .then(function (r) { return r.json(); })
            .catch(function (e) { return { ok: false, error: 'Error de red: ' + e }; });
    };

    // Navegación DENTRO del shell del CRM (nunca window.location a router.php).
    window.waGo = function (url, opts) {
        opts = opts || {};
        var target = document.getElementById('main-content');
        if (!window.htmx || !target) { window.location.href = url; return Promise.resolve(); }
        var pedir = opts.fresh ? url + (url.indexOf('?') === -1 ? '?' : '&') + '_wa=' + Date.now() : url;
        return window.htmx.ajax('GET', pedir, { target: '#main-content', swap: 'innerHTML' })
            .then(function () { try { history.pushState(null, '', url); } catch (e) {} waIcons(); })
            .catch(function () { window.location.href = url; });
    };
    function waMismaVista(url) {
        var root = document.querySelector('[data-module-root="whatsapp"][data-wa-url]');
        if (!root) { return false; }
        var vista = function (u) { var m = /[?&]view=([^&]*)/.exec(u || ''); return m ? m[1] : ''; };
        var v = vista(url);
        return v !== '' && v === vista(root.getAttribute('data-wa-url'));
    }
    window.waReload = function () {
        var root = document.querySelector('[data-module-root="whatsapp"][data-wa-url]');
        var url = root && root.getAttribute('data-wa-url');
        if (url) { return waGo(url, { fresh: true }); }
        window.location.reload();
    };

    // Red de seguridad de navegación (fase de captura, antes del hx-boost del core).
    on(document, 'click', function (ev) {
        var a = ev.target.closest && ev.target.closest('a[href]');
        if (!a || !a.closest('[data-module-root="whatsapp"]')) { return; }
        var href = a.getAttribute('href') || '';
        if (href.indexOf('router.php?') !== 0) { return; }
        if (a.getAttribute('target') === '_blank' || a.getAttribute('hx-boost') === 'false') { return; }
        if (a.getAttribute('hx-get') && a.getAttribute('hx-target') && !waMismaVista(href)) { return; }
        if (ev.metaKey || ev.ctrlKey || ev.shiftKey || ev.button !== 0) { return; }
        ev.preventDefault(); ev.stopPropagation();
        waGo(href);
    }, true);

    window.waCopy = function (txt) {
        if (window.CorePines && CorePines.copyText) { try { CorePines.copyText({ value: txt, successMessage: 'Copiado' }); return; } catch (e) {} }
        (navigator.clipboard ? navigator.clipboard.writeText(txt) : Promise.reject())
            .then(function () { waToast('Copiado al portapapeles'); })
            .catch(function () {
                var i = document.createElement('input'); i.value = txt; document.body.appendChild(i);
                i.select(); document.execCommand('copy'); i.remove(); waToast('Copiado al portapapeles');
            });
    };

    // <form class="wa-ajax-form" hx-boost="false" action="…" [data-wa-confirm] [data-wa-redirect] [data-wa-noreload]>
    on(document, 'submit', function (ev) {
        var f = ev.target.closest('form.wa-ajax-form');
        if (!f) return;
        ev.preventDefault();
        var datos = new FormData(f);
        var btn = f.querySelector('[type="submit"]');
        var seguir = f.dataset.waConfirm ? waConfirm(f.dataset.waConfirm, { tone: f.dataset.waConfirmTone }) : Promise.resolve(true);
        seguir.then(function (ok) {
            if (!ok) { return; }
            if (btn) btn.disabled = true;
            waPost(f.getAttribute('action'), datos).then(function (r) {
                if (btn) btn.disabled = false;
                if (r.ok) {
                    if (f.dataset.waRedirect) waGo(f.dataset.waRedirect);
                    else { waToast(r.mensaje || r.message || 'Guardado'); if (f.dataset.waNoreload === undefined) waReload(); }
                    f.dispatchEvent(new CustomEvent('wa:done', { bubbles: true, detail: r }));
                } else waToast(r.error || 'Error', false);
            });
        });
    });

    // <button data-wa-action="url" data-wa-params='{"id":1}' [data-wa-confirm] [data-wa-redirect]>
    on(document, 'click', function (ev) {
        var b = ev.target.closest('[data-wa-action]');
        if (!b) return;
        ev.preventDefault();
        var pide = b.dataset.waConfirm !== undefined && b.dataset.waConfirm !== 'false';
        var seguir = pide ? waConfirm(b.dataset.waConfirm || undefined, { tone: b.dataset.waConfirmTone }) : Promise.resolve(true);
        seguir.then(function (ok) {
            if (!ok) { return; }
            var params = {};
            try { params = JSON.parse(b.dataset.waParams || '{}'); } catch (e) {}
            b.disabled = true;
            waPost(b.dataset.waAction, params).then(function (r) {
                b.disabled = false;
                if (r.ok) {
                    if (b.dataset.waRedirect) waGo(b.dataset.waRedirect);
                    else { waToast(r.mensaje || r.message || 'Hecho'); if (b.dataset.waNoreload === undefined) waReload(); }
                    b.dispatchEvent(new CustomEvent('wa:done', { bubbles: true, detail: r }));
                } else waToast(r.error || 'Error', false);
            });
        });
    });

    // Errores de htmx visibles (un 403/500 nunca debe fallar en silencio)
    on(document, 'htmx:responseError', function (ev) {
        if (!ev.target || !ev.target.closest || !ev.target.closest('[data-module-root="whatsapp"]')) return;
        waToast('La petición falló (' + (ev.detail && ev.detail.xhr ? ev.detail.xhr.status : '?') + ').', false);
    });
})();
</script>
        <?php
    }
}
