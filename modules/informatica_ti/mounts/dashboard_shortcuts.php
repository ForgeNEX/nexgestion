<?php
declare(strict_types=1);
?>
<div class="flex items-center justify-between mb-3">
    <p class="label-mono text-[10px] text-secondary">Informatica TI</p>
    <button hx-get="router.php?view=it_credenciales" hx-target="#main-content" class="label-mono text-[9px] text-tertiary">Ver credenciales</button>
</div>
<div class="space-y-2">
    <button hx-get="router.php?view=it_servicios" hx-target="#main-content" class="w-full text-left rounded-md border border-secondary/10 bg-neutral/20 px-3 py-2 hover:border-tertiary/30 transition-all">
        <p class="text-xs font-semibold text-primary">IT Servicios</p>
        <p class="label-mono text-[9px] text-secondary">Servicios, cobros y accesos rápidos</p>
    </button>
    <button hx-get="router.php?view=it_mantenimiento" hx-target="#main-content" class="w-full text-left rounded-md border border-secondary/10 bg-neutral/20 px-3 py-2 hover:border-tertiary/30 transition-all">
        <p class="text-xs font-semibold text-primary">IT Mantenimiento</p>
        <p class="label-mono text-[9px] text-secondary">Inventario y operativa técnica</p>
    </button>
    <button hx-get="router.php?view=it_licencias" hx-target="#main-content" class="w-full text-left rounded-md border border-secondary/10 bg-neutral/20 px-3 py-2 hover:border-tertiary/30 transition-all">
        <p class="text-xs font-semibold text-primary">IT Licencias</p>
        <p class="label-mono text-[9px] text-secondary">Renovaciones y disponibilidad</p>
    </button>
</div>
