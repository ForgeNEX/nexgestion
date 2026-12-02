<?php
/** @var PDO $pdo */
require_once __DIR__ . '/_helpers.php';
gpc_guard_view($pdo, 'gpc_team');
$flash = isset($module_action_result) && is_array($module_action_result) ? $module_action_result : null;

// Usuarios con asignaciones
$users = [];
try {
    $users = $pdo->query("SELECT DISTINCT u.id, u.name, u.email
                          FROM users u INNER JOIN mod_gpc_assignments a ON a.user_id = u.id
                          ORDER BY u.name ASC")->fetchAll(PDO::FETCH_ASSOC) ?: [];
    // Si no hay asignaciones, mostrar todos los usuarios del sistema
    if (!$users) {
        $users = $pdo->query("SELECT id, name, email FROM users ORDER BY name LIMIT 50")->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }
} catch (Throwable $e) {}

// Para cada usuario, calcular métricas
$metrics = [];
foreach ($users as $u) {
    $uid = (int)$u['id'];
    $row = ['user' => $u, 'active' => 0, 'hot' => 0, 'warm' => 0, 'cold' => 0, 'converted_30d' => 0, 'breaches' => 0, 'pipeline_value' => 0, 'avg_response_h' => null];
    try {
        $st = $pdo->prepare("SELECT p.id, p.section, p.lead_score, p.sector_id, p.last_contact_at, p.created_at, p.estimated_amount
                             FROM mod_gpc_prospects p INNER JOIN mod_gpc_assignments a ON a.prospect_id = p.id
                             WHERE a.user_id = ?");
        $st->execute([$uid]);
        $responseHours = [];
        foreach (($st->fetchAll(PDO::FETCH_ASSOC) ?: []) as $p) {
            if (in_array($p['section'], ['PROSPECTS','KANBAN','FOLLOWUP'], true)) {
                $row['active']++;
                $score = (string)($p['lead_score'] ?? 'cold');
                if (isset($row[$score])) $row[$score]++;
                $row['pipeline_value'] += gpc_prospect_amount($pdo, $p);
                // SLA
                $sla = gpc_sla_status($pdo, $p);
                if ($sla['status'] === 'breach') $row['breaches']++;
                if ($sla['status'] !== 'none') $responseHours[] = $sla['hours_elapsed'];
            }
        }
        $row['avg_response_h'] = $responseHours ? round(array_sum($responseHours) / count($responseHours), 1) : null;

        // Conversiones últimos 30d (eventos converted + created_by = user)
        $stC = $pdo->prepare("SELECT COUNT(DISTINCT prospect_id) FROM mod_gpc_history
                              WHERE event_type = 'converted' AND created_by = ? AND created_at >= datetime('now','-30 days')");
        $stC->execute([$uid]);
        $row['converted_30d'] = (int)$stC->fetchColumn();
    } catch (Throwable $e) {}
    $metrics[] = $row;
}

// Ordenar por pipeline value descendente
usort($metrics, fn($a, $b) => ($b['pipeline_value'] ?? 0) <=> ($a['pipeline_value'] ?? 0));

$me = (int)($_SESSION['user_id'] ?? 0);
?>
<div data-module-root="gestion_prospectos_clientes" class="space-y-5">
    <?php echo gpc_render_module_header('gpc_team', 'Mi equipo',
        count($metrics) . ' miembros con prospectos asignados',
        $flash); ?>

    <section class="bg-surface rounded-lg border border-secondary/15 overflow-hidden">
        <table class="w-full text-[12px]">
            <thead class="bg-neutral/60 text-[10px] label-mono text-secondary uppercase">
                <tr>
                    <th class="text-left px-3 py-2">Usuario</th>
                    <th class="text-right px-3 py-2">Activos</th>
                    <th class="text-right px-3 py-2">Distribución</th>
                    <th class="text-right px-3 py-2">Pipeline</th>
                    <th class="text-right px-3 py-2">SLA breach</th>
                    <th class="text-right px-3 py-2">Resp. media</th>
                    <th class="text-right px-3 py-2">Conv. 30d</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-secondary/10">
                <?php if (!$metrics): ?>
                    <tr><td colspan="7" class="px-3 py-6 text-center text-secondary">Sin equipo configurado. Asigna responsables desde la ficha de un prospecto.</td></tr>
                <?php endif; ?>
                <?php foreach ($metrics as $m): $u = $m['user']; $uid = (int)$u['id']; ?>
                    <tr class="hover:bg-neutral/30 <?php echo $uid === $me ? 'bg-tertiary/5' : ''; ?>">
                        <td class="px-3 py-2">
                            <div class="flex items-center gap-2">
                                <?php echo gpc_render_avatar($uid, (string)$u['name'], 'md'); ?>
                                <div>
                                    <p class="font-semibold text-primary"><?php echo s((string)$u['name']); ?>
                                        <?php if ($uid === $me): ?><span class="text-[9px] text-tertiary font-mono">(tú)</span><?php endif; ?>
                                    </p>
                                    <?php if (!empty($u['email'])): ?><p class="text-[10px] text-secondary"><?php echo s((string)$u['email']); ?></p><?php endif; ?>
                                </div>
                            </div>
                        </td>
                        <td class="px-3 py-2 text-right font-bold"><?php echo (int)$m['active']; ?></td>
                        <td class="px-3 py-2 text-right">
                            <div class="inline-flex items-center gap-0.5 text-[10px]">
                                <?php $tot = max(1, $m['hot'] + $m['warm'] + $m['cold']); ?>
                                <span data-ds-component="badge" data-ds-accent="danger" data-ds-accent-role="badge"
                                      class="<?php echo s(ui_badge_classes('danger', 'soft', 'xs')); ?>" aria-label="Calientes: <?php echo (int)$m['hot']; ?>"><?php echo (int)$m['hot']; ?></span>
                                <span data-ds-component="badge" data-ds-accent="warning" data-ds-accent-role="badge"
                                      class="<?php echo s(ui_badge_classes('warning', 'soft', 'xs')); ?>" aria-label="Templados: <?php echo (int)$m['warm']; ?>"><?php echo (int)$m['warm']; ?></span>
                                <span data-ds-component="badge" data-ds-accent="neutral" data-ds-accent-role="badge"
                                      class="<?php echo s(ui_badge_classes('neutral', 'soft', 'xs')); ?>" aria-label="Fríos: <?php echo (int)$m['cold']; ?>"><?php echo (int)$m['cold']; ?></span>
                            </div>
                        </td>
                        <td class="px-3 py-2 text-right font-bold text-primary"><?php echo number_format($m['pipeline_value'], 0); ?> €</td>
                        <td class="px-3 py-2 text-right">
                            <?php if ($m['breaches'] > 0): ?>
                                <span data-ds-component="badge" data-ds-accent="danger" data-ds-accent-role="badge"
                                      class="<?php echo s(ui_badge_classes('danger', 'soft', 'xs')); ?>" aria-label="Incumplimientos SLA: <?php echo (int)$m['breaches']; ?>"><?php echo (int)$m['breaches']; ?></span>
                            <?php else: ?>
                                <span data-ds-accent="success" data-ds-accent-role="text" class="font-semibold text-[var(--ds-accent-text,var(--ds-semantic-text-default,#344054))]" role="status" aria-label="Sin incumplimientos SLA" title="Sin incumplimientos SLA">✓</span>
                            <?php endif; ?>
                        </td>
                        <td class="px-3 py-2 text-right text-secondary">
                            <?php echo $m['avg_response_h'] !== null ? $m['avg_response_h'] . 'h' : '—'; ?>
                        </td>
                        <td class="px-3 py-2 text-right">
                            <?php if ($m['converted_30d'] > 0): ?>
                                <span data-ds-component="badge" data-ds-accent="success" data-ds-accent-role="badge"
                                      class="<?php echo s(ui_badge_classes('success', 'soft', 'xs')); ?>" aria-label="Conversiones en los últimos 30 días: <?php echo (int)$m['converted_30d']; ?>"><?php echo (int)$m['converted_30d']; ?></span>
                            <?php else: ?>
                                <span class="text-secondary">0</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </section>

    <section data-ds-accent="info" class="rounded-lg border border-[var(--ds-accent-border,var(--ds-semantic-border-subtle,#D0D5DD))] bg-[var(--ds-accent-surface,var(--ds-semantic-surface-sunken,#F2F4F7))] p-3 text-[11px] text-[var(--ds-accent,var(--ds-semantic-status-info,#175CD3))]">
        <strong>Cómo se calcula:</strong>
        Activos = prospectos asignados en sección PROSPECTS/KANBAN/FOLLOWUP ·
        Distribución = lead_score (hot/warm/cold) ·
        Pipeline = suma de monto estimado (productos asignados o estimated_amount) ·
        SLA breach = prospectos por encima del 100% del tiempo SLA ·
        Resp. media = horas medias desde el último contacto (pivote del SLA) ·
        Conv. 30d = prospectos que el usuario marcó como convertidos en los últimos 30 días.
    </section>
</div>
<?php echo gpc_enter_to_next_script(); ?>
