<?php
/** @var PDO $pdo */
$stats = [
    'pets' => 0,
    'historial' => 0,
    'agenda' => 0,
    'alerts' => 0,
];

try {
    $st1 = $pdo->query('SELECT COUNT(*) FROM mod_clientes_peludos_pets');
    $stats['pets'] = (int) ($st1 ? $st1->fetchColumn() : 0);

    $st2 = $pdo->query('SELECT COUNT(*) FROM mod_clientes_peludos_historial');
    $stats['historial'] = (int) ($st2 ? $st2->fetchColumn() : 0);

    $st3 = $pdo->query('SELECT COUNT(*) FROM mod_clientes_peludos_agenda');
    $stats['agenda'] = (int) ($st3 ? $st3->fetchColumn() : 0);

    $st4 = $pdo->query("SELECT COUNT(*) FROM mod_clientes_peludos_pets WHERE medical_alert IS NOT NULL AND TRIM(medical_alert) <> ''");
    $stats['alerts'] = (int) ($st4 ? $st4->fetchColumn() : 0);
} catch (Throwable $e) {
}
?>
<div data-module-root="clientes_peludos_admin" class="space-y-4">
    <div>
        <p class="label-mono text-secondary mb-1">Módulo externo</p>
        <h2 class="text-3xl font-display font-bold tracking-tight text-primary">Clientes Peludos · Admin</h2>
    </div>

    <section class="bg-surface rounded-lg border border-secondary/10 p-5 grid grid-cols-1 md:grid-cols-2 xl:grid-cols-4 gap-3">
        <article class="rounded-md border border-secondary/15 p-3">
            <p class="label-mono text-[10px] text-secondary">Expedientes</p>
            <p class="text-2xl font-display font-bold text-primary mt-1"><?php echo $stats['pets']; ?></p>
        </article>
        <article class="rounded-md border border-secondary/15 p-3">
            <p class="label-mono text-[10px] text-secondary">Entradas historial</p>
            <p class="text-2xl font-display font-bold text-primary mt-1"><?php echo $stats['historial']; ?></p>
        </article>
        <article class="rounded-md border border-secondary/15 p-3">
            <p class="label-mono text-[10px] text-secondary">Eventos agenda</p>
            <p class="text-2xl font-display font-bold text-primary mt-1"><?php echo $stats['agenda']; ?></p>
        </article>
        <article class="rounded-md border border-secondary/15 p-3">
            <p class="label-mono text-[10px] text-secondary">Alertas médicas</p>
            <p class="text-2xl font-display font-bold text-primary mt-1"><?php echo $stats['alerts']; ?></p>
        </article>
    </section>

    <section class="bg-surface rounded-lg border border-secondary/10 p-5 space-y-2">
        <p class="label-mono text-[10px] text-secondary">Integraciones activas</p>
        <p class="text-sm text-primary">`sidebar.main`, `dashboard.widgets`, `client.profile.panels`, `calendar.providers`, `ai.context.customer`, Medios (`core_media`).</p>
        <p class="text-sm text-secondary">Esta vista sirve como estado funcional del módulo, sin tocar estilos globales del CRM.</p>
    </section>
</div>
