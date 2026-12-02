<?php
// mount client.profile.panels — marcas del cliente en su ficha 360.
// El core provee $client_id (o $client['id']) en el scope del mount.
require_once dirname(__DIR__) . '/includes/helpers.php';

$grCid = (int) ($client_id ?? ($client['id'] ?? 0));
$grMarcas = [];
try {
    global $pdo;
    if ($pdo instanceof PDO && $grCid > 0) {
        $st = $pdo->prepare('SELECT m.*,
                (SELECT COUNT(*) FROM gr_cuentas c WHERE c.marca_id = m.id AND c.estado = \'conectada\') AS n_ok,
                (SELECT COUNT(*) FROM gr_cuentas c WHERE c.marca_id = m.id AND c.estado = \'expirada\') AS n_exp
            FROM gr_marcas m WHERE m.client_id = ? ORDER BY m.nombre');
        $st->execute([$grCid]);
        $grMarcas = $st->fetchAll(PDO::FETCH_ASSOC);
    }
} catch (Throwable $e) { /* sin instalar */ }
?>
<div data-module-root="gestor_rrss" class="rounded-xl border bg-white p-4">
    <h3 class="text-sm font-semibold mb-3 flex items-center gap-2" style="color:#1e293b">
        <i data-lucide="share-2" style="width:16px;height:16px;color:#4f46e5"></i>Redes Sociales
    </h3>
    <?php if (!$grMarcas): ?>
        <p class="text-sm" style="color:#64748b">Este cliente aún no tiene marcas en el ecosistema.</p>
        <a href="router.php?view=rrss_marca_form" class="inline-flex items-center gap-1 mt-2 text-xs" style="color:#4f46e5" hx-get="router.php?view=rrss_marca_form" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true">
            <i data-lucide="plus" style="width:13px;height:13px"></i>Crear marca</a>
    <?php else: foreach ($grMarcas as $m): ?>
        <div class="flex items-center gap-3 py-2" style="border-bottom:1px solid #f1f5f9">
            <?= gr_avatar($m['logo_url'] ?? null, (string) $m['nombre'], 32, (string) $m['color_primario']) ?>
            <div style="min-width:0;flex:1">
                <div class="text-sm font-medium" style="color:#1e293b"><?= s($m['nombre']) ?></div>
                <div class="text-xs" style="color:#64748b"><?= (int) $m['n_ok'] ?> cuentas conectadas<?= (int) $m['n_exp'] > 0 ? ' · ' . (int) $m['n_exp'] . ' expiradas ⚠️' : '' ?></div>
            </div>
            <a href="router.php?view=rrss_panel" class="text-xs" style="color:#4f46e5" hx-get="router.php?view=rrss_panel" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true">Gestionar</a>
        </div>
    <?php endforeach; endif; ?>
</div>
