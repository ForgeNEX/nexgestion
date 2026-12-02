<?php
    $moduleHeroKey = 'default';
    $moduleHeroTitle = 'Tarjeta · Perfil';
    $moduleHeroDescription = 'Gestiona tu tarjeta de presentación desde el perfil del usuario.';
    $moduleHeroActionsHtml = '';
    include __DIR__ . '/../../../views/partials/module_hero.php';
?>
<div class="bg-surface border border-secondary/10 rounded-lg p-6 space-y-3">
  <p class="text-sm text-secondary">Este modulo se gestiona desde <strong>Mi perfil</strong>.</p>
  <button hx-get="router.php?view=perfil" hx-target="#main-content" class="px-4 py-2 rounded-md bg-tertiary text-white text-sm font-bold uppercase">Ir a mi perfil</button>
</div>
