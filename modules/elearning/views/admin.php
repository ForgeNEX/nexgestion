<?php
/** @var PDO $pdo */
$count = 0;
try {
    $stmt = $pdo->query('SELECT COUNT(*) FROM mod_elearning_courses');
    $count = (int) ($stmt ? $stmt->fetchColumn() : 0);
} catch (Throwable $e) {
    $count = 0;
}
?>
<div class="space-y-4">
    <div>
        <p class="label-mono text-secondary mb-1">Configuración</p>
        <h2 class="text-3xl font-display font-bold tracking-tight text-primary">E-Learning · Admin</h2>
    </div>
    <section class="bg-surface rounded-lg border border-secondary/10 p-5">
        <p class="label-mono text-[10px] text-secondary">Estadísticas globales del módulo de formación.</p>
        <p class="text-xl font-display font-bold text-primary mt-2">Total de cursos en plataforma: <?php echo $count; ?></p>
    </section>
</div>