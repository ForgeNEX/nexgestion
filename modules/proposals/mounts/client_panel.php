<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// modules/proposals/mounts/client_panel.php
/** @var PDO $pdo */
/** @var int $clientId (proveído dinámicamente por la vista de clientes del CRM) */

if (!isset($clientId)) {
    return;
}

$stmt = $pdo->prepare("SELECT * FROM proposals WHERE user_id = ? ORDER BY sent_at DESC");
$stmt->execute([$clientId]);
$proposals = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>

<div class="space-y-4">
    <div class="flex justify-between items-center mb-4 border-b border-secondary/10 pb-2">
        <h3 class="text-sm font-bold text-primary uppercase tracking-wider">Historial de Presupuestos</h3>
        <button hx-get="router.php?view=proposals_create&user_id=<?= $clientId ?>" hx-target="#main-content" hx-push-url="admin.php?view=proposals_create&user_id=<?= $clientId ?>" class="text-xs bg-tertiary text-on_primary px-3 py-1.5 rounded font-bold hover:opacity-90 transition">
            + Nuevo Presupuesto
        </button>
    </div>

    <?php if (empty($proposals)): ?>
        <p class="text-xs text-secondary italic font-mono p-4 bg-surface rounded border border-secondary/20">No se han enviado propuestas a este cliente.</p>
    <?php else: ?>
        <div class="divide-y divide-secondary/10 border border-secondary/20 rounded bg-surface">
            <?php foreach ($proposals as $p): ?>
                <?php 
                    $color = match($p['status']) {
                        'accepted' => 'text-green-600 bg-green-100',
                        'rejected' => 'text-red-600 bg-red-100',
                        default => 'text-blue-600 bg-blue-100'
                    };
                ?>
                <div class="p-3 flex justify-between items-center hover:bg-neutral/50 transition">
                    <div>
                        <div class="font-bold text-sm text-primary"><?= htmlspecialchars($p['subject']) ?></div>
                        <div class="text-[10px] text-secondary font-mono mt-1">
                            <?= htmlspecialchars($p['proposal_id']) ?> • <?= date('d/m/Y', strtotime($p['sent_at'])) ?>
                        </div>
                    </div>
                    <div class="text-right">
                        <div class="font-bold text-sm font-mono text-primary"><?= number_format((float)$p['total_amount'], 2, ',', '.') ?> €</div>
                        <div class="text-[9px] uppercase font-bold px-2 py-0.5 rounded mt-1 inline-block <?= $color ?>">
                            <?= htmlspecialchars($p['status']) ?>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>
