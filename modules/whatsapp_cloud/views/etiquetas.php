<?php
/**
 * whatsapp · Vista wa_etiquetas — catálogo de etiquetas de conversación.
 * Formulario de alta/edición arriba (el botón "Editar" de cada fila lo rellena),
 * tabla con chip de color, nº de conversaciones, estado y acciones.
 */
require_once __DIR__ . '/../includes/ui_common.php';
require_once __DIR__ . '/../includes/helpers.php';

if (!function_exists('s')) {
    function s($v): string { return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); }
}

$uid = wa_current_user_id();
$agent = wa_current_agent($pdo, $uid);
$rol = $agent['rol'];
$puedeEditar = in_array($rol, ['admin', 'agente'], true);
$esAdmin = $rol === 'admin';

$error = '';
$etiquetas = [];
try {
    $etiquetas = $pdo->query('SELECT e.id, e.nombre, e.color, e.descripcion, e.activa, e.creado_en,
            (SELECT COUNT(*) FROM wa_conversacion_etiquetas ce WHERE ce.etiqueta_id = e.id) AS num_conversaciones
        FROM wa_etiquetas e ORDER BY e.activa DESC, e.nombre ASC')->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    $error = 'No se pudieron cargar las etiquetas: ' . $e->getMessage();
}
$totalActivas = count(array_filter($etiquetas, fn($e) => (int) $e['activa'] === 1));
$totalUsos = array_sum(array_map(fn($e) => (int) $e['num_conversaciones'], $etiquetas));

$paleta = ['#25D366', '#128C7E', '#3B82F6', '#8B5CF6', '#F59E0B', '#EF4444', '#EC4899', '#64748B'];
$saveUrl = 'router.php?view=wa_etiquetas&action=etiqueta_save';
$deleteUrl = 'router.php?view=wa_etiquetas&action=etiqueta_delete';

$acciones = '';
if ($puedeEditar) {
    $acciones .= '<button type="button" class="inline-flex items-center gap-1.5 rounded-lg px-3 py-2 text-sm font-semibold" style="background:var(--wa-green);color:#0b3d2e" data-wa-etq-nueva><i data-lucide="plus" style="width:16px;height:16px"></i>Nueva etiqueta</button>';
}

wa_shell_open($pdo, [
    'active' => 'wa_etiquetas',
    'title' => 'WhatsApp · Etiquetas',
    'description' => 'Clasifica las conversaciones con etiquetas de color. Las inactivas dejan de ofrecerse en la bandeja pero conservan su historial.',
    'actions_html' => $acciones,
]);
?>

<?php if ($error !== ''): ?>
  <div class="rounded-xl px-4 py-3 mb-3 text-sm" style="background:#fee2e2;color:#b91c1c"><?= s($error) ?></div>
<?php endif; ?>

<div class="grid gap-4" style="grid-template-columns:repeat(auto-fit, minmax(280px, 1fr))">

<?php if ($puedeEditar): ?>
  <!-- Formulario de alta / edición -->
  <div class="rounded-2xl border bg-white p-5" style="border-color:#e2e8f0;align-self:start;max-width:420px" id="wa-etq-panel">
    <div class="flex items-center gap-2 mb-4">
      <span style="width:36px;height:36px;border-radius:10px;background:#e6f7ee;color:var(--wa-dark);display:inline-flex;align-items:center;justify-content:center"><i data-lucide="tag" style="width:18px;height:18px"></i></span>
      <h2 class="text-base font-semibold" style="color:#0f172a;margin:0" id="wa-etq-form-title">Nueva etiqueta</h2>
    </div>
    <form class="wa-ajax-form grid gap-3" hx-boost="false" action="<?= s($saveUrl) ?>" id="wa-etq-form" autocomplete="off">
      <input type="hidden" name="id" value="0">
      <label class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?> grid gap-1">
        <span class="font-medium" style="color:#334155">Nombre <span style="color:#dc2626">*</span></span>
        <input type="text" name="nombre" required maxlength="80" placeholder="Ej. Presupuesto pendiente" class="rounded-lg px-3 py-2" style="border:1px solid #e2e8f0">
      </label>
      <div class="grid gap-1 text-sm">
        <span class="font-medium" style="color:#334155">Color</span>
        <div class="flex items-center gap-2 flex-wrap">
          <input type="color" name="color" value="#25D366" id="wa-etq-color" class="rounded-lg" style="width:44px;height:36px;border:1px solid #e2e8f0;padding:2px;background:#fff;cursor:pointer" title="Elegir color">
          <div class="flex gap-1.5 flex-wrap" role="group" aria-label="Paleta rápida">
            <?php foreach ($paleta as $c): ?>
              <button type="button" class="wa-etq-swatch" data-wa-color="<?= s($c) ?>" title="<?= s($c) ?>" style="width:26px;height:26px;border-radius:9999px;background:<?= s($c) ?>;border:2px solid #fff;box-shadow:0 0 0 1px #cbd5e1;cursor:pointer"></button>
            <?php endforeach; ?>
          </div>
        </div>
        <div class="mt-1"><span class="text-xs" style="color:#64748b">Vista previa:</span> <span id="wa-etq-preview"><?= wa_tag_chip('Nueva etiqueta', '#25D366') ?></span></div>
      </div>
      <label class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?> grid gap-1">
        <span class="font-medium" style="color:#334155">Descripción <span class="font-normal" style="color:#94a3b8">(opcional)</span></span>
        <input type="text" name="descripcion" maxlength="255" placeholder="Cuándo usarla" class="rounded-lg px-3 py-2" style="border:1px solid #e2e8f0">
      </label>
      <label class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?> flex items-center gap-2" style="color:#334155">
        <input type="hidden" name="activa" value="0">
        <input type="checkbox" name="activa" value="1" checked style="accent-color:#128C7E"> Activa (se ofrece en la bandeja)
      </label>
      <div class="flex justify-end gap-2 mt-1">
        <button type="button" class="rounded-lg px-4 py-2 text-sm" style="border:1px solid #e2e8f0;color:#334155;display:none" id="wa-etq-cancelar">Cancelar</button>
        <button type="submit" class="rounded-lg px-4 py-2 text-sm font-semibold" style="background:var(--wa-dark);color:#fff" id="wa-etq-submit">Crear etiqueta</button>
      </div>
    </form>
  </div>
<?php endif; ?>

  <!-- Tabla -->
  <div class="rounded-2xl border bg-white overflow-hidden" style="border-color:#e2e8f0;grid-column:<?= $puedeEditar ? 'span 2' : '1 / -1' ?>;min-width:0">
    <div class="flex flex-wrap items-center gap-3 px-4 py-3" style="border-bottom:1px solid #e2e8f0">
      <h2 class="text-sm font-semibold" style="color:#0f172a;margin:0">Etiquetas</h2>
      <span class="text-xs rounded-full px-2 py-0.5" style="background:#f1f5f9;color:#475569"><?= count($etiquetas) ?> en total · <?= $totalActivas ?> activa<?= $totalActivas === 1 ? '' : 's' ?></span>
      <span class="text-xs rounded-full px-2 py-0.5" style="background:#e6f7ee;color:#0b6b52"><?= $totalUsos ?> uso<?= $totalUsos === 1 ? '' : 's' ?> en conversaciones</span>
    </div>
    <?php if ($etiquetas === []): ?>
      <div class="px-6 py-14 text-center">
        <span style="width:64px;height:64px;border-radius:20px;background:#e6f7ee;color:var(--wa-dark);display:inline-flex;align-items:center;justify-content:center"><i data-lucide="tags" style="width:30px;height:30px"></i></span>
        <h3 class="mt-4 text-base font-semibold" style="color:#0f172a">Todavía no hay etiquetas</h3>
        <p class="mt-1 text-sm" style="color:#64748b"><?= $puedeEditar ? 'Crea la primera con el formulario: por ejemplo «Ventas», «Soporte» o «Urgente».' : 'Un agente o administrador puede crearlas desde esta pantalla.' ?></p>
      </div>
    <?php else: ?>
    <div style="overflow-x:auto">
      <table class="w-full text-sm" style="min-width:640px;border-collapse:collapse">
        <thead style="background:#f8fafc;border-bottom:1px solid #e2e8f0">
          <tr>
            <th class="px-4 py-2 text-left text-xs font-semibold uppercase tracking-wide" style="color:#64748b">Nombre</th>
            <th class="px-4 py-2 text-left text-xs font-semibold uppercase tracking-wide" style="color:#64748b">Color</th>
            <th class="px-4 py-2 text-center text-xs font-semibold uppercase tracking-wide" style="color:#64748b;white-space:nowrap">Conversaciones</th>
            <th class="px-4 py-2 text-center text-xs font-semibold uppercase tracking-wide" style="color:#64748b">Activa</th>
            <?php if ($puedeEditar): ?><th class="px-4 py-2 text-right text-xs font-semibold uppercase tracking-wide" style="color:#64748b">Acciones</th><?php endif; ?>
          </tr>
        </thead>
        <tbody>
        <?php foreach ($etiquetas as $e):
            $id = (int) $e['id'];
            $activa = (int) $e['activa'] === 1;
            $n = (int) $e['num_conversaciones'];
            $item = ['id' => $id, 'nombre' => (string) $e['nombre'], 'color' => (string) $e['color'], 'descripcion' => (string) ($e['descripcion'] ?? ''), 'activa' => $activa ? 1 : 0];
            $toggle = $item; $toggle['activa'] = $activa ? 0 : 1;
        ?>
          <tr style="border-bottom:1px solid #f1f5f9<?= $activa ? '' : ';opacity:.6' ?>" class="wa-etq-row">
            <td class="px-4 py-2.5">
              <?= wa_tag_chip((string) $e['nombre'], (string) $e['color']) ?>
              <?php if (!empty($e['descripcion'])): ?><div class="text-xs mt-1" style="color:#64748b"><?= s($e['descripcion']) ?></div><?php endif; ?>
            </td>
            <td class="px-4 py-2.5" style="white-space:nowrap">
              <span class="inline-flex items-center gap-2 text-xs" style="color:#475569;font-family:ui-monospace,monospace"><span style="width:16px;height:16px;border-radius:5px;background:<?= s($e['color']) ?>;display:inline-block;box-shadow:0 0 0 1px #cbd5e1"></span><?= s(strtoupper((string) $e['color'])) ?></span>
            </td>
            <td class="px-4 py-2.5 text-center"><span class="inline-flex items-center justify-center rounded-full text-xs font-semibold" style="min-width:26px;height:22px;padding:0 8px;background:<?= $n > 0 ? '#e6f7ee;color:#0b6b52' : '#f1f5f9;color:#64748b' ?>"><?= $n ?></span></td>
            <td class="px-4 py-2.5 text-center">
              <?php if ($puedeEditar): ?>
                <button type="button" class="inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-xs font-medium" style="<?= $activa ? 'background:#dcfce7;color:#166534' : 'background:#f1f5f9;color:#64748b' ?>" title="<?= $activa ? 'Desactivar' : 'Activar' ?>" data-wa-action="<?= s($saveUrl) ?>" data-wa-params="<?= s(json_encode($toggle, JSON_UNESCAPED_UNICODE)) ?>"><i data-lucide="<?= $activa ? 'check-circle-2' : 'circle' ?>" style="width:12px;height:12px"></i><?= $activa ? 'Sí' : 'No' ?></button>
              <?php else: ?>
                <span class="inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-xs font-medium" style="<?= $activa ? 'background:#dcfce7;color:#166534' : 'background:#f1f5f9;color:#64748b' ?>"><?= $activa ? 'Sí' : 'No' ?></span>
              <?php endif; ?>
            </td>
            <?php if ($puedeEditar): ?>
            <td class="px-4 py-2.5" style="white-space:nowrap;text-align:right">
              <div class="inline-flex items-center gap-1">
                <button type="button" class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>" style="border:1px solid #e2e8f0;color:#334155" title="Editar" data-wa-etq-editar="<?= s(json_encode($item, JSON_UNESCAPED_UNICODE)) ?>"><i data-lucide="pencil" style="width:14px;height:14px"></i></button>
                <?php if ($esAdmin || $n === 0): ?>
                <button type="button" class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>" style="border:1px solid #fecaca;color:#b91c1c" title="Eliminar" data-wa-action="<?= s($deleteUrl) ?>" data-wa-params="<?= s(json_encode(['id' => $id])) ?>"
                        data-wa-confirm="<?= $n > 0 ? s('¿Eliminar la etiqueta «' . $e['nombre'] . '»? Se quitará de ' . $n . ' conversación' . ($n === 1 ? '' : 'es') . '. Esta acción no se puede deshacer.') : s('¿Eliminar la etiqueta «' . $e['nombre'] . '»? No está en ninguna conversación.') ?>"><i data-lucide="trash-2" style="width:14px;height:14px"></i></button>
                <?php endif; ?>
              </div>
            </td>
            <?php endif; ?>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php endif; ?>
  </div>
</div>

<script data-fragment-script="wa-etiquetas">
(function () {
    var WA_ETQ = '1.0';
    if (window.__waEtiquetasInit === WA_ETQ) { return; }
    if (window.__waEtiquetasTeardown) { window.__waEtiquetasTeardown.forEach(function (off) { try { off(); } catch (e) {} }); }
    window.__waEtiquetasTeardown = [];
    window.__waEtiquetasInit = WA_ETQ;
    function on(tipo, fn, cap) { document.addEventListener(tipo, fn, cap); window.__waEtiquetasTeardown.push(function () { document.removeEventListener(tipo, fn, cap); }); }
    function $(id) { return document.getElementById(id); }

    function preview() {
        var f = $('wa-etq-form'), p = $('wa-etq-preview'); if (!f || !p) return;
        var c = (f.elements['color'].value || '#25D366').toUpperCase();
        var n = f.elements['nombre'].value.trim() || (f.elements['id'].value !== '0' ? 'Etiqueta' : 'Nueva etiqueta');
        p.innerHTML = '';
        var chip = document.createElement('span');
        chip.className = 'inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-xs font-medium';
        chip.style.cssText = 'background:' + c + '1f;color:' + c + ';border:1px solid ' + c + '55';
        var dot = document.createElement('span'); dot.style.cssText = 'width:7px;height:7px;border-radius:9999px;background:' + c + ';display:inline-block';
        chip.appendChild(dot); chip.appendChild(document.createTextNode(n)); p.appendChild(chip);
        document.querySelectorAll('.wa-etq-swatch').forEach(function (sw) { sw.style.boxShadow = sw.dataset.waColor.toUpperCase() === c ? '0 0 0 2px #0f172a' : '0 0 0 1px #cbd5e1'; });
    }
    function modo(item) {
        var f = $('wa-etq-form'); if (!f) return;
        var editar = !!(item && item.id);
        f.elements['id'].value = editar ? item.id : 0;
        f.elements['nombre'].value = editar ? item.nombre : '';
        f.elements['color'].value = editar ? item.color : '#25D366';
        f.elements['descripcion'].value = editar ? (item.descripcion || '') : '';
        f.querySelector('input[type=checkbox][name=activa]').checked = editar ? !!item.activa : true;
        $('wa-etq-form-title').textContent = editar ? 'Editar etiqueta' : 'Nueva etiqueta';
        $('wa-etq-submit').textContent = editar ? 'Guardar cambios' : 'Crear etiqueta';
        $('wa-etq-cancelar').style.display = editar ? '' : 'none';
        preview();
        if (editar) { try { $('wa-etq-panel').scrollIntoView({ behavior: 'smooth', block: 'nearest' }); f.elements['nombre'].focus(); } catch (e) {} }
    }

    on('click', function (ev) {
        var t = ev.target;
        var sw = t.closest && t.closest('.wa-etq-swatch');
        if (sw) { ev.preventDefault(); var c = $('wa-etq-color'); if (c) { c.value = sw.dataset.waColor; preview(); } return; }
        var ed = t.closest && t.closest('[data-wa-etq-editar]');
        if (ed) { ev.preventDefault(); var item = {}; try { item = JSON.parse(ed.dataset.waEtqEditar || '{}'); } catch (e) {} modo(item); return; }
        if (t.closest && (t.closest('#wa-etq-cancelar') || t.closest('[data-wa-etq-nueva]'))) { ev.preventDefault(); modo(null); return; }
    });
    on('input', function (ev) { var f = $('wa-etq-form'); if (f && f.contains(ev.target)) { preview(); } });
    // Tras un swap de la vista (waReload) el formulario vuelve a modo "nueva".
    on('htmx:afterSwap', function (ev) { if (ev.target && ev.target.id === 'main-content' && $('wa-etq-form')) { preview(); } });
    preview();
})();
</script>

<?php wa_shell_close(); ?>
