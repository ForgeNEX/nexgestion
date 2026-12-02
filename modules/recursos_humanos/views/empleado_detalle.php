<?php
/**
 * RRHH · Detalle de empleado (vista rrhh_empleado_detalle, &id=N&tab=...).
 * Cabecera con foto/estado/etiquetas + bloque Resumen IA + pestañas:
 * datos | documentos | ausencias | fichajes | evaluaciones | notas | historial.
 */
require_once dirname(__DIR__) . '/includes/helpers.php';
if (!isset($pdo)) { $__db = dirname(__DIR__, 2) . '/db.php'; if (is_file($__db)) require_once $__db; }
if (!function_exists('s')) { function s($v): string { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); } }

$flash  = $module_action_result ?? null;
$errors = is_array($flash) ? (array)($flash['errors'] ?? []) : [];
$old    = is_array($flash) ? (array)($flash['old'] ?? [])    : [];

$id  = (int)($_GET['id'] ?? 0);
$tab = (string)($_GET['tab'] ?? 'datos');
$tabs = [
    'datos'        => ['Datos', 'id-card'],
    'documentos'   => ['Documentos', 'folder-open'],
    'ausencias'    => ['Ausencias', 'calendar-off'],
    'fichajes'     => ['Fichajes', 'alarm-clock'],
    'evaluaciones' => ['Evaluaciones', 'star'],
    'notas'        => ['Notas', 'sticky-note'],
    'historial'    => ['Historial', 'history'],
];
if (!isset($tabs[$tab])) $tab = 'datos';

$st = $pdo->prepare('SELECT e.*, d.nombre AS dep_nombre, d.color AS dep_color, r.nombre AS resp_nombre
    FROM rrhh_empleados e
    LEFT JOIN rrhh_departamentos d ON d.id = e.departamento_id
    LEFT JOIN rrhh_empleados r ON r.id = e.responsable_id
    WHERE e.id = ?');
$st->execute([$id]);
$e = $st->fetch(PDO::FETCH_ASSOC);

if (!$e): ?>
<section id="rrhh-empleado-detalle" class="p-4 md:p-6 space-y-4">
  <div class="bg-surface rounded-xl border border-secondary/10 shadow-xs p-8 text-center">
    <i data-lucide="user-round-x" class="w-8 h-8 mx-auto text-tertiary mb-2"></i>
    <p class="text-sm text-secondary">Empleado no encontrado (puede haber sido eliminado).</p>
    <a href="router.php?view=rrhh_empleados" hx-get="router.php?view=rrhh_empleados" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
       class="<?= s(ui_button_classes('secondary', 'sm')) ?> mt-4">
      <i data-lucide="arrow-left" class="w-4 h-4"></i> Volver a Empleados</a>
  </div>
  <script data-fragment-script="recursos-humanos-empleado-detalle-1">if (window.lucide) lucide.createIcons();</script>
</section>
<?php return; endif;

$estadosBadge = ['activo' => 'success', 'baja' => 'warning', 'inactivo' => 'neutral'];
$etiquetas = array_values(array_filter(array_map('trim', explode(',', (string)($e['etiquetas'] ?? '')))));
$fotoUrl   = !empty($e['foto_path']) ? rrhh_file_url((string)$e['foto_path']) : '';
$inicial   = function_exists('mb_substr') ? mb_substr((string)$e['nombre'], 0, 1) : substr((string)$e['nombre'], 0, 1);
$balance   = rrhh_balance_vacaciones($pdo, $e);
$fichadorOn = rrhh_fichador_activo($pdo);
$userId    = (int)($e['user_id'] ?? 0);
$hoy       = date('Y-m-d');

$fEs = static function (?string $ymd): string {
    if (!$ymd) return '—';
    $t = strtotime($ymd);
    return $t ? date('d/m/Y', $t) : (string)$ymd;
};
$fEsHora = static function (?string $dt): string {
    if (!$dt) return '—';
    $t = strtotime($dt);
    return $t ? date('d/m/Y H:i', $t) : (string)$dt;
};
$tabUrl = fn(string $t) => 'router.php?view=rrhh_empleado_detalle&id=' . $id . '&tab=' . $t;

$labelCls = s(ui_field_label_classes());
$rowDl = static function (string $label, string $valueHtml): string {
    return '<div class="flex justify-between gap-3 py-1.5 border-b border-secondary/10 last:border-0">
              <dt class="text-[12px] text-secondary shrink-0">' . s($label) . '</dt>
              <dd class="text-[12px] font-medium text-primary text-right">' . ($valueHtml !== '' ? $valueHtml : '—') . '</dd></div>';
};
?>
<section id="rrhh-empleado-detalle" class="p-4 md:p-6 space-y-4" x-data="{ fotoOpen: false }">

  <!-- ── Cabecera ─────────────────────────────────────────────────────────── -->
  <div class="bg-surface rounded-xl border border-secondary/10 shadow-xs p-4">
    <div class="flex flex-wrap items-start justify-between gap-4">
      <div class="flex items-start gap-4">
        <a href="router.php?view=rrhh_empleados" hx-get="router.php?view=rrhh_empleados" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
           class="<?= s(ui_button_classes('secondary', 'sm', true)) ?> mt-1 shrink-0">
          <i data-lucide="arrow-left" class="w-3.5 h-3.5"></i>
        </a>
        <div class="w-16 h-16 md:w-20 md:h-20 rounded-xl border border-secondary/10 bg-neutral/50 flex items-center justify-center overflow-hidden shrink-0">
          <?php if ($fotoUrl !== ''): ?>
            <img src="<?php echo s($fotoUrl); ?>" alt="Foto de <?php echo s($e['nombre']); ?>" class="w-full h-full object-cover">
          <?php else: ?>
            <span data-ds-accent="primary" data-ds-accent-role="text" class="text-2xl font-bold"><?php echo s(strtoupper((string)$inicial)); ?></span>
          <?php endif; ?>
        </div>
        <div>
          <h1 class="text-lg font-semibold text-primary"><?php echo s($e['nombre']); ?></h1>
          <p class="text-[12px] text-secondary"><?php echo s((string)($e['puesto'] ?: 'Sin puesto definido')); ?></p>
          <div class="flex flex-wrap items-center gap-1.5 mt-1.5">
            <?php if (!empty($e['dep_nombre'])): ?>
            <a href="router.php?view=rrhh_empleados&departamento_id=<?php echo (int)$e['departamento_id']; ?>"
               hx-get="router.php?view=rrhh_empleados&departamento_id=<?php echo (int)$e['departamento_id']; ?>"
               hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
               class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[11px] font-semibold text-white hover:opacity-85"
               style="background-color: <?php echo s((string)($e['dep_color'] ?: '#6366f1')); ?>">
              <i data-lucide="building-2" class="w-3 h-3"></i> <?php echo s($e['dep_nombre']); ?></a>
            <?php endif; ?>
            <span data-ds-component="badge" data-ds-accent="<?php echo s($estadosBadge[$e['estado']] ?? 'neutral'); ?>" data-ds-accent-role="badge" class="<?= s(ui_badge_classes('neutral', 'soft', 'sm', true)) ?>">
              <?php echo s(rrhh_estados_empleado()[$e['estado']] ?? $e['estado']); ?></span>
            <?php foreach ($etiquetas as $tg): ?>
            <span data-ds-component="badge" data-ds-accent="neutral" data-ds-accent-role="badge" class="<?= s(ui_badge_classes('neutral', 'soft', 'sm', true)) ?>"><?php echo s($tg); ?></span>
            <?php endforeach; ?>
          </div>
        </div>
      </div>
      <div class="flex flex-wrap items-center gap-2">
        <a href="router.php?view=rrhh_empleado_form&id=<?php echo $id; ?>" hx-get="router.php?view=rrhh_empleado_form&id=<?php echo $id; ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
           class="<?= s(ui_button_classes('primary', 'sm')) ?>">
          <i data-lucide="pencil" class="w-4 h-4"></i> Editar</a>
        <button type="button" @click="fotoOpen = !fotoOpen"
                class="<?= s(ui_button_classes('secondary', 'sm')) ?>">
          <i data-lucide="camera" class="w-4 h-4"></i> Cambiar foto</button>
        <a href="<?php echo s($tabUrl('ausencias')); ?>" hx-get="<?php echo s($tabUrl('ausencias')); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
           class="<?= s(ui_button_classes('secondary', 'sm')) ?>">
          <i data-lucide="calendar-plus" class="w-4 h-4"></i> Solicitar ausencia</a>
        <a href="<?php echo s($tabUrl('notas')); ?>" hx-get="<?php echo s($tabUrl('notas')); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
           class="<?= s(ui_button_classes('secondary', 'sm')) ?>">
          <i data-lucide="sticky-note" class="w-4 h-4"></i> Añadir nota</a>
        <a href="<?php echo s($tabUrl('documentos')); ?>" hx-get="<?php echo s($tabUrl('documentos')); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
           class="<?= s(ui_button_classes('secondary', 'sm')) ?>">
          <i data-lucide="file-plus-2" class="w-4 h-4"></i> Añadir documento</a>
      </div>
    </div>

    <!-- Form inline "Cambiar foto" -->
    <div x-show="fotoOpen" x-cloak x-transition.opacity.duration.150ms class="mt-3 pt-3 border-t border-secondary/10">
      <form class="flex flex-wrap items-end gap-2" enctype="multipart/form-data"
            hx-post="router.php?view=rrhh_empleado_detalle&action=empleado_foto&id=<?php echo $id; ?>&tab=<?php echo s($tab); ?>"
            hx-encoding="multipart/form-data" hx-target="#main-content" hx-swap="innerHTML">
        <div>
          <label class="<?php echo $labelCls; ?>">Nueva foto (jpg, png, webp)</label>
          <input type="file" name="foto" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp"
                 data-core-filepond data-core-filepond-store-as-file="true" data-core-filepond-instant-upload="false"
                 data-core-filepond-accepted-file-types="image/jpeg,image/png,image/webp"
                 data-core-filepond-expected-types="Admite JPG, PNG y WEBP">
        </div>
        <button type="submit" class="<?= s(ui_button_classes('primary', 'sm')) ?>">Subir foto</button>
        <?php if ($fotoUrl !== ''): ?>
        <button type="submit" name="quitar" value="1" hx-confirm="¿Quitar la foto actual del empleado?"
                class="<?= s(ui_button_classes('danger', 'sm')) ?>">Quitar foto</button>
        <?php endif; ?>
        <button type="button" @click="fotoOpen = false" class="<?= s(ui_button_classes('secondary', 'sm')) ?>">Cancelar</button>
      </form>
    </div>
  </div>

  <!-- ── Resumen IA ───────────────────────────────────────────────────────── -->
  <div class="bg-surface rounded-xl border border-secondary/10 shadow-xs p-4">
    <div class="flex items-center justify-between gap-3">
      <h3 class="text-[13px] font-semibold text-primary flex items-center gap-2">
        <i data-lucide="sparkles" data-ds-accent="primary" data-ds-accent-role="text" class="w-4 h-4"></i> Resumen IA
      </h3>
      <button type="button" data-rrhh-ai-btn="<?php echo $id; ?>"
              class="<?= s(ui_button_classes('secondary', 'sm')) ?>">
        <i data-lucide="wand-sparkles" class="w-3.5 h-3.5"></i> Generar resumen
      </button>
    </div>
    <div id="rrhh-ai-result" class="mt-2 hidden">
      <p id="rrhh-ai-text" class="text-[12px] text-primary leading-relaxed"></p>
      <div id="rrhh-ai-riesgo" data-ds-tone="warning" class="hidden mt-2 rounded-lg bg-surface border border-secondary/10 px-3 py-2 text-[12px]"></div>
    </div>
    <div id="rrhh-ai-loading" class="mt-2 hidden items-center gap-2 text-[12px] text-secondary">
      <span class="w-3.5 h-3.5 border-2 border-primary border-t-transparent rounded-full animate-spin inline-block"></span>
      Analizando la ficha del empleado…
    </div>
  </div>

  <!-- ── Pestañas ─────────────────────────────────────────────────────────── -->
  <div class="border-b border-secondary/10 flex flex-wrap gap-1 overflow-x-auto">
    <?php foreach ($tabs as $tk => [$tl, $ti]): $active = $tk === $tab; ?>
    <a href="<?php echo s($tabUrl($tk)); ?>" hx-get="<?php echo s($tabUrl($tk)); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
       <?php echo ui_selected_attribute($active, 'current'); ?>
       class="<?= s(ui_selectable_classes('tab')) ?> inline-flex items-center gap-1.5 px-3 py-2 text-[12px] font-semibold border-b-2 -mb-px whitespace-nowrap">
      <i data-lucide="<?php echo s($ti); ?>" class="w-3.5 h-3.5"></i> <?php echo s($tl); ?>
    </a>
    <?php endforeach; ?>
  </div>

  <?php if ($tab === 'datos'): ?>
  <!-- ════ TAB · Datos ════ -->
  <div class="grid grid-cols-1 xl:grid-cols-2 gap-4">
    <div class="bg-surface rounded-xl border border-secondary/10 shadow-xs p-4">
      <h3 class="text-[13px] font-semibold text-primary mb-2 flex items-center gap-2">
        <i data-lucide="id-card" data-ds-accent="primary" data-ds-accent-role="text" class="w-4 h-4"></i> Datos personales</h3>
      <dl>
        <?php
        echo $rowDl('Nombre completo', '<span class="font-semibold">' . s($e['nombre']) . '</span>');
        echo $rowDl('DNI / NIE', s($e['dni']));
        echo $rowDl('Fecha de nacimiento', s($fEs($e['fecha_nacimiento'])));
        echo $rowDl('Teléfono', $e['telefono'] ? '<a data-ds-accent="primary" data-ds-accent-role="text" class="hover:underline" href="tel:' . s($e['telefono']) . '">' . s($e['telefono']) . '</a>' : '—');
        echo $rowDl('Email', '<a data-ds-accent="primary" data-ds-accent-role="text" class="hover:underline" href="mailto:' . s($e['email']) . '">' . s($e['email']) . '</a>');
        echo $rowDl('Dirección', s((string)($e['direccion'] ?? '')));
        ?>
      </dl>
    </div>
    <div class="bg-surface rounded-xl border border-secondary/10 shadow-xs p-4">
      <h3 class="text-[13px] font-semibold text-primary mb-2 flex items-center gap-2">
        <i data-lucide="network" data-ds-accent="primary" data-ds-accent-role="text" class="w-4 h-4"></i> Organización</h3>
      <dl>
        <?php
        echo $rowDl('Departamento', $e['dep_nombre']
            ? '<a data-ds-accent="primary" data-ds-accent-role="text" class="hover:underline" href="router.php?view=rrhh_empleados&departamento_id=' . (int)$e['departamento_id'] . '" hx-get="router.php?view=rrhh_empleados&departamento_id=' . (int)$e['departamento_id'] . '" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true">' . s($e['dep_nombre']) . '</a>'
            : '—');
        echo $rowDl('Puesto', s((string)($e['puesto'] ?? '')));
        echo $rowDl('Responsable directo', $e['responsable_id']
            ? '<a data-ds-accent="primary" data-ds-accent-role="text" class="hover:underline" href="router.php?view=rrhh_empleado_detalle&id=' . (int)$e['responsable_id'] . '" hx-get="router.php?view=rrhh_empleado_detalle&id=' . (int)$e['responsable_id'] . '" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true">' . s((string)($e['resp_nombre'] ?? 'Empleado #' . (int)$e['responsable_id'])) . '</a>'
            : '—');
        echo $rowDl('Estado', s(rrhh_estados_empleado()[$e['estado']] ?? $e['estado']));
        echo $rowDl('Etiquetas', s((string)($e['etiquetas'] ?? '')));
        echo $rowDl('Usuario vinculado', $userId > 0 ? 'ID ' . $userId . ($fichadorOn ? ' · fichador activo' : '') : 'Sin vincular');
        ?>
      </dl>
    </div>
    <div class="bg-surface rounded-xl border border-secondary/10 shadow-xs p-4">
      <h3 class="text-[13px] font-semibold text-primary mb-2 flex items-center gap-2">
        <i data-lucide="file-signature" data-ds-accent="primary" data-ds-accent-role="text" class="w-4 h-4"></i> Contrato y retribución</h3>
      <dl>
        <?php
        echo $rowDl('Tipo de contrato', s(rrhh_tipos_contrato()[$e['tipo_contrato']] ?? $e['tipo_contrato']));
        echo $rowDl('Fecha de alta', s($fEs($e['fecha_alta'])));
        echo $rowDl('Fin de contrato', s($fEs($e['fecha_fin_contrato'])));
        echo $rowDl('Fin de periodo de prueba', s($fEs($e['fecha_fin_prueba'])));
        echo $rowDl('Salario base anual', $e['salario_base'] !== null && $e['salario_base'] !== ''
            ? '<span class="font-semibold">' . s(number_format((float)$e['salario_base'], 2, ',', '.')) . ' €</span> <span class="text-tertiary">(informativo)</span>'
            : '—');
        ?>
      </dl>
    </div>
    <div class="bg-surface rounded-xl border border-secondary/10 shadow-xs p-4">
      <h3 class="text-[13px] font-semibold text-primary mb-2 flex items-center gap-2">
        <i data-lucide="palmtree" data-ds-accent="primary" data-ds-accent-role="text" class="w-4 h-4"></i> Vacaciones <?php echo (int)date('Y'); ?></h3>
      <?php
      $pctUsado = $balance['total'] > 0 ? min(100, round($balance['usados'] / $balance['total'] * 100)) : 0;
      $pctPend  = $balance['total'] > 0 ? min(100 - $pctUsado, round($balance['pendientes'] / $balance['total'] * 100)) : 0;
      ?>
      <div class="grid grid-cols-4 gap-2 text-center mb-3">
        <div><p class="text-lg font-bold text-primary"><?php echo s((string)$balance['total']); ?></p><p class="text-[10px] text-secondary uppercase tracking-wide">Total</p></div>
        <div><p data-ds-accent="info" data-ds-accent-role="value" class="text-lg font-bold"><?php echo s((string)$balance['usados']); ?></p><p class="text-[10px] text-secondary uppercase tracking-wide">Usados</p></div>
        <div><p data-ds-accent="warning" data-ds-accent-role="value" class="text-lg font-bold"><?php echo s((string)$balance['pendientes']); ?></p><p class="text-[10px] text-secondary uppercase tracking-wide">Pendientes</p></div>
        <div><p data-ds-accent="success" data-ds-accent-role="value" class="text-lg font-bold"><?php echo s((string)$balance['restantes']); ?></p><p class="text-[10px] text-secondary uppercase tracking-wide">Restantes</p></div>
      </div>
      <div data-ds-component="progress" class="w-full h-2.5 rounded-full bg-neutral overflow-hidden flex">
        <div data-ds-accent="info" data-ds-accent-role="indicator" style="width: <?php echo $pctUsado; ?>%"></div>
        <div data-ds-accent="warning" data-ds-accent-role="indicator" style="width: <?php echo $pctPend; ?>%"></div>
      </div>
      <p class="mt-1.5 text-[10px] text-tertiary">Barra: días aprobados + pendientes de aprobar sobre el total anual.</p>
    </div>
  </div>

  <?php elseif ($tab === 'documentos'): ?>
  <!-- ════ TAB · Documentos ════ -->
  <?php
  $docs = $pdo->prepare('SELECT * FROM rrhh_documentos WHERE empleado_id = ? ORDER BY created_at DESC, id DESC');
  $docs->execute([$id]);
  $docs = $docs->fetchAll(PDO::FETCH_ASSOC);
  $tiposDoc = rrhh_tipos_documento();
  ?>
  <div class="grid grid-cols-1 xl:grid-cols-3 gap-4">
    <div class="xl:col-span-2 bg-surface rounded-xl border border-secondary/10 shadow-xs overflow-hidden">
      <h3 class="text-[13px] font-semibold text-primary px-4 pt-4 pb-2 flex items-center gap-2">
        <i data-lucide="folder-open" data-ds-accent="primary" data-ds-accent-role="text" class="w-4 h-4"></i> Documentos (<?php echo count($docs); ?>)</h3>
      <div class="overflow-x-auto">
        <table class="w-full text-[12px]">
          <thead class="bg-neutral/50 border-y border-secondary/10">
            <tr>
              <th class="px-4 py-1.5 text-left text-[10px] font-semibold uppercase tracking-wide text-secondary">Nombre</th>
              <th class="px-3 py-1.5 text-left text-[10px] font-semibold uppercase tracking-wide text-secondary">Tipo</th>
              <th class="px-3 py-1.5 text-left text-[10px] font-semibold uppercase tracking-wide text-secondary">Periodo</th>
              <th class="px-3 py-1.5 text-left text-[10px] font-semibold uppercase tracking-wide text-secondary">Caducidad</th>
              <th class="px-3 py-1.5 text-right text-[10px] font-semibold uppercase tracking-wide text-secondary">Tamaño</th>
              <th class="px-3 py-1.5 text-left text-[10px] font-semibold uppercase tracking-wide text-secondary">Subido por</th>
              <th class="px-3 py-1.5 text-left text-[10px] font-semibold uppercase tracking-wide text-secondary">Fecha</th>
              <th class="px-3 py-1.5"></th>
            </tr>
          </thead>
          <tbody>
            <?php if (!$docs): ?>
            <tr><td colspan="8" class="px-4 py-6 text-center text-tertiary">Sin documentos todavía. Sube el primero con el formulario.</td></tr>
            <?php endif; ?>
            <?php foreach ($docs as $doc):
                $caducado = !empty($doc['fecha_caducidad']) && $doc['fecha_caducidad'] < $hoy;
                $kb = $doc['size_bytes'] !== null ? round(((int)$doc['size_bytes']) / 1024) : null; ?>
            <tr class="border-b border-secondary/10 last:border-0 hover:bg-neutral/50">
              <td class="px-4 py-2 font-medium text-primary"><?php echo s($doc['nombre']); ?></td>
              <td class="px-3 py-2 text-secondary"><?php echo s($tiposDoc[$doc['tipo']] ?? $doc['tipo']); ?></td>
              <td class="px-3 py-2 text-secondary"><?php echo s((string)($doc['periodo'] ?: '—')); ?></td>
              <td class="px-3 py-2">
                <?php if (!empty($doc['fecha_caducidad'])): ?>
          <span data-ds-component="badge" data-ds-accent="<?php echo $caducado ? 'danger' : 'neutral'; ?>" data-ds-accent-role="badge" class="<?= s(ui_badge_classes('neutral', 'soft', 'sm', true)) ?>">
                    <?php echo s($fEs($doc['fecha_caducidad'])); echo $caducado ? ' · caducado' : ''; ?></span>
                <?php else: ?>—<?php endif; ?>
              </td>
              <td class="px-3 py-2 text-right text-secondary"><?php echo $kb !== null ? s((string)$kb) . ' KB' : '—'; ?></td>
              <td class="px-3 py-2 text-secondary"><?php echo s((string)($doc['subido_por'] ?: '—')); ?></td>
              <td class="px-3 py-2 whitespace-nowrap text-secondary"><?php echo s($fEsHora($doc['created_at'])); ?></td>
              <td class="px-3 py-2 whitespace-nowrap text-right">
                <a href="<?php echo s(rrhh_file_url((string)$doc['file_path'])); ?>" target="_blank" title="Ver / descargar"
                   class="<?= s(ui_button_classes('ghost', 'sm', true)) ?>">
                  <i data-lucide="download" class="w-4 h-4"></i></a>
                <form class="inline" hx-post="router.php?view=rrhh_empleado_detalle&action=documento_delete&id=<?php echo $id; ?>&tab=documentos"
                      hx-target="#main-content" hx-swap="innerHTML"
                      hx-confirm="¿Eliminar el documento «<?php echo s($doc['nombre']); ?>»? Se borrará también el fichero.">
                  <input type="hidden" name="doc_id" value="<?php echo (int)$doc['id']; ?>">
                  <button type="submit" title="Eliminar" class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?> inline-flex">
                    <i data-lucide="trash-2" class="w-4 h-4"></i></button>
                </form>
              </td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>

    <div class="bg-surface rounded-xl border border-secondary/10 shadow-xs p-4 h-fit" x-data="{ tipoDoc: '<?php echo s((string)($old['tipo'] ?? 'otro')); ?>' }">
      <h3 class="text-[13px] font-semibold text-primary mb-3 flex items-center gap-2">
        <i data-lucide="file-plus-2" data-ds-accent="primary" data-ds-accent-role="text" class="w-4 h-4"></i> Subir documento</h3>
      <form class="space-y-3" enctype="multipart/form-data"
            hx-post="router.php?view=rrhh_empleado_detalle&action=documento_upload&id=<?php echo $id; ?>&tab=documentos"
            hx-encoding="multipart/form-data" hx-target="#main-content" hx-swap="innerHTML">
        <div>
          <label class="<?php echo $labelCls; ?>">Fichero * <span class="font-normal text-tertiary">(pdf, jpg, png, webp, doc, docx)</span></label>
          <input type="file" name="documento" required accept=".pdf,.jpg,.jpeg,.png,.webp,.doc,.docx"
                 data-core-filepond data-core-filepond-store-as-file="true" data-core-filepond-instant-upload="false"
                 data-core-filepond-accepted-file-types="application/pdf,image/jpeg,image/png,image/webp,application/msword,application/vnd.openxmlformats-officedocument.wordprocessingml.document"
                 data-core-filepond-expected-types="Admite PDF, JPG, PNG, WEBP, DOC y DOCX">
        </div>
        <div>
          <label class="<?php echo $labelCls; ?>">Nombre del documento</label>
          <input type="text" name="nombre" value="<?php echo s((string)($old['nombre'] ?? '')); ?>" placeholder="Se toma del fichero si se deja vacío" class="<?= s(ui_field_classes('text')) ?>">
        </div>
        <div>
          <label class="<?php echo $labelCls; ?>">Tipo</label>
          <select name="tipo" x-model="tipoDoc" data-core-select class="<?= s(ui_field_classes('select')) ?>">
            <?php foreach ($tiposDoc as $k => $l): ?>
            <option value="<?php echo s($k); ?>"><?php echo s($l); ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div x-show="tipoDoc === 'nomina'" x-cloak x-transition.opacity.duration.150ms>
          <label class="<?php echo $labelCls; ?>">Periodo de la nómina</label>
          <input type="month" name="periodo" value="<?php echo s((string)($old['periodo'] ?? date('Y-m'))); ?>" class="<?= s(ui_field_classes('text')) ?>">
        </div>
        <div>
          <label class="<?php echo $labelCls; ?>">Fecha de caducidad <span class="font-normal text-tertiary">(DNI, certificados…)</span></label>
          <input type="date" name="fecha_caducidad" value="<?php echo s((string)($old['fecha_caducidad'] ?? '')); ?>" class="<?= s(ui_field_classes('text')) ?>">
        </div>
        <button type="submit" class="<?= s(ui_button_classes('primary', 'md')) ?> w-full justify-center">
          <i data-lucide="upload" class="w-4 h-4"></i> Subir documento</button>
      </form>
    </div>
  </div>

  <?php elseif ($tab === 'ausencias'): ?>
  <!-- ════ TAB · Ausencias ════ -->
  <?php
  $aus = $pdo->prepare('SELECT * FROM rrhh_ausencias WHERE empleado_id = ? ORDER BY fecha_inicio DESC, id DESC LIMIT 100');
  $aus->execute([$id]);
  $aus = $aus->fetchAll(PDO::FETCH_ASSOC);
  $ausBadge = ['pendiente' => 'warning', 'aprobada' => 'success', 'rechazada' => 'danger'];
  ?>
  <div class="grid grid-cols-1 xl:grid-cols-3 gap-4">
    <div class="xl:col-span-2 space-y-4">
      <div class="bg-surface rounded-xl border border-secondary/10 shadow-xs p-4">
        <div class="flex items-center justify-between mb-2">
          <h3 class="text-[13px] font-semibold text-primary flex items-center gap-2">
            <i data-lucide="palmtree" data-ds-accent="primary" data-ds-accent-role="text" class="w-4 h-4"></i> Saldo de vacaciones <?php echo (int)date('Y'); ?></h3>
          <a href="router.php?view=rrhh_ausencias" hx-get="router.php?view=rrhh_ausencias" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
             data-ds-accent="primary" data-ds-accent-role="text" class="text-[12px] font-semibold hover:underline">Gestionar ausencias →</a>
        </div>
        <div class="grid grid-cols-4 gap-2 text-center">
          <div class="rounded-lg bg-neutral/50 py-2"><p class="text-lg font-bold text-primary"><?php echo s((string)$balance['total']); ?></p><p class="text-[10px] text-secondary uppercase tracking-wide">Total</p></div>
          <div data-ds-tone="info" class="rounded-lg bg-surface py-2"><p data-ds-accent="info" data-ds-accent-role="value" class="text-lg font-bold"><?php echo s((string)$balance['usados']); ?></p><p class="text-[10px] text-secondary uppercase tracking-wide">Usados</p></div>
          <div data-ds-tone="warning" class="rounded-lg bg-surface py-2"><p data-ds-accent="warning" data-ds-accent-role="value" class="text-lg font-bold"><?php echo s((string)$balance['pendientes']); ?></p><p class="text-[10px] text-secondary uppercase tracking-wide">Pendientes</p></div>
          <div data-ds-tone="success" class="rounded-lg bg-surface py-2"><p data-ds-accent="success" data-ds-accent-role="value" class="text-lg font-bold"><?php echo s((string)$balance['restantes']); ?></p><p class="text-[10px] text-secondary uppercase tracking-wide">Restantes</p></div>
        </div>
      </div>

      <div class="bg-surface rounded-xl border border-secondary/10 shadow-xs overflow-hidden">
        <h3 class="text-[13px] font-semibold text-primary px-4 pt-4 pb-2 flex items-center gap-2">
          <i data-lucide="calendar-off" data-ds-accent="primary" data-ds-accent-role="text" class="w-4 h-4"></i> Ausencias registradas (<?php echo count($aus); ?>)</h3>
        <div class="overflow-x-auto">
          <table class="w-full text-[12px]">
            <thead class="bg-neutral/50 border-y border-secondary/10">
              <tr>
                <th class="px-4 py-1.5 text-left text-[10px] font-semibold uppercase tracking-wide text-secondary">Tipo</th>
                <th class="px-3 py-1.5 text-left text-[10px] font-semibold uppercase tracking-wide text-secondary">Fechas</th>
                <th class="px-3 py-1.5 text-right text-[10px] font-semibold uppercase tracking-wide text-secondary">Días</th>
                <th class="px-3 py-1.5 text-left text-[10px] font-semibold uppercase tracking-wide text-secondary">Estado</th>
                <th class="px-3 py-1.5 text-left text-[10px] font-semibold uppercase tracking-wide text-secondary">Motivo</th>
                <th class="px-3 py-1.5 text-left text-[10px] font-semibold uppercase tracking-wide text-secondary">Justificante</th>
              </tr>
            </thead>
            <tbody>
              <?php if (!$aus): ?>
              <tr><td colspan="6" class="px-4 py-6 text-center text-tertiary">Sin ausencias registradas.</td></tr>
              <?php endif; ?>
              <?php foreach ($aus as $a): ?>
              <tr class="border-b border-secondary/10 last:border-0 hover:bg-neutral/50">
                <td class="px-4 py-2 font-medium text-primary"><?php echo s(rrhh_tipos_ausencia()[$a['tipo']] ?? $a['tipo']); ?></td>
                <td class="px-3 py-2 whitespace-nowrap text-secondary"><?php echo s($fEs($a['fecha_inicio'])); ?> → <?php echo s($fEs($a['fecha_fin'])); ?></td>
                <td class="px-3 py-2 text-right text-secondary"><?php echo s((string)(float)$a['dias_solicitados']); ?></td>
                <td class="px-3 py-2"><span data-ds-component="badge" data-ds-accent="<?php echo s($ausBadge[$a['estado']] ?? 'neutral'); ?>" data-ds-accent-role="badge" class="<?= s(ui_badge_classes('neutral', 'soft', 'sm', true)) ?>"><?php echo s(rrhh_estados_ausencia()[$a['estado']] ?? $a['estado']); ?></span></td>
                <td class="px-3 py-2 text-secondary max-w-[220px] truncate" title="<?php echo s((string)($a['motivo'] ?? '')); ?>"><?php echo s((string)($a['motivo'] ?: '—')); ?></td>
                <td class="px-3 py-2">
                  <?php if (!empty($a['documento_path'])): ?>
                  <a href="<?php echo s(rrhh_file_url((string)$a['documento_path'])); ?>" target="_blank" data-ds-accent="primary" data-ds-accent-role="text" class="hover:underline inline-flex items-center gap-1">
                    <i data-lucide="paperclip" class="w-3.5 h-3.5"></i> Ver</a>
                  <?php else: ?>—<?php endif; ?>
                </td>
              </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div>
    </div>

    <div id="rrhh-ausencia-form" class="bg-surface rounded-xl border border-secondary/10 shadow-xs p-4 h-fit">
      <h3 class="text-[13px] font-semibold text-primary mb-3 flex items-center gap-2">
        <i data-lucide="calendar-plus" data-ds-accent="primary" data-ds-accent-role="text" class="w-4 h-4"></i> Registrar / solicitar ausencia</h3>
      <form class="space-y-3" enctype="multipart/form-data"
            hx-post="router.php?view=rrhh_empleado_detalle&action=ausencia_save&id=<?php echo $id; ?>&tab=ausencias"
            hx-encoding="multipart/form-data" hx-target="#main-content" hx-swap="innerHTML">
        <input type="hidden" name="empleado_id" value="<?php echo $id; ?>">
        <div>
          <label class="<?php echo $labelCls; ?>">Tipo *</label>
          <select name="tipo" required data-core-select class="<?= s(ui_field_classes('select')) ?>">
            <?php $oldTipoAus = (string)($old['tipo'] ?? 'vacaciones'); foreach (rrhh_tipos_ausencia() as $k => $l): ?>
            <option value="<?php echo s($k); ?>" <?php echo $oldTipoAus === $k ? 'selected' : ''; ?>><?php echo s($l); ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="grid grid-cols-2 gap-2">
          <div>
            <label class="<?php echo $labelCls; ?>">Desde *</label>
            <input type="date" name="fecha_inicio" required value="<?php echo s((string)($old['fecha_inicio'] ?? '')); ?>" class="<?= s(ui_field_classes('text')) ?>" <?php echo isset($errors['fecha_inicio']) ? 'aria-invalid="true"' : ''; ?>>
            <?php if (isset($errors['fecha_inicio'])): ?><p data-ds-accent="danger" data-ds-accent-role="text" class="mt-1 text-[11px]"><?php echo s($errors['fecha_inicio']); ?></p><?php endif; ?>
          </div>
          <div>
            <label class="<?php echo $labelCls; ?>">Hasta *</label>
            <input type="date" name="fecha_fin" required value="<?php echo s((string)($old['fecha_fin'] ?? '')); ?>" class="<?= s(ui_field_classes('text')) ?>" <?php echo isset($errors['fecha_fin']) ? 'aria-invalid="true"' : ''; ?>>
            <?php if (isset($errors['fecha_fin'])): ?><p data-ds-accent="danger" data-ds-accent-role="text" class="mt-1 text-[11px]"><?php echo s($errors['fecha_fin']); ?></p><?php endif; ?>
          </div>
        </div>
        <div>
          <label class="<?php echo $labelCls; ?>">Motivo</label>
          <textarea name="motivo" rows="2" placeholder="Motivo o comentario" class="<?= s(ui_field_classes('textarea')) ?>"><?php echo s((string)($old['motivo'] ?? '')); ?></textarea>
        </div>
        <div>
          <label class="<?php echo $labelCls; ?>">Justificante <span class="font-normal text-tertiary">(opcional)</span></label>
          <input type="file" name="justificante" accept=".pdf,.jpg,.jpeg,.png"
                 data-core-filepond data-core-filepond-store-as-file="true" data-core-filepond-instant-upload="false"
                 data-core-filepond-accepted-file-types="application/pdf,image/jpeg,image/png"
                 data-core-filepond-expected-types="Admite PDF, JPG y PNG">
        </div>
        <p class="text-[10px] text-tertiary">Los días laborables se calculan automáticamente excluyendo fines de semana y festivos.</p>
        <button type="submit" class="<?= s(ui_button_classes('primary', 'md')) ?> w-full justify-center">
          <i data-lucide="send" class="w-4 h-4"></i> Registrar ausencia</button>
      </form>
    </div>
  </div>

  <?php elseif ($tab === 'fichajes'): ?>
  <!-- ════ TAB · Fichajes ════ -->
  <?php if (!$fichadorOn): ?>
  <div data-ds-tone="warning" class="bg-surface border border-secondary/10 rounded-xl p-4 flex items-start gap-3">
    <i data-lucide="alarm-clock-off" data-ds-accent="warning" data-ds-accent-role="text" class="w-5 h-5 shrink-0 mt-0.5"></i>
    <div>
      <p data-ds-accent="warning" data-ds-accent-role="text" class="text-[13px] font-semibold">El módulo Fichador no está activo</p>
      <p class="text-[12px] text-secondary mt-0.5">Activa el módulo Fichador para ver aquí los fichajes y las horas trabajadas de este empleado.</p>
    </div>
  </div>
  <?php elseif ($userId <= 0): ?>
  <div class="bg-neutral/50 border border-secondary/10 rounded-xl p-4 flex items-start gap-3">
    <i data-lucide="link-2-off" class="w-5 h-5 text-tertiary shrink-0 mt-0.5"></i>
    <div>
      <p class="text-[13px] font-semibold text-primary">Empleado sin vincular al fichador</p>
      <p class="text-[12px] text-secondary mt-0.5">Vincula este empleado con su usuario del CRM para ver sus fichajes.
        <a href="router.php?view=rrhh_empleado_form&id=<?php echo $id; ?>" hx-get="router.php?view=rrhh_empleado_form&id=<?php echo $id; ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
           data-ds-accent="primary" data-ds-accent-role="text" class="font-semibold hover:underline">Editar ficha →</a></p>
    </div>
  </div>
  <?php else:
    $resMes = rrhh_fichador_resumen_mensual($pdo, $userId, date('Y-m-01'), date('Y-m-d'));
    $mesAct = $resMes ? $resMes[count($resMes) - 1] : null;
    $entries = $pdo->prepare('SELECT clock_type, clocked_at, notes FROM time_clock_entries WHERE user_id = ? ORDER BY clocked_at DESC, id DESC LIMIT 30');
    $entries->execute([$userId]);
    $entries = $entries->fetchAll(PDO::FETCH_ASSOC);
    $tipoFichaje = [
        'in'          => ['Entrada', 'success', 'log-in'],
        'out'         => ['Salida', 'neutral', 'log-out'],
        'break_start' => ['Inicio pausa', 'warning', 'coffee'],
        'break_end'   => ['Fin pausa', 'info', 'play'],
    ];
  ?>
  <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
    <div class="bg-surface rounded-xl border border-secondary/10 shadow-xs p-4 flex items-center gap-3">
      <span data-ds-tone="info" class="w-9 h-9 rounded-lg bg-surface flex items-center justify-center"><i data-ds-accent="info" data-ds-accent-role="text" data-lucide="clock" class="w-4.5 h-4.5"></i></span>
      <div><p class="text-lg font-bold text-primary"><?php echo $mesAct ? s((string)round(((int)$mesAct['worked']) / 60, 1)) : '0'; ?> h</p>
        <p class="text-[11px] text-secondary">Trabajadas este mes</p></div>
    </div>
    <div class="bg-surface rounded-xl border border-secondary/10 shadow-xs p-4 flex items-center gap-3">
      <span data-ds-tone="success" class="w-9 h-9 rounded-lg bg-surface flex items-center justify-center"><i data-ds-accent="success" data-ds-accent-role="text" data-lucide="timer" class="w-4.5 h-4.5"></i></span>
      <div><p class="text-lg font-bold text-primary"><?php echo $mesAct ? s((string)round(((int)$mesAct['extra']) / 60, 1)) : '0'; ?> h</p>
        <p class="text-[11px] text-secondary">Horas extra este mes</p></div>
    </div>
    <div class="bg-surface rounded-xl border border-secondary/10 shadow-xs p-4 flex items-center gap-3">
      <span data-ds-tone="warning" class="w-9 h-9 rounded-lg bg-surface flex items-center justify-center"><i data-ds-accent="warning" data-ds-accent-role="text" data-lucide="alarm-clock-minus" class="w-4.5 h-4.5"></i></span>
      <div><p class="text-lg font-bold text-primary"><?php echo $mesAct ? s((string)(int)$mesAct['late']) : '0'; ?> min</p>
        <p class="text-[11px] text-secondary">Retrasos acumulados</p></div>
    </div>
  </div>
  <div class="bg-surface rounded-xl border border-secondary/10 shadow-xs overflow-hidden">
    <h3 class="text-[13px] font-semibold text-primary px-4 pt-4 pb-2 flex items-center gap-2">
      <i data-lucide="alarm-clock" data-ds-accent="primary" data-ds-accent-role="text" class="w-4 h-4"></i> Últimos 30 fichajes</h3>
    <div class="overflow-x-auto">
      <table class="w-full text-[12px]">
        <thead class="bg-neutral/50 border-y border-secondary/10">
          <tr>
            <th class="px-4 py-1.5 text-left text-[10px] font-semibold uppercase tracking-wide text-secondary">Fecha y hora</th>
            <th class="px-3 py-1.5 text-left text-[10px] font-semibold uppercase tracking-wide text-secondary">Tipo</th>
            <th class="px-3 py-1.5 text-left text-[10px] font-semibold uppercase tracking-wide text-secondary">Notas</th>
          </tr>
        </thead>
        <tbody>
          <?php if (!$entries): ?>
          <tr><td colspan="3" class="px-4 py-6 text-center text-tertiary">Este usuario aún no tiene fichajes registrados.</td></tr>
          <?php endif; ?>
          <?php foreach ($entries as $en): $tf = $tipoFichaje[$en['clock_type']] ?? ['?', 'neutral', 'circle-help']; ?>
          <tr class="border-b border-secondary/10 last:border-0 hover:bg-neutral/50">
            <td class="px-4 py-2 whitespace-nowrap text-secondary"><?php echo s($fEsHora($en['clocked_at'])); ?></td>
            <td class="px-3 py-2"><span data-ds-component="badge" data-ds-accent="<?php echo s($tf[1]); ?>" data-ds-accent-role="badge" class="<?php echo s(ui_badge_classes('neutral', 'soft', 'sm', true)); ?>">
              <i data-lucide="<?php echo s($tf[2]); ?>" class="w-3 h-3"></i> <?php echo s($tf[0]); ?></span></td>
            <td class="px-3 py-2 text-secondary"><?php echo s((string)($en['notes'] ?: '—')); ?></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
  <?php endif; ?>

  <?php elseif ($tab === 'evaluaciones'): ?>
  <!-- ════ TAB · Evaluaciones ════ -->
  <?php
  $evs = $pdo->prepare('SELECT ev.*, x.nombre AS evaluador_nombre,
      (SELECT COUNT(*) FROM rrhh_evaluacion_objetivos o WHERE o.evaluacion_id = ev.id) AS obj_total,
      (SELECT COUNT(*) FROM rrhh_evaluacion_objetivos o WHERE o.evaluacion_id = ev.id AND o.estado = \'cumplido\') AS obj_ok
      FROM rrhh_evaluaciones ev
      LEFT JOIN rrhh_empleados x ON x.id = ev.evaluador_id
      WHERE ev.empleado_id = ? ORDER BY ev.fecha DESC, ev.id DESC');
  $evs->execute([$id]);
  $evs = $evs->fetchAll(PDO::FETCH_ASSOC);
  $chartData = [];
  foreach (array_reverse($evs) as $ev) $chartData[] = ['fecha' => (string)$ev['fecha'], 'periodo' => (string)$ev['periodo'], 'p' => (int)$ev['puntuacion']];
  ?>
  <div class="grid grid-cols-1 xl:grid-cols-3 gap-4">
    <div class="xl:col-span-2 bg-surface rounded-xl border border-secondary/10 shadow-xs overflow-hidden">
      <div class="flex items-center justify-between px-4 pt-4 pb-2">
        <h3 class="text-[13px] font-semibold text-primary flex items-center gap-2">
          <i data-lucide="star" data-ds-accent="primary" data-ds-accent-role="text" class="w-4 h-4"></i> Evaluaciones (<?php echo count($evs); ?>)</h3>
        <a href="router.php?view=rrhh_evaluaciones&empleado_id=<?php echo $id; ?>&nueva=1"
           hx-get="router.php?view=rrhh_evaluaciones&empleado_id=<?php echo $id; ?>&nueva=1" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
           class="<?= s(ui_button_classes('primary', 'sm')) ?>">
          <i data-lucide="plus" class="w-3.5 h-3.5"></i> Nueva evaluación</a>
      </div>
      <div class="overflow-x-auto">
        <table class="w-full text-[12px]">
          <thead class="bg-neutral/50 border-y border-secondary/10">
            <tr>
              <th class="px-4 py-1.5 text-left text-[10px] font-semibold uppercase tracking-wide text-secondary">Fecha</th>
              <th class="px-3 py-1.5 text-left text-[10px] font-semibold uppercase tracking-wide text-secondary">Periodo</th>
              <th class="px-3 py-1.5 text-left text-[10px] font-semibold uppercase tracking-wide text-secondary">Evaluador</th>
              <th class="px-3 py-1.5 text-left text-[10px] font-semibold uppercase tracking-wide text-secondary">Puntuación</th>
              <th class="px-3 py-1.5 text-left text-[10px] font-semibold uppercase tracking-wide text-secondary">Objetivos</th>
            </tr>
          </thead>
          <tbody>
            <?php if (!$evs): ?>
            <tr><td colspan="5" class="px-4 py-6 text-center text-tertiary">Sin evaluaciones registradas todavía.</td></tr>
            <?php endif; ?>
            <?php foreach ($evs as $ev): $p = (int)$ev['puntuacion']; $stars = (int)round($p / 2); ?>
            <tr class="border-b border-secondary/10 last:border-0 hover:bg-neutral/50">
              <td class="px-4 py-2 whitespace-nowrap text-secondary"><?php echo s($fEs($ev['fecha'])); ?></td>
              <td class="px-3 py-2 font-medium text-primary"><?php echo s($ev['periodo']); ?></td>
              <td class="px-3 py-2 text-secondary"><?php echo s((string)($ev['evaluador_nombre'] ?: '—')); ?></td>
              <td class="px-3 py-2">
                <div class="flex items-center gap-2">
                  <span data-ds-accent="<?php echo $p >= 7 ? 'success' : ($p >= 5 ? 'warning' : 'danger'); ?>" data-ds-accent-role="text" class="text-[13px] leading-none" title="<?php echo $p; ?>/10"><?php
                    echo str_repeat('★', max(0, min(5, $stars))) . str_repeat('☆', max(0, 5 - $stars)); ?></span>
                  <span data-ds-accent="<?php echo $p >= 7 ? 'success' : ($p >= 5 ? 'warning' : 'danger'); ?>" data-ds-accent-role="value" class="font-semibold"><?php echo $p; ?>/10</span>
                  <span data-ds-component="progress" class="<?= htmlspecialchars(ui_badge_classes('neutral', 'soft', 'sm'), ENT_QUOTES) ?> w-16 overflow-hidden inline-block">
                    <span data-ds-accent="<?php echo $p >= 7 ? 'success' : ($p >= 5 ? 'warning' : 'danger'); ?>" data-ds-accent-role="indicator" class="block h-full" style="width: <?php echo $p * 10; ?>%"></span></span>
                </div>
              </td>
              <td class="px-3 py-2 text-secondary">
                <?php echo (int)$ev['obj_total'] > 0 ? (int)$ev['obj_ok'] . ' de ' . (int)$ev['obj_total'] . ' cumplidos' : '—'; ?></td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
    <div class="bg-surface rounded-xl border border-secondary/10 shadow-xs p-4">
      <h3 class="text-[13px] font-semibold text-primary mb-2 flex items-center gap-2">
        <i data-lucide="trending-up" data-ds-accent="primary" data-ds-accent-role="text" class="w-4 h-4"></i> Evolución de la puntuación</h3>
      <?php if (count($chartData) >= 2): ?>
      <div id="rrhh-eval-chart" style="height: 220px" data-chart='<?php echo s(json_encode($chartData, JSON_UNESCAPED_UNICODE)); ?>'></div>
      <?php else: ?>
      <p class="text-[12px] text-tertiary py-6 text-center">Se necesitan al menos dos evaluaciones para dibujar la evolución.</p>
      <?php endif; ?>
    </div>
  </div>

  <?php elseif ($tab === 'notas'): ?>
  <!-- ════ TAB · Notas ════ -->
  <?php
  $notas = $pdo->prepare('SELECT * FROM rrhh_notas WHERE empleado_id = ? ORDER BY created_at DESC, id DESC');
  $notas->execute([$id]);
  $notas = $notas->fetchAll(PDO::FETCH_ASSOC);
  ?>
  <div class="grid grid-cols-1 xl:grid-cols-3 gap-4">
    <div class="xl:col-span-2 space-y-3">
      <?php if (!$notas): ?>
      <div class="bg-surface rounded-xl border border-secondary/10 shadow-xs p-6 text-center text-[12px] text-tertiary">Sin notas internas todavía.</div>
      <?php endif; ?>
      <?php foreach ($notas as $n): ?>
      <div class="bg-surface rounded-xl border border-secondary/10 shadow-xs p-4">
        <div class="flex items-start justify-between gap-3">
          <div class="flex items-center gap-2">
            <span class="<?= htmlspecialchars(ui_badge_classes('info', 'soft', 'sm'), ENT_QUOTES) ?> w-7 h-7 flex justify-center">
              <?php $ai = trim((string)($n['autor'] ?? '')); echo s(strtoupper($ai !== '' ? substr($ai, 0, 1) : '?')); ?></span>
            <div>
              <p class="text-[12px] font-semibold text-primary"><?php echo s((string)($n['autor'] ?: 'Sin autor')); ?></p>
              <p class="text-[10px] text-tertiary"><?php echo s($fEsHora($n['created_at'])); ?></p>
            </div>
          </div>
          <form hx-post="router.php?view=rrhh_empleado_detalle&action=nota_delete&id=<?php echo $id; ?>&tab=notas"
                hx-target="#main-content" hx-swap="innerHTML" hx-confirm="¿Eliminar esta nota?">
            <input type="hidden" name="nota_id" value="<?php echo (int)$n['id']; ?>">
            <button type="submit" title="Eliminar nota" class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>">
              <i data-lucide="trash-2" class="w-4 h-4"></i></button>
          </form>
        </div>
        <p class="mt-2 text-[12px] text-primary whitespace-pre-wrap"><?php echo s($n['nota']); ?></p>
      </div>
      <?php endforeach; ?>
    </div>
    <div id="rrhh-nota-form" class="bg-surface rounded-xl border border-secondary/10 shadow-xs p-4 h-fit">
      <h3 class="text-[13px] font-semibold text-primary mb-3 flex items-center gap-2">
        <i data-lucide="sticky-note" data-ds-accent="primary" data-ds-accent-role="text" class="w-4 h-4"></i> Añadir nota</h3>
      <form class="space-y-3" hx-post="router.php?view=rrhh_empleado_detalle&action=nota_save&id=<?php echo $id; ?>&tab=notas"
            hx-target="#main-content" hx-swap="innerHTML">
        <div>
          <textarea name="nota" rows="4" placeholder="Escribe una nota interna sobre este empleado…"
                    aria-invalid="<?php echo isset($errors['nota']) ? 'true' : 'false'; ?>" class="<?= s(ui_field_classes('textarea')) ?>"><?php echo s((string)($old['nota'] ?? '')); ?></textarea>
          <?php if (isset($errors['nota'])): ?>
          <p data-ds-accent="danger" data-ds-accent-role="text" class="mt-1 text-[11px] flex items-center gap-1"><i data-lucide="circle-x" class="w-3 h-3"></i><?php echo s($errors['nota']); ?></p>
          <?php endif; ?>
        </div>
        <button type="submit" class="<?= s(ui_button_classes('primary', 'md')) ?> w-full justify-center">
          <i data-lucide="plus" class="w-4 h-4"></i> Guardar nota</button>
      </form>
    </div>
  </div>

  <?php elseif ($tab === 'historial'): ?>
  <!-- ════ TAB · Historial ════ -->
  <?php
  $audit = $pdo->prepare('SELECT * FROM rrhh_audit_log WHERE empleado_id = ? ORDER BY id DESC LIMIT 100');
  $audit->execute([$id]);
  $audit = $audit->fetchAll(PDO::FETCH_ASSOC);
  ?>
  <div class="bg-surface rounded-xl border border-secondary/10 shadow-xs overflow-hidden">
    <h3 class="text-[13px] font-semibold text-primary px-4 pt-4 pb-2 flex items-center gap-2">
      <i data-lucide="history" data-ds-accent="primary" data-ds-accent-role="text" class="w-4 h-4"></i> Historial de cambios
      <span class="text-[10px] font-normal text-tertiary">(últimos 100 · registro automático)</span></h3>
    <div class="overflow-x-auto">
      <table class="w-full text-[12px]">
        <thead class="bg-neutral/50 border-y border-secondary/10">
          <tr>
            <th class="px-4 py-1.5 text-left text-[10px] font-semibold uppercase tracking-wide text-secondary">Fecha</th>
            <th class="px-3 py-1.5 text-left text-[10px] font-semibold uppercase tracking-wide text-secondary">Usuario</th>
            <th class="px-3 py-1.5 text-left text-[10px] font-semibold uppercase tracking-wide text-secondary">Campo</th>
            <th class="px-3 py-1.5 text-left text-[10px] font-semibold uppercase tracking-wide text-secondary">Valor anterior</th>
            <th class="px-3 py-1.5 text-left text-[10px] font-semibold uppercase tracking-wide text-secondary">Valor nuevo</th>
          </tr>
        </thead>
        <tbody>
          <?php if (!$audit): ?>
          <tr><td colspan="5" class="px-4 py-6 text-center text-tertiary">Sin cambios registrados todavía.</td></tr>
          <?php endif; ?>
          <?php foreach ($audit as $a): ?>
          <tr class="border-b border-secondary/10 last:border-0 hover:bg-neutral/50">
            <td class="px-4 py-1.5 whitespace-nowrap text-secondary"><?php echo s($fEsHora($a['created_at'])); ?></td>
            <td class="px-3 py-1.5 text-secondary"><?php echo s((string)($a['usuario'] ?: 'Sistema')); ?></td>
            <td class="px-3 py-1.5 font-medium text-primary"><?php echo s($a['campo']); ?></td>
            <td class="px-3 py-1.5 text-secondary max-w-[200px] truncate" title="<?php echo s((string)($a['valor_anterior'] ?? '')); ?>"><?php echo s((string)($a['valor_anterior'] !== null && $a['valor_anterior'] !== '' ? $a['valor_anterior'] : '—')); ?></td>
            <td class="px-3 py-1.5 text-primary max-w-[200px] truncate" title="<?php echo s((string)($a['valor_nuevo'] ?? '')); ?>">
              <span class="inline-flex items-center gap-1"><i data-lucide="arrow-right" class="w-3 h-3 text-tertiary"></i><?php echo s((string)($a['valor_nuevo'] !== null && $a['valor_nuevo'] !== '' ? $a['valor_nuevo'] : '—')); ?></span></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
  <?php endif; ?>

  <?php if (is_array($flash) && !empty($flash['msg'])): ?>
  <script data-fragment-script="recursos-humanos-empleado-detalle-2">window.dispatchEvent(new CustomEvent('cp-toast',{detail:{msg:<?php echo json_encode((string)$flash['msg'], JSON_UNESCAPED_UNICODE); ?>,type:<?php echo json_encode((string)(($flash['ok'] ?? false) ? 'success' : 'error')); ?>}}));</script>
  <?php elseif (($_GET['saved'] ?? '') === '1'): ?>
  <script data-fragment-script="recursos-humanos-empleado-detalle-3">window.dispatchEvent(new CustomEvent('cp-toast',{detail:{msg:'Empleado guardado correctamente.',type:'success'}}));</script>
  <?php endif; ?>

  <script data-fragment-script="rrhh-empleado-detalle">
  (function () {
    // ── Resumen IA: delegación global (sobrevive a los swaps de HTMX) ──────
    if (!window.__rrhhEmpleadoDetalleInit) {
      window.__rrhhEmpleadoDetalleInit = true;
      document.addEventListener('click', async function (e) {
        var btn = e.target.closest('[data-rrhh-ai-btn]');
        if (!btn) return;
        var empId = btn.getAttribute('data-rrhh-ai-btn');
        var loading = document.getElementById('rrhh-ai-loading');
        var result  = document.getElementById('rrhh-ai-result');
        var textEl  = document.getElementById('rrhh-ai-text');
        var riskEl  = document.getElementById('rrhh-ai-riesgo');
        if (!loading || !result || !textEl) return;
        loading.classList.remove('hidden'); loading.classList.add('flex');
        result.classList.add('hidden');
        btn.disabled = true;
        try {
          var r = await fetch('router.php?view=rrhh_empleado_detalle&action=empleado_ai_summary&id=' + encodeURIComponent(empId) + '&ajax=1')
            .then(function (x) { return x.json(); });
          if (r && r.ok) {
            textEl.textContent = r.resumen || 'Sin datos suficientes para generar un resumen.';
            if (riskEl) {
              if (r.riesgo && r.riesgo.riesgo) {
                var alto = r.riesgo.riesgo === 'alto';
                riskEl.dataset.dsTone = alto ? 'danger' : 'warning';
                riskEl.dataset.dsAccent = alto ? 'danger' : 'warning';
                riskEl.dataset.dsAccentRole = 'text';
                var motivos = (r.riesgo.motivos || []).join(' · ');
                riskEl.textContent = 'Riesgo de absentismo ' + r.riesgo.riesgo + (motivos ? ': ' + motivos : '.');
                riskEl.classList.remove('hidden');
              } else {
                riskEl.classList.add('hidden');
              }
            }
            result.classList.remove('hidden');
          } else {
            textEl.textContent = (r && (r.error || r.msg)) || 'No se pudo generar el resumen.';
            if (riskEl) riskEl.classList.add('hidden');
            result.classList.remove('hidden');
          }
        } catch (err) {
          textEl.textContent = 'Error de red al generar el resumen.';
          if (riskEl) riskEl.classList.add('hidden');
          result.classList.remove('hidden');
        }
        loading.classList.add('hidden'); loading.classList.remove('flex');
        btn.disabled = false;
      });
    }

    // ── Gráfica de evolución de evaluaciones (idempotente por render) ──────
    function rrhhInitEvalChart() {
      var el = document.getElementById('rrhh-eval-chart');
      if (!el) return;
      var lib = window.CRMECharts || window.echarts;
      if (!lib) return;
      var data;
      try { data = JSON.parse(el.getAttribute('data-chart') || '[]'); } catch (e) { return; }
      if (!data.length) return;
      if (el.__chart) { el.__chart.dispose(); }
      var chart = lib.init(el);
      el.__chart = chart;
      chart.setOption({
        grid: { left: 34, right: 12, top: 18, bottom: 26 },
        tooltip: { trigger: 'axis', formatter: function (ps) {
          var p = ps[0]; return p.axisValue + '<br>Puntuación: <b>' + p.data + '/10</b>';
        } },
        xAxis: { type: 'category', data: data.map(function (d) { return d.periodo || d.fecha; }),
                 axisLabel: { fontSize: 10, color: '#64748b' }, axisLine: { lineStyle: { color: '#e2e8f0' } } },
        yAxis: { type: 'value', min: 0, max: 10, splitNumber: 5,
                 axisLabel: { fontSize: 10, color: '#64748b' }, splitLine: { lineStyle: { color: '#f1f5f9' } } },
        series: [{
          type: 'line', smooth: true, symbol: 'circle', symbolSize: 7,
          data: data.map(function (d) { return d.p; }),
          lineStyle: { width: 2.5, color: '#6366f1' },
          itemStyle: { color: '#6366f1' },
          areaStyle: { color: 'rgba(99,102,241,0.08)' }
        }]
      });
    }
    rrhhInitEvalChart();

    if (window.lucide) lucide.createIcons();
  })();
  </script>
</section>
