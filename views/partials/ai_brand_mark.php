<?php
$variant = strtolower(trim((string) ($variant ?? 'badge')));
$class = trim((string) ($class ?? ''));

if ($variant === 'watermark') {
    ?>
    <svg class="<?php echo s($class !== '' ? $class : 'w-[140px] h-[140px]'); ?>" viewBox="0 0 64 64" fill="none" aria-hidden="true">
        <circle cx="32" cy="32" r="22" stroke="currentColor" stroke-width="4"></circle>
        <path d="M20 36L28 28L34 34L44 24" stroke="currentColor" stroke-width="4" stroke-linecap="round" stroke-linejoin="round"></path>
        <circle cx="20" cy="36" r="3" fill="currentColor"></circle>
        <circle cx="28" cy="28" r="3" fill="currentColor"></circle>
        <circle cx="34" cy="34" r="3" fill="currentColor"></circle>
        <circle cx="44" cy="24" r="3" fill="currentColor"></circle>
    </svg>
    <?php
    return;
}
?>
<svg class="<?php echo s($class !== '' ? $class : 'w-3.5 h-3.5'); ?>" viewBox="0 0 24 24" fill="none" aria-hidden="true">
    <path d="M5 14L9 10L12 13L19 6" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"></path>
    <circle cx="5" cy="14" r="1.5" fill="currentColor"></circle>
    <circle cx="9" cy="10" r="1.5" fill="currentColor"></circle>
    <circle cx="12" cy="13" r="1.5" fill="currentColor"></circle>
    <circle cx="19" cy="6" r="1.5" fill="currentColor"></circle>
</svg>

