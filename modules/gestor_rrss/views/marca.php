<?php
/**
 * gestor_rrss · rrss_marca — HUB de la marca activa: salud de cuentas,
 * próximos posts, inbox pendiente, mini-métricas 30d, oportunidades nuevas
 * y accesos directos. TODO filtrado por la marca activa (aislamiento).
 *
 * @var PDO $pdo
 */
require_once __DIR__ . '/../includes/ui.php';

$marca = gr_shell_open($pdo, ['active' => 'rrss_marca', 'require_brand' => true]);
if ($marca === false) { return; }

$mid = (int) $marca['id'];
$ahora = date('Y-m-d H:i:s');
$desde30 = date('Y-m-d', strtotime('-30 days')); // fechas relativas en PHP (portabilidad)

// ── Cuentas (salud) ─────────────────────────────────────────────────────────
$st = $pdo->prepare('SELECT * FROM gr_cuentas WHERE marca_id = ? ORDER BY plataforma');
$st->execute([$mid]);
$cuentas = $st->fetchAll(PDO::FETCH_ASSOC);
$followersTotal = 0;
$nExpiradas = 0;
foreach ($cuentas as $c) {
    $followersTotal += (int) $c['followers'];
    if ($c['estado'] === 'expirada') { $nExpiradas++; }
}

// ── Próximos posts programados (5) ──────────────────────────────────────────
$st = $pdo->prepare("SELECT * FROM gr_posts WHERE marca_id = ? AND estado = 'programado' AND scheduled_at >= ?
                     ORDER BY scheduled_at ASC LIMIT 5");
$st->execute([$mid, $ahora]);
$proximos = $st->fetchAll(PDO::FETCH_ASSOC);

// destinos de esos posts (chips de plataforma)
$destinosPorPost = [];
$postIds = array_map(static fn($p) => (int) $p['id'], $proximos);
if ($postIds) {
    $inPosts = implode(',', $postIds);
    foreach ($pdo->query("SELECT d.post_id, c.plataforma FROM gr_post_destinos d
                          JOIN gr_cuentas c ON c.id = d.cuenta_id WHERE d.post_id IN ($inPosts)")->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $destinosPorPost[(int) $r['post_id']][] = (string) $r['plataforma'];
    }
}

// ── Interacciones sin responder (5) ─────────────────────────────────────────
$st = $pdo->prepare("SELECT * FROM gr_interacciones WHERE marca_id = ? AND estado = 'nueva'
                     ORDER BY created_at DESC LIMIT 5");
$st->execute([$mid]);
$pendientes = $st->fetchAll(PDO::FETCH_ASSOC);
$st = $pdo->prepare("SELECT COUNT(*) FROM gr_interacciones WHERE marca_id = ? AND estado = 'nueva'");
$st->execute([$mid]);
$nPendientes = (int) $st->fetchColumn();

// ── Métricas mini 30 días ───────────────────────────────────────────────────
$st = $pdo->prepare('SELECT COALESCE(SUM(m.engagement),0) AS eng, COALESCE(SUM(m.alcance),0) AS alc,
                            COALESCE(SUM(m.impresiones),0) AS imp
                     FROM gr_metricas m JOIN gr_cuentas c ON c.id = m.cuenta_id
                     WHERE c.marca_id = ? AND m.fecha >= ?');
$st->execute([$mid, $desde30]);
$met = $st->fetch(PDO::FETCH_ASSOC) ?: ['eng' => 0, 'alc' => 0, 'imp' => 0];
$st = $pdo->prepare("SELECT COUNT(*) FROM gr_posts WHERE marca_id = ? AND estado IN ('publicado','parcial') AND published_at >= ?");
$st->execute([$mid, $desde30 . ' 00:00:00']);
$posts30 = (int) $st->fetchColumn();

// ── Oportunidades nuevas del radar (3) ──────────────────────────────────────
$st = $pdo->prepare("SELECT * FROM gr_oportunidades WHERE marca_id = ? AND estado = 'nueva'
                     ORDER BY CASE prioridad WHEN 'alta' THEN 0 WHEN 'media' THEN 1 ELSE 2 END, created_at DESC LIMIT 3");
$st->execute([$mid]);
$oportunidades = $st->fetchAll(PDO::FETCH_ASSOC);

$tiposInter = ['comentario' => 'message-circle', 'dm' => 'mail', 'resena' => 'star', 'mencion' => 'at-sign'];
$prioColor = ['alta' => '#dc2626', 'media' => '#d97706', 'baja' => '#64748b'];
?>

<div class="flex justify-end mb-2"><?= gr_guide_button('hub') ?></div>

<!-- Mini-métricas 30 días -->
<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:12px" class="mb-4" id="gr-hub-kpis">
    <?php
    $mini = [
        ['users', 'Followers totales', gr_fmt_num($followersTotal), 'var(--gr-primary)'],
        ['heart-handshake', 'Engagement 30 días', gr_fmt_num((int) $met['eng']), '#e11d48'],
        ['eye', 'Alcance 30 días', gr_fmt_num((int) $met['alc']), '#0891b2'],
        ['send', 'Posts publicados 30 días', (string) $posts30, '#16a34a'],
        ['inbox', 'Sin responder', (string) $nPendientes, $nPendientes > 0 ? '#dc2626' : '#16a34a'],
    ];
    foreach ($mini as [$mi, $ml, $mv, $mc]): ?>
    <div class="rounded-xl border bg-white p-3.5 flex items-center gap-3">
        <span style="width:36px;height:36px;border-radius:10px;background:#f1f5f9;color:<?= $mc ?>;display:inline-flex;align-items:center;justify-content:center;flex:none"><i data-lucide="<?= $mi ?>" style="width:18px;height:18px"></i></span>
        <div style="min-width:0"><div class="text-lg font-bold leading-tight" style="color:#1e293b"><?= s($mv) ?></div>
        <div class="text-xs" style="color:#64748b"><?= s($ml) ?></div></div>
    </div>
    <?php endforeach; ?>
</div>

<!-- Salud de cuentas -->
<div id="gr-hub-salud" class="rounded-2xl border bg-white mb-4 overflow-hidden">
    <div class="flex items-center gap-2 px-4 py-3" style="border-bottom:1px solid #e2e8f0">
        <i data-lucide="plug-zap" style="width:16px;height:16px;color:var(--gr-primary)"></i>
        <span class="font-semibold text-sm" style="color:#1e293b">Salud de cuentas</span>
        <?php if ($nExpiradas > 0): ?>
            <span class="inline-flex items-center gap-1 text-xs rounded-full px-2 py-0.5" style="background:#fef3c7;color:#92400e">
                <i data-lucide="alert-triangle" style="width:12px;height:12px"></i><?= $nExpiradas ?> por reconectar
            </span>
        <?php endif; ?>
        <a href="router.php?view=rrss_cuentas" class="ml-auto text-xs font-medium" style="color:var(--gr-primary)" hx-get="router.php?view=rrss_cuentas" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true">Gestionar cuentas →</a>
    </div>
    <div class="p-4" style="display:grid;grid-template-columns:repeat(auto-fill,minmax(190px,1fr));gap:10px">
        <?php if (!$cuentas): ?>
            <div class="text-sm" style="color:#64748b;grid-column:1/-1">
                Esta marca aún no tiene cuentas conectadas.
                <a href="router.php?view=rrss_cuentas" class="underline" style="color:var(--gr-primary)" hx-get="router.php?view=rrss_cuentas" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true">Conecta la primera</a>.
            </div>
        <?php endif; ?>
        <?php foreach ($cuentas as $c): ?>
        <div class="rounded-xl border p-3 flex items-center gap-2.5">
            <?= gr_avatar($c['avatar_url'] ?? null, (string) ($c['nombre_cuenta'] ?? $c['plataforma']), 34, '#64748b') ?>
            <div style="min-width:0;flex:1">
                <div class="flex items-center gap-1.5"><?= gr_platform_chip((string) $c['plataforma'], (string) $c['estado']) ?></div>
                <div class="text-xs truncate mt-1" style="color:#64748b" title="<?= s($c['handle'] ?? '') ?>"><?= s($c['handle'] ?: ($c['nombre_cuenta'] ?? '')) ?></div>
                <div class="text-xs mt-0.5" style="color:#94a3b8">
                    <?= (int) $c['followers'] > 0 ? gr_fmt_num((int) $c['followers']) . ' followers' : '—' ?>
                </div>
            </div>
            <?= gr_badge((string) $c['estado']) ?>
        </div>
        <?php endforeach; ?>
    </div>
</div>

<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(320px,1fr));gap:16px" class="mb-4" id="gr-hub-posts-inbox">
    <!-- Próximos posts -->
    <div class="rounded-2xl border bg-white overflow-hidden">
        <div class="flex items-center gap-2 px-4 py-3" style="border-bottom:1px solid #e2e8f0">
            <i data-lucide="calendar-clock" style="width:16px;height:16px;color:var(--gr-primary)"></i>
            <span class="font-semibold text-sm" style="color:#1e293b">Próximas publicaciones</span>
            <a href="router.php?view=rrss_calendario" class="ml-auto text-xs font-medium" style="color:var(--gr-primary)" hx-get="router.php?view=rrss_calendario" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true">Calendario →</a>
        </div>
        <div>
            <?php if (!$proximos): ?>
                <div class="p-4 text-sm" style="color:#64748b">Nada programado.
                    <a href="router.php?view=rrss_post_form" class="underline" style="color:var(--gr-primary)" hx-get="router.php?view=rrss_post_form" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true">Crea una publicación</a>.</div>
            <?php endif; ?>
            <?php foreach ($proximos as $p): ?>
            <div class="px-4 py-2.5 flex items-center gap-3" style="border-bottom:1px solid #f1f5f9">
                <div class="text-xs text-center" style="flex:none;color:var(--gr-primary);font-weight:600;min-width:52px">
                    <?= s(date('d/m', strtotime((string) $p['scheduled_at']))) ?><br>
                    <span style="color:#94a3b8;font-weight:400"><?= s(date('H:i', strtotime((string) $p['scheduled_at']))) ?></span>
                </div>
                <div style="min-width:0;flex:1">
                    <div class="text-sm truncate" style="color:#334155"><?= s(mb_substr((string) ($p['texto'] ?? ''), 0, 90)) ?: '(sin texto)' ?></div>
                    <div class="flex items-center gap-1 mt-1">
                        <?php foreach (array_unique($destinosPorPost[(int) $p['id']] ?? []) as $plat): ?>
                            <?= gr_platform_chip($plat) ?>
                        <?php endforeach; ?>
                    </div>
                </div>
                <?= gr_badge((string) $p['estado']) ?>
            </div>
            <?php endforeach; ?>
        </div>
    </div>

    <!-- Inbox pendiente -->
    <div class="rounded-2xl border bg-white overflow-hidden">
        <div class="flex items-center gap-2 px-4 py-3" style="border-bottom:1px solid #e2e8f0">
            <i data-lucide="inbox" style="width:16px;height:16px;color:var(--gr-primary)"></i>
            <span class="font-semibold text-sm" style="color:#1e293b">Sin responder</span>
            <?php if ($nPendientes > 0): ?><span class="text-xs rounded-full px-2 py-0.5" style="background:#fee2e2;color:#b91c1c"><?= $nPendientes ?></span><?php endif; ?>
            <a href="router.php?view=rrss_inbox" class="ml-auto text-xs font-medium" style="color:var(--gr-primary)" hx-get="router.php?view=rrss_inbox" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true">Bandeja →</a>
        </div>
        <div>
            <?php if (!$pendientes): ?>
                <div class="p-4 text-sm" style="color:#16a34a"><i data-lucide="check-circle-2" style="width:14px;height:14px;display:inline-block;vertical-align:-2px"></i> Todo respondido. Buen trabajo.</div>
            <?php endif; ?>
            <?php foreach ($pendientes as $i): ?>
            <a href="router.php?view=rrss_inbox&id=<?= (int) $i['id'] ?>" class="px-4 py-2.5 flex items-start gap-2.5 hover:bg-slate-50" style="border-bottom:1px solid #f1f5f9;display:flex" hx-get="router.php?view=rrss_inbox&id=<?= (int) $i['id'] ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true">
                <span style="flex:none;color:#64748b;margin-top:2px"><i data-lucide="<?= s($tiposInter[$i['tipo']] ?? 'message-circle') ?>" style="width:15px;height:15px"></i></span>
                <div style="min-width:0;flex:1">
                    <div class="flex items-center gap-1.5">
                        <span class="text-xs font-semibold" style="color:#334155"><?= s($i['autor'] ?: 'Anónimo') ?></span>
                        <?= gr_platform_chip((string) $i['plataforma']) ?>
                        <?php if ($i['tipo'] === 'resena' && $i['rating'] !== null): ?>
                            <span class="text-xs" style="color:#d97706"><?= str_repeat('★', (int) $i['rating']) ?></span>
                        <?php endif; ?>
                        <?php if ($i['sentimiento'] === 'negativo'): ?>
                            <span class="text-xs rounded-full px-1.5" style="background:#fee2e2;color:#b91c1c">negativo</span>
                        <?php endif; ?>
                    </div>
                    <div class="text-xs truncate mt-0.5" style="color:#64748b"><?= s(mb_substr((string) ($i['texto'] ?? ''), 0, 90)) ?></div>
                </div>
                <span class="text-xs" style="flex:none;color:#94a3b8"><?= s(gr_time_ago($i['created_at'] ?? null)) ?></span>
            </a>
            <?php endforeach; ?>
        </div>
    </div>
</div>

<!-- Oportunidades del radar -->
<?php if ($oportunidades): ?>
<div class="rounded-2xl border bg-white mb-4 overflow-hidden">
    <div class="flex items-center gap-2 px-4 py-3" style="border-bottom:1px solid #e2e8f0">
        <i data-lucide="radar" style="width:16px;height:16px;color:var(--gr-primary)"></i>
        <span class="font-semibold text-sm" style="color:#1e293b">Oportunidades ahora</span>
        <a href="router.php?view=rrss_radar" class="ml-auto text-xs font-medium" style="color:var(--gr-primary)" hx-get="router.php?view=rrss_radar" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true">Radar completo →</a>
    </div>
    <div class="p-4" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:10px">
        <?php foreach ($oportunidades as $o): ?>
        <div class="rounded-xl border p-3">
            <div class="flex items-center gap-2 mb-1">
                <span class="text-xs font-semibold uppercase" style="color:<?= $prioColor[$o['prioridad']] ?? '#64748b' ?>"><?= s($o['prioridad']) ?></span>
                <span class="text-xs rounded-full px-2 py-0.5" style="background:#f1f5f9;color:#475569"><?= s($o['origen']) ?></span>
            </div>
            <div class="text-sm font-medium" style="color:#1e293b"><?= s($o['titulo']) ?></div>
            <div class="text-xs mt-1" style="color:#64748b"><?= s(mb_substr((string) ($o['descripcion'] ?? ''), 0, 120)) ?></div>
        </div>
        <?php endforeach; ?>
    </div>
</div>
<?php endif; ?>

<!-- Accesos directos grandes -->
<div id="gr-hub-accesos" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:12px" class="mb-4">
    <?php
    $accesos = [
        ['rrss_post_form',  'pen-square',     'Publicar',   'Crear contenido multi-red'],
        ['rrss_calendario', 'calendar-days',  'Calendario', 'Planifica el mes'],
        ['rrss_inbox',      'inbox',          'Bandeja',    $nPendientes > 0 ? $nPendientes . ' sin responder' : 'Comentarios, DMs y reseñas'],
        ['rrss_analitica',  'bar-chart-3',    'Analítica',  'Métricas y evolución'],
    ];
    foreach ($accesos as [$av, $ai, $al, $asub]): ?>
    <a href="router.php?view=<?= s($av) ?>" class="rounded-2xl border bg-white p-4 flex flex-col items-start gap-2 hover:shadow-md" style="transition:box-shadow .15s" hx-get="router.php?view=<?= s($av) ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true">
        <span style="width:42px;height:42px;border-radius:12px;background:linear-gradient(120deg,var(--gr-primary),var(--gr-secondary));color:#fff;display:inline-flex;align-items:center;justify-content:center">
            <i data-lucide="<?= s($ai) ?>" style="width:20px;height:20px"></i>
        </span>
        <span class="font-semibold text-sm" style="color:#1e293b"><?= s($al) ?></span>
        <span class="text-xs" style="color:#64748b"><?= s($asub) ?></span>
    </a>
    <?php endforeach; ?>
</div>

<script data-fragment-script="gr-guide-steps-hub">
window.grGuideSteps = window.grGuideSteps || {};
window.grGuideSteps.hub = [
  { sel: null, title: 'Hub de marca', text: 'Panel de control de la marca activa: salud de cuentas, próximas publicaciones, bandeja sin responder, oportunidades del radar y accesos directos a cada sección. Todo filtrado siempre por esta marca (aislamiento total entre clientes).' },
  { sel: '#gr-hub-kpis', title: 'Métricas de los últimos 30 días', text: 'Followers totales, engagement, alcance, posts publicados e interacciones sin responder en el último mes.' },
  { sel: '#gr-hub-salud', title: 'Salud de cuentas', text: 'Un vistazo rápido a las cuentas conectadas de la marca; si alguna tiene el token caducado, aparece un aviso aquí y en «Gestionar cuentas».' },
  { sel: '#gr-hub-posts-inbox', title: 'Próximas publicaciones y bandeja', text: 'A la izquierda, lo próximo programado en el calendario. A la derecha, las interacciones (comentarios, DMs, reseñas, menciones) que aún no tienen respuesta.' },
  { sel: '#gr-hub-accesos', title: 'Accesos directos', text: 'Atajos a Publicar, Calendario, Bandeja y Analítica: las cuatro tareas más frecuentes del día a día con esta marca.' }
];
</script>
<?= gr_guide_engine_js() ?>
<?php gr_shell_close(); ?>
