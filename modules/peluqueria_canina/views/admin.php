<div class="space-y-6">
    <div>
        <p class="label-mono text-secondary mb-1">Peluquería Canina</p>
        <h2 class="text-3xl font-display font-bold tracking-tight text-primary uppercase">Configuración</h2>
        <p class="text-sm text-secondary mt-2">Ajustes generales del módulo.</p>
    </div>

    <div class="bg-surface rounded-lg border border-secondary/10 shadow-xs p-6">
        <form>
            <div class="mb-3">
                <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Email de notificaciones</label>
                <input type="email" class="<?= htmlspecialchars(ui_field_classes('text'), ENT_QUOTES) ?>" placeholder="admin@peluqueria.com">
            </div>
            <button type="button" class="<?= htmlspecialchars(ui_button_classes('primary'), ENT_QUOTES) ?>" disabled>Guardar configuración (Demo)</button>
        </form>
    </div>
</div>
