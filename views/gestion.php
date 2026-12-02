<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

$canView = $gestor_modulos->tienePermiso('crm_core', 'propuestas_presupuestos.ver', $current_group_id);
$canViewExpenses = $gestor_modulos->tienePermiso('crm_core', 'gastos.ver', $current_group_id);

if (!$canView && !$canViewExpenses): ?>
    <div class="bg-red-500/10 border border-red-500/20 text-red-600 rounded-xl p-6 font-semibold">No tienes permisos para ver Gestión.</div>
<?php return; endif;

$gestionSection = strtolower(trim((string) ($_GET['section'] ?? 'resumen')));
if (!in_array($gestionSection, ['resumen', 'facturacion', 'gastos'], true)) {
    $gestionSection = 'resumen';
}

$renderGestionTabs = static function (string $active): void {
    $entries = [
        'resumen' => 'Propuestas y presupuestos',
        'facturacion' => 'Facturación',
        'gastos' => 'Gastos',
    ];
    ?>
    <div class="mb-6 rounded-[1.5rem] border border-secondary/10 bg-surface/90 p-3 shadow-[0_20px_50px_-35px_rgba(15,23,42,0.28)]">
        <?php
        /*
         * LA PISTA LA PINTA EL CONTENEDOR. La tarjeta de arriba es `bg-surface/90`
         * -blanca-, y `segment` marca lo seleccionado pintandolo de blanco: medido,
         * activa y pista quedaban en el MISMO color y solo las separaba una sombra
         * de 1px. La fila de pestanas pasa a ser una pista hundida de verdad. El
         * criterio esta en `assets/css/src/app.css`, junto a `.ui-selectable--tab`.
         */
        ?>
        <div class="ui-selectable-track flex min-w-max items-center gap-1 overflow-x-auto rounded-full p-1">
            <?php foreach ($entries as $sectionKey => $label): ?>
                <?php $isActive = $active === $sectionKey; ?>
                <button
                    type="button"
                    hx-get="router.php?view=gestion&section=<?php echo urlencode($sectionKey); ?>"
                    hx-target="#main-content"
                    hx-swap="innerHTML"
                    hx-push-url="admin.php?view=gestion&section=<?php echo urlencode($sectionKey); ?>"
                    <?php echo ui_selected_attribute($isActive, 'current'); ?>
                    class="<?php echo ui_selectable_classes('segment'); ?> rounded-full px-4 py-2 text-xs font-semibold tracking-[0.18em] uppercase transition-all"
                >
                    <?php echo s($label); ?>
                </button>
            <?php endforeach; ?>
        </div>
    </div>
    <?php
};

if ($gestionSection === 'facturacion') {
    $renderGestionTabs($gestionSection);
    include __DIR__ . '/partials/gestion_facturacion.php';
    return;
}

if ($gestionSection === 'gastos') {
    if (!$canViewExpenses): ?>
        <div class="bg-red-500/10 border border-red-500/20 text-red-600 rounded-xl p-6 font-semibold">No tienes permisos para ver Gastos.</div>
    <?php return; endif;
    $renderGestionTabs($gestionSection);
    include __DIR__ . '/partials/gestion_gastos.php';
    return;
}

// ---------------------------------------------------------------------------
// MD4-400: `section=resumen` (el valor por defecto; ningún enlace real pide
// `section=resumen` de forma explícita, así que el alias real es
// `view=gestion` sin sección) deja de tener un dashboard GridStack propio
// (`gestion_dashboard` v4, 6 grupos y 6 KPI). Su vista operativa es
// `views/propuestas_presupuestos.php`, la entrada real registrada bajo
// "Gestión" en el menú modular (`parent_view = gestion`). El alias aterriza
// ahí sin perder ningún parámetro: `$_GET` es el mismo superglobal que lee la
// vista de destino, y ésta resuelve su propio permiso
// `propuestas_presupuestos.ver` (mismo cálculo que `$canView` arriba, sin
// duplicarlo) y su propia cabecera, mini dashboard y listado.
include __DIR__ . '/propuestas_presupuestos.php';
