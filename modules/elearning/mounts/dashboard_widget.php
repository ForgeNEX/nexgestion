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
<a href="router.php?view=elearning_panel" hx-get="router.php?view=elearning_panel" hx-target="#main-content" class="block rounded-md border border-secondary/15 bg-surface px-4 py-3 transition hover:border-tertiary/30 hover:bg-neutral/20">
    <p class="label-mono text-[10px] text-secondary uppercase tracking-[0.16em]">E-Learning</p>
    <p class="text-3xl font-display font-bold text-primary mt-1"><?php echo $count; ?></p>
    <p class="label-mono text-[10px] text-secondary mt-1">Cursos activos</p>
</a>
