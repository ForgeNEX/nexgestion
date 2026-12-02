<?php
/** @var PDO $pdo */
$flash = isset($module_action_result) && is_array($module_action_result) ? $module_action_result : null;

$courses = [];
try {
    // Unimos con la tabla users para obtener el nombre del autor
    $stmt = $pdo->query('SELECT c.id, c.title, c.description, c.price, c.created_at, u.name AS author_name FROM mod_elearning_courses c LEFT JOIN users u ON u.id = c.author_id ORDER BY c.id DESC LIMIT 100');
    $courses = $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
} catch (Throwable $e) {
    $courses = [];
}
?>
<?php
    $moduleHeroKey = 'default';
    $moduleHeroTitle = 'Cursos';
    $moduleHeroDescription = 'Gestión operativa de Cursos.';
    $moduleHeroActionsHtml = '';
    include __DIR__ . '/../../../views/partials/module_hero.php';
?>
<div class="space-y-5">

    <?php if ($flash && ($flash['ok'] ?? false)): ?>
        <div class="bg-emerald-500/10 border border-emerald-500/30 rounded-md px-4 py-3 label-mono text-[10px] text-emerald-700"><?php echo s((string) ($flash['message'] ?? 'OK')); ?></div>
    <?php elseif ($flash && ($flash['error'] ?? '') !== ''): ?>
        <div class="bg-red-500/10 border border-red-500/30 rounded-md px-4 py-3 label-mono text-[10px] text-red-700"><?php echo s((string) ($flash['error'] ?? 'Error')); ?></div>
    <?php endif; ?>

    <section class="bg-surface rounded-lg border border-secondary/10 p-5 space-y-3">
        <h3 class="font-display font-bold text-primary uppercase">Publicar nuevo curso</h3>
        <form hx-post="router.php?view=elearning_panel&action=create_course" hx-target="#main-content" class="grid grid-cols-1 md:grid-cols-2 gap-3">
            <input type="text" name="title" required maxlength="190" placeholder="Título del curso" class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20">
            <input type="number" step="0.01" name="price" min="0" placeholder="Precio (€) - Opcional" class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20">
            <textarea name="description" rows="3" placeholder="Descripción del curso..." class="md:col-span-2 w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20"></textarea>
            <div class="md:col-span-2 flex justify-end">
                <button type="submit" class="px-4 py-2 rounded-md bg-tertiary text-white label-mono text-[10px]">Guardar curso</button>
            </div>
        </form>
    </section>

    <section class="bg-surface rounded-lg border border-secondary/10 p-5 space-y-3">
        <h3 class="font-display font-bold text-primary uppercase">Catálogo de Cursos</h3>
        <?php if (empty($courses)): ?>
            <p class="label-mono text-[10px] text-secondary">No hay cursos publicados todavía.</p>
        <?php else: ?>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <?php foreach ($courses as $c): ?>
                    <article class="rounded-md border border-secondary/15 bg-neutral/30 px-4 py-3 flex flex-col justify-between gap-3">
                        <div>
                            <div class="flex justify-between items-start">
                                <p class="font-semibold text-primary text-lg"><?php echo s((string) ($c['title'] ?? '')); ?></p>
                                <span class="bg-tertiary/10 text-tertiary font-bold px-2 py-1 rounded text-xs">
                                    <?php echo (floatval($c['price']) > 0) ? s((string)$c['price']) . ' €' : 'GRATIS'; ?>
                                </span>
                            </div>
                            <p class="label-mono text-[10px] text-secondary mt-1">Autor: <?php echo !empty($c['author_name']) ? s((string) $c['author_name']) : 'Desconocido'; ?> · <?php echo s((string) ($c['created_at'] ?? '')); ?></p>
                            <?php if (!empty($c['description'])): ?><p class="text-sm text-primary mt-2"><?php echo s((string) $c['description']); ?></p><?php endif; ?>
                        </div>
                        <form hx-post="router.php?view=elearning_panel&action=delete_course" hx-target="#main-content" hx-confirm="¿Seguro que deseas eliminar este curso?">
                            <input type="hidden" name="id" value="<?php echo (int) ($c['id'] ?? 0); ?>">
                            <button type="submit" class="px-3 py-1 rounded-xs border border-red-500/30 text-red-700 label-mono text-[9px] w-full text-center hover:bg-red-500/10">Eliminar Curso</button>
                        </form>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>
</div>
