<?php
declare(strict_types=1);
?>
<div data-dashboard-grid-reset-confirm="1" class="hidden rounded-lg border border-amber-500/25 bg-amber-500/10 px-3 py-3 space-y-2" role="alertdialog" aria-label="Confirmar restablecimiento de widgets">
    <p class="text-xs font-semibold text-primary">Se mostrarán todos los widgets y se recuperará la composición inicial.</p>
    <div class="flex justify-end gap-2">
        <button type="button" data-dashboard-grid-reset-cancel="1" class="<?php echo ui_button_classes('secondary', 'sm'); ?>">Cancelar</button>
        <button type="button" data-dashboard-grid-reset-confirm-action="1" class="rounded-md bg-amber-600 px-3 py-2 label-mono text-[9px] font-bold text-white hover:bg-amber-700">Aceptar</button>
    </div>
</div>
