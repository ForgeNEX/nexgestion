<?php
/** @var \App\Modulos\GestorModulos $gestor_modulos */
/** @var PDO $pdo */

$load_json = static function (string $path): ?array {
    if (!is_file($path)) {
        return null;
    }
    $raw = @file_get_contents($path);
    if (!is_string($raw) || trim($raw) === '') {
        return null;
    }
    $decoded = json_decode($raw, true);
    return is_array($decoded) ? $decoded : null;
};

$items = [];
$changelog = [];

$coreHelp = $load_json(__DIR__ . '/../help/help.json');
if (is_array($coreHelp)) {
    $items[] = [
        'source' => 'core',
        'title' => (string) ($coreHelp['title'] ?? 'Núcleo CRM'),
        'items' => is_array($coreHelp['items'] ?? null) ? $coreHelp['items'] : [],
    ];
}
$coreChanges = $load_json(__DIR__ . '/../help/changelog.json');
if (is_array($coreChanges)) {
    foreach ((array) ($coreChanges['entries'] ?? []) as $entry) {
        if (!is_array($entry)) {
            continue;
        }
        $entry['module'] = 'Núcleo CRM';
        $changelog[] = $entry;
    }
}

$mods = $gestor_modulos->obtenerModulos();
foreach ($mods as $mod) {
    $slug = strtolower(trim((string) ($mod['slug'] ?? '')));
    if ($slug === '' || $slug === 'crm_core') {
        continue;
    }
    if (!((bool) ($mod['installed'] ?? false)) || !((bool) ($mod['enabled'] ?? false))) {
        continue;
    }
    $base = __DIR__ . '/../modules/' . $slug . '/help';
    $mh = $load_json($base . '/help.json');
    if (is_array($mh)) {
        $items[] = [
            'source' => $slug,
            'title' => (string) ($mh['title'] ?? ((string) ($mod['name'] ?? $slug))),
            'items' => is_array($mh['items'] ?? null) ? $mh['items'] : [],
        ];
    }
    $mc = $load_json($base . '/changelog.json');
    if (is_array($mc)) {
        foreach ((array) ($mc['entries'] ?? []) as $entry) {
            if (!is_array($entry)) {
                continue;
            }
            $entry['module'] = (string) ($mod['name'] ?? $slug);
            $changelog[] = $entry;
        }
    }
}

usort($changelog, static function (array $a, array $b): int {
    $da = (string) ($a['date'] ?? '');
    $db = (string) ($b['date'] ?? '');
    return strcmp($db, $da);
});
?>
<div class="space-y-5" x-data="{ tab: 'manual' }">
  <div class="rounded-[1.75rem] border border-tertiary/15 bg-[color:color-mix(in_srgb,var(--color-surface)_94%,var(--color-tertiary)_6%)] p-6 shadow-[0_20px_60px_-40px_rgba(15,23,42,0.35)]">
  <div class="flex flex-col gap-4 xl:flex-row xl:items-center xl:justify-between">
    <div>
      <p class="label-mono text-secondary mb-1">Centro de ayuda</p>
      <h2 class="text-3xl font-display font-bold tracking-tight text-primary uppercase">Ayuda y Novedades</h2>
      <p class="text-sm text-secondary mt-1">Guía funcional del CRM y cambios recientes por módulo.</p>
    </div>
    <div class="ui-selectable-track inline-flex items-center gap-1 rounded-2xl border border-tertiary/15 p-1.5 shadow-[0_18px_40px_-35px_rgba(15,23,42,0.3)]">
      <button type="button" @click="tab='manual'" :aria-pressed="tab==='manual'" class="<?php echo ui_selectable_classes('segment'); ?> px-4 py-2.5 rounded-xl text-sm transition-all">Manual</button>
      <button type="button" @click="tab='changelog'" :aria-pressed="tab==='changelog'" class="<?php echo ui_selectable_classes('segment'); ?> px-4 py-2.5 rounded-xl text-sm transition-all">Novedades</button>
    </div>
  </div>
  </div>
  <div class="bg-surface rounded-lg border border-secondary/10 p-3 grid grid-cols-1 md:grid-cols-3 gap-2">
    <input id="help-search" type="text" placeholder="Buscar función o novedad..." class="<?php echo ui_field_classes('text'); ?>">
    <select id="help-module-filter" class="<?php echo ui_field_classes('select'); ?>">
      <option value="">Todos los módulos</option>
      <?php
      $mods = [];
      foreach ($items as $b) { $mods[] = (string) ($b['title'] ?? ''); }
      foreach ($changelog as $c) { $mods[] = (string) ($c['module'] ?? ''); }
      $mods = array_values(array_unique(array_filter(array_map('trim', $mods))));
      sort($mods);
      foreach ($mods as $m):
      ?>
        <option value="<?php echo s(mb_strtolower($m, 'UTF-8')); ?>"><?php echo s($m); ?></option>
      <?php endforeach; ?>
    </select>
    <button id="help-clear-filters" type="button" class="px-3 py-2 rounded-md border border-secondary/20 label-mono text-[10px] uppercase">Limpiar</button>
  </div>

  <section x-show="tab==='manual'" class="space-y-4">
    <?php foreach ($items as $block): ?>
      <article class="bg-surface rounded-[1.25rem] border border-secondary/10 p-4 shadow-[0_18px_40px_-36px_rgba(15,23,42,0.28)] help-item" data-help-module="<?php echo s(mb_strtolower((string) ($block['title'] ?? ''), 'UTF-8')); ?>" data-help-text="<?php echo s(mb_strtolower((string) ($block['title'] ?? ''), 'UTF-8')); ?>">
        <h3 class="font-display font-bold text-primary mb-3"><?php echo s((string) ($block['title'] ?? 'Módulo')); ?></h3>
        <div class="space-y-3">
          <?php foreach ((array) ($block['items'] ?? []) as $it): ?>
            <?php if (!is_array($it)) { continue; } ?>
            <div class="rounded-md border border-secondary/10 bg-neutral/30 p-3 help-item" data-help-module="<?php echo s(mb_strtolower((string) ($block['title'] ?? ''), 'UTF-8')); ?>" data-help-text="<?php echo s(mb_strtolower((string) (($it['title'] ?? '') . ' ' . ($it['description'] ?? '')), 'UTF-8')); ?>">
              <p class="font-semibold text-primary text-sm"><?php echo s((string) ($it['title'] ?? 'Función')); ?></p>
              <p class="text-sm text-secondary mt-1"><?php echo s((string) ($it['description'] ?? '')); ?></p>
            </div>
          <?php endforeach; ?>
          <?php if (empty($block['items'])): ?>
            <p class="label-mono text-[10px] text-secondary">Sin contenido de ayuda en este módulo.</p>
          <?php endif; ?>
        </div>
      </article>
    <?php endforeach; ?>
    <?php if (empty($items)): ?>
      <div class="bg-surface rounded-lg border border-secondary/10 p-5"><p class="label-mono text-[10px] text-secondary">No hay manuales cargados todavía.</p></div>
    <?php endif; ?>
  </section>

  <section x-show="tab==='changelog'" class="space-y-3">
    <?php foreach ($changelog as $entry): ?>
      <article class="bg-surface rounded-[1.25rem] border border-secondary/10 p-4 shadow-[0_18px_40px_-36px_rgba(15,23,42,0.28)] help-item" data-help-module="<?php echo s(mb_strtolower((string) ($entry['module'] ?? ''), 'UTF-8')); ?>" data-help-text="<?php echo s(mb_strtolower((string) (($entry['title'] ?? '') . ' ' . ($entry['summary'] ?? '') . ' ' . implode(' ', (array) ($entry['items'] ?? []))), 'UTF-8')); ?>">
        <div class="flex items-center justify-between gap-3">
          <p class="font-display font-bold text-primary"><?php echo s((string) ($entry['title'] ?? 'Actualización')); ?></p>
          <span class="label-mono text-[10px] text-secondary"><?php echo s((string) ($entry['date'] ?? '')); ?></span>
        </div>
        <p class="label-mono text-[10px] text-tertiary mt-1"><?php echo s((string) ($entry['module'] ?? 'Módulo')); ?></p>
        <?php if (!empty($entry['summary'])): ?><p class="text-sm text-secondary mt-2"><?php echo s((string) $entry['summary']); ?></p><?php endif; ?>
        <?php if (!empty($entry['items']) && is_array($entry['items'])): ?>
          <ul class="mt-2 space-y-1">
            <?php foreach ($entry['items'] as $point): ?>
              <li class="text-sm text-secondary">- <?php echo s((string) $point); ?></li>
            <?php endforeach; ?>
          </ul>
        <?php endif; ?>
      </article>
    <?php endforeach; ?>
    <?php if (empty($changelog)): ?>
      <div class="bg-surface rounded-lg border border-secondary/10 p-5"><p class="label-mono text-[10px] text-secondary">Sin novedades publicadas.</p></div>
    <?php endif; ?>
  </section>
</div>
<script>
(() => {
  const search = document.getElementById('help-search');
  const modSel = document.getElementById('help-module-filter');
  const clear = document.getElementById('help-clear-filters');
  if (!search || !modSel) return;
  const apply = () => {
    const q = String(search.value || '').trim().toLowerCase();
    const m = String(modSel.value || '').trim().toLowerCase();
    document.querySelectorAll('.help-item').forEach((el) => {
      const module = String(el.getAttribute('data-help-module') || '').toLowerCase();
      const text = String(el.getAttribute('data-help-text') || '').toLowerCase();
      const okM = m === '' || module.includes(m);
      const okQ = q === '' || text.includes(q) || module.includes(q);
      el.classList.toggle('hidden', !(okM && okQ));
    });
  };
  search.addEventListener('input', apply);
  modSel.addEventListener('change', apply);
  clear?.addEventListener('click', () => {
    search.value = '';
    modSel.value = '';
    apply();
  });
})();
</script>
