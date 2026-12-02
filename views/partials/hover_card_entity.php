<?php
$hcTitle = trim((string) ($hoverCard['title'] ?? ''));
$hcSubtitle = trim((string) ($hoverCard['subtitle'] ?? ''));
$hcEmail = trim((string) ($hoverCard['email'] ?? ''));
$hcPhone = trim((string) ($hoverCard['phone'] ?? ''));
$hcMeta = is_array($hoverCard['meta'] ?? null) ? $hoverCard['meta'] : [];
$hcCreatedAt = trim((string) ($hoverCard['created_at'] ?? ''));
$hcRatingKey = trim((string) ($hoverCard['rating_key'] ?? ''));
$hcRatingValue = max(0, min(5, (int) ($hoverCard['rating_value'] ?? 0)));
$hcOpenUrl = trim((string) ($hoverCard['open_url'] ?? ''));
$hcOpenLabel = trim((string) ($hoverCard['open_label'] ?? 'Abrir ficha'));
?>
<div class="core-pines-hover-card-content">
    <div class="core-pines-hover-card-head">
        <div>
            <div class="core-pines-hover-card-title"><?php echo s($hcTitle !== '' ? $hcTitle : 'Sin nombre'); ?></div>
            <?php if ($hcSubtitle !== ''): ?>
                <div class="core-pines-hover-card-subtitle"><?php echo s($hcSubtitle); ?></div>
            <?php endif; ?>
        </div>
        <?php if ($hcRatingKey !== ''): ?>
            <div
                class="flex items-center gap-0.5"
                data-pines-rating-group="1"
                data-rating-value="<?php echo $hcRatingValue; ?>"
                data-hover-rating-key="<?php echo s($hcRatingKey); ?>"
                data-hover-entity-type="<?php echo s((string) ($hoverCard['entity_type'] ?? '')); ?>"
                data-hover-entity-id="<?php echo (int) ($hoverCard['entity_id'] ?? 0); ?>"
                data-rating-entity-type="<?php echo s((string) ($hoverCard['entity_type'] ?? '')); ?>"
                data-rating-entity-id="<?php echo (int) ($hoverCard['entity_id'] ?? 0); ?>"
            >
                <?php for ($i = 1; $i <= 5; $i++): ?>
                    <button type="button" <?php echo ui_selected_attribute((int) $hcRatingValue >= $i, 'pressed'); ?> class="w-4 h-4 transition-colors" data-star-value="<?php echo $i; ?>" title="Valoración <?php echo $i; ?>">
                        <svg viewBox="0 0 20 20" fill="currentColor"><path d="M9.049 2.927c.3-.921 1.603-.921 1.902 0l1.07 3.292a1 1 0 00.95.69h3.462c.969 0 1.371 1.24.588 1.81l-2.8 2.034a1 1 0 00-.364 1.118l1.07 3.292c.3.921-.755 1.688-1.54 1.118l-2.8-2.034a1 1 0 00-1.176 0l-2.8 2.034c-.784.57-1.838-.197-1.539-1.118l1.07-3.292a1 1 0 00-.364-1.118L2.98 8.72c-.783-.57-.38-1.81.588-1.81H7.03a1 1 0 00.95-.69l1.07-3.292z"/></svg>
                    </button>
                <?php endfor; ?>
            </div>
        <?php endif; ?>
    </div>
    <div class="core-pines-hover-card-fields">
        <?php if ($hcEmail !== ''): ?>
            <div class="core-pines-hover-card-row">
                <span>Email</span>
                <strong><?php echo s($hcEmail); ?></strong>
                <button type="button" class="core-pines-hover-card-copy" data-copy-value="<?php echo s($hcEmail); ?>">Copiar</button>
            </div>
        <?php endif; ?>
        <?php if ($hcPhone !== ''): ?>
            <div class="core-pines-hover-card-row">
                <span>Teléfono</span>
                <strong><?php echo s($hcPhone); ?></strong>
                <button type="button" class="core-pines-hover-card-copy" data-copy-value="<?php echo s($hcPhone); ?>">Copiar</button>
            </div>
        <?php endif; ?>
        <?php if ($hcCreatedAt !== ''): ?>
            <div class="core-pines-hover-card-meta">Alta: <?php echo s(substr($hcCreatedAt, 0, 16)); ?></div>
        <?php endif; ?>
        <?php foreach ($hcMeta as $line): ?>
            <?php $lineText = trim((string) $line); if ($lineText === '') continue; ?>
            <div class="core-pines-hover-card-meta"><?php echo s($lineText); ?></div>
        <?php endforeach; ?>
    </div>
    <?php if ($hcOpenUrl !== ''): ?>
        <button type="button" class="core-pines-hover-card-open" data-hover-open-url="<?php echo s($hcOpenUrl); ?>"><?php echo s($hcOpenLabel); ?></button>
    <?php endif; ?>
</div>
