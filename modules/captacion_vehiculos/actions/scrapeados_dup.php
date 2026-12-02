<?php
/**
 * CAPTACIÓN DE VEHÍCULOS · scrapeados_dup — detalle del aviso «Ya registrado»
 * de la bandeja «Scrapeados» (v1.5.2).
 *
 * Entrada: `tel` (teléfono tal cual, o el de la captación indicada) y `id`
 * (captación de la bandeja, que NO cuenta como coincidencia consigo misma).
 *
 * Devuelve un fragmento HTML (patrón lote_detalle.php / dup_panel.php: emite su
 * propio cuerpo y `return;` sin array) con lo que pidió el usuario: QUIÉN la
 * gestiona y DESDE CUÁNDO, el estado, el vehículo, la plataforma y el último
 * contacto. Con `ajax=1` responde JSON por cv_action_respond.
 *
 * La regla de detección es única en todo el módulo: cv_telefono_registrado()
 * (dominio.php), la misma que usan la comprobación previa del alta y el
 * importador. Aquí NO se reimplementa nada.
 */
require_once __DIR__ . '/_guard.php';
$guard = capt_action_bootstrap(__FILE__, ['capt_scrapeados.ver', 'capt_panel.ver'], ['GET', 'POST']);
$ajax  = (int)($_POST['ajax'] ?? $_GET['ajax'] ?? 0) === 1;   // $_REQUEST es una foto del arranque: no vale
if (!$guard['ok']) {
    if ($ajax) return $guard;
    echo '<div class="bg-red-50 border border-red-200 text-red-700 rounded-xl px-4 py-3 text-[12.5px]">'
       . s((string)($guard['msg'] ?? 'No tienes permiso para ver el detalle del duplicado.')) . '</div>';
    return;
}
require_once __DIR__ . '/../includes/dominio.php';
require_once __DIR__ . '/../includes/ui.php';

$pdo = $GLOBALS['pdo'];
$id  = (int)($_POST['id'] ?? $_GET['id'] ?? 0);
$tel = trim((string)($_POST['tel'] ?? $_GET['tel'] ?? ''));

// Sin teléfono explícito: se toman los de la captación de la bandeja.
$origen = $id > 0 ? cv_captacion($id) : null;
$tels   = [];
if ($tel !== '') {
    $tels[] = $tel;
} elseif ($origen) {
    foreach (['prop_tel1', 'prop_tel2'] as $c) {
        $v = trim((string)($origen[$c] ?? ''));
        if ($v !== '') $tels[] = $v;
    }
}
$tels = array_values(array_unique(array_filter($tels, fn($t) => cv_norm_tel($t) !== '')));

if (!$tels) {
    if ($ajax) return cv_action_respond(['ok' => false, 'type' => 'error',
        'msg' => 'No hay teléfono que comprobar.', 'registrado' => false]);
    echo '<div class="bg-slate-50 border border-slate-200 text-secondary rounded-xl px-4 py-3 text-[12.5px]">'
       . 'Esta captación no tiene teléfono: no se puede comprobar si ya está registrada.</div>';
    return;
}

// Primera coincidencia relevante (tel1 manda sobre tel2).
$info = null; $telUsado = '';
foreach ($tels as $t) {
    $r = cv_telefono_registrado($t, $id > 0 ? $id : null);
    if ($r !== null) { $info = $r; $telUsado = $t; break; }
}

if ($info === null) {
    if ($ajax) return cv_action_respond(['ok' => true, 'registrado' => false,
        'msg' => 'Libre: nadie lo está trabajando.']);
    echo '<div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3">'
       . '<p class="text-[13px] font-semibold text-emerald-800 flex items-center gap-1.5">'
       . '<i data-lucide="shield-check" class="w-4 h-4"></i>Libre: nadie lo está trabajando</p>'
       . '<p class="text-[11.5px] text-emerald-700 mt-0.5">El teléfono '
       . s($tels[0]) . ' no aparece en ninguna otra captación ni en los clientes del CRM.</p></div>';
    return;
}

if ($ajax) return cv_action_respond(['ok' => true, 'registrado' => true,
    'tel' => $telUsado, 'nivel' => $info['nivel'], 'comercial' => $info['comercial'],
    'desde' => $info['desde'], 'estado' => $info['estado'], 'estado_label' => $info['estado_label'],
    'ultimo_contacto' => $info['ultimo_contacto'], 'cliente' => $info['cliente'],
    'total' => $info['total'],
    'captacion_id' => (int)($info['captacion']['id'] ?? 0)]);

$c        = is_array($info['captacion'] ?? null) ? $info['captacion'] : null;
$nivel    = (string)$info['nivel'];
$estilos  = [
    'bloqueo' => ['border-red-300 bg-red-50',        'text-red-800',   'octagon-alert',
                  'Este propietario ya está registrado y lo está trabajando un comercial'],
    'archivo' => ['border-amber-300 bg-amber-50',    'text-amber-900', 'archive',
                  'Este propietario ya está registrado: su captación está archivada'],
    'libre'   => ['border-sky-300 bg-sky-50',        'text-sky-900',   'unlock',
                  'Este propietario ya estuvo registrado: su captación está liberada'],
    'aviso'   => ['border-amber-300 bg-amber-50',    'text-amber-900', 'user-round-search',
                  'Este teléfono es de un cliente del CRM'],
];
[$box, $txt, $icono, $titulo] = $estilos[$nivel] ?? $estilos['aviso'];

$comercial = trim((string)$info['comercial']);
$desde     = (string)($info['desde'] ?? '');
$ult       = is_array($info['ultimo_contacto'] ?? null) ? $info['ultimo_contacto'] : null;
$cliente   = is_array($info['cliente'] ?? null) ? $info['cliente'] : null;

$dato = function (string $label, string $valor, string $icon = '') : string {
    return '<div><p class="text-[10.5px] uppercase tracking-wide text-secondary">' . s($label) . '</p>'
         . '<p class="text-[12.5px] font-semibold text-primary flex items-center gap-1">'
         . ($icon !== '' ? '<i data-lucide="' . s($icon) . '" class="w-3.5 h-3.5 text-slate-400"></i>' : '')
         . s($valor) . '</p></div>';
};
?>
<div class="rounded-xl border <?= $box ?> px-4 py-3">
  <p class="text-[13px] font-bold <?= $txt ?> flex items-center gap-1.5">
    <i data-lucide="<?= s($icono) ?>" class="w-4 h-4"></i><?= s($titulo) ?></p>
  <p class="text-[11.5px] <?= $txt ?> opacity-80 mt-0.5">Teléfono <?= s($telUsado) ?><?php
    if ((int)$info['total'] > 1) echo ' · ' . (int)$info['total'] . ' captaciones con este número'; ?></p>

  <?php if ($c): ?>
  <div class="grid grid-cols-2 md:grid-cols-3 gap-3 mt-3 bg-surface/80 rounded-lg border border-slate-200 px-3 py-2.5">
    <?= $dato('Quién la gestiona', $comercial !== '' ? $comercial : 'Sin asignar', 'user-round') ?>
    <?= $dato('Desde', $desde !== '' ? cv_date_es($desde) : '—', 'calendar-clock') ?>
    <div><p class="text-[10.5px] uppercase tracking-wide text-secondary">Estado</p>
      <p class="mt-0.5"><?= cv_opt_badge('estado', (string)$info['estado']) ?></p></div>
    <?= $dato('Propietario', trim((string)($c['prop_nombre'] ?? '')) !== '' ? (string)$c['prop_nombre'] : '—', 'user') ?>
    <?= $dato('Vehículo', cv_captacion_label($c), 'car') ?>
    <div><p class="text-[10.5px] uppercase tracking-wide text-secondary">Plataforma</p>
      <p class="mt-0.5"><?= cv_opt_badge('plataforma', (string)($c['plataforma'] ?? '')) ?></p></div>
    <?= $dato('Alta de la captación', cv_date_es((string)($c['created_at'] ?? '')) ?: '—', 'calendar-plus') ?>
    <div><p class="text-[10.5px] uppercase tracking-wide text-secondary">Último contacto</p>
      <p class="text-[12.5px] font-semibold text-primary">
        <?php if ($ult && (string)$ult['fecha'] !== ''): ?>
          <?= s(cv_date_es((string)$ult['fecha'])) ?>
          <?php if ((string)$ult['resultado'] !== ''): ?>
          <span class="block text-[11px] font-normal text-secondary"><?= s(cv_opt_label('contacto_resultado', (string)$ult['resultado'])) ?></span>
          <?php endif; ?>
        <?php else: ?>—<?php endif; ?>
      </p></div>
    <?php if (!empty($c['archivado_en'])): ?>
    <?= $dato('Archivada el', cv_date_es((string)$c['archivado_en']), 'archive') ?>
    <?php endif; ?>
  </div>
  <?php endif; ?>

  <?php if ($cliente): ?>
  <p class="text-[11.5px] text-amber-900 mt-2 flex items-center gap-1.5">
    <i data-lucide="contact-round" class="w-3.5 h-3.5"></i>
    También es cliente del CRM: <strong><?= s((string)$cliente['nombre']) ?></strong></p>
  <?php endif; ?>

  <?php if ($c): $fichaUrl = 'router.php?view=capt_ficha&id=' . (int)$c['id']; ?>
  <div class="flex flex-wrap items-center gap-2 mt-3">
    <a href="<?= s($fichaUrl) ?>" hx-get="<?= s($fichaUrl) ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
       class="inline-flex items-center gap-1.5 px-2.5 py-1.5 rounded-lg border border-slate-300 bg-surface text-[12px] font-semibold text-primary hover:bg-slate-50">
      <i data-lucide="external-link" class="w-3.5 h-3.5"></i>Ver ficha existente</a>
  </div>
  <?php endif; ?>
</div>
