<?php
/** CORECONS · enlaces de sidebar declarados por el propio módulo. */
$goSbGrupos = [];
try {
    require_once __DIR__ . '/../includes/hubs.php';
    $goSbHubs = go_hubs();
    foreach (go_secciones() as $sec) {
        $pantallas = isset($goSbHubs[$sec['view']]) ? $goSbHubs[$sec['view']]['tiles'] : [$sec];
        $links = [];
        foreach ($pantallas as $t) {
            if (go_puede_ver($t['view'])) {
                $links[] = $t;
            }
        }
        if ($links !== []) {
            $goSbGrupos[] = ['title' => $sec['title'], 'links' => $links];
        }
    }
} catch (Throwable $e) {
    $goSbGrupos = [];
}
$goSbE = static function ($value): string { return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8'); };
?>
<div class="flex flex-col" data-module-root-group="crm_gestion_obras">
  <p class="flex items-center gap-2.5 px-2.5 pt-2 pb-1 text-[13px] font-semibold text-white/85">
    <i data-lucide="hard-hat" class="w-4 h-4 shrink-0"></i>CORECONS Construcción
  </p>
  <?php foreach ($goSbGrupos as $group): ?>
  <p class="pl-2.5 pr-2.5 pt-2.5 pb-0.5 text-[10.5px] font-semibold uppercase tracking-wide text-white/40"><?php echo $goSbE($group['title']); ?></p>
  <?php foreach ($group['links'] as $link): $view = $goSbE($link['view']); ?>
  <a href="admin.php?view=<?php echo $view; ?>"
     hx-get="router.php?view=<?php echo $view; ?>"
     hx-target="#main-content"
     hx-swap="innerHTML"
     hx-push-url="admin.php?view=<?php echo $view; ?>"
     class="flex items-center gap-2.5 pl-4 pr-2.5 py-1.5 rounded-md text-[12.5px] text-white/70 hover:text-white hover:bg-white/10 transition-colors"
     data-module-root="crm_gestion_obras">
    <i data-lucide="<?php echo $goSbE($link['icon']); ?>" class="w-4 h-4 shrink-0"></i><?php echo $goSbE($link['title']); ?>
  </a>
  <?php endforeach; ?>
  <?php endforeach; ?>
</div>
