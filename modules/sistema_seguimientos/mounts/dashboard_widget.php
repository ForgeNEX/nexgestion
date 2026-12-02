<?php
/**
 * Mount: dashboard.widgets
 * KPI compacto del pipeline en el dashboard del CRM.
 *
 * @var PDO $pdo (proporcionado por el host)
 */
require_once __DIR__ . '/../views/_helpers.php';

$total = 0; $kanban = 0; $followup = 0; $clients = 0; $overdue = 0;
try {
    $total    = (int)$pdo->query("SELECT COUNT(*) FROM mod_gpc_prospects")->fetchColumn();
    $kanban   = (int)$pdo->query("SELECT COUNT(*) FROM mod_gpc_prospects WHERE section = 'KANBAN'")->fetchColumn();
    $followup = (int)$pdo->query("SELECT COUNT(*) FROM mod_gpc_prospects WHERE section = 'FOLLOWUP'")->fetchColumn();
    $clients  = (int)$pdo->query("SELECT COUNT(*) FROM mod_gpc_clients")->fetchColumn();
    $overdue  = (int)$pdo->query("SELECT COUNT(*) FROM mod_gpc_prospects WHERE next_action_date < date('now')")->fetchColumn();
} catch (Throwable $e) {}
?>
<div data-module-root="gestion_prospectos_clientes" class="bg-surface rounded-lg border border-secondary/15 p-4">
    <div class="flex items-center justify-between">
        <p class="text-[10px] label-mono text-secondary uppercase tracking-widest">Prospectos &amp; Clientes</p>
        <a href="router.php?view=gpc_dashboard"
           hx-get="router.php?view=gpc_dashboard" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
           class="text-[11px] text-tertiary hover:underline">ver dashboard →</a>
    </div>
    <div class="grid grid-cols-5 gap-2 mt-3">
        <?php foreach ([
            ['total',   'Total',     $total,    'users',         'tertiary'],
            ['kanban',  'Kanban',    $kanban,   'columns-3',     'indigo'],
            ['follow',  'Seguim.',   $followup, 'history',       'amber'],
            ['clients', 'Clientes',  $clients,  'briefcase',     'emerald'],
            ['overdue', 'Vencidos',  $overdue,  'alert-triangle','rose'],
        ] as [$k, $label, $value, $icon, $color]):
            $pal = gpc_color_palette($color); ?>
            <div class="text-center">
                <span class="inline-flex w-7 h-7 mx-auto rounded-md <?php echo $pal['chip']; ?> items-center justify-center">
                    <i data-lucide="<?php echo s($icon); ?>" class="w-3.5 h-3.5"></i>
                </span>
                <p class="text-lg font-display font-bold text-primary mt-1 leading-none"><?php echo (int)$value; ?></p>
                <p class="text-[10px] text-secondary"><?php echo s($label); ?></p>
            </div>
        <?php endforeach; ?>
    </div>
</div>
