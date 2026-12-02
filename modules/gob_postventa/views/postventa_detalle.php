<?php
/**
 * NEX Obras · gob_postventa · Postventa — detalle de incidencia (D7): ficha editable (gobv_pv_save),
 * evidencias, cambio de estado (gobv_pv_estado), reasignación de responsable
 * (gobv_pv_asignar), historial auditable de acciones (gob_incidencia_acciones,
 * añadir con gobv_pv_accion_save) y CIERRE con notificación al cliente e
 * interacción en su 360° (gobv_pv_cerrar). Muestra la cobertura de garantía activa
 * de la obra origen ("en garantía") con su vencimiento.
 *
 * @var PDO $pdo
 * @var array|null $module_action_result
 */
require_once __DIR__ . '/../lib.php';
gob_require('ver');

$flash  = $module_action_result ?? null;
$errors = is_array($flash) ? ($flash['errors'] ?? []) : [];
$old    = is_array($flash) ? ($flash['old'] ?? []) : [];

$id = (int)($_GET['id'] ?? 0);
$in = $id > 0 ? gob_fetch('gob_incidencias', $id) : null;
if (!$in || $in['ambito'] !== 'postventa') {
    echo '<div data-module-root="gob_postventa" class="p-8 text-center text-secondary">'
       . '<i data-lucide="search-x" class="w-8 h-8 mx-auto mb-2 text-slate-300"></i>'
       . 'La incidencia de postventa solicitada no existe. '
       . '<a href="router.php?view=gobv_postventa" hx-get="router.php?view=gobv_postventa" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true" class="text-indigo-600 underline">Volver al listado</a></div>';
    return;
}

/** Garantía activa de la obra que cubre el tipo de incidencia (o null). */
if (!function_exists('gob_pv_garantia_cubre')) {
    function gob_pv_garantia_cubre(PDO $pdo, int $obraId, string $tipoInc): ?array {
        if ($obraId <= 0) return null;
        $map = [
            'estructural'         => ['estructural'],
            'humedades'           => ['acabados', 'estructural'],
            'acabados'            => ['acabados'],
            'defecto_instalacion' => ['instalaciones'],
            'suministro'          => ['instalaciones'],
        ];
        $tipos = $map[$tipoInc] ?? ['acabados', 'instalaciones', 'estructural'];
        $inQ = implode(',', array_fill(0, count($tipos), '?'));
        $st = $pdo->prepare("SELECT * FROM gob_garantias WHERE obra_id = ? AND estado = 'activa' AND date(fecha_fin) >= " . gob_sql_today($pdo) . "
                              AND tipo IN ($inQ) ORDER BY date(fecha_fin) DESC LIMIT 1");
        $st->execute(array_merge([$obraId], $tipos));
        $g = $st->fetch();
        return $g ?: null;
    }
}

$obra     = !empty($in['obra_id']) ? gob_fetch('gob_obras', (int)$in['obra_id']) : null;
$cliente  = gob_client_name((int)($in['client_id'] ?? 0));
$usuarios = gob_users_options();
$gar      = gob_pv_garantia_cubre($pdo, (int)$in['obra_id'], (string)$in['tipo']);
$evid     = json_decode((string)$in['evidencias'], true); $evid = is_array($evid) ? $evid : [];
$hoy      = date('Y-m-d');
$cerrada  = $in['estado'] === 'cerrada';
$vencida  = $in['fecha_limite'] && $in['fecha_limite'] < $hoy && in_array($in['estado'], ['abierta', 'en_curso'], true);

$stAcc = $pdo->prepare('SELECT a.*, u.name AS quien FROM gob_incidencia_acciones a LEFT JOIN users u ON u.id = a.user_id WHERE a.incidencia_id = ? ORDER BY a.id DESC');
$stAcc->execute([$id]);
$acciones = $stAcc->fetchAll();

$self   = 'router.php?view=gobv_postventa_detalle&id=' . $id;
$actUrl = fn(string $a) => $self . '&action=' . $a;

$inputCls  = 'w-full rounded-lg border border-slate-300 px-2.5 py-1.5 text-[12.5px] bg-white focus:outline-hidden focus:ring-2 focus:ring-indigo-100 focus:border-indigo-400';
$submitBtn = 'inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-slate-900 text-white text-[12px] font-semibold hover:bg-slate-700';
?>
<div data-module-root="gob_postventa" x-data="{modalCerrar: false}">
  <?= gob_flash_toast($flash) ?><?= gob_saved_toast() ?>

  <?= gob_page_header('wrench', s($in['numero']) . ' <span class="font-normal text-slate-400">·</span> ' . s($in['titulo']),
        s($cliente) . ($obra ? ' · ' . s($obra['numero'] . ' · ' . $obra['nombre']) : ''),
        (!$cerrada ? '<button type="button" id="gobv-guide-cerrarinc" @click="modalCerrar=true" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-emerald-600 text-white text-[12.5px] font-semibold hover:bg-emerald-500"><i data-lucide="check-check" class="w-3.5 h-3.5"></i>Cerrar y notificar al cliente</button>' : '')
        . gobv_guide_button('postventa_detalle'),
        'router.php?view=gobv_postventa', 'Postventa · Incidencias') ?>

  <!-- Cabecera de estado -->
  <div class="grid grid-cols-1 md:grid-cols-4 gap-3 mb-4">
    <div id="gobv-guide-card-estado" class="bg-surface rounded-xl border border-slate-200 p-3.5">
      <div class="flex items-center justify-between gap-2">
        <p class="text-[11px] text-secondary">Estado</p>
        <?= gob_badge(gobo_estados_incidencia(), $in['estado']) ?>
      </div>
      <form hx-post="<?= s($actUrl('gobv_pv_estado')) ?>" hx-target="#main-content" hx-swap="innerHTML" class="mt-2 flex items-center gap-1.5">
        <input type="hidden" name="id" value="<?= $id ?>">
        <select name="estado" class="flex-1 rounded-lg border border-slate-300 px-2 py-1 text-[12px]">
          <?php foreach (gobo_estados_incidencia() as $k => $e): ?>
            <option value="<?= s($k) ?>" <?= $in['estado'] === $k ? 'selected' : '' ?>><?= s($e['label']) ?></option>
          <?php endforeach; ?>
        </select>
        <button type="submit" class="px-2.5 py-1 rounded-lg border border-slate-300 text-[11.5px] font-semibold hover:bg-slate-50">Cambiar</button>
      </form>
      <?php if ($in['fecha_resolucion']): ?><p class="text-[10.5px] text-secondary mt-2">Resuelta el <?= s(gob_date_es($in['fecha_resolucion'])) ?></p><?php endif; ?>
    </div>

    <div id="gobv-guide-card-resp" class="bg-surface rounded-xl border border-slate-200 p-3.5">
      <p class="text-[11px] text-secondary mb-1.5">Responsable</p>
      <form hx-post="<?= s($actUrl('gobv_pv_asignar')) ?>" hx-target="#main-content" hx-swap="innerHTML" class="flex items-center gap-1.5">
        <input type="hidden" name="id" value="<?= $id ?>">
        <select name="responsable_id" class="flex-1 rounded-lg border border-slate-300 px-2 py-1 text-[12px]">
          <option value="0">— Sin responsable —</option>
          <?php foreach ($usuarios as $uid => $un): ?>
            <option value="<?= (int)$uid ?>" <?= (int)($in['responsable_id'] ?? 0) === (int)$uid ? 'selected' : '' ?>><?= s($un) ?></option>
          <?php endforeach; ?>
        </select>
        <button type="submit" class="px-2.5 py-1 rounded-lg border border-slate-300 text-[11.5px] font-semibold hover:bg-slate-50">Asignar</button>
      </form>
      <p class="text-[10.5px] text-secondary mt-2">La reasignación notifica al nuevo responsable.</p>
    </div>

    <div id="gobv-guide-card-vencimiento" class="bg-surface rounded-xl border <?= $vencida ? 'border-rose-300' : 'border-slate-200' ?> p-3.5">
      <p class="text-[11px] text-secondary mb-1.5">Vencimiento</p>
      <?= $cerrada || $in['estado'] === 'resuelta' ? '<span class="text-secondary text-xs">— (incidencia ' . s(gobo_estados_incidencia()[$in['estado']]['label'] ?? $in['estado']) . ')</span>' : gob_countdown_chip($in['fecha_limite']) ?>
      <p class="text-[10.5px] text-secondary mt-2">Límite: <?= s(gob_date_es($in['fecha_limite']) ?: 'sin fijar') ?> · Alta: <?= s(gob_date_es($in['created_at'])) ?></p>
    </div>

    <div id="gobv-guide-card-garantia" class="bg-surface rounded-xl border <?= $gar ? 'border-emerald-300' : 'border-slate-200' ?> p-3.5">
      <p class="text-[11px] text-secondary mb-1.5">Cobertura de garantía</p>
      <?php if ($gar): ?>
        <span class="<?= htmlspecialchars(ui_badge_classes('success', 'soft', 'sm'), ENT_QUOTES) ?>"><i data-lucide="shield-check" class="w-3 h-3"></i>En garantía</span>
        <p class="text-[10.5px] text-secondary mt-2"><?= s(gobv_tipos_garantia()[$gar['tipo']]['label'] ?? $gar['tipo']) ?> · hasta <?= s(gob_date_es($gar['fecha_fin'])) ?></p>
      <?php else: ?>
        <span class="<?= htmlspecialchars(ui_badge_classes('neutral', 'soft', 'sm'), ENT_QUOTES) ?>"><i data-lucide="shield-off" class="w-3 h-3"></i>Sin garantía que la cubra</span>
        <p class="text-[10.5px] text-secondary mt-2">No hay garantía activa de la obra para el tipo «<?= s(gobo_tipos_incidencia()[$in['tipo']]['label'] ?? $in['tipo']) ?>».</p>
      <?php endif; ?>
    </div>
  </div>

  <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
    <!-- Ficha editable + evidencias -->
    <div class="space-y-4">
      <div id="gobv-guide-ficha" class="bg-surface rounded-xl border border-slate-200 p-4">
        <p class="text-[12px] font-semibold text-primary mb-2.5 flex items-center gap-1.5"><i data-lucide="clipboard-pen" class="w-3.5 h-3.5 text-indigo-500"></i>Ficha de la incidencia</p>
        <form hx-post="<?= s($actUrl('gobv_pv_save')) ?>" hx-target="#main-content" hx-swap="innerHTML" hx-encoding="multipart/form-data" class="grid grid-cols-1 md:grid-cols-2 gap-3 text-[12.5px]">
          <input type="hidden" name="id" value="<?= $id ?>">
          <div class="md:col-span-2"><?= gob_label('Título', true) ?>
            <input name="titulo" value="<?= s((string)($old['titulo'] ?? $in['titulo'])) ?>" class="<?= gob_input_cls($errors, 'titulo') ?>"><?= gob_field_error($errors, 'titulo') ?></div>
          <div><?= gob_label('Tipo de defecto') ?>
            <select name="tipo" class="<?= $inputCls ?>">
              <?php foreach (gobo_tipos_incidencia() as $k => $t): ?><option value="<?= s($k) ?>" <?= (string)($old['tipo'] ?? $in['tipo']) === $k ? 'selected' : '' ?>><?= s($t['label']) ?></option><?php endforeach; ?>
            </select></div>
          <div><?= gob_label('Fecha límite') ?>
            <input type="date" name="fecha_limite" value="<?= s((string)($old['fecha_limite'] ?? $in['fecha_limite'])) ?>" class="<?= $inputCls ?>"></div>
          <input type="hidden" name="responsable_id" value="<?= (int)($in['responsable_id'] ?? 0) ?>">
          <div class="md:col-span-2"><?= gob_label('Descripción') ?>
            <textarea name="descripcion" rows="3" class="<?= $inputCls ?>"><?= s((string)($old['descripcion'] ?? $in['descripcion'])) ?></textarea></div>
          <div class="md:col-span-2"><?= gob_label('Añadir evidencias (fotos/ficheros)') ?>
            <input type="file" name="evidencias[]" multiple class="text-[11px] w-full"></div>
          <div class="md:col-span-2 flex justify-end">
            <button type="submit" class="<?= $submitBtn ?>"><i data-lucide="save" class="w-3.5 h-3.5"></i>Guardar ficha</button>
          </div>
        </form>
      </div>

      <div id="gobv-guide-evidencias" class="bg-surface rounded-xl border border-slate-200 p-4">
        <p class="text-[12px] font-semibold text-primary mb-2.5 flex items-center gap-1.5"><i data-lucide="image" class="w-3.5 h-3.5 text-indigo-500"></i>Evidencias (<?= count($evid) ?>)</p>
        <?php if (!$evid): ?><p class="text-[11.5px] text-slate-400">Sin evidencias adjuntas todavía: añádelas desde la ficha.</p>
        <?php else: ?>
          <div class="flex flex-wrap gap-1.5">
            <?php foreach ($evid as $ev): ?><span class="<?= htmlspecialchars(ui_badge_classes('neutral', 'soft', 'sm'), ENT_QUOTES) ?>"><i data-lucide="paperclip" class="w-3 h-3 text-indigo-400"></i><?= s((string)$ev) ?></span><?php endforeach; ?>
          </div>
        <?php endif; ?>
        <?php if ($obra): ?>
        <p class="text-[10.5px] text-secondary mt-3 flex items-center gap-1"><i data-lucide="hard-hat" class="w-3 h-3"></i>Obra origen:
          <a href="router.php?view=gobo_proyecto_detalle&id=<?= (int)$obra['id'] ?>" hx-get="router.php?view=gobo_proyecto_detalle&id=<?= (int)$obra['id'] ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true" class="text-indigo-600 hover:underline"><?= s($obra['numero'] . ' · ' . $obra['nombre']) ?></a>
          <?= gob_badge(gobo_estados_obra(), $obra['estado']) ?>
        </p>
        <?php endif; ?>
      </div>
    </div>

    <!-- Historial auditable de acciones -->
    <div id="gobv-guide-historial" class="bg-surface rounded-xl border border-slate-200 p-4">
      <p class="text-[12px] font-semibold text-primary mb-2.5 flex items-center gap-1.5"><i data-lucide="history" class="w-3.5 h-3.5 text-indigo-500"></i>Historial auditable de acciones (<?= count($acciones) ?>)</p>

      <?php if (!$cerrada): ?>
      <form hx-post="<?= s($actUrl('gobv_pv_accion_save')) ?>" hx-target="#main-content" hx-swap="innerHTML" class="flex items-start gap-2 mb-4">
        <input type="hidden" name="id" value="<?= $id ?>">
        <div class="flex-1">
          <input name="accion" value="<?= s((string)($old['accion'] ?? '')) ?>" placeholder="Ej. Visita técnica realizada; se pide repuesto al proveedor…" class="<?= gob_input_cls($errors, 'accion') ?>"><?= gob_field_error($errors, 'accion') ?>
        </div>
        <button type="submit" class="<?= $submitBtn ?>"><i data-lucide="plus" class="w-3.5 h-3.5"></i>Añadir</button>
      </form>
      <?php endif; ?>

      <?php if (!$acciones): ?><p class="text-[11.5px] text-slate-400">Sin acciones registradas todavía.</p>
      <?php else: ?>
      <div class="space-y-2.5 border-l-2 border-indigo-100 pl-3.5">
        <?php foreach ($acciones as $ac): ?>
        <div class="relative">
          <span class="absolute -left-[21px] top-1.5 w-2.5 h-2.5 rounded-full bg-indigo-400 border-2 border-white"></span>
          <p class="text-[12px] text-primary leading-snug"><?= s($ac['accion']) ?></p>
          <p class="text-[10.5px] text-secondary mt-0.5"><?= s(gob_datetime_es($ac['created_at'])) ?> · <?= s($ac['quien'] ?: 'Sistema') ?></p>
        </div>
        <?php endforeach; ?>
      </div>
      <?php endif; ?>
      <p class="text-[10px] text-slate-400 mt-3">El historial es de solo-añadir: las entradas no se editan ni se borran (trazabilidad auditable).</p>
    </div>
  </div>

  <!-- Modal de cierre -->
  <div x-show="modalCerrar" x-cloak class="fixed inset-0 z-[350] bg-slate-900/50 flex items-center justify-center p-4" @click.self="modalCerrar=false">
    <div class="bg-white rounded-xl shadow-2xl border border-slate-200 max-w-md w-full p-5">
      <p class="text-[13.5px] font-bold text-primary mb-1">Cerrar incidencia <?= s($in['numero']) ?></p>
      <p class="text-[12px] text-secondary mb-3">Se fijará la fecha de resolución, se notificará el cierre al cliente <strong><?= s($cliente) ?></strong> y quedará registrado como interacción en su 360°.</p>
      <form hx-post="<?= s($actUrl('gobv_pv_cerrar')) ?>" hx-target="#main-content" hx-swap="innerHTML">
        <input type="hidden" name="id" value="<?= $id ?>">
        <?= gob_label('Nota de resolución (opcional)') ?>
        <textarea name="nota" rows="3" placeholder="Ej. Sustituida la pieza defectuosa y verificado el funcionamiento con el cliente." class="<?= $inputCls ?>"></textarea>
        <div class="flex justify-end gap-2 mt-4">
          <button type="button" @click="modalCerrar=false" class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?>">Cancelar</button>
          <button type="submit" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-emerald-600 text-white text-[12.5px] font-semibold hover:bg-emerald-500"><i data-lucide="check-check" class="w-3.5 h-3.5"></i>Cerrar y notificar</button>
        </div>
      </form>
    </div>
  </div>
</div>
<script data-fragment-script="gobv-guide-steps-postventa-detalle">
window.gobvGuideSteps = window.gobvGuideSteps || {};
window.gobvGuideSteps.postventa_detalle = [
  { sel: null, title: 'Ficha de incidencia de postventa', text: 'Vista completa de un defecto detectado tras la entrega de la obra: estado, responsable, plazo, cobertura de garantía, evidencias y el historial auditable de todo lo que se ha hecho para resolverla.' },
  { sel: '#gobv-guide-cerrarinc', title: 'Cerrar y notificar al cliente', text: 'Fija la fecha de resolución, envía una notificación de cierre al cliente y registra el cierre como una interacción en su ficha 360°. Puedes añadir una nota de resolución opcional.' },
  { sel: '#gobv-guide-card-estado', title: 'Estado', text: 'Cambia el estado (abierta, en curso, resuelta, cerrada) directamente desde aquí, sin abrir ningún formulario adicional.' },
  { sel: '#gobv-guide-card-resp', title: 'Responsable', text: 'Reasigna la incidencia a otra persona: al guardar se notifica automáticamente al nuevo responsable.' },
  { sel: '#gobv-guide-card-vencimiento', title: 'Vencimiento', text: 'Cuenta atrás hasta la fecha límite de resolución. Si la incidencia ya está resuelta o cerrada, este dato deja de aplicar.' },
  { sel: '#gobv-guide-card-garantia', title: 'Cobertura de garantía', text: 'Indica si la garantía activa de la obra de origen cubre este tipo concreto de defecto (acabados, instalaciones o estructural/LOE) y hasta cuándo. Si no hay garantía que lo cubra, se muestra en gris.' },
  { sel: '#gobv-guide-ficha', title: 'Ficha de la incidencia', text: 'Edita el título, tipo de defecto, fecha límite y descripción, y adjunta nuevas evidencias sin perder las ya guardadas.' },
  { sel: '#gobv-guide-evidencias', title: 'Evidencias', text: 'Fotos o ficheros adjuntados a la incidencia (por ejemplo, fotografías del defecto). Se añaden desde la ficha de arriba.' },
  { sel: '#gobv-guide-historial', title: 'Historial auditable de acciones', text: 'Registro cronológico de todo lo hecho para resolver la incidencia (visitas técnicas, piezas pedidas, llamadas al cliente…). Es de solo-añadir: las entradas no se editan ni se borran, para mantener la trazabilidad.' },
];
</script>
<?= gobv_guide_engine_js() ?>
<?= gob_shared_js() ?>
