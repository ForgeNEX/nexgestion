<?php
/**
 * mount client.profile.panels (tab_id="whatsapp") — mini-resumen de WhatsApp
 * en la ficha 360 del cliente. El core provee $pdo y el id del cliente bajo
 * algún nombre de variable (varía según el core real); somos defensivos con
 * varios candidatos habituales.
 */

if (!isset($pdo) || !($pdo instanceof PDO)) { return; }

require_once __DIR__ . '/../includes/helpers.php';

$waClienteId = (int) ($client_id ?? $cliente_id ?? ($client['id'] ?? null) ?? ($cliente['id'] ?? null) ?? 0);
if ($waClienteId <= 0) { return; }

$waConversaciones = [];
$waContactoId = 0;
try {
    $stC = $pdo->prepare('SELECT id FROM wa_contactos WHERE cliente_id = :c LIMIT 1');
    $stC->execute(['c' => $waClienteId]);
    $waContactoId = (int) $stC->fetchColumn();

    if ($waContactoId > 0) {
        $stConv = $pdo->prepare('SELECT id, estado, agente_id, ultimo_mensaje_en,
                (SELECT COUNT(*) FROM wa_mensajes m WHERE m.conversacion_id = wa_conversaciones.id) AS n_mensajes
            FROM wa_conversaciones
            WHERE contacto_id = :c
            ORDER BY ultimo_mensaje_en DESC, id DESC
            LIMIT 3');
        $stConv->execute(['c' => $waContactoId]);
        $waConversaciones = $stConv->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }
} catch (Throwable $e) {
    $waConversaciones = [];
}

$waEstados = ['abierta' => 'Abierta', 'pendiente' => 'Pendiente', 'resuelta' => 'Resuelta'];
?>
<div data-module-root="whatsapp" class="rounded-xl border bg-white p-4">
    <h3 class="text-sm font-semibold mb-3 flex items-center gap-2" style="color:#1e293b">
        <i data-lucide="message-circle" style="width:16px;height:16px;color:#25D366"></i>WhatsApp
    </h3>
    <?php if (!$waConversaciones): ?>
        <p class="text-sm mb-3" style="color:#64748b">Sin conversaciones de WhatsApp.</p>
        <a href="router.php?view=wa_inbox&amp;nuevo_chat=1&amp;cliente_id=<?= $waClienteId ?>"
           hx-get="router.php?view=wa_inbox&amp;nuevo_chat=1&amp;cliente_id=<?= $waClienteId ?>"
           hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
           class="inline-flex items-center gap-1 text-xs font-medium" style="color:#128C7E">
            <i data-lucide="plus" style="width:13px;height:13px"></i>Iniciar chat de WhatsApp
        </a>
    <?php else: ?>
        <div style="display:flex;flex-direction:column;gap:8px">
            <?php foreach ($waConversaciones as $c): ?>
                <div style="display:flex;align-items:center;justify-content:space-between;gap:8px;border-bottom:1px solid #f1f5f9;padding-bottom:6px">
                    <div style="min-width:0">
                        <div class="text-sm" style="color:#1e293b">
                            <?= htmlspecialchars($waEstados[$c['estado']] ?? $c['estado'], ENT_QUOTES, 'UTF-8') ?>
                            · <?= (int) $c['n_mensajes'] ?> mensajes
                        </div>
                        <div class="text-xs" style="color:#64748b">
                            <?= $c['ultimo_mensaje_en'] ? htmlspecialchars(wa_fecha_relativa($c['ultimo_mensaje_en']), ENT_QUOTES, 'UTF-8') : '—' ?>
                            <?= $c['agente_id'] ? ' · agente #' . (int) $c['agente_id'] : '' ?>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
        <a href="router.php?view=wa_inbox&amp;contacto_id=<?= $waContactoId ?>"
           hx-get="router.php?view=wa_inbox&amp;contacto_id=<?= $waContactoId ?>"
           hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
           class="inline-flex items-center gap-1 mt-3 text-xs font-medium" style="color:#128C7E">
            <i data-lucide="message-circle" style="width:13px;height:13px"></i>Abrir chat
        </a>
    <?php endif; ?>
</div>
