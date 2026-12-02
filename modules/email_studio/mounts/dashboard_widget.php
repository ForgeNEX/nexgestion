<?php
/** @var PDO $pdo */
$total = 0;
$recent = 0;
try {
    $r = $pdo->query('SELECT COUNT(*) FROM es_templates');
    $total = $r ? (int)$r->fetchColumn() : 0;
    // Fecha calculada en PHP: portable entre MySQL y SQLite
    $r2 = $pdo->prepare('SELECT COUNT(*) FROM es_templates WHERE created_at >= :cut');
    $r2->execute([':cut' => date('Y-m-d H:i:s', strtotime('-30 days'))]);
    $recent = (int)$r2->fetchColumn();
} catch (Throwable $e) { }
?>
<div class="rounded-lg border border-secondary/10 bg-surface p-4 flex flex-col gap-3">
  <div class="flex items-center justify-between">
    <div class="flex items-center gap-2">
      <span class="inline-flex h-7 w-7 items-center justify-center rounded-md bg-tertiary/10 text-tertiary">
        <i data-core-icon="mail" class="w-4 h-4"></i>
      </span>
      <span class="label-mono text-[10px] text-secondary uppercase tracking-widest">Email Studio</span>
    </div>
    <a href="#" hx-get="router.php?view=email_studio_panel" hx-target="#main-content"
       class="label-mono text-[9px] text-tertiary hover:underline">Abrir →</a>
  </div>
  <div class="flex gap-4">
    <div>
      <p class="text-2xl font-display font-bold text-primary"><?php echo $total; ?></p>
      <p class="label-mono text-[9px] text-secondary">Plantillas guardadas</p>
    </div>
    <div>
      <p class="text-2xl font-display font-bold text-primary"><?php echo $recent; ?></p>
      <p class="label-mono text-[9px] text-secondary">Últimos 30 días</p>
    </div>
  </div>
  <a href="#" hx-get="router.php?view=email_studio_panel" hx-target="#main-content"
     class="inline-flex items-center justify-center gap-2 rounded-md bg-tertiary/10 text-tertiary px-3 py-1.5 label-mono text-[10px] hover:bg-tertiary/20 transition-colors">
    <i data-core-icon="plus" class="w-3 h-3"></i>
    Nueva plantilla
  </a>
</div>
