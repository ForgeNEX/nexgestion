<?php
/**
 * @var array<string,mixed>|null $notePreview
 */

$note = is_array($notePreview ?? null) ? $notePreview : [];
$title = (string) ($note['title'] ?? 'Sin título');
$content = (string) ($note['content'] ?? 'Sin contenido.');
$category = trim((string) ($note['category'] ?? 'General'));
$createdAt = (string) ($note['created_at'] ?? '');
$updatedAt = (string) ($note['updated_at'] ?? '');
$creator = (string) ($note['creator_name'] ?? 'Sistema');
$detailUrl = 'router.php?view=notas&editar=' . (int) ($note['id'] ?? 0) . '&editar_tipo=core';

$isHexColor = preg_match('/^#[0-9a-fA-F]{6}$/', $category) === 1;
$cardStyle = '';
$cardClass = 'bg-neutral/20 border-secondary/15';
$categoryLabel = $isHexColor ? 'General' : ($category !== '' ? $category : 'General');
$isDark = false;
if ($isHexColor) {
    $cardStyle = 'background-color:' . $category . ';border-color:' . $category . ';';
    $hex = substr($category, 1);
    $r = hexdec(substr($hex, 0, 2));
    $g = hexdec(substr($hex, 2, 2));
    $b = hexdec(substr($hex, 4, 2));
    $isDark = ((0.299 * $r) + (0.587 * $g) + (0.114 * $b)) < 150;
}
$titleClass = $isDark ? 'text-white' : 'text-primary';
$metaClass = $isDark ? 'text-white/85' : 'text-secondary';
$bodyClass = $isDark ? 'text-white' : 'text-primary';

$safeContentRaw = html_entity_decode($content, ENT_QUOTES | ENT_HTML5, 'UTF-8');
$safeContent = strip_tags($safeContentRaw, '<p><br><strong><b><em><i><u><s><code><pre><ul><ol><li><blockquote><h1><h2><h3><h4><h5><h6><hr>');
?>

<article class="space-y-4">
    <section class="rounded-[24px] border border-secondary/15 bg-[linear-gradient(135deg,rgba(59,130,246,.08),rgba(255,255,255,.98))] p-5 shadow-xs">
        <div class="flex items-start justify-between gap-3">
            <div class="min-w-0">
                <p class="label-mono text-[10px] uppercase tracking-[0.18em] text-secondary">Nota</p>
                <h4 class="mt-2 text-3xl font-display font-bold text-primary leading-tight"><?php echo s($title); ?></h4>
                <div class="mt-3 flex flex-wrap gap-2">
                    <span class="<?php echo ui_badge_classes('info', 'soft', 'md', true); ?>"><?php echo s($categoryLabel); ?></span>
                    <span class="inline-flex items-center rounded-full px-3 py-1 text-[11px] <?php echo ui_badge_skin_classes('neutral'); ?>"><?php echo s($creator !== '' ? $creator : 'Sistema'); ?></span>
                </div>
            </div>
            <div class="rounded-[20px] bg-primary text-white px-4 py-3 text-right shadow-xs">
                <p class="label-mono text-[10px] uppercase tracking-[0.16em] text-white/70">Actualizada</p>
                <p class="mt-1 text-sm font-semibold"><?php echo s($updatedAt !== '' ? $updatedAt : 'Sin fecha'); ?></p>
            </div>
        </div>
    </section>

    <section style="<?php echo s($cardStyle); ?>" class="rounded-[20px] border p-4 shadow-xs <?php echo s($cardClass); ?>">
        <p class="label-mono text-[10px] <?php echo s($metaClass); ?> mb-3">Contenido</p>
        <div class="text-sm leading-relaxed whitespace-pre-wrap break-words [overflow-wrap:anywhere] overflow-x-hidden <?php echo s($bodyClass); ?>"><?php echo $safeContent !== '' ? $safeContent : s('Sin contenido.'); ?></div>
    </section>

    <section class="grid grid-cols-1 md:grid-cols-2 gap-3">
        <div class="rounded-[18px] border border-secondary/15 bg-surface p-4">
            <p class="label-mono text-[10px] text-secondary">Creada</p>
            <p class="mt-2 text-sm text-primary"><?php echo s($createdAt !== '' ? $createdAt : 'Sin fecha'); ?></p>
        </div>
        <div class="rounded-[18px] border border-secondary/15 bg-surface p-4">
            <p class="label-mono text-[10px] text-secondary">Autor</p>
            <p class="mt-2 text-sm text-primary"><?php echo s($creator !== '' ? $creator : 'Sistema'); ?></p>
        </div>
    </section>

    <div class="flex justify-end">
        <button
            type="button"
            hx-get="<?php echo s($detailUrl); ?>"
            hx-target="#main-content"
            class="<?php echo ui_button_classes('primary', 'md'); ?>"
        >Abrir en notas</button>
    </div>
</article>
