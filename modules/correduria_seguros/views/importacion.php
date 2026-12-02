<?php
/**
 * MOD-20 · IMPORTACIÓN / EXPORTACIÓN — centro de datos masivos.
 * Tab «Importar»: asistente plantilla → subir CSV → previsualizar (imp_preview,
 * con validación y detección de duplicados) → confirmar (imp_commit).
 * Tab «Exportar»: exportación masiva por entidad (imp_export, CSV/Excel/PDF).
 * Tab «Historial»: cs_import_logs con descarga de filas rechazadas.
 */
require_once __DIR__ . '/../includes/ui.php';
require_once __DIR__ . '/../includes/export.php';
require_once __DIR__ . '/../includes/mod_importacion.php';

$tab = (string)($_GET['tab'] ?? 'importar');
if (!in_array($tab, ['importar', 'exportar', 'historial'], true)) $tab = 'importar';
if ($tab === 'importar' && !cs_can('importar')) $tab = 'exportar';

$entities = cs_import_entities();
?>
<div data-module-root="correduria_seguros">
  <?php
  echo cs_page_header('arrow-up-down', 'Importación / Exportación',
      'Alta masiva de datos y volcado de la cartera · MOD-20');

  $tabs = [];
  if (cs_can('importar')) $tabs['importar'] = ['label' => 'Importar', 'icon' => 'upload', 'url' => cs_url('importacion', ['tab' => 'importar'])];
  if (cs_can('exportar')) $tabs['exportar'] = ['label' => 'Exportar', 'icon' => 'download', 'url' => cs_url('importacion', ['tab' => 'exportar'])];
  $tabs['historial'] = ['label' => 'Historial', 'icon' => 'history', 'url' => cs_url('importacion', ['tab' => 'historial'])];
  echo cs_tabs($tabs, $tab);
  ?>

  <?php if ($tab === 'importar'): ?>
  <div class="grid grid-cols-1 lg:grid-cols-[300px_1fr] gap-4 items-start">
    <!-- Paso 1: entidad + plantilla + archivo -->
    <div class="bg-surface rounded-xl border border-secondary/10 p-4">
      <p class="text-[12.5px] font-semibold text-primary mb-2 flex items-center gap-1.5"><span data-ds-accent="primary" data-ds-accent-role="text" class="w-5 h-5 rounded-full bg-tertiary/10 text-[11px] font-bold flex items-center justify-center">1</span> ¿Qué quieres importar?</p>
      <div class="space-y-1.5 mb-4">
        <?php foreach ($entities as $ek => $ed): ?>
        <label class="flex items-center gap-2.5 px-3 py-2 rounded-lg border border-secondary/10 cursor-pointer hover:bg-neutral has-[:checked]:border-tertiary/40 has-[:checked]:bg-tertiary/10">
          <input type="radio" name="cs-imp-entity" value="<?php echo s($ek); ?>" <?php echo $ek === 'clientes' ? 'checked' : ''; ?> onchange="csImpReset()" class="<?= htmlspecialchars(ui_field_classes('choice'), ENT_QUOTES) ?>">
          <i data-lucide="<?php echo s($ed['icon']); ?>" data-ds-accent="special" data-ds-accent-role="text" class="w-4 h-4"></i>
          <span class="text-[13px] font-medium text-primary"><?php echo s($ed['label']); ?></span>
        </label>
        <?php endforeach; ?>
      </div>

      <p class="text-[12.5px] font-semibold text-primary mb-2 flex items-center gap-1.5"><span data-ds-accent="primary" data-ds-accent-role="text" class="w-5 h-5 rounded-full bg-tertiary/10 text-[11px] font-bold flex items-center justify-center">2</span> Descarga la plantilla</p>
      <button type="button" onclick="csImpTemplate()" class="w-full mb-4 <?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?>">
        <i data-lucide="file-down" class="w-4 h-4"></i> Descargar plantilla CSV
      </button>

      <p class="text-[12.5px] font-semibold text-primary mb-2 flex items-center gap-1.5"><span data-ds-accent="primary" data-ds-accent-role="text" class="w-5 h-5 rounded-full bg-tertiary/10 text-[11px] font-bold flex items-center justify-center">3</span> Sube el archivo relleno</p>
      <input type="file" id="cs-imp-file" accept=".csv,.txt" data-core-filepond data-core-filepond-allow-image-preview="false" data-core-filepond-store-as-file="true" data-core-filepond-multiple="false" data-core-filepond-max-files="1" data-core-filepond-max-file-size="16MB" data-core-filepond-label-idle="Arrastra el CSV o <span class=&quot;filepond--label-action&quot;>explora tu equipo</span>" data-core-filepond-expected-types="Solo CSV o TXT" class="mb-3">
      <button type="button" onclick="csImpAnalyze()" class="w-full <?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?>">
        <i data-lucide="scan-line" class="w-4 h-4"></i> Analizar archivo
      </button>
      <p class="text-[10.5px] text-secondary mt-2 leading-snug">El separador puede ser <code>;</code> o <code>,</code>. Se detectan duplicados por NIF (clientes), número (pólizas) o email (prospectos).</p>
    </div>

    <!-- Paso 4: previsualización -->
    <div id="cs-imp-preview" class="hidden bg-surface rounded-xl border border-secondary/10 overflow-hidden"></div>
    <div id="cs-imp-placeholder" class="bg-surface rounded-xl border border-dashed border-secondary/20 p-10 text-center">
      <i data-lucide="table-2" class="w-8 h-8 mx-auto mb-2 text-secondary"></i>
      <p class="text-[13px] text-secondary">Sube un CSV y pulsa <strong>Analizar</strong> para ver aquí la previsualización antes de importar.</p>
    </div>
  </div>

  <?php elseif ($tab === 'exportar'): ?>
  <?php
  $expDefs = [
      'clientes'   => ['icon' => 'users',          'label' => 'Clientes',   'table' => 'cs_clients'],
      'polizas'    => ['icon' => 'shield',         'label' => 'Pólizas',    'table' => 'cs_polizas'],
      'prospectos' => ['icon' => 'trending-up',    'label' => 'Prospectos', 'table' => 'cs_prospectos'],
      'siniestros' => ['icon' => 'triangle-alert', 'label' => 'Siniestros', 'table' => 'cs_siniestros'],
      'facturas'   => ['icon' => 'receipt',        'label' => 'Facturas',   'table' => 'cs_facturas'],
  ];
  ?>
  <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
    <?php foreach ($expDefs as $ek => $ed):
        $n = (int)$pdo->query("SELECT COUNT(*) FROM {$ed['table']} WHERE deleted_at IS NULL")->fetchColumn(); ?>
    <div class="bg-surface rounded-xl border border-secondary/10 p-4 flex flex-col">
      <div class="flex items-center gap-2.5 mb-2">
        <span class="w-9 h-9 rounded-lg bg-tertiary/10 border border-tertiary/15 flex items-center justify-center"><i data-lucide="<?php echo s($ed['icon']); ?>" data-ds-accent="special" data-ds-accent-role="text" class="w-4.5 h-4.5" style="width:18px;height:18px"></i></span>
        <div><p class="text-[13.5px] font-semibold text-primary"><?php echo s($ed['label']); ?></p>
          <p class="text-[11.5px] text-secondary"><?php echo $n; ?> registro(s)</p></div>
      </div>
      <div class="mt-auto pt-2">
        <?php echo cs_export_menu('router.php?view=correduria_importacion&action=imp_export', ['entity' => $ek], 'Exportar ' . strtolower($ed['label'])); ?>
      </div>
    </div>
    <?php endforeach; ?>
  </div>

  <?php else: /* ── Historial ── */ ?>
  <?php $logs = $pdo->query('SELECT * FROM cs_import_logs ORDER BY id DESC LIMIT 100')->fetchAll(); ?>
  <div class="bg-surface rounded-xl border border-secondary/10 overflow-hidden">
    <div class="overflow-x-auto">
      <table class="w-full text-[13px]">
        <thead class="bg-neutral/40 border-b border-secondary/10"><tr>
          <?php
          echo cs_th_plain('Fecha'); echo cs_th_plain('Entidad'); echo cs_th_plain('Archivo');
          echo cs_th_plain('Total', 'right'); echo cs_th_plain('Importados', 'right');
          echo cs_th_plain('Duplicados', 'right'); echo cs_th_plain('Errores', 'right');
          echo cs_th_plain('Acciones', 'right');
          ?>
        </tr></thead>
        <tbody>
          <?php if (!$logs) echo cs_empty(8, 'Aún no se ha importado ningún archivo.', 'history'); ?>
          <?php foreach ($logs as $l): $rejected = (int)$l['error_rows'] + (int)$l['duplicate_rows']; ?>
          <tr class="border-b border-secondary/10 hover:bg-tertiary/5 transition-colors">
            <td class="px-3 py-2 text-secondary text-[12px] whitespace-nowrap"><?php echo cs_datetime_es($l['created_at']); ?></td>
            <td class="px-3 py-2"><?php echo cs_badge(['clientes'=>['label'=>'Clientes','color'=>'indigo'],'polizas'=>['label'=>'Pólizas','color'=>'sky'],'prospectos'=>['label'=>'Prospectos','color'=>'purple']], $l['import_type']); ?></td>
            <td class="px-3 py-2 text-primary text-[12px] truncate max-w-[220px]"><?php echo s((string)($l['file_name'] ?: '—')); ?></td>
            <td class="px-3 py-2 text-right text-secondary"><?php echo (int)$l['total_rows']; ?></td>
            <td data-ds-accent="success" data-ds-accent-role="text" class="px-3 py-2 text-right font-semibold"><?php echo (int)$l['imported_rows']; ?></td>
            <td data-ds-accent="<?php echo (int)$l['duplicate_rows'] ? 'warning' : 'neutral'; ?>" data-ds-accent-role="text" class="px-3 py-2 text-right <?php echo (int)$l['duplicate_rows'] ? 'font-semibold' : ''; ?>"><?php echo (int)$l['duplicate_rows']; ?></td>
            <td data-ds-accent="<?php echo (int)$l['error_rows'] ? 'danger' : 'neutral'; ?>" data-ds-accent-role="text" class="px-3 py-2 text-right <?php echo (int)$l['error_rows'] ? 'font-semibold' : ''; ?>"><?php echo (int)$l['error_rows']; ?></td>
            <td class="px-3 py-2 text-right">
              <?php if ($rejected > 0): ?>
              <a href="router.php?view=correduria_importacion&action=imp_errors&log_id=<?php echo (int)$l['id']; ?>" target="_blank"
                 class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?>">
                <i data-lucide="download" class="w-3.5 h-3.5"></i> Errores</a>
              <?php else: ?><span class="text-secondary text-[12px]">—</span><?php endif; ?>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
  <?php endif; ?>
</div>

<?php echo cs_shared_js(); ?>
<script data-fragment-script="cs-importacion">
(function () {
  if (window.__csImportInit) return;
  window.__csImportInit = true;
  window.__csImpToken = null;

  function entity() { var r = document.querySelector('input[name=cs-imp-entity]:checked'); return r ? r.value : 'clientes'; }

  window.csImpTemplate = function () {
    window.open('router.php?view=correduria_importacion&action=imp_template&entity=' + entity(), '_blank');
  };

  window.csImpReset = function () {
    window.__csImpToken = null;
    var box = document.getElementById('cs-imp-preview');
    if (box) { box.classList.add('hidden'); box.innerHTML = ''; }
    var ph = document.getElementById('cs-imp-placeholder');
    if (ph) ph.classList.remove('hidden');
  };

  window.csImpAnalyze = function () {
    var f = document.getElementById('cs-imp-file');
    if (!f || !f.files.length) return csToast('Selecciona un archivo CSV.', 'error');
    var fd = new FormData();
    fd.append('entity', entity());
    fd.append('file', f.files[0]);
    var box = document.getElementById('cs-imp-preview');
    var ph = document.getElementById('cs-imp-placeholder');
    if (ph) ph.classList.add('hidden');
    box.classList.remove('hidden');
    box.innerHTML = '<div class="p-8 text-center text-secondary text-sm"><i data-lucide="loader" class="w-5 h-5 mx-auto mb-2 animate-spin"></i>Analizando el archivo…</div>';
    if (window.lucide) window.lucide.createIcons();
    fetch('router.php?view=correduria_importacion&action=imp_preview', { method: 'POST', body: fd, headers: { 'Accept': 'application/json' } })
      .then(function (r) { return r.json(); })
      .then(function (j) { csImpRender(j); })
      .catch(function () { box.innerHTML = '<div data-ds-accent="danger" data-ds-accent-role="text" class="p-8 text-center text-sm">No se pudo analizar el archivo.</div>'; });
  };

  function esc(v) { return String(v == null ? '' : v).replace(/[&<>"]/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]; }); }

  function csImpRender(j) {
    var box = document.getElementById('cs-imp-preview');
    if (!j || !j.ok) {
      window.__csImpToken = null;
      box.innerHTML = '<div class="p-6 text-center"><i data-lucide="circle-x" data-ds-accent="danger" data-ds-accent-role="text" class="w-6 h-6 mx-auto mb-2"></i><p data-ds-accent="danger" data-ds-accent-role="text" class="text-[13px]">' + esc(j && j.msg ? j.msg : 'Error al analizar.') + '</p></div>';
      if (window.lucide) window.lucide.createIcons();
      return;
    }
    window.__csImpToken = j.token;
    var c = j.counts || {};
    var html = '<div class="px-4 py-3 border-b border-secondary/10 bg-neutral/20 flex flex-wrap items-center gap-2">';
    html += '<span class="text-[13px] font-semibold text-primary mr-2">Previsualización · ' + esc(j.entity_label) + '</span>';
    html += '<span class="<?= htmlspecialchars(ui_badge_classes('neutral', 'soft', 'sm'), ENT_QUOTES) ?>">' + (c.total || 0) + ' filas</span>';
    html += '<span class="<?= htmlspecialchars(ui_badge_classes('success', 'soft', 'sm'), ENT_QUOTES) ?>">' + (c.valid || 0) + ' válidas</span>';
    if (c.duplicates) html += '<span class="<?= htmlspecialchars(ui_badge_classes('warning', 'soft', 'sm'), ENT_QUOTES) ?>">' + c.duplicates + ' duplicados</span>';
    if (c.errors) html += '<span class="<?= htmlspecialchars(ui_badge_classes('danger', 'soft', 'sm'), ENT_QUOTES) ?>">' + c.errors + ' errores</span>';
    html += '</div>';

    if (j.capped) html += '<div data-ds-tone="warning" class="px-4 py-2 border-b text-[11.5px]">Se procesaron las primeras 5.000 filas; divide el archivo si necesitas más.</div>';

    // Tabla de muestra
    if (j.sample && j.sample.length) {
      html += '<div class="overflow-x-auto"><table class="w-full text-[12.5px]"><thead class="bg-neutral/40 border-b border-secondary/10"><tr>';
      (j.columns || []).forEach(function (h) { html += '<th class="px-3 py-2 text-left text-[11px] font-semibold uppercase tracking-wide text-secondary whitespace-nowrap">' + esc(h) + '</th>'; });
      html += '</tr></thead><tbody>';
      j.sample.forEach(function (row) {
        html += '<tr class="border-b border-secondary/10">';
        row.forEach(function (cell) { html += '<td class="px-3 py-1.5 text-primary whitespace-nowrap">' + esc(cell) + '</td>'; });
        html += '</tr>';
      });
      html += '</tbody></table></div>';
      if ((c.valid || 0) > j.sample.length) html += '<p class="px-4 py-1.5 text-[11px] text-secondary">…y ' + ((c.valid || 0) - j.sample.length) + ' fila(s) válidas más.</p>';
    } else {
      html += '<div class="p-5 text-center text-[12.5px] text-secondary">No hay filas válidas para importar.</div>';
    }

    // Errores
    if (j.errors && j.errors.length) {
      html += '<div class="px-4 py-3 border-t border-secondary/10"><p data-ds-accent="danger" data-ds-accent-role="text" class="text-[12px] font-semibold mb-1.5">Filas rechazadas</p><ul class="space-y-1">';
      j.errors.forEach(function (e) {
        html += '<li class="text-[11.5px] text-secondary flex items-start gap-1.5"><span class="px-1.5 py-0.5 rounded text-[10px] font-mono shrink-0 <?= htmlspecialchars(ui_badge_skin_classes('neutral', 'soft'), ENT_QUOTES) ?>">L' + e.line + '</span>' + esc(e.reason) + '</li>';
      });
      html += '</ul></div>';
    }

    // Acciones
    html += '<div class="px-4 py-3 border-t border-secondary/10 bg-neutral/20 flex flex-wrap items-center gap-2">';
    html += '<button type="button" onclick="csImpCommit()" ' + ((c.valid || 0) === 0 ? 'disabled' : '') + ' class="<?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?>"><i data-lucide="check-check" class="w-4 h-4"></i> Confirmar e importar ' + (c.valid || 0) + '</button>';
    if ((c.duplicates || 0) + (c.errors || 0) > 0) html += '<a href="router.php?view=correduria_importacion&action=imp_errors&token=' + encodeURIComponent(j.token) + '" target="_blank" class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?>"><i data-lucide="download" class="w-3.5 h-3.5"></i> Descargar rechazadas</a>';
    html += '<button type="button" onclick="csImpReset()" class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?>">Cancelar</button>';
    html += '</div>';

    box.innerHTML = html;
    if (window.lucide) window.lucide.createIcons();
  }

  window.csImpCommit = function () {
    if (!window.__csImpToken) return csToast('Vuelve a analizar el archivo.', 'error');
    csPost('router.php?view=correduria_importacion&action=imp_commit', { token: window.__csImpToken }, function (j) {
      if (j && j.ok) {
        window.__csImpToken = null;
        if (window.htmx) htmx.ajax('GET', 'router.php?view=correduria_importacion&tab=historial', { target: '#main-content', swap: 'innerHTML' });
      }
    });
  };
})();
</script>
