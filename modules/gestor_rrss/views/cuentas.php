<?php
// modules/gestor_rrss/views/cuentas.php — Vista rrss_cuentas: grid de las 12
// plataformas de la marca activa, destinos (página/tablero/ubicación) e
// invitaciones de conexión para el cliente. La conexión técnica la gestiona
// NEXGESTION via SocialAPI.AI: aquí NUNCA se piden API keys.

require_once __DIR__ . '/../includes/ui.php';
require_once __DIR__ . '/../includes/socialapi.php';

$marca = gr_shell_open($pdo, ['active' => 'rrss_cuentas', 'require_brand' => true]);
if ($marca === false) { return; }
$marcaId = (int) $marca['id'];

// ── Datos: cuentas por plataforma + invitaciones de la marca ────────────────
$st = $pdo->prepare('SELECT * FROM gr_cuentas WHERE marca_id = ? ORDER BY plataforma, id');
$st->execute([$marcaId]);
$cuentasPorPlat = [];
foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $c) {
    $cuentasPorPlat[$c['plataforma']][] = $c;
}

$st = $pdo->prepare('SELECT * FROM gr_invitaciones WHERE marca_id = ? ORDER BY created_at DESC, id DESC LIMIT 25');
$st->execute([$marcaId]);
$invitaciones = $st->fetchAll(PDO::FETCH_ASSOC);

$capLabels = [
    'publish'  => 'Publicar',
    'comments' => 'Comentarios',
    'dms'      => 'DMs',
    'reviews'  => 'Reseñas',
    'mentions' => 'Menciones',
];
$destLabels = ['pagina' => 'Página', 'tablero' => 'Tablero', 'ubicacion' => 'Ubicación'];
$destListKey = ['pagina' => 'paginas_disponibles', 'tablero' => 'tableros_disponibles', 'ubicacion' => 'ubicaciones_disponibles'];
$actionUrl = static fn(string $a): string => 'router.php?view=rrss_cuentas&action=' . $a;
?>
<?php
    $moduleHeroKey = 'default';
    $moduleHeroTitle = 'Redes · Cuentas conectadas';
    $moduleHeroDescription = 'Gestión operativa de Redes · Cuentas conectadas.';
    $moduleHeroActionsHtml = '';
    include __DIR__ . '/../../../views/partials/module_hero.php';
?>

<div class="flex flex-wrap items-center gap-3 mb-4">
    <div class="ml-auto flex items-center gap-2">
        <?= gr_guide_button('cuentas') ?>
        <button type="button" id="gr-cuentas-refresh" class="inline-flex items-center gap-2 rounded-lg px-4 py-2 text-sm text-white"
                style="background:var(--gr-primary)"
                data-gr-action="<?= s($actionUrl('cuentas_refresh')) ?>">
            <i data-lucide="refresh-cw" style="width:15px;height:15px"></i>Actualizar datos
        </button>
    </div>
</div>

<div class="rounded-xl px-4 py-3 mb-4 text-sm flex items-start gap-2" style="background:#eff6ff;color:#1d4ed8">
    <i data-lucide="shield-check" style="width:16px;height:16px;flex:none;margin-top:2px"></i>
    <span>La conexión técnica con SocialAPI.AI la gestiona NEXGESTION — aquí solo operas las cuentas. Nunca se te pedirán API keys ni contraseñas.</span>
</div>

<!-- ── Grid de plataformas ─────────────────────────────────────────────── -->
<div id="gr-cuentas-grid" style="display:grid;grid-template-columns:repeat(auto-fill,minmax(330px,1fr));gap:14px">
<?php foreach (gr_platforms() as $key => $pl):
    $filas = $cuentasPorPlat[$key] ?? [];
    $activas = array_values(array_filter($filas, static fn($c) => $c['estado'] !== 'desconectada'));
    $max = (int) ($pl['max_cuentas'] ?? 1);
?>
    <div class="rounded-2xl border bg-white p-4" style="border-top:3px solid <?= s($pl['color']) ?>">
        <div class="flex items-center gap-2 mb-3">
            <span style="width:34px;height:34px;border-radius:10px;background:<?= s($pl['color']) ?>14;color:<?= s($pl['color']) ?>;display:inline-flex;align-items:center;justify-content:center;flex:none">
                <i data-lucide="<?= s($pl['icono']) ?>" style="width:18px;height:18px"></i>
            </span>
            <div style="min-width:0">
                <div class="font-semibold text-sm" style="color:#1e293b"><?= s($pl['nombre']) ?></div>
                <?php if ($max > 1): ?>
                    <div class="text-xs" style="color:#94a3b8"><?= count($activas) ?>/<?= $max ?> páginas</div>
                <?php endif; ?>
            </div>
            <?php if (!$filas): ?>
                <span class="ml-auto"><?= gr_badge('desconectada') ?></span>
            <?php endif; ?>
        </div>

        <?php if (!$filas): ?>
            <p class="text-xs mb-3" style="color:#94a3b8">Sin cuenta de <?= s($marca['nombre']) ?> en esta plataforma.</p>
            <button type="button" class="inline-flex items-center gap-1.5 rounded-lg px-3 py-1.5 text-xs text-white"
                    style="background:var(--gr-primary)"
                    data-gr-action="<?= s($actionUrl('cuenta_connect')) ?>"
                    data-gr-params="<?= s(gr_json_enc(['plataforma' => $key])) ?>">
                <i data-lucide="plug-zap" style="width:13px;height:13px"></i>Conectar
            </button>
        <?php else: ?>
            <?php foreach ($filas as $c):
                $cid = (int) $c['id'];
                $caps = gr_json_dec($c['capacidades_json'] ?? '[]');
                $dj = gr_json_dec($c['destino_json'] ?? '[]');
                $destTipo = (string) ($pl['destino'] ?? '');
                $opciones = $destTipo !== '' ? (array) ($dj[$destListKey[$destTipo] ?? ''] ?? []) : [];
            ?>
            <div class="rounded-xl border p-3 mb-2" style="background:#f8fafc">
                <div class="flex items-center gap-2">
                    <?= gr_avatar($c['avatar_url'] ?? null, (string) ($c['nombre_cuenta'] ?? '?'), 34, $pl['color']) ?>
                    <div style="min-width:0;flex:1">
                        <div class="text-sm font-medium truncate" style="color:#1e293b"><?= s($c['nombre_cuenta'] ?? '—') ?></div>
                        <div class="text-xs truncate" style="color:#64748b"><?= s($c['handle'] ?? '') ?></div>
                    </div>
                    <?= gr_badge((string) $c['estado']) ?>
                </div>

                <div class="flex flex-wrap items-center gap-1 mt-2">
                    <?php if ((int) $c['followers'] > 0): ?>
                        <span class="inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-xs" style="background:#e2e8f0;color:#334155">
                            <i data-lucide="users" style="width:11px;height:11px"></i><?= s(gr_fmt_num($c['followers'])) ?>
                        </span>
                    <?php endif; ?>
                    <?php foreach ($caps as $cap): if (!isset($capLabels[$cap])) { continue; } ?>
                        <span class="rounded-full px-2 py-0.5 text-xs" style="background:<?= s($pl['color']) ?>14;color:<?= s($pl['color']) ?>"><?= s($capLabels[$cap]) ?></span>
                    <?php endforeach; ?>
                </div>

                <?php if ($destTipo !== '' && $dj): ?>
                    <div class="flex items-center gap-2 mt-2 text-xs" style="color:#475569">
                        <i data-lucide="<?= $destTipo === 'ubicacion' ? 'map-pin' : ($destTipo === 'tablero' ? 'layout-grid' : 'flag') ?>" style="width:13px;height:13px;flex:none"></i>
                        <span class="truncate"><?= s($destLabels[$destTipo]) ?>: <strong><?= s($dj['nombre'] ?? '—') ?></strong></span>
                        <?php if (count($opciones) > 1): ?>
                            <button type="button" class="ml-auto underline" style="color:var(--gr-primary)"
                                    data-gr-destino-toggle="gr-dest-<?= $cid ?>">cambiar</button>
                        <?php endif; ?>
                    </div>
                    <?php if (count($opciones) > 1): ?>
                    <div id="gr-dest-<?= $cid ?>" data-gr-destino-box style="display:none;margin-top:8px">
                        <div class="flex items-center gap-2">
                            <select class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>" style="flex:1;min-width:0">
                                <?php foreach ($opciones as $op): ?>
                                    <option value="<?= s($op) ?>"<?= (string) $op === (string) ($dj['nombre'] ?? '') ? ' selected' : '' ?>><?= s($op) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <button type="button" class="rounded-lg px-2.5 py-1 text-xs text-white" style="background:var(--gr-primary)"
                                    data-gr-destino-save data-cuenta-id="<?= $cid ?>">Guardar</button>
                        </div>
                    </div>
                    <?php endif; ?>
                <?php endif; ?>

                <div class="flex flex-wrap gap-1.5 mt-2">
                    <?php if ($c['estado'] === 'conectada'): ?>
                        <?php if ($c['expires_at']): ?>
                            <span class="text-xs" style="color:#94a3b8;align-self:center">Token hasta <?= s(date('d/m/Y', (int) strtotime((string) $c['expires_at']))) ?></span>
                        <?php endif; ?>
                        <button type="button" class="ml-auto rounded-lg border px-2.5 py-1 text-xs" style="color:#b91c1c;border-color:#fecaca"
                                data-gr-action="<?= s($actionUrl('cuenta_disconnect')) ?>"
                                data-gr-params="<?= s(gr_json_enc(['cuenta_id' => $cid])) ?>"
                                data-gr-confirm="¿Desconectar la cuenta <?= s($c['handle'] ?? $pl['nombre']) ?>? Dejarán de sincronizarse sus datos.">Desconectar</button>
                    <?php elseif ($c['estado'] === 'expirada'): ?>
                        <button type="button" class="rounded-lg px-2.5 py-1 text-xs text-white" style="background:#f59e0b"
                                data-gr-action="<?= s($actionUrl('cuenta_reconnect')) ?>"
                                data-gr-params="<?= s(gr_json_enc(['cuenta_id' => $cid])) ?>">
                            Reconectar</button>
                    <?php else: ?>
                        <button type="button" class="rounded-lg px-2.5 py-1 text-xs text-white" style="background:var(--gr-primary)"
                                data-gr-action="<?= s($actionUrl('cuenta_connect')) ?>"
                                data-gr-params="<?= s(gr_json_enc(['plataforma' => $key])) ?>">Conectar</button>
                    <?php endif; ?>
                </div>
            </div>
            <?php endforeach; ?>

            <?php if ($key === 'facebook' && $activas && count($activas) < $max): ?>
                <button type="button" class="inline-flex items-center gap-1.5 rounded-lg border px-3 py-1.5 text-xs" style="color:var(--gr-primary);border-color:currentColor"
                        data-gr-action="<?= s($actionUrl('cuenta_connect')) ?>"
                        data-gr-params="<?= s(gr_json_enc(['plataforma' => 'facebook'])) ?>">
                    <i data-lucide="plus" style="width:13px;height:13px"></i>Añadir otra página
                </button>
            <?php endif; ?>
        <?php endif; ?>
    </div>
<?php endforeach; ?>
</div>

<!-- ── Invitaciones ─────────────────────────────────────────────────────── -->
<div id="gr-cuentas-invitaciones" class="rounded-2xl border bg-white p-4 mt-6">
    <div class="flex items-center gap-2 mb-1">
        <i data-lucide="mail-plus" style="width:18px;height:18px;color:var(--gr-primary)"></i>
        <h3 class="font-semibold text-sm" style="color:#1e293b">Invitaciones de conexión</h3>
    </div>
    <p class="text-xs mb-4" style="color:#64748b">Genera un enlace para que el cliente conecte él mismo sus cuentas (flujo guiado, sin credenciales de por medio).</p>

    <form id="gr-invite-form" action="<?= s($actionUrl('invite_create')) ?>" method="post" hx-boost="false">
        <div class="text-xs font-medium mb-1" style="color:#475569">Plataformas a conectar</div>
        <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(150px,1fr));gap:4px 12px;margin-bottom:12px">
            <?php foreach (gr_platforms() as $key => $pl): ?>
                <label class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?> inline-flex items-center gap-1.5" style="color:#334155;cursor:pointer">
                    <input type="checkbox" name="plataformas[]" value="<?= s($key) ?>" class="rounded">
                    <i data-lucide="<?= s($pl['icono']) ?>" style="width:13px;height:13px;color:<?= s($pl['color']) ?>"></i>
                    <?= s($pl['nombre']) ?>
                </label>
            <?php endforeach; ?>
        </div>
        <div class="flex flex-wrap items-end gap-3">
            <label class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?>" style="color:#475569">Email del cliente (opcional)<br>
                <input type="email" name="email" placeholder="cliente@ejemplo.com" class="mt-1 rounded-lg border px-2 py-1.5 text-sm" style="min-width:230px">
            </label>
            <label class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?>" style="color:#475569">Caducidad<br>
                <select name="dias" class="mt-1 rounded-lg border px-2 py-1.5 text-sm">
                    <option value="7" selected>7 días</option>
                    <option value="15">15 días</option>
                    <option value="30">30 días</option>
                    <option value="60">60 días</option>
                </select>
            </label>
            <button type="submit" class="inline-flex items-center gap-2 rounded-lg px-4 py-2 text-sm text-white" style="background:var(--gr-primary)">
                <i data-lucide="link" style="width:15px;height:15px"></i>Generar enlace
            </button>
        </div>
    </form>

    <div id="gr-invite-result" style="display:none;margin-top:12px" class="rounded-xl p-3" >
        <div class="text-xs font-medium mb-1" style="color:#166534">Invitación creada — comparte este enlace con el cliente:</div>
        <div class="flex items-center gap-2">
            <input id="gr-invite-url" type="text" readonly class="rounded-lg border px-2 py-1.5 text-xs" style="flex:1;min-width:0;background:#fff">
            <button type="button" class="rounded-lg px-3 py-1.5 text-xs text-white" style="background:#16a34a"
                    onclick="grCopy(document.getElementById('gr-invite-url').value)">Copiar</button>
            <button type="button" class="rounded-lg border px-3 py-1.5 text-xs" style="color:#475569" onclick="grReload()">Actualizar lista</button>
        </div>
    </div>

    <?php if ($invitaciones): ?>
    <div style="overflow-x:auto;margin-top:16px">
        <table class="w-full text-sm" style="border-collapse:collapse;min-width:640px">
            <thead>
                <tr class="text-xs" style="color:#64748b;text-align:left;border-bottom:1px solid #e2e8f0">
                    <th class="py-2 pr-3">Plataformas</th>
                    <th class="py-2 pr-3">Email</th>
                    <th class="py-2 pr-3">Estado</th>
                    <th class="py-2 pr-3">Creada</th>
                    <th class="py-2 pr-3">Caduca</th>
                    <th class="py-2"></th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($invitaciones as $inv):
                $estadoInv = (string) $inv['estado'];
                if ($estadoInv === 'activa' && $inv['expires_at'] && strtotime((string) $inv['expires_at']) < time()) {
                    $estadoInv = 'expirada';
                }
                $invUrl = app_public_url('gestor-rrss/invite', ['token' => (string) $inv['token']]);
            ?>
                <tr style="border-bottom:1px solid #f1f5f9">
                    <td class="py-2 pr-3">
                        <span class="inline-flex flex-wrap gap-1">
                            <?php foreach (gr_json_dec($inv['plataformas_json'] ?? '[]') as $p): ?>
                                <?= gr_platform_chip((string) $p) ?>
                            <?php endforeach; ?>
                        </span>
                    </td>
                    <td class="py-2 pr-3 text-xs" style="color:#475569"><?= s($inv['email'] ?: '—') ?></td>
                    <td class="py-2 pr-3"><?= gr_badge($estadoInv) ?></td>
                    <td class="py-2 pr-3 text-xs" style="color:#64748b"><?= s(gr_fmt_fecha($inv['created_at'] ?? null)) ?></td>
                    <td class="py-2 pr-3 text-xs" style="color:#64748b"><?= s(gr_fmt_fecha($inv['expires_at'] ?? null)) ?></td>
                    <td class="py-2" style="text-align:right;white-space:nowrap">
                        <?php if ($estadoInv === 'activa'): ?>
                            <button type="button" class="rounded-lg border px-2.5 py-1 text-xs mr-1" style="color:#475569"
                                    onclick="grCopy(<?= s(json_encode($invUrl, JSON_UNESCAPED_SLASHES)) ?>)">Copiar enlace</button>
                            <button type="button" class="rounded-lg border px-2.5 py-1 text-xs" style="color:#b91c1c;border-color:#fecaca"
                                    data-gr-action="<?= s($actionUrl('invite_revoke')) ?>"
                                    data-gr-params="<?= s(gr_json_enc(['invite_id' => (int) $inv['id']])) ?>"
                                    data-gr-confirm="¿Revocar esta invitación? El enlace dejará de funcionar.">Revocar</button>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php else: ?>
        <p class="text-xs mt-4" style="color:#94a3b8">Todavía no hay invitaciones para esta marca.</p>
    <?php endif; ?>
</div>

<script data-fragment-script="gr-guide-steps-cuentas">
window.grGuideSteps = window.grGuideSteps || {};
window.grGuideSteps.cuentas = [
  { sel: null, title: 'Cuentas conectadas', text: 'Las 12 plataformas soportadas para esta marca. La conexión técnica con SocialAPI.AI la gestiona NEXGESTION: aquí nunca se piden claves de API ni contraseñas, solo se opera sobre cuentas ya autorizadas.' },
  { sel: '#gr-cuentas-refresh', title: 'Actualizar datos', text: 'Refresca followers, estado del token y destino (página/tablero/ubicación) de todas las cuentas conectadas contra SocialAPI.AI.' },
  { sel: '#gr-cuentas-grid', title: 'Estado por plataforma', text: '«Conectar» da de alta la cuenta, «Reconectar» renueva un token caducado y «Desconectar» retira la cuenta (deja de sincronizarse, no se borra el histórico). Cuando una plataforma admite varios destinos (p. ej. Facebook con varias páginas), puedes cambiarlo con «cambiar».' },
  { sel: '#gr-cuentas-invitaciones', title: 'Invitaciones de conexión', text: 'Genera un enlace para que el propio cliente conecte sus cuentas, sin compartir contraseñas. Elige qué plataformas cubre y la caducidad del enlace; puedes copiarlo o revocarlo en cualquier momento desde la tabla de abajo.' }
];
</script>
<?= gr_guide_engine_js() ?>
<?php gr_shell_close(); ?>

<script data-fragment-script>
(function () {
    if (window.__grCuentasInit) { return; }
    window.__grCuentasInit = true;

    // Selector inline de destino (página FB / tablero Pinterest / ubicación GBP)
    document.addEventListener('click', function (ev) {
        var t = ev.target.closest('[data-gr-destino-toggle]');
        if (t) {
            ev.preventDefault();
            var box = document.getElementById(t.dataset.grDestinoToggle);
            if (box) { box.style.display = box.style.display === 'none' ? 'block' : 'none'; }
            return;
        }
        var b = ev.target.closest('[data-gr-destino-save]');
        if (!b) { return; }
        ev.preventDefault();
        var wrap = b.closest('[data-gr-destino-box]');
        var sel = wrap ? wrap.querySelector('select') : null;
        if (!sel) { return; }
        grPost('router.php?view=rrss_cuentas&action=cuenta_destino_save', { cuenta_id: b.dataset.cuentaId, destino: sel.value })
            .then(function (r) {
                if (r.ok) { grToast(r.message || 'Destino guardado'); setTimeout(grReload, 350); }
                else { grToast(r.error || 'Error al guardar el destino', false); }
            });
    });

    // Crear invitación: muestra el enlace generado (sin recargar, para poder copiarlo)
    document.addEventListener('submit', function (ev) {
        var f = ev.target.closest('#gr-invite-form');
        if (!f) { return; }
        ev.preventDefault();
        grPost(f.getAttribute('action'), new FormData(f)).then(function (r) {
            if (r.ok && r.url) {
                var box = document.getElementById('gr-invite-result');
                var inp = document.getElementById('gr-invite-url');
                if (box && inp) {
                    box.style.display = 'block';
                    box.style.background = '#dcfce7';
                    inp.value = r.url;
                }
                grToast(r.message || 'Invitación creada');
            } else {
                grToast(r.error || 'No se pudo crear la invitación', false);
            }
        });
    });
})();
</script>
