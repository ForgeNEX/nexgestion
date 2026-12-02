<?php
declare(strict_types=1);
?>
<script data-fragment-script="hospitality-uix-contract">
(() => {
    const enhance = (scope = document) => {
        scope.querySelectorAll('[data-core-list-row]').forEach((row) => {
            row.classList.add('group', 'transition-colors', 'hover:bg-neutral/50', 'focus-within:bg-neutral/50');
        });
        scope.querySelectorAll('[data-core-list] table th[data-core-list-column]').forEach((header) => {
            header.classList.remove('px-4');
            header.classList.add('px-3');
        });
        scope.querySelectorAll('[data-core-list-column="actions"]').forEach((cell) => {
            cell.classList.add('text-right');
            cell.querySelectorAll('a, button').forEach((action) => {
                action.classList.add('transition-all', 'duration-200', 'md:opacity-0', 'md:group-hover:opacity-100', 'group-focus-within:opacity-100', 'focus-visible:opacity-100');
            });
        });
        if (window.CorePines?.mountTooltips) window.CorePines.mountTooltips(scope);
    };

    enhance(document);
    if (window.__hospitalityUixContractBound) return;
    window.__hospitalityUixContractBound = true;
    document.body?.addEventListener('htmx:afterSwap', (event) => enhance(event.target instanceof Element ? event.target : document));
})();
</script>
