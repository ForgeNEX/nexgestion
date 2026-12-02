<?php
declare(strict_types=1);

require_once __DIR__ . '/src/Http/ErrorResponse.php';

$requestedCode = isset($_GET['code']) ? (int) $_GET['code'] : 0;
$existingContext = isset($GLOBALS['crm_error_context']) && is_array($GLOBALS['crm_error_context'])
    ? $GLOBALS['crm_error_context']
    : [];
$error = $existingContext !== []
    ? $existingContext
    : crm_error_context($requestedCode > 0 ? $requestedCode : (int) http_response_code(), [
        'code' => trim((string) ($_GET['error_code'] ?? '')),
    ]);

$status = (int) ($error['status'] ?? 500);
$isHtmx = crm_error_is_htmx();
$escape = static fn (mixed $value): string => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$isSession = ($error['kind'] ?? '') === 'session' || $status === 401 || $status === 419;
$dashboardUrl = crm_error_url($isSession ? 'login.php' : 'admin.php');
$retryLabel = $status === 404 ? 'Volver a intentar' : 'Reintentar';
$reportEnabled = trim((string) ($error['report_token'] ?? '')) !== '';
$errorJson = json_encode([
    'request_id' => (string) ($error['request_id'] ?? ''),
    'status' => $status,
    'method' => (string) ($error['method'] ?? 'GET'),
    'path' => (string) ($error['path'] ?? '/'),
    'occurred_at' => (string) ($error['occurred_at'] ?? ''),
    'source' => (string) ($error['source'] ?? ''),
    'report_url' => (string) ($error['report_url'] ?? ''),
    'report_token' => (string) ($error['report_token'] ?? ''),
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

if (!headers_sent()) {
    http_response_code($status);
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Content-Type: text/html; charset=utf-8');
}
?>
<?php if ($isHtmx): ?>
<style>
    .crm-error-fragment{display:flex;align-items:center;justify-content:center;width:100%;min-height:24rem;padding:2rem;box-sizing:border-box;color:var(--color-primary,#172033);font-family:Inter,ui-sans-serif,system-ui,sans-serif}
    .crm-error-fragment__card{width:min(42rem,100%);padding:2rem;border:1px solid color-mix(in srgb,var(--color-secondary,#94a3b8) 22%,transparent);border-radius:1rem;background:var(--color-surface,#fff);box-shadow:0 12px 32px rgba(15,23,42,.08);text-align:center}
    .crm-error-fragment__badge{display:inline-flex;align-items:center;gap:.45rem;padding:.35rem .65rem;border-radius:999px;background:color-mix(in srgb,var(--color-tertiary,#3d63d8) 10%,transparent);color:var(--color-tertiary,#3d63d8);font-size:.7rem;font-weight:800;letter-spacing:.08em;text-transform:uppercase}
    .crm-error-fragment h2{margin:1rem 0 .5rem;font-size:1.45rem;line-height:1.2}
    .crm-error-fragment p{margin:0 auto;color:var(--color-secondary,#64748b);font-size:.9rem;line-height:1.55;max-width:34rem}
    .crm-error-fragment__actions{display:flex;flex-wrap:wrap;justify-content:center;gap:.65rem;margin-top:1.35rem}
    .crm-error-fragment button,.crm-error-fragment a{border:1px solid color-mix(in srgb,var(--color-secondary,#94a3b8) 28%,transparent);border-radius:.65rem;padding:.65rem .85rem;background:var(--color-neutral,#f8fafc);color:var(--color-primary,#172033);font:inherit;font-size:.8rem;font-weight:750;text-decoration:none;cursor:pointer}
    .crm-error-fragment .crm-error-primary{border-color:var(--color-tertiary,#3d63d8);background:var(--color-tertiary,#3d63d8);color:#fff}
</style>
<section class="crm-error-fragment" data-crm-error-root="1" aria-labelledby="crm-error-title">
    <div class="crm-error-fragment__card">
        <span class="crm-error-fragment__badge"><span aria-hidden="true">!</span> Error <?= $escape($status) ?></span>
        <h2 id="crm-error-title"><?= $escape($error['title'] ?? 'No pudimos completar la operación') ?></h2>
        <p><?= $escape($error['description'] ?? '') ?></p>
        <div class="crm-error-fragment__actions">
            <button type="button" class="crm-error-primary" onclick="window.location.reload()"><?= $escape($retryLabel) ?></button>
            <button type="button" onclick="window.history.back()">Volver</button>
            <button type="button" data-crm-copy-error="1" data-copy-value="<?= $escape((string) ($error['request_id'] ?? '')) ?>">Copiar ID</button>
        </div>
        <small style="display:block;margin-top:1rem;color:var(--color-secondary,#64748b);font-size:.7rem">ID de solicitud: <?= $escape($error['request_id'] ?? '') ?></small>
    </div>
</section>
<script>
    (function(){
        document.querySelectorAll('[data-crm-copy-error="1"]').forEach(function(button){
            if (button.dataset.crmCopyBound === '1') return;
            button.dataset.crmCopyBound = '1';
            button.addEventListener('click', function(){
                var value = button.getAttribute('data-copy-value') || '';
                if (navigator.clipboard && navigator.clipboard.writeText) navigator.clipboard.writeText(value);
            });
        });
    }());
</script>
<?php exit; endif; ?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,nofollow">
    <title><?= $escape($error['title'] ?? 'Error') ?> · NEXGestión</title>
    <style>
        :root{color-scheme:light;--ink:#172033;--muted:#64748b;--line:#dbe2ec;--surface:#fff;--canvas:#f4f6fa;--brand:#3d63d8;--brand-soft:#edf2ff;--danger:#bd5a4b;--danger-soft:#fff3f0;--warning:#a96a29;--warning-soft:#fff7eb}
        *{box-sizing:border-box}body{margin:0;min-height:100vh;background:var(--canvas);color:var(--ink);font-family:Inter,ui-sans-serif,system-ui,-apple-system,BlinkMacSystemFont,"Segoe UI",sans-serif}.crm-error-page{min-height:100vh;display:flex;align-items:center;justify-content:center;padding:2rem 1rem}.crm-error-shell{width:min(980px,100%)}.crm-error-brand{display:flex;align-items:center;gap:.65rem;margin:0 0 1rem .35rem;color:#53627b;font-size:.86rem;font-weight:800;letter-spacing:.01em}.crm-error-brand__mark{display:grid;place-items:center;width:2rem;height:2rem;border:1px solid #bfd0ff;border-radius:.7rem;background:var(--brand-soft);color:var(--brand)}.crm-error-card{display:grid;grid-template-columns:minmax(0,1.1fr) minmax(280px,.9fr);overflow:hidden;border:1px solid var(--line);border-radius:1.15rem;background:var(--surface);box-shadow:0 18px 50px rgba(27,42,73,.09)}.crm-error-main{padding:clamp(1.75rem,5vw,3.75rem)}.crm-error-aside{padding:clamp(1.5rem,4vw,2.6rem);border-left:1px solid var(--line);background:#fbfcfe}.crm-error-eyebrow{margin:0 0 1rem;color:var(--brand);font-size:.7rem;font-weight:850;letter-spacing:.13em;text-transform:uppercase}.crm-error-status{display:inline-flex;align-items:center;gap:.45rem;padding:.35rem .65rem;border-radius:999px;background:var(--brand-soft);color:var(--brand);font-size:.7rem;font-weight:850;letter-spacing:.08em;text-transform:uppercase}.crm-error-status--danger{background:var(--danger-soft);color:var(--danger)}.crm-error-status--warning{background:var(--warning-soft);color:var(--warning)}.crm-error-title{margin:1.1rem 0 .7rem;font-size:clamp(1.8rem,4vw,2.7rem);letter-spacing:-.045em;line-height:1.05}.crm-error-description{max-width:38rem;margin:0;color:var(--muted);font-size:1rem;line-height:1.65}.crm-error-actions{display:flex;flex-wrap:wrap;gap:.65rem;margin-top:2rem}.crm-error-button{display:inline-flex;align-items:center;justify-content:center;min-height:2.65rem;border:1px solid var(--line);border-radius:.65rem;padding:.65rem .9rem;background:#fff;color:var(--ink);font:inherit;font-size:.82rem;font-weight:800;text-decoration:none;cursor:pointer;transition:border-color .15s ease,background .15s ease,transform .15s ease}.crm-error-button:hover{border-color:#b6c5de;background:#f8faff;transform:translateY(-1px)}.crm-error-button:focus-visible{outline:3px solid #bfd0ff;outline-offset:2px}.crm-error-button--primary{border-color:var(--brand);background:var(--brand);color:#fff}.crm-error-button--primary:hover{border-color:#3154c3;background:#3154c3}.crm-error-link{display:inline-flex;align-items:center;margin-top:1.2rem;color:var(--brand);font-size:.82rem;font-weight:800;text-decoration:none}.crm-error-aside__heading{margin:0;color:var(--ink);font-size:.9rem;font-weight:850}.crm-error-aside__copy{margin:.45rem 0 1.3rem;color:var(--muted);font-size:.78rem;line-height:1.5}.crm-error-details{margin:0;padding:0;display:grid;gap:.8rem}.crm-error-detail{display:grid;gap:.2rem}.crm-error-detail dt{color:#8190a8;font-size:.64rem;font-weight:850;letter-spacing:.1em;text-transform:uppercase}.crm-error-detail dd{margin:0;overflow-wrap:anywhere;color:#334155;font-family:ui-monospace,SFMono-Regular,Menlo,monospace;font-size:.74rem;line-height:1.45}.crm-error-detail dd code{font:inherit}.crm-error-diagnostics{display:none;margin-top:1.25rem;border-top:1px solid var(--line);padding-top:1.15rem}.crm-error-diagnostics.is-open{display:block}.crm-error-diagnostics pre{max-height:10rem;overflow:auto;margin:.7rem 0 0;padding:.75rem;border:1px solid var(--line);border-radius:.55rem;background:#f6f8fb;color:#475569;font: .68rem/1.5 ui-monospace,SFMono-Regular,Menlo,monospace;white-space:pre-wrap;overflow-wrap:anywhere}.crm-error-report{display:none;margin-top:1rem;border-top:1px solid var(--line);padding-top:1rem}.crm-error-report.is-open{display:block}.crm-error-report label{display:block;color:#475569;font-size:.75rem;font-weight:800}.crm-error-report textarea{display:block;width:100%;min-height:5.5rem;margin:.5rem 0 .7rem;border:1px solid var(--line);border-radius:.55rem;padding:.65rem;resize:vertical;color:var(--ink);font:inherit;font-size:.8rem}.crm-error-report__message{min-height:1.2rem;margin:.5rem 0 0;color:var(--muted);font-size:.75rem}.crm-error-footer{display:flex;justify-content:space-between;gap:1rem;margin:1rem .35rem 0;color:#8793a7;font-size:.7rem}.crm-error-footer a{color:inherit}.crm-error-sr-only{position:absolute;width:1px;height:1px;padding:0;margin:-1px;overflow:hidden;clip:rect(0,0,0,0);white-space:nowrap;border:0}@media(max-width:760px){.crm-error-card{grid-template-columns:1fr}.crm-error-aside{border-top:1px solid var(--line);border-left:0}.crm-error-footer{flex-direction:column}.crm-error-actions .crm-error-button{flex:1 1 45%}}@media(prefers-reduced-motion:reduce){.crm-error-button{transition:none}.crm-error-button:hover{transform:none}}
    </style>
</head>
<body>
<main class="crm-error-page">
    <div class="crm-error-shell">
        <div class="crm-error-brand"><span class="crm-error-brand__mark" aria-hidden="true">N</span><span>NEXGestión</span></div>
        <section class="crm-error-card" aria-labelledby="crm-error-title">
            <div class="crm-error-main">
                <p class="crm-error-eyebrow">Estado de la operación</p>
                <span class="crm-error-status <?= $status >= 500 ? 'crm-error-status--danger' : ($status >= 400 && $status !== 404 ? 'crm-error-status--warning' : '') ?>"><span aria-hidden="true">●</span> Error <?= $escape($status) ?></span>
                <h1 id="crm-error-title" class="crm-error-title"><?= $escape($error['title'] ?? '') ?></h1>
                <p class="crm-error-description"><?= $escape($error['description'] ?? '') ?></p>
                <div class="crm-error-actions">
                    <a class="crm-error-button crm-error-button--primary" href="<?= $escape($dashboardUrl) ?>"><?= $escape($isSession ? 'Iniciar sesión' : 'Ir al panel') ?></a>
                    <button class="crm-error-button" type="button" onclick="window.location.reload()"><?= $escape($retryLabel) ?></button>
                    <button class="crm-error-button" type="button" onclick="window.history.back()">Volver</button>
                </div>
                <?php if ($reportEnabled): ?>
                    <button class="crm-error-link" type="button" data-crm-toggle-report="1">Reportar este problema</button>
                    <div class="crm-error-report" data-crm-error-report-panel="1">
                        <label for="crm-error-report-note">Nota opcional para el equipo</label>
                        <textarea id="crm-error-report-note" maxlength="600" placeholder="¿Qué estabas haciendo cuando apareció el error?"></textarea>
                        <button class="crm-error-button crm-error-button--primary" type="button" data-crm-send-report="1">Enviar reporte</button>
                        <p class="crm-error-report__message" role="status" aria-live="polite" data-crm-report-message="1"></p>
                    </div>
                <?php endif; ?>
            </div>
            <aside class="crm-error-aside">
                <h2 class="crm-error-aside__heading">Diagnóstico y soporte</h2>
                <p class="crm-error-aside__copy">Comparte el identificador con el equipo. Puedes copiarlo con un clic; no incluye tus credenciales.</p>
                <dl class="crm-error-details">
                    <div class="crm-error-detail"><dt>ID de solicitud</dt><dd id="crm-error-request-id"><?= $escape($error['request_id'] ?? '') ?></dd></div>
                    <div class="crm-error-detail"><dt>Estado</dt><dd><?= $escape($status) ?></dd></div>
                    <div class="crm-error-detail"><dt>Operación</dt><dd><?= $escape(($error['method'] ?? 'GET') . ' ' . ($error['path'] ?? '/')) ?></dd></div>
                    <div class="crm-error-detail"><dt>Hora UTC</dt><dd><?= $escape($error['occurred_at'] ?? '') ?></dd></div>
                </dl>
                <div class="crm-error-actions" style="margin-top:1.25rem"><button class="crm-error-button" type="button" data-crm-copy-details="1">Copiar diagnóstico</button><button class="crm-error-button" type="button" data-crm-toggle-details="1" aria-expanded="false">Ver logs técnicos</button></div>
                <div class="crm-error-diagnostics" data-crm-diagnostics="1"><strong style="font-size:.75rem">Resumen técnico</strong><pre><?= $escape((string) ($error['source'] ?? '') !== '' ? 'Origen: ' . $error['source'] : 'El origen técnico se conserva en los logs internos.') ?></pre></div>
            </aside>
        </section>
        <div class="crm-error-footer"><span>El servicio conserva el contexto técnico para diagnóstico interno.</span><a href="<?= $escape(crm_error_url('privacy.php')) ?>">Privacidad</a></div>
    </div>
</main>
<script>
(function(){
    'use strict';
    var context = <?= $errorJson ?: '{}' ?>;
    var copyText = function(value){
        if (navigator.clipboard && navigator.clipboard.writeText) return navigator.clipboard.writeText(value);
        var node = document.createElement('textarea'); node.value = value; node.style.position = 'fixed'; node.style.opacity = '0'; document.body.appendChild(node); node.select(); document.execCommand('copy'); node.remove(); return Promise.resolve();
    };
    var diagnosis = function(){ return ['NEXGestion error', 'ID: ' + (context.request_id || ''), 'Estado: ' + (context.status || ''), 'Operación: ' + (context.method || '') + ' ' + (context.path || ''), 'Hora UTC: ' + (context.occurred_at || ''), context.source ? 'Origen: ' + context.source : ''].filter(Boolean).join('\n'); };
    document.querySelector('[data-crm-copy-details="1"]')?.addEventListener('click', function(event){ var button = event.currentTarget; copyText(diagnosis()).then(function(){ button.textContent = 'Diagnóstico copiado'; window.setTimeout(function(){ button.textContent = 'Copiar diagnóstico'; }, 1800); }); });
    document.querySelector('[data-crm-toggle-details="1"]')?.addEventListener('click', function(event){ var button = event.currentTarget; var node = document.querySelector('[data-crm-diagnostics="1"]'); var open = node && node.classList.toggle('is-open'); button.setAttribute('aria-expanded', open ? 'true' : 'false'); button.textContent = open ? 'Ocultar logs técnicos' : 'Ver logs técnicos'; });
    document.querySelector('[data-crm-toggle-report="1"]')?.addEventListener('click', function(event){ var panel = document.querySelector('[data-crm-error-report-panel="1"]'); var open = panel && panel.classList.toggle('is-open'); event.currentTarget.textContent = open ? 'Cerrar reporte' : 'Reportar este problema'; if (open) document.querySelector('#crm-error-report-note')?.focus(); });
    document.querySelector('[data-crm-send-report="1"]')?.addEventListener('click', function(event){
        var button = event.currentTarget, message = document.querySelector('[data-crm-report-message="1"]'), note = document.querySelector('#crm-error-report-note');
        if (!context.report_url || !context.report_token) { if (message) message.textContent = 'El reporte automático no está disponible en esta instalación.'; return; }
        button.disabled = true; button.textContent = 'Enviando…'; if (message) message.textContent = 'Estamos enviando el contexto de forma segura.';
        fetch(context.report_url, {method:'POST', credentials:'same-origin', headers:{'Content-Type':'application/json','Accept':'application/json','X-Error-Report-Token':context.report_token}, body:JSON.stringify({request_id:context.request_id,status:context.status,method:context.method,path:context.path,occurred_at:context.occurred_at,note:note ? note.value : ''})})
            .then(function(response){ return response.json().catch(function(){return {};}).then(function(payload){ if (!response.ok || !payload.ok) throw new Error(payload.message || 'No se pudo enviar el reporte.'); return payload; }); })
            .then(function(payload){ if (message) message.textContent = payload.message || 'Reporte enviado al equipo de soporte.'; button.textContent = 'Reporte enviado'; })
            .catch(function(error){ if (message) message.textContent = error.message || 'No se pudo enviar el reporte. Puedes copiar el diagnóstico.'; button.disabled = false; button.textContent = 'Enviar reporte'; });
    });
}());
</script>
</body>
</html>
